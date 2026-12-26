<?php

namespace SshManager\Tests\Unit;

use SshManager\Tests\Support\SshManagerTestCase;

/**
 * Fichier des modèles de commandes absent ou invalide : erreur journalisée et exception en anglais (la page du
 * plugin affiche son propre message traduit). Les tests modifient la copie temporaire du plugin, remise en état
 * après chaque test.
 */
final class TemplateCommandsTest extends SshManagerTestCase {
    private string $file;
    private string $original;

    protected function setUp(): void {
        parent::setUp();
        $this->file = \JeedomCoreFake::$root . '/plugins/sshmanager/data/commands/commands.json';
        $this->original = (string) file_get_contents($this->file);
    }

    protected function tearDown(): void {
        file_put_contents($this->file, $this->original);
        parent::tearDown();
    }

    private function assertTemplateFailure(string $message, string $logLine): void {
        try {
            \sshmanager::getTemplateCommands();
            $this->fail('RuntimeException attendue');
        } catch (\RuntimeException $exception) {
            $this->assertSame($message, $exception->getMessage());
        }
        $this->assertSame([$logLine], $this->logMessages('sshmanager', 'error'));
    }

    public function testMissingFileIsReported(): void {
        unlink($this->file);

        $this->assertTemplateFailure('Command templates file missing or unreadable', '[TemplateCmds] Command templates file missing or unreadable: ' . (new \ReflectionClassConstant(\sshmanager::class, 'COMMANDS_FILEPATH'))->getValue());
    }

    public function testInvalidJsonIsReported(): void {
        file_put_contents($this->file, '{"modèle": ');

        $this->assertTemplateFailure('Invalid command templates file', '[TemplateCmds] Invalid command templates file (json: Syntax error)');
    }

    public function testJsonThatIsNotAnObjectIsReported(): void {
        file_put_contents($this->file, '"texte"');

        $this->assertTemplateFailure('Invalid command templates file: not a JSON object', '[TemplateCmds] Invalid command templates file: not a JSON object');
    }
}
