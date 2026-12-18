<?php

namespace SshManager\Tests\Integration;

use SshManager\Tests\Support\HostFactory;
use SshManager\Tests\Support\SshManagerTestCase;
use SshManager\Tests\Support\SshTestEnv;

/**
 * Lot de commandes (executeCmds) : un résultat par commande, à sa clé, avec sa sortie telle quelle (sans le
 * retour à la ligne final), sa sortie d'erreur séparée et son code de retour.
 */
final class ExecuteCmdsTest extends SshManagerTestCase {
    private \sshmanager $host;

    protected function setUp(): void {
        parent::setUp();
        $this->requireSshTarget();
        $this->host = HostFactory::passwordHost(SshTestEnv::get('SSH_TEST_USER_PASS'), SshTestEnv::get('SSH_TEST_PASSWORD_PASS'));
    }

    public function testOutputKeepsItsSpacesWithoutTheFinalNewline(): void {
        $this->assertSame("  mot  \n", $this->runCommand($this->host, "printf '  mot  \\n\\n'")->output);
    }

    public function testSingleZeroIsKept(): void {
        $this->assertSame('0', $this->runCommand($this->host, 'echo 0')->output);
    }

    public function testEmptyOutputIsASuccess(): void {
        $result = $this->runCommand($this->host, 'true');

        $this->assertTrue($result->isSuccess());
        $this->assertSame('', $result->output);
    }

    public function testStandardErrorIsSeparated(): void {
        $result = $this->runCommand($this->host, 'sshm-stderr');

        $this->assertSame('sortie standard', $result->output);
        $this->assertSame("sortie d'erreur\n", $result->errorOutput);
    }

    public function testExitStatusIsReportedWithoutWarning(): void {
        $results = \sshmanager::executeCmds($this->host->getId(), ['echec' => 'sshm-exit 3', 'succes' => 'true']);

        $this->assertSame(\sshmanager_commandStatus::Completed, $results['echec']->status);
        $this->assertSame(3, $results['echec']->exitStatus);
        $this->assertSame('code 3', $results['echec']->output);
        $this->assertFalse($results['echec']->isSuccess());
        $this->assertSame(0, $results['succes']->exitStatus);
        $this->assertSame([], $this->logMessages('sshmanager', 'warning'));
    }

    public function testAccentedCharactersAreKept(): void {
        $this->assertSame('Température : 21,5 °C – état : élevé', $this->runCommand($this->host, 'sshm-utf8')->output);
    }

    public function testLargeOutputIsComplete(): void {
        $lines = explode("\n", $this->runCommand($this->host, 'sshm-bigoutput 100000')->output);

        $this->assertCount(100000, $lines);
        $this->assertSame('1', $lines[0]);
        $this->assertSame('100000', $lines[99999]);
    }

    public function testResultsKeepTheKeysAndOrderOfTheBatch(): void {
        $results = \sshmanager::executeCmds($this->host->getId(), [
            'a' => 'echo a',
            'vide' => '  ',
            'nombre' => 42,
            7 => 'echo c',
        ]);

        $this->assertSame(['a', 'vide', 'nombre', 7], array_keys($results));
        $this->assertSame('a', $results['a']->output);
        $this->assertSame(\sshmanager_commandStatus::Rejected, $results['vide']->status);
        $this->assertSame(\sshmanager_commandStatus::Rejected, $results['nombre']->status);
        $this->assertSame(7, $results[7]->label);
        $this->assertSame('c', $results[7]->output);
        $this->assertSame([
            '[' . $this->host->getName() . "][vide] Commande rejetée : vide ou qui n'est pas une chaîne",
            '[' . $this->host->getName() . "][nombre] Commande rejetée : vide ou qui n'est pas une chaîne",
        ], $this->logMessages('sshmanager', 'warning'));
    }

    public function testCommandAndResultAreLoggedInDebug(): void {
        $this->runCommand($this->host, 'echo journal');

        $prefix = '[' . $this->host->getName() . '][commande] ';
        $this->assertContains($prefix . 'Cmd :: echo journal', $this->logMessages('sshmanager', 'debug'));
        $this->assertCount(1, $this->logMessagesContaining($prefix . 'Cmd Result (status completed, exit 0, ', 'sshmanager', 'debug'));
    }
}
