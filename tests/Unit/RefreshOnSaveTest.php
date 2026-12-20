<?php

namespace SshManager\Tests\Unit;

use SshManager\Tests\Support\HostFactory;
use SshManager\Tests\Support\SshManagerTestCase;

/**
 * Rafraîchissement à la sauvegarde d'un équipement (option du plugin refreshOnSave) : lancé en arrière-plan
 * (utils::executeAsync, même fonction que l'auto-rafraîchissement), jamais dans la sauvegarde elle-même.
 */
final class RefreshOnSaveTest extends SshManagerTestCase {
    private static function infoCmd(\sshmanager $host, string $name, int $autorefresh = 1): \sshmanagerCmd {
        $cmd = new \sshmanagerCmd();
        $cmd->setEqLogic_id($host->getId());
        $cmd->setName($name);
        $cmd->setType('info');
        $cmd->setSubType('string');
        $cmd->setConfiguration('ssh-command', 'uname');
        $cmd->setConfiguration('autorefresh', $autorefresh);
        $cmd->save();
        return $cmd;
    }

    public function testRefreshIsStartedInTheBackgroundWithoutAnyConnection(): void {
        \config::save('refreshOnSave', '1', 'sshmanager');
        $host = HostFactory::host([\sshmanager::CONFIG_HOST => '192.0.2.1'], 'Hôte');
        self::infoCmd($host, 'Uname');

        $host->postSave();

        $this->assertSame([['class' => 'sshmanager', 'method' => 'cronEqLogic', 'options' => ['SSHManager_Id' => (int) $host->getId()]]], \JeedomCoreFake::$asyncCalls);
        $this->assertSame([], $this->logMessagesContaining('Opening SSH connection'), 'aucune connexion pendant la sauvegarde');
        $this->assertContains('[Hôte][RefreshOnSave] Refresh after save started in the background', $this->logMessages('sshmanager', 'debug'));
    }

    public function testNothingIsStartedWithoutACommandToRefresh(): void {
        \config::save('refreshOnSave', '1', 'sshmanager');
        $host = HostFactory::host([], 'Hôte');
        self::infoCmd($host, 'Manuelle', 0);

        $host->postSave();

        $this->assertSame([], \JeedomCoreFake::$asyncCalls);
        $this->assertContains('[Hôte][RefreshOnSave] No command to refresh', $this->logMessages('sshmanager', 'debug'));
    }

    public function testNothingIsStartedWhenTheOptionIsOffOrTheHostDisabled(): void {
        \config::save('refreshOnSave', '0', 'sshmanager');
        $host = HostFactory::host([], 'Hôte');
        self::infoCmd($host, 'Uname');
        $host->postSave();
        $this->assertSame([], \JeedomCoreFake::$asyncCalls, 'option décochée');

        \config::save('refreshOnSave', '1', 'sshmanager');
        $host->setIsEnable(0);
        $host->postSave();
        $this->assertSame([], \JeedomCoreFake::$asyncCalls, 'équipement désactivé');
    }
}
