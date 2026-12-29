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

/* global domUtils, jeedomUtils, jeeDialog */

(() => {
    'use strict';

    const AJAX_URL = 'plugins/sshmanager/core/ajax/sshmanager.ajax.php';

    /* Échappement HTML minimal */
    function escHtml(s) {
        return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    /**
     * Lignes du tableau : une par équipement, avec sa clé enregistrée et une corbeille, ou l'absence de clé.
     * @param {HTMLElement} tbody - Corps du tableau
     * @param {Array<{id: number, name: string, address: string, link: string, hostKey: ?Object}>} hosts - Équipements SSH Manager
     */
    function renderTable(tbody, hosts) {
        if (hosts.length === 0) {
            tbody.innerHTML = `<tr><td colspan="6" class="sshm-hostkeys-none">{{Aucun équipement SSH Manager}}</td></tr>`;
            return;
        }
        tbody.innerHTML = hosts.map(host => {
            const name = `<a href="${escHtml(host.link)}" title="${escHtml(host.name)}">${escHtml(host.name)}</a>`;
            if (!host.hostKey) {
                // Adresse configurée de l'équipement ; cellule Actions vide gardée (dernière cellule = colonne figée).
                return `<tr>
                <td>${name}</td>
                <td title="${escHtml(host.address)}">${escHtml(host.address)}</td>
                <td></td>
                <td class="sshm-hostkeys-none">{{Aucune clé}}</td>
                <td></td>
                <td></td>
            </tr>`;
            }
            const key = host.hostKey;
            const address = `${key.host}:${key.port}`;
            return `<tr>
                <td>${name}</td>
                <td title="${escHtml(address)}">${escHtml(address)}</td>
                <td title="${escHtml(key.type)}">${escHtml(key.type)}</td>
                <td class="sshm-hostkeys-fingerprint" title="${escHtml(key.fingerprint)}">${escHtml(key.fingerprint)}</td>
                <td>${escHtml(key.recordedAt)}</td>
                <td><button class="btn btn-xs btn-danger sshm-forget-hostkey-btn" data-id="${host.id}" style="padding:2px 7px;" title="{{Oublier la clé de cet équipement}}"><i class="fas fa-trash-alt"></i></button></td>
            </tr>`;
        }).join('');
    }

    /**
     * Action AJAX de la fenêtre ; onSuccess reçoit le résultat.
     */
    function hostKeysAjax(data, button, errorMessage, onSuccess) {
        if (button) button.disabled = true;
        domUtils.ajax({
            type: 'POST',
            url: AJAX_URL,
            data: data,
            dataType: 'json',
            error: function (request) {
                if (button) button.disabled = false;
                jeedomUtils.showAlert({ message: request.responseJSON?.result || errorMessage, level: 'danger' });
            },
            success: function (result) {
                if (result.state !== 'ok') {
                    if (button) button.disabled = false;
                    jeedomUtils.showAlert({ message: result.result, level: 'danger' });
                    return;
                }
                onSuccess(result.result);
            },
        });
    }

    /**
     * Fenêtre « Clés des serveurs » : appelée par mod.hostkeys.php à chaque ouverture. Les gestionnaires sont posés
     * sur les éléments de la fenêtre, recréés à chaque ouverture : aucun ne s'accumule.
     * @param {Array<{id: number, name: string, address: string, link: string, hostKey: ?Object}>} hosts - Équipements SSH Manager
     */
    window.initHostKeys = function (hosts) {
        const tbody = document.getElementById('sshmanager_hostKeysBody');
        if (!tbody) return;
        renderTable(tbody, hosts);

        /* Oubli de la clé d'un équipement */
        tbody.addEventListener('click', function (e) {
            const forgetBtn = e.target.closest('.sshm-forget-hostkey-btn');
            if (!forgetBtn) return;
            const id = parseInt(forgetBtn.getAttribute('data-id'), 10);
            if (!id) return;
            hostKeysAjax({ action: 'forgetHostKey', id: id }, forgetBtn, "{{Erreur lors de l'oubli de la clé}}", function () {
                const host = hosts.find(h => h.id === id);
                if (host) host.hostKey = null;
                renderTable(tbody, hosts);
                jeedomUtils.showAlert({ message: '{{Clé oubliée : la nouvelle sera enregistrée à la prochaine connexion}}', level: 'success' });
            });
        });

        /* Oubli de toutes les clés */
        const forgetAllBtn = document.getElementById('bt_sshmanagerForgetAllHostKeys');
        if (!forgetAllBtn) return;
        forgetAllBtn.addEventListener('click', function () {
            jeeDialog.confirm({
                title: '<i class="fas fa-trash-alt" style="color:var(--al-danger-color, #e74c3c)"></i> {{Oublier toutes les clés}}',
                message: "{{La clé de chaque équipement distant sera enregistrée de nouveau à sa prochaine connexion, sans comparaison avec l'ancienne.}}<br><br>{{À faire seulement si les équipements distants ont été réinstallés.}}<br><br>{{Confirmez-vous l'oubli de toutes les clés ?}}",
                defaultButtons: {
                    cancel: {
                        label: '<i class="fas fa-times"></i> {{Annuler}}',
                        className: 'warning',
                        callback: {
                            click: function (event) {
                                const dialog = event.target.closest('div.jeeDialog');
                                if (dialog?._jeeDialog) dialog._jeeDialog.close(dialog);
                            }
                        }
                    },
                    confirm: {
                        label: '<i class="fas fa-trash-alt"></i> {{Oublier}}',
                        className: 'danger',
                        callback: {
                            click: function (event) {
                                const dialog = event.target.closest('div.jeeDialog');
                                if (dialog?._jeeDialog) dialog._jeeDialog.close(dialog);
                                hostKeysAjax({ action: 'forgetAllHostKeys' }, forgetAllBtn, "{{Erreur lors de l'oubli des clés}}", function () {
                                    forgetAllBtn.disabled = false;
                                    hosts.forEach(h => { h.hostKey = null; });
                                    renderTable(tbody, hosts);
                                    jeedomUtils.showAlert({ message: '{{Clés oubliées : elles seront enregistrées à la prochaine connexion}}', level: 'success' });
                                });
                            }
                        }
                    }
                }
            });
        });
    };
})();
