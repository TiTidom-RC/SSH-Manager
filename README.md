# SSH Manager

## User Documentation

Please check <https://titidom-rc.github.io/Documentation/fr_FR/SSHManager> for documentation on how to use this plugin on your Jeedom

## Developer documentation

This plugin can be easily used from your own plugin if you need to execute SSH commands or transfer files on a remote host. Your plugin (we will call it the *client plugin*) calls the public static methods of the `sshmanager` class, in its own PHP process.

This documentation describes SSH Manager **2.0** (version 2 of the public methods, see [Contract version](#contract-version)). SSH Manager 2.0 replaces the methods of 1.x: see [Migrating from SSH Manager 1.x](#migrating-from-ssh-manager-1x).

### Installation

Choose how your plugin uses SSH Manager:

- **Required**: your plugin cannot work without it (every equipment runs SSH commands). Declare it as a dependency: see [Required: dependency of your plugin](#required-dependency-of-your-plugin).
- **Optional**: only some equipments need it (for example remote equipments, while local ones work without it). Do not impose it on every user: check it before each use, and let the user install it from the configuration of your plugin. See [Optional: installation from your plugin configuration](#optional-installation-from-your-plugin-configuration). The plugins Monitoring and NUT Free work this way.

In both cases, check `sshmanager::VERSION` before calling SSH Manager (see [Contract version](#contract-version)): SSH Manager 1.x does not define it.

#### Required: dependency of your plugin

##### Step 1: Automatic installation via packages.json

Create a `packages.json` file in your plugin's root directory with the following content:

```JSON
{
  "plugin": {
    "sshmanager" : {}
  }
}
```

This will automatically install **SSH Manager** when your plugin dependencies are installed.

Jeedom installs a plugin listed in `packages.json` only if it is absent, from the stable channel of the Market. An SSH Manager 1.x already installed is not updated: the dependencies of your plugin stay `nok` until the user updates SSH Manager from the update center. Say so in the documentation and the changelog of your plugin.

##### Step 2: Check SSH Manager availability and version

In your plugin's main class file, check that SSH Manager is installed and provides version 2 of its public methods:

```PHP
// In your plugin's main class file (e.g., myclientplugin.class.php)

public static function dependancy_info(): array {
    $return = array();
    $return['state'] = 'ok';

    // SSH Manager installed, with version 2 of its public methods (SSH Manager 2.x)
    if (!class_exists('sshmanager') || !defined('sshmanager::VERSION') || sshmanager::VERSION < 2) {
        $return['state'] = 'nok';
    }

    return $return;
}
```

And in your `plugin_info/info.json`, set:

```JSON
{
  "hasDependency": true
}
```

This ensures Jeedom will check for dependencies before allowing your plugin to run.

#### Optional: installation from your plugin configuration

SSH Manager is not a dependency of your plugin: no `packages.json` entry, nothing about it in `dependancy_info()`. Your plugin checks SSH Manager before each use, shows its state in the plugin configuration with a button to install, update or enable it, and warns the user when your plugin is updated.

The code below uses `myclientplugin` as plugin ID: replace it, and the texts, with yours. Texts shown to the user are in French and translated by Jeedom (`__()`, `{{…}}`); log messages are in English.

##### Step 1: Check SSH Manager before each use

```PHP
/**
 * SSH Manager 2.0 installed and enabled.
 *
 * @return string|null reason (log) if it is missing (not installed, not enabled, older than 2.0), null otherwise
 */
public static function sshManagerMissing(): ?string {
    try {
        $plugin = plugin::byId('sshmanager');
    } catch (\Throwable $e) {
        return 'SSH Manager plugin not installed';
    }
    if (!$plugin->isActive()) {
        return 'SSH Manager plugin not enabled';
    }
    // Version of the public methods of SSH Manager, not defined before 2.0
    if (!class_exists('sshmanager') || !defined('sshmanager::VERSION') || sshmanager::VERSION < 2) {
        return sprintf('SSH Manager 2.0 or later required (installed version: %s)', config::byKey('pluginVersion', 'sshmanager', 'N/A'));
    }
    return null;
}
```

Call it before any call to SSH Manager (polling, synchronization, actions). When SSH Manager is missing, skip the equipment and write the reason in the log as a `warning`: it is a configuration to complete, not a failure (an `error` would also go to the message center at every polling).

##### Step 2: Equipment page

Include the helper of SSH Manager only when SSH Manager is present, and show a notice instead of the host list otherwise. The notice links to the plugin configuration with the standard button of Jeedom (`gotoPluginConf`), which works on every interface:

```PHP
<?php
// At the top of desktop/php/myclientplugin.php
$sshManagerMissing = myclientplugin::sshManagerMissing();
?>

<!-- Host field (see Configuration) -->
<?php if ($sshManagerMissing !== null) { ?>
    <div class="alert alert-warning" style="margin-bottom:0;">
        {{Le plugin SSH Manager (version 2.0 minimum) est nécessaire. Installez-le, mettez-le à jour ou activez-le depuis la configuration du plugin :}}
        <a class="btn btn-primary btn-xs eqLogicAction" data-action="gotoPluginConf"><i class="fas fa-wrench"></i> {{Configuration}}</a>
    </div>
<?php } else { ?>
    <!-- select with the sshmanagerHelper class, see Configuration -->
<?php } ?>

<?php
// With the other JS includes
if ($sshManagerMissing === null) {
    include_file('desktop', 'sshmanager.helper', 'js', 'sshmanager');
}
include_file('desktop', 'myclientplugin', 'js', 'myclientplugin');
include_file('core', 'plugin.template', 'js');
?>
```

Without the select, the host field is not sent when the equipment is saved: the equipment keeps its host, found again once SSH Manager is installed.

In your JS, call `buildSelectHost()` only when it exists:

```JS
function printEqLogic(_eqLogic) {
  if (typeof window.buildSelectHost === 'function') {
    buildSelectHost(_eqLogic.configuration.host_id);
  }
}
```

##### Step 3: Install SSH Manager (plugin class)

These methods install SSH Manager through the update center of Jeedom, check its version, then enable it:

```PHP
/** Published channels of SSH Manager, by source: Market channels, GitHub branches */
private const SSHMANAGER_CHANNELS = ['market' => ['stable', 'beta'], 'github' => ['master', 'beta']];

/** Minimum version of SSH Manager (plugin version, in its info.json) */
private const SSHMANAGER_MIN_VERSION = '2.0';

/**
 * SSH Manager as installed: version read in its info.json (after an update, the class already loaded keeps the old
 * one), enabled or not, source and channel of its update entry.
 *
 * @return array{version: ?string, enabled: bool, source: ?string, channel: ?string} version null: not installed
 */
public static function sshManagerState(): array {
    $file = __DIR__ . '/../../../sshmanager/plugin_info/info.json';
    $info = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
    $version = is_array($info) && is_string($info['pluginVersion'] ?? null) ? $info['pluginVersion'] : null;
    try {
        $enabled = $version !== null && plugin::byId('sshmanager')->isActive();
    } catch (\Throwable $e) {
        $enabled = false;
    }
    $update = update::byLogicalId('sshmanager');
    return [
        'version' => $version,
        'enabled' => $enabled,
        'source' => is_object($update) ? (string) $update->getSource() : null,
        'channel' => is_object($update) ? (string) $update->getConfiguration('version', 'stable') : null,
    ];
}

/**
 * Update entry giving the GitHub account and token: the one of SSH Manager if it is installed from GitHub, otherwise
 * the one of this plugin if it is.
 */
private static function sshManagerGithubAccount(): ?update {
    foreach (['sshmanager', __CLASS__] as $logicalId) {
        $update = update::byLogicalId($logicalId);
        if (is_object($update) && $update->getSource() === 'github' && (string) $update->getConfiguration('user') !== '') {
            return $update;
        }
    }
    return null;
}

/**
 * Sources offered to install SSH Manager: the Market, and GitHub only if SSH Manager or this plugin already comes
 * from GitHub.
 *
 * @return list<string>
 */
public static function sshManagerSources(): array {
    return self::sshManagerGithubAccount() !== null ? ['market', 'github'] : ['market'];
}

/**
 * Source and channel offered by default: those of SSH Manager if it is installed (any GitHub branch), otherwise those
 * of this plugin if they are published; else the stable channel of the Market, or a GitHub branch to type.
 *
 * @return array{source: string, channel: string}
 */
public static function sshManagerDefaults(): array {
    $sources = self::sshManagerSources();
    $entries = array_values(array_filter([update::byLogicalId('sshmanager'), update::byLogicalId(__CLASS__)], 'is_object'));
    $source = 'market';
    foreach ($entries as $entry) {
        if (in_array($entry->getSource(), $sources, true)) {
            $source = (string) $entry->getSource();
            break;
        }
    }
    foreach ($entries as $entry) {
        $channel = (string) $entry->getConfiguration('version', 'stable');
        $published = $entry->getLogicalId() === 'sshmanager' || in_array($channel, self::SSHMANAGER_CHANNELS[$source], true);
        if ($entry->getSource() === $source && $published && self::invalidSshManagerChannel($source, $channel) === null) {
            return ['source' => $source, 'channel' => $channel];
        }
    }
    return ['source' => $source, 'channel' => $source === 'market' ? 'stable' : ''];
}

/**
 * @return string|null reason of the refusal (log), null if the channel is valid for the source
 */
private static function invalidSshManagerChannel(string $source, string $channel): ?string {
    if ($source === 'market') {
        return in_array($channel, self::SSHMANAGER_CHANNELS['market'], true) ? null : sprintf('Invalid Market channel (%s): stable or beta expected', $channel);
    }
    if ($source === 'github') {
        return preg_match('#^[A-Za-z0-9._][A-Za-z0-9._/-]{0,99}$#', $channel) === 1 ? null : sprintf('Invalid GitHub branch (%s)', $channel);
    }
    return sprintf('Unknown source (%s)', $source);
}

/**
 * Installs SSH Manager, or updates it if it is older than 2.0, from the chosen source and channel, then enables it
 * (already 2.0: only enabled).
 *
 * @return string result (user, translated)
 * @throws Exception refusal or failure (translated message; the reason is logged)
 */
public static function installSSHManager(string $source, string $channel): string {
    $source = trim($source);
    $channel = trim($channel);
    $state = self::sshManagerState();
    if ($state['version'] === null || version_compare($state['version'], self::SSHMANAGER_MIN_VERSION, '<')) {
        if (!in_array($source, self::sshManagerSources(), true)) {
            log::add(__CLASS__, 'warning', sprintf('[SSHMANAGER] Source not available (%s)', $source));
            throw new Exception(sprintf(__('Source indisponible : %s', __FILE__), $source));
        }
        $refusal = self::invalidSshManagerChannel($source, $channel);
        if ($refusal !== null) {
            log::add(__CLASS__, 'warning', '[SSHMANAGER] ' . $refusal);
            throw new Exception(sprintf(__('Canal ou branche invalide : %s', __FILE__), $channel));
        }
        self::downloadSSHManager($source, $channel, $state['version'] === null);
        $state = self::sshManagerState();
        if ($state['version'] === null) {
            log::add(__CLASS__, 'error', '[SSHMANAGER] SSH Manager not installed after the download (see the update log)');
            throw new Exception(__("SSH Manager n'a pas pu être installé (voir le log update)", __FILE__));
        }
        if (version_compare($state['version'], self::SSHMANAGER_MIN_VERSION, '<')) {
            log::add(__CLASS__, 'warning', sprintf('[SSHMANAGER] Channel %s (%s) provides SSH Manager %s, %s or later required', $channel, $source, $state['version'], self::SSHMANAGER_MIN_VERSION));
            throw new Exception(sprintf(__('Le canal %s fournit SSH Manager %s : la version 2.0 minimum est nécessaire', __FILE__), $channel, $state['version']));
        }
        log::add(__CLASS__, 'info', '[SSHMANAGER] SSH Manager ' . $state['version'] . ' installed');
    }
    if (!$state['enabled']) {
        try {
            plugin::byId('sshmanager')->setIsEnable(1);
        } catch (\Throwable $e) {
            log::add(__CLASS__, 'error', '[SSHMANAGER] SSH Manager could not be enabled (error: ' . $e->getMessage() . ')');
            throw new Exception(sprintf(__("SSH Manager n'a pas pu être activé : %s", __FILE__), $e->getMessage()));
        }
        log::add(__CLASS__, 'info', '[SSHMANAGER] SSH Manager enabled');
    }
    // Message of the update of this plugin (step 6): no longer relevant
    message::removeAll(__CLASS__, 'sshManager');
    return sprintf(__('SSH Manager %s est installé et activé', __FILE__), $state['version']);
}

/**
 * Downloads SSH Manager through the update center (entry "sshmanager" reused or created). A new installation that
 * fails is removed, as the Market of Jeedom does.
 *
 * @throws Exception update disabled for SSH Manager, or failure (translated message)
 */
private static function downloadSSHManager(string $source, string $channel, bool $absent): void {
    $entry = update::byLogicalId('sshmanager');
    if (is_object($entry) && $entry->getConfiguration('doNotUpdate') == 1) {
        log::add(__CLASS__, 'warning', '[SSHMANAGER] Update of SSH Manager disabled in the update center');
        throw new Exception(__('La mise à jour de SSH Manager est désactivée dans le centre de mises à jour', __FILE__));
    }
    // Read before the entry of SSH Manager is changed: it can be the one giving the account
    $account = $source === 'github' ? self::sshManagerGithubAccount() : null;
    $new = !is_object($entry);
    if ($new) {
        $entry = new update();
    }
    $entry->setLogicalId('sshmanager');
    $entry->setType('plugin');
    $entry->setSource($source);
    $entry->setConfiguration('version', $channel);
    if ($account !== null) {
        $entry->setConfiguration('user', $account->getConfiguration('user'));
        $entry->setConfiguration('repository', 'SSH-Manager');
        $entry->setConfiguration('token', $account->getConfiguration('token'));
    }
    log::add(__CLASS__, 'info', sprintf('[SSHMANAGER] %s SSH Manager (source: %s, channel: %s)', $absent ? 'Installing' : 'Updating', $source, $channel));
    ignore_user_abort(true);
    set_time_limit(300);
    try {
        $entry->save();
        $entry->doUpdate();
    } catch (\Throwable $e) {
        log::add(__CLASS__, 'error', '[SSHMANAGER] SSH Manager could not be ' . ($absent ? 'installed' : 'updated') . ' (error: ' . $e->getMessage() . ')');
        // New installation only: deleteObjet() also removes the equipments and the configuration
        if ($new && $absent) {
            try {
                $entry->deleteObjet();
            } catch (\Throwable $e2) {
            }
        }
        throw new Exception(sprintf($absent ? __("SSH Manager n'a pas pu être installé : %s", __FILE__) : __("SSH Manager n'a pas pu être mis à jour : %s", __FILE__), $e->getMessage()));
    }
}
```

Points to keep if you adapt this code:

- **Version read in `info.json`**: after an update in the same request, the class `sshmanager` already loaded keeps the old version.
- **GitHub only with a known account**: the account and the token come from an entry of the update center (SSH Manager or your plugin), never from your code. Without one, only the Market is offered; the user who wants GitHub adds SSH Manager from the plugin page of Jeedom first.
- **Version checked after the download**: a channel can provide SSH Manager 1.x.
- **`doNotUpdate`**: `doUpdate()` does nothing, without error, when the update of the entry is disabled; refuse before.
- **The request waits for the end of the installation**, as the installation of a plugin from the Market of Jeedom does; `ignore_user_abort()` lets it finish if the page is left.
- **`deleteObjet()` only for a new installation**: it also removes the equipments and the configuration of the plugin.
- **`setIsEnable(1)`** runs the install function of SSH Manager and checks its requirements (Debian version).
- Mask the secrets of your plugin in the messages you log, if it has some.

##### Step 4: AJAX action

In `core/ajax/myclientplugin.ajax.php`, after `ajax::init()` and the check of the user (administrator):

```PHP
if (init('action') == 'installSSHManager') {
    $message = myclientplugin::installSSHManager((string) init('source'), (string) init('channel'));
    $state = myclientplugin::sshManagerState();
    ajax::success(['message' => $message, 'source' => $state['source'], 'channel' => $state['channel']]);
}
```

##### Step 5: Plugin configuration page

In `plugin_info/configuration.php`, show the state of SSH Manager, and the choice of the source and the channel when it has to be downloaded:

```PHP
<?php
$sshmState = myclientplugin::sshManagerState();
$sshmSources = myclientplugin::sshManagerSources();
$sshmDefaults = myclientplugin::sshManagerDefaults();
$sshmTooOld = $sshmState['version'] !== null && version_compare($sshmState['version'], '2.0', '<');
// Download needed (absent or older than 2.0); already 2.0 but disabled: enable only
$sshmDownload = $sshmState['version'] === null || $sshmTooOld;
$sshmReady = !$sshmDownload && $sshmState['enabled'];
?>
<div class="form-group">
    <label class="col-md-3 control-label">{{État de SSH Manager}}</label>
    <div class="col-md-6" style="display:flex; align-items:center; gap:10px;">
        <span id="span_sshmStatus"><?php echo $sshmReady ? '<span class="label label-success">{{OK}}</span>' : '<span class="label label-warning">{{2.0 minimum nécessaire}}</span>' ?></span>
        <?php if (!$sshmReady && !$sshmDownload) { ?>
            <a class="btn btn-success btn-xs" id="btn_installSSHM"><i class="fas fa-plug"></i> {{Activer SSH Manager}}</a>
        <?php } ?>
    </div>
</div>
<?php if ($sshmDownload) { ?>
<div class="form-group" id="div_sshmInstall">
    <label class="col-md-3 control-label">{{Installer SSH Manager}}</label>
    <div class="col-md-6" style="display:flex; align-items:center; gap:10px;">
        <select class="form-control input-sm" id="sel_sshmSource" style="width:auto;">
            <?php foreach ($sshmSources as $source) { ?>
                <option value="<?php echo $source ?>" <?php echo $source === $sshmDefaults['source'] ? 'selected' : '' ?>><?php echo $source === 'github' ? 'GitHub' : 'Market' ?></option>
            <?php } ?>
        </select>
        <select class="form-control input-sm" id="sel_sshmMarket" style="width:auto;">
            <option value="stable">stable</option>
            <option value="beta" <?php echo $sshmDefaults['source'] === 'market' && $sshmDefaults['channel'] === 'beta' ? 'selected' : '' ?>>beta</option>
        </select>
        <input class="form-control input-sm" id="in_sshmBranch" style="width:160px;" placeholder="{{Branche (master, beta...)}}"
            value="<?php echo $sshmDefaults['source'] === 'github' ? htmlspecialchars($sshmDefaults['channel']) : '' ?>" />
        <a class="btn btn-success btn-sm" id="btn_installSSHM"><i class="fas fa-plug"></i> <?php echo $sshmTooOld ? '{{Mettre à jour SSH Manager}}' : '{{Installer SSH Manager}}' ?></a>
    </div>
</div>
<?php } ?>
```

```HTML
<script>
(function () {
    'use strict'
    const button = document.getElementById('btn_installSSHM')
    if (!button) {
        return
    }
    const source = document.getElementById('sel_sshmSource')
    const market = document.getElementById('sel_sshmMarket')
    const branch = document.getElementById('in_sshmBranch')
    const label = button.innerHTML
    // Market channel or GitHub branch, by source; enable only: no source, no channel
    const channel = () => source === null ? '' : (source.value === 'github' ? branch.value.trim() : market.value)
    // GitHub branch to type: button disabled while the field is empty
    const refreshButton = () => button.classList.toggle('disabled', source !== null && channel() === '')
    const refreshFields = () => {
        if (source !== null) {
            market.style.display = source.value === 'market' ? '' : 'none'
            branch.style.display = source.value === 'github' ? '' : 'none'
        }
        refreshButton()
    }
    source?.addEventListener('change', refreshFields)
    branch?.addEventListener('input', refreshButton)
    refreshFields()

    // fetch(): domUtils.ajax sends the request again after an HTTP error (installation run several times)
    // and does not call error (button left disabled)
    button.addEventListener('click', () => {
        if (button.classList.contains('disabled')) {
            return
        }
        button.classList.add('disabled')
        button.innerHTML = '<i class="fas fa-spinner fa-spin"></i> {{En cours...}}'
        const done = (message, level) => {
            button.innerHTML = label
            refreshButton()
            jeedomUtils.showAlert({ message: message, level: level })
        }
        fetch('plugins/myclientplugin/core/ajax/myclientplugin.ajax.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({ action: 'installSSHManager', source: source ? source.value : '', channel: channel() })
        })
        .then((response) => {
            if (!response.ok) {
                throw new Error('HTTP ' + response.status)
            }
            return response.json()
        })
        .then((data) => {
            if (data.state !== 'ok') {
                done(data.result || '{{Erreur inconnue}}', 'danger')
                return
            }
            // Success: state updated in place, button and install line removed
            document.getElementById('span_sshmStatus').innerHTML = '<span class="label label-success">{{OK}}</span>'
            document.getElementById('div_sshmInstall')?.remove()
            button.remove()
            jeedomUtils.showAlert({ message: data.result.message, level: 'success' })
        })
        .catch((error) => done(error.message, 'danger'))
    })
})()
</script>
```

The equipment page has to be loaded again to show the host list (step 2): say so in the message of success if the configuration was opened from an equipment.

##### Step 6: Update of your plugin

In `plugin_info/install.php`, warn the user in the message center when an equipment needs SSH Manager and it is missing. The message has its own logical ID: it is replaced at each update, and removed by `installSSHManager()`:

```PHP
function myclientplugin_update() {
    // ...
    $needsSSHManager = false;
    foreach (eqLogic::byType('myclientplugin') as $eqLogic) {
        // Remote equipment, even disabled: it will need SSH Manager
        if ($eqLogic->getConfiguration('mode') == 'remote') {
            $needsSSHManager = true;
        }
    }
    message::removeAll('myclientplugin', 'sshManager');
    $sshManagerMissing = myclientplugin::sshManagerMissing();
    if ($needsSSHManager && $sshManagerMissing !== null) {
        log::add('myclientplugin', 'warning', '[UPDATE] ' . $sshManagerMissing . ' (install it from the plugin configuration)');
        message::add(
            'myclientplugin',
            __('SSH Manager 2.0 minimum est nécessaire : installez-le, mettez-le à jour ou activez-le depuis la configuration du plugin', __FILE__),
            '',
            'sshManager'
        );
    }
}
```

#### Contract version

`sshmanager::VERSION` is the version of the public methods described here: `2` for SSH Manager 2.x. It only changes when these methods change in an incompatible way, with a new major version of SSH Manager.

### Configuration

First part is probably to let user of your plugin select a remote host, you will need it somewhere in your equipment or plugin configuration.

#### HTML

In your `desktop/php/myclientplugin.php` you need to foresee input fields that will allow user to select the remote host and even to add new one directly from your plugin if needed. Please find below a code snippet that you can reuse as is. You only need to adapt the `data-l2key="host_id"` if you whish.

```HTML
<div class="form-group">
    <label class="col-sm-4 control-label help" data-help="{{Choisissez un hôte dans la liste ou créez un nouveau}}">{{Hôte}}</label>
    <div class="col-sm-3">
        <div class="input-group">
            <select class="eqLogicAttr form-control roundedLeft sshmanagerHelper" data-helper="list" data-l1key="configuration" data-l2key="host_id">

            </select>
            <span class="input-group-btn">
                <a class="btn btn-default cursor roundedRight sshmanagerHelper" data-helper="add" title="{{Ajouter un nouvel hôte}}">
                    <i class="fas fa-plus-circle"></i>
                </a>
            </span>
        </div>
    </div>
</div>
```

The important part is to keep a select with `sshmanagerHelper` class and attribute `data-helper="list"`.

We recommande as well to keep a button (`a` tag) with `sshmanagerHelper` class and attribute `data-helper="add"`.

**Optional**: If you want to allow users to edit an existing host directly from your plugin, you can add an "Edit" button:

```HTML
<div class="form-group">
    <label class="col-sm-4 control-label help" data-help="{{Choisissez un hôte dans la liste ou créez un nouveau}}">{{Hôte}}</label>
    <div class="col-sm-3">
        <div class="input-group">
            <select class="eqLogicAttr form-control roundedLeft sshmanagerHelper" data-helper="list" data-l1key="configuration" data-l2key="host_id">

            </select>
            <span class="input-group-btn">
                <a class="btn btn-default cursor sshmanagerHelper" data-helper="edit" title="{{Éditer l'hôte sélectionné}}">
                    <i class="fas fa-pen"></i>
                </a>
                <a class="btn btn-default cursor roundedRight sshmanagerHelper" data-helper="add" title="{{Ajouter un nouvel hôte}}">
                    <i class="fas fa-plus-circle"></i>
                </a>
            </span>
        </div>
    </div>
</div>
```

The edit button must have `sshmanagerHelper` class and attribute `data-helper="edit"`.

#### Include JS

In the same file, you need to include our helper js file. Do this at the same place than other js include (if SSH Manager is optional for your plugin, include it only when SSH Manager is present: see [Step 2: Equipment page](#step-2-equipment-page)):

```PHP
<?php include_file('desktop', 'sshmanager.helper', 'js', 'sshmanager'); // do not change anything on this line ?>
<?php include_file('desktop', 'myclientplugin', 'js', 'myclientplugin'); ?>
<?php include_file('core', 'plugin.template', 'js'); ?>
```

#### JS

In your `desktop\js\myclientplugin.js`, you need to call `buildSelectHost()` function. The argument is the current value so the function can select it correctly once the list is build.

```JS
function printEqLogic(_eqLogic) {
  buildSelectHost(_eqLogic.configuration.host_id);
}
```

#### Result

The dropdown list will be filled with available hosts created in **SSH Manager**

![select host](docs/selecthost.png)

After clicking on the small "Add" button, a modal will open to let user create a new **SSH Manager** host without leaving your plugin configuration screen. Its "Test connection" button (plug icon, next to the title) tests the values typed in the modal before they are saved: nothing is recorded, not even the server host key. When a host is edited, the server host key is checked against the one recorded for it, as for any connection to that host.

Once a host is created (or edited) in that modal, the list is filled again with that host selected; if the selection changed, a `change` event is dispatched on the select, as if the user had chosen it. Listen to it to update your own display (for example to show an "Edit" button instead of "Add"); Jeedom also sees the page as modified, so the user is reminded to save it. Displaying the page with `buildSelectHost(currentValue)` never dispatches it.

![add new host](docs/addnew.png)

After clicking *save*, the new host will be directly available in the dropdown list

If you included the "Edit" button (optional), clicking on it will open a modal to edit the currently selected host. The host information will be updated in **SSH Manager** and any changes will be immediately available to all plugins using this host.

### Usage

Every method below takes the ID of an SSH Manager host (`int`), the one selected in your configuration. An unknown ID, or the ID of an equipment that is not an SSH Manager host, throws `sshmanager_configurationException`.

#### List the hosts

```PHP
/**
 * Active hosts.
 *
 * @return array<int, string> host ID => host name
 */
public static function getRemoteHosts(): array {}
```

#### Execute commands

```PHP
/**
 * Execute a batch of commands on the host, one after the other, on the same connection.
 *
 * @param array<string|int, string> $commands label => shell command
 * @param ?int $timeout timeout of each command, in seconds; the host's Timeout setting if null
 * @param bool $placeholders replace the host placeholders (#password#, #username#, #host#, #port#)
 * @param array<string, string> $secrets secret values of your plugin, by placeholder (#name#): replaced, quoted
 *   for the shell, in the command that runs; the log keeps the placeholder
 * @return array<string|int, sshmanager_commandResult> results, with the keys of $commands
 * @throws sshmanager_exception
 */
public static function executeCmds(int $hostId, array $commands, ?int $timeout = null, bool $placeholders = false, array $secrets = []): array {}
```

Example:

```PHP
$results = sshmanager::executeCmds((int) $this->getConfiguration('host_id'), [
    'uptime' => 'cat /proc/uptime',
    'load'   => 'cat /proc/loadavg',
]);
if ($results['uptime']->isSuccess()) {
    $uptime = $results['uptime']->output;
}
```

- **Always an array in, always an array out**: a single command is an array of one element. The results keep the keys of `$commands`, in the same order.
- **The keys are the labels** of the commands: SSH Manager writes them in its log and in its exceptions. A list (numeric keys) is accepted too.
- **Each command is independent**: no current directory or variable is shared between two commands. To share a context, chain the commands in a single one (`cd /opt/my_app && make install`).
- **Empty batch**: `[]` returns `[]`, without opening a connection.
- **Timeout of each command**: the `$timeout` argument (at least 1 second), otherwise the *Timeout* setting of the host (30 s by default). Arguments after `$commands` can be given by name: `sshmanager::executeCmds($hostId, $commands, timeout: 5)`. Opening and authenticating the connection has its own fixed timeout of 10 s.
- **Output**: returned as is, only without its final line break. Remove spaces or line breaks yourself if your use needs it (`trim()`, `explode("\n", ...)`).
- **Placeholders** (`placeholders: true`): for commands **typed by the user** of your plugin (custom commands), SSH Manager replaces `#password#`, `#username#`, `#host#` and `#port#` with the values of the host, each one already quoted for the shell (`echo #password# | sudo -S -p '' apt update`). The password never reaches your plugin, and the log of SSH Manager shows the command with its placeholders, never their values. A command that uses `#password#` on a host without password (SSH key) is not run (`Rejected`). Never enable it for the commands of your own plugin: a `#password#` in them, or in a value inserted into them, would be replaced. Off by default.
- **Secrets of your plugin** (`secrets: ['#name#' => $value]`): for a secret your plugin must put in a command (a password of another service, a user name), write a placeholder in the command and pass the value in `$secrets`. SSH Manager replaces it, quoted for the shell, only in the command that runs, and its log shows the placeholder: `executeCmds($hostId, ['set' => 'upsrw -u #nutuser# -p #nutpassword# ups'], secrets: ['#nutuser#' => $user, '#nutpassword#' => $password])`. A placeholder is written `#name#` (lowercase letters, digits, `_`) and cannot be a host placeholder (`#password#`…) or an action value (`#slider#`…): otherwise the call throws a `sshmanager_configurationException`. Independent of `$placeholders`. The output of the command is logged as received: a command that prints the secret shows it.

#### Command results

Each result is a read-only `sshmanager_commandResult`:

| Property | Type | Content |
| --- | --- | --- |
| `label` | `string\|int` | key of the command in the batch |
| `status` | `sshmanager_commandStatus` | see below |
| `output` | `string` | standard output, without its final line break |
| `errorOutput` | `string` | error output, separate from the standard output |
| `exitStatus` | `?int` | exit status; `null` if the command did not complete, was stopped by a signal, or if the server did not send it |
| `duration` | `float` | duration in seconds |
| `stopped` | `bool` | with `TimedOut` only: `true` if the TERM signal was sent to the command (*Forced stop on timeout* (« Arrêt forcé au timeout ») checked on the host), `false` if the command was left running |

`isSuccess()` returns `true` when the command completed with exit status 0.

| `status` | Meaning | Effect on the batch |
| --- | --- | --- |
| `sshmanager_commandStatus::Completed` | the command ran to its end; its exit status is in `exitStatus` | the batch goes on |
| `sshmanager_commandStatus::TimedOut` | the timeout was exceeded; `output` holds what was received until then | the connection is closed, the next command opens a new one; the command keeps running on the host, unless the user checked *Forced stop on timeout* on the host |
| `sshmanager_commandStatus::ConnectionLost` | the connection was lost during the command | the next command opens a new connection; the lost command is never run again (it may have had an effect) |
| `sshmanager_commandStatus::Rejected` | not run: empty command, not a string, or `#password#` on a host without password (with `placeholders: true`) | the batch goes on |

A non-zero exit status is not an error of SSH Manager: it is information about the command (`grep -c` returns 1 when it counts nothing), for your plugin to interpret. When a command times out, it keeps running on the host by default. If the user checked *Forced stop on timeout* on the host (unchecked by default, it applies to every command run on this host, including those of your plugin), SSH Manager asks the SSH server to send it a TERM signal (SSH `signal` request): the server stops the whole process group of the command on the host (checked with OpenSSH 8.2 to 10.0). A server that does not support this request ignores it, a command that left the process group (`setsid`, a daemon) is not reached, a command that ignores TERM keeps running, and a process blocked in the kernel cannot be stopped. In any case, the command may have been partly executed: do not rely on its effect.

#### Errors and exceptions

A failure that prevents running the commands throws an exception. A failure of a single command does not: it is in the status of its result.

```text
RuntimeException
└── sshmanager_exception (abstract)
    ├── sshmanager_configurationException   unknown host, address, username or secret not configured, invalid port or timeout, unsupported authentication method
    ├── sshmanager_connectionException      host unreachable, connection refused, connection timeout, not an SSH server, protocol error
    │   └── sshmanager_hostKeyException     the server's host key differs from the one recorded for the host, with the plugin option Vérification stricte des clés enabled (connection refused before authentication)
    ├── sshmanager_authenticationException  credentials refused, unreadable or encrypted key without passphrase, not a private key
    └── sshmanager_fileTransferException    local or remote file missing, insufficient rights, transfer interrupted
```

Each exception provides:

| Method | Content |
| --- | --- |
| `getMessage()` | message in English, for diagnosis, without any secret; your plugin shows its own translated text to the user |
| `getHostId()` | ID of the host, or `null` if the requested host does not exist |
| `getHostName()` | name of the host |
| `getLabel()` | label of the command, or name of the operation (`uploadFile`, `readFile`, `downloadFile`) |
| `getResults()` | results already obtained in the current batch (empty outside `executeCmds()`); the commands that were not run are not in it |
| `getPrevious()` | original exception (phpseclib), if any |

SSH Manager already writes every exception in its own log, once, where it occurs: your plugin does not need to log it again in detail. When the server sent a disconnection reason, it is added to the message (`(server: BY_APPLICATION Too many authentication failures)`). When authentication is refused, the message also gives the methods the server accepts (`(server accepts: publickey, password)`): those of the server configuration, not of the account.

SSH Manager checks the server's host key before authenticating, like OpenSSH with its `known_hosts` file: the key is recorded at the first connection to a host (and again after a change of address or port), then compared at every connection. By default, a different key is recorded with a warning in the log. With the plugin option *Vérification stricte des clés* enabled, a different key throws `sshmanager_hostKeyException`, before any password, key or command is sent; only the user can then accept the new key, in the *Clés des serveurs* window of the plugin page. Your plugin cannot and should not bypass this check.

To analyse a connection problem on a user's system (unsupported algorithm, unusual SSH server…), ask for the SSH Manager log in debug with the plugin option *Débogage SSH* enabled: *Simple* writes the type and duration of each SSH packet at each connection close, *Complet* writes the content of the packets after a failure.

Example:

```PHP
try {
    $results = sshmanager::executeCmds($hostId, $commands, timeout: 10);
} catch (sshmanager_exception $e) {
    log::add('myclientplugin', 'warning', 'SSH Manager: ' . $e->getMessage());
    $results = $e->getResults(); // what was obtained before the failure
}
foreach ($results as $label => $result) {
    if ($result->isSuccess()) {
        // use $result->output
    } else {
        // $result->status, $result->exitStatus and $result->errorOutput tell why
    }
}
```

#### Transfer files

Files are transferred over SFTP. The *Timeout* setting of the host (30 s by default) bounds each exchange with the server, not the whole transfer.

```PHP
/**
 * Send a local file to the host.
 *
 * @param bool $resume resume an interrupted upload, from the size of the remote file
 * @throws sshmanager_exception
 */
public static function uploadFile(int $hostId, string $localFile, string $remoteFile, bool $resume = false): void {}

/**
 * Content of a file of the host.
 *
 * @throws sshmanager_exception
 */
public static function readFile(int $hostId, string $remoteFile): string {}

/**
 * Copy a file of the host to a local file.
 *
 * @throws sshmanager_exception
 */
public static function downloadFile(int $hostId, string $remoteFile, string $localFile): void {}
```

Example:

```PHP
$hostId = (int) $this->getConfiguration('host_id');
try {
    sshmanager::uploadFile($hostId, '/tmp/config.yaml', '/opt/my_app/config.yaml');
    $hostname = sshmanager::readFile($hostId, '/etc/hostname');
    sshmanager::downloadFile($hostId, '/var/log/my_app.log', '/tmp/my_app.log');
} catch (sshmanager_fileTransferException $e) {
    // missing file, insufficient rights, interrupted transfer
} catch (sshmanager_exception $e) {
    // configuration, connection or authentication
}
```

#### Connections

A connection is opened at the first call for a host, then kept for the rest of the PHP process and shared by all the calls for this host. A connection that was closed in the meantime (network failure, host restart) is opened again automatically at the next call.

```PHP
/**
 * Open the SSH connection of the host, or check that the kept one is still open.
 *
 * @throws sshmanager_exception
 */
public static function checkConnection(int $hostId): void {}

/**
 * Close the SSH and SFTP connections of the host; no effect if none is open.
 *
 * @throws sshmanager_exception
 */
public static function closeConnection(int $hostId): void {}

/**
 * Close all the SSH and SFTP connections opened by this process.
 */
public static function closeAllConnections(): void {}
```

Close the connections when your plugin is done, so that they do not stay open until the end of the process.

### Migrating from SSH Manager 1.x

| SSH Manager 1.x | SSH Manager 2.0 |
| --- | --- |
| `executeCmds($hostId, $commands, $cmdName)`: string or array of strings in, string or array of strings out | `executeCmds(int $hostId, array $commands, ?int $timeout = null, bool $placeholders = false, array $secrets = [])`: array in, array of `sshmanager_commandResult` out; the keys replace `$cmdName` |
| `checkSSHConnection($hostId)`: `bool` | `checkConnection(int $hostId)`: throws an exception on failure |
| `checkSFTPConnection($hostId)` | removed: SFTP is checked when a file is transferred |
| `sendFile($hostId, $localFile, $remoteFile, $resume)`: `bool` | `uploadFile(...)`: throws an exception on failure |
| `getFile($hostId, $remoteFile)`: content or `false` | `readFile(int $hostId, string $remoteFile)`: content, or an exception |
| `getFile($hostId, $remoteFile, $localFile)`: `bool` | `downloadFile(int $hostId, string $remoteFile, string $localFile)`: throws an exception on failure |
| `closeConnection($hostId)`, `closeAllConnections()`: returned a value | same names, no return value |
| `SSHException`, `SSHConnectException` | `sshmanager_exception` and its subclasses |
| empty string on timeout or lost connection | `status` of the result (`TimedOut`, `ConnectionLost`) |
| output and error output mixed, exit status lost | `output`, `errorOutput` and `exitStatus` separate |

### Best Practices

1. **Check the contract version** (`sshmanager::VERSION >= 2`): in `dependancy_info()` if SSH Manager is a dependency of your plugin, before each use otherwise.
2. **Use labels** as keys of the batch: they show up in the log of SSH Manager and in its exceptions.
3. **Check each result** with `isSuccess()` (or `status` and `exitStatus`) before using its output: an empty output can come from a failed command.
4. **Catch `sshmanager_exception`** around the calls, and use `getResults()` to keep what was obtained before the failure.
5. **Close the connections** with `closeConnection()` or `closeAllConnections()` when your plugin is done.
6. **Test your commands** manually on the host before integrating them into your plugin.

### Version Requirements

- **SSH Manager 2.0.0+**: version 2 of the public methods (this documentation); Jeedom 4.6.2 and Debian 12 minimum.
- **SSH Manager 1.x**: previous methods, replaced in 2.0 (see [Migrating from SSH Manager 1.x](#migrating-from-ssh-manager-1x)).
