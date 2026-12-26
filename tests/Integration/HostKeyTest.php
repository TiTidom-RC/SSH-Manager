<?php

namespace SshManager\Tests\Integration;

use phpseclib4\Common\Functions\Strings;
use phpseclib4\Net\SSH2;
use SshManager\Tests\Support\HostFactory;
use SshManager\Tests\Support\SshManagerTestCase;
use SshManager\Tests\Support\SshTestEnv;

/**
 * Clé du serveur : enregistrée à la première connexion, puis comparée à chaque connexion, avant l'authentification.
 * Par défaut, une clé différente est enregistrée avec un avertissement ; en vérification stricte, elle refuse la connexion.
 * ssh-test a trois clés (ed25519, ECDSA, RSA) ; l'empreinte ed25519 relevée par OpenSSH est dans ~/.ssh-test/env.
 */
final class HostKeyTest extends SshManagerTestCase {
    protected function setUp(): void {
        parent::setUp();
        $this->requireSshTarget();
    }

    /**
     * Coche l'option « Vérification stricte des clés ».
     */
    private function strict(): void {
        \config::save('strictHostKey', '1', 'sshmanager');
    }

    private function host(string $password = ''): \sshmanager {
        return HostFactory::passwordHost(SshTestEnv::get('SSH_TEST_USER_PASS'), $password === '' ? SshTestEnv::get('SSH_TEST_PASSWORD_PASS') : $password);
    }

    /**
     * Enregistre une clé du serveur pour l'hôte, comme SSH Manager le fait.
     */
    private function record(\sshmanager $host, string $type, string $key): void {
        \config::save('hostKey::' . $host->getId(), [
            'host' => SshTestEnv::get('SSH_TEST_HOST'),
            'port' => (int) SshTestEnv::get('SSH_TEST_PORT'),
            'type' => $type,
            'key' => $key,
            'recordedAt' => '2026-12-19 10:00:00',
        ], 'sshmanager');
    }

    /**
     * Clé du serveur d'un type donné, lue directement avec phpseclib (en base64).
     */
    private function serverKey(string $algorithm): string {
        $ssh = new SSH2(SshTestEnv::get('SSH_TEST_HOST'), (int) SshTestEnv::get('SSH_TEST_PORT'), 10);
        $ssh->setPreferredAlgorithms(['hostkey' => [$algorithm]]);
        $serverKey = (string) $ssh->getServerPublicHostKey();
        $ssh->disconnect();
        return substr($serverKey, strpos($serverKey, ' ') + 1);
    }

    public function testFirstConnectionRecordsTheKeyWithOpenSshFingerprint(): void {
        $host = $this->host();
        $this->assertNull($host->getHostKeyInfo());

        $this->assertTrue($this->runCommand($host, 'true')->isSuccess());

        $info = $host->getHostKeyInfo();
        $this->assertNotNull($info);
        $this->assertSame('ssh-ed25519', $info['type']);
        $this->assertSame(SshTestEnv::get('SSH_TEST_HOSTKEY_FINGERPRINT'), $info['fingerprint']);
        $this->assertSame(SshTestEnv::get('SSH_TEST_HOST'), $info['host']);
        $this->assertSame((int) SshTestEnv::get('SSH_TEST_PORT'), $info['port']);
        $this->assertCount(1, $this->logMessagesContaining('Server host key recorded for ', 'sshmanager', 'info'));

        // Connexion suivante, nouvelle : même clé, acceptée sans nouvel enregistrement.
        \sshmanager::closeConnection($host->getId());
        $this->assertTrue($this->runCommand($host, 'true')->isSuccess());
        $this->assertCount(1, $this->logMessagesContaining('Server host key recorded for ', 'sshmanager', 'info'));
    }

