<?php

namespace SshManager\Tests\Unit;

use SshManager\Tests\Support\SshManagerTestCase;

/**
 * Version et branche du plugin (journalisées à l'installation et affichées dans la configuration du plugin).
 */
final class PluginInfoTest extends SshManagerTestCase {
    public function testPluginVersionComesFromInfoJson(): void {
        $info = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/plugin_info/info.json'), true);

        $this->assertSame($info['pluginVersion'], \sshmanager::getPluginVersion());
        $this->assertSame(['[VERSION] Plugin version: ' . $info['pluginVersion']], $this->logMessages('sshmanager', 'info'));
    }

    public function testPluginBranchComesFromTheUpdateEntry(): void {
        $this->assertSame('tests (github)', \sshmanager::getPluginBranch());
        $this->assertSame(['[BRANCH] Plugin branch: tests (github)'], $this->logMessages('sshmanager', 'info'));
    }
}
