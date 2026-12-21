<?php

namespace SshManager\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use SshManager\Tests\Support\HostFactory;
use SshManager\Tests\Support\SshManagerTestCase;
use SshManager\Tests\Support\SshTestEnv;

/**
 * Délai de connexion (sshmanager::CONNECT_TIMEOUT, fixe) séparé du délai des commandes (réglage de l'hôte).
 */
final class ConnectTimeoutTest extends SshManagerTestCase {
    /** @var resource|null */
    private $silentServer = null;
    /** @var resource|null serveur bavard (processus séparé) */
    private $chattyServer = null;

    protected function tearDown(): void {
        if (is_resource($this->silentServer)) {
            fclose($this->silentServer);
        }
        if (is_resource($this->chattyServer)) {
            proc_terminate($this->chattyServer);
            proc_close($this->chattyServer);
        }
        parent::tearDown();
    }

    /**
     * Port local qui accepte la connexion TCP (le système la termine) mais n'envoie jamais d'identification SSH :
     * la connexion attend jusqu'au délai de connexion. Aucune dépendance au réseau du poste ni à ssh-test.
     */
    public function testSilentServerFailsAfterTheConnectTimeout(): void {
        $this->silentServer = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        $this->assertNotFalse($this->silentServer, $errstr);
        $port = (int) substr(strrchr(stream_socket_get_name($this->silentServer, false), ':'), 1);

        $this->assertConnectionFailsAfterTheConnectTimeout($port);
    }

    /**
     * Serveurs qui envoient des octets sans jamais terminer leur identification : la connexion échoue quand même au
     * délai de connexion (avant phpseclib 4.0.5 : environ 60 s pour un début d'identification, 179 s pour un octet par
     * seconde, cas réel d'un mauvais port vers un serveur web).
     *
     * @return iterable<string, array{string}>
     */
    public static function chattyServers(): iterable {
        yield 'début d\'identification sans fin de ligne' => ['fwrite($c, "SSH-2.0-abc"); sleep(60);'];
        yield 'un octet par seconde' => ['for ($i = 0; $i < 60; $i++) { fwrite($c, "a"); sleep(1); }'];
    }

    #[DataProvider('chattyServers')]
    public function testServerThatNeverEndsItsIdentificationFailsAfterTheConnectTimeout(string $behaviour): void {
        $code = '$s = stream_socket_server("tcp://127.0.0.1:0"); echo stream_socket_get_name($s, false), "\n"; flush();'
            . ' $c = stream_socket_accept($s, 30); ' . $behaviour;
        $this->chattyServer = proc_open([PHP_BINARY, '-r', $code], [1 => ['pipe', 'w']], $pipes);
        $this->assertIsResource($this->chattyServer);
        $address = (string) fgets($pipes[1]);
        $port = (int) substr(strrchr(trim($address), ':'), 1);
        $this->assertGreaterThan(0, $port, 'Port du serveur de test illisible : ' . $address);

        $this->assertConnectionFailsAfterTheConnectTimeout($port);
    }

    public function testCommandLongerThanTheConnectTimeoutCompletes(): void {
        $this->requireSshTarget();
        $duration = \sshmanager::CONNECT_TIMEOUT + 1;
        $host = HostFactory::passwordHost(SshTestEnv::get('SSH_TEST_USER_PASS'), SshTestEnv::get('SSH_TEST_PASSWORD_PASS'), [
            \sshmanager::CONFIG_COMMAND_TIMEOUT => (string) ($duration + 10),
        ]);

        $result = $this->runCommand($host, 'sshm-sleep ' . $duration);

        $this->assertTrue($result->isSuccess());
        $this->assertSame('fin', $result->output);
        $this->assertGreaterThan($duration - 0.5, $result->duration);
    }

    /**
     * Connexion à un port local qui ne répond pas en SSH : échec (exception de connexion) au délai de connexion, à
     * quelques secondes près.
     */
    private function assertConnectionFailsAfterTheConnectTimeout(int $port): void {
        $host = HostFactory::host([
            \sshmanager::CONFIG_HOST => '127.0.0.1',
            \sshmanager::CONFIG_PORT => (string) $port,
            \sshmanager::CONFIG_USERNAME => 'personne',
            \sshmanager::CONFIG_PASSWORD => 'inutile',
            \sshmanager::CONFIG_COMMAND_TIMEOUT => '60',
        ]);

        $start = microtime(true);
        try {
            \sshmanager::checkConnection($host->getId());
            $this->fail('sshmanager_connectionException attendue');
        } catch (\sshmanager_connectionException $exception) {
            $this->assertStringStartsWith('Connection to 127.0.0.1:' . $port . ' failed (phpseclib: ', $exception->getMessage());
        }
        $elapsed = microtime(true) - $start;

        $this->assertGreaterThan(\sshmanager::CONNECT_TIMEOUT - 0.5, $elapsed);
        $this->assertLessThan(\sshmanager::CONNECT_TIMEOUT + 3, $elapsed);
    }
}
