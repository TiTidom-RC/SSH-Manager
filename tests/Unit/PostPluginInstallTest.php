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
