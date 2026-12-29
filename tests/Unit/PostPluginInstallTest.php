<?php

namespace SshManager\Tests\Unit;

use SshManager\Tests\Support\HostFactory;
use SshManager\Tests\Support\SshManagerTestCase;

/**
 * sshmanager_post_plugin_install (plugin_info/install.php), appelée par le Core à chaque installation ou mise à jour, même
 * si le plugin est désactivé : fichiers d'anciennes versions supprimés. Et valeurs par défaut écrites à l'installation et
 * à la mise à jour.
 */
final class PostPluginInstallTest extends SshManagerTestCase {
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        require_once \JeedomCoreFake::$root . '/plugins/sshmanager/plugin_info/install.php';
    }

    /**
     * La page de Jeedom garde l'état d'une case d'un équipement à l'autre quand la valeur manque : elle existe donc toujours.
     */
    public function testStopOnTimeoutIsDefinedForExistingHostsOnly(): void {
        $old = HostFactory::host([\sshmanager::CONFIG_HOST => '192.168.0.5'], 'ancien');
        $checked = HostFactory::host([\sshmanager::CONFIG_STOP_ON_TIMEOUT => '1'], 'coché');

        \sshmanager_initDefaultConfig();

        $this->assertSame('0', $old->getConfiguration(\sshmanager::CONFIG_STOP_ON_TIMEOUT));
        $this->assertSame('1', $checked->getConfiguration(\sshmanager::CONFIG_STOP_ON_TIMEOUT));
        $this->assertSame([], $this->logMessages('sshmanager', 'warning'));
    }

    public function testNewHostHasItsDefaultValues(): void {
        $new = new \sshmanager();
        $new->preInsert();
        $created = new \sshmanager();
        $created->setConfiguration(\sshmanager::CONFIG_STOP_ON_TIMEOUT, '1');
        $created->preInsert();

        $this->assertSame('0', $new->getConfiguration(\sshmanager::CONFIG_STOP_ON_TIMEOUT));
        $this->assertSame(\sshmanager::DEFAULT_AUTH_METHOD, $new->getConfiguration(\sshmanager::CONFIG_AUTH_METHOD));
        $this->assertSame('1', $created->getConfiguration(\sshmanager::CONFIG_STOP_ON_TIMEOUT));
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
