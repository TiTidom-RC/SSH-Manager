<?php

namespace SshManager\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use SshManager\Tests\Support\HostFactory;
use SshManager\Tests\Support\SshManagerTestCase;

/**
 * Configuration d'un hôte et demandes refusées avant toute connexion : exception de configuration,
 * journalisée une fois en warning (demande à revoir, pas une panne).
 */
final class ConfigurationTest extends SshManagerTestCase {
    private function assertConfigurationFailure(\sshmanager $host, string $message): void {
        try {
            \sshmanager::checkConnection($host->getId());
            $this->fail('sshmanager_configurationException attendue');
        } catch (\sshmanager_configurationException $exception) {
            $this->assertSame($message, $exception->getMessage());
            $this->assertSame((int) $host->getId(), $exception->getHostId());
            $this->assertSame($host->getName(), $exception->getHostName());
        }
        $this->assertSame(['[' . $host->getName() . '] ' . $message], $this->logMessages('sshmanager', 'warning'));
        $this->assertSame([], $this->logMessages('sshmanager', 'error'));
    }

    public function testMissingAddressIsRejected(): void {
        $host = HostFactory::host([\sshmanager::CONFIG_USERNAME => 'personne']);

        $this->assertConfigurationFailure($host, "Adresse IP ou nom d'hôte non configuré");
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidPorts(): array {
        return ['texte' => ['ssh'], 'zéro' => ['0'], 'trop grand' => ['65536'], 'décimal' => ['22.5']];
    }

    #[DataProvider('invalidPorts')]
    public function testInvalidPortIsRejected(string $port): void {
        $host = HostFactory::host([\sshmanager::CONFIG_HOST => '127.0.0.1', \sshmanager::CONFIG_PORT => $port]);

        $this->assertConfigurationFailure($host, 'Port invalide : nombre entier de 1 à 65535 attendu');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidTimeouts(): array {
        return ['texte' => ['long'], 'zéro' => ['0'], 'négatif' => ['-5']];
    }

    #[DataProvider('invalidTimeouts')]
    public function testInvalidTimeoutIsRejected(string $timeout): void {
        $host = HostFactory::host([\sshmanager::CONFIG_HOST => '127.0.0.1', \sshmanager::CONFIG_TIMEOUT => $timeout]);

        $this->assertConfigurationFailure($host, 'Délai invalide : nombre entier de secondes, au moins 1, attendu');
    }

    public function testMissingUsernameIsRejected(): void {
        $host = HostFactory::host([\sshmanager::CONFIG_HOST => '127.0.0.1']);

        $this->assertConfigurationFailure($host, "Nom d'utilisateur non configuré");
    }

    public function testMissingPasswordIsRejected(): void {
        $host = HostFactory::host([
            \sshmanager::CONFIG_HOST => '127.0.0.1',
            \sshmanager::CONFIG_USERNAME => 'personne',
            \sshmanager::CONFIG_AUTH_METHOD => \sshmanager::AUTH_METHOD_PASSWORD,
        ]);

        $this->assertConfigurationFailure($host, 'Mot de passe non configuré');
    }

    public function testMissingKeyIsRejected(): void {
        $host = HostFactory::host([
            \sshmanager::CONFIG_HOST => '127.0.0.1',
            \sshmanager::CONFIG_USERNAME => 'personne',
            \sshmanager::CONFIG_AUTH_METHOD => \sshmanager::AUTH_METHOD_SSH_KEY,
        ]);

        $this->assertConfigurationFailure($host, 'Clé SSH non configurée');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unsupportedAuthMethods(): array {
        return ['agent' => ['agent'], 'inconnue' => ['inconnue']];
    }

    #[DataProvider('unsupportedAuthMethods')]
    public function testUnsupportedAuthMethodIsRejected(string $method): void {
        $host = HostFactory::host([
            \sshmanager::CONFIG_HOST => '127.0.0.1',
            \sshmanager::CONFIG_USERNAME => 'personne',
            \sshmanager::CONFIG_AUTH_METHOD => $method,
        ]);

        $this->assertConfigurationFailure($host, "Méthode d'authentification non prise en charge : " . $method);
    }

    public function testUnreadableKeyIsAnAuthenticationFailure(): void {
        $host = HostFactory::host([
            \sshmanager::CONFIG_HOST => '127.0.0.1',
            \sshmanager::CONFIG_USERNAME => 'personne',
            \sshmanager::CONFIG_AUTH_METHOD => \sshmanager::AUTH_METHOD_SSH_KEY,
            \sshmanager::CONFIG_SSH_KEY => "-----BEGIN OPENSSH PRIVATE KEY-----\npas une clé\n-----END OPENSSH PRIVATE KEY-----",
        ]);

        $this->expectException(\sshmanager_authenticationException::class);
        $this->expectExceptionMessage('Clé SSH illisible : format non pris en charge ou phrase de passe fausse');

        \sshmanager::checkConnection($host->getId());
    }

    public function testEmptyBatchReturnsEmptyArrayWithoutConnecting(): void {
        $host = HostFactory::host([]);

        $this->assertSame([], \sshmanager::executeCmds($host->getId(), []));
        $this->assertSame([], \JeedomCoreFake::$logs);
    }

    public function testInvalidCallTimeoutIsRejected(): void {
        $host = HostFactory::host([\sshmanager::CONFIG_HOST => '127.0.0.1']);

        $this->expectException(\sshmanager_configurationException::class);
        $this->expectExceptionMessage('Délai de commande invalide : 0 (au moins 1 seconde)');

        \sshmanager::executeCmds($host->getId(), ['echo'], timeout: 0);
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

    public function testVersionIsTwo(): void {
        $this->assertSame(2, \sshmanager::VERSION);
    }
}
