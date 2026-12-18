<?php

namespace SshManager\Tests\Integration;

use SshManager\Tests\Support\HostFactory;
use SshManager\Tests\Support\SshManagerTestCase;
use SshManager\Tests\Support\SshTestEnv;

/**
 * Connexion coupée par le serveur pendant une commande : la commande tue son propre processus sshd
 * (kill $PPID), sans droit particulier. Son résultat porte l'état « connexion perdue » ; la commande suivante
 * ouvre une nouvelle connexion (une seule tentative).
 */
final class DisconnectTest extends SshManagerTestCase {
    private \sshmanager $host;

    protected function setUp(): void {
        parent::setUp();
        $this->requireSshTarget();
        $this->host = HostFactory::passwordHost(SshTestEnv::get('SSH_TEST_USER_PASS'), SshTestEnv::get('SSH_TEST_PASSWORD_PASS'));
    }

    public function testLostConnectionIsAResultAndTheBatchContinues(): void {
        $results = \sshmanager::executeCmds($this->host->getId(), [
            'coupure' => 'kill -9 $PPID',
            'apres' => 'echo apres',
        ]);

        $this->assertSame(\sshmanager_commandStatus::ConnectionLost, $results['coupure']->status);
        $this->assertNull($results['coupure']->exitStatus);
        $this->assertTrue($results['apres']->isSuccess());
        $this->assertSame('apres', $results['apres']->output);
        $this->assertSame(
            ['[' . $this->host->getName() . '][coupure] Connexion perdue pendant la commande'],
            $this->logMessages('sshmanager', 'warning')
        );
        $this->assertSame([], $this->logMessages('sshmanager', 'error'));
    }

    public function testNextCallReconnectsAfterALostConnection(): void {
        $this->runCommand($this->host, 'kill -9 $PPID');

        \sshmanager::checkConnection($this->host->getId());
        $this->assertSame('apres', $this->runCommand($this->host, 'echo apres')->output);
    }
}
