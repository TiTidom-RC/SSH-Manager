<?php

namespace SshManager\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use SshManager\Tests\Support\HostFactory;
use SshManager\Tests\Support\SshManagerTestCase;
use SshManager\Tests\Support\SshTestEnv;

/**
 * Authentification par clé, dans les formats qu'un utilisateur colle. La clé PuTTY (.ppk) non chiffrée est
 * acceptée, alors que la FAQ utilisateur la dit non prise en charge : le point « clés PuTTY » de la 2.0 le
 * formalisera. Une phrase de passe absente ou fausse est une exception d'authentification.
 */
final class KeyAuthenticationTest extends SshManagerTestCase {
    protected function setUp(): void {
        parent::setUp();
        $this->requireSshTarget();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unencryptedKeys(): array {
        return [
            'OpenSSH ed25519' => ['SSH_TEST_KEY_ED25519'],
            'RSA PEM' => ['SSH_TEST_KEY_RSA_PEM'],
            'RSA PKCS#8' => ['SSH_TEST_KEY_RSA_PKCS8'],
            'PuTTY ed25519' => ['SSH_TEST_KEY_ED25519_PPK'],
        ];
    }

    #[DataProvider('unencryptedKeys')]
    public function testUnencryptedKeyConnects(string $keyVariable): void {
        $host = HostFactory::keyHost(SshTestEnv::get('SSH_TEST_USER_KEY'), SshTestEnv::get($keyVariable));

        \sshmanager::checkConnection($host->getId());
        $this->assertSame(SshTestEnv::get('SSH_TEST_USER_KEY'), $this->runCommand($host, 'id -un')->output);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function encryptedKeys(): array {
        return [
            'OpenSSH ed25519 chiffrée' => ['SSH_TEST_KEY_ED25519_ENC'],
            'RSA PEM chiffrée' => ['SSH_TEST_KEY_RSA_PEM_ENC'],
        ];
    }

    #[DataProvider('encryptedKeys')]
    public function testEncryptedKeyConnectsWithPassphrase(string $keyVariable): void {
        $host = HostFactory::keyHost(SshTestEnv::get('SSH_TEST_USER_KEYENC'), SshTestEnv::get($keyVariable), SshTestEnv::get('SSH_TEST_PASSPHRASE'));

        \sshmanager::checkConnection($host->getId());
        $this->assertSame(SshTestEnv::get('SSH_TEST_USER_KEYENC'), $this->runCommand($host, 'id -un')->output);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function wrongPassphrases(): array {
        return [
            'phrase absente' => ['', 'Clé SSH chiffrée : phrase de passe non configurée'],
            'phrase fausse' => ['phrase-fausse', 'Clé SSH illisible : format non pris en charge ou phrase de passe fausse'],
        ];
    }

    /**
     * Clé RSA PEM chiffrée : même comportement que la clé ed25519 chiffrée, en une fraction de seconde
     * (le déchiffrement OpenSSH de la clé ed25519 prend plusieurs secondes).
     */
    #[DataProvider('wrongPassphrases')]
    public function testEncryptedKeyFailsWithoutTheRightPassphrase(string $passphrase, string $message): void {
        $host = HostFactory::keyHost(SshTestEnv::get('SSH_TEST_USER_KEYENC'), SshTestEnv::get('SSH_TEST_KEY_RSA_PEM_ENC'), $passphrase);

        try {
            \sshmanager::checkConnection($host->getId());
            $this->fail('sshmanager_authenticationException attendue');
        } catch (\sshmanager_authenticationException $exception) {
            $this->assertSame($message, $exception->getMessage());
        }
        $this->assertSame(['[' . $host->getName() . '] ' . $message], $this->logMessages('sshmanager', 'error'));
    }
}
