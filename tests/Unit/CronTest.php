<?php

namespace SshManager\Tests\Unit;

use SshManager\Tests\Support\HostFactory;
use SshManager\Tests\Support\SshManagerTestCase;

/**
 * Tâches planifiées (cronCmd, cronEqLogic) et erreur affichée dans l'interface : une exception de SSH Manager,
 * déjà journalisée là où elle a été levée, ne l'est pas une seconde fois.
 */
final class CronTest extends SshManagerTestCase {
    private function infoCmd(\sshmanager $host): \sshmanagerCmd {
        $cmd = new \sshmanagerCmd();
        $cmd->setName('info');
        $cmd->setEqLogic_id($host->getId());
        $cmd->setType('info');
        $cmd->setSubType('string');
        $cmd->setConfiguration('ssh-command', 'true');
        $cmd->save();
        return $cmd;
    }

    public function testConfigurationErrorDuringScheduledRefreshIsLoggedOnce(): void {
        $host = HostFactory::host([\sshmanager::CONFIG_USERNAME => 'personne']);
        $target = $this->infoCmd($host);
        $refresh = new \sshmanagerCmd();
        $refresh->setName('rafraichir');
        $refresh->setEqLogic_id($host->getId());
        $refresh->setType('action');
        $refresh->setSubType('other');
        $refresh->setConfiguration('cmdType', 'refresh');
        $refresh->setConfiguration('cmdToRefresh', $target->getId());
        $refresh->save();

        \sshmanager::cronCmd(['cmd_id' => $refresh->getId()]);

        $this->assertSame(['[hôte de test] Host address not configured'], $this->logMessages('sshmanager', 'warning'));
        $this->assertSame([], $this->logMessages('sshmanager', 'error'));
    }

    public function testConfigurationErrorInCronEqLogicIsLoggedOnce(): void {
        $host = HostFactory::host([\sshmanager::CONFIG_HOST => '127.0.0.1', \sshmanager::CONFIG_COMMAND_TIMEOUT => 'long']);
        $this->infoCmd($host);

        \sshmanager::cronEqLogic(['SSHManager_Id' => $host->getId()]);

        $this->assertSame(['[hôte de test] Invalid command timeout: expected an integer number of seconds, at least 1'], $this->logMessages('sshmanager', 'warning'));
        $this->assertSame([], $this->logMessages('sshmanager', 'error'));
    }

    public function testActionOnMisconfiguredHostShowsATranslatedError(): void {
        $host = HostFactory::host([\sshmanager::CONFIG_USERNAME => 'personne']);
        $action = new \sshmanagerCmd();
        $action->setName('action');
        $action->setEqLogic_id($host->getId());
        $action->setType('action');
        $action->setSubType('other');
        $action->setConfiguration('ssh-command', 'true');
        $action->save();

        try {
            $action->execute([]);
            $this->fail('Exception attendue');
        } catch (\Exception $exception) {
            $this->assertSame('Exécution de la commande SSH impossible (Host address not configured)', $exception->getMessage());
            $this->assertInstanceOf(\sshmanager_configurationException::class, $exception->getPrevious());
        }
        $this->assertSame(['[hôte de test] Host address not configured'], $this->logMessages('sshmanager', 'warning'));
    }
}
