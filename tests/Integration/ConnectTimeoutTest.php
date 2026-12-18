<?php

namespace SshManager\Tests\Integration;

use SshManager\Tests\Support\HostFactory;
use SshManager\Tests\Support\SshManagerTestCase;
use SshManager\Tests\Support\SshTestEnv;

/**
 * Délai de connexion (sshmanager::CONNECT_TIMEOUT, fixe) séparé du délai des commandes (réglage de l'hôte).
 */
final class ConnectTimeoutTest extends SshManagerTestCase {
    /** @var resource|null */
    private $silentServer = null;

    protected function tearDown(): void {
        if (is_resource($this->silentServer)) {
            fclose($this->silentServer);
        }
        parent::tearDown();
    }

    /**
     * Port local qui accepte la connexion TCP (le système la termine) mais n'envoie jamais d'identification SSH :
     * la connexion attend jusqu'au délai de connexion. Aucune dépendance au réseau du poste ni à ssh-test.
     */
    public function testSilentServerFailsAfterTheConnectTimeout(): void {
        $this->markTestIncomplete('phpseclib 4.0.4 waits default_socket_timeout (60 s) more when the server never sends its identification string (stream_select() returning 0 is not treated as a timeout): reported to phpseclib, to enable again with the fixed release');
        $this->silentServer = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        $this->assertNotFalse($this->silentServer, $errstr);
        $port = (int) substr(strrchr(stream_socket_get_name($this->silentServer, false), ':'), 1);
        $host = HostFactory::host([
            \sshmanager::CONFIG_HOST => '127.0.0.1',
            \sshmanager::CONFIG_PORT => (string) $port,
            \sshmanager::CONFIG_USERNAME => 'personne',
            \sshmanager::CONFIG_PASSWORD => 'inutile',
            \sshmanager::CONFIG_COMMAND_TIMEOUT => '60',
        ]);

        $start = microtime(true);
        try {
            \sshmanager::checkConnection($host->getId());
            $this->fail('sshmanager_connectionException attendue');
        } catch (\sshmanager_connectionException $exception) {
            $this->assertStringStartsWith('Connection to 127.0.0.1:' . $port . ' failed (phpseclib: ', $exception->getMessage());
        }
        $elapsed = microtime(true) - $start;

        $this->assertGreaterThan(\sshmanager::CONNECT_TIMEOUT - 0.5, $elapsed);
        $this->assertLessThan(\sshmanager::CONNECT_TIMEOUT + 3, $elapsed);
    }

    public function testCommandLongerThanTheConnectTimeoutCompletes(): void {
        $this->requireSshTarget();
        $duration = \sshmanager::CONNECT_TIMEOUT + 1;
        $host = HostFactory::passwordHost(SshTestEnv::get('SSH_TEST_USER_PASS'), SshTestEnv::get('SSH_TEST_PASSWORD_PASS'), [
            \sshmanager::CONFIG_COMMAND_TIMEOUT => (string) ($duration + 10),
        ]);

        $result = $this->runCommand($host, 'sshm-sleep ' . $duration);

        $this->assertTrue($result->isSuccess());
        $this->assertSame('fin', $result->output);
        $this->assertGreaterThan($duration - 0.5, $result->duration);
    }
}
