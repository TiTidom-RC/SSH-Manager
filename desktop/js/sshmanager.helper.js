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

    // Flag to prevent multiple event attachments (SPA protection)
    // This file can be loaded by multiple plugins, so we protect against duplicate listeners
    if (window.sshManagerHelperInit) return;
    window.sshManagerHelperInit = true;

    // Use event delegation to handle clicks on .sshmanagerHelper elements
    // This works even when the file is loaded before the plugin's DOM exists
    document.addEventListener('click', function(event) {
        const helperElement = event.target.closest('.sshmanagerHelper');
        if (!helperElement) return;

        const helper = helperElement.getAttribute('data-helper');
        
        if (helper === 'add') {
            event.preventDefault();
            handleAddSSHModal();
        } else if (helper === 'edit') {
            event.preventDefault();
            handleEditSSHModal();
        }
    });

    // Add new SSH equipment modal
    function handleAddSSHModal() {
        openSSHModal(null);
    }

    // Edit existing SSH equipment modal
    function handleEditSSHModal() {
        // Récupérer l'ID de l'hôte sélectionné
        const selectHost = document.querySelector('.sshmanagerHelper[data-helper=list]');
        if (!selectHost || !selectHost.value) {
            jeedomUtils.showAlert({
                title: "SSH Manager",
                message: "{{Veuillez sélectionner un hôte SSH}}",
                level: 'warning'
            });
            return;
        }

        const hostId = selectHost.value;

        // Récupérer les données de l'hôte via AJAX
        domUtils.ajax({
            type: 'POST',
            url: 'plugins/sshmanager/core/ajax/sshmanager.ajax.php',
            data: {
                action: 'getSSHHost',
                id: hostId
            },
            dataType: 'json',
            error: function (error) {
                jeedomUtils.showAlert({
                    title: "SSH Manager",
                    message: "Error :: " + error.message,
                    level: 'danger'
                });
            },
            success: function (data) {
                if (!data.result) {
                    jeedomUtils.showAlert({
                        title: "SSH Manager",
                        message: "{{Hôte SSH introuvable}}",
                        level: 'danger'
                    });
                    return;
                }

                const hostData = data.result;
                openSSHModal(hostData);
            }
        });
    }

    // Open SSH modal (add or edit mode)
    function openSSHModal(hostData) {
        const isEditMode = !!hostData;
        const modalTitle = isEditMode ? '{{SSH Manager - Éditer un hôte}}' : '{{SSH Manager - Ajouter un hôte}}';
        const confirmButtonLabel = isEditMode ? '{{Enregistrer Hôte}}' : '{{Créer Hôte}}';
        const cancelButtonLabel = '{{Annuler}}';

        jeeDialog.dialog({
            id: 'mod_add_sshmanager',
            title: modalTitle,
            width: 750,
            height: 650,
            top: '10vh',
            contentUrl: 'index.php?v=d&plugin=sshmanager&modal=mod.add.sshmanager',
            callback: function () {
                // Update legend text based on mode
                const modal = jeeDialog.get('#mod_add_sshmanager', 'content');
                const legend = modal?.querySelector('#sshModalLegend');
                if (legend) {
                    const icon = isEditMode ? 'fas fa-pencil-alt' : 'fas fa-plus-circle';
                    const text = isEditMode ? '{{Édition de l\'équipement SSH Manager}}' : '{{Ajout d\'un nouvel équipement SSH Manager}}';
                    legend.innerHTML = `<i class="${icon}"></i> ${text}`;
                }
                
                // Si mode édition, pré-remplir les champs
                if (isEditMode) {
                    // Function to fill modal fields with host data
                    const fillModalFields = () => {
                        const modal = jeeDialog.get('#mod_add_sshmanager', 'content');
                        if (!modal) return false; // Modal not ready yet
                        
                        const idInput = modal.querySelector('.eqLogicAttr[data-l1key="id"]');
                        if (!idInput) return false; // Content not loaded yet
                        
                        // Modal is ready, fill all fields
                        idInput.value = hostData.id || '';

                        const nameInput = modal.querySelector('.eqLogicAttr[data-l1key="name"]');
                        if (nameInput) nameInput.value = hostData.name || '';

                        const authMethodInput = modal.querySelector('.eqLogicAttr[data-l2key="' + CONFIG_AUTH_METHOD + '"]');
                        if (authMethodInput) {
                            authMethodInput.value = hostData.configuration?.['auth-method'] || AUTH_METHOD_PASSWORD;
                        }

                        const hostInput = modal.querySelector('.eqLogicAttr[data-l2key="' + CONFIG_HOST + '"]');
                        if (hostInput) hostInput.value = hostData.configuration?.host || '';

                        const portInput = modal.querySelector('.eqLogicAttr[data-l2key="' + CONFIG_PORT + '"]');
                        if (portInput) portInput.value = hostData.configuration?.port || '';

                        const timeoutInput = modal.querySelector('.eqLogicAttr[data-l2key="' + CONFIG_COMMAND_TIMEOUT + '"]');
                        if (timeoutInput) timeoutInput.value = hostData.configuration?.timeout || '';

                        const userInput = modal.querySelector('.eqLogicAttr[data-l2key="' + CONFIG_USERNAME + '"]');
                        if (userInput) userInput.value = hostData.configuration?.username || '';

                        const passwordInput = modal.querySelector('.eqLogicAttr[data-l2key="' + CONFIG_PASSWORD + '"]');
                        if (passwordInput) passwordInput.value = hostData.configuration?.password || '';

                        const keyInput = modal.querySelector('.eqLogicAttr[data-l2key="' + CONFIG_SSH_KEY + '"]');
                        if (keyInput) keyInput.value = hostData.configuration?.['ssh-key'] || '';

                        const passphraseInput = modal.querySelector('.eqLogicAttr[data-l2key="' + CONFIG_SSH_PASSPHRASE + '"]');
                        if (passphraseInput) passphraseInput.value = hostData.configuration?.['ssh-passphrase'] || '';
                        
                        // Force authentication fields display update
                        if (authMethodInput && typeof window.handleAuthMethodChange === 'function') {
                            const authValue = hostData.configuration?.['auth-method'] || AUTH_METHOD_PASSWORD;
                            window.handleAuthMethodChange(authValue);
                        }
                        
                        return true; // Success
                    };
                    
                    // Try to fill fields, retry if modal not ready yet
                    let attempts = 0;
                    const maxAttempts = 10;
                    const tryFill = () => {
                        if (fillModalFields()) {
                            return; // Success, done
                        }
                        attempts++;
                        if (attempts < maxAttempts) {
                            setTimeout(tryFill, 50); // Retry after 50ms
                        }
                    };
                    tryFill();
                }
            },
            buttons: {
                confirm: {
                    label: confirmButtonLabel,
                    className: 'success',
                    callback: {
                        click: function (event) {
                            let response = jeeDialog.get('#mod_add_sshmanager', 'content');

                            const id = response.querySelector('.eqLogicAttr[data-l1key="id"]')?.value || undefined;
                            const new_name = response.querySelector('.eqLogicAttr[data-l1key="name"]').value;
                            const new_auth_method = response.querySelector('.eqLogicAttr[data-l2key="' + CONFIG_AUTH_METHOD + '"]').value;
                            const new_host = response.querySelector('.eqLogicAttr[data-l2key="' + CONFIG_HOST + '"]').value;
                            const new_port = response.querySelector('.eqLogicAttr[data-l2key="' + CONFIG_PORT + '"]').value;
                            const new_timeout = response.querySelector('.eqLogicAttr[data-l2key="' + CONFIG_COMMAND_TIMEOUT + '"]').value;
                            const new_user = response.querySelector('.eqLogicAttr[data-l2key="' + CONFIG_USERNAME + '"]').value;
                            const new_password = response.querySelector('.eqLogicAttr[data-l2key="' + CONFIG_PASSWORD + '"]').value;
                            const new_key = response.querySelector('.eqLogicAttr[data-l2key="' + CONFIG_SSH_KEY + '"]').value;
                            const new_passphrase = response.querySelector('.eqLogicAttr[data-l2key="' + CONFIG_SSH_PASSPHRASE + '"]').value;

                            const eqLogicData = {
                                name: new_name,
                                isEnable: 1,
                                isVisible: 0,
                                configuration: {
                                    'host': new_host,
                                    'port': new_port,
                                    'timeout': new_timeout,
                                    'username': new_user,
                                    'password': new_password,
                                    'ssh-key': new_key,
                                    'ssh-passphrase': new_passphrase,
                                    'auth-method': new_auth_method
                                }
                            };

                            if (id) {
                                eqLogicData.id = id;
                            }

                            jeedom.eqLogic.save({
                                type: 'sshmanager',
                                eqLogics: [eqLogicData],
                                error: function (error) {
                                    jeedomUtils.showAlert({
                                        title: "SSH Manager - " + (id ? "{{Édition}}" : "{{Ajout}}"),
                                        message: "Error :: " + error.message,
                                        level: 'danger',
                                        emptyBefore: false
                                    });
                                },
                                success: function (data) {
                                    jeedomUtils.showAlert({
                                        title: "SSH Manager - " + (id ? "{{Édition}}" : "{{Ajout}}"),
                                        message: "Success :: {{Equipement " + (id ? "mis à jour" : "créé") + "}} :: " + data.name + " (" + data.configuration['auth-method'] + ")",
                                        level: 'success',
                                        emptyBefore: false
                                    });
                                    // Rafraîchir la liste ET sélectionner l'hôte
                                    buildSelectHost(data.id);
                                    jeeDialog.get('#mod_add_sshmanager').destroy();
                                }
                            });
                        }
                    }
                },
                cancel: {
                    label: cancelButtonLabel,
                    className: 'warning',
                    callback: {
                        click: function (event) {
                            jeedomUtils.showAlert({
                                title: "SSH Manager - " + (isEditMode ? "{{Édition}}" : "{{Ajout}}"),
                                message: "{{Action annulée}}",
                                level: 'warning',
                                emptyBefore: false
                            });
                            jeeDialog.get('#mod_add_sshmanager').destroy();
                        }
                    }
                }
            }
        });
    }

    /**
     * Builds and populates a select element with SSH remote hosts
     * @param {string} [currentValue] - The current value to be selected. If not provided, uses the select's current value
     * @returns {Promise} AJAX promise
     */
    function buildSelectHost(currentValue) {
        const selectHost = document.querySelector('.sshmanagerHelper[data-helper=list]');
        if (selectHost === null) {
            return;
        }
        if (currentValue === undefined) {
            currentValue = selectHost.value;
        }

        selectHost.innerHTML = '';
        const option = document.createElement('option');
        option.text = '{{Sélectionner un hôte}}';
        option.value = '';
        selectHost.add(option);

        return domUtils.ajax({
            type: 'POST',
            url: 'plugins/sshmanager/core/ajax/sshmanager.ajax.php',
            data: {
                action: "getRemoteHosts",
            },
            dataType: 'json',
            async: true,
            global: false,
            error: function (request, status, error) {
                handleAjaxError(request, status, error);
            },
            success: function (data) {
                if (data.state != 'ok') {
                    jeedomUtils.showAlert({
                        title: "SSH Manager",
                        message: data.result,
                        level: 'danger',
                        emptyBefore: false
                    });
                    return;
                } else {
                    for (const id in data.result) {
                        selectHost.append(new Option(data.result[id], id));
                    }
                    selectHost.value = currentValue;
                }
            }
        });
    }

    // Expose buildSelectHost globalement pour que d'autres scripts puissent l'appeler
    window.buildSelectHost = buildSelectHost;

})();