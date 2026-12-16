<?php

namespace SshManager\Tests\Unit;

use SshManager\Tests\Support\HostFactory;
use SshManager\Tests\Support\SshManagerTestCase;

/**
 * Caractérisation (v1.2.6, phpseclib 3) : configuration d'un hôte et appels refusés avant toute connexion.
 * Les échecs sont rendus par false ou une exception générique : le contrat (exceptions typées) les changera.
 */
final class ConfigurationTest extends SshManagerTestCase {
    public function testInvalidCommandTypeIsRejected(): void {
        $host = HostFactory::host([\sshmanager::CONFIG_HOST => '127.0.0.1']);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Invalid Command Type');

        \sshmanager::executeCmds($host->getId(), 42);
    }

    public function testEmptyCommandReturnsEmptyStringWithWarning(): void {
        $host = HostFactory::host([\sshmanager::CONFIG_HOST => '127.0.0.1']);

        $this->assertSame('', \sshmanager::executeCmds($host->getId(), '   ', 'Vide'));
        $this->assertContains('[hôte de test] Vide :: Empty command (string)', $this->logMessages('sshmanager', 'warning'));
    }

    public function testMissingAddressFailsWithErrorLog(): void {
        $host = HostFactory::host([\sshmanager::CONFIG_USERNAME => 'personne']);

        $this->assertFalse(\sshmanager::checkSSHConnection($host->getId()));
        $this->assertContains('[hôte de test] Host name or IP not defined', $this->logMessages('sshmanager', 'error'));
    }

    public function testMissingUsernameFailsWithErrorLog(): void {
        $host = HostFactory::host([\sshmanager::CONFIG_HOST => '127.0.0.1']);

        $this->assertFalse(\sshmanager::checkSSHConnection($host->getId()));
        $this->assertContains('[hôte de test] Username not defined', $this->logMessages('sshmanager', 'error'));
    }

    public function testMissingPasswordFailsWithErrorLog(): void {
        $host = HostFactory::host([
            \sshmanager::CONFIG_HOST => '127.0.0.1',
            \sshmanager::CONFIG_USERNAME => 'personne',
            \sshmanager::CONFIG_AUTH_METHOD => \sshmanager::AUTH_METHOD_PASSWORD,
        ]);

        $this->assertFalse(\sshmanager::checkSSHConnection($host->getId()));
        $this->assertContains('[hôte de test] Password not defined', $this->logMessages('sshmanager', 'error'));
    }

    public function testMissingKeyFailsWithErrorLog(): void {
        $host = HostFactory::host([
            \sshmanager::CONFIG_HOST => '127.0.0.1',
            \sshmanager::CONFIG_USERNAME => 'personne',
            \sshmanager::CONFIG_AUTH_METHOD => \sshmanager::AUTH_METHOD_SSH_KEY,
        ]);

        $this->assertFalse(\sshmanager::checkSSHConnection($host->getId()));
        $this->assertContains('[hôte de test] SSH Key not defined', $this->logMessages('sshmanager', 'error'));
    }

    /**
     * Méthode « agent » ou inconnue : refusée sans aucune ligne de journal (l'exception est avalée par
     * internalCheckSSHConnection).
     */
    public function testUnsupportedAuthMethodsFailSilently(): void {
        foreach (['agent', 'inconnue'] as $method) {
            \JeedomCoreFake::reset();
            $host = HostFactory::host([
                \sshmanager::CONFIG_HOST => '127.0.0.1',
                \sshmanager::CONFIG_USERNAME => 'personne',
                \sshmanager::CONFIG_AUTH_METHOD => $method,
            ]);

            $this->assertFalse(\sshmanager::checkSSHConnection($host->getId()), $method);
            $this->assertSame([], $this->logMessages('sshmanager', 'error'), $method);
        }
    }

    public function testRemoteHostsListsOnlyEnabledHosts(): void {
        $enabled = HostFactory::host([\sshmanager::CONFIG_HOST => '127.0.0.1'], 'actif');
        $disabled = HostFactory::host([\sshmanager::CONFIG_HOST => '127.0.0.1'], 'inactif');
        $disabled->setIsEnable(0);

        $this->assertSame([$enabled->getId() => 'actif'], \sshmanager::getRemoteHosts());
    }

    public function testTemplateCommandsAreLoadedAndSortedByName(): void {
        $commands = \sshmanager::getTemplateCommands();
        $sorted = $commands;
        ksort($sorted);

        $this->assertNotEmpty($commands);
        $this->assertSame(array_keys($sorted), array_keys($commands));
    }
}