    public function testChangedKeyIsRefusedBeforeAuthentication(): void {
        $this->strict();
        // Mauvais mot de passe : si la clé n'était pas vérifiée avant, l'échec serait un refus d'authentification.
        $host = $this->host('mot-de-passe-faux');
        $otherKey = base64_encode(Strings::packSSH2('ss', 'ssh-ed25519', random_bytes(32)));
        $this->record($host, 'ssh-ed25519', $otherKey);

        try {
            $this->runCommand($host, 'true');
            $this->fail('Clé différente acceptée');
        } catch (\sshmanager_hostKeyException $e) {
            $this->assertStringContainsString('Server host key changed for ', $e->getMessage());
            $this->assertStringContainsString('received ssh-ed25519 ' . SshTestEnv::get('SSH_TEST_HOSTKEY_FINGERPRINT'), $e->getMessage());
        }
        $this->assertCount(1, $this->logMessagesContaining('Server host key changed for ', 'sshmanager', 'error'));
        $this->assertSame([], $this->logMessagesContaining('Authentication failed'));
        // La clé enregistrée n'est pas remplacée.
        $this->assertSame($otherKey, \config::byKey('hostKey::' . $host->getId(), 'sshmanager')['key']);
    }

    public function testChangedKeyIsRefusedOverSftpToo(): void {
        $this->strict();
        $host = $this->host();
        $this->record($host, 'ssh-ed25519', base64_encode(Strings::packSSH2('ss', 'ssh-ed25519', random_bytes(32))));

        $this->expectException(\sshmanager_hostKeyException::class);
        \sshmanager::readFile($host->getId(), '/etc/hostname');
    }

    /**
     * Hôte provisoire de la fenêtre « Éditer un hôte » : valeurs de connexion de ssh-test, clé de serveur de l'hôte édité.
     */
    private function draftOf(\sshmanager $editedHost, string $password): \sshmanager_draftHost {
        return \sshmanager::draftHost('Hôte édité', [
            \sshmanager::CONFIG_AUTH_METHOD => \sshmanager::AUTH_METHOD_PASSWORD,
            \sshmanager::CONFIG_HOST => SshTestEnv::get('SSH_TEST_HOST'),
            \sshmanager::CONFIG_PORT => SshTestEnv::get('SSH_TEST_PORT'),
            \sshmanager::CONFIG_USERNAME => SshTestEnv::get('SSH_TEST_USER_PASS'),
            \sshmanager::CONFIG_PASSWORD => $password,
        ], $editedHost);
    }

    public function testEditedHostTestRefusesAChangedKeyBeforeAuthentication(): void {
        $this->strict();
        $host = $this->host();
        $this->record($host, 'ssh-ed25519', base64_encode(Strings::packSSH2('ss', 'ssh-ed25519', random_bytes(32))));
        $recorded = \config::byKey('hostKey::' . $host->getId(), 'sshmanager');

        try {
            // Mauvais mot de passe : si la clé n'était pas vérifiée avant, l'échec serait un refus d'authentification.
            $this->draftOf($host, 'mot-de-passe-faux')->testConnection();
            $this->fail('Clé différente acceptée');
        } catch (\sshmanager_hostKeyException $e) {
            $this->assertStringContainsString('connection refused before authentication', $e->getMessage());
        }
        $this->assertCount(1, $this->logMessagesContaining('Server host key changed for ', 'sshmanager', 'warning'));
        $this->assertSame([], $this->logMessages('sshmanager', 'error'));
        $this->assertSame($recorded, \config::byKey('hostKey::' . $host->getId(), 'sshmanager'));
    }

    public function testEditedHostTestAcceptsAChangedKeyWithAWarningByDefault(): void {
        $host = $this->host();
        $this->record($host, 'ssh-ed25519', base64_encode(Strings::packSSH2('ss', 'ssh-ed25519', random_bytes(32))));
        $recorded = \config::byKey('hostKey::' . $host->getId(), 'sshmanager');

        $hostKey = $this->draftOf($host, SshTestEnv::get('SSH_TEST_PASSWORD_PASS'))->testConnection();

        $this->assertSame(SshTestEnv::get('SSH_TEST_HOSTKEY_FINGERPRINT'), $hostKey['fingerprint']);
        $this->assertCount(1, $this->logMessagesContaining('new key accepted (strict host key checking disabled)', 'sshmanager', 'warning'));
        $this->assertSame($recorded, \config::byKey('hostKey::' . $host->getId(), 'sshmanager'), 'clé enregistrée inchangée');
    }

