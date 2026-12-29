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

if (!isConnect('admin')) {
    throw new Exception('{{401 - Accès non autorisé}}');
}

// Une ligne par équipement SSH Manager, avec la clé du serveur enregistrée (null si aucune).
$hosts = [];
foreach (eqLogic::byType('sshmanager') as $eqLogic) {
    if (!($eqLogic instanceof sshmanager)) {
        continue;
    }
    // Adresse configurée, affichée pour un équipement qui n'a pas encore de clé enregistrée
    $host = trim((string) $eqLogic->getConfiguration(sshmanager::CONFIG_HOST));
    $port = trim((string) $eqLogic->getConfiguration(sshmanager::CONFIG_PORT));
    $hosts[] = [
        'id' => (int) $eqLogic->getId(),
        'address' => $host === '' ? '' : $host . ':' . ($port === '' ? sshmanager::DEFAULT_PORT : $port),
        'name' => $eqLogic->getHumanName(),
        'link' => $eqLogic->getLinkToConfiguration(),
        'hostKey' => $eqLogic->getHostKeyInfo(),
    ];
}
$strict = config::byKey('strictHostKey', 'sshmanager', '0') == '1';
?>
<style>
/* Fenêtre étroite : le tableau garde sa largeur minimale et défile, au lieu d'écraser la colonne Équipement */
.sshm-hostkeys-scroll { overflow-x:auto; }
.sshm-hostkeys-table { width:100%; min-width:980px; border-collapse:collapse; font-size:.92em; table-layout:fixed; }
.sshm-hostkeys-table th { padding:6px 10px; text-align:left; background:rgba(52,152,219,0.08); border-bottom:2px solid rgba(52,152,219,0.3); font-weight:600; white-space:nowrap; }
.sshm-hostkeys-table td { padding:5px 10px; border-bottom:1px solid rgba(128,128,128,.12); vertical-align:middle; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.sshm-hostkeys-table tr:hover td { background:rgba(128,128,128,.05); }
.sshm-hostkeys-table th:nth-child(2) { width:150px; }
.sshm-hostkeys-table th:nth-child(3) { width:150px; }
.sshm-hostkeys-table th:nth-child(4) { width:28%; }
.sshm-hostkeys-table th:nth-child(5) { width:165px; }
.sshm-hostkeys-table th:last-child { width:64px; text-align:right; }
.sshm-hostkeys-table td:last-child { text-align:right; }
/* Colonne Actions figée à droite quand le tableau défile. Fond opaque : celui de sa ligne (rayures du Core, une ligne sur
   deux), avec le grisé de survol par-dessus ; en-tête : fond des fenêtres du Core (div.jeeDialog), avec le bandeau bleu par-dessus. */
.sshm-hostkeys-table th:last-child, .sshm-hostkeys-table td:last-child { position:sticky; right:0; box-shadow:-6px 0 6px -6px rgba(0,0,0,.35); }
.sshm-hostkeys-table td:last-child { background-color:inherit; }
.sshm-hostkeys-table tr:hover td:last-child { background-color:inherit; background-image:linear-gradient(rgba(128,128,128,.05), rgba(128,128,128,.05)); }
.sshm-hostkeys-table th:last-child { background:linear-gradient(rgba(52,152,219,0.08), rgba(52,152,219,0.08)) rgb(var(--panel-bg-color)); }
.sshm-hostkeys-fingerprint { font-family:monospace; font-size:.9em; letter-spacing:.03em; }
.sshm-hostkeys-none { color:rgba(128,128,128,.7); font-style:italic; }
/* Pastille d'état de la vérification stricte : fond transparent, texte foncé en thème clair et clair en thème sombre */
.sshm-hostkeys-badge { display:inline-block; padding:2px 8px; border-radius:10px; font-size:.88em; font-weight:500; }
.sshm-hostkeys-badge.enabled { background:rgba(39,174,96,.22); color:#1e7a46; }
.sshm-hostkeys-badge.disabled { background:rgba(230,126,34,.22); color:#a8510a; }
body[data-theme$="Dark"] .sshm-hostkeys-badge.enabled { color:#6fdc9b; }
body[data-theme$="Dark"] .sshm-hostkeys-badge.disabled { color:#f8b26a; }
</style>

<div style="padding:4px 4px 0 4px;">
    <div style="margin:0 0 12px 0;display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
        <span class="text-muted" style="flex:1;min-width:200px;"><i class="fas fa-info-circle"></i> {{Clé de chaque équipement distant, enregistrée à sa première connexion. Oubliez celle d'un équipement réinstallé : la nouvelle sera enregistrée à la connexion suivante.}}</span>
        <?php if ($strict) { ?>
            <span class="sshm-hostkeys-badge enabled" title="{{Une clé différente de celle enregistrée refuse la connexion (configuration du plugin)}}"><i class="fas fa-shield-alt"></i> {{Vérification stricte activée}}</span>
        <?php } else { ?>
            <span class="sshm-hostkeys-badge disabled" title="{{Une clé différente est enregistrée, avec un avertissement dans le log. À activer dans la configuration du plugin}}"><i class="fas fa-shield-alt"></i> {{Vérification stricte désactivée}}</span>
        <?php } ?>
        <a class="btn btn-danger btn-sm" id="bt_sshmanagerForgetAllHostKeys"><i class="fas fa-trash-alt"></i> {{Oublier toutes les clés}}</a>
    </div>
    <div class="sshm-hostkeys-scroll">
    <table class="sshm-hostkeys-table">
        <thead>
            <tr>
                <th>{{Équipement}}</th>
                <th>{{Adresse}}</th>
                <th>{{Type}}</th>
                <th>{{Empreinte}}</th>
                <th>{{Enregistrée le}}</th>
                <th>{{Actions}}</th>
            </tr>
        </thead>
        <tbody id="sshmanager_hostKeysBody"></tbody>
    </table>
    </div>
</div>
<?php include_file('desktop', 'mod.hostkeys', 'js', 'sshmanager'); ?>
<script>
initHostKeys(<?= json_encode($hosts, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);
</script>
