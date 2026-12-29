<?php

namespace SshManager\Tests\Integration;

use SshManager\Tests\Support\HostFactory;
use SshManager\Tests\Support\SshManagerTestCase;
use SshManager\Tests\Support\SshTestEnv;

/**
 * Mots-clés de l'hôte dans les commandes (#password#, #username#, #host#, #port#) : remplacés par leur valeur
 * protégée pour le shell, dans les commandes du plugin, et dans executeCmds() seulement avec placeholders: true.
 * Le log montre toujours la commande avec ses mots-clés. Une valeur d'action (#select#…) n'est jamais
 * interprétée comme un mot-clé.
 */
final class PlaceholderTest extends SshManagerTestCase {
    private string $marker;

    protected function setUp(): void {
        parent::setUp();
        $this->requireSshTarget();
        $this->marker = '/tmp/sshm-placeholder-' . bin2hex(random_bytes(4));
    }

    private static function passwordHost(): \sshmanager {
        return HostFactory::passwordHost(SshTestEnv::get('SSH_TEST_USER_PASS'), SshTestEnv::get('SSH_TEST_PASSWORD_PASS'));
    }

    private static function command(\sshmanager $host, string $type, string $subType, string $sshCommand): \sshmanagerCmd {
        $cmd = new \sshmanagerCmd();
        $cmd->setName('commande de test');
        $cmd->setEqLogic_id($host->getId());
        $cmd->setType($type);
        $cmd->setSubType($subType);
        $cmd->setConfiguration('ssh-command', $sshCommand);
        $cmd->save();
        return $cmd;
    }

    private function assertNotInLogs(string $secret): void {
        foreach (\JeedomCoreFake::$logs as $entry) {
            $this->assertStringNotContainsString($secret, $entry['message']);
        }
    }

    public function testHostPlaceholdersInAnInfoCommand(): void {
        $host = self::passwordHost();
        $cmd = self::command($host, 'info', 'string', "printf '%s %s %s' #username# #host# #port#");

        $expected = SshTestEnv::get('SSH_TEST_USER_PASS') . ' ' . SshTestEnv::get('SSH_TEST_HOST') . ' ' . SshTestEnv::get('SSH_TEST_PORT');
        $this->assertSame($expected, $cmd->execute());
        $cmd->refreshInfo();
        $this->assertSame($expected, $cmd->getLastValue(), 'rafraîchissement : mêmes mots-clés');
        $this->assertCount(2, $this->logMessagesContaining("Command: printf '%s %s %s' #username# #host# #port#", 'sshmanager', 'debug'));
    }

    public function testPasswordIsSentToSudoButNeverLogged(): void {
        $password = SshTestEnv::get('SSH_TEST_PASSWORD_SUDO');
        $host = HostFactory::passwordHost(SshTestEnv::get('SSH_TEST_USER_SUDO'), $password);
        $cmd = self::command($host, 'info', 'string', "echo #password# | sudo -S -p '' id -un");

        $this->assertSame('root', $cmd->execute());
        $this->assertCount(1, $this->logMessagesContaining("Command: echo #password# | sudo -S -p '' id -un", 'sshmanager', 'debug'));
        $this->assertNotInLogs($password);
    }

    public function testActionValueIsNeverReadAsAPlaceholder(): void {
        $host = self::passwordHost();
        // Valeur de la liste écrite par l'administrateur, qui contient un mot-clé : insérée telle quelle, une seule passe.
        $cmd = self::command($host, 'action', 'select', 'printf %s "#select#" > ' . $this->marker);
        $cmd->setConfiguration('listValue', '#password#|Mot de passe');

        $this->assertTrue($cmd->execute(['select' => '#password#']));

        $this->assertSame('#password#', $this->runCommand($host, 'cat ' . $this->marker . '; rm -f ' . $this->marker)->output);
        $this->assertNotInLogs(SshTestEnv::get('SSH_TEST_PASSWORD_PASS'));
    }

    public function testPasswordPlaceholderOnAKeyHostIsRejected(): void {
        $host = HostFactory::keyHost(SshTestEnv::get('SSH_TEST_USER_KEY'), SshTestEnv::get('SSH_TEST_KEY_ED25519'));
        $cmd = self::command($host, 'info', 'string', 'echo #password#');

        try {
            $cmd->execute();
            $this->fail('Exception attendue');
        } catch (\Exception $exception) {
            $this->assertSame('La commande SSH a été refusée, sans être lancée (voir le log du plugin)', $exception->getMessage());
        }
        $this->assertSame(
            ['[' . $host->getName() . '][commande de test] Command rejected: #password# used but the host has no password (SSH key authentication)'],
            $this->logMessages('sshmanager', 'warning')
        );
        $this->assertSame([], $this->logMessagesContaining('Opening SSH connection'), 'aucune connexion ouverte');
    }

    public function testExecuteCmdsReplacesPlaceholdersOnlyWhenAsked(): void {
        $host = self::passwordHost();

        $kept = \sshmanager::executeCmds($host->getId(), ['brut' => "printf %s '#username#'"]);
        $replaced = \sshmanager::executeCmds($host->getId(), ['mot-clé' => 'printf %s #username#'], placeholders: true);

        $this->assertSame('#username#', $kept['brut']->output);
        $this->assertSame(SshTestEnv::get('SSH_TEST_USER_PASS'), $replaced['mot-clé']->output);
    }

    public function testClientSecretsAreSentProtectedButNeverLogged(): void {
        $host = self::passwordHost();
        // Apostrophe, espace et métacaractères : la valeur reste un seul argument, jamais interprétée par le shell.
        $secret = "s3cr'et \$(touch " . $this->marker . ') ;x';

        $results = \sshmanager::executeCmds($host->getId(), ['secret' => 'printf %s #nutpassword#'], secrets: ['#nutpassword#' => $secret]);

        $this->assertSame($secret, $results['secret']->output);
        $this->assertCount(1, $this->logMessagesContaining('Command: printf %s #nutpassword#', 'sshmanager', 'debug'));
        $this->assertFalse($this->runCommand($host, 'test -e ' . escapeshellarg($this->marker))->isSuccess(), 'valeur exécutée');
        // La sortie de la commande, journalisée elle aussi, contient ici le secret : on ne vérifie que la commande.
        foreach ($this->logMessagesContaining('Command:', 'sshmanager', 'debug') as $message) {
            $this->assertStringNotContainsString('s3cr', $message);
        }
    }

    public function testInvalidSecretKeywordRejectsTheCall(): void {
        $host = self::passwordHost();

        foreach (['nutpassword', '#NutPassword#', '#password#', '#select#'] as $keyword) {
            try {
                \sshmanager::executeCmds($host->getId(), ['secret' => 'true'], secrets: [$keyword => 'x']);
                $this->fail('sshmanager_configurationException attendue pour ' . $keyword);
            } catch (\sshmanager_configurationException $exception) {
                $this->assertSame('Invalid secret keyword: ' . $keyword . ' (expected #name#, lowercase, not a host or action keyword)', $exception->getMessage());
            }
        }
        $this->assertSame([], $this->logMessagesContaining('Opening SSH connection'), 'aucune connexion ouverte');
    }
}
