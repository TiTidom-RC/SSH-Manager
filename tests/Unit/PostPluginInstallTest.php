<?php

namespace SshManager\Tests\Unit;

use SshManager\Tests\Support\SshManagerTestCase;

/**
 * sshmanager_post_plugin_install (plugin_info/install.php), appelée par le Core à chaque installation ou mise à jour, même
 * si le plugin est désactivé : fichiers d'anciennes versions supprimés.
 */
final class PostPluginInstallTest extends SshManagerTestCase {
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        require_once \JeedomCoreFake::$root . '/plugins/sshmanager/plugin_info/install.php';
    }

    public function testDevelopmentFilesOfOldVersionsAreRemoved(): void {
        // Tout fichier exclu de l'archive peut venir d'une ancienne version : la mise à jour du Core ne supprime rien
        preg_match_all('/^(\/\S+) export-ignore$/m', (string) file_get_contents(dirname(__DIR__, 2) . '/.gitattributes'), $excluded);
        $this->assertGreaterThanOrEqual(7, count($excluded[1]));
        $pluginDir = \JeedomCoreFake::$root . '/plugins/sshmanager';
        foreach ($excluded[1] as $path) {
            mkdir($pluginDir . $path, 0777, true);
            file_put_contents($pluginDir . $path . '/fichier', 'ancien fichier');
        }

        \sshmanager_post_plugin_install();

        $this->assertSame([], array_filter($excluded[1], fn(string $path) => file_exists($pluginDir . $path)));
        $this->assertFileExists($pluginDir . '/plugin_info/info.json');
        $this->assertSame([], $this->logMessages('sshmanager', 'warning'));
    }

    public function testFilesOfOldVersionsAreRemoved(): void {
        $pluginDir = \JeedomCoreFake::$root . '/plugins/sshmanager';
        file_put_contents($pluginDir . '/composer.json', 'ancien fichier');

        \sshmanager_post_plugin_install();

        $this->assertFileDoesNotExist($pluginDir . '/composer.json');
        $this->assertFileExists($pluginDir . '/plugin_info/info.json');
        $this->assertSame(['[CLEANUP_OK] Path removed: ' . $pluginDir . '/composer.json'], $this->logMessagesContaining('[CLEANUP', 'sshmanager', 'info'));
        $this->assertSame([], $this->logMessages('sshmanager', 'warning'));
    }
}
