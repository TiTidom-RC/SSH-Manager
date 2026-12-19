<?php

namespace SshManager\Tests\Integration;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use phpseclib4\Net\SSH2;
use SshManager\Tests\Support\HostFactory;
use SshManager\Tests\Support\SshManagerTestCase;
use SshManager\Tests\Support\SshTestEnv;

/**
 * Option « Débogage SSH » : les constantes de phpseclib ne sont définies que si l'option est active, à
 * la première connexion ; le journal est écrit dans le log (debug) à chaque fermeture au niveau simple, après un
 * échec seulement au niveau complet. Les constantes étant globales au processus, chaque niveau actif est testé
 * dans un processus séparé ; le processus principal des tests reste sans journal.
 */
final class SshDebugTest extends SshManagerTestCase {
    protected function setUp(): void {
        parent::setUp();
        $this->requireSshTarget();
    }

    private static function host(): \sshmanager {
        return HostFactory::passwordHost(SshTestEnv::get('SSH_TEST_USER_PASS'), SshTestEnv::get('SSH_TEST_PASSWORD_PASS'));
    }

    private static function enable(string $level): void {
        \config::save(\sshmanager::CONFIG_SSH_DEBUG, $level, 'sshmanager');
    }

    /**
     * @return list<string>
     */
    private function sshDebugLogs(): array {
        return $this->logMessagesContaining('SSH debug log:', 'sshmanager', 'debug');
    }

    public function testDisabledByDefault(): void {
        $host = self::host();
        $this->runCommand($host, 'true');
        \sshmanager::readFile($host->getId(), '/etc/hostname');
        \sshmanager::closeConnection($host->getId());

        $this->assertFalse(defined('NET_SSH2_LOGGING'));
        $this->assertFalse(defined('NET_SFTP_LOGGING'));
        $this->assertSame([], $this->sshDebugLogs());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testSimpleLevelIsWrittenAtEachCloseWithoutContent(): void {
        self::enable(\sshmanager::SSH_DEBUG_SIMPLE);
        $host = self::host();

        $this->runCommand($host, 'echo contenu-a-ne-pas-journaliser');
        \sshmanager::readFile($host->getId(), '/etc/hostname');
        \sshmanager::closeConnection($host->getId());

        $this->assertSame(SSH2::LOG_SIMPLE, NET_SSH2_LOGGING);
        $this->assertSame(SSH2::LOG_SIMPLE, NET_SFTP_LOGGING);
        $logs = $this->sshDebugLogs();
        $this->assertCount(2, $logs, 'une connexion SSH et une connexion SFTP fermées');
        foreach ($logs as $log) {
            $this->assertStringStartsWith('[' . $host->getName() . '] SSH debug log:', $log);
            $this->assertStringContainsString('-> SSH_MSG_KEXINIT', $log);
            $this->assertStringContainsString('since last: ', $log);
            $this->assertStringNotContainsString('contenu-a-ne-pas-journaliser', $log);
        }
        $this->assertCount(1, array_filter($logs, fn (string $log) => strpos($log, '-> SSH_FXP_') !== false));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testComplexLevelIsWrittenOnlyAfterAFailure(): void {
        self::enable(\sshmanager::SSH_DEBUG_COMPLEX);
        $host = self::host();

        $this->runCommand($host, 'echo succes');
        \sshmanager::closeConnection($host->getId());
        $this->assertSame(SSH2::LOG_COMPLEX, NET_SSH2_LOGGING);
        $this->assertSame([], $this->sshDebugLogs(), 'aucun échec : rien écrit');

        // Marqueur de 40 caractères : la colonne texte du vidage est coupée tous les 16 octets, au moins une ligne
        // entière en est faite.
        $marker = str_repeat('Z', 40);
        $this->assertSame(\sshmanager_commandStatus::TimedOut, $this->runCommand($host, 'sshm-sleep 5 # ' . $marker, 1)->status);
        $logs = $this->sshDebugLogs();
        $this->assertCount(1, $logs, 'délai dépassé : journal écrit une fois');
        $this->assertStringContainsString(str_repeat('Z', 16), $logs[0], 'contenu des échanges (commande envoyée)');
        $this->assertMatchesRegularExpression('/^00000000  /m', $logs[0], 'vidage hexadécimal');

        $wrongPassword = 'mot-de-passe-faux-du-journal';
        $wrong = HostFactory::passwordHost(SshTestEnv::get('SSH_TEST_USER_PASS'), $wrongPassword);
        try {
            \sshmanager::checkConnection($wrong->getId());
            $this->fail('sshmanager_authenticationException attendue');
        } catch (\sshmanager_authenticationException) {
        }
        $logs = $this->sshDebugLogs();
        $this->assertCount(2, $logs, 'authentification refusée : journal écrit');
        $this->assertStringContainsString('<- SSH_MSG_USERAUTH_FAILURE', $logs[1]);
        $this->assertStringNotContainsString($wrongPassword, $logs[1], 'phpseclib remplace lui-même le mot de passe');
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testConstantAlreadyDefinedByAnotherPluginDisablesTheLog(): void {
        define('NET_SSH2_LOGGING', SSH2::LOG_COMPLEX);
        self::enable(\sshmanager::SSH_DEBUG_SIMPLE);
        $host = self::host();

        $this->runCommand($host, 'true');
        $this->runCommand($host, 'true');
        \sshmanager::closeConnection($host->getId());

        $this->assertSame(
            ['SSH debug disabled: NET_SSH2_LOGGING already defined by another plugin (value 2)'],
            $this->logMessages('sshmanager', 'warning'),
            'signalé une seule fois par processus'
        );
        $this->assertSame([], $this->sshDebugLogs());
        $this->assertFalse(defined('NET_SFTP_LOGGING'));
    }
}
