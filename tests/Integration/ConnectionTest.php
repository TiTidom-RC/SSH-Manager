<?php

namespace SshManager\Tests\Integration;

use SshManager\Tests\Support\HostFactory;
use SshManager\Tests\Support\SshManagerTestCase;
use SshManager\Tests\Support\SshTestEnv;

/**
 * Caractérisation (v1.2.6, phpseclib 3) : ouverture, réutilisation et fermeture des connexions SSH.
 * Les échecs de connexion sont rendus par false : le contrat (exceptions typées) les changera.
 */
final class ConnectionTest extends SshManagerTestCase {
    protected function setUp(): void {
        parent::setUp();
        $this->requireSshTarget();
    }

    public function testWrongPasswordFailsWithErrorLogs(): void {
        $host = HostFactory::passwordHost(SshTestEnv::get('SSH_TEST_USER_PASS'), 'mot-de-passe-faux');
        $target = SshTestEnv::get('SSH_TEST_USER_PASS') . '@' . SshTestEnv::get('SSH_TEST_HOST') . ':' . SshTestEnv::get('SSH_TEST_PORT');

        $this->assertFalse(\sshmanager::checkSSHConnection($host->getId()));
        $this->assertSame([
            '[' . $host->getName() . '] >>>> SSH2 Login failed for ' . $target,
            '[' . $host->getName() . '] SSH2 Login Exception :: SSH2 Login failed for ' . $target . '; please check username and password or ssh key.',
        ], $this->logMessages('sshmanager', 'error'));
    }

    public function testClosedPortFailsImmediately(): void {
        $host = HostFactory::passwordHost('sshm-pass', 'inutile', [\sshmanager::CONFIG_PORT => '2299']);

        $start = microtime(true);
        $this->assertFalse(\sshmanager::checkSSHConnection($host->getId()));
        $this->assertLessThan(1.0, microtime(true) - $start);
        $this->assertSame(
            ['[' . $host->getName() . '] SSH2 Login Exception :: Cannot connect to 127.0.0.1:2299. Error 111. Connection refused'],
            $this->logMessages('sshmanager', 'error')
        );
    }

    public function testConnectionIsReusedBetweenCommands(): void {
        $host = HostFactory::passwordHost(SshTestEnv::get('SSH_TEST_USER_PASS'), SshTestEnv::get('SSH_TEST_PASSWORD_PASS'));

        $this->assertSame('un', \sshmanager::executeCmds($host->getId(), 'echo un'));
        $this->assertSame('deux', \sshmanager::executeCmds($host->getId(), 'echo deux'));
        $created = array_filter($this->logMessages('sshmanager', 'debug'), fn (string $message) => strpos($message, 'Creating SSH2 client') !== false);
        $this->assertCount(1, $created);
    }

    public function testCloseConnectionReportsWhetherOneWasOpen(): void {
        $host = HostFactory::passwordHost(SshTestEnv::get('SSH_TEST_USER_PASS'), SshTestEnv::get('SSH_TEST_PASSWORD_PASS'));
        \sshmanager::executeCmds($host->getId(), 'true');

        $this->assertTrue(\sshmanager::closeConnection($host->getId()));
        $this->assertFalse(\sshmanager::closeConnection($host->getId()));
        $this->assertContains('[' . $host->getName() . '] No active connection to close', $this->logMessages('sshmanager', 'debug'));
    }
}
