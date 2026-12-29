<?php

namespace SshManager\Tests\Support;

/**
 * Crée des hôtes SSH Manager dans le registre du faux Core, comme un utilisateur les configure.
 * Les méthodes preSave, postSave… ne sont pas appelées (voir eqLogic::save du faux Core).
 */
final class HostFactory {
    /**
     * Hôte dont la configuration est donnée telle quelle (clés de sshmanager::CONFIG_*).
     *
     * @param array<string, mixed> $configuration
     */
    public static function host(array $configuration, string $name = 'hôte de test'): \sshmanager {
        $host = new \sshmanager();
        $host->setName($name);
        $host->setEqType_name('sshmanager');
        $host->setIsEnable(1);
        foreach ($configuration as $key => $value) {
            $host->setConfiguration($key, $value);
        }
        $host->save();
        return $host;
    }

    /**
     * Hôte ssh-test avec authentification par mot de passe.
     *
     * @param array<string, mixed> $overrides
     */
    public static function passwordHost(string $username, string $password, array $overrides = []): \sshmanager {
        return self::host(array_merge(self::target(), [
            \sshmanager::CONFIG_AUTH_METHOD => \sshmanager::AUTH_METHOD_PASSWORD,
            \sshmanager::CONFIG_USERNAME => $username,
            \sshmanager::CONFIG_PASSWORD => $password,
        ], $overrides), 'ssh-test ' . $username);
    }

    /**
     * Hôte ssh-test avec authentification par clé (contenu du fichier de clé privée, comme collé dans le plugin).
     *
     * @param array<string, mixed> $overrides
     */
    public static function keyHost(string $username, string $keyFile, string $passphrase = '', array $overrides = []): \sshmanager {
        $key = file_get_contents($keyFile);
        if ($key === false) {
            throw new \RuntimeException('Clé illisible : ' . $keyFile);
        }
        return self::host(array_merge(self::target(), [
            \sshmanager::CONFIG_AUTH_METHOD => \sshmanager::AUTH_METHOD_SSH_KEY,
            \sshmanager::CONFIG_USERNAME => $username,
            \sshmanager::CONFIG_SSH_KEY => $key,
            \sshmanager::CONFIG_SSH_PASSPHRASE => $passphrase,
        ], $overrides), 'ssh-test ' . $username . ' ' . basename($keyFile));
    }

    /**
     * @return array<string, string>
     */
    private static function target(): array {
        return [
            \sshmanager::CONFIG_HOST => SshTestEnv::get('SSH_TEST_HOST'),
            \sshmanager::CONFIG_PORT => SshTestEnv::get('SSH_TEST_PORT'),
        ];
    }
}
