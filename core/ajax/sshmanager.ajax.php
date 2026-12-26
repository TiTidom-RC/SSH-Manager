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

/**
 * Bouton « Tester la connexion » (page de l'équipement et fenêtre « Ajouter / Éditer un hôte ») : message de réussite,
 * ou exception au message traduit, avec le détail de SSH Manager entre parenthèses (échec déjà journalisé là où il a
 * été levé).
 */
function sshmanagerTestConnection(sshmanager $host): string {
    try {
        $hostKey = $host->testConnection();
    } catch (sshmanager_exception $e) {
        $reason = match (true) {
            $e instanceof sshmanager_configurationException => __('Configuration incomplète ou invalide (%s)', __FILE__),
            $e instanceof sshmanager_hostKeyException => __('Connexion refusée : clé du serveur SSH refusée (%s)', __FILE__),
            $e instanceof sshmanager_connectionException => __('Connexion impossible (%s)', __FILE__),
            $e instanceof sshmanager_authenticationException => __('Authentification refusée (%s)', __FILE__),
            default => __('Test de connexion impossible (%s)', __FILE__),
        };
        throw new Exception(sprintf($reason, $e->getMessage()), 0, $e);
    }
    return sprintf(__('Connexion et authentification réussies (clé du serveur : %s %s)', __FILE__), $hostKey['type'], $hostKey['fingerprint']);
}

try {
    require_once __DIR__ . '/../../../../core/php/core.inc.php';
    include_file('core', 'authentification', 'php');

    if (!isConnect('admin')) {
        throw new Exception(__('401 - Accès non autorisé', __FILE__));
    }

    /* Fonction permettant l'envoi de l'entête 'Content-Type: application/json'
     En V3 : indiquer l'argument 'true' pour contrôler le token d'accès Jeedom
     En V4 : autoriser l'exécution d'une méthode 'action' en GET en indiquant le(s) nom(s) de(s) action(s) dans un tableau en argument
    */
    ajax::init([]);

    if (init('action') == 'getRemoteHosts') {
        $remoteHosts = [];
        if (class_exists('sshmanager')) {
            $remoteHosts = sshmanager::getRemoteHosts();
        } 
        ajax::success($remoteHosts);
    }

    if (init('action') == 'getSSHHost') {
        $eqLogic = eqLogic::byId(init('id'));
        if (!($eqLogic instanceof sshmanager)) {
            throw new Exception(__('Equipement SSH introuvable', __FILE__));
        }
        // Convert to array for JavaScript consumption
        $result = [
            'id' => $eqLogic->getId(),
            'name' => $eqLogic->getName(),
            'configuration' => $eqLogic->getConfiguration()
        ];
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

    // Tester la connexion, page de l'équipement : configuration enregistrée.
    if (init('action') == 'testConnection') {
        $eqLogic = eqLogic::byId(init('id'));
        if (!($eqLogic instanceof sshmanager)) {
            throw new Exception(__('Equipement SSH introuvable', __FILE__));
        }
        ajax::success(sshmanagerTestConnection($eqLogic));
    }

    // Tester la connexion, fenêtre « Ajouter / Éditer un hôte » : valeurs saisies, non enregistrées.
    if (init('action') == 'testHostValues') {
        $configuration = json_decode(init('configuration'), true);
        if (!is_array($configuration)) {
            throw new Exception(__('Valeurs de l\'hôte illisibles', __FILE__));
        }
        // Hôte édité : sa clé de serveur enregistrée est vérifiée ; ID vide pour un ajout.
        $editedHost = null;
        if (init('id') != '') {
            $editedHost = eqLogic::byId(init('id'));
            if (!($editedHost instanceof sshmanager)) {
                throw new Exception(__('Equipement SSH introuvable', __FILE__));
            }
        }
        ajax::success(sshmanagerTestConnection(sshmanager::draftHost((string) init('name'), $configuration, $editedHost)));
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

    // Encart « Références » de la page d'un hôte : où l'hôte ou l'une de ses commandes est utilisé dans Jeedom, un groupe
    // par type d'objet (boutons et couleurs de la fenêtre « Utilisé par » d'une commande du Core).
    if (init('action') == 'getUsedBy') {
        $eqLogic = eqLogic::byId(init('eqLogic_id'));
        if (!($eqLogic instanceof sshmanager)) {
            throw new Exception(__('Equipement SSH introuvable', __FILE__));
        }
        $usage = $eqLogic->getHostUsage();
        // Nom affiché en texte : le Core enregistre sans les nettoyer ceux des vues, designs et interactions.
        // $isHtml : libellé déjà mis en forme par le Core (équipement, avec la couleur et l'icône de sa pièce).
        $button = fn(string $href, string $class, string $label, bool $isHtml = false): string => '<a href="' . $href . '" class="btn btn-xs ' . $class . '">' . ($isHtml ? $label : htmlspecialchars($label)) . '</a>';
        $groups = [];

        foreach ($usage['eqLogic'] as $usedBy) {
            $line = '';
            try {
                $plugin = plugin::byId($usedBy->getEqType_name());
                $line = '<a class="btn btn-xs btn-info"><img class="img-responsive" style="width:15px;display:inline-block;" src="' . $plugin->getPathImgIcon() . '" /> ' . $plugin->getName() . ' </a> - ';
            } catch (Exception) {
                // Plugin introuvable (désinstallé) : l'équipement est affiché sans son icône.
            }
            $groups[__('Equipement(s)', __FILE__)][] = $line . $button($usedBy->getLinkToConfiguration(), $usedBy->getIsEnable() == 1 ? 'btn-info' : 'btn-secondary', $usedBy->getHumanName(true), true);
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

        $counts = [];
        foreach ($usage as $type => $objects) {
            $counts[] = $type . ' ' . count($objects);
        }
        log::add('sshmanager', 'debug', '[' . $eqLogic->getName() . '][UsedBy] References found: ' . implode(', ', $counts));

        $return = '';
        foreach ($groups as $label => $lines) {
            $return .= '<div><strong>' . $label . '</strong><br/>' . implode('<br/>', $lines) . '</div>';
        }
        ajax::success($return !== '' ? $return : '<i>' . __('Aucune', __FILE__) . '</i>');
    }

    throw new Exception(sprintf(__('Aucune méthode correspondante à : %s', __FILE__), init('action')));
    /*     * *********Catch exception*************** */
} catch (Exception $e) {
    ajax::error(displayException($e), $e->getCode());
}
