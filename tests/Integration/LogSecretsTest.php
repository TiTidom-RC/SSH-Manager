<?php

namespace SshManager\Tests\Integration;

use SshManager\Tests\Support\HostFactory;
use SshManager\Tests\Support\SshManagerTestCase;
use SshManager\Tests\Support\SshTestEnv;

/**
 * Caractérisation (v1.2.6, phpseclib 3) : ce que SSH Manager écrit dans son journal.
 * La commande et sa sortie sont journalisées en debug ; une erreur pendant une commande recopie le journal
 * phpseclib détaillé (LOG_COMPLEX). Le mot de passe de connexion n'y apparaît pas : phpseclib le remplace
 * lui-même dans son journal. Le point S1 (masquage des secrets) étendra ces vérifications.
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

        \sshmanager::executeCmds($host->getId(), 'echo sortie-journal');

        $debug = $this->logMessages('sshmanager', 'debug');
        $this->assertContains('[' . $host->getName() . '] Cmd :: echo sortie-journal', $debug);
        $this->assertContains('[' . $host->getName() . '] Cmd Result :: sortie-journal', $debug);
        $this->assertNotInLogs(SshTestEnv::get('SSH_TEST_PASSWORD_PASS'));
    }

    public function testWrongPasswordIsNotLogged(): void {
        $host = HostFactory::passwordHost(SshTestEnv::get('SSH_TEST_USER_PASS'), 'secret-faux-a-ne-pas-journaliser');

        \sshmanager::checkSSHConnection($host->getId());

        $this->assertNotInLogs('secret-faux-a-ne-pas-journaliser');
    }

    public function testDetailedPhpseclibLogIsCopiedWithoutThePassword(): void {
        $host = HostFactory::passwordHost(SshTestEnv::get('SSH_TEST_USER_PASS'), SshTestEnv::get('SSH_TEST_PASSWORD_PASS'));

        try {
            \sshmanager::executeCmds($host->getId(), 'kill -9 $PPID');
        } catch (\SSHException $exception) {
        }

        $detailed = array_filter($this->logMessages('sshmanager', 'debug'), fn (string $message) => strpos($message, 'RuntimeEx Logs ::') !== false);
        $this->assertCount(1, $detailed);
        $this->assertNotInLogs(SshTestEnv::get('SSH_TEST_PASSWORD_PASS'));
    }
}
