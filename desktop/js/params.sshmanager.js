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

/* global jeedomUtils */

/*
 * Formulaire de connexion d'un hôte (params.sshmanager.inc.php), dans la page d'un équipement ou dans la fenêtre
 * « Ajouter / Éditer un hôte » ouverte depuis un autre plugin. Ce script est rechargé avec le formulaire : ses
 * gestionnaires sont nommés, retirés puis reposés, et le Core les retire au changement de page.
 */
(() => {
    'use strict';

    // Constantes envoyées par PHP (sendVarToJS)
    const CONFIG_AUTH_METHOD = window.CONFIG_AUTH_METHOD || 'auth-method';
    const CONFIG_SSH_KEY = window.CONFIG_SSH_KEY || 'ssh-key';
    const AUTH_METHOD_PASSWORD = window.AUTH_METHOD_PASSWORD || 'password';
    const AUTH_METHOD_SSH_KEY = window.AUTH_METHOD_SSH_KEY || 'ssh-key';

    const SELECTORS = Object.freeze({
        AUTH_METHOD: `.eqLogicAttr[data-l2key="${CONFIG_AUTH_METHOD}"]`,
        SSH_KEY_FIELD: `[data-l2key="${CONFIG_SSH_KEY}"]`,
        REMOTE_PWD: '.remote-pwd',
        REMOTE_KEY: '.remote-key',
        TOGGLE_PASS: 'a.bt_togglePass',
        REFORMAT_BTN: '.bt_reformatSSHKey'
    });

    /**
     * Formulaire d'un élément : celui qui contient les champs de l'hôte, ou la page entière à défaut.
     * @param {?Element} element
     * @returns {ParentNode}
     */
    function formOf(element) {
        return element?.closest('form') || document;
    }

    /**
     * Affiche les champs de la méthode d'authentification choisie (mot de passe ou clé SSH).
     * @param {string|Event} eventOrValue - Méthode, ou événement de la liste des méthodes
     * @param {ParentNode} [root] - Formulaire concerné ; par défaut, celui de la liste ou la page
     */
    function handleAuthMethodChange(eventOrValue, root) {
        let selectedMethod = '';
        let select = null;
        if (typeof eventOrValue === 'string') {
            selectedMethod = eventOrValue;
        } else {
            select = eventOrValue?.target || eventOrValue?.currentTarget || null;
            selectedMethod = select?.value || '';
        }
        const form = root || formOf(select);
        if (!selectedMethod) {
            selectedMethod = form.querySelector(SELECTORS.AUTH_METHOD)?.value || '';
        }

        const remotePwd = form.querySelector(SELECTORS.REMOTE_PWD);
        const remoteKey = form.querySelector(SELECTORS.REMOTE_KEY);
        if (!remotePwd || !remoteKey) return;

        remotePwd.style.display = selectedMethod === AUTH_METHOD_PASSWORD ? 'block' : 'none';
        remoteKey.style.display = selectedMethod === AUTH_METHOD_SSH_KEY ? 'block' : 'none';
    }

    /**
     * Met une clé SSH en blocs de 64 caractères (format PEM). Une clé PuTTY n'est pas modifiée.
     * @param {ParentNode} form - Formulaire de la clé
     */
    function reformatSSHKey(form) {
        const sshKeyField = form.querySelector(SELECTORS.SSH_KEY_FIELD);
        if (!sshKeyField) return;

        const sshKey = sshKeyField.value.trim();
        if (!sshKey) {
            jeedomUtils.showAlert({ title: 'SSH Manager', message: '{{Le champ de clé SSH est vide}}', level: 'warning', emptyBefore: false });
            return;
        }

        // Clé PuTTY (.ppk) : format ligne par ligne, sans blocs de 64 caractères
        if (/^PuTTY-User-Key-File-\d+:/.test(sshKey)) {
            jeedomUtils.showAlert({ title: 'SSH Manager', message: '{{Clé PuTTY : aucune mise en forme nécessaire}}', level: 'info', emptyBefore: false });
            return;
        }

        const header = sshKey.match(/-----BEGIN [A-Z ]+ KEY-----/)?.[0];
        const footer = sshKey.match(/-----END [A-Z ]+ KEY-----/)?.[0];
        if (!header || !footer) {
            jeedomUtils.showAlert({ title: 'SSH Manager', message: '{{Format de la clé SSH invalide !}}', level: 'warning', emptyBefore: false });
            return;
        }

        const keyBody = sshKey.replace(header, '').replace(footer, '').trim();
        if (keyBody.split('\n').every(line => line.length <= 64)) {
            jeedomUtils.showAlert({ title: 'SSH Manager', message: '{{La clé SSH est déjà formatée en blocs de 64 caractères !}}', level: 'info', emptyBefore: false });
            return;
        }

        sshKeyField.value = `${header}\n${keyBody.replace(/(.{64})/g, '$1\n').trim()}\n${footer}`;
        jeedomUtils.showAlert({ title: 'SSH Manager', message: '{{Clé SSH formatée en blocs de 64 caractères}}', level: 'success', emptyBefore: false });
    }

    document.body.unRegisterEvent('change', 'sshmanagerParamsChange').registerEvent('change', function sshmanagerParamsChange(event) {
        // Valeur vide : changement fait par programme pendant l'initialisation, ignoré.
        if (event.target.matches(SELECTORS.AUTH_METHOD) && event.target.value) {
            handleAuthMethodChange(event);
        }
    });

    document.body.unRegisterEvent('click', 'sshmanagerParamsClick').registerEvent('click', function sshmanagerParamsClick(event) {
        const toggleBtn = event.target.closest(SELECTORS.TOGGLE_PASS);
        if (toggleBtn) {
            event.stopPropagation();
            const input = toggleBtn.closest('.input-group')?.querySelector('input');
            const icon = toggleBtn.querySelector('.fas');
            if (!input || !icon) return;
            input.type = input.type === 'password' ? 'text' : 'password';
            icon.classList.toggle('fa-eye');
            icon.classList.toggle('fa-eye-slash');
            return;
        }

        const reformatBtn = event.target.closest(SELECTORS.REFORMAT_BTN);
        if (reformatBtn) {
            event.preventDefault();
            reformatSSHKey(formOf(reformatBtn));
        }
    });

    // Appelée par sshmanager.js (affichage d'un équipement) et sshmanager.helper.js (fenêtre d'un hôte)
    window.handleAuthMethodChange = handleAuthMethodChange;
})();
