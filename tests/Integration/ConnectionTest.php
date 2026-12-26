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

    public function testConnectionsUseTcpNoDelay(): void {
        $host = HostFactory::passwordHost(SshTestEnv::get('SSH_TEST_USER_PASS'), SshTestEnv::get('SSH_TEST_PASSWORD_PASS'));
        $getClient = new \ReflectionMethod(\sshmanager::class, 'getClient');
        $fsock = new \ReflectionProperty(\phpseclib4\Net\SSH2::class, 'fsock');

        foreach (['SSH' => false, 'SFTP' => true] as $protocol => $sftp) {
            $socket = socket_import_stream($fsock->getValue($getClient->invoke($host, $sftp)));
            $this->assertNotSame(0, socket_get_option($socket, SOL_TCP, TCP_NODELAY), $protocol . ' : TCP_NODELAY attendu');
        }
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
     * Bouton « Tester la connexion » de la page : connexion neuve, hors du cache, clé du serveur enregistrée au
     * passage et rendue ; la connexion en cache n'est pas touchée.
     */
    public function testConnectionTestRecordsTheHostKeyWithAFreshConnection(): void {
        $host = HostFactory::passwordHost(SshTestEnv::get('SSH_TEST_USER_PASS'), SshTestEnv::get('SSH_TEST_PASSWORD_PASS'));
        $this->runCommand($host, 'true');
        $host->forgetHostKey();

        $hostKey = $host->testConnection();

        $this->assertSame(SshTestEnv::get('SSH_TEST_HOSTKEY_FINGERPRINT'), $hostKey['fingerprint']);
        $this->assertSame($host->getHostKeyInfo()['fingerprint'] ?? null, $hostKey['fingerprint'], 'clé enregistrée au passage');
        $this->assertSame(2, $this->openedConnections($host), 'connexion neuve, pas celle en cache');
        $this->assertContains('[' . $host->getName() . '] Connection test succeeded', $this->logMessages('sshmanager', 'info'));
        // La connexion en cache reste celle des commandes.
        $this->runCommand($host, 'true');
        $this->assertSame(2, $this->openedConnections($host));
    }

    /**
     * Bouton « Tester la connexion » de la fenêtre « Ajouter / Éditer un hôte » : hôte construit avec les valeurs
     * saisies, jamais enregistré ; ni l'hôte ni la clé du serveur ne sont enregistrés, la clé reçue est rendue.
     */
    public function testDraftHostConnectionTestRecordsNothing(): void {
        $hostsBefore = count(\eqLogic::byType('sshmanager'));
        $configBefore = \JeedomCoreFake::$config['sshmanager'] ?? [];
        $host = \sshmanager::draftHost('Hôte saisi', [
            \sshmanager::CONFIG_AUTH_METHOD => \sshmanager::AUTH_METHOD_PASSWORD,
            \sshmanager::CONFIG_HOST => SshTestEnv::get('SSH_TEST_HOST'),
            \sshmanager::CONFIG_PORT => SshTestEnv::get('SSH_TEST_PORT'),
            \sshmanager::CONFIG_USERNAME => SshTestEnv::get('SSH_TEST_USER_PASS'),
            \sshmanager::CONFIG_PASSWORD => SshTestEnv::get('SSH_TEST_PASSWORD_PASS'),
        ]);

        $hostKey = $host->testConnection();

        $this->assertSame(SshTestEnv::get('SSH_TEST_HOSTKEY_FINGERPRINT'), $hostKey['fingerprint']);
        $this->assertSame('', (string) $host->getId(), 'hôte jamais enregistré');
        $this->assertCount($hostsBefore, \eqLogic::byType('sshmanager'));
        $this->assertSame($configBefore, \JeedomCoreFake::$config['sshmanager'] ?? [], 'aucune clé de serveur enregistrée');
        $this->assertSame([], $this->logMessagesContaining('Server host key recorded'));
        $this->assertContains('[Hôte saisi] Connection test succeeded', $this->logMessages('sshmanager', 'info'));
    }

    /**
     * Un hôte provisoire ne peut pas être enregistré : le Core créerait un vrai hôte avec les valeurs saisies.
     */
    public function testDraftHostCannotBeSaved(): void {
        $hostsBefore = count(\eqLogic::byType('sshmanager'));
        $host = \sshmanager::draftHost('Hôte saisi', [\sshmanager::CONFIG_HOST => SshTestEnv::get('SSH_TEST_HOST')]);

        try {
            $host->save();
            $this->fail('LogicException attendue');
        } catch (\LogicException $exception) {
            $this->assertSame('A draft host cannot be saved', $exception->getMessage());
        }
        $this->assertCount($hostsBefore, \eqLogic::byType('sshmanager'));
    }

    /**
     * Hôte provisoire : seules les clés de connexion sont reprises, une valeur qui n'est pas un texte est
     * ignorée, et les valeurs sont vérifiées à la connexion comme celles d'un hôte enregistré.
     */
    public function testDraftHostKeepsOnlyConnectionSettings(): void {
        $host = \sshmanager::draftHost('  ', [
            \sshmanager::CONFIG_HOST => SshTestEnv::get('SSH_TEST_HOST'),
            \sshmanager::CONFIG_PORT => ['22'],
            'refreshCron' => '* * * * *',
        ]);

        $this->assertSame('New host', $host->getName());
        $this->assertSame(SshTestEnv::get('SSH_TEST_HOST'), $host->getConfiguration(\sshmanager::CONFIG_HOST));
        $this->assertSame('', $host->getConfiguration(\sshmanager::CONFIG_PORT));
        $this->assertSame('', $host->getConfiguration('refreshCron'));
        try {
            $host->testConnection();
            $this->fail('sshmanager_configurationException attendue');
        } catch (\sshmanager_configurationException $exception) {
            $this->assertSame('Username not configured', $exception->getMessage());
        }
        $this->assertSame(['[New host] Username not configured'], $this->logMessages('sshmanager', 'warning'));
    }

    /**
     * Échecs d'un test de connexion : exception de la bonne classe, journalisée en warning et jamais en error (le
     * Core crée un message Jeedom pour chaque error, alors que l'utilisateur voit déjà le résultat du test).
     */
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
        $this->assertSame([], $this->logMessages('sshmanager', 'error'));
        $this->assertCount(3, $this->logMessages('sshmanager', 'warning'));
    }

    /**
     * Le même échec sur une commande reste en error : personne ne regarde l'écran, le message Jeedom prévient.
     */
    public function testCommandConnectionFailureStaysAnError(): void {
        $host = HostFactory::passwordHost(SshTestEnv::get('SSH_TEST_USER_PASS'), 'mot-de-passe-faux');

        try {
            \sshmanager::checkConnection($host->getId());
            $this->fail('sshmanager_authenticationException attendue');
        } catch (\sshmanager_authenticationException) {
            $this->assertCount(1, $this->logMessages('sshmanager', 'error'));
        }
    }
}
