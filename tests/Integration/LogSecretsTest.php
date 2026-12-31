<?php

namespace SshManager\Tests\Integration;

use SshManager\Tests\Support\HostFactory;
use SshManager\Tests\Support\SshManagerTestCase;
use SshManager\Tests\Support\SshTestEnv;

/**
 * Ce que SSH Manager écrit dans son journal et dans ses exceptions : la commande et sa sortie en debug, jamais le
 * mot de passe de connexion. Le débogage SSH (option du plugin, désactivée par défaut) est testé par
 * SshDebugTest.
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

    /** Mots de passe écrits dans une commande, son résultat et sa sortie d'erreur : masqués dans le log, jamais dans ce qui est envoyé et rendu */
    public function testSecretsOfACommandAreMaskedInTheLogOnly(): void {
        $host = HostFactory::passwordHost(SshTestEnv::get('SSH_TEST_USER_PASS'), SshTestEnv::get('SSH_TEST_PASSWORD_PASS'));

        $results = \sshmanager::executeCmds($host->getId(), ['commande' => "printf 'a\\npass=%s\\n' zq1; printf 'b\\npass=%s\\n' zq2 >&2; echo --password=zq3 http://moi:zq4@nas.local"]);

        $this->assertSame("a\npass=zq1\n--password=zq3 http://moi:zq4@nas.local", $results['commande']->output);
        $this->assertSame("b\npass=zq2", trim($results['commande']->errorOutput));
        foreach (['pass=zq1', 'pass=zq2', 'zq3', 'zq4'] as $secret) {
            $this->assertNotInLogs($secret);
        }
        $this->assertCount(1, $this->logMessagesContaining('): a\npass=sEcReT\n--password=sEcReT http://uSeR:sEcReT@nas.local', 'sshmanager', 'debug'));
    }

    public function testWrongPasswordIsNeitherLoggedNorInTheException(): void {
        $secret = 'secret-faux-a-ne-pas-journaliser';
        $host = HostFactory::passwordHost(SshTestEnv::get('SSH_TEST_USER_PASS'), $secret);

        try {
            \sshmanager::checkConnection($host->getId());
            $this->fail('sshmanager_authenticationException attendue');
        } catch (\sshmanager_authenticationException $exception) {
            $this->assertStringNotContainsString($secret, $exception->getMessage());
        }
        $this->assertNotInLogs($secret);
    }
}
