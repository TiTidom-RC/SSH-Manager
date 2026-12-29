<?php

namespace SshManager\Tests\Unit;

use SshManager\Tests\Support\HostFactory;
use SshManager\Tests\Support\SshManagerTestCase;

/**
 * Où un hôte est utilisé : customUsedBy() pour le graphique des liens du Core (seulement pour un hôte SSH Manager),
 * getHostUsage() pour l'encart « Références » de sa page (getUsedBy() du Core sur l'hôte et ses commandes, fusionné).
 */
final class HostUsageTest extends SshManagerTestCase {
    /**
     * Équipement d'un plugin client, avec sa clé de configuration.
     */
    private static function clientEqLogic(string $eqType, string $name, string $key, string $value): \eqLogic {
        $eqLogic = new \eqLogic();
        $eqLogic->setEqType_name($eqType);
        $eqLogic->setName($name);
        $eqLogic->setConfiguration($key, $value);
        $eqLogic->save();
        return $eqLogic;
    }

    private static function hostCmd(\sshmanager $host, string $name): \sshmanagerCmd {
        $cmd = new \sshmanagerCmd();
        $cmd->setEqLogic_id($host->getId());
        $cmd->setName($name);
        $cmd->save();
        return $cmd;
    }

    /**
     * Le Core appelle customUsedBy() pour tous ses objets : seul un hôte SSH Manager reçoit une réponse, jamais un
     * scénario ni une commande (avant la 1.2.7, des scenarioExpression faisaient planter le graphique des liens).
     */
    public function testCustomUsedByAnswersOnlyForAnSshManagerHost(): void {
        $host = HostFactory::host([], 'Hôte');
        $id = (string) $host->getId();
        $monitoring = self::clientEqLogic('Monitoring', 'Monitoring', 'SSHHostId', $id);
        $other = self::clientEqLogic('Autre', 'Autre plugin', 'host_id', $id);
        self::clientEqLogic('Monitoring', 'Autre hôte', 'SSHHostId', $id . '0');

        $found = \sshmanager::customUsedBy('eqLogic', $host->getId());

        $this->assertEqualsCanonicalizing([$monitoring->getId(), $other->getId()], array_map(fn($eqLogic) => $eqLogic->getId(), $found));
        $this->assertSame([], \sshmanager::customUsedBy('scenario', $host->getId()));
        $this->assertSame([], \sshmanager::customUsedBy('cmd', $host->getId()));
        $this->assertSame([], \sshmanager::customUsedBy('eqLogic', $monitoring->getId()), 'équipement d\'un autre plugin');
        $this->assertSame([], \sshmanager::customUsedBy('eqLogic', 999), 'ID inconnu');
    }

    /**
     * getHostUsage() : résultats de l'hôte et de ses commandes fusionnés par ID, réponses des plugins rangées selon
     * leur classe, sans l'hôte ni ses propres commandes.
     */
    public function testHostUsageMergesWithoutDuplicatesOrOwnObjects(): void {
        $host = HostFactory::host([], 'Hôte');
        $uname = self::hostCmd($host, 'Uname');
        $refresh = self::hostCmd($host, 'Refresh');
        $monitoring = self::clientEqLogic('Monitoring', 'Monitoring', 'SSHHostId', (string) $host->getId());
        $virtual = self::clientEqLogic('virtual', 'Virtuel', 'calcul', '#' . $uname->getId() . '#');
        $foreignCmd = new \cmd();
        $foreignCmd->setName('Copie');
        $foreignCmd->save();
        $scenario = (new \scenario())->setId(46);

        \JeedomCoreFake::$usedBy['eqLogic'][(int) $host->getId()] = ['eqLogic' => [$host], 'scenario' => [$scenario]];
        \JeedomCoreFake::$usedBy['cmd'][(int) $uname->getId()] = ['eqLogic' => [$virtual], 'cmd' => [$refresh, $foreignCmd], 'scenario' => [$scenario]];

        $usage = $host->getHostUsage();

        $this->assertEqualsCanonicalizing([$monitoring->getId(), $virtual->getId()], array_keys($usage['eqLogic']), 'hôte retiré, équipement Monitoring venu de customUsedBy()');
        $this->assertSame([$foreignCmd->getId()], array_keys($usage['cmd']), 'commandes de l\'hôte retirées');
        $this->assertSame([46], array_keys($usage['scenario']), 'un seul scénario pour deux usages');
        $this->assertSame([], $usage['view']);
        $this->assertSame(['eqLogic', 'cmd', 'scenario', 'object', 'interactDef', 'view', 'plan', 'plan3d'], array_keys($usage));
    }

    /**
     * Un plugin en erreur dans son customUsedBy() fait échouer getUsedBy() d'un objet : cet objet est sauté, avec un
     * avertissement, et l'encart garde le reste.
     */
    public function testHostUsageSkipsAFailingSearch(): void {
        $host = HostFactory::host([], 'Hôte');
        $uname = self::hostCmd($host, 'Uname');
        $scenario = (new \scenario())->setId(7);
        \JeedomCoreFake::$usedBy['eqLogic'][(int) $host->getId()] = ['scenario' => [$scenario]];
        \JeedomCoreFake::$usedBy['cmd'][(int) $uname->getId()] = new \Error('Call to undefined method');

        $usage = $host->getHostUsage();

        $this->assertSame([7], array_keys($usage['scenario']));
        $this->assertSame(['[Hôte][UsedBy] Search failed for [Aucun][Hôte][Uname] (error: Call to undefined method)'], $this->logMessages('sshmanager', 'warning'));
    }
}
