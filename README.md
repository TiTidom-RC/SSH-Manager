# SSH Manager

## User Documentation

Please check <https://titidom-rc.github.io/Documentation/fr_FR/SSHManager> for documentation on how to use this plugin on your Jeedom

## Developer documentation

This plugin can be easily used from your own plugin if you need to execute SSH commands or transfer files on a remote host. Your plugin (we will call it the *client plugin*) calls the public static methods of the `sshmanager` class, in its own PHP process.

This documentation describes SSH Manager **2.0** (version 2 of the public methods, see [Contract version](#contract-version)). SSH Manager 2.0 replaces the methods of 1.x: see [Migrating from SSH Manager 1.x](#migrating-from-ssh-manager-1x).

### Installation

Your plugin must depend on **SSH Manager** plugin. Here's how to set it up:

#### Step 1: Automatic installation via packages.json

Create a `packages.json` file in your plugin's root directory with the following content:

```JSON
{
  "plugin": {
    "sshmanager" : {}
  }
}
```

This will automatically install **SSH Manager** when your plugin dependencies are installed.

#### Step 2: Check SSH Manager availability and version

In your plugin's main class file, check that SSH Manager is installed and provides version 2 of its public methods:

```PHP
// In your plugin's main class file (e.g., yourplugin.class.php)

public static function dependancy_info() {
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

In the same file, you need to include our helper js file. Do this at the same place than other js include:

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

After clicking on the small "Add" button, a modal will open to let user create a new **SSH Manager** host without leaving your plugin configuration screen. Its "Test connection" button (plug icon, next to the title) tests the values typed in the modal before they are saved: nothing is recorded, not even the server host key.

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
$results = sshmanager::executeCmds($this->getConfiguration('host_id'), [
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

`isSuccess()` returns `true` when the command completed with exit status 0.

| `status` | Meaning | Effect on the batch |
| --- | --- | --- |
| `sshmanager_commandStatus::Completed` | the command ran to its end; its exit status is in `exitStatus` | the batch goes on |
| `sshmanager_commandStatus::TimedOut` | the timeout was exceeded; `output` holds what was received until then | a TERM signal is sent to the command, the connection is closed, the next command opens a new one |
| `sshmanager_commandStatus::ConnectionLost` | the connection was lost during the command | the next command opens a new connection; the lost command is never run again (it may have had an effect) |
| `sshmanager_commandStatus::Rejected` | not run: empty command, not a string, or `#password#` on a host without password (with `placeholders: true`) | the batch goes on |

A non-zero exit status is not an error of SSH Manager: it is information about the command (`grep -c` returns 1 when it counts nothing), for your plugin to interpret. When a command times out, SSH Manager asks the SSH server to send it a TERM signal (SSH `signal` request): the server stops the whole process group of the command on the host (checked with OpenSSH 8.2 to 10.0). A server that does not support this request ignores it, a command that left the process group (`setsid`, a daemon) is not reached, a command that ignores TERM keeps running, and a process blocked in the kernel cannot be stopped. In any case, the command may have been partly executed: do not rely on its effect.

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
$hostId = $this->getConfiguration('host_id');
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

1. **Check the contract version** in `dependancy_info()` (`sshmanager::VERSION >= 2`).
2. **Use labels** as keys of the batch: they show up in the log of SSH Manager and in its exceptions.
3. **Check each result** with `isSuccess()` (or `status` and `exitStatus`) before using its output: an empty output can come from a failed command.
4. **Catch `sshmanager_exception`** around the calls, and use `getResults()` to keep what was obtained before the failure.
5. **Close the connections** with `closeConnection()` or `closeAllConnections()` when your plugin is done.
6. **Test your commands** manually on the host before integrating them into your plugin.

### Version Requirements

- **SSH Manager 2.0.0+**: version 2 of the public methods (this documentation); Jeedom 4.6.2 and Debian 12 minimum.
- **SSH Manager 1.x**: previous methods, replaced in 2.0 (see [Migrating from SSH Manager 1.x](#migrating-from-ssh-manager-1x)).
