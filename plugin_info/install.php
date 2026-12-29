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

require_once __DIR__ . '/../../../core/php/core.inc.php';

/**
 * Valeurs par défaut de la configuration du plugin et de ses équipements, écrites seulement si la clé est vide.
 * Appelée à l'installation et à la mise à jour.
 */
function sshmanager_initDefaultConfig(): void {
    $defaults = [
        'refreshOnSave'    => '1',
        'disableUpdateMsg' => '0',
        'strictHostKey'    => '0',
        'sshDebug'         => 'off',
    ];
    foreach ($defaults as $key => $value) {
        if (config::byKey($key, 'sshmanager') == '') {
            config::save($key, $value, 'sshmanager');
        }
    }
    foreach (eqLogic::byType('sshmanager') as $host) {
        if ($host->getConfiguration(sshmanager::CONFIG_STOP_ON_TIMEOUT) != '') {
            continue;
        }
        try {
            $host->setConfiguration(sshmanager::CONFIG_STOP_ON_TIMEOUT, '0');
            $host->save(true); // enregistrement seul : pas de rafraîchissement des valeurs, donc pas de connexion SSH
        } catch (\Throwable $e) {
            log::add('sshmanager', 'warning', '[' . $host->getName() . '] Default value not saved (error: ' . $e->getMessage() . ')');
        }
    }
}

/**
 * Ménage dans les répertoires du plugin : fichiers d'anciennes versions.
 *
 * Appelée par le Core après chaque installation ou mise à jour du plugin, même désactivé, avant sshmanager_install ou
 * sshmanager_update. N'utilise pas la classe sshmanager : le Core ne la charge pas quand le plugin est désactivé.
 */
function sshmanager_post_plugin_install(): void {
    $pluginDir = dirname(__DIR__);
    try {
        $pathsToRemove = [
            // Accepte fichiers ET répertoires (rm -rf) — ajouter ici les chemins à supprimer à chaque mise à jour
            $pluginDir . '/desktop/js/mod.add.sshmanager.js',
            // Fichiers de développement livrés par la 1.x (exclus de l'archive depuis la 2.0)
            $pluginDir . '/composer.json',
            $pluginDir . '/composer.lock',
            $pluginDir . '/CLAUDE.md',
            $pluginDir . '/README.md',
            $pluginDir . '/phpstan.neon.dist',
            $pluginDir . '/.github',
            $pluginDir . '/.vscode',
            $pluginDir . '/docs',
            $pluginDir . '/tests',
            $pluginDir . '/.gitattributes',
            $pluginDir . '/.gitignore',
        ];
        $cleanupRemoved = 0;
        $cleanupErrors = 0;
        foreach ($pathsToRemove as $path) {
            if (file_exists($path)) {
                $output = [];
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

function sshmanager_install(): void {
    // Get Plugin Version from plugin_info/info.json
    $pluginVersion = sshmanager::getPluginVersion();
    config::save('pluginVersion', $pluginVersion, 'sshmanager');

    // Get Plugin Branch
    $pluginBranch = sshmanager::getPluginBranch();
    config::save('pluginBranch', $pluginBranch, 'sshmanager');

    message::removeAll('sshmanager', 'install');
    message::add('sshmanager', sprintf(__('Activation du plugin SSH Manager (version %s)', __FILE__), $pluginVersion), '', 'install');

    sshmanager_initDefaultConfig();
}

function sshmanager_update(): void {
    // Get Plugin Version from plugin_info/info.json
    $pluginVersion = sshmanager::getPluginVersion();
    config::save('pluginVersion', $pluginVersion, 'sshmanager');

    // Get Plugin Branch
    $pluginBranch = sshmanager::getPluginBranch();
    config::save('pluginBranch', $pluginBranch, 'sshmanager');

    if (config::byKey('disableUpdateMsg', 'sshmanager', '0') == '0') {
        message::removeAll('sshmanager', 'update');
        message::add('sshmanager', sprintf(__('Mise à jour du plugin SSH Manager (version %s)', __FILE__), $pluginVersion), '', 'update');
    }

    sshmanager_initDefaultConfig();
}

function sshmanager_remove(): void {
    // Close all active SSH and SFTP connections
    try {
        sshmanager::closeAllConnections();
        log::add('sshmanager', 'info', '[REMOVE] All SSH and SFTP connections closed');
    } catch (Exception $e) {
        log::add('sshmanager', 'error', '[REMOVE] Cannot close connections (error: ' . $e->getMessage() . ')');
    }
    
    // Remove all cron jobs
    foreach (eqLogic::byType('sshmanager', false) as $sshmanager) {
        $cron = cron::byClassAndFunction('sshmanager', 'cronEqLogic', ['SSHManager_Id' => (int) $sshmanager->getId()]);
        if (is_object($cron)) {
            $cron->remove();
        }
    }
}