    public function testEditedHostTestAcceptsTheRecordedKey(): void {
        $this->strict();
        $host = $this->host();
        $this->record($host, 'ssh-ed25519', $this->serverKey('ssh-ed25519'));

        $this->draftOf($host, SshTestEnv::get('SSH_TEST_PASSWORD_PASS'))->testConnection();

        $this->assertSame([], $this->logMessages('sshmanager', 'warning'));
    }

    /**
     * Adresse ou port modifié dans la fenêtre : la clé enregistrée est celle de l'ancienne cible, elle n'est pas comparée.
     */
    public function testEditedHostTestWithAnotherPortDoesNotCompareTheKey(): void {
        $this->strict();
        $host = $this->host();
        $this->record($host, 'ssh-ed25519', base64_encode(Strings::packSSH2('ss', 'ssh-ed25519', random_bytes(32))));
        $recorded = \config::byKey('hostKey::' . $host->getId(), 'sshmanager');
        $recorded['port'] = 22;
        \config::save('hostKey::' . $host->getId(), $recorded, 'sshmanager');

        $this->draftOf($host, SshTestEnv::get('SSH_TEST_PASSWORD_PASS'))->testConnection();

        $this->assertSame([], $this->logMessages('sshmanager', 'warning'));
        $this->assertSame($recorded, \config::byKey('hostKey::' . $host->getId(), 'sshmanager'), 'clé enregistrée inchangée');
    }

    public function testForgetHostKeyRecordsTheNextKey(): void {
        $host = $this->host();
        $this->record($host, 'ssh-ed25519', base64_encode(Strings::packSSH2('ss', 'ssh-ed25519', random_bytes(32))));

        $host->forgetHostKey();
        $this->assertNull($host->getHostKeyInfo());
        $this->assertCount(1, $this->logMessagesContaining('Server host key forgotten: ssh-ed25519 ', 'sshmanager', 'info'));

        $this->assertTrue($this->runCommand($host, 'true')->isSuccess());
        $this->assertSame(SshTestEnv::get('SSH_TEST_HOSTKEY_FINGERPRINT'), $host->getHostKeyInfo()['fingerprint'] ?? null);
    }

    public function testChangedPortRecordsTheKeyAgain(): void {
        $host = $this->host();
        \config::save('hostKey::' . $host->getId(), [
            'host' => SshTestEnv::get('SSH_TEST_HOST'),
            'port' => 22,
            'type' => 'ssh-ed25519',
            'key' => base64_encode(Strings::packSSH2('ss', 'ssh-ed25519', random_bytes(32))),
            'recordedAt' => '2026-12-19 10:00:00',
        ], 'sshmanager');

        $this->assertTrue($this->runCommand($host, 'true')->isSuccess());
        $this->assertSame(SshTestEnv::get('SSH_TEST_HOSTKEY_FINGERPRINT'), $host->getHostKeyInfo()['fingerprint'] ?? null);
        $this->assertCount(1, $this->logMessagesContaining('(address or port changed)', 'sshmanager', 'info'));
    }

    /**
     * Sans le type imposé, phpseclib choisirait la clé ed25519 et refuserait la connexion (vérification stricte).
     */
    public function testRecordedKeyTypeIsRequestedFromTheServer(): void {
        $this->strict();
        foreach (['ecdsa-sha2-nistp256' => 'ecdsa-sha2-nistp256', 'rsa-sha2-512' => 'ssh-rsa'] as $algorithm => $type) {
            $host = $this->host();
            $key = $this->serverKey($algorithm);
            $this->record($host, $type, $key);

            $this->assertTrue($this->runCommand($host, 'true')->isSuccess(), $type);
            $this->assertSame($key, \config::byKey('hostKey::' . $host->getId(), 'sshmanager')['key'], $type);
            \sshmanager::closeConnection($host->getId());
        }
    }

    public function testKeyTypeNoLongerOfferedIsRefused(): void {
        $this->strict();
        // OpenSSH 10 ne propose plus de clé DSA.
        $host = $this->host();
        $this->record($host, 'ssh-dss', base64_encode(Strings::packSSH2('ss', 'ssh-dss', random_bytes(32))));

        try {
            $this->runCommand($host, 'true');
            $this->fail('Type de clé absent accepté');
        } catch (\sshmanager_hostKeyException $e) {
            $this->assertStringContainsString('the server no longer offers a ssh-dss key', $e->getMessage());
        }
    }

