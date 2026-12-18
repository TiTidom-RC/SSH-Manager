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
        try {
            \sshmanager::executeCmds(999, ['true']);
            $this->fail('sshmanager_configurationException attendue');
        } catch (\sshmanager_configurationException $exception) {
            $this->assertSame('Hôte SSH Manager introuvable (ID 999)', $exception->getMessage());
            $this->assertNull($exception->getHostId());
        }
        $this->assertSame(['Hôte SSH Manager introuvable (ID 999)'], $this->logMessages('sshmanager', 'warning'));
    }

    public function testEquipmentOfAnotherPluginIsRejected(): void {
        $other = new \eqLogic();
        $other->setName('autre plugin');
        $other->setEqType_name('Monitoring');
        $other->save();

        $this->expectException(\sshmanager_configurationException::class);

        \sshmanager::checkConnection($other->getId());
    }

    public function testHostWithoutAddressFailsAndIsLogged(): void {
        $host = HostFactory::host([\sshmanager::CONFIG_USERNAME => 'personne']);

        $this->expectException(\sshmanager_configurationException::class);
        try {
            \sshmanager::checkConnection($host->getId());
        } finally {
            $this->assertContains("[hôte de test] Adresse IP ou nom d'hôte non configuré", $this->logMessages('sshmanager', 'warning'));
        }
    }
}
