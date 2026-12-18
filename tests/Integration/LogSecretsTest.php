<?php

namespace SshManager\Tests\Integration;

use SshManager\Tests\Support\HostFactory;
use SshManager\Tests\Support\SshManagerTestCase;
use SshManager\Tests\Support\SshTestEnv;

/**
 * Ce que SSH Manager écrit dans son journal et dans ses exceptions : la commande et sa sortie en debug, le
 * journal phpseclib détaillé dans l'exception (getDebugLog). Le mot de passe de connexion n'y apparaît pas :
 * phpseclib le remplace lui-même dans son journal. Le point S1 (masquage des secrets) étendra ces vérifications.
 */
final class LogSecretsTest extends SshManagerTestCase {
    protected function setUp(): void {
        parent::setUp();
        $this->requireSshTarget();
    }

    private function assertNotInLogs(string $secret): void {
        foreach (\JeedomCoreFake::$logs as $entry) {
            $this->assertStringNotContainsString($secret, $entry['message']);
        }
    }

    public function testCommandAndOutputAreLoggedButNotThePassword(): void {
        $host = HostFactory::passwordHost(SshTestEnv::get('SSH_TEST_USER_PASS'), SshTestEnv::get('SSH_TEST_PASSWORD_PASS'));

        $this->runCommand($host, 'echo sortie-journal');

        $this->assertContains('[' . $host->getName() . '][commande] Command: echo sortie-journal', $this->logMessages('sshmanager', 'debug'));
        $this->assertCount(1, $this->logMessagesContaining('): sortie-journal', 'sshmanager', 'debug'));
        $this->assertNotInLogs(SshTestEnv::get('SSH_TEST_PASSWORD_PASS'));
    }

    public function testWrongPasswordIsNeitherLoggedNorInTheException(): void {
        $secret = 'secret-faux-a-ne-pas-journaliser';
        $host = HostFactory::passwordHost(SshTestEnv::get('SSH_TEST_USER_PASS'), $secret);

        try {
            \sshmanager::checkConnection($host->getId());
            $this->fail('sshmanager_authenticationException attendue');
        } catch (\sshmanager_authenticationException $exception) {
            $this->assertNotSame('', $exception->getDebugLog());
            $this->assertStringNotContainsString($secret, $exception->getDebugLog());
            $this->assertStringNotContainsString($secret, $exception->getMessage());
        }
        $this->assertNotInLogs($secret);
    }
}
