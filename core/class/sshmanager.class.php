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

require_once __DIR__  . '/../../../../core/php/core.inc.php';
require_once __DIR__ . '/../../vendor/autoload.php';

use phpseclib4\Common\Functions\Strings;
use phpseclib4\Crypt\Common\PrivateKey;
use phpseclib4\Crypt\PublicKeyLoader;
use phpseclib4\Exception\ConnectionClosedException;
use phpseclib4\Exception\FileSystemException;
use phpseclib4\Exception\NoKeyLoadedException;
use phpseclib4\Exception\NoSupportedAlgorithmsException;
use phpseclib4\Exception\PasswordNeededException;
use phpseclib4\Exception\SSHChannelExitSignalException;
use phpseclib4\Exception\ServiceUnavailableException;
use phpseclib4\Exception\TimeoutException;
use phpseclib4\Net\SFTP;
use phpseclib4\Net\SSH2;
use phpseclib4\Net\SSH2\MessageType;

class sshmanager extends eqLogic {

    /** Version des méthodes appelées par les autres plugins ; ne change que si elles changent de façon incompatible. */
    const VERSION = 2;

    const COMMANDS_FILEPATH = __DIR__ . '/../../data/commands/commands.json';

    const CONFIG_USERNAME = 'username';
    const CONFIG_PASSWORD = 'password';
    const CONFIG_SSH_KEY = 'ssh-key';
    const CONFIG_SSH_PASSPHRASE = 'ssh-passphrase';
    const CONFIG_AUTH_METHOD = 'auth-method';
    const CONFIG_HOST = 'host';
    const CONFIG_PORT = 'port';
    /** Délai de chaque commande et de chaque échange d'un transfert SFTP, en secondes. */
    const CONFIG_COMMAND_TIMEOUT = 'timeout';
    /** « Arrêt forcé au timeout » : 1 pour arrêter sur l'hôte une commande qui dépasse son délai. */
    const CONFIG_STOP_ON_TIMEOUT = 'stop-on-timeout';

    const AUTH_METHOD_PASSWORD = 'password';
    const AUTH_METHOD_SSH_KEY = 'ssh-key';
    const DEFAULT_AUTH_METHOD = 'password';

    const DEFAULT_COMMAND_TIMEOUT = 30;
    /** Délai de connexion et d'authentification, en secondes (non réglable). */
    const CONNECT_TIMEOUT = 10;
    const DEFAULT_PORT = 22;



    const CONST_TO_JS = [
        'CONFIG_USERNAME' => self::CONFIG_USERNAME,
        'CONFIG_PASSWORD' => self::CONFIG_PASSWORD,
        'CONFIG_SSH_KEY' => self::CONFIG_SSH_KEY,
        'CONFIG_SSH_PASSPHRASE' => self::CONFIG_SSH_PASSPHRASE,
        'CONFIG_AUTH_METHOD' => self::CONFIG_AUTH_METHOD,
        'CONFIG_HOST' => self::CONFIG_HOST,
        'CONFIG_PORT' => self::CONFIG_PORT,
        'CONFIG_COMMAND_TIMEOUT' => self::CONFIG_COMMAND_TIMEOUT,
        'CONFIG_STOP_ON_TIMEOUT' => self::CONFIG_STOP_ON_TIMEOUT,
        'AUTH_METHOD_PASSWORD' => self::AUTH_METHOD_PASSWORD,
        'AUTH_METHOD_SSH_KEY' => self::AUTH_METHOD_SSH_KEY,
    ];

    public function decrypt(): void {
        $this->setConfiguration(self::CONFIG_USERNAME, utils::decrypt($this->getConfiguration(self::CONFIG_USERNAME)));
        $this->setConfiguration(self::CONFIG_PASSWORD, utils::decrypt($this->getConfiguration(self::CONFIG_PASSWORD)));
        $this->setConfiguration(self::CONFIG_SSH_KEY, utils::decrypt($this->getConfiguration(self::CONFIG_SSH_KEY)));
        $this->setConfiguration(self::CONFIG_SSH_PASSPHRASE, utils::decrypt($this->getConfiguration(self::CONFIG_SSH_PASSPHRASE)));
    }

    public function encrypt(): void {
        $this->setConfiguration(self::CONFIG_USERNAME, utils::encrypt($this->getConfiguration(self::CONFIG_USERNAME)));
        $this->setConfiguration(self::CONFIG_PASSWORD, utils::encrypt($this->getConfiguration(self::CONFIG_PASSWORD)));
        $this->setConfiguration(self::CONFIG_SSH_KEY, utils::encrypt($this->getConfiguration(self::CONFIG_SSH_KEY)));
        $this->setConfiguration(self::CONFIG_SSH_PASSPHRASE, utils::encrypt($this->getConfiguration(self::CONFIG_SSH_PASSPHRASE)));
    }

    /*
     * Options du plugin : le Core appelle postConfig_<clé>() après l'enregistrement d'une option, seulement si sa
     * valeur a changé (config::save) ; chaque changement est écrit dans le log, pour le diagnostic.
     */

    public static function postConfig_refreshOnSave(mixed $_value): void {
        log::add(__CLASS__, 'info', '[CONFIG] Refresh on save: ' . ($_value == '1' ? 'enabled' : 'disabled'));
    }

    public static function postConfig_disableUpdateMsg(mixed $_value): void {
        log::add(__CLASS__, 'info', '[CONFIG] Update messages: ' . ($_value == '1' ? 'disabled' : 'enabled'));
    }

    public static function postConfig_strictHostKey(mixed $_value): void {
        log::add(__CLASS__, 'info', '[CONFIG] Strict host key checking: ' . ($_value == '1' ? 'enabled' : 'disabled'));
    }

    public static function postConfig_sshDebug(mixed $_value): void {
        // Niveau fixé pour la durée d'un processus, à sa première connexion : il vaut pour les connexions suivantes.
        log::add(__CLASS__, 'info', '[CONFIG] SSH debug: ' . $_value . ' (applied to new connections)');
    }

    /**
     * Branche installée et sa source (« beta (github) »…), « N/A » si le Core ne connaît pas la mise à jour du plugin.
     */
    public static function getPluginBranch(): string {
        $update = update::byLogicalId('sshmanager');
        if (is_object($update)) {
            $pluginBranch = $update->getConfiguration('version', 'N/A') . ' (' . $update->getSource() . ')';
        } else {
            $pluginBranch = 'N/A';
            log::add(__CLASS__, 'warning', '[BRANCH] Cannot read plugin branch (no update entry)');
        }
        log::add(__CLASS__, 'info', '[BRANCH] Plugin branch: ' . $pluginBranch);
        return $pluginBranch;
    }

    /**
     * Version du plugin (« pluginVersion » de plugin_info/info.json), « 0.0.0 » si elle est illisible.
     */
    public static function getPluginVersion(): string {
        $file = __DIR__ . '/../../plugin_info/info.json';
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        $pluginVersion = is_array($data) && is_string($data['pluginVersion'] ?? null) ? $data['pluginVersion'] : null;
        if ($pluginVersion === null) {
            $pluginVersion = '0.0.0';
            log::add(__CLASS__, 'warning', '[VERSION] Cannot read pluginVersion in plugin_info/info.json');
        }
        log::add(__CLASS__, 'info', '[VERSION] Plugin version: ' . $pluginVersion);
        return $pluginVersion;
    }

    public static function getConfigForCommunity(): string {
        $CommunityInfo = "```\n";
        $CommunityInfo = $CommunityInfo . 'Debian : ' . system::getOsVersion() . "\n";
        $CommunityInfo = $CommunityInfo . 'PluginVersion : ' . config::byKey('pluginVersion', 'sshmanager') . "\n";
        $CommunityInfo = $CommunityInfo . 'PluginBranch : ' . config::byKey('pluginBranch', 'sshmanager') . "\n";
        $CommunityInfo = $CommunityInfo . "```";
        return $CommunityInfo;
    }

    /**
     * Appelée par le Core (getUsedBy() des équipements, commandes et scénarios), pour le graphique des liens : quels
     * objets de SSH Manager utilisent l'objet $_type n° $_id. Réponse : pour un hôte SSH Manager, les équipements des
     * plugins clients qui l'utilisent, que le Core ne trouve pas seul ; rien pour un autre objet. Les objets renvoyés
     * doivent être des objets du Core : le graphique appelle leur getLinkData().
     *
     * @param string $_type type de l'objet dessiné par le Core (eqLogic, cmd, scenario)
     * @param int|string $_id ID de cet objet
     * @return eqLogic[]
     */
    public static function customUsedBy(mixed $_type, mixed $_id): array {
        if ($_type !== 'eqLogic' || !(eqLogic::byId($_id) instanceof sshmanager)) {
            return [];
        }
        return self::eqLogicsUsingHost($_id);
    }

    /**
     * Équipements des plugins clients qui utilisent l'hôte n° $_id : clé host_id ou SSHHostId (Monitoring, NUT Free)
     * de leur configuration. Les références #eqLogic<ID># sont trouvées par le Core lui-même (eqLogic::getUsedBy()).
     *
     * @return eqLogic[]
     */
    private static function eqLogicsUsingHost(int|string $_id): array {
        return eqLogic::searchConfiguration(['"host_id":"' . $_id . '"', '"SSHHostId":"' . $_id . '"']);
    }

    /**
     * Où cet hôte est utilisé dans Jeedom, pour l'encart « Références » de sa page : ce que le Core trouve pour
     * l'équipement et pour chacune de ses commandes (eqLogic::getUsedBy() et cmd::getUsedBy() : équipements,
     * commandes, scénarios, résumés, interactions, vues, designs, et les plugins par customUsedBy()), sans doublon,
     * sans l'hôte ni ses propres commandes. Le Core y interroge customUsedBy() de tous les plugins actifs : un objet
     * dont la recherche échoue (plugin en erreur) est sauté, avec un avertissement, pour que l'encart montre le reste.
     *
     * @return array<string, array<int|string, object>> objets par type (eqLogic, cmd, scenario, object, interactDef,
     *   view, plan, plan3d), rangés par ID
     */
    public function getHostUsage(): array {
        $types = ['eqLogic', 'cmd', 'scenario', 'object', 'interactDef', 'view', 'plan', 'plan3d'];
        $usage = array_fill_keys($types, []);
        $ownCmdIds = [];
        $sources = [];
        foreach ([$this, ...$this->getCmd()] as $searched) {
            if ($searched instanceof cmd) {
                $ownCmdIds[] = $searched->getId();
            }
            try {
                $sources[] = $searched->getUsedBy();
            } catch (\Throwable $e) {
                log::add(__CLASS__, 'warning', $this->logPrefix('UsedBy') . 'Search failed for ' . $searched->getHumanName() . ' (error: ' . self::maskSecrets($e->getMessage()) . ')');
            }
        }
        foreach ($sources as $usedBy) {
            // Réponses des plugins (customUsedBy) : rangées selon leur classe ; un objet d'un autre type n'est pas affichable.
            foreach ($usedBy['plugin'] ?? [] as $objects) {
                foreach (is_array($objects) ? $objects : [] as $object) {
                    foreach (['eqLogic', 'cmd', 'scenario'] as $type) {
                        if ($object instanceof $type) {
                            $usedBy[$type][] = $object;
                            break;
                        }
                    }
                }
            }
            foreach ($types as $type) {
                foreach ($usedBy[$type] ?? [] as $object) {
                    if (is_object($object)) {
                        $usage[$type][$object->getId()] = $object;
                    }
                }
            }
        }
        unset($usage['eqLogic'][$this->getId()]);
        foreach ($ownCmdIds as $cmdId) {
            unset($usage['cmd'][$cmdId]);
        }
        return $usage;
    }

