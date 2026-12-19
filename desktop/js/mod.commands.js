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

/* global domUtils, jeedomUtils, handleAjaxError */

/*
 * Fenêtre « Commandes SSH » (modèles de commandes). Ce script est rechargé à chaque ouverture, avec le contenu de la
 * fenêtre : la liste est remplie et son gestionnaire posé à chaque fois, sur les éléments neufs de la fenêtre.
 */
(() => {
    'use strict';

    const AJAX_URL = 'plugins/sshmanager/core/ajax/sshmanager.ajax.php';
    const FIELDS = ['name', 'description', 'ssh-command', 'type', 'subtype'];
    // Champ du modèle (commands.json) de chaque champ de la fenêtre
    const TEMPLATE_KEYS = Object.freeze({ 'name': 'name', 'description': 'description', 'ssh-command': 'command', 'type': 'type', 'subtype': 'subtype' });

    // Modèles chargés à cette ouverture, par clé
    let commands = {};

    /**
     * Remplit la liste des modèles de commandes, triés par libellé.
     * @param {string} [currentValue] - Modèle à sélectionner ; par défaut, celui déjà sélectionné
     * @returns {?Promise} requête AJAX, ou null si la liste n'est pas affichée
     */
    function buildSelectCommands(currentValue) {
        const selectCmd = document.querySelector('.selectCmdTemplate[data-l1key="ssh-select"]');
        if (!selectCmd) return null;
        if (currentValue === undefined) {
            currentValue = selectCmd.value;
        }

        selectCmd.innerHTML = '';
        selectCmd.add(new Option('{{Sélectionner une commande}}', '', true, true));

        return domUtils.ajax({
            type: 'POST',
            url: AJAX_URL,
            data: { action: 'getTemplateCommands' },
            dataType: 'json',
            global: false,
            error: function (request, status, error) {
                handleAjaxError(request, status, error);
            },
            success: function (data) {
                if (data.state !== 'ok') {
                    jeedomUtils.showAlert({ title: 'SSH Manager', message: data.result, level: 'danger', emptyBefore: false });
                    return;
                }
                commands = {};
                const sortedEntries = Object.entries(data.result).sort((a, b) =>
                    String(a[1].short_description).toLowerCase().localeCompare(String(b[1].short_description).toLowerCase())
                );
                for (const [key, value] of sortedEntries) {
                    commands[key] = value;
                    selectCmd.append(new Option(value.short_description, key));
                }
                selectCmd.value = currentValue;
            }
        });
    }

    /**
     * Recopie dans les champs de la fenêtre le modèle choisi, ou les vide.
     * @param {Event} event - Changement de la liste des modèles
     */
    function handleCommandChange(event) {
        const container = event.target.closest('#mod_commands');
        if (!container) return;
        const command = commands[event.target.value];
        for (const field of FIELDS) {
            const input = container.querySelector(`.cmdAttr[data-l1key="${field}"]`);
            if (input) {
                input.value = command ? (command[TEMPLATE_KEYS[field]] ?? '') : '';
            }
        }
    }

    const selectCmd = document.querySelector('.selectCmdTemplate[data-l1key="ssh-select"]');
    if (selectCmd) {
        selectCmd.addEventListener('change', handleCommandChange);
        buildSelectCommands('');
    }

    window.buildSelectCommands = buildSelectCommands;
})();
