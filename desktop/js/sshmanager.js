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

(() => {
    'use strict';

    // DOM Selectors constants (better minification + no string repetition + immutable)
    const SELECTORS = Object.freeze({
        TABLE_CMD: '#table_cmd',
        EQ_ID: '.eqLogicAttr[data-l1key=id]'
    });

    // Sous-types proposés par le plugin, selon le type de la commande. Couleur et Message ne le sont pas : leur valeur
    // est un texte libre, qu'on ne peut pas insérer sans risque dans une commande SSH.
    const SUBTYPES = Object.freeze({
        info: Object.freeze({ numeric: '{{Numérique}}', binary: '{{Binaire}}', string: '{{Autre}}' }),
        action: Object.freeze({ other: '{{Défaut}}', slider: '{{Curseur}}', select: '{{Liste}}' })
    });
    const UNSUPPORTED_SUBTYPE_LABELS = Object.freeze({ message: '{{Message}}', color: '{{Couleur}}' });

    /**
     * Remplit la liste des sous-types d'une commande avec ceux du plugin pour son type. Le Core ne construit pas la
     * sienne (pas de conteneur .subType dans la ligne) et utilise celle-ci comme la sienne : valeur, champs affichés
     * selon le sous-type, sauvegarde. Sous-type enregistré mais non proposé (Couleur ou Message d'une ancienne
     * commande) : affiché avec la mention « non pris en charge », pour que la sauvegarde ne le change pas sans prévenir.
     * @param {HTMLElement} row - Ligne de la commande (data-saved-type, data-saved-sub-type : valeurs enregistrées)
     * @param {string} [type] - Type de la commande ; par défaut, celui de sa liste des types
     */
    function fillSubTypes(row, type) {
        const select = row.querySelector('.cmdAttr[data-l1key="subType"]');
        if (!select) return;
        type = type || row.querySelector('.cmdAttr[data-l1key="type"]')?.value || 'info';
        const subTypes = SUBTYPES[type] || {};
        const saved = type === row.dataset.savedType ? row.dataset.savedSubType : '';

        select.innerHTML = '';
        for (const [value, label] of Object.entries(subTypes)) {
            select.add(new Option(label, value));
        }
        if (saved && !(saved in subTypes)) {
            // Couleur ou Message : signalés ; un autre sous-type inconnu de cette liste (ajouté un jour par le Core)
            // garde simplement son nom.
            const label = saved in UNSUPPORTED_SUBTYPE_LABELS ? `${UNSUPPORTED_SUBTYPE_LABELS[saved]} ({{non pris en charge}})` : saved;
            select.add(new Option(label, saved));
        }
        if (saved) {
            select.value = saved;
        }
    }
    /**
     * Fonction permettant l'affichage des commandes dans l'équipement
     * @param {Object} _cmd - Commande à ajouter
     */
    function addCmdToTable(_cmd) {
        if (!isset(_cmd)) {
            _cmd = { configuration: {} }
        }
        if (!isset(_cmd.configuration)) {
            _cmd.configuration = {}
        }

        const displayRefresh = init(_cmd.logicalId) != 'refresh' ? 'block' : 'none';
        const showValueSelect = init(_cmd.logicalId) != 'refresh';
        
        const selCmdType = `
            <select style="width:120px;" class="cmdAttr form-control input-sm" data-l1key="configuration" data-l2key="cmdType">
                <option value="command">{{SSH}}</option>
                <option value="refresh">{{Refresh}}</option>
                <option hidden value="refreshAll">{{Refresh All}}</option>
            </select>
        `;

        // Cellules de la ligne ; la ligne elle-même (tr.cmd) est créée plus bas.
        const cells = `
                <!-- ID -->
                <td class="hidden-xs">
                    <span class="cmdAttr" data-l1key="id"></span>
                </td>
                
                <!-- Nom de la commande -->
                <td>
                    <div class="input-group">
                        <input class="cmdAttr form-control input-sm roundedLeft" data-l1key="name" placeholder="{{Nom de la commande}}">
                        <span class="input-group-btn"><a class="cmdAction btn btn-sm btn-default" data-l1key="chooseIcon" title="{{Choisir une icône}}"><i class="fas fa-icons"></i></a></span>
                        <span class="cmdAttr input-group-addon roundedRight" data-l1key="display" data-l2key="icon" style="font-size:19px;padding:0 5px 0 0!important;"></span>
                    </div>
                    ${showValueSelect ? `
                    <select class="cmdAttr form-control input-sm" data-l1key="value" style="display:none;margin-top:5px;" title="{{Commande info liée}}">
                        <option value="">{{Aucune}}</option>
                    </select>
                    ` : ''}
                </td>
                
                <!-- Type Cmd -->
                <td>
                    <span class="cmdType" style="display:${displayRefresh};" type="${init(_cmd.configuration.cmdType)}">${selCmdType}</span>
                </td>

                <!-- Type -->
                <td>
                    <span class="type" style="display:${displayRefresh};" type="${init(_cmd.type)}">${jeedom.cmd.availableType()}</span>
                    <span class="cmdSubType" style="display:${displayRefresh};"><select class="cmdAttr form-control input-sm" data-l1key="subType" style="width:120px;margin-top:5px;"></select></span>
                </td>

                <!-- Request -->
                <td>
                    <textarea rows="2" class="cmdAttr form-control input-sm" data-l1key="configuration" data-l2key="ssh-command"></textarea>
                </td>

                <!-- Paramètres -->
                <td class="tdOptions">
                    <!-- Paramètres->Auto-Refresh -->
                    <div class="cmdOptionAutoRefresh">
                        <label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="configuration" data-l2key="autorefresh" checked />{{Auto-Refresh}}</label>
                    </div>
                    
                    <!-- Paramètres->RefreshCmdSelect -->
                    <select class="cmdAttr form-control input-sm" data-l1key="configuration" data-l2key="cmdToRefresh" style="display:none;margin-top:5px;" title="{{Commande à rafraîchir}}">
                        <option value="">{{Aucune}}</option>
                    </select>

                    <!-- Paramètres->cmdCronRefresh -->
                    <div class="input-group divCmdCronRefresh" style="display:none;margin-top:5px;">
                        <input class="cmdAttr form-control input-sm roundedLeft" data-l1key="configuration" data-l2key="cmdCronRefresh" placeholder="{{Cron (? = Assistant)}}">
                        <span class="input-group-btn"><a class="btn btn-sm btn-default cursor jeeHelper roundedRight" data-helper="cron" title="{{Assistant Cron}}"><i class="fas fa-question-circle"></i></a></span>
                    </div>

                    <!-- Paramètres->Service -->
                    <div class="cmdTypeConfig" data-type="service" style="display:none;">
                        <input class="cmdAttr form-control input-sm" data-l1key="configuration" data-l2key="serviceName" placeholder="{{Nom du Service}}">
                        <input class="cmdAttr form-control input-sm" data-l1key="configuration" data-l2key="serviceAction" placeholder="{{Action du Service}}">
                    </div>
                </td>

                <!-- Options -->
                <td>
                    <label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="isVisible" checked />{{Afficher}}</label>
                    <label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="isHistorized" />{{Historiser}}</label>
                    <label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="display" data-l2key="invertBinary"/>{{Inverser}}</label>
                    <div style="margin-top:7px;">
                        <input class="tooltips cmdAttr form-control input-sm" data-l1key="configuration" data-l2key="minValue" placeholder="{{Min}}" title="{{Min}}" style="width:30%;max-width:80px;display:inline-block;margin-right:2px;">
                        <input class="tooltips cmdAttr form-control input-sm" data-l1key="configuration" data-l2key="maxValue" placeholder="{{Max}}" title="{{Max}}" style="width:30%;max-width:80px;display:inline-block;margin-right:2px;">
                        <input class="tooltips cmdAttr form-control input-sm" data-l1key="unite" placeholder="Unité" title="{{Unité}}" style="width:30%;max-width:80px;display:inline-block;margin-right:2px;">
                    </div>
                    <!-- Liste de valeurs d'une commande Liste (affichée par le Core pour ce seul sous-type) -->
                    <input class="tooltips cmdAttr form-control input-sm" data-l1key="configuration" data-l2key="listValue" placeholder="{{Liste de valeurs : valeur|libellé;valeur|libellé}}" title="{{Valeurs possibles de #select#, par ex. restart|Redémarrer;stop|Arrêter}}" style="margin-top:5px;">
                </td>
                
                <!-- Etat (State) -->
                <td>
                    <span class="cmdAttr" data-l1key="htmlstate"></span>
                </td>

                <!-- Actions -->
                <td>
                    ${is_numeric(_cmd.id) ? `
                    <a class="btn btn-default btn-xs cmdAction" data-action="configure"><i class="fas fa-cogs"></i></a>
                    <a class="btn btn-default btn-xs cmdAction" data-action="test"><i class="fas fa-rss"></i> {{Tester}}</a>
                    ` : ''}
                    <i class="fas fa-minus-circle pull-right cmdAction cursor" data-action="remove" title="{{Supprimer la commande}}"></i>
                </td>
        `;

        const newRow = Object.assign(document.createElement('tr'), {
            className: 'cmd',
            innerHTML: cells
        });
        newRow.setAttribute('data-cmd_id', init(_cmd.id));
        newRow.dataset.savedType = init(_cmd.type);
        newRow.dataset.savedSubType = init(_cmd.subType);
        fillSubTypes(newRow, init(_cmd.type));
        // Posé sur la liste des types de la ligne : passe avant le gestionnaire du Core, qui trouve ainsi la liste des
        // sous-types du nouveau type, en sélectionne le premier et affiche les champs correspondants.
        newRow.querySelector('.cmdAttr[data-l1key="type"]')?.addEventListener('change', () => fillSubTypes(newRow));
        
        // Cache table body for performance
        const tableBody = document.querySelector(`${SELECTORS.TABLE_CMD} tbody`);
        if (!tableBody) return console.error('Table body not found');
        
        // setJeeValues (plus bas) déclenche le changement de chaque champ, qui affiche les options selon le type.
        tableBody.appendChild(newRow);

        // Cache eqLogic ID to avoid multiple DOM queries
        const eqLogicIdElement = document.querySelector(SELECTORS.EQ_ID);
        if (!eqLogicIdElement) return console.error('Equipment ID element not found');

        jeedom.eqLogic.buildSelectCmd({
            id: eqLogicIdElement.jeeValue(),
            filter: { type: 'info' },
            error: function (error) {
                jeedomUtils.showAlert({ message: error.message, level: 'danger' })
            },
            success: function (result) {
                newRow.querySelector('.cmdAttr[data-l1key="value"]')?.insertAdjacentHTML('beforeend', result)
                newRow.querySelector('.cmdAttr[data-l1key="configuration"][data-l2key="cmdToRefresh"]')?.insertAdjacentHTML('beforeend', result)
                newRow.setJeeValues(_cmd, '.cmdAttr')
                jeedom.cmd.changeType(newRow, init(_cmd.subType))
            }
        })
    }

    /**
     * Bouton « Tester la connexion » : teste la configuration enregistrée de l'équipement (connexion et
     * authentification). Refusé tant que la page a des modifications non sauvegardées : le test porterait sur les
     * anciennes valeurs.
     * @param {HTMLElement} button - Bouton cliqué
     */
    function testConnection(button) {
        if (button.classList.contains('disabled')) return;
        const eqLogicId = document.querySelector(SELECTORS.EQ_ID)?.jeeValue();
        if (!is_numeric(eqLogicId) || jeeFrontEnd.modifyWithoutSave) {
            jeedomUtils.showAlert({ title: 'SSH Manager', message: "{{Sauvegardez l'équipement avant de tester la connexion}}", level: 'warning' });
            return;
        }
        const icon = button.querySelector('i');
        button.classList.add('disabled');
        icon?.classList.replace('fa-plug', 'fa-spinner');
        icon?.classList.add('fa-spin');
        const done = () => {
            button.classList.remove('disabled');
            icon?.classList.remove('fa-spin');
            icon?.classList.replace('fa-spinner', 'fa-plug');
        };
        domUtils.ajax({
            type: 'POST',
            url: 'plugins/sshmanager/core/ajax/sshmanager.ajax.php',
            data: { action: 'testConnection', id: eqLogicId },
            dataType: 'json',
            global: false,
            error: function (request) {
                done();
                jeedomUtils.showAlert({ title: 'SSH Manager', message: request?.responseJSON?.result || "{{Erreur lors du test de connexion}}", level: 'danger' });
            },
            success: function (data) {
                done();
                jeedomUtils.showAlert({ title: 'SSH Manager', message: data.result, level: data.state === 'ok' ? 'success' : 'danger' });
            }
        });
    }

    // Gestionnaires de la page : nommés, retirés puis reposés à chaque exécution du script, et retirés par le Core au
    // changement de page (registerEvent).
    document.body.unRegisterEvent('change', 'sshmanagerPageChange').registerEvent('change', function sshmanagerPageChange(event) {
        if (event.target.classList.contains("cmdAttr") && event.target.getAttribute("data-l1key") === "type") {
            const tr = event.target.closest("tr");
            const type = event.target.value;
            const autoRefresh = tr.querySelector(".cmdOptionAutoRefresh");

            if (!autoRefresh) return;
            
            if (type === "info") {
                autoRefresh.seen();
            } else {
                autoRefresh.unseen();
            }
        }

        if (event.target.classList.contains("cmdAttr") && event.target.getAttribute("data-l1key") === "configuration" && event.target.getAttribute("data-l2key") === "cmdType") {
            const tr = event.target.closest("tr");

            tr.querySelectorAll(".cmdTypeConfig").forEach(config => config.unseen());

            if (event.target.value === "refreshAll") {
                tr.querySelector(".cmdAttr[data-l1key='configuration'][data-l2key='ssh-command']")?.unseen();
                tr.querySelector('.cmdAttr[data-l1key="configuration"][data-l2key="cmdToRefresh"]')?.unseen();
                tr.querySelector('.divCmdCronRefresh')?.unseen();
            
            } else if (event.target.value === "refresh" ) {
                const typeSelect = tr.querySelector(".cmdAttr[data-l1key='type']");
                typeSelect.value = "action";
                typeSelect.dispatchEvent(new Event("change"));
                tr.querySelector(".type")?.unseen();
                tr.querySelector(".cmdSubType")?.unseen();

                tr.querySelector(".cmdOptionAutoRefresh")?.unseen();
                tr.querySelector(".cmdAttr[data-l1key='configuration'][data-l2key='ssh-command']")?.unseen();
                tr.querySelector('.cmdAttr[data-l1key="configuration"][data-l2key="cmdToRefresh"]')?.seen();
                tr.querySelector('.divCmdCronRefresh')?.seen();
            
            } else if (event.target.value === "command") {
                tr.querySelector(".type")?.seen();
                tr.querySelector(".cmdSubType")?.seen();

                tr.querySelector(".cmdAttr[data-l1key='configuration'][data-l2key='ssh-command']")?.seen();
                tr.querySelector('.cmdAttr[data-l1key="configuration"][data-l2key="cmdToRefresh"]')?.unseen();
                tr.querySelector('.divCmdCronRefresh')?.unseen();
            
            } else {
                tr.querySelector(".cmdOptionAutoRefresh")?.unseen();
                tr.querySelector(".cmdAttr[data-l1key='configuration'][data-l2key='ssh-command']")?.unseen();
                tr.querySelector('.cmdAttr[data-l1key="configuration"][data-l2key="cmdToRefresh"]')?.unseen();
                tr.querySelector('.divCmdCronRefresh')?.unseen();
            
            }
        }
    });

    /**
     * Called by Jeedom when equipment is displayed
     * Loads usage information and re-initializes authentication display
     * @param {Object} _eqLogic - Equipment data from Jeedom
     */
    function printEqLogic(_eqLogic) {
        if (!_eqLogic) return;
        
        // Load UsedBy information
        domUtils.ajax({
            type: 'POST',
            url: 'plugins/sshmanager/core/ajax/sshmanager.ajax.php',
            data: {
                action: 'getUsedBy',
                eqLogic_id: _eqLogic.id
            },
            dataType: 'json',
            error: function (error) {
                jeedomUtils.showAlert({ message: error.message, level: 'danger' })
            },
            success: function (data) {
                if (data.state !== 'ok') {
                    jeedomUtils.showAlert({ title: 'SSH Manager', message: data.result, level: 'warning', emptyBefore: false });
                    return;
                }
                document.getElementById('div_eqLogicList').innerHTML = data.result;
            }
        });
        
        // Reinitialize authentication fields display after Jeedom's setJeeValues
        const authMethodSelect = document.querySelector(`.eqLogicAttr[data-l2key="${window.CONFIG_AUTH_METHOD || 'auth-method'}"]`);
        if (authMethodSelect && window.handleAuthMethodChange) {
            // Pass the value directly from _eqLogic instead of waiting for setJeeValues
            const configKey = window.CONFIG_AUTH_METHOD || 'auth-method';
            const authMethodValue = _eqLogic?.configuration?.[configKey];
            if (authMethodValue) {
                window.handleAuthMethodChange(authMethodValue);
            } else {
                // Fallback: trigger with the select element
                setTimeout(() => window.handleAuthMethodChange({ currentTarget: authMethodSelect }), 50);
            }
        }
    }

    document.body.unRegisterEvent('click', 'sshmanagerPageClick').registerEvent('click', function sshmanagerPageClick(event) {
        const locationTarget = event.target.closest('.pluginAction[data-action=openLocation]');
        if (locationTarget) {
            event.preventDefault();
            window.open(locationTarget.getAttribute('data-location'), '_blank', null);
            return;
        }
        const testButton = event.target.closest('#bt_sshmanagerTestConnection');
        if (testButton) {
            testConnection(testButton);
            return;
        }
        if (event.target.closest('.pluginAction[data-action=openHostKeys]')) {
            jeeDialog.dialog({
                id: 'md_sshmanagerHostKeys',
                title: '{{Clés des serveurs}}',
                contentUrl: 'index.php?v=d&plugin=sshmanager&modal=mod.hostkeys',
                width: '70%',
                height: '65%',
            });
            return;
        }
        if (event.target.closest('.btnTemplateCmds')) {
            jeeDialog.dialog({
                id: 'mod_commands',
                title: '{{Commandes SSH (SSH Manager)}}',
                width: 850,
                height: 615,
                top: '10vh',
                contentUrl: 'index.php?v=d&plugin=sshmanager&modal=mod.commands',
                callback: function () {
                },
                buttons: {
                    confirm: {
                        label: '{{Ajouter}}',
                        className: 'success',
                        callback: {
                            click: function (event) {
                                let response = jeeDialog.get('#mod_commands', 'content')
                                let new_name = response.querySelector('.cmdAttr[data-l1key="name"]').value;
                                let new_cmd = response.querySelector('.cmdAttr[data-l1key="ssh-command"]').value;
                                let new_type = response.querySelector('.cmdAttr[data-l1key="type"]').value;
                                let new_subtype = response.querySelector('.cmdAttr[data-l1key="subtype"]').value;

                                if (new_name === '' || new_cmd === '' || new_type === '' || new_subtype === '') {
                                    jeedomUtils.showAlert({ title: 'SSH Manager', message: '{{Veuillez sélectionner une commande}}', level: 'warning', emptyBefore: false });
                                    return
                                }

                                addCmdToTable({
                                    'type': (new_type === '' ? 'info' : new_type),
                                    'subType': (new_subtype === '' ? 'string' : new_subtype),
                                    'name': new_name,
                                    configuration: {
                                        'cmdType': 'command',
                                        'ssh-command': new_cmd
                                    }
                                });
                                jeeFrontEnd.modifyWithoutSave = true;

                                jeedomUtils.showAlert({ title: 'SSH Manager', message: "{{Commande ajoutée : pensez à sauvegarder l'équipement}} (" + new_name + ')', level: 'success', emptyBefore: false });
                                jeeDialog.get('#mod_commands').destroy()
                            }
                        }
                    },
                    cancel: {
                        label: '{{Annuler}}',
                        className: 'warning',
                        callback: {
                            click: function () {
                                jeeDialog.get('#mod_commands').destroy()
                            }
                        }
                    }
                }
            });
        }
    });

    // Appelées par le Core ; à exposer à chaque exécution : le Core les remet à undefined à chaque changement de page.
    window.addCmdToTable = addCmdToTable;
    window.printEqLogic = printEqLogic;

})();
