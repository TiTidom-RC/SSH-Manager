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

        $this->assertTrue(\sshmanager::checkSSHConnection($host->getId()));
        $this->assertSame('ssh-test-ok', \sshmanager::executeCmds($host->getId(), 'echo ssh-test-ok'));
        $this->assertTrue(\sshmanager::closeConnection($host->getId()));
    }
}
