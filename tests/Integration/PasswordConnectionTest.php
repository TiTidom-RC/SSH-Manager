<?php

namespace SshManager\Tests\Integration;

use SshManager\Tests\Support\HostFactory;
use SshManager\Tests\Support\SshManagerTestCase;
use SshManager\Tests\Support\SshTestEnv;

/**
 * Vérifie que la cible ssh-test est joignable par SSH Manager : connexion par mot de passe et commande simple.
 */
final class PasswordConnectionTest extends SshManagerTestCase {
    protected function setUp(): void {
        parent::setUp();
        $this->requireSshTarget();
    }

    public function testCommandRunsOverPasswordConnection(): void {
        $host = HostFactory::passwordHost(SshTestEnv::get('SSH_TEST_USER_PASS'), SshTestEnv::get('SSH_TEST_PASSWORD_PASS'));

        \sshmanager::checkConnection($host->getId());
        $result = $this->runCommand($host, 'echo ssh-test-ok');

        $this->assertTrue($result->isSuccess());
        $this->assertSame('ssh-test-ok', $result->output);
        \sshmanager::closeConnection($host->getId());
        $this->assertContains('[' . $host->getName() . '] SSH and SFTP connections closed', $this->logMessages('sshmanager', 'debug'));
    }
}
