<?php

namespace SshManager\Tests\Support;

use PHPUnit\Framework\TestCase;

/**
 * Base des tests : faux Core remis à zéro avant chaque test, connexions SSH et SFTP fermées après
 * (SSH Manager les garde en cache statique pour toute la durée du processus).
 */
abstract class SshManagerTestCase extends TestCase {
    protected function setUp(): void {
        \JeedomCoreFake::reset();
    }

    protected function tearDown(): void {
        \sshmanager::closeAllConnections();
    }

    /**
     * Saute le test si la cible ssh-test n'est pas utilisable, avec la marche à suivre.
     */
    protected function requireSshTarget(): void {
        $reason = SshTestEnv::unavailableReason();
        if ($reason !== null) {
            $this->markTestSkipped($reason);
        }
    }

    /**
     * Exécute une seule commande (lot d'un élément) et rend son résultat.
     */
    protected function runCommand(\sshmanager $host, string $command, ?int $timeout = null): \sshmanager_commandResult {
        return \sshmanager::executeCmds($host->getId(), ['commande' => $command], $timeout)['commande'];
    }

    /**
     * Messages journalisés contenant un texte.
     *
     * @return list<string>
     */
    protected function logMessagesContaining(string $text, string $plugin = 'sshmanager', ?string $level = null): array {
        return array_values(array_filter($this->logMessages($plugin, $level), fn (string $message) => strpos($message, $text) !== false));
    }

    /**
     * Messages journalisés par un plugin, éventuellement filtrés par niveau.
     *
     * @return list<string>
     */
    protected function logMessages(string $plugin = 'sshmanager', ?string $level = null): array {
        $messages = [];
        foreach (\JeedomCoreFake::$logs as $entry) {
            if ($entry['log'] === $plugin && ($level === null || $entry['level'] === $level)) {
                $messages[] = $entry['message'];
            }
        }
        return $messages;
    }
}