    // Méthodes publiques, appelées par les autres plugins (contrat décrit dans le README)

    /**
     * Hôtes actifs.
     *
     * @return array<int, string> ID de l'hôte => nom
     */
    public static function getRemoteHosts(): array {
        $hosts = [];
        foreach (eqLogic::byType(__CLASS__, true) as $sshmanager) {
            $hosts[$sshmanager->getId()] = $sshmanager->getName();
        }
        return $hosts;
    }

    /**
     * Ouvre la connexion SSH de l'hôte, ou vérifie que celle en cache est toujours ouverte.
     *
     * @throws sshmanager_exception
     */
    public static function checkConnection(int $hostId): void {
        self::hostById($hostId)->getClient(false);
    }

    /**
     * Exécute un lot de commandes sur l'hôte, une par une, sur la même connexion.
     *
     * Une commande en échec ne concerne qu'elle : son résultat porte son état et son code de retour.
     * Une exception n'est levée que si plus aucune commande ne peut s'exécuter ; elle porte les résultats
     * déjà obtenus (getResults()).
     *
     * @param array<string|int, mixed> $commands libellé => commande shell
     * @param ?int $timeout délai de chaque commande, en secondes ; délai de l'hôte si null
     * @param bool $placeholders remplace les mots-clés de l'hôte (#password#, #username#, #host#, #port#) ; à
     *   réserver aux commandes saisies par l'utilisateur, jamais aux commandes du plugin client
     * @param array<string, string> $secrets valeurs secrètes du plugin client, par mot-clé (#nom#, minuscules) :
     *   remplacées, protégées pour le shell, dans la commande exécutée ; le log garde le mot-clé
     * @return array<string|int, sshmanager_commandResult> résultats, avec les clés de $commands
     * @throws sshmanager_exception
     */
    public static function executeCmds(int $hostId, array $commands, ?int $timeout = null, bool $placeholders = false, array $secrets = []): array {
        return self::hostById($hostId)->internalExecuteCmds($commands, $timeout, $placeholders, [], $secrets);
    }

    /**
     * Envoie un fichier local vers l'hôte.
     *
     * @param bool $resume reprend un envoi interrompu, à la taille du fichier distant
     * @throws sshmanager_exception
     */
    public static function uploadFile(int $hostId, string $localFile, string $remoteFile, bool $resume = false): void {
        self::hostById($hostId)->internalUploadFile($localFile, $remoteFile, $resume);
    }

    /**
     * Contenu d'un fichier de l'hôte.
     *
     * @throws sshmanager_exception
     */
    public static function readFile(int $hostId, string $remoteFile): string {
        return self::hostById($hostId)->internalReadFile($remoteFile);
    }

    /**
     * Copie un fichier de l'hôte dans un fichier local.
     *
     * @throws sshmanager_exception
     */
    public static function downloadFile(int $hostId, string $remoteFile, string $localFile): void {
        self::hostById($hostId)->internalDownloadFile($remoteFile, $localFile);
    }

    /**
     * Ferme les connexions SSH et SFTP de l'hôte ; sans effet si aucune n'est ouverte.
     *
     * @throws sshmanager_exception
     */
    public static function closeConnection(int $hostId): void {
        self::hostById($hostId)->internalCloseConnection();
    }

    /**
     * Ferme toutes les connexions SSH et SFTP ouvertes par ce processus.
     */
    public static function closeAllConnections(): void {
        foreach ([false, true] as $sftp) {
            foreach (array_keys($sftp ? self::$_sftpClients : self::$_sshClients) as $eqLogicId) {
                self::disconnectClient($eqLogicId, $sftp);
            }
        }
    }

    // Fin des méthodes publiques

    /**
     * Modèles de commandes, triés par nom.
     *
     * @return array<string, mixed>
     * @throws RuntimeException fichier absent, illisible ou invalide (déjà journalisé)
     */
    public static function getTemplateCommands(): array {
        $file = self::COMMANDS_FILEPATH;
        $json = is_readable($file) ? file_get_contents($file) : false;
        if ($json === false) {
            log::add(__CLASS__, 'error', '[TemplateCmds] Command templates file missing or unreadable: ' . $file);
            throw new RuntimeException('Command templates file missing or unreadable');
        }
        try {
            $commands = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            log::add(__CLASS__, 'error', '[TemplateCmds] Invalid command templates file (json: ' . $e->getMessage() . ')');
            throw new RuntimeException('Invalid command templates file', 0, $e);
        }
        if (!is_array($commands)) {
            log::add(__CLASS__, 'error', '[TemplateCmds] Invalid command templates file: not a JSON object');
            throw new RuntimeException('Invalid command templates file: not a JSON object');
        }
        ksort($commands);
        return $commands;
    }

    /**
     * Hôte SSH Manager d'après son ID.
     *
     * @throws sshmanager_configurationException ID inconnu ou équipement d'un autre plugin
     */
    private static function hostById(int $hostId): sshmanager {
        $host = eqLogic::byId($hostId);
        if (!($host instanceof sshmanager)) {
            $message = sprintf('SSH Manager host not found (ID %d)', $hostId);
            log::add(__CLASS__, 'warning', $message);
            throw new sshmanager_configurationException($message);
        }
        return $host;
    }

    /**
     * Journalise un échec une seule fois, là où il est constaté, et rend l'exception correspondante, que l'appelant
     * lève (throw $this->loggedException(…)) ; qui l'attrape ensuite ne la journalise pas à nouveau.
     *
     * @param class-string<sshmanager_exception> $class
     * @param array<string|int, sshmanager_commandResult> $results
     */
    private function loggedException(
        string $class,
        string $level,
        string $message,
        string|int $label = '',
        array $results = [],
        ?Throwable $previous = null
    ): sshmanager_exception {
        log::add(__CLASS__, $level, $this->logPrefix($label) . self::maskSecrets($message));
        if ($previous !== null) {
            log::add(__CLASS__, 'debug', $this->logPrefix($label) . 'Original exception: ' . $previous::class);
        }
        return new $class($message, (int) $this->getId(), $this->getName(), $label, $results, $previous);
    }

    private function logPrefix(string|int $label = ''): string {
        return '[' . $this->getName() . ']' . ($label !== '' ? '[' . $label . ']' : '') . ' ';
    }

    /** Niveau du journal de phpseclib pour ce processus (0 : désactivé), fixé à la première connexion. */
    private static ?int $_sshDebugLevel = null;

    /**
     * Niveau du débogage SSH, d'après l'option du plugin. Les constantes de phpseclib sont globales au
     * processus PHP : elles ne sont définies qu'à la première connexion ouverte par SSH Manager, et seulement si
     * l'option est active ; si un autre plugin les a déjà définies autrement, le journal reste désactivé.
     */
    private static function sshDebugLevel(): int {
        if (self::$_sshDebugLevel !== null) {
            return self::$_sshDebugLevel;
        }
        $level = match (config::byKey('sshDebug', __CLASS__, 'off')) {
            // Type et durées de chaque paquet, écrits à la fermeture de chaque connexion.
            'simple' => SSH2::LOG_SIMPLE,
            // Contenu de chaque paquet, écrit seulement après un échec.
            'complex' => SSH2::LOG_COMPLEX,
            default => 0,
        };
        if ($level !== 0) {
            foreach (['NET_SSH2_LOGGING', 'NET_SFTP_LOGGING'] as $constant) {
                if (!defined($constant)) {
                    define($constant, $level);
                } elseif (constant($constant) !== $level) {
                    log::add(__CLASS__, 'warning', sprintf('SSH debug disabled: %s already defined by another plugin (value %s)', $constant, var_export(constant($constant), true)));
                    $level = 0;
                    break;
                }
            }
        }
        return self::$_sshDebugLevel = $level;
    }

    /**
     * Écrit dans le log (debug) le journal de phpseclib d'une connexion : à chaque fermeture au niveau simple,
     * seulement après un échec au niveau complet.
     */
    private static function logSshDebug(?SSH2 $client, string $prefix, bool $failure): void {
        $level = self::$_sshDebugLevel ?? 0;
        if ($client === null || $level === 0 || ($level === SSH2::LOG_COMPLEX && !$failure)) {
            return;
        }
        $parts = [];
        foreach ([$client->getLog(), $client instanceof SFTP ? $client->getSFTPLog() : null] as $log) {
            if (is_array($log)) {
                $log = implode("\n", $log);
            }
            // Hors ligne de commande, phpseclib entoure le journal complet de balises <pre>.
            $log = trim(preg_replace('#^<pre>|</pre>$#', '', trim((string) $log)));
            if ($log !== '') {
                $parts[] = $log;
            }
        }
        if ($parts !== []) {
            log::add(__CLASS__, 'debug', $prefix . "SSH debug log:\n" . implode("\n", $parts));
        }
    }

    /**
     * Raison de déconnexion envoyée par le serveur, sur une ligne, à ajouter à un message d'échec ; vide si le
     * serveur n'en a pas envoyé. phpseclib la garde parmi ses messages de débogage (préfixe « DISCONNECT: ») ; les
     * autres (messages DEBUG du serveur, requêtes globales refusées) sont envoyés aussi en temps normal et
     * n'expliquent pas un échec.
     */
    private static function serverDisconnectReason(?SSH2 $client): string {
        $reasons = [];
        foreach ($client === null ? [] : $client->getDebugMessages() as $message) {
            $message = trim(preg_replace('/\s+/', ' ', (string) $message));
            if (str_starts_with($message, 'DISCONNECT:')) {
                $reasons[] = trim(substr($message, strlen('DISCONNECT:')));
            }
        }
        return $reasons === [] ? '' : ' (server: ' . implode('; ', $reasons) . ')';
    }

