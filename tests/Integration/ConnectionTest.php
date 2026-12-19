<?php

namespace SshManager\Tests\Integration;

use SshManager\Tests\Support\HostFactory;
use SshManager\Tests\Support\SshManagerTestCase;
use SshManager\Tests\Support\SshTestEnv;

/**
 * Ouverture, réutilisation et fermeture des connexions SSH ; échecs de connexion et d'authentification
 * rendus par une exception typée, journalisée une fois en error.
 */
final class ConnectionTest extends SshManagerTestCase {
    protected function setUp(): void {
        parent::setUp();
        $this->requireSshTarget();
    }

    private function openedConnections(\sshmanager $host): int {
        return count($this->logMessagesContaining('[' . $host->getName() . '] Opening SSH connection', 'sshmanager', 'debug'));
    }

    public function testWrongPasswordIsAnAuthenticationFailure(): void {
        $host = HostFactory::passwordHost(SshTestEnv::get('SSH_TEST_USER_PASS'), 'mot-de-passe-faux');
        $target = SshTestEnv::get('SSH_TEST_USER_PASS') . '@' . SshTestEnv::get('SSH_TEST_HOST') . ':' . SshTestEnv::get('SSH_TEST_PORT');
        // Méthodes annoncées par le serveur : celles de sa configuration (ssh-test accepte la clé et le mot de passe),
        // pas celles du compte.
        $message = 'Authentication failed for ' . $target . ': check username, password or SSH key (server accepts: publickey, password)';

        try {
            \sshmanager::checkConnection($host->getId());
            $this->fail('sshmanager_authenticationException attendue');
        } catch (\sshmanager_authenticationException $exception) {
            $this->assertSame($message, $exception->getMessage());
        }
        $this->assertSame(['[' . $host->getName() . '] ' . $message], $this->logMessages('sshmanager', 'error'));
    }

    public function testClosedPortIsAConnectionFailureWithoutDelay(): void {
        $host = HostFactory::passwordHost('sshm-pass', 'inutile', [\sshmanager::CONFIG_PORT => '2299']);

        $start = microtime(true);
        try {
            \sshmanager::checkConnection($host->getId());
            $this->fail('sshmanager_connectionException attendue');
        } catch (\sshmanager_connectionException $exception) {
            $this->assertStringStartsWith('Connection to 127.0.0.1:2299 failed (phpseclib: ', $exception->getMessage());
            $this->assertStringContainsString('Connection refused', $exception->getMessage());
            $this->assertInstanceOf(\RuntimeException::class, $exception->getPrevious());
        }
        $this->assertLessThan(1.0, microtime(true) - $start);
        $this->assertCount(1, $this->logMessages('sshmanager', 'error'));
        $this->assertCount(1, $this->logMessagesContaining('Original exception: phpseclib4\\Exception\\', 'sshmanager', 'debug'));
    }

    public function testConnectionIsReusedBetweenCalls(): void {
        $host = HostFactory::passwordHost(SshTestEnv::get('SSH_TEST_USER_PASS'), SshTestEnv::get('SSH_TEST_PASSWORD_PASS'));

        $this->assertSame('un', $this->runCommand($host, 'echo un')->output);
        $this->assertSame('deux', $this->runCommand($host, 'echo deux')->output);
        $this->assertSame(1, $this->openedConnections($host));
    }

    public function testClosedConnectionIsReopenedByTheNextCall(): void {
        $host = HostFactory::passwordHost(SshTestEnv::get('SSH_TEST_USER_PASS'), SshTestEnv::get('SSH_TEST_PASSWORD_PASS'));
        $this->runCommand($host, 'true');

        \sshmanager::closeConnection($host->getId());
        \sshmanager::closeConnection($host->getId());

        $this->assertSame('apres', $this->runCommand($host, 'echo apres')->output);
        $this->assertSame(2, $this->openedConnections($host));
    }

    /**
     * Bouton « Tester la connexion » : connexion neuve, clé du serveur enregistrée au passage, connexion refermée.
     */
    public function testConnectionTestRecordsTheHostKeyAndClosesTheConnection(): void {
        $host = HostFactory::passwordHost(SshTestEnv::get('SSH_TEST_USER_PASS'), SshTestEnv::get('SSH_TEST_PASSWORD_PASS'));
        $this->runCommand($host, 'true');

        $hostKey = $host->testConnection();

        $this->assertSame(SshTestEnv::get('SSH_TEST_HOSTKEY_FINGERPRINT'), $hostKey['fingerprint'] ?? null);
        $this->assertSame(2, $this->openedConnections($host), 'connexion neuve, pas celle en cache');
        $this->assertContains('[' . $host->getName() . '] Connection test succeeded', $this->logMessages('sshmanager', 'info'));
        // Connexion refermée : la commande suivante en ouvre une nouvelle.
        $this->runCommand($host, 'true');
        $this->assertSame(3, $this->openedConnections($host));
    }

    public function testConnectionTestFailuresKeepTheirExceptionType(): void {
        $failures = [
            \sshmanager_authenticationException::class => HostFactory::passwordHost(SshTestEnv::get('SSH_TEST_USER_PASS'), 'mot-de-passe-faux'),
            \sshmanager_connectionException::class => HostFactory::passwordHost('sshm-pass', 'inutile', [\sshmanager::CONFIG_PORT => '2299']),
            \sshmanager_configurationException::class => HostFactory::host([\sshmanager::CONFIG_USERNAME => 'personne']),
        ];
        foreach ($failures as $class => $host) {
            try {
                $host->testConnection();
                $this->fail($class . ' attendue');
            } catch (\sshmanager_exception $exception) {
                $this->assertInstanceOf($class, $exception);
            }
        }
        $this->assertSame([], $this->logMessagesContaining('Connection test succeeded'));
    }
}
