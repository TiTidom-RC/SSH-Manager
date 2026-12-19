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

    // Fenêtre « Clés des serveurs » : oubli de la clé d'un équipement, ou de tous.
    if (init('action') == 'forgetHostKey') {
        $eqLogic = eqLogic::byId(init('id'));
        if (!($eqLogic instanceof sshmanager)) {
            throw new Exception(__('Equipement SSH introuvable', __FILE__));
        }
        $eqLogic->forgetHostKey();
        ajax::success();
    }

    // Bouton « Tester la connexion » de la page de l'équipement : message traduit, détail de SSH Manager entre parenthèses.
    if (init('action') == 'testConnection') {
        $eqLogic = eqLogic::byId(init('id'));
        if (!($eqLogic instanceof sshmanager)) {
            throw new Exception(__('Equipement SSH introuvable', __FILE__));
        }
        try {
            $hostKey = $eqLogic->testConnection();
        } catch (sshmanager_exception $e) {
            // Déjà journalisée là où elle a été levée.
            $reason = match (true) {
                $e instanceof sshmanager_configurationException => __('Configuration incomplète ou invalide (%s)', __FILE__),
                $e instanceof sshmanager_hostKeyException => __('Connexion refusée : la clé du serveur SSH ne correspond pas à celle enregistrée (%s)', __FILE__),
                $e instanceof sshmanager_connectionException => __('Connexion impossible (%s)', __FILE__),
                $e instanceof sshmanager_authenticationException => __('Authentification refusée (%s)', __FILE__),
                default => __('Test de connexion impossible (%s)', __FILE__),
            };
            throw new Exception(sprintf($reason, $e->getMessage()), 0, $e);
        }
        ajax::success($hostKey === null
            ? __('Connexion et authentification réussies', __FILE__)
            : sprintf(__('Connexion et authentification réussies (clé du serveur : %s %s)', __FILE__), $hostKey['type'], $hostKey['fingerprint']));
    }

    if (init('action') == 'forgetAllHostKeys') {
        ajax::success(sshmanager::forgetAllHostKeys());
    }

    if (init('action') == 'getTemplateCommands') {
        try {
            $commands = sshmanager::getTemplateCommands();
        } catch (RuntimeException $e) {
            // Déjà journalisée ; message traduit pour la page, avec le message de SSH Manager en détail.
            throw new Exception(sprintf(__('Fichier des modèles de commandes introuvable ou invalide (%s)', __FILE__), $e->getMessage()), 0, $e);
        }
        ajax::success($commands);
    }

    if (init('action') == 'getUsedBy') {
        $return = '';
        $eqLogic = eqLogic::byId(init('eqLogic_id'));
        $usedByEqlogics = sshmanager::customUsedBy('eqLogic', init('eqLogic_id'));
        foreach ($usedByEqlogics as $usedByEqLogic) {
            $plugin = plugin::byId($usedByEqLogic->getEqType_name());
            $return .= '<a class="btn btn-xs btn-info"><img class="img-responsive" style="width:15px;display:inline-block;" src="' . $plugin->getPathImgIcon() . '" /> ' . $plugin->getName(). ' </a>';
            if ($usedByEqLogic->getIsEnable() != 1) {
                log::add('sshmanager', 'debug', '[' . $eqLogic->getName() . '][UsedByEqLogic] Equipment ' . $usedByEqLogic->getHumanName(false) . ' uses this host and is disabled');
                $return .= ' - <a href="' . $usedByEqLogic->getLinkToConfiguration() . '" class="btn btn-xs btn-secondary">' . $usedByEqLogic->getHumanName(true) . '</a><br/>';
            } else {
                log::add('sshmanager', 'debug', '[' . $eqLogic->getName() . '][UsedByEqLogic] Equipment ' . $usedByEqLogic->getHumanName(false) . ' uses this host and is enabled');
                $return .= ' - <a href="' . $usedByEqLogic->getLinkToConfiguration() . '" class="btn btn-xs btn-info">' . $usedByEqLogic->getHumanName(true) . '</a><br/>';
            }
        }
        $usedByScenarios = sshmanager::customUsedBy('scenario', init('eqLogic_id'));
        if (count($usedByScenarios) == 0) {
            log::add('sshmanager', 'debug', '[' . $eqLogic->getName() . '][UsedByScenario] Equipment ' . $eqLogic->getHumanName(false) . ' is not used by any scenario');
            ajax::success($return);
        } else {
            log::add('sshmanager', 'debug', '[' . $eqLogic->getName() . '][UsedByScenario] Equipment ' . $eqLogic->getHumanName(false) . ' is used by: ' . json_encode($usedByScenarios));
        }
        foreach ($usedByScenarios as $usedByScenario) {
            $scenario = $usedByScenario->getSubElement()->getElement()->getScenario();
            if ($scenario->getIsActive() != 1) {
                log::add('sshmanager', 'debug', '[' . $eqLogic->getName() . '][UsedByScenario] Expression ' . $usedByScenario->getHumanName(false) . ' uses this host, scenario disabled');
                $return .= '<a href="' . $scenario->getLinkToConfiguration() . '&search=' . urlencode($eqLogic->getHumanName()) . '" class="btn btn-xs btn-info">' . $scenario->getHumanName(true) . '</a><br/>';
            } else {
                log::add('sshmanager', 'debug', '[' . $eqLogic->getName() . '][UsedByScenario] Expression ' . $usedByScenario->getHumanName(false) . ' uses this host, scenario enabled');
                $return .= '<a href="' . $scenario->getLinkToConfiguration() . '&search=' . urlencode($eqLogic->getHumanName()) . '" class="btn btn-xs btn-primary">' . $scenario->getHumanName(true) . '</a><br/>';
            }
        }
        ajax::success($return);
    }

    throw new Exception(sprintf(__('Aucune méthode correspondante à : %s', __FILE__), init('action')));
    /*     * *********Catch exception*************** */
} catch (Exception $e) {
    ajax::error(displayException($e), $e->getCode());
}