    /**
     * Adresse, port et délai des commandes de l'hôte, vérifiés.
     *
     * @return array{string, int, int}
     * @throws sshmanager_configurationException
     */
    private function getConnectionData(): array {
        $host = trim((string) $this->getConfiguration(self::CONFIG_HOST));
        if ($host === '') {
            throw $this->loggedException(sshmanager_configurationException::class, 'warning', 'Host address not configured');
        }

        $port = $this->getConfiguration(self::CONFIG_PORT, self::DEFAULT_PORT);
        if ($port === '' || $port === null) {
            $port = self::DEFAULT_PORT;
        }
        $port = filter_var($port, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
        if ($port === false) {
            throw $this->loggedException(sshmanager_configurationException::class, 'warning', 'Invalid port: expected an integer from 1 to 65535');
        }

        $timeout = $this->getConfiguration(self::CONFIG_COMMAND_TIMEOUT, self::DEFAULT_COMMAND_TIMEOUT);
        if ($timeout === '' || $timeout === null) {
            $timeout = self::DEFAULT_COMMAND_TIMEOUT;
        }
        $timeout = filter_var($timeout, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($timeout === false) {
            throw $this->loggedException(sshmanager_configurationException::class, 'warning', 'Invalid command timeout: expected an integer number of seconds, at least 1');
        }

        return [$host, $port, $timeout];
    }

    /**
     * Identifiant et mot de passe ou clé privée de l'hôte.
     *
     * @param string $failureLevel niveau du log d'une clé SSH inutilisable (voir openClient())
     * @return array{string, string|PrivateKey}
     * @throws sshmanager_configurationException|sshmanager_authenticationException
     */
    private function getAuthenticationData(string $failureLevel = 'error'): array {
        $username = (string) $this->getConfiguration(self::CONFIG_USERNAME);
        if ($username === '') {
            throw $this->loggedException(sshmanager_configurationException::class, 'warning', 'Username not configured');
        }

        $authMethod = $this->getConfiguration(self::CONFIG_AUTH_METHOD, self::DEFAULT_AUTH_METHOD);
        switch ($authMethod) {
            case self::AUTH_METHOD_PASSWORD:
                $password = (string) $this->getConfiguration(self::CONFIG_PASSWORD);
                if ($password === '') {
                    throw $this->loggedException(sshmanager_configurationException::class, 'warning', 'Password not configured');
                }
                return [$username, $password];

            case self::AUTH_METHOD_SSH_KEY:
                $sshKey = (string) $this->getConfiguration(self::CONFIG_SSH_KEY);
                if ($sshKey === '') {
                    throw $this->loggedException(sshmanager_configurationException::class, 'warning', 'SSH key not configured');
                }
                $passphrase = (string) $this->getConfiguration(self::CONFIG_SSH_PASSPHRASE);
                try {
                    $key = PublicKeyLoader::load($sshKey, $passphrase === '' ? null : $passphrase);
                } catch (PasswordNeededException $e) {
                    throw $this->loggedException(sshmanager_authenticationException::class, $failureLevel, 'SSH key is encrypted: passphrase not configured', previous: $e);
                } catch (NoKeyLoadedException $e) {
                    throw $this->loggedException(sshmanager_authenticationException::class, $failureLevel, 'Unreadable SSH key: unsupported format or wrong passphrase', previous: $e);
                }
                if (!($key instanceof PrivateKey)) {
                    throw $this->loggedException(sshmanager_authenticationException::class, $failureLevel, 'Configured SSH key is not a private key');
                }
                return [$username, $key];

            default:
                throw $this->loggedException(sshmanager_configurationException::class, 'warning', sprintf('Unsupported authentication method: %s', $authMethod));
        }
    }

    /** @var array<int, SSH2> connexions SSH ouvertes, par ID d'hôte */
    private static array $_sshClients = [];

    /** @var array<int, SFTP> connexions SFTP ouvertes, par ID d'hôte */
    private static array $_sftpClients = [];

    /** @var array<int, string> préfixe de log des hôtes qui ont une connexion ouverte, par ID d'hôte */
    private static array $_clientLogPrefixes = [];

    /**
     * Connexion SSH ou SFTP de l'hôte : celle en cache si elle est toujours ouverte, sinon une nouvelle.
     *
     * @throws sshmanager_exception
     */
    private function getClient(bool $sftp): SSH2 {
        $eqLogicId = (int) $this->getId();
        $client = $sftp ? (self::$_sftpClients[$eqLogicId] ?? null) : (self::$_sshClients[$eqLogicId] ?? null);
        if ($client !== null) {
            if ($client->isConnected() && $client->isAuthenticated()) {
                return $client;
            }
            log::add(__CLASS__, 'debug', $this->logPrefix() . ($sftp ? 'SFTP' : 'SSH') . ' connection no longer open, reconnecting');
            self::disconnectClient($eqLogicId, $sftp);
        }

        $client = $this->openClient($sftp);
        if ($sftp) {
            /** @var SFTP $client openClient(true) crée une connexion SFTP */
            self::$_sftpClients[$eqLogicId] = $client;
        } else {
            self::$_sshClients[$eqLogicId] = $client;
        }
        self::$_clientLogPrefixes[$eqLogicId] = $this->logPrefix();
        return $client;
    }

    /**
     * Connexion TCP vers l'hôte, ouverte par SSH Manager (phpseclib accepte une connexion fournie) pour y activer
     * TCP_NODELAY : sans elle, chaque échange de petits paquets (ouverture d'un canal, commande, fermeture) attend
     * l'accusé de réception retardé du serveur (algorithme de Nagle), soit environ 50 ms par commande au lieu de 5 à
     * 15 ms. Même délai et mêmes erreurs que la connexion ouverte par phpseclib (fsockopen) : l'échange
     * d'identification dispose de ce qui reste des CONNECT_TIMEOUT secondes.
     *
     * @return array{0: resource, 1: int} connexion, et délai (s) laissé à l'échange d'identification
     * @throws ServiceUnavailableException connexion impossible (hôte inconnu, port fermé, hôte injoignable)
     * @throws TimeoutException délai écoulé
     */
    private static function openSocket(string $host, int $port): array {
        // Adresse IPv6 : entre crochets dans l'adresse du flux
        $address = str_contains($host, ':') && !str_starts_with($host, '[') ? "[{$host}]" : $host;
        $context = stream_context_create(['socket' => ['tcp_nodelay' => true]]);
        $start = microtime(true);
        $socket = @stream_socket_client("tcp://{$address}:{$port}", $errno, $errstr, self::CONNECT_TIMEOUT, STREAM_CLIENT_CONNECT, $context);
        if ($socket === false) {
            throw new ServiceUnavailableException(rtrim("Cannot connect to {$host}:{$port}. Error {$errno}. {$errstr}"));
        }
        $remaining = self::CONNECT_TIMEOUT - (microtime(true) - $start);
        if ($remaining <= 0) {
            fclose($socket);
            throw new TimeoutException('Connection timed out whilst attempting to open socket connection');
        }
        return [$socket, (int) ceil($remaining)];
    }

    /**
     * Ouvre et authentifie une nouvelle connexion.
     *
     * @param string $failureLevel niveau du log d'un échec de connexion, d'authentification ou de clé du serveur :
     *   'error' par défaut (le Core en fait un message Jeedom), 'warning' pour un test de connexion, dont
     *   l'utilisateur voit déjà le résultat ; une configuration incomplète reste en warning
     * @throws sshmanager_exception
     */
    private function openClient(bool $sftp, string $failureLevel = 'error'): SSH2 {
        [$host, $port, $commandTimeout] = $this->getConnectionData();
        [$username, $credential] = $this->getAuthenticationData($failureLevel);
        $protocol = $sftp ? 'SFTP' : 'SSH';
        log::add(__CLASS__, 'debug', $this->logPrefix() . "Opening {$protocol} connection to {$host}:{$port} (pid " . getmypid() . ')');
        self::sshDebugLevel();

        $client = null;
        try {
            [$socket, $handshakeTimeout] = self::openSocket($host, $port);
            $client = $sftp ? new SFTP($socket, $port, $handshakeTimeout) : new sshmanager_sshClient($socket, $port, $handshakeTimeout);
            // Avant l'authentification : ni mot de passe, ni clé, ni commande ne partent vers un serveur dont la clé a changé.
            $this->checkHostKey($client, $host, $port, $failureLevel);
            $authenticated = $client->login($username, $credential);
        } catch (sshmanager_hostKeyException $e) {
            // Déjà journalisée par checkHostKey().
            self::closeQuietly($client);
            throw $e;
        } catch (\RuntimeException $e) {
            $exception = $this->loggedException(sshmanager_connectionException::class, $failureLevel, sprintf('Connection to %s:%d failed (phpseclib: %s)', $host, $port, $e->getMessage()) . self::serverDisconnectReason($client), previous: $e);
            self::logSshDebug($client, $this->logPrefix(), true);
            self::closeQuietly($client);
            throw $exception;
        }
        if (!$authenticated) {
            // Méthodes que le serveur accepte : phpseclib les apprend à chaque connexion (il essaie d'abord la
            // méthode « none »), elles n'ont donc de sens que dans ce message.
            $acceptedMethods = $client->getAuthMethodsToContinue() ?? [];
            $exception = $this->loggedException(
                sshmanager_authenticationException::class,
                $failureLevel,
                sprintf('Authentication failed for %s@%s:%d: check username, password or SSH key', $username, $host, $port)
                    . ($acceptedMethods === [] ? '' : ' (server accepts: ' . implode(', ', $acceptedMethods) . ')')
                    . self::serverDisconnectReason($client)
            );
            self::logSshDebug($client, $this->logPrefix(), true);
            self::closeQuietly($client);
            throw $exception;
        }
        $client->enableQuietMode();
        // Après l'authentification : délai de chaque commande, ou de chaque échange d'un transfert SFTP.
        $client->setTimeout($commandTimeout);
        log::add(__CLASS__, 'debug', $this->logPrefix() . "{$protocol} connection opened and authenticated");
        return $client;
    }

    /**
     * Vérifie la clé du serveur avant l'authentification, comme le fichier known_hosts d'OpenSSH : enregistrée à la
     * première connexion (ou après un changement d'adresse ou de port, ou après un oubli), elle est comparée à chaque
     * connexion. Option « Vérification stricte des clés » cochée : une clé différente refuse la connexion, et le type
     * de la clé enregistrée est demandé au serveur, pour qu'un serveur qui a plusieurs clés (ed25519, ECDSA, RSA)
     * présente toujours la même. Décochée (par défaut) : une clé différente est enregistrée, avec un avertissement.
     *
     * @param string $failureLevel niveau du log d'une clé refusée (voir openClient())
     * @throws sshmanager_hostKeyException signature invalide ; en vérification stricte, clé différente ou type enregistré plus proposé par le serveur
     * @throws \RuntimeException échec de connexion (phpseclib)
     */
    private function checkHostKey(SSH2 $client, string $host, int $port, string $failureLevel = 'error'): void {
        $recorded = $this->recordedHostKey();
        $sameTarget = $recorded !== null && $recorded['host'] === $host && $recorded['port'] === $port;
        $strict = config::byKey('strictHostKey', __CLASS__, '0') == '1';
        if ($sameTarget && $strict) {
            // Une clé RSA se signe en SHA-2 ou en SHA-1 (ssh-rsa) : même clé, trois noms d'algorithme.
            $client->setPreferredAlgorithms(['hostkey' => $recorded['type'] === 'ssh-rsa' ? ['rsa-sha2-512', 'rsa-sha2-256', 'ssh-rsa'] : [$recorded['type']]]);
        }

        try {
            $serverKey = $client->getServerPublicHostKey();
        } catch (NoSupportedAlgorithmsException $e) {
            // Seul l'algorithme de la clé du serveur est imposé : les autres échecs de négociation sont des échecs de connexion.
            if (!$sameTarget || !$strict || stripos($e->getMessage(), 'host key') === false) {
                throw $e;
            }
            throw $this->loggedException(
                sshmanager_hostKeyException::class,
                $failureLevel,
                sprintf('Server host key changed for %s:%d: the server no longer offers a %s key (recorded: %s); connection refused before authentication', $host, $port, $recorded['type'], self::hostKeyFingerprint($recorded['key'])),
                previous: $e
            );
        }
        if ($serverKey === null) {
            throw $this->loggedException(sshmanager_hostKeyException::class, $failureLevel, sprintf('Server host key signature invalid for %s:%d: connection refused before authentication', $host, $port));
        }

        [$type, $key] = self::parsedHostKey($serverKey);
        if ($sameTarget) {
            if (hash_equals($recorded['key'], $key)) {
                return;
            }
            $change = sprintf('Server host key changed for %s:%d: expected %s %s, received %s %s', $host, $port, $recorded['type'], self::hostKeyFingerprint($recorded['key']), $type, self::hostKeyFingerprint($key));
            if ($strict) {
                throw $this->loggedException(sshmanager_hostKeyException::class, $failureLevel, $change . '; connection refused before authentication');
            }
            log::add(__CLASS__, 'warning', $this->logPrefix() . $change . '; new key accepted (strict host key checking disabled)');
        }
        $this->recordHostKey($host, $port, $type, $key, $recorded);
    }

    /**
     * Enregistre la clé présentée par le serveur (configuration du plugin, clé hostKey::<ID de l'hôte>) ; journalisée en
     * info à la première connexion et après un changement d'adresse ou de port (un changement de clé est déjà
     * journalisé par checkHostKey()).
     *
     * @param array{host: string, port: int, type: string, key: string, recordedAt: string}|null $recorded clé enregistrée jusqu'ici
     */
    protected function recordHostKey(string $host, int $port, string $type, string $key, ?array $recorded): void {
        config::save('hostKey::' . $this->getId(), [
            'host' => $host,
            'port' => $port,
            'type' => $type,
            'key' => $key,
            'recordedAt' => date('Y-m-d H:i:s'),
        ], __CLASS__);
        if ($recorded === null || $recorded['host'] !== $host || $recorded['port'] !== $port) {
            log::add(__CLASS__, 'info', $this->logPrefix() . sprintf('Server host key recorded for %s:%d: %s %s', $host, $port, $type, self::hostKeyFingerprint($key)) . ($recorded !== null ? ' (address or port changed)' : ''));
        }
    }

    /**
     * Clé du serveur enregistrée pour cet hôte (configuration du plugin, clé hostKey::<ID de l'hôte> : adresse, port,
     * type, clé publique en base64, date d'enregistrement), ou null s'il n'y en a pas. Lue sans le cache de config::byKey :
     * « Oublier la clé » peut l'avoir retirée depuis un autre processus.
     *
     * @return array{host: string, port: int, type: string, key: string, recordedAt: string}|null
     */
    protected function recordedHostKey(): ?array {
        $recorded = config::byKey('hostKey::' . $this->getId(), __CLASS__, '', true);
        if (!is_array($recorded) || !is_string($recorded['host'] ?? null) || !is_int($recorded['port'] ?? null)
            || !is_string($recorded['type'] ?? null) || !is_string($recorded['key'] ?? null)) {
            return null;
        }
        return [
            'host' => $recorded['host'],
            'port' => $recorded['port'],
            'type' => $recorded['type'],
            'key' => $recorded['key'],
            'recordedAt' => (string) ($recorded['recordedAt'] ?? ''),
        ];
    }

    /**
     * Type et clé publique en base64 d'une clé de serveur rendue par phpseclib (« <format de signature> <clé en
     * base64> ») ; le type est le premier champ de la clé.
     *
     * @return array{string, string}
     */
    private static function parsedHostKey(string $serverKey): array {
        $key = (string) substr($serverKey, (int) strpos($serverKey, ' ') + 1);
        // unpackSSH2() lit la clé par référence (elle avance dans les données) : variable obligatoire.
        $blob = (string) base64_decode($key, true);
        [$type] = Strings::unpackSSH2('s', $blob);
        return [$type, $key];
    }

    /**
     * Empreinte d'une clé publique, au format d'OpenSSH (ssh-keygen -l) : « SHA256: » suivi du hachage en base64.
     */
    private static function hostKeyFingerprint(string $key): string {
        return 'SHA256:' . rtrim(base64_encode(hash('sha256', (string) base64_decode($key, true), true)), '=');
    }

    /**
     * Clé du serveur enregistrée, pour la fenêtre « Clés des serveurs » : type, empreinte, adresse, port et date
     * d'enregistrement ; null si aucune clé n'est enregistrée.
     *
     * @return array{type: string, fingerprint: string, host: string, port: int, recordedAt: string}|null
     */
    public function getHostKeyInfo(): ?array {
        $recorded = $this->recordedHostKey();
        if ($recorded === null) {
            return null;
        }
        return [
            'type' => $recorded['type'],
            'fingerprint' => self::hostKeyFingerprint($recorded['key']),
            'host' => $recorded['host'],
            'port' => $recorded['port'],
            'recordedAt' => $recorded['recordedAt'],
        ];
    }

    /**
     * Oublie la clé du serveur enregistrée (serveur réinstallé, clé changée volontairement) : la clé présentée à la
     * connexion suivante sera enregistrée.
     */
    public function forgetHostKey(): void {
        $recorded = $this->recordedHostKey();
        config::remove('hostKey::' . $this->getId(), __CLASS__);
        if ($recorded !== null) {
            log::add(__CLASS__, 'info', $this->logPrefix() . sprintf('Server host key forgotten: %s %s; the key presented at the next connection will be recorded', $recorded['type'], self::hostKeyFingerprint($recorded['key'])));
        }
    }

    /**
     * Teste la connexion de l'hôte (bouton « Tester la connexion ») : ouvre et authentifie une nouvelle connexion SSH,
     * comme le ferait une commande, puis la ferme, sans passer par le cache des connexions. Hôte enregistré : la clé
     * du serveur est enregistrée au passage si elle ne l'était pas encore ; hôte provisoire (draftHost) : rien
     * n'est enregistré.
     *
     * @return array{type: string, fingerprint: string} clé présentée par le serveur
     * @throws sshmanager_exception déjà journalisée là où elle est levée
     */
    public function testConnection(): array {
        // Échecs en warning : l'utilisateur voit le résultat du test, sans message Jeedom (le Core en crée un par error).
        $client = $this->openClient(false, 'warning');
        try {
            [$type, $key] = self::parsedHostKey((string) $client->getServerPublicHostKey());
        } finally {
            self::logSshDebug($client, $this->logPrefix(), false);
            self::closeQuietly($client);
        }
        log::add(__CLASS__, 'info', $this->logPrefix() . 'Connection test succeeded');
        return ['type' => $type, 'fingerprint' => self::hostKeyFingerprint($key)];
    }

    /**
     * Hôte provisoire, fait des valeurs saisies dans la fenêtre « Ajouter / Éditer un hôte », pour tester la
     * connexion avant leur enregistrement. Il n'a pas d'ID et n'est jamais écrit dans la base : il disparaît à la fin
     * de la requête. Seules les clés de connexion sont reprises ; les valeurs sont vérifiées à la connexion,
     * comme celles d'un hôte enregistré.
     *
     * @param array<mixed> $configuration valeurs du formulaire
     * @param ?sshmanager $editedHost hôte édité dans la fenêtre, dont la clé de serveur enregistrée est vérifiée ; null pour un ajout
     */
    public static function draftHost(string $name, array $configuration, ?sshmanager $editedHost = null): sshmanager_draftHost {
        $host = new sshmanager_draftHost();
        $host->_editedHost = $editedHost;
        $host->setEqType_name(__CLASS__);
        $host->setName(trim($name) !== '' ? trim($name) : 'New host');
        foreach ([self::CONFIG_AUTH_METHOD, self::CONFIG_HOST, self::CONFIG_PORT, self::CONFIG_COMMAND_TIMEOUT,
                  self::CONFIG_USERNAME, self::CONFIG_PASSWORD, self::CONFIG_SSH_KEY, self::CONFIG_SSH_PASSPHRASE] as $key) {
            if (isset($configuration[$key]) && is_scalar($configuration[$key])) {
                $host->setConfiguration($key, (string) $configuration[$key]);
            }
        }
        return $host;
    }

    /**
     * Oublie la clé du serveur de tous les hôtes (infrastructure réinstallée).
     *
     * @return int nombre de clés oubliées
     */
    public static function forgetAllHostKeys(): int {
        $forgotten = 0;
        foreach (eqLogic::byType(__CLASS__) as $host) {
            if ($host instanceof sshmanager && $host->getHostKeyInfo() !== null) {
                $host->forgetHostKey();
                $forgotten++;
            }
        }
        log::add(__CLASS__, 'info', sprintf('All server host keys forgotten (%d)', $forgotten));
        return $forgotten;
    }

    private static function closeQuietly(?SSH2 $client): void {
        if ($client === null) {
            return;
        }
        try {
            $client->disconnect();
        } catch (\Throwable) {
            // Connexion déjà coupée : rien à fermer.
        }
    }

    /**
     * Ferme et oublie la connexion en cache d'un hôte, après avoir écrit son journal des échanges si l'option est
     * active.
     *
     * @param bool $failure fermeture après un échec (délai dépassé, connexion perdue, erreur de protocole ou de transfert)
     */
    private static function disconnectClient(int $eqLogicId, bool $sftp, bool $failure = false): void {
        $client = $sftp ? (self::$_sftpClients[$eqLogicId] ?? null) : (self::$_sshClients[$eqLogicId] ?? null);
        if ($sftp) {
            unset(self::$_sftpClients[$eqLogicId]);
        } else {
            unset(self::$_sshClients[$eqLogicId]);
        }
        self::logSshDebug($client, self::$_clientLogPrefixes[$eqLogicId] ?? '', $failure);
        self::closeQuietly($client);
    }

    private function internalCloseConnection(): void {
        $eqLogicId = (int) $this->getId();
        $opened = isset(self::$_sshClients[$eqLogicId]) || isset(self::$_sftpClients[$eqLogicId]);
        self::disconnectClient($eqLogicId, false);
        self::disconnectClient($eqLogicId, true);
        if ($opened) {
            log::add(__CLASS__, 'debug', $this->logPrefix() . 'SSH and SFTP connections closed');
        }
    }

    /**
     * Exécute une commande info ou action de cet équipement (sshmanagerCmd) : commande SSH saisie, valeur de l'action
     * et mots-clés de l'hôte (#password#…), remplacés en une seule passe (une valeur n'est jamais lue comme un
     * mot-clé). Deux valeurs d'action seulement, chacune vérifiée pour ne contenir que des caractères sans effet pour
     * le shell, en tout endroit de la commande et avec tout shell : #slider# (un nombre) et #select# (une des valeurs
     * de la liste de la commande, écrites par l'administrateur). #title#, #message# et #color# (texte libre, souvent
     * venu de l'extérieur) ne sont pas pris en charge : une commande action qui les contient est refusée.
     * Réservée aux commandes du plugin ; les plugins clients utilisent executeCmds().
     *
     * @param array<string, mixed> $options options données par Jeedom à l'exécution (slider, select…)
     * @throws sshmanager_exception
     */
    public function executePluginCmd(sshmanagerCmd $cmd, array $options = []): sshmanager_commandResult {
        $label = $cmd->getName();
        $command = (string) $cmd->getConfiguration('ssh-command');

        $values = [];
        if ($cmd->getType() == 'action') {
            foreach (['#title#', '#message#', '#color#'] as $keyword) {
                if (str_contains($command, $keyword)) {
                    return $this->rejectedCommand($label, sprintf('%s is not supported (action values: #slider# and #select# only)', $keyword));
                }
            }
            if ($cmd->getSubType() == 'slider' && str_contains($command, '#slider#')) {
                $value = (string) ($options['slider'] ?? '');
                if (preg_match('/^-?[0-9]+(\.[0-9]+)?$/', $value) !== 1) {
                    return $this->rejectedCommand($label, sprintf('invalid slider value %s (expected a number)', self::quotedValue($value)));
                }
                $values['#slider#'] = $value;
            } elseif ($cmd->getSubType() == 'select' && str_contains($command, '#select#')) {
                $value = (string) ($options['select'] ?? '');
                if (!in_array($value, self::listValues((string) $cmd->getConfiguration('listValue')), true)) {
                    return $this->rejectedCommand($label, sprintf('invalid select value %s (not in the list of the command)', self::quotedValue($value)));
                }
                $values['#select#'] = $value;
            }
        }

        return $this->internalExecuteCmds([$label => $command], null, true, $values)[$label];
    }

    /**
     * Valeurs d'une liste de commande Jeedom (configuration listValue : « valeur|libellé;valeur|libellé »).
     *
     * @return list<string>
     */
    private static function listValues(string $listValue): array {
        $values = [];
        foreach (explode(';', $listValue) as $item) {
            if ($item !== '') {
                $values[] = explode('|', $item, 2)[0];
            }
        }
        return $values;
    }

    /**
     * Valeur refusée, pour le log : entre guillemets, sur une ligne, limitée à 100 caractères.
     */
    private static function quotedValue(string $value): string {
        return '"' . mb_substr(self::oneLine($value), 0, 100) . '"';
    }

    /**
     * Commande refusée sans être lancée : avertissement dans le log et résultat Rejected.
     */
    private function rejectedCommand(string|int $label, string $reason): sshmanager_commandResult {
        log::add(__CLASS__, 'warning', $this->logPrefix($label) . 'Command rejected: ' . $reason);
        return new sshmanager_commandResult($label, sshmanager_commandStatus::Rejected, '', '', null, 0.0);
    }
    /**
     * Valeurs des mots-clés de l'hôte, chacune protégée pour le shell ; sans #password# si l'hôte n'a pas de mot
     * de passe (authentification par clé).
     *
     * @return array<string, string>
     * @throws sshmanager_configurationException
     */
    private function placeholderValues(): array {
        [$host, $port] = $this->getConnectionData();
        $values = [
            '#username#' => self::shellQuote((string) $this->getConfiguration(self::CONFIG_USERNAME)),
            '#host#' => self::shellQuote($host),
            '#port#' => self::shellQuote((string) $port),
        ];
        $password = (string) $this->getConfiguration(self::CONFIG_PASSWORD);
        if ($this->getConfiguration(self::CONFIG_AUTH_METHOD, self::DEFAULT_AUTH_METHOD) === self::AUTH_METHOD_PASSWORD && $password !== '') {
            // Le seul secret qu'une commande peut utiliser.
            $values['#password#'] = self::shellQuote($password);
        }
        return $values;
    }
    /**
     * Valeurs secrètes d'un plugin client, chacune protégée pour le shell. Un mot-clé s'écrit #nom# (minuscules,
     * chiffres, _) et ne peut pas être un mot-clé de l'hôte ni d'une action.
     *
     * @param array<mixed, mixed> $secrets
     * @return array<string, string>
     * @throws sshmanager_configurationException appel invalide
     */
    private function secretValues(array $secrets): array {
        $values = [];
        foreach ($secrets as $keyword => $value) {
            if (!is_string($keyword) || preg_match('/^#[a-z][a-z0-9_]*#$/', $keyword) !== 1
                || in_array($keyword, ['#password#', '#username#', '#host#', '#port#', '#slider#', '#select#', '#title#', '#message#', '#color#'], true)) {
                throw $this->loggedException(sshmanager_configurationException::class, 'warning', sprintf('Invalid secret keyword: %s (expected #name#, lowercase, not a host or action keyword)', is_string($keyword) ? $keyword : (string) $keyword));
            }
            if (!is_string($value)) {
                throw $this->loggedException(sshmanager_configurationException::class, 'warning', sprintf('Invalid secret value for %s: string expected', $keyword));
            }
            $values[$keyword] = self::shellQuote($value);
        }
        return $values;
    }

    /**
     * Valeur entre apostrophes pour un shell POSIX (sh, bash, BusyBox ash), chaque apostrophe remplacée par '\''.
     * Pas escapeshellarg() : selon la langue du processus PHP (LC_CTYPE), il retire les caractères non ASCII.
     */
    private static function shellQuote(string $value): string {
        return "'" . str_replace("'", "'\\''", $value) . "'";
    }

    /**
     * @param array<string|int, mixed> $commands
     * @param bool $placeholders remplace les mots-clés de l'hôte
     * @param array<string, string> $values valeurs de l'action, remplacées dans la même passe (commandes du plugin)
     * @param array<string, string> $secrets valeurs secrètes du plugin client (voir executeCmds)
     * @return array<string|int, sshmanager_commandResult>
     * @throws sshmanager_exception
     */
    private function internalExecuteCmds(array $commands, ?int $timeout, bool $placeholders = false, array $values = [], array $secrets = []): array {
        if ($commands === []) {
            return [];
        }
        if ($timeout !== null && $timeout < 1) {
            throw $this->loggedException(sshmanager_configurationException::class, 'warning', sprintf('Invalid call timeout: %d (at least 1 second)', $timeout));
        }
        $secretValues = $this->secretValues($secrets);
        if ($timeout === null) {
            [, , $timeout] = $this->getConnectionData();
        }
        // Valeurs jamais journalisées : mots-clés de l'hôte et secrets du plugin client
        $hostValues = ($placeholders ? $this->placeholderValues() : []) + $secretValues;

        $results = [];
        foreach ($commands as $label => $command) {
            if (!is_string($command) || trim($command) === '') {
                $results[$label] = $this->rejectedCommand($label, 'empty or not a string');
                continue;
            }
            // Le mot-clé est cherché dans la commande saisie, pas dans les valeurs de l'action.
            if ($placeholders && str_contains($command, '#password#') && !isset($hostValues['#password#'])) {
                $results[$label] = $this->rejectedCommand($label, '#password# used but the host has no password (SSH key authentication)');
                continue;
            }
            // Le log montre la commande avec les mots-clés de l'hôte, jamais leurs valeurs ; strtr() remplace tout
            // en une passe, sans relire ce qu'il vient d'insérer.
            $logged = $values === [] ? $command : strtr($command, $values);
            $toRun = $hostValues === [] ? $logged : strtr($command, $values + $hostValues);
            try {
                $ssh = $this->getClient(false);
            } catch (sshmanager_exception $e) {
                // Déjà journalisée : même exception, avec le libellé et les résultats du lot.
                throw new ($e::class)($e->getMessage(), $e->getHostId(), $e->getHostName(), $label, $results, $e->getPrevious());
            }
            $results[$label] = $this->internalExecuteCmd($ssh, $label, $toRun, $logged, $timeout, $results);
        }
        return $results;
    }

    /**
     * Exécute une commande sur une connexion ouverte. Après un délai dépassé ou une connexion perdue, la connexion
     * est fermée : la commande suivante en ouvre une nouvelle.
     *
     * @param string $command commande envoyée, mots-clés de l'hôte remplacés
     * @param string $loggedCommand commande écrite dans le log, mots-clés de l'hôte non remplacés
     * @param array<string|int, sshmanager_commandResult> $results résultats déjà obtenus du lot, pour une exception
     * @throws sshmanager_connectionException erreur de protocole : connexion dans un état inconnu
     */
    private function internalExecuteCmd(SSH2 $ssh, string|int $label, string $command, string $loggedCommand, int $timeout, array $results): sshmanager_commandResult {
        log::add(__CLASS__, 'debug', $this->logPrefix($label) . 'Command: ' . self::oneLine(self::maskSecrets($loggedCommand)));

        $status = sshmanager_commandStatus::Completed;
        $exitStatus = null;
        $output = '';
        $start = microtime(true);
        $ssh->setTimeout($timeout);
        try {
            $output = (string) $ssh->exec($command);
            if ($ssh->isTimeout()) {
                $status = sshmanager_commandStatus::TimedOut;
            } else {
                $exitStatus = $ssh->getExitStatus();
            }
        } catch (SSHChannelExitSignalException $e) {
            // Commande arrêtée par un signal : terminée, sans code de retour.
            $output = $e->partialOutput ?? '';
            log::add(__CLASS__, 'debug', $this->logPrefix($label) . 'Command stopped by signal ' . $e->signalName);
        } catch (ConnectionClosedException) {
            $status = sshmanager_commandStatus::ConnectionLost;
        } catch (\RuntimeException $e) {
            $exception = $this->loggedException(sshmanager_connectionException::class, 'error', sprintf('Connection error during command (phpseclib: %s)', $e->getMessage()) . self::serverDisconnectReason($ssh), $label, $results, $e);
            self::disconnectClient((int) $this->getId(), false, true);
            throw $exception;
        }
        $duration = microtime(true) - $start;
        $errorOutput = $ssh->getStdError();
        $disconnectReason = self::serverDisconnectReason($ssh);

        // Délai dépassé, « Arrêt forcé au timeout » coché : la commande est arrêtée sur l'hôte par un signal envoyé
        // sur son canal, avant la fermeture de la connexion. Fermer la connexion seule ne l'arrête pas : sans l'option, elle
        // continue (une mise à jour du système coupée laisserait des paquets à moitié installés).
        $signalSent = false;
        if ($status === sshmanager_commandStatus::TimedOut && $ssh instanceof sshmanager_sshClient && $this->getConfiguration(self::CONFIG_STOP_ON_TIMEOUT, '0') == '1') {
            try {
                $signalSent = $ssh->sendSignal('TERM');
            } catch (\RuntimeException $e) {
                log::add(__CLASS__, 'debug', $this->logPrefix($label) . 'TERM signal not sent (phpseclib: ' . $e->getMessage() . ')');
            }
        }
        if ($status !== sshmanager_commandStatus::Completed) {
            self::disconnectClient((int) $this->getId(), false, true);
        }
        if (substr($output, -2) === "\r\n") {
            $output = substr($output, 0, -2);
        } elseif (substr($output, -1) === "\n") {
            $output = substr($output, 0, -1);
        }

        // Code de retour et sortie seulement s'ils existent (délai dépassé, connexion perdue : pas de code de retour).
        $summary = $status->value . ($exitStatus === null ? '' : ', exit ' . $exitStatus) . ', ' . number_format($duration, 3, '.', '') . ' s';
        log::add(__CLASS__, 'debug', $this->logPrefix($label) . 'Result (' . $summary . ')' . ($output === '' ? '' : ': ' . self::oneLine(self::maskSecrets($output))));
        if ($errorOutput !== '') {
            log::add(__CLASS__, 'debug', $this->logPrefix($label) . 'Stderr: ' . self::oneLine(self::maskSecrets($errorOutput)));
        }
        if ($status === sshmanager_commandStatus::TimedOut) {
            log::add(__CLASS__, 'warning', $this->logPrefix($label) . sprintf($signalSent ? 'Timeout of %d s exceeded, TERM signal sent to the command' : 'Timeout of %d s exceeded, command left running', $timeout));
        } elseif ($status === sshmanager_commandStatus::ConnectionLost) {
            log::add(__CLASS__, 'warning', $this->logPrefix($label) . 'Connection lost during command' . $disconnectReason);
        }

        return new sshmanager_commandResult($label, $status, $output, $errorOutput, $exitStatus, $duration, $signalSent);
    }

    private static function oneLine(string $text): string {
        return str_replace(["\r\n", "\r", "\n"], '\n', $text);
    }

    /**
     * Masque les secrets d'un texte écrit dans le log (commande, résultat, erreur) : identifiants d'une URL, jeton « Bearer », valeur d'une clé
     * sensible (clé API, token, mot de passe), selon la forme dans laquelle elle est écrite. Pour le log seulement : la commande envoyée et le
     * résultat rendu ne sont jamais modifiés. À appliquer avant oneLine(), qui collerait « \n » au nom qui suit.
     */
    public static function maskSecrets(string $_text): string {
        static $patterns = null;
        if ($patterns === null) {
            // Noms secrets, seuls ou en fin de nom composé : password, mqtt_password, accessToken, mqttPass…
            $names = '\w*(?:(?:api|private|secret|access)[_-]?key|token|secret|password|passwd|passphrase|pwd|code_?verifier)|(?:\w*(?:_|(?-i:[a-z](?=P))))?pass';
            $name = '\b(?:' . $names . ')';
            // Les plus courants, noms entiers : pour les écritures avec espaces (« password : abc »), où rien ne distingue un mot de passe d'une phrase
            $commonName = '(?<!\[)\b(?:(?:access_?|refresh_?|mcp_?)?token|api[_-]?key|client_?secret|code_?verifier|password|passwd|passphrase|pass|pwd)';
            $notSecret = '(?!(?:null|true|false|none)(?:[\s&,;)\]}"\'\\\\]|$))';
            // Valeur sans guillemets, jusqu'à un séparateur ou un guillemet échappé ou non ; une suite de \ est lue d'un bloc (temps linéaire)
            $value = '(?:[^\s&,}\\\\"\']|\\\\+(?![\\\\"\']))++';
            // Début d'une URL, ancré en début de mot : sans cela, temps quadratique sur un long texte à points
            $scheme = '(?<![a-z0-9+.-])[a-z][a-z0-9+.-]*:(?:\\\\?/){2}';
            $patterns = [
                // Identifiants dans une URL, y compris échappée en JSON : l'URL reste lisible (avant la règle des noms, « token:… » pouvant être un identifiant)
                '~(' . $scheme . ')[^\s/?#"\'@:\\\\]+:[^\s/?#"\']*@~i',
                '~(' . $scheme . ')[^\s/?#"\':\\\\]+@~i',
                '/(\bbearer\s+)' . $value . '/i',
                // Argument d'une ligne de commande
                '/(--apikey\s+\\\\*["\']?)' . $value . '/',
                // Un nom secret et sa valeur, selon la forme écrite. Chaîne : "password":"abc", 'password' => 'abc', {'password': 'abc'}, ou \"password\":\"abc\" dans un JSON
                // contenu dans un autre. \2 : échappement du guillemet ouvrant ; un \ ou un guillemet de la valeur s'écrit alors \2\2\ suivi de ce
                // caractère. Lue jusqu'au guillemet fermant, ou jusqu'à la fin d'un texte coupé
                '/(' . $name . '#?\\\\*["\']?\s*(?::|=>?)\s*(\\\\*)(["\']))(?=\S)(?:\2\2\\\\[\\\\"\']|(?!\2\3).)++/is',
                // Nombre : "token":123, remplacé par une chaîne ; ni 0 ni 1 (oui ou non), ni une quantité ("maxToken":4096)
                '/(\b(?!(?:max|min|nb)(?-i:[_A-Z]))(?:' . $names . ')#?(\\\\*["\'])\s*:\s*)' . $notSecret . '(?![01](?![\w.+-]))[\w.+-]+/i',
                // Valeur collée, sans guillemets : pwd=abc, token: abc
                '/(' . $name . '(?:=|:\s+))' . $notSecret . $value . '/i',
                // Autres écritures sans guillemets : password:abc, password : abc, password = abc ; ni « a::token::b », ni « == », ni du code ($x)
                '/(' . $commonName . '(?:\s*:(?!:)\s*|\s*=(?![=>])\s*))(?!\$)' . $notSecret . $value . '/i',
            ];
        }
        return preg_replace(
            $patterns,
            ['$1uSeR:sEcReT@', '$1uSeR@', '$1sEcReT', '$1sEcReT', '$1sEcReT', '$1$2sEcReT$2', '$1sEcReT', '$1sEcReT'],
            $_text
        ) ?? '[content masked: filtering failed]';
    }

    /**
     * @throws sshmanager_exception
     */
    private function internalUploadFile(string $localFile, string $remoteFile, bool $resume): void {
        if (!is_file($localFile) || !is_readable($localFile)) {
            throw $this->loggedException(sshmanager_fileTransferException::class, 'warning', sprintf('Local file missing or unreadable: %s', $localFile), 'uploadFile');
        }
        $sftp = $this->getSftpClient('uploadFile');
        log::add(__CLASS__, 'debug', $this->logPrefix('uploadFile') . "Uploading {$localFile} to {$remoteFile}" . ($resume ? ' (resume)' : ''));
        try {
            $sftp->put($remoteFile, $localFile, SFTP::SOURCE_LOCAL_FILE | ($resume ? SFTP::RESUME : 0));
        } catch (\RuntimeException $e) {
            throw $this->transferFailure('uploadFile', sprintf('Upload of %s to %s failed (phpseclib: %s)', $localFile, $remoteFile, $e->getMessage()), $sftp, $e);
        }
    }

    /**
     * @throws sshmanager_exception
     */
    private function internalReadFile(string $remoteFile): string {
        $sftp = $this->getSftpClient('readFile');
        log::add(__CLASS__, 'debug', $this->logPrefix('readFile') . 'Reading ' . $remoteFile);
        try {
            return (string) $sftp->get($remoteFile);
        } catch (\RuntimeException $e) {
            throw $this->transferFailure('readFile', sprintf('Read of %s failed (phpseclib: %s)', $remoteFile, $e->getMessage()), $sftp, $e);
        }
    }

    /**
     * @throws sshmanager_exception
     */
    private function internalDownloadFile(string $remoteFile, string $localFile): void {
        $sftp = $this->getSftpClient('downloadFile');
        log::add(__CLASS__, 'debug', $this->logPrefix('downloadFile') . "Downloading {$remoteFile} to {$localFile}");
        try {
            $sftp->get($remoteFile, $localFile);
        } catch (\RuntimeException $e) {
            throw $this->transferFailure('downloadFile', sprintf('Download of %s to %s failed (phpseclib: %s)', $remoteFile, $localFile, $e->getMessage()), $sftp, $e);
        }
    }

    /**
     * Connexion SFTP de l'hôte ; une exception porte le libellé de l'opération.
     *
     * @throws sshmanager_exception
     */
    private function getSftpClient(string $operation): SFTP {
        try {
            $client = $this->getClient(true);
        } catch (sshmanager_exception $e) {
            throw new ($e::class)($e->getMessage(), $e->getHostId(), $e->getHostName(), $operation, [], $e->getPrevious());
        }
        /** @var SFTP $client */
        return $client;
    }

    /**
     * Échec d'un transfert : fichier absent ou droits insuffisants (demande à revoir), sinon panne ; une connexion
     * coupée ou dans un état inconnu est fermée.
     */
    private function transferFailure(string $operation, string $message, SFTP $sftp, \RuntimeException $previous): sshmanager_exception {
        $exception = $this->loggedException(sshmanager_fileTransferException::class, $previous instanceof FileSystemException ? 'warning' : 'error', $message, $operation, [], $previous);
        if (!($previous instanceof FileSystemException) || !$sftp->isConnected()) {
            self::disconnectClient((int) $this->getId(), true, true);
        } else {
            self::logSshDebug($sftp, $this->logPrefix($operation), true);
        }
        return $exception;
    }

    public function preInsert(): void {
        if ($this->getConfiguration(self::CONFIG_AUTH_METHOD) == '') {
            $this->setConfiguration(self::CONFIG_AUTH_METHOD, self::DEFAULT_AUTH_METHOD);
        }
        if ($this->getConfiguration(self::CONFIG_STOP_ON_TIMEOUT) == '') {
            $this->setConfiguration(self::CONFIG_STOP_ON_TIMEOUT, '0');
        }
    }

    public function postSave(): void {
        $refresh = $this->getCmd(null, 'refresh');
        if (!is_object($refresh)) {
            $refresh = new sshmanagerCmd();
            $refresh->setLogicalId('refresh');
            $refresh->setIsVisible(1);
            $refresh->setName(__('Rafraichir', __FILE__));
            $refresh->setConfiguration('cmdType', 'refreshAll');
            $refresh->setType('action');
            $refresh->setSubType('other');
            $refresh->setEqLogic_id($this->getId());
            $refresh->save();
        }

        if (trim($this->getConfiguration('autorefresh')) != '') {
            log::add(__CLASS__, 'debug', '[' . $this->getName() . '] Auto-refresh cron: ' . $this->getConfiguration('autorefresh'));

            $cron = cron::byClassAndFunction(__CLASS__, 'cronEqLogic', ['SSHManager_Id' => (int) $this->getId()]);
            if (!is_object($cron)) {
                $cron = new cron();
                $cron->setClass(__CLASS__);
                $cron->setFunction('cronEqLogic');
                $cron->setOption(['SSHManager_Id' => (int) $this->getId()]);
                $cron->setDeamon(0);
            }
            if ($this->getIsEnable()) {
                $cron->setEnable(1);
            } else {
                $cron->setEnable(0);
            }

            $_cronPattern = $this->getConfiguration('autorefresh');
            $cron->setSchedule($_cronPattern);

            if ($_cronPattern == '* * * * *') {
                $cron->setTimeout(1);
                log::add(__CLASS__, 'debug', '[' . $this->getName() . '] Auto-refresh cron timeout: 1 min');
            } else {
                $_ExpMatch = [];
                $_ExpResult = preg_match('/^([0-9,]+|\*)\/([0-9]+)/', $_cronPattern, $_ExpMatch);
                if ($_ExpResult === 1) {
                    $cron->setTimeout((int) $_ExpMatch[2]);
                    log::add(__CLASS__, 'debug', '[' . $this->getName() . '] Auto-refresh cron timeout: ' . $_ExpMatch[2] . ' min');
                } else {
                    $cron->setTimeout(15);
                    log::add(__CLASS__, 'debug', '[' . $this->getName() . '] Auto-refresh cron timeout: 15 min (default)');
                }
            }
            $cron->save();
        } else {
            $cron = cron::byClassAndFunction(__CLASS__, 'cronEqLogic', ['SSHManager_Id' => (int) $this->getId()]);
            if (is_object($cron)) {
                $cron->remove();
                log::add(__CLASS__, 'debug', '[' . $this->getName() . '] Auto-refresh cron removed');
            }
        }

        // Rafraîchissement à la sauvegarde : en arrière-plan (tâche cron unique), pour que
        // la sauvegarde n'attende pas la connexion à l'hôte (jusqu'à 10 s s'il est injoignable, plus le temps des commandes).
        if ($this->getIsEnable() == 1 && config::byKey('refreshOnSave', 'sshmanager', '1') == '1') {
            if ($this->autoRefreshCmds() === []) {
                log::add(__CLASS__, 'debug', $this->logPrefix('RefreshOnSave') . 'No command to refresh');
            } else {
                utils::executeAsync(__CLASS__, 'refreshAfterSave', ['SSHManager_Id' => (int) $this->getId()]);
                log::add(__CLASS__, 'debug', $this->logPrefix('RefreshOnSave') . 'Refresh after save started in the background');
            }
        }
    }

    /**
     * Commandes info en rafraîchissement automatique.
     *
     * @return sshmanagerCmd[]
     */
    private function autoRefreshCmds(): array {
        $cmds = [];
        foreach ($this->getCmd('info') as $cmd) {
            /** @var sshmanagerCmd $cmd */
            if ($cmd->getConfiguration('autorefresh', 1) == 1) {
                $cmds[] = $cmd;
            }
        }
        return $cmds;
    }

    /**
     * Rafraîchit les commandes info en rafraîchissement automatique.
     *
     * @return array<string|int, sshmanager_commandResult|sshmanager_exception> commandes non mises à jour (voir refreshInfoCmds)
     */
    public function refreshAllInfo(): array {
        $cmds = $this->autoRefreshCmds();
        if ($cmds === []) {
            log::add(__CLASS__, 'debug', $this->logPrefix('RefreshAllInfo') . 'No command to refresh');
            return [];
        }
        return $this->refreshInfoCmds($cmds);
    }

    /**
     * Rafraîchit des commandes info de l'hôte en un seul lot, puis ferme la connexion. Une valeur n'est publiée
     * que si sa commande se termine avec le code de retour 0 ; un échec est journalisé, pas levé : il est rendu à
     * l'appelant, qui le signale s'il s'agit d'une action (commande Refresh, Rafraichir).
     *
     * @param sshmanagerCmd[] $cmds
     * @return array<string|int, sshmanager_commandResult|sshmanager_exception> commandes non mises à jour, par nom :
     *   leur résultat, ou l'exception qui a empêché de les exécuter (déjà journalisée)
     */
    public function refreshInfoCmds(array $cmds): array {
        /** @var array<string|int, sshmanagerCmd> $cmdsByName */
        $cmdsByName = [];
        $commands = [];
        $failures = [];
        foreach ($cmds as $cmd) {
            if ($cmd->getType() != 'info' || trim((string) $cmd->getConfiguration('ssh-command')) === '') {
                log::add(__CLASS__, 'warning', $this->logPrefix($cmd->getName()) . 'Cannot refresh: command is not of type info or has no SSH command');
                $failures[$cmd->getName()] = new sshmanager_commandResult($cmd->getName(), sshmanager_commandStatus::Rejected, '', '', null, 0.0);
                continue;
            }
            $cmdsByName[$cmd->getName()] = $cmd;
            $commands[$cmd->getName()] = $cmd->getConfiguration('ssh-command');
        }

        $exception = null;
        try {
            $results = $this->internalExecuteCmds($commands, null, true);
        } catch (sshmanager_exception $e) {
            // Déjà journalisée ; les commandes déjà exécutées sont publiées.
            $results = $e->getResults();
            $exception = $e;
        } finally {
            $this->internalCloseConnection();
        }

        foreach ($cmdsByName as $name => $cmd) {
            if (isset($results[$name])) {
                if (!$cmd->publishResult($results[$name])) {
                    $failures[$name] = $results[$name];
                }
            } elseif ($exception !== null) {
                $failures[$name] = $exception;
            }
        }
        return $failures;
    }

    /**
     * @param array{cmd_id: int} $_options options du cron, posées par sshmanagerCmd::postSave()
     */
    public static function cronCmd(mixed $_options): void {
        $cmd = cmd::byId($_options['cmd_id']);
        if (is_object($cmd)) {
            try {
                if ($cmd instanceof sshmanagerCmd && $cmd->isRefresh()) {
                    // Rafraîchissement programmé : comme l'auto-rafraîchissement de l'équipement, un échec reste
                    // l'avertissement déjà journalisé (pas de message Jeedom à chaque passage).
                    $cmd->runRefresh();
                } else {
                    $cmd->execute();
                }
            } catch (sshmanager_exception) {
                // Déjà journalisée là où elle a été levée.
            } catch (\Throwable $exc) {
                log::add(__CLASS__, 'error', $cmd->getHumanName() . ' Scheduled run failed (error: ' . sshmanager::maskSecrets($exc->getMessage()) . ')');
                log::add(__CLASS__, 'debug', $cmd->getHumanName() . ' Original exception: ' . $exc::class);
            }
        }
    }

    /**
     * @param array{SSHManager_Id: int} $_options options du cron, posées par sshmanager::postSave()
     */
    public static function cronEqLogic(mixed $_options): void {
        $eqLogic = eqLogic::byId($_options['SSHManager_Id']);
        if (is_object($eqLogic)) {
            try {
                /** @var sshmanager $eqLogic */
                $eqLogic->refreshAllInfo();
            } catch (sshmanager_exception) {
                // Déjà journalisée là où elle a été levée.
            } catch (\Throwable $exc) {
                log::add(__CLASS__, 'error', '[' . $eqLogic->getName() . '] Auto-refresh failed (error: ' . sshmanager::maskSecrets($exc->getMessage()) . ')');
                log::add(__CLASS__, 'debug', '[' . $eqLogic->getName() . '] Original exception: ' . $exc::class);
            }
        }
    }

    /**
     * Rafraîchissement lancé en arrière-plan par la sauvegarde. Fonction distincte de cronEqLogic : le Core retrouve une
     * tâche par sa fonction et ses options, et supprime celle-ci à la fin.
     *
     * @param array{SSHManager_Id: int} $_options options de la tâche, posées par sshmanager::postSave()
     */
    public static function refreshAfterSave(mixed $_options): void {
        self::cronEqLogic($_options);
    }

    public function preRemove(): void {
        // Close SSH and SFTP connections before removing the equipment
        $this->internalCloseConnection();
        config::remove('hostKey::' . $this->getId(), __CLASS__);

        // Remove cron jobs
        $cron = cron::byClassAndFunction(__CLASS__, 'cronEqLogic', ['SSHManager_Id' => (int) $this->getId()]);
        if (is_object($cron)) {
            $cron->remove();
        }
    }
}

/*
 * Classes des méthodes publiques (exceptions, résultat d'une commande), utilisées aussi par les plugins clients.
 * Le chargeur de Jeedom trouve toute classe sshmanager_<Nom> par ce fichier principal.
 */

/**
 * Échec d'une opération de SSH Manager, levé vers les plugins clients.
 * Le message est en anglais (diagnostic, jamais traduit : le plugin client affiche son propre texte).
 */
abstract class sshmanager_exception extends RuntimeException {
    private ?int $hostId;
    private string $hostName;
    private string|int $label;
    /** @var array<string|int, sshmanager_commandResult> */
    private array $results;

    /**
     * @param array<string|int, sshmanager_commandResult> $results résultats déjà obtenus du lot en cours
     */
    public function __construct(
        string $message,
        ?int $hostId = null,
        string $hostName = '',
        string|int $label = '',
        array $results = [],
        ?Throwable $previous = null
    ) {
        parent::__construct($message, 0, $previous);
        $this->hostId = $hostId;
        $this->hostName = $hostName;
        $this->label = $label;
        $this->results = $results;
    }

    /**
     * ID de l'hôte SSH Manager, ou null si l'hôte demandé n'existe pas.
     */
    public function getHostId(): ?int {
        return $this->hostId;
    }

    public function getHostName(): string {
        return $this->hostName;
    }

    /**
     * Libellé de la commande ou de l'opération en cours.
     */
    public function getLabel(): string|int {
        return $this->label;
    }

    /**
     * Résultats déjà obtenus du lot en cours (executeCmds) ; vide hors d'un lot.
     *
     * @return array<string|int, sshmanager_commandResult>
     */
    public function getResults(): array {
        return $this->results;
    }
}

/**
 * Hôte introuvable ou d'un autre type, adresse, identifiant ou secret manquant, méthode d'authentification
 * non prise en charge.
 */
final class sshmanager_configurationException extends sshmanager_exception {
}

/**
 * Hôte injoignable, connexion refusée, délai de connexion dépassé, pas un serveur SSH, aucun algorithme commun,
 * reconnexion impossible.
 */
class sshmanager_connectionException extends sshmanager_exception {
}

/**
 * Clé du serveur différente de celle enregistrée pour l'hôte.
 */
final class sshmanager_hostKeyException extends sshmanager_connectionException {
}

/**
 * Identifiants refusés, clé illisible ou d'un format non pris en charge, phrase de passe absente ou fausse.
 */
final class sshmanager_authenticationException extends sshmanager_exception {
}

/**
 * Fichier local ou distant absent, droits insuffisants, transfert interrompu, délai dépassé ou connexion perdue
 * pendant un transfert.
 */
final class sshmanager_fileTransferException extends sshmanager_exception {
}

/**
 * État d'une commande d'un lot (executeCmds).
 */
enum sshmanager_commandStatus: string {
    /** La commande s'est terminée ; son code de retour est dans exitStatus. */
    case Completed = 'completed';
    /** Le délai de la commande a été dépassé ; output contient la sortie reçue jusque-là. */
    case TimedOut = 'timedOut';
    /** La connexion a été perdue pendant la commande. */
    case ConnectionLost = 'connectionLost';
    /** La commande n'a pas été exécutée : vide, pas une chaîne, ou #password# sur un hôte sans mot de passe. */
    case Rejected = 'rejected';
}

/**
 * Résultat d'une commande d'un lot (executeCmds), en lecture seule.
 */
final readonly class sshmanager_commandResult {
    /**
     * @param string|int $label clé de la commande dans le lot
     * @param string $output sortie standard, telle quelle, sans le retour à la ligne final
     * @param string $errorOutput sortie d'erreur
     * @param ?int $exitStatus code de retour ; null si la commande ne s'est pas terminée ou si le serveur ne l'a pas transmis
     * @param float $duration durée en secondes
     * @param bool $stopped délai dépassé et ordre d'arrêt (TERM) envoyé à la commande ; sinon, elle continue sur l'hôte
     */
    public function __construct(
        public string|int $label,
        public sshmanager_commandStatus $status,
        public string $output,
        public string $errorOutput,
        public ?int $exitStatus,
        public float $duration,
        public bool $stopped = false
    ) {
    }

    /**
     * Commande terminée avec le code de retour 0.
     */
    public function isSuccess(): bool {
        return $this->status === sshmanager_commandStatus::Completed && $this->exitStatus === 0;
    }
}

/**
 * Connexion SSH de SSH Manager : celle de phpseclib, plus l'envoi d'un signal à la commande en cours (requête
 * « signal », RFC 4254 § 6.9), que phpseclib ne propose pas. Le serveur l'applique à tout le groupe de processus de
 * la commande (vérifié avec OpenSSH 8.2 de Synology, 9.2 et 10.0) ; un serveur qui ne la connaît pas l'ignore.
 * À retirer si phpseclib ajoute cette méthode.
 */
class sshmanager_sshClient extends SSH2 {
    /**
     * Envoie un signal (nom sans « SIG » : TERM…) à la commande lancée par exec(), si son canal est encore ouvert ;
     * le serveur ne répond pas à cette requête.
     *
     * @return bool false si aucune commande n'a de canal ouvert
     */
    public function sendSignal(string $signal): bool {
        if (!$this->isConnected() || !isset($this->server_channels[self::CHANNEL_EXEC])) {
            return false;
        }
        // Même forme que la requête « exec » de phpseclib (initExec()) : type, canal du serveur, nom de la
        // requête, réponse demandée (0 : non), valeur.
        $this->send_binary_packet(Strings::packSSH2(
            'CNsCs',
            MessageType::CHANNEL_REQUEST,
            $this->server_channels[self::CHANNEL_EXEC],
            'signal',
            0,
            $signal
        ));
        return true;
    }
}

/**
 * Hôte provisoire (sshmanager::draftHost) : test de connexion avec les valeurs saisies dans la fenêtre
 * « Ajouter / Éditer un hôte ». Il n'a pas d'ID et ne peut pas être enregistré. En édition, la clé du serveur est
 * comparée à celle de l'hôte édité, comme pour un hôte enregistré ; en ajout, seule sa signature est vérifiée. La clé
 * reçue n'est jamais enregistrée.
 */
final class sshmanager_draftHost extends sshmanager {
    /** Hôte édité ; null pour un ajout. */
    protected ?sshmanager $_editedHost = null;

    protected function recordedHostKey(): ?array {
        return $this->_editedHost?->recordedHostKey();
    }

    protected function recordHostKey(string $host, int $port, string $type, string $key, ?array $recorded): void {
    }

    /**
     * Interdit : le Core créerait un vrai hôte avec les valeurs saisies (la table d'un équipement est toujours eqLogic).
     */
    public function save($_direct = false) {
        throw new LogicException('A draft host cannot be saved');
    }
}

class sshmanagerCmd extends cmd {
    public function dontRemoveCmd() {
        return ($this->getLogicalId() == 'refresh');
    }

    /**
     * Rafraîchit la valeur de cette commande info (voir sshmanager::refreshInfoCmds).
     *
     * @return array<string|int, sshmanager_commandResult|sshmanager_exception> vide si la valeur a été mise à jour
     */
    public function refreshInfo(): array {
        /** @var sshmanager $eqLogic */
        $eqLogic = $this->getEqLogic();
        return $eqLogic->refreshInfoCmds([$this]);
    }

    /**
     * Commande de rafraîchissement : « Rafraichir » de l'équipement (toutes les commandes info) ou commande Refresh
     * (une commande info cible).
     */
    public function isRefresh(): bool {
        return $this->getLogicalId() == 'refresh' || $this->getConfiguration('cmdType') == 'refresh';
    }

    /**
     * Publie la sortie d'une commande info si elle s'est terminée avec le code de retour 0 ; sinon, la valeur
     * n'est pas mise à jour et l'échec est journalisé.
     *
     * @return bool true si la valeur a été mise à jour
     */
    public function publishResult(sshmanager_commandResult $result): bool {
        if ($result->isSuccess()) {
            $this->getEqLogic()->checkAndUpdateCmd($this, trim($result->output));
            return true;
        }
        if ($result->status === sshmanager_commandStatus::Completed) {
            log::add('sshmanager', 'warning', $this->logPrefix() . self::exitDescription($result) . ', value not updated');
        } else {
            // Délai dépassé, connexion perdue ou rejet : la cause est déjà journalisée par le lot.
            log::add('sshmanager', 'warning', $this->logPrefix() . 'Value not updated (' . $result->status->value . ')');
        }
        return false;
    }

    /**
     * Rafraîchissement (« Rafraichir » : toutes les commandes info ; commande Refresh : sa commande cible), sans
     * lever d'exception : chaque échec est déjà journalisé en warning.
     *
     * @return string|null message traduit pour l'interface si une valeur n'a pas pu être mise à jour, sinon null
     */
    public function runRefresh(): ?string {
        if ($this->getLogicalId() == 'refresh') {
            /** @var sshmanager $eqLogic */
            $eqLogic = $this->getEqLogic();
            $failures = $eqLogic->refreshAllInfo();
            if ($failures === []) {
                return null;
            }
            $details = [];
            foreach ($failures as $name => $failure) {
                $details[] = $name . ' — ' . self::refreshFailureMessage($failure);
            }
            return sprintf(__('Commandes non mises à jour : %s', __FILE__), implode(' ; ', $details));
        }

        // Commande Refresh : rafraîchit sa commande cible, sans exécuter de commande SSH elle-même.
        $cmd = $this->getConfiguration('cmdToRefresh') != '' ? cmd::byId($this->getConfiguration('cmdToRefresh')) : null;
        if (!($cmd instanceof sshmanagerCmd)) {
            log::add('sshmanager', 'warning', $this->logPrefix() . 'Refresh target command missing');
            return __('Commande à rafraîchir introuvable', __FILE__);
        }
        log::add('sshmanager', 'info', '[' . $this->getEqLogic()->getName() . '][' . $cmd->getName() . '] Refreshing command');
        $failures = $cmd->refreshInfo();
        if ($failures === []) {
            return null;
        }
        return sprintf(__('Commande %s non mise à jour. %s', __FILE__), $cmd->getName(), self::refreshFailureMessage(reset($failures)));
    }

    /**
     * Message traduit d'une commande info non mise à jour par un rafraîchissement, pour l'interface.
     */
    private static function refreshFailureMessage(sshmanager_commandResult|sshmanager_exception $failure): string {
        return $failure instanceof sshmanager_commandResult ? self::failureMessage($failure) : self::exceptionMessage($failure);
    }

    /**
     * Message traduit d'une exception de SSH Manager (déjà journalisée), pour l'interface, avec son message en détail.
     */
    private static function exceptionMessage(sshmanager_exception $e): string {
        if ($e instanceof sshmanager_hostKeyException) {
            return sprintf(__("Connexion refusée : clé du serveur SSH refusée. Si l'équipement distant a été réinstallé, oubliez sa clé dans « Clés des serveurs », sur la page du plugin (%s)", __FILE__), $e->getMessage());
        }
        return sprintf(__('Exécution de la commande SSH impossible (%s)', __FILE__), $e->getMessage());
    }

    private function logPrefix(): string {
        return '[' . $this->getEqLogic()->getName() . '][' . $this->getName() . '] ';
    }

    /**
     * Fin d'une commande terminée avec un code de retour non nul ou sans code de retour, pour le journal.
     */
    private static function exitDescription(sshmanager_commandResult $result): string {
        $description = $result->exitStatus === null ? 'Command ended without exit code' : sprintf('Command exited with code %d', $result->exitStatus);
        $stderr = self::stderrExcerpt($result);
        return $stderr === '' ? $description : $description . ' (stderr: ' . $stderr . ')';
    }

    /**
     * Début de la sortie d'erreur, sur une ligne.
     */
    private static function stderrExcerpt(sshmanager_commandResult $result): string {
        return mb_substr(str_replace(["\r\n", "\r", "\n"], ' ', trim($result->errorOutput)), 0, 200);
    }

    /**
     * Message traduit d'une commande qui ne s'est pas terminée avec le code de retour 0, pour l'interface.
     */
    private static function failureMessage(sshmanager_commandResult $result): string {
        $stderr = self::stderrExcerpt($result);
        switch ($result->status) {
            case sshmanager_commandStatus::TimedOut:
                return $result->stopped
                    ? __('Timeout dépassé : la commande SSH a été arrêtée', __FILE__)
                    : __("Timeout dépassé : la commande SSH continue sur l'équipement distant", __FILE__);
            case sshmanager_commandStatus::ConnectionLost:
                return __('La commande SSH a échoué : connexion perdue', __FILE__);
            case sshmanager_commandStatus::Rejected:
                return __('La commande SSH a été refusée, sans être lancée (voir le log du plugin)', __FILE__);
        }
        if ($result->exitStatus === null) {
            return $stderr === ''
                ? __('La commande SSH a échoué : terminée sans code de retour', __FILE__)
                : sprintf(__("La commande SSH a échoué : terminée sans code de retour (sortie d'erreur : %s)", __FILE__), $stderr);
        }
        return $stderr === ''
            ? sprintf(__('La commande SSH a échoué : code de retour %d', __FILE__), $result->exitStatus)
            : sprintf(__("La commande SSH a échoué : code de retour %d (sortie d'erreur : %s)", __FILE__), $result->exitStatus, $stderr);
    }

    public function postSave(): void {
        if ($this->getConfiguration('cmdType') == 'refresh') {
            if (trim($this->getConfiguration('cmdCronRefresh')) != '') {
                log::add($this->getEqLogic()::class, 'debug', '[' . $this->getEqLogic()->getName() . '][' . $this->getName() . '] Command cron: ' . $this->getConfiguration('cmdCronRefresh'));
                
                $cron = cron::byClassAndFunction($this->getEqLogic()::class, 'cronCmd', ['cmd_id' => (int) $this->getId()]);
                if (!is_object($cron)) {
                    $cron = new cron();
                    $cron->setClass($this->getEqLogic()::class);
                    $cron->setFunction('cronCmd');
                    $cron->setOption(['cmd_id' => (int) $this->getId()]);
                    $cron->setDeamon(0);
                }
                if ($this->getEqLogic()->getIsEnable()) {
                    $cron->setEnable(1);
                } else {
                    $cron->setEnable(0);
                }
    
                $_cronPattern = $this->getConfiguration('cmdCronRefresh');
                $cron->setSchedule($_cronPattern);
    
                if ($_cronPattern == '* * * * *') {
                    $cron->setTimeout(1);
                    log::add($this->getEqLogic()::class, 'debug', '[' . $this->getEqLogic()->getName() . '][' . $this->getName() . '] Command cron timeout: 1 min');
                } else {
                    $_ExpMatch = [];
                    $_ExpResult = preg_match('/^([0-9,]+|\*)\/([0-9]+)/', $_cronPattern, $_ExpMatch);
                    if ($_ExpResult === 1) {
                        $cron->setTimeout((int) $_ExpMatch[2]);
                        log::add($this->getEqLogic()::class, 'debug', '[' . $this->getEqLogic()->getName() . '][' . $this->getName() . '] Command cron timeout: ' . $_ExpMatch[2] . ' min');
                    } else {
                        $cron->setTimeout(15);
                        log::add($this->getEqLogic()::class, 'debug', '[' . $this->getEqLogic()->getName() . '][' . $this->getName() . '] Command cron timeout: 15 min (default)');
                    }
                }
                $cron->save();
            } else {
                $cron = cron::byClassAndFunction($this->getEqLogic()::class, 'cronCmd', ['cmd_id' => (int) $this->getId()]);
                if (is_object($cron)) {
                    $cron->remove();
                    log::add($this->getEqLogic()::class, 'debug', '[' . $this->getEqLogic()->getName() . '][' . $this->getName() . '] Command cron removed');
                }
            }
        } else {
            $cron = cron::byClassAndFunction($this->getEqLogic()::class, 'cronCmd', ['cmd_id' => (int) $this->getId()]);
            if (is_object($cron)) {
                $cron->remove();
                log::add($this->getEqLogic()::class, 'debug', '[' . $this->getEqLogic()->getName() . '][' . $this->getName() . '] Command cron removed: command is no longer of type Refresh');
            }
        }
        
        
    }

    public function preRemove(): void {
        $cron = cron::byClassAndFunction($this->getEqLogic()::class, 'cronCmd', ['cmd_id' => (int) $this->getId()]);
        if (is_object($cron)) {
            $cron->remove();
            log::add($this->getEqLogic()::class, 'debug', '[' . $this->getEqLogic()->getName() . '][' . $this->getName() . '] Command cron removed with the command');
        }
    }

    public function execute($_options = null) {
        // Rafraîchissement : une action, signalée en erreur si une valeur n'a pas pu être mise à jour, comme toute
        // commande action qui échoue.
        if ($this->isRefresh()) {
            $failure = $this->runRefresh();
            if ($failure !== null) {
                throw new Exception($failure);
            }
            return true;
        }

        // Commande SSH : construite et exécutée par l'équipement (valeurs de l'action et mots-clés de l'hôte).
        /** @var sshmanager $eqLogic */
        $eqLogic = $this->getEqLogic();
        try {
            $result = $eqLogic->executePluginCmd($this, is_array($_options) ? $_options : []);
        } catch (sshmanager_exception $e) {
            // Déjà journalisée ; message traduit pour l'interface.
            throw new Exception(self::exceptionMessage($e), 0, $e);
        }
        if (!$result->isSuccess()) {
            if ($result->status === sshmanager_commandStatus::Completed) {
                // Délai dépassé, connexion perdue ou rejet : déjà journalisés par le lot.
                log::add('sshmanager', 'warning', $this->logPrefix() . self::exitDescription($result));
            }
            throw new Exception(self::failureMessage($result));
        }
        if ($this->getType() == 'info') {
            return trim($result->output);
        }
        return true;
    }
}
