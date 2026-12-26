<?php

namespace SshManager\Tests\Unit;

use SshManager\Tests\Support\HostFactory;
use SshManager\Tests\Support\SshManagerTestCase;

require_once __DIR__ . '/../Support/AjaxPageCore.php';

/**
 * Encart « Références » de la page d'un hôte (action getUsedBy de la page ajax) : un nom contenant du HTML est affiché
 * tel quel, jamais interprété. Le Core enregistre sans les nettoyer les noms des vues, designs et interactions, et le
 * groupe d'un scénario.
 */
final class ReferencesPageTest extends SshManagerTestCase {
    protected function tearDown(): void {
        $_GET = [];
        parent::tearDown();
    }

    public function testNamesAreDisplayedAsTextExceptTheEquipmentLabel(): void {
        $host = HostFactory::host([], 'Hôte');
        $equipment = '<span class="label labelObjectHuman">Salon</span> Virtuel';
        \JeedomCoreFake::$usedBy['eqLogic'][(int) $host->getId()] = ['eqLogic' => [new \UsedByObjectFake(100, $equipment)]];
        $types = ['cmd', 'scenario', 'object', 'interactDef', 'view', 'plan', 'plan3d'];
        foreach ($types as $index => $type) {
            \JeedomCoreFake::$usedBy['eqLogic'][(int) $host->getId()][$type] = [new \UsedByObjectFake($index + 1, $type . ' <b>gras</b> & "fin"')];
        }

        $_GET = ['action' => 'getUsedBy', 'eqLogic_id' => (string) $host->getId()];
        try {
            require \JeedomCoreFake::$root . '/plugins/sshmanager/core/ajax/sshmanager.ajax.php';
            $this->fail('réponse attendue');
        } catch (\AjaxPageAnswer $answer) {
        }

        $this->assertTrue($answer->success, (string) $answer->result);
        $this->assertStringContainsString('>' . $equipment . '</a>', $answer->result, 'libellé de la pièce mis en forme par le Core');
        $this->assertStringNotContainsString('<b>', $answer->result);
        foreach ($types as $type) {
            $this->assertStringContainsString('>' . $type . ' &lt;b&gt;gras&lt;/b&gt; &amp; &quot;fin&quot;</a>', $answer->result);
        }
    }
}
