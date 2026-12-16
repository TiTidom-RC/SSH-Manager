<?php

namespace SshManager\Tests\Integration;

use SshManager\Tests\Support\HostFactory;
use SshManager\Tests\Support\SshManagerTestCase;
use SshManager\Tests\Support\SshTestEnv;

/**
 * Caractérisation (v1.2.6, phpseclib 3) : délai dépassé pendant une commande.
 * Le délai de l'hôte (configuration « timeout ») sert aussi de délai par commande. Une fois dépassé,
 * SSH Manager ferme le canal (reset()) : phpseclib attend alors jusqu'à 5 s que le serveur confirme la
 * fermeture (close_channel(), curTimeout = 5). La sortie est perdue, même si la commande se termine pendant
 * cette attente. Les points S7 (délai par commande) et contrat (exception de délai) changeront ce comportement.
 */
final class TimeoutTest extends SshManagerTestCase {
    private const TIMEOUT = 2;

    private \sshmanager $host;

    protected function setUp(): void {
        parent::setUp();
        $this->requireSshTarget();
        $this->host = HostFactory::passwordHost(SshTestEnv::get('SSH_TEST_USER_PASS'), SshTestEnv::get('SSH_TEST_PASSWORD_PASS'), [
            \sshmanager::CONFIG_TIMEOUT => (string) self::TIMEOUT,
        ]);
        \sshmanager::checkSSHConnection($this->host->getId());
    }

    public function testEndlessCommandTimesOutAfterDelayPlusChannelClose(): void {
        $start = microtime(true);
        $result = \sshmanager::executeCmds($this->host->getId(), 'sleep 600');
        $elapsed = microtime(true) - $start;

        $this->assertSame('', $result);
        $this->assertGreaterThan(self::TIMEOUT + 4.5, $elapsed);
        $this->assertLessThan(self::TIMEOUT + 6.5, $elapsed);
        $this->assertContains('[' . $this->host->getName() . '] Cmd :: Timeout', $this->logMessages('sshmanager', 'error'));
        $this->assertSame('apres', \sshmanager::executeCmds($this->host->getId(), 'echo apres'), 'connexion réutilisable');
    }

    public function testCommandEndingDuringChannelCloseLosesItsOutput(): void {
        $start = microtime(true);
        $result = \sshmanager::executeCmds($this->host->getId(), 'sshm-sleep 5');
        $elapsed = microtime(true) - $start;

        $this->assertSame('', $result);
        $this->assertGreaterThan(4.5, $elapsed);
        $this->assertLessThan(self::TIMEOUT + 4.5, $elapsed);
        $this->assertContains('[' . $this->host->getName() . '] Cmd :: Timeout', $this->logMessages('sshmanager', 'error'));
    }
}
