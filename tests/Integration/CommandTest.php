<?php

namespace SshManager\Tests\Integration;

use SshManager\Tests\Support\HostFactory;
use SshManager\Tests\Support\SshManagerTestCase;
use SshManager\Tests\Support\SshTestEnv;

/**
 * Commandes info et action du plugin (sshmanagerCmd). Une valeur info n'est publiée que si sa commande se
 * termine avec le code de retour 0 ; une action en échec lève une erreur.
 * Valeurs d'une action (point S6) : #slider# n'accepte qu'un nombre et #select# qu'une valeur de la liste de la commande ;
 * #title#, #message# et #color# (texte libre) sont refusés.
 */
final class CommandTest extends SshManagerTestCase {
    private \sshmanager $host;
    private string $marker;

    protected function setUp(): void {
        parent::setUp();
        $this->requireSshTarget();
        $this->host = HostFactory::passwordHost(SshTestEnv::get('SSH_TEST_USER_PASS'), SshTestEnv::get('SSH_TEST_PASSWORD_PASS'));
        $this->marker = '/tmp/sshm-cmd-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void {
        if (isset($this->host)) {
            $this->runCommand($this->host, 'rm -f ' . escapeshellarg($this->marker) . ' ' . escapeshellarg($this->marker . '-injection'));
        }
        parent::tearDown();
    }

    private function command(string $type, string $subType, string $sshCommand, string $name = 'commande de test'): \sshmanagerCmd {
        $cmd = new \sshmanagerCmd();
        $cmd->setName($name);
        $cmd->setEqLogic_id($this->host->getId());
        $cmd->setType($type);
        $cmd->setSubType($subType);
        $cmd->setConfiguration('ssh-command', $sshCommand);
        $cmd->save();
        return $cmd;
    }

    public function testInfoCommandReturnsTrimmedOutputAndRefreshPublishesIt(): void {
        $cmd = $this->command('info', 'string', "printf '  valeur-info  \\n'");

        $this->assertSame('valeur-info', $cmd->execute());
        $cmd->refreshInfo();
        $this->assertSame('valeur-info', $cmd->getLastValue());
    }

    public function testFailingInfoCommandKeepsItsValueWithAWarning(): void {
        $cmd = $this->command('info', 'string', 'echo ancienne');
        $cmd->refreshInfo();
        $cmd->setConfiguration('ssh-command', 'cat /fichier/absent');

        $cmd->refreshInfo();

        $this->assertSame('ancienne', $cmd->getLastValue());
        $warnings = $this->logMessages('sshmanager', 'warning');
        $this->assertCount(1, $warnings);
        $this->assertStringStartsWith('[' . $this->host->getName() . '][commande de test] Command exited with code 1 (stderr: cat: /fichier/absent: ', $warnings[0]);
        $this->assertStringEndsWith('), value not updated', $warnings[0]);
    }
    public function testExpectedNonZeroExitIsPublishedWithOrTrue(): void {
        $cmd = $this->command('info', 'numeric', 'grep -c motif /dev/null || true');

        $cmd->refreshInfo();

        $this->assertSame('0', $cmd->getLastValue());
    }

    /**
     * Modèle « Service Status » : l'état d'un service arrêté ou inexistant est publié comme celui d'un service actif.
     */
    public function testServiceStatusTemplatePublishesTheStateOfAStoppedService(): void {
        $template = \sshmanager::getTemplateCommands()['service_status']['command'];

        foreach (['ssh' => 'active', 'systemd-reboot' => 'inactive', 'sshm-inexistant' => 'inactive'] as $service => $state) {
            $cmd = $this->command('info', 'string', str_replace('#service_name#', $service, $template), $service);
            $cmd->refreshInfo();
            $this->assertSame($state, $cmd->getLastValue(), $service);
        }
        $this->assertSame([], $this->logMessages('sshmanager', 'warning'));
    }

    public function testRefreshAllInfoPublishesEachCommandOfTheBatch(): void {
        $ok = $this->command('info', 'string', 'echo un', 'premiere');
        $failing = $this->command('info', 'string', 'sshm-exit 2', 'deuxieme');
        $other = $this->command('info', 'string', 'echo trois', 'troisieme');

        $this->host->refreshAllInfo();

        $this->assertSame('un', $ok->getLastValue());
        $this->assertSame('trois', $other->getLastValue());
        $this->assertNotSame('code 2', $failing->getLastValue());
        $this->assertCount(1, $this->logMessagesContaining('[deuxieme] Command exited with code 2', 'sshmanager', 'warning'));
        $this->assertCount(1, $this->logMessagesContaining('Opening SSH connection', 'sshmanager', 'debug'));
        $this->assertContains('[' . $this->host->getName() . '] SSH and SFTP connections closed', $this->logMessages('sshmanager', 'debug'));
    }

    public function testSliderValueIsSubstituted(): void {
        $cmd = $this->command('action', 'slider', 'echo #slider# > ' . $this->marker);

        $this->assertTrue($cmd->execute(['slider' => 42]));
        $this->assertSame('42', $this->runCommand($this->host, 'cat ' . escapeshellarg($this->marker))->output);
    }

    public function testFailingActionShowsATranslatedErrorAndLogsOnceInEnglish(): void {
        $cmd = $this->command('action', 'other', 'sshm-exit 1');

        try {
            $cmd->execute([]);
            $this->fail('Exception attendue');
        } catch (\Exception $exception) {
            $this->assertSame('La commande SSH a échoué : code de retour 1', $exception->getMessage());
        }
        $this->assertSame(['[' . $this->host->getName() . '][commande de test] Command exited with code 1'], $this->logMessages('sshmanager', 'warning'));
        $this->assertSame([], $this->logMessages('sshmanager', 'error'));
    }

    public function testRefreshCommandRefreshesItsTarget(): void {
        $target = $this->command('info', 'string', 'echo cible', 'cible');
        $refresh = $this->command('action', 'other', '', 'rafraichir cible');
        $refresh->setConfiguration('cmdType', 'refresh');
        $refresh->setConfiguration('cmdToRefresh', $target->getId());

        $this->assertTrue($refresh->execute([]));
        $this->assertSame('cible', $target->getLastValue());
    }

    public function testRefreshCommandWithoutTargetRunsNothing(): void {
        $refresh = $this->command('action', 'other', 'touch ' . $this->marker, 'rafraichir sans cible');
        $refresh->setConfiguration('cmdType', 'refresh');
        $refresh->setConfiguration('cmdToRefresh', '999999');

        try {
            $refresh->execute([]);
            $this->fail('Exception attendue');
        } catch (\Exception $exception) {
            $this->assertSame('Commande à rafraîchir introuvable', $exception->getMessage());
        }
        $this->assertSame(['[' . $this->host->getName() . '][rafraichir sans cible] Refresh target command missing'], $this->logMessages('sshmanager', 'warning'));
        $this->assertFalse($this->runCommand($this->host, 'test -e ' . escapeshellarg($this->marker))->isSuccess());
    }

    public function testRefreshCommandReportsATargetNotUpdated(): void {
        $target = $this->command('info', 'string', 'sshm-exit 2', 'cible');
        $refresh = $this->command('action', 'other', '', 'rafraichir cible');
        $refresh->setConfiguration('cmdType', 'refresh');
        $refresh->setConfiguration('cmdToRefresh', $target->getId());

        try {
            $refresh->execute([]);
            $this->fail('Exception attendue');
        } catch (\Exception $exception) {
            $this->assertSame('Commande cible non mise à jour. La commande SSH a échoué : code de retour 2', $exception->getMessage());
        }
        $this->assertSame(['[' . $this->host->getName() . '][cible] Command exited with code 2, value not updated'], $this->logMessages('sshmanager', 'warning'));
    }

    public function testRefreshAllReportsTheCommandsNotUpdated(): void {
        $ok = $this->command('info', 'string', 'echo un', 'premiere');
        $this->command('info', 'string', 'sshm-exit 2', 'deuxieme');
        $refreshAll = $this->command('action', 'other', '', 'Rafraichir');
        $refreshAll->setLogicalId('refresh');

        try {
            $refreshAll->execute([]);
            $this->fail('Exception attendue');
        } catch (\Exception $exception) {
            $this->assertSame('Commandes non mises à jour : deuxieme — La commande SSH a échoué : code de retour 2', $exception->getMessage());
        }
        $this->assertSame('un', $ok->getLastValue(), 'les autres valeurs sont mises à jour');
    }

    public function testScheduledRefreshFailureStaysAWarning(): void {
        $target = $this->command('info', 'string', 'sshm-exit 2', 'cible');
        $refresh = $this->command('action', 'other', '', 'rafraichir cible');
        $refresh->setConfiguration('cmdType', 'refresh');
        $refresh->setConfiguration('cmdToRefresh', $target->getId());

        \sshmanager::cronCmd(['cmd_id' => $refresh->getId()]);

        $this->assertSame(['[' . $this->host->getName() . '][cible] Command exited with code 2, value not updated'], $this->logMessages('sshmanager', 'warning'));
        $this->assertSame([], $this->logMessages('sshmanager', 'error'));
    }

    public function testScheduledActionFailureIsAnError(): void {
        $action = $this->command('action', 'other', 'sshm-exit 1', 'action programmee');

        \sshmanager::cronCmd(['cmd_id' => $action->getId()]);

        $this->assertCount(1, $this->logMessagesContaining('Scheduled run failed (error: La commande SSH a échoué : code de retour 1)', 'sshmanager', 'error'));
    }

    /**
     * Commande refusée sans être lancée : erreur traduite, avertissement attendu, aucune connexion ouverte.
     *
     * @param array<string, mixed> $options
     */
    private function assertRejected(\sshmanagerCmd $cmd, array $options, string $warning): void {
        try {
            $cmd->execute($options);
            $this->fail('Exception attendue');
        } catch (\Exception $exception) {
            $this->assertSame('La commande SSH a été refusée, sans être lancée (voir le log du plugin)', $exception->getMessage());
        }
        $this->assertContains('[' . $this->host->getName() . '][' . $cmd->getName() . '] Command rejected: ' . $warning, $this->logMessages('sshmanager', 'warning'));
        $this->assertSame([], $this->logMessagesContaining('Opening SSH connection'), 'aucune connexion ouverte');
    }

    public function testInvalidSliderValueIsRejected(): void {
        $cmd = $this->command('action', 'slider', 'echo #slider# > ' . $this->marker);

        foreach (['50; touch ' . $this->marker . '-injection', 'a[$(touch ' . $this->marker . '-injection)]', '', '1e3'] as $value) {
            $this->assertRejected($cmd, ['slider' => $value], 'invalid slider value "' . $value . '" (expected a number)');
        }
        $this->assertTrue($cmd->execute(['slider' => '-0.5']));
        $this->assertSame('-0.5', $this->runCommand($this->host, 'cat ' . escapeshellarg($this->marker))->output);
        $this->assertFalse($this->runCommand($this->host, 'test -e ' . escapeshellarg($this->marker . '-injection'))->isSuccess(), 'valeur exécutée');
    }

    public function testSelectValueMustBeInTheListOfTheCommand(): void {
        $cmd = $this->command('action', 'select', 'echo #select# > ' . $this->marker);
        $cmd->setConfiguration('listValue', 'restart|Redémarrer;stop|Arrêter');

        $this->assertRejected($cmd, ['select' => 'restart; touch ' . $this->marker . '-injection'], 'invalid select value "restart; touch ' . $this->marker . '-injection" (not in the list of the command)');
        $this->assertRejected($cmd, ['select' => 'Redémarrer'], 'invalid select value "Redémarrer" (not in the list of the command)');
        $this->assertTrue($cmd->execute(['select' => 'stop']));
        $this->assertSame('stop', $this->runCommand($this->host, 'cat ' . escapeshellarg($this->marker))->output);
        $this->assertFalse($this->runCommand($this->host, 'test -e ' . escapeshellarg($this->marker . '-injection'))->isSuccess(), 'valeur exécutée');
    }

    public function testFreeTextActionValuesAreRejected(): void {
        foreach (['#message#' => 'message', '#title#' => 'message', '#color#' => 'color'] as $keyword => $subType) {
            $cmd = $this->command('action', $subType, 'echo ' . $keyword, 'commande ' . $subType . ' ' . $keyword);
            $this->assertRejected($cmd, ['title' => 'Titre', 'message' => 'Message', 'color' => '#ff0000'], $keyword . ' is not supported (action values: #slider# and #select# only)');
        }
    }

    public function testActionWithoutValueKeywordRunsWhateverItsSubType(): void {
        $cmd = $this->command('action', 'message', 'echo sans-valeur > ' . $this->marker);

        $this->assertTrue($cmd->execute(['title' => 'Titre', 'message' => 'Message']));
        $this->assertSame('sans-valeur', $this->runCommand($this->host, 'cat ' . escapeshellarg($this->marker))->output);
    }
}