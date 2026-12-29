<?php

namespace SshManager\Tests\Unit;

use SshManager\Tests\Support\SshManagerTestCase;

/**
 * Résultat d'une commande d'un lot (sshmanager_commandResult) et ses états (sshmanager_commandStatus).
 */
final class CommandResultTest extends SshManagerTestCase {
    private function makeResult(\sshmanager_commandStatus $status, ?int $exitStatus): \sshmanager_commandResult {
        return new \sshmanager_commandResult('libellé', $status, 'sortie', 'erreur', $exitStatus, 0.25);
    }

    public function testSuccessMeansCompletedWithExitStatusZero(): void {
        $this->assertTrue($this->makeResult(\sshmanager_commandStatus::Completed, 0)->isSuccess());
        $this->assertFalse($this->makeResult(\sshmanager_commandStatus::Completed, 3)->isSuccess());
        $this->assertFalse($this->makeResult(\sshmanager_commandStatus::Completed, null)->isSuccess());
        $this->assertFalse($this->makeResult(\sshmanager_commandStatus::TimedOut, null)->isSuccess());
        $this->assertFalse($this->makeResult(\sshmanager_commandStatus::ConnectionLost, null)->isSuccess());
        $this->assertFalse($this->makeResult(\sshmanager_commandStatus::Rejected, null)->isSuccess());
    }

    public function testPropertiesKeepWhatWasGiven(): void {
        $result = new \sshmanager_commandResult(7, \sshmanager_commandStatus::Completed, "  colonnes  ", "avertissement", 0, 1.5);

        $this->assertSame(7, $result->label);
        $this->assertSame(\sshmanager_commandStatus::Completed, $result->status);
        $this->assertSame('  colonnes  ', $result->output);
        $this->assertSame('avertissement', $result->errorOutput);
        $this->assertSame(0, $result->exitStatus);
        $this->assertSame(1.5, $result->duration);
        $this->assertFalse($result->stopped);
    }

    public function testResultIsReadOnly(): void {
        $result = $this->makeResult(\sshmanager_commandStatus::Completed, 0);

        $this->expectException(\Error::class);
        $result->output = 'modifiée';
    }

    public function testStatusValuesAreStable(): void {
        $this->assertSame(
            ['completed', 'timedOut', 'connectionLost', 'rejected'],
            array_map(fn (\sshmanager_commandStatus $status) => $status->value, \sshmanager_commandStatus::cases())
        );
    }
}
