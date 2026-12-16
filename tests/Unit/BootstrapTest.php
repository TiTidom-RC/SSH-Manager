<?php

namespace SshManager\Tests\Unit;

use SshManager\Tests\Support\HostFactory;
use SshManager\Tests\Support\SshManagerTestCase;

/**
 * Vérifie que la base des tests tient en place : classe chargée, faux Core, faux journal.
 */
final class BootstrapTest extends SshManagerTestCase {
    public function testPluginClassIsLoadedFromTemporaryTree(): void {
        $file = (new \ReflectionClass(\sshmanager::class))->getFileName();

        $this->assertSame(sys_get_temp_dir() . '/sshmanager-tests/plugins/sshmanager/core/class/sshmanager.class.php', $file);
    }

    public function testUnknownHostIdIsRejected(): void {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Invalid Host Id');

        \sshmanager::executeCmds(999, 'true');
    }

    public function testHostWithoutAddressFailsAndIsLogged(): void {
        $host = HostFactory::host([\sshmanager::CONFIG_USERNAME => 'personne']);

        $this->assertFalse(\sshmanager::checkSSHConnection($host->getId()));
        $this->assertContains('[hôte de test] Host name or IP not defined', $this->logMessages('sshmanager', 'error'));
    }
}