    public function testActionShowsATranslatedHostKeyError(): void {
        $this->strict();
        $host = $this->host();
        $this->record($host, 'ssh-ed25519', base64_encode(Strings::packSSH2('ss', 'ssh-ed25519', random_bytes(32))));
        $cmd = new \sshmanagerCmd();
        $cmd->setName('action de test');
        $cmd->setEqLogic_id($host->getId());
        $cmd->setType('action');
        $cmd->setSubType('other');
        $cmd->setConfiguration('ssh-command', 'true');
        $cmd->save();

        try {
            $cmd->execute();
            $this->fail('Action exécutée malgré une clé différente');
        } catch (\Exception $e) {
            $this->assertStringStartsWith('Connexion refusée : clé du serveur SSH refusée.', $e->getMessage());
            $this->assertInstanceOf(\sshmanager_hostKeyException::class, $e->getPrevious());
        }
    }

    public function testRemovingTheHostForgetsItsKey(): void {
        $host = $this->host();
        $this->assertTrue($this->runCommand($host, 'true')->isSuccess());
        $this->assertNotNull($host->getHostKeyInfo());

        $host->preRemove();
        $this->assertArrayNotHasKey('hostKey::' . $host->getId(), \JeedomCoreFake::$config['sshmanager'] ?? []);
    }

    public function testChangedKeyIsRecordedWithAWarningByDefault(): void {
        $host = $this->host();
        $this->record($host, 'ssh-ed25519', base64_encode(Strings::packSSH2('ss', 'ssh-ed25519', random_bytes(32))));

        $this->assertTrue($this->runCommand($host, 'true')->isSuccess());
        $this->assertSame(SshTestEnv::get('SSH_TEST_HOSTKEY_FINGERPRINT'), $host->getHostKeyInfo()['fingerprint'] ?? null);
        $warnings = $this->logMessagesContaining('Server host key changed for ', 'sshmanager', 'warning');
        $this->assertCount(1, $warnings);
        $this->assertStringContainsString('new key accepted (strict host key checking disabled)', $warnings[0]);
        $this->assertSame([], $this->logMessagesContaining('Server host key', 'sshmanager', 'error'));

        // Une seule alerte par changement : la connexion suivante trouve la nouvelle clé.
        \sshmanager::closeConnection($host->getId());
        $this->assertTrue($this->runCommand($host, 'true')->isSuccess());
        $this->assertCount(1, $this->logMessagesContaining('Server host key changed for ', 'sshmanager', 'warning'));
    }

    /**
     * Sans vérification stricte, aucun type n'est imposé : le serveur présente sa clé ed25519 au lieu de la clé ECDSA enregistrée.
     */
    public function testOtherKeyTypeIsRecordedWithAWarningByDefault(): void {
        $host = $this->host();
        $this->record($host, 'ecdsa-sha2-nistp256', $this->serverKey('ecdsa-sha2-nistp256'));

        $this->assertTrue($this->runCommand($host, 'true')->isSuccess());
        $this->assertSame('ssh-ed25519', $host->getHostKeyInfo()['type'] ?? null);
        $this->assertCount(1, $this->logMessagesContaining('expected ecdsa-sha2-nistp256 ', 'sshmanager', 'warning'));
    }

    public function testForgetAllHostKeys(): void {
        $first = $this->host();
        $second = $this->host();
        $withoutKey = $this->host();
        $this->record($first, 'ssh-ed25519', base64_encode(Strings::packSSH2('ss', 'ssh-ed25519', random_bytes(32))));
        $this->record($second, 'ssh-ed25519', base64_encode(Strings::packSSH2('ss', 'ssh-ed25519', random_bytes(32))));

        $this->assertSame(2, \sshmanager::forgetAllHostKeys());
        $this->assertNull($first->getHostKeyInfo());
        $this->assertNull($second->getHostKeyInfo());
        $this->assertNull($withoutKey->getHostKeyInfo());
        $this->assertCount(2, $this->logMessagesContaining('Server host key forgotten: ', 'sshmanager', 'info'));
        $this->assertContains('All server host keys forgotten (2)', $this->logMessages('sshmanager', 'info'));
    }
}