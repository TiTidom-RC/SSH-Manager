<?php

namespace SshManager\Tests\Integration;

use SshManager\Tests\Support\HostFactory;
use SshManager\Tests\Support\SshManagerTestCase;
use SshManager\Tests\Support\SshTestEnv;

/**
 * Commandes info et action du plugin (sshmanagerCmd). Une valeur info n'est publiée que si sa commande se
 * termine avec le code de retour 0 ; une action en échec lève une erreur.
 * Les valeurs #message#, #title#, #slider# et #select# sont insérées telles quelles dans la commande shell :
 * une valeur peut y ajouter ses propres commandes (point S6, échappement).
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
        $this->assertStringStartsWith('[' . $this->host->getName() . '][commande de test] Commande terminée avec le code de retour 1 (cat: /fichier/absent: ', $warnings[0]);
        $this->assertStringEndsWith(') : valeur non mise à jour', $warnings[0]);
    }

    public function testExpectedNonZeroExitIsPublishedWithOrTrue(): void {
        $cmd = $this->command('info', 'numeric', 'grep -c motif /dev/null || true');

        $cmd->refreshInfo();

        $this->assertSame('0', $cmd->getLastValue());
    }

    public function testRefreshAllInfoPublishesEachCommandOfTheBatch(): void {
        $ok = $this->command('info', 'string', 'echo un', 'premiere');
        $failing = $this->command('info', 'string', 'sshm-exit 2', 'deuxieme');
        $other = $this->command('info', 'string', 'echo trois', 'troisieme');

        $this->host->refreshAllInfo();

        $this->assertSame('un', $ok->getLastValue());
        $this->assertSame('trois', $other->getLastValue());
        $this->assertNotSame('code 2', $failing->getLastValue());
        $this->assertCount(1, $this->logMessagesContaining('[deuxieme] Commande terminée avec le code de retour 2', 'sshmanager', 'warning'));
        $this->assertCount(1, $this->logMessagesContaining('Opening SSH connection', 'sshmanager', 'debug'));
        $this->assertContains('[' . $this->host->getName() . '] Connections closed', $this->logMessages('sshmanager', 'debug'));
    }

    public function testSliderValueIsSubstituted(): void {
        $cmd = $this->command('action', 'slider', 'echo #slider# > ' . $this->marker);

        $this->assertTrue($cmd->execute(['slider' => 42]));
        $this->assertSame('42', $this->runCommand($this->host, 'cat ' . escapeshellarg($this->marker))->output);
    }

    public function testFailingActionThrows(): void {
        $cmd = $this->command('action', 'other', 'sshm-exit 1');

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Commande terminée avec le code de retour 1');

        $cmd->execute([]);
    }

    public function testMessageValueCanInjectShellCommands(): void {
        $cmd = $this->command('action', 'message', 'echo #message#');

        $this->assertTrue($cmd->execute(['title' => '', 'message' => 'texte; touch ' . $this->marker . '-injection']));
        $this->assertTrue($this->runCommand($this->host, 'test -f ' . escapeshellarg($this->marker . '-injection'))->isSuccess());
    }

    public function testEmptyMessageAndTitleAreRejected(): void {
        $cmd = $this->command('action', 'message', 'echo #message#');

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Le message et le sujet ne peuvent pas être vide');

        $cmd->execute(['title' => '', 'message' => '']);
    }
}
