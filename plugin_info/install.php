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

require_once dirname(__FILE__) . '/../../../core/php/core.inc.php';

/**
 * Valeurs par défaut de la configuration du plugin, écrites seulement si la clé est vide.
 * Appelée à l'installation et à la mise à jour.
 */
function sshmanager_initDefaultConfig(): void {
    $defaults = array(
        'refreshOnSave'    => '1',
        'disableUpdateMsg' => '0',
        'strictHostKey'    => '0',
        'sshDebug'         => 'off',
    );
    foreach ($defaults as $key => $value) {
        if (config::byKey($key, 'sshmanager') == '') {
            config::save($key, $value, 'sshmanager');
        }
    }
}

function sshmanager_install() {
    // Get Plugin Version from plugin_info/info.json
    $pluginVersion = sshmanager::getPluginVersion();
    config::save('pluginVersion', $pluginVersion, 'sshmanager');

    // Get Plugin Branch
    $pluginBranch = sshmanager::getPluginBranch();
    config::save('pluginBranch', $pluginBranch, 'sshmanager');

    message::removeAll('sshmanager');
    message::add('sshmanager', 'Installation du plugin SSH Manager :: v' . $pluginVersion, 'install');

    sshmanager_initDefaultConfig();
}

function sshmanager_update() {
    // Get Plugin Version from plugin_info/info.json
    $pluginVersion = sshmanager::getPluginVersion();
    config::save('pluginVersion', $pluginVersion, 'sshmanager');

    // Get Plugin Branch
    $pluginBranch = sshmanager::getPluginBranch();
    config::save('pluginBranch', $pluginBranch, 'sshmanager');

    if (config::byKey('disableUpdateMsg', 'sshmanager', '0') == '0') {
        message::removeAll('sshmanager');
        message::add('sshmanager', 'Mise à jour du plugin SSH Manager :: v' . $pluginVersion, 'update');
    }

    sshmanager_initDefaultConfig();

    /* Ménage dans les répertoires du plugin si besoin */
    $pluginDir = dirname(__DIR__);
    try {
        $pathsToRemove = array(
            // Accepte fichiers ET répertoires (rm -rf) — ajouter ici les chemins à supprimer à chaque mise à jour
            $pluginDir . '/desktop/js/mod.add.sshmanager.js',
            // Restes de la 1.x, que le Core ne nettoie pas (racine et vendor/) : fichiers de développement, exclus de
            // l'archive depuis la 2.0, et fichiers de phpseclib 3 absents de phpseclib 4 (jamais chargés). À la mise à jour
            // de phpseclib, retirer de cette liste tout fichier que la nouvelle version livrerait.
            $pluginDir . '/composer.json',
            $pluginDir . '/composer.lock',
            $pluginDir . '/CLAUDE.md',
            $pluginDir . '/phpstan.neon.dist',
            $pluginDir . '/.github',
            $pluginDir . '/.vscode',
            $pluginDir . '/.gitattributes',
            $pluginDir . '/.gitignore',
            $pluginDir . '/vendor/paragonie/random_compat',
            $pluginDir . '/vendor/phpseclib/phpseclib/phpseclib/bootstrap.php',
            $pluginDir . '/vendor/phpseclib/phpseclib/phpseclib/Crypt/Random.php',
            $pluginDir . '/vendor/phpseclib/phpseclib/phpseclib/Exception/BadModeException.php',
            $pluginDir . '/vendor/phpseclib/phpseclib/phpseclib/Exception/FileNotFoundException.php',
            $pluginDir . '/vendor/phpseclib/phpseclib/phpseclib/Exception/InconsistentSetupException.php',
            $pluginDir . '/vendor/phpseclib/phpseclib/phpseclib/Exception/InsufficientSetupException.php',
            $pluginDir . '/vendor/phpseclib/phpseclib/phpseclib/Exception/UnableToConnectException.php',
            $pluginDir . '/vendor/phpseclib/phpseclib/phpseclib/Exception/UnsupportedFormatException.php',
            $pluginDir . '/vendor/phpseclib/phpseclib/phpseclib/Exception/UnsupportedOperationException.php',
        );
        $cleanupRemoved = 0;
        $cleanupErrors = 0;
        foreach ($pathsToRemove as $path) {
            if (file_exists($path)) {
                $output = array();
                $returnVar = 0;
                exec('rm -rf ' . escapeshellarg($path) . ' 2>&1', $output, $returnVar);
                if ($returnVar !== 0) {
                    $cleanupErrors++;
                    log::add('sshmanager', 'warning', '[CLEANUP_KO] Cannot remove "' . $path . '" (exit code ' . $returnVar . ', rm: ' . implode(' ', $output) . ')');
                } else {
                    $cleanupRemoved++;
                    log::add('sshmanager', 'info', '[CLEANUP_OK] Path removed: ' . $path);
                }
            }
        }
        $cleanupSummary = count($pathsToRemove) . ' path(s) checked, ' . $cleanupRemoved . ' removed';
        if ($cleanupErrors > 0) {
            $cleanupSummary .= ', ' . $cleanupErrors . ' error(s)';
        }
        log::add('sshmanager', 'debug', '[CLEANUP] ' . $cleanupSummary);
    } catch (Exception $e) {
        log::add('sshmanager', 'warning', '[CLEANUP_KO] Cleanup failed (error: ' . $e->getMessage() . ')');
    }
}

function sshmanager_remove() {
    // Close all active SSH and SFTP connections
    try {
        sshmanager::closeAllConnections();
        log::add('sshmanager', 'info', '[REMOVE] All SSH and SFTP connections closed');
    } catch (Exception $e) {
        log::add('sshmanager', 'error', '[REMOVE] Cannot close connections (error: ' . $e->getMessage() . ')');
    }
    
    // Remove all cron jobs
    foreach (eqLogic::byType('sshmanager', false) as $sshmanager) {
        $cron = cron::byClassAndFunction('sshmanager', 'cronEqLogic', array('SSHManager_Id' => intval($sshmanager->getId())));
        if (is_object($cron)) {
            $cron->remove();
        }
    }
}
