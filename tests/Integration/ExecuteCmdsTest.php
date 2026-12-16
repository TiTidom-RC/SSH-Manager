<?php

namespace SshManager\Tests\Integration;

use SshManager\Tests\Support\HostFactory;
use SshManager\Tests\Support\SshManagerTestCase;
use SshManager\Tests\Support\SshTestEnv;

/**
 * Caractérisation (v1.2.6, phpseclib 3) : sortie rendue par executeCmds.
 * Le code de retour est ignoré et la sortie d'erreur mélangée à la sortie : le point S3 (résultat structuré)
 * les séparera.
 */
final class ExecuteCmdsTest extends SshManagerTestCase {
    private \sshmanager $host;

    protected function setUp(): void {
        parent::setUp();
        $this->requireSshTarget();
        $this->host = HostFactory::passwordHost(SshTestEnv::get('SSH_TEST_USER_PASS'), SshTestEnv::get('SSH_TEST_PASSWORD_PASS'));
    }

    public function testOutputIsTrimmed(): void {
        $this->assertSame('mot', \sshmanager::executeCmds($this->host->getId(), "printf '  mot  \\n\\n'"));
    }

    public function testSingleZeroIsKept(): void {
        $this->assertSame('0', \sshmanager::executeCmds($this->host->getId(), 'echo 0'));
    }

    public function testEmptyOutputIsEmptyStringAndLogged(): void {
        $this->assertSame('', \sshmanager::executeCmds($this->host->getId(), 'true', 'Rien'));
        $this->assertContains('[' . $this->host->getName() . '] Rien :: Empty Result', $this->logMessages('sshmanager', 'debug'));
    }

    public function testStandardErrorIsMixedIntoOutput(): void {
        $this->assertSame("sortie standard\nsortie d'erreur", \sshmanager::executeCmds($this->host->getId(), 'sshm-stderr'));
    }

    public function testExitCodeIsIgnored(): void {
        $this->assertSame('code 3', \sshmanager::executeCmds($this->host->getId(), 'sshm-exit 3'));
    }

    public function testAccentedCharactersAreKept(): void {
        $this->assertSame('Température : 21,5 °C – état : élevé', \sshmanager::executeCmds($this->host->getId(), 'sshm-utf8'));
    }

    public function testLargeOutputIsComplete(): void {
        $lines = explode("\n", \sshmanager::executeCmds($this->host->getId(), 'sshm-bigoutput 100000'));

        $this->assertCount(100000, $lines);
        $this->assertSame('1', $lines[0]);
        $this->assertSame('100000', $lines[99999]);
    }

    public function testCommandListReturnsResultsInOrder(): void {
        $results = \sshmanager::executeCmds($this->host->getId(), ['echo a', '  ', 'echo c']);

        $this->assertSame(['a', '', 'c'], $results);
        $this->assertContains('[' . $this->host->getName() . '] Cmd :: Empty command (array)', $this->logMessages('sshmanager', 'warning'));
    }
}
