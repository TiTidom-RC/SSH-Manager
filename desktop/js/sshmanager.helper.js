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

/* global domUtils, jeedom, jeedomUtils, jeeDialog, handleAjaxError */

/*
 * Aide pour les plugins qui utilisent SSH Manager (Monitoring…) : liste des hôtes (select .sshmanagerHelper[data-helper=list],
 * remplie par window.buildSelectHost) et boutons Ajouter / Éditer (.sshmanagerHelper[data-helper=add|edit]), qui ouvrent la
 * fenêtre d'un hôte. Chargé par la page du plugin client : le gestionnaire est nommé, retiré puis reposé, et le Core le
 * retire au changement de page.
 */
(() => {
    'use strict';

    const AJAX_URL = 'plugins/sshmanager/core/ajax/sshmanager.ajax.php';
    const MODAL_ID = 'mod_add_sshmanager';

    // Constantes envoyées par PHP (sendVarToJS, dans la fenêtre de l'hôte)
    const config = () => ({
        authMethod: window.CONFIG_AUTH_METHOD || 'auth-method',
        host: window.CONFIG_HOST || 'host',
        port: window.CONFIG_PORT || 'port',
        timeout: window.CONFIG_COMMAND_TIMEOUT || 'timeout',
        username: window.CONFIG_USERNAME || 'username',
        password: window.CONFIG_PASSWORD || 'password',
        sshKey: window.CONFIG_SSH_KEY || 'ssh-key',
        passphrase: window.CONFIG_SSH_PASSPHRASE || 'ssh-passphrase',
        defaultAuthMethod: window.AUTH_METHOD_PASSWORD || 'password',
    });

    document.body.unRegisterEvent('click', 'sshmanagerHelperClick').registerEvent('click', function sshmanagerHelperClick(event) {
        const helperElement = event.target.closest('.sshmanagerHelper');
        if (!helperElement) return;
        const helper = helperElement.getAttribute('data-helper');
        if (helper === 'add') {
            event.preventDefault();
            openSSHModal(null);
        } else if (helper === 'edit') {
            event.preventDefault();
            editSelectedHost();
        }
    });

    /**
     * Ouvre la fenêtre d'édition de l'hôte sélectionné dans la liste.
     */
    function editSelectedHost() {
        const hostId = document.querySelector('.sshmanagerHelper[data-helper=list]')?.value;
        if (!hostId) {
            jeedomUtils.showAlert({ title: 'SSH Manager', message: '{{Veuillez sélectionner un hôte SSH}}', level: 'warning' });
            return;
        }

        domUtils.ajax({
            type: 'POST',
            url: AJAX_URL,
            data: { action: 'getSSHHost', id: hostId },
            dataType: 'json',
            error: function (request, status, error) {
                handleAjaxError(request, status, error);
            },
            success: function (data) {
                if (data.state !== 'ok' || !data.result) {
                    jeedomUtils.showAlert({ title: 'SSH Manager', message: data.state !== 'ok' ? data.result : '{{Hôte SSH introuvable}}', level: 'danger' });
                    return;
                }
                openSSHModal(data.result);
            }
        });
    }

    /**
     * Remplit les champs de la fenêtre avec l'hôte édité.
     * @param {ParentNode} content - Contenu de la fenêtre
     * @param {Object} hostData - Hôte (id, name, configuration)
     */
    function fillModalFields(content, hostData) {
        const keys = config();
        const configuration = hostData.configuration || {};
        const setValue = (selector, value) => {
            const input = content.querySelector(selector);
            if (input) input.value = value ?? '';
        };
        setValue('.eqLogicAttr[data-l1key="id"]', hostData.id);
        setValue('.eqLogicAttr[data-l1key="name"]', hostData.name);
        const authMethod = configuration[keys.authMethod] || keys.defaultAuthMethod;
        setValue(`.eqLogicAttr[data-l2key="${keys.authMethod}"]`, authMethod);
        for (const key of [keys.host, keys.port, keys.timeout, keys.username, keys.password, keys.sshKey, keys.passphrase]) {
            setValue(`.eqLogicAttr[data-l2key="${key}"]`, configuration[key]);
        }
        if (typeof window.handleAuthMethodChange === 'function') {
            window.handleAuthMethodChange(authMethod, content);
        }
    }

    /**
     * Valeurs saisies dans la fenêtre : nom et configuration de connexion de l'hôte.
     * @param {ParentNode} content - Contenu de la fenêtre
     * @returns {{name: string, configuration: Object<string, string>}}
     */
    function modalValues(content) {
        const keys = config();
        const value = (selector) => content.querySelector(selector)?.value ?? '';
        const configuration = {};
        for (const key of [keys.authMethod, keys.host, keys.port, keys.timeout, keys.username, keys.password, keys.sshKey, keys.passphrase]) {
            configuration[key] = value(`.eqLogicAttr[data-l2key="${key}"]`);
        }
        return { name: value('.eqLogicAttr[data-l1key="name"]'), configuration: configuration };
    }

    /**
     * Teste la connexion avec les valeurs saisies dans la fenêtre, sans les enregistrer (bouton du titre) : le serveur
     * ouvre une connexion SSH avec ces valeurs, puis la ferme ; rien n'est enregistré, pas même la clé du serveur.
     * L'ID de l'hôte édité (vide pour un ajout) permet de vérifier la clé du serveur déjà enregistrée.
     * @param {HTMLElement} button
     */
    function testModalConnection(button) {
        const content = jeeDialog.get('#' + MODAL_ID, 'content');
        if (!content || button.classList.contains('disabled')) return;
        const values = modalValues(content);
        const id = content.querySelector('.eqLogicAttr[data-l1key="id"]')?.value ?? '';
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
            url: AJAX_URL,
            data: { action: 'testHostValues', id: id, name: values.name, configuration: JSON.stringify(values.configuration) },
            dataType: 'json',
            global: false,
            error: function (request) {
                done();
                jeedomUtils.showAlert({ title: 'SSH Manager', message: request?.responseJSON?.result || '{{Erreur lors du test de connexion}}', level: 'danger' });
            },
            success: function (data) {
                done();
                jeedomUtils.showAlert({ title: 'SSH Manager', message: data.result, level: data.state === 'ok' ? 'success' : 'danger' });
            }
        });
    }

    /**
     * Lit les champs de la fenêtre et enregistre l'hôte. En édition, seuls les champs de la fenêtre sont envoyés :
     * « Activer » et « Visible » de l'hôte ne changent pas.
     * @param {ParentNode} content - Contenu de la fenêtre
     * @param {boolean} isEditMode
     */
    function saveHost(content, isEditMode) {
        const eqLogicData = modalValues(content);
        const id = content.querySelector('.eqLogicAttr[data-l1key="id"]')?.value ?? '';
        if (isEditMode && id) {
            eqLogicData.id = id;
        } else {
            // Nouvel hôte : actif, et masqué sur le dashboard (il n'a pas de commande à afficher au départ)
            eqLogicData.isEnable = 1;
            eqLogicData.isVisible = 0;
        }

        jeedom.eqLogic.save({
            type: 'sshmanager',
            eqLogics: [eqLogicData],
            error: function (error) {
                jeedomUtils.showAlert({ title: 'SSH Manager', message: error.message, level: 'danger', emptyBefore: false });
            },
            success: function (data) {
                const message = isEditMode ? '{{Hôte SSH mis à jour}}' : '{{Hôte SSH créé}}';
                jeedomUtils.showAlert({ title: 'SSH Manager', message: `${message} : ${data.name}`, level: 'success', emptyBefore: false });
                // Liste des hôtes rafraîchie, avec l'hôte enregistré sélectionné et signalé à la page s'il a changé
                buildSelectHost(data.id, true);
                jeeDialog.get('#' + MODAL_ID)?.destroy();
            }
        });
    }

    /**
     * Ouvre la fenêtre d'un hôte, en ajout (hostData null) ou en édition.
     * @param {?Object} hostData - Hôte à éditer
     */
    function openSSHModal(hostData) {
        const isEditMode = !!hostData;
        jeeDialog.dialog({
            id: MODAL_ID,
            title: isEditMode ? '{{SSH Manager - Éditer un hôte}}' : '{{SSH Manager - Ajouter un hôte}}',
            width: 750,
            height: 650,
            top: '10vh',
            contentUrl: 'index.php?v=d&plugin=sshmanager&modal=mod.add.sshmanager',
            // Appelée par jeeDialog une fois le contenu de la fenêtre chargé
            callback: function () {
                const content = jeeDialog.get('#' + MODAL_ID, 'content');
                if (!content) return;
                const legend = content.querySelector('#sshModalLegend');
                if (legend) {
                    // Bouton de test : même forme que celui de la page de l'équipement, après le titre
                    legend.innerHTML = (isEditMode
                        ? `<i class="fas fa-pencil-alt"></i> {{Édition de l'équipement SSH Manager}}`
                        : `<i class="fas fa-plus-circle"></i> {{Ajout d'un nouvel équipement SSH Manager}}`)
                        + ` <a class="btn btn-info btn-xs" style="margin-left:8px;vertical-align:middle;" title="{{Tester la connexion : ouvre une connexion SSH avec les valeurs saisies, sans les enregistrer, puis la ferme. La clé du serveur est affichée, mais pas enregistrée}}"><i class="fas fa-plug"></i></a>`;
                    // Gestionnaire posé sur le bouton : créé à chaque ouverture, il disparaît avec la fenêtre.
                    const testButton = legend.querySelector('a.btn');
                    testButton.addEventListener('click', (event) => {
                        event.preventDefault();
                        testModalConnection(testButton);
                    });
                    jeedomUtils.initTooltips(legend);
                }
                if (isEditMode) {
                    fillModalFields(content, hostData);
                }
            },
            buttons: {
                confirm: {
                    label: isEditMode ? '{{Enregistrer Hôte}}' : '{{Créer Hôte}}',
                    className: 'success',
                    callback: {
                        click: function () {
                            const content = jeeDialog.get('#' + MODAL_ID, 'content');
                            if (content) saveHost(content, isEditMode);
                        }
                    }
                },
                cancel: {
                    label: '{{Annuler}}',
                    className: 'warning',
                    callback: {
                        click: function () {
                            jeeDialog.get('#' + MODAL_ID)?.destroy();
                        }
                    }
                }
            }
        });
    }

    /**
     * Remplit la liste des hôtes SSH Manager (select .sshmanagerHelper[data-helper=list]).
     * @param {string|number} [currentValue] - Hôte à sélectionner ; par défaut, celui déjà sélectionné
     * @param {boolean} [notifyChange] - Signale l'hôte sélectionné par un événement change s'il a changé (après l'ajout
     *   ou l'édition d'un hôte dans la fenêtre) : la page du plugin client met à jour ses boutons, et Jeedom sait qu'il
     *   reste à la sauvegarder. Jamais à l'affichage de la page, qui ne doit pas passer pour modifiée.
     * @returns {?Promise} requête AJAX, ou null si la liste n'est pas affichée
     */
    function buildSelectHost(currentValue, notifyChange = false) {
        const selectHost = document.querySelector('.sshmanagerHelper[data-helper=list]');
        if (!selectHost) return null;
        const previousValue = selectHost.value;
        if (currentValue === undefined) {
            currentValue = previousValue;
        }

        selectHost.innerHTML = '';
        selectHost.add(new Option('{{Sélectionner un hôte}}', ''));

        return domUtils.ajax({
            type: 'POST',
            url: AJAX_URL,
            data: { action: 'getRemoteHosts' },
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
                for (const id in data.result) {
                    selectHost.append(new Option(data.result[id], id));
                }
                selectHost.value = currentValue;
                // Valeur posée par programme : aucun événement sans cela (Jeedom : triggerEvent, qui remonte).
                if (notifyChange && selectHost.value !== previousValue) {
                    selectHost.triggerEvent('change');
                }
            }
        });
    }

    // Appelée par les plugins clients (Monitoring…)
    window.buildSelectHost = buildSelectHost;
})();
