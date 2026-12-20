<?php

/* This file is part of Jeedom.
 *
 * Jeedom is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Jeedom is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Jeedom. If not, see <http://www.gnu.org/licenses/>.
 */

try {
    require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';
    include_file('core', 'authentification', 'php');

    if (!isConnect('admin')) {
        throw new Exception(__('401 - Accès non autorisé', __FILE__));
    }

    /* Fonction permettant l'envoi de l'entête 'Content-Type: application/json'
     En V3 : indiquer l'argument 'true' pour contrôler le token d'accès Jeedom
     En V4 : autoriser l'exécution d'une méthode 'action' en GET en indiquant le(s) nom(s) de(s) action(s) dans un tableau en argument
    */
    ajax::init(array());

    if (init('action') == 'getRemoteHosts') {
        $remoteHosts = array();
        if (class_exists('sshmanager')) {
            $remoteHosts = sshmanager::getRemoteHosts();
        } 
        ajax::success($remoteHosts);
    }

    if (init('action') == 'getSSHHost') {
        $id = init('id');
        if (!$id) {
            throw new Exception(__('ID manquant', __FILE__));
        }
        $eqLogic = eqLogic::byId($id);
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'sshmanager') {
            throw new Exception(__('Equipement SSH introuvable', __FILE__));
        }
        // Convert to array for JavaScript consumption
        $result = array(
            'id' => $eqLogic->getId(),
            'name' => $eqLogic->getName(),
            'configuration' => $eqLogic->getConfiguration()
        );
        ajax::success($result);
    }

    if (init('action') == 'getTemplateCommands') {
        $commands = sshmanager::getTemplateCommands();
        ajax::success($commands);
    }

    // Encart « Références » de la page d'un hôte : où l'hôte ou l'une de ses commandes est utilisé dans Jeedom, un groupe
    // par type d'objet (boutons et couleurs de la fenêtre « Utilisé par » d'une commande du Core).
    if (init('action') == 'getUsedBy') {
        $eqLogic = eqLogic::byId(init('eqLogic_id'));
        if (!($eqLogic instanceof sshmanager)) {
            throw new Exception(__('Equipement SSH introuvable', __FILE__));
        }
        $usage = $eqLogic->getHostUsage();
        $button = function ($href, $class, $label) {
            return '<a href="' . $href . '" class="btn btn-xs ' . $class . '">' . $label . '</a>';
        };
        $groups = array();

        foreach ($usage['eqLogic'] as $usedBy) {
            $line = '';
            try {
                $plugin = plugin::byId($usedBy->getEqType_name());
                $line = '<a class="btn btn-xs btn-info"><img class="img-responsive" style="width:15px;display:inline-block;" src="' . $plugin->getPathImgIcon() . '" /> ' . $plugin->getName() . ' </a> - ';
            } catch (Exception $e) {
                // Plugin introuvable (désinstallé) : l'équipement est affiché sans son icône.
            }
            $groups[__('Equipement(s)', __FILE__)][] = $line . $button($usedBy->getLinkToConfiguration(), $usedBy->getIsEnable() == 1 ? 'btn-info' : 'btn-secondary', $usedBy->getHumanName(true));
        }
        foreach ($usage['cmd'] as $usedBy) {
            $cmdEqLogic = $usedBy->getEqLogic();
            $groups[__('Commande(s)', __FILE__)][] = $button(is_object($cmdEqLogic) ? $cmdEqLogic->getLinkToConfiguration() : '#', 'btn-primary', $usedBy->getHumanName());
        }
        foreach ($usage['scenario'] as $usedBy) {
            $groups[__('Scénario(s)', __FILE__)][] = $button($usedBy->getLinkToConfiguration() . '&search=' . urlencode($eqLogic->getHumanName()), $usedBy->getIsActive() == 1 ? 'btn-primary' : 'btn-info', $usedBy->getHumanName());
        }
        foreach ($usage['object'] as $usedBy) {
            $groups[__('Résumé(s)', __FILE__)][] = $button('index.php?v=d&p=object&id=' . $usedBy->getId(), 'btn-primary', $usedBy->getHumanName(false, true));
        }
        foreach ($usage['interactDef'] as $usedBy) {
            $groups[__('Interaction(s)', __FILE__)][] = $button($usedBy->getLinkToConfiguration(), 'btn-primary', $usedBy->getHumanName());
        }
        foreach ($usage['view'] as $usedBy) {
            $groups[__('Vue(s)', __FILE__)][] = $button('index.php?v=d&p=view&view_id=' . $usedBy->getId(), 'btn-primary', $usedBy->getName());
        }
        foreach ($usage['plan'] as $usedBy) {
            $groups[__('Design(s)', __FILE__)][] = $button('index.php?v=d&p=plan&plan_id=' . $usedBy->getId(), 'btn-primary', $usedBy->getName());
        }
        foreach ($usage['plan3d'] as $usedBy) {
            $groups[__('Design(s) 3D', __FILE__)][] = $button('index.php?v=d&p=plan3d&plan3d_id=' . $usedBy->getId(), 'btn-primary', $usedBy->getName());
        }

        $counts = array();
        foreach ($usage as $type => $objects) {
            $counts[] = $type . ' ' . count($objects);
        }
        log::add('sshmanager', 'debug', '[' . $eqLogic->getName() . '][UsedBy] Références trouvées : ' . implode(', ', $counts));

        $return = '';
        foreach ($groups as $label => $lines) {
            $return .= '<div><strong>' . $label . '</strong><br/>' . implode('<br/>', $lines) . '</div>';
        }
        ajax::success($return !== '' ? $return : '<i>' . __('Aucune', __FILE__) . '</i>');
    }

    throw new Exception(__('Aucune méthode correspondante à : ', __FILE__) . init('action'));
    /*     * *********Catch exception*************** */
} catch (Exception $e) {
    ajax::error(displayException($e), $e->getCode());
}
