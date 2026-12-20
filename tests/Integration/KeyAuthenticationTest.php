<?php

namespace SshManager\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use SshManager\Tests\Support\HostFactory;
use SshManager\Tests\Support\SshManagerTestCase;
use SshManager\Tests\Support\SshTestEnv;

/**
 * Authentification par clé, dans les formats qu'un utilisateur colle, clés PuTTY (.ppk) comprises. Une phrase de
 * passe absente ou fausse est une exception d'authentification.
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
            'PuTTY RSA chiffrée' => ['SSH_TEST_KEY_RSA_PEM_ENC_PPK'],
        ];
    }

    /**
     * phpseclib 4.0.4 ne lit pas une clé PuTTY ed25519 chiffrée, même avec la bonne phrase de passe : le message
     * conseille l'export OpenSSH. Ce test échoue dès qu'une version de phpseclib la lit : retirer alors ce message
     * (isEncryptedPuttyEd25519Key) et ajouter la clé à encryptedKeys().
     */
    public function testEncryptedPuttyEd25519KeyAdvisesOpenSshExport(): void {
        $host = HostFactory::keyHost(SshTestEnv::get('SSH_TEST_USER_KEYENC'), SshTestEnv::get('SSH_TEST_KEY_ED25519_ENC_PPK'), SshTestEnv::get('SSH_TEST_PASSPHRASE'));
        $message = 'Encrypted PuTTY ed25519 key not supported yet: export it in OpenSSH format (PuTTYgen, Conversions menu)';

        try {
            \sshmanager::checkConnection($host->getId());
            $this->fail('sshmanager_authenticationException attendue');
        } catch (\sshmanager_authenticationException $exception) {
            $this->assertSame($message, $exception->getMessage());
        }
        $this->assertSame(['[' . $host->getName() . '] ' . $message], $this->logMessages('sshmanager', 'error'));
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
            'phrase absente' => ['', 'SSH key is encrypted: passphrase not configured'],
            'phrase fausse' => ['phrase-fausse', 'Unreadable SSH key: unsupported format or wrong passphrase'],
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
