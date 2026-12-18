<?php

namespace SshManager\Tests\Integration;

use SshManager\Tests\Support\HostFactory;
use SshManager\Tests\Support\SshManagerTestCase;
use SshManager\Tests\Support\SshTestEnv;

/**
 * Délai dépassé pendant une commande : résultat « délai dépassé » avec la sortie reçue, au bout du délai
 * (la connexion est fermée tout de suite, sans attendre la fermeture du canal), et la commande suivante ouvre
 * une nouvelle connexion. La commande distante continue de tourner : son arrêt est le point S7.
 */
final class TimeoutTest extends SshManagerTestCase {
    private const TIMEOUT = 2;

    private \sshmanager $host;

    protected function setUp(): void {
        parent::setUp();
        $this->requireSshTarget();
        $this->host = HostFactory::passwordHost(SshTestEnv::get('SSH_TEST_USER_PASS'), SshTestEnv::get('SSH_TEST_PASSWORD_PASS'), [
            \sshmanager::CONFIG_COMMAND_TIMEOUT => (string) self::TIMEOUT,
        ]);
        \sshmanager::checkConnection($this->host->getId());
    }

    protected function tearDown(): void {
        if (isset($this->host)) {
            // Commandes abandonnées encore en cours sur ssh-test.
            $this->runCommand($this->host, 'pkill -u "$(id -un)" -x sleep; true');
        }
        parent::tearDown();
    }

    public function testEndlessCommandTimesOutAfterTheHostDelayAndTheBatchContinues(): void {
        $start = microtime(true);
        $results = \sshmanager::executeCmds($this->host->getId(), [
            'attente' => 'echo debut; sleep 600',
            'apres' => 'echo apres',
        ]);
        $elapsed = microtime(true) - $start;

        $this->assertSame(\sshmanager_commandStatus::TimedOut, $results['attente']->status);
        $this->assertSame('debut', $results['attente']->output);
        $this->assertNull($results['attente']->exitStatus);
        $this->assertSame('apres', $results['apres']->output);
        $this->assertGreaterThan(self::TIMEOUT, $elapsed);
        $this->assertLessThan(self::TIMEOUT + 2.0, $elapsed);
        $this->assertSame(
            ['[' . $this->host->getName() . '][attente] Timeout of ' . self::TIMEOUT . ' s exceeded, command abandoned'],
            $this->logMessages('sshmanager', 'warning')
        );
    }

    public function testCallDelayReplacesTheHostDelay(): void {
        $start = microtime(true);
        $result = $this->runCommand($this->host, 'sleep 600', timeout: 1);
        $elapsed = microtime(true) - $start;

        $this->assertSame(\sshmanager_commandStatus::TimedOut, $result->status);
        $this->assertGreaterThan(1.0, $elapsed);
        $this->assertLessThan(self::TIMEOUT, $elapsed);
    }

    public function testCommandEndingBeforeTheDelayKeepsItsOutput(): void {
        $result = $this->runCommand($this->host, 'sshm-sleep 1', timeout: 5);

        $this->assertTrue($result->isSuccess());
        $this->assertSame('fin', $result->output);
        $this->assertGreaterThan(0.9, $result->duration);
    }
}
