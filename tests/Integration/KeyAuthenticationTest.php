<?php

namespace SshManager\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use SshManager\Tests\Support\HostFactory;
use SshManager\Tests\Support\SshManagerTestCase;
use SshManager\Tests\Support\SshTestEnv;

/**
 * Caractérisation (v1.2.6, phpseclib 3) : authentification par clé, dans les formats qu'un utilisateur colle.
 * La clé PuTTY (.ppk) non chiffrée est acceptée, alors que la FAQ utilisateur la dit non prise en charge :
 * le point « clés PuTTY » de la 2.0 le formalisera.
 * Une phrase de passe fausse ou absente est rendue par false : le contrat (exceptions typées) le changera.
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

        $this->assertTrue(\sshmanager::checkSSHConnection($host->getId()));
        $this->assertSame(SshTestEnv::get('SSH_TEST_USER_KEY'), \sshmanager::executeCmds($host->getId(), 'id -un'));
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

        $this->assertTrue(\sshmanager::checkSSHConnection($host->getId()));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function wrongPassphrases(): array {
        return [
            'phrase absente' => [''],
            'phrase fausse' => ['phrase-fausse'],
        ];
    }

    /**
     * Clé RSA PEM chiffrée : même comportement que la clé ed25519 chiffrée, en une fraction de seconde
     * (le déchiffrement OpenSSH de la clé ed25519 prend plusieurs secondes).
     */
    #[DataProvider('wrongPassphrases')]
    public function testEncryptedKeyFailsWithoutRightPassphrase(string $passphrase): void {
        $host = HostFactory::keyHost(SshTestEnv::get('SSH_TEST_USER_KEYENC'), SshTestEnv::get('SSH_TEST_KEY_RSA_PEM_ENC'), $passphrase);

        $this->assertFalse(\sshmanager::checkSSHConnection($host->getId()));
        $this->assertSame(['[' . $host->getName() . '] Unable to read key'], $this->logMessages('sshmanager', 'error'));
    }
}
