<?php

namespace SshManager\Tests\Integration;

use SshManager\Tests\Support\HostFactory;
use SshManager\Tests\Support\SshManagerTestCase;
use SshManager\Tests\Support\SshTestEnv;

/**
 * Caractérisation (v1.2.6, phpseclib 3) : connexion coupée par le serveur pendant une commande.
 * La commande tue son propre processus sshd (kill $PPID), sans droit particulier.
 * La connexion morte reste en cache : toutes les commandes suivantes du même processus échouent
 * (point S2, reconnexion). L'exception reprend le journal phpseclib détaillé (point S1, masquage).
 */
final class DisconnectTest extends SshManagerTestCase {
    private \sshmanager $host;

    protected function setUp(): void {
        parent::setUp();
        $this->requireSshTarget();
        $this->host = HostFactory::passwordHost(SshTestEnv::get('SSH_TEST_USER_PASS'), SshTestEnv::get('SSH_TEST_PASSWORD_PASS'));
    }

    public function testDisconnectionDuringCommandThrowsSshException(): void {
        try {
            \sshmanager::executeCmds($this->host->getId(), 'kill -9 $PPID');
            $this->fail('SSHException attendue');
        } catch (\SSHException $exception) {
            $this->assertSame('Connection closed by server', $exception->getMessage());
            $this->assertNotSame('', $exception->getLastError());
            $this->assertNotSame('', $exception->getLog());
        }
        $this->assertContains('[' . $this->host->getName() . '] Cmd RunTimeEx :: Connection closed by server', $this->logMessages('sshmanager', 'error'));
    }

    public function testDeadConnectionStaysCachedAfterDisconnection(): void {
        try {
            \sshmanager::executeCmds($this->host->getId(), 'kill -9 $PPID');
        } catch (\SSHException $exception) {
        }
        \JeedomCoreFake::$logs = [];

        $this->assertSame('', \sshmanager::executeCmds($this->host->getId(), 'echo apres'));
        $this->assertSame(['[' . $this->host->getName() . '] Cmd :: Disconnected'], $this->logMessages('sshmanager', 'error'));
        $this->assertFalse(\sshmanager::checkSSHConnection($this->host->getId()));
    }
}
