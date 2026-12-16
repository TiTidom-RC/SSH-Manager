<?php

namespace SshManager\Tests\Integration;

use SshManager\Tests\Support\HostFactory;
use SshManager\Tests\Support\SshManagerTestCase;
use SshManager\Tests\Support\SshTestEnv;

/**
 * Caractérisation (v1.2.6, phpseclib 3) : commandes info et action du plugin (sshmanagerCmd).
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
            \sshmanager::executeCmds($this->host->getId(), 'rm -f ' . escapeshellarg($this->marker) . ' ' . escapeshellarg($this->marker . '-injection'));
        }
        parent::tearDown();
    }

    private function command(string $type, string $subType, string $sshCommand): \sshmanagerCmd {
        $cmd = new \sshmanagerCmd();
        $cmd->setName('commande de test');
        $cmd->setEqLogic_id($this->host->getId());
        $cmd->setType($type);
        $cmd->setSubType($subType);
        $cmd->setConfiguration('ssh-command', $sshCommand);
        $cmd->save();
        return $cmd;
    }

    private function remoteFile(string $path): string {
        return \sshmanager::executeCmds($this->host->getId(), 'cat ' . escapeshellarg($path) . ' 2>/dev/null; true');
    }

    public function testInfoCommandReturnsOutputAndRefreshUpdatesValue(): void {
        $cmd = $this->command('info', 'string', 'echo valeur-info');

        $this->assertSame('valeur-info', $cmd->execute());
        $cmd->refreshInfo();
        $this->assertSame('valeur-info', $cmd->getLastValue());
    }

    public function testSliderValueIsSubstituted(): void {
        $cmd = $this->command('action', 'slider', 'echo #slider# > ' . $this->marker);

        $this->assertTrue($cmd->execute(['slider' => 42]));
        $this->assertSame('42', $this->remoteFile($this->marker));
    }

    public function testMessageValueCanInjectShellCommands(): void {
        $cmd = $this->command('action', 'message', 'echo #message#');

        $this->assertTrue($cmd->execute(['title' => '', 'message' => 'texte; touch ' . $this->marker . '-injection']));
        $this->assertSame('oui', \sshmanager::executeCmds($this->host->getId(), 'test -f ' . escapeshellarg($this->marker . '-injection') . ' && echo oui'));
    }

    public function testEmptyMessageAndTitleAreRejected(): void {
        $cmd = $this->command('action', 'message', 'echo #message#');

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Le message et le sujet ne peuvent pas être vide');

        $cmd->execute(['title' => '', 'message' => '']);
    }
}
