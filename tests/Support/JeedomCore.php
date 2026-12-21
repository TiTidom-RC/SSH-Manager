<?php

/*
 * Faux Core Jeedom des tests : uniquement ce qu'utilise SSH Manager, en mémoire, sans base de données.
 * Chargé par le faux core/php/core.inc.php de l'arborescence de test (tests/bootstrap.php).
 * Chaque méthode imite celle du vrai Core citée en commentaire (dépôt jeedom/core, core/class/).
 */

/**
 * Registres partagés du faux Core, remis à zéro avant chaque test.
 */
final class JeedomCoreFake {
    /** Racine de l'arborescence de test de type Jeedom (tests/bootstrap.php). */
    public static string $root = '';
    /** @var array<int, eqLogic> */
    public static array $eqLogics = [];
    /** @var array<int, cmd> */
    public static array $cmds = [];
    /** @var array<string, cron> */
    public static array $crons = [];
    /** @var array<string, array<string, mixed>> */
    public static array $config = [];
    /** @var list<array{log: string, level: string, message: string}> */
    public static array $logs = [];
    /**
     * Résultats de getUsedBy() du Core, par type d'objet (eqLogic, cmd) et par ID, hors réponses des plugins : un
     * tableau par type d'objet trouvé (eqLogic, cmd, scenario, object, interactDef, view, plan, plan3d), ou une
     * exception que getUsedBy() lèvera.
     *
     * @var array<string, array<int, array<string, array<object>>|\Throwable>>
     */
    public static array $usedBy = [];
    /** @var list<array{class: string, method: string, options: mixed}> appels de utils::executeAsync() */
    public static array $asyncCalls = [];
    public static int $nextEqLogicId = 1;
    public static int $nextCmdId = 1;

    public static function reset(): void {
        self::$eqLogics = [];
        self::$cmds = [];
        self::$crons = [];
        self::$config = [];
        self::$logs = [];
        self::$usedBy = [];
        self::$asyncCalls = [];
        self::$nextEqLogicId = 1;
        self::$nextCmdId = 1;
        update::reset();
    }

    /**
     * getUsedBy() des équipements et des commandes : résultats enregistrés pour l'objet, plus la réponse de
     * customUsedBy() de SSH Manager, seul plugin chargé (le vrai Core interroge tous les plugins actifs).
     *
     * @return array<string, mixed>
     */
    public static function usedBy(string $type, int $id): array {
        $usedBy = self::$usedBy[$type][$id] ?? [];
        if ($usedBy instanceof \Throwable) {
            throw $usedBy;
        }
        $usedBy['plugin'] = [];
        if (method_exists('sshmanager', 'customUsedBy')) {
            $usedBy['plugin']['sshmanager'] = sshmanager::customUsedBy($type, $id);
        }
        return $usedBy;
    }
}

/**
 * Chargement des classes de plugin, comme jeedomAutoload (core/php/core.inc.php) : une classe sans espace de noms
 * `<plugin>_<Nom>` (Real et Cmd retirés pour trouver le plugin) est cherchée dans
 * plugins/<plugin>/core/class/<classe>.class.php, sinon dans le fichier principal du plugin.
 * Le contrôle « plugin actif » du Core n'est pas reproduit.
 */
spl_autoload_register(static function (string $_classname): void {
    if (JeedomCoreFake::$root === '' || strpos($_classname, '\\') !== false || strpos($_classname, '/') !== false) {
        return;
    }
    $plugin = explode('_', str_replace(['Real', 'Cmd'], '', $_classname))[0];
    $directory = JeedomCoreFake::$root . '/plugins/' . $plugin . '/core/class/';
    $file = is_file($directory . $_classname . '.class.php') ? $directory . $_classname . '.class.php' : $directory . $plugin . '.class.php';
    if (is_file($file)) {
        require_once $file;
    }
});

/**
 * Traduction : le texte est rendu tel quel (core/php/utils.inc.php, __()).
 */
function __($_content, $_name = '') {
    return $_content;
}

class utils {
    /**
     * utils::executeAsync : le vrai Core lance une tâche cron unique en arrière-plan ; ici, l'appel est seulement
     * enregistré (JeedomCoreFake::$asyncCalls), rien n'est exécuté.
     */
    public static function executeAsync($class, $method, $options = null, $datetime = 'now') {
        if (!method_exists($class, $method)) {
            throw new InvalidArgumentException("Method provided for executeAsync does not exist: {$class}::{$method}");
        }
        JeedomCoreFake::$asyncCalls[] = ['class' => $class, 'method' => $method, 'options' => $options];
    }

    /**
     * utils::getJsonAttr : valeur par défaut si la clé est absente ou vide ('').
     */
    public static function getJsonAttr(&$_attr, $_key = '', $_default = '') {
        if (!is_array($_attr)) {
            $_attr = [];
        }
        if ($_key === '') {
            return $_attr;
        }
        if (is_array($_key)) {
            $return = [];
            foreach ($_key as $key) {
                $return[$key] = (isset($_attr[$key]) && $_attr[$key] !== '') ? $_attr[$key] : $_default;
            }
            return $return;
        }
        return (isset($_attr[$_key]) && $_attr[$_key] !== '') ? $_attr[$_key] : $_default;
    }

    /**
     * utils::setJsonAttr : une valeur null retire la clé, un tableau de clés est fusionné.
     */
    public static function setJsonAttr($_attr, $_key, $_value = null) {
        if (!is_array($_attr)) {
            $_attr = [];
        }
        if ($_value === null && !is_array($_key)) {
            unset($_attr[$_key]);
        } elseif (is_array($_key)) {
            $_attr = array_merge($_attr, $_key);
        } else {
            $_attr[$_key] = $_value;
        }
        return $_attr;
    }

    /**
     * utils::encrypt / utils::decrypt : le chiffrement de la configuration relève du Core, pas de SSH Manager.
     * Ici, aucune transformation.
     */
    public static function encrypt($plaintext, $password = null) {
        return $plaintext;
    }

    public static function decrypt($ciphertext, $password = null) {
        return $ciphertext;
    }
}

class log {
    /**
     * log::add : la ligne est gardée en mémoire pour les tests (niveau et message).
     */
    public static function add(string $_log, string $_type, string $_message, string $_logicalId = ''): void {
        JeedomCoreFake::$logs[] = ['log' => $_log, 'level' => $_type, 'message' => $_message];
    }
}

class config {
    /**
     * config::byKey : valeur par défaut si la clé est absente ou vide.
     */
    public static function byKey($_key, $_plugin = 'core', $_default = '', $_forceFresh = false) {
        $value = JeedomCoreFake::$config[$_plugin][$_key] ?? '';
        return $value === '' ? $_default : $value;
    }

    public static function save($_key, $_value, $_plugin = 'core'): void {
        JeedomCoreFake::$config[$_plugin][$_key] = $_value;
    }

    public static function remove(string $_key, string $_plugin = 'core'): bool {
        unset(JeedomCoreFake::$config[$_plugin][$_key]);
        return true;
    }
}

class eqLogic {
    protected $id = '';
    protected $name = '';
    protected $logicalId = '';
    protected $eqType_name = '';
    protected $isEnable = 0;
    protected $isVisible = 0;
    protected $object_id = null;
    protected $configuration = [];

    /**
     * eqLogic::byId : équipement du registre, ou null.
     */
    public static function byId($_id) {
        return JeedomCoreFake::$eqLogics[(int) $_id] ?? null;
    }

    /**
     * eqLogic::byType : équipements d'un type, éventuellement seulement les actifs.
     */
    public static function byType($_eqType_name, $_onlyEnable = false) {
        $result = [];
        foreach (JeedomCoreFake::$eqLogics as $eqLogic) {
            if ($eqLogic->getEqType_name() === $_eqType_name && (!$_onlyEnable || $eqLogic->getIsEnable() == 1)) {
                $result[] = $eqLogic;
            }
        }
        return $result;
    }

    /**
     * eqLogic::searchConfiguration : équipements dont la configuration, en JSON, contient l'un des textes cherchés
     * (le vrai Core : configuration LIKE '%texte%' OR …).
     */
    public static function searchConfiguration($_configuration, $_eqType_name = null) {
        $result = [];
        foreach (JeedomCoreFake::$eqLogics as $eqLogic) {
            if ($_eqType_name !== null && $eqLogic->getEqType_name() !== $_eqType_name) {
                continue;
            }
            $json = json_encode($eqLogic->getConfiguration(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            foreach ((array) $_configuration as $search) {
                if (str_contains((string) $json, (string) $search)) {
                    $result[] = $eqLogic;
                    break;
                }
            }
        }
        return $result;
    }

    /**
     * eqLogic::getUsedBy : voir JeedomCoreFake::usedBy().
     */
    public function getUsedBy($_array = false) {
        return JeedomCoreFake::usedBy('eqLogic', (int) $this->id);
    }

    /**
     * eqLogic::save : enregistre dans le registre. Les méthodes preSave, postSave… du vrai Core ne sont pas
     * appelées : un test qui en a besoin les appelle lui-même.
     */
    public function save($_direct = false) {
        if ($this->id === '' || $this->id === null) {
            $this->id = JeedomCoreFake::$nextEqLogicId++;
        }
        JeedomCoreFake::$eqLogics[(int) $this->id] = $this;
        return $this;
    }

    public function remove() {
        unset(JeedomCoreFake::$eqLogics[(int) $this->id]);
        return true;
    }

    /**
     * eqLogic::getCmd : commandes de l'équipement, filtrées par type et identifiant logique.
     */
    public function getCmd($_type = null, $_logicalId = null, $_visible = null, $_multiple = false) {
        $result = [];
        foreach (JeedomCoreFake::$cmds as $cmd) {
            if ((int) $cmd->getEqLogic_id() !== (int) $this->id) {
                continue;
            }
            if ($_type !== null && $cmd->getType() !== $_type) {
                continue;
            }
            if ($_logicalId !== null && $cmd->getLogicalId() !== $_logicalId) {
                continue;
            }
            $result[] = $cmd;
        }
        if ($_logicalId !== null && !$_multiple) {
            return $result[0] ?? null;
        }
        return $result;
    }

    /**
     * eqLogic::checkAndUpdateCmd : la valeur est gardée sur la commande (cmd::getLastValue).
     */
    public function checkAndUpdateCmd($_logicalId, $_value, $_updateTime = null) {
        $cmd = is_object($_logicalId) ? $_logicalId : $this->getCmd('info', $_logicalId);
        if (!is_object($cmd)) {
            return false;
        }
        $cmd->setLastValue($_value);
        return true;
    }

    /**
     * eqLogic::getHumanName : « [objet][équipement] », sans objet parent ici.
     */
    public function getHumanName($_tag = false, $_prettify = false) {
        return '[Aucun][' . $this->name . ']';
    }

    public function getId() {
        return $this->id;
    }

    public function setId($_id) {
        $this->id = $_id;
        return $this;
    }

    public function getName() {
        return $this->name;
    }

    public function setName($_name) {
        $this->name = $_name;
        return $this;
    }

    public function getLogicalId() {
        return $this->logicalId;
    }

    public function setLogicalId($_logicalId) {
        $this->logicalId = $_logicalId;
        return $this;
    }

    public function getEqType_name() {
        return $this->eqType_name;
    }

    public function setEqType_name($_eqType_name) {
        $this->eqType_name = $_eqType_name;
        return $this;
    }

    /**
     * eqLogic::getIsEnable : valeur par défaut si vide ou non numérique.
     */
    public function getIsEnable($_default = 0) {
        if ($this->isEnable === '' || !is_numeric($this->isEnable)) {
            return $_default;
        }
        return $this->isEnable;
    }

    public function setIsEnable($_isEnable) {
        $this->isEnable = $_isEnable;
        return $this;
    }

    public function getIsVisible($_default = 0) {
        return $this->isVisible;
    }

    public function setIsVisible($_isVisible) {
        $this->isVisible = $_isVisible;
        return $this;
    }

    public function getObject_id() {
        return $this->object_id;
    }

    public function setObject_id($_object_id = null) {
        $this->object_id = $_object_id;
        return $this;
    }

    /**
     * eqLogic::getConfiguration : utils::getJsonAttr.
     */
    public function getConfiguration($_key = '', $_default = '') {
        return utils::getJsonAttr($this->configuration, $_key, $_default);
    }

    /**
     * eqLogic::setConfiguration : utils::setJsonAttr.
     */
    public function setConfiguration($_key, $_value) {
        $this->configuration = utils::setJsonAttr($this->configuration, $_key, $_value);
        return $this;
    }
}

class cmd {
    protected $id = '';
    protected $name = '';
    protected $logicalId = '';
    protected $eqLogic_id = '';
    protected $type = '';
    protected $subType = '';
    protected $isVisible = 1;
    protected $isHistorized = 0;
    protected $unite = '';
    protected $order = 0;
    protected $value = '';
    protected $configuration = [];
    protected $display = [];
    protected $template = [];
    /** Dernière valeur reçue par checkAndUpdateCmd (propre au faux Core). */
    protected $lastValue = null;

    /**
     * cmd::byId : commande du registre, ou null.
     */
    public static function byId($_id) {
        return JeedomCoreFake::$cmds[(int) $_id] ?? null;
    }

    public function save() {
        if ($this->id === '' || $this->id === null) {
            $this->id = JeedomCoreFake::$nextCmdId++;
        }
        JeedomCoreFake::$cmds[(int) $this->id] = $this;
        return $this;
    }

    public function remove() {
        unset(JeedomCoreFake::$cmds[(int) $this->id]);
        return true;
    }

    /**
     * cmd::getEqLogic : équipement de la commande.
     */
    public function getEqLogic() {
        return eqLogic::byId($this->eqLogic_id);
    }

    /**
     * cmd::getUsedBy : voir JeedomCoreFake::usedBy().
     */
    public function getUsedBy($_array = false) {
        return JeedomCoreFake::usedBy('cmd', (int) $this->id);
    }

    /**
     * cmd::getHumanName : « [objet][équipement][commande] ».
     */
    public function getHumanName($_tag = false, $_prettify = false) {
        $eqLogic = $this->getEqLogic();
        $prefix = is_object($eqLogic) ? $eqLogic->getHumanName($_tag, $_prettify) : '[Aucun][Aucun]';
        return $prefix . '[' . $this->name . ']';
    }

    public function getId() {
        return $this->id;
    }

    public function setId($_id) {
        $this->id = $_id;
        return $this;
    }

    public function getName() {
        return $this->name;
    }

    public function setName($_name) {
        $this->name = $_name;
        return $this;
    }

    public function getLogicalId() {
        return $this->logicalId;
    }

    public function setLogicalId($_logicalId) {
        $this->logicalId = $_logicalId;
        return $this;
    }

    public function getEqLogic_id() {
        return $this->eqLogic_id;
    }

    public function setEqLogic_id($_eqLogic_id) {
        $this->eqLogic_id = $_eqLogic_id;
        return $this;
    }

    public function getType() {
        return $this->type;
    }

    public function setType($_type) {
        $this->type = $_type;
        return $this;
    }

    public function getSubType() {
        return $this->subType;
    }

    public function setSubType($_subType) {
        $this->subType = $_subType;
        return $this;
    }

    public function getIsVisible() {
        return $this->isVisible;
    }

    public function setIsVisible($_isVisible) {
        $this->isVisible = $_isVisible;
        return $this;
    }

    /**
     * cmd::getConfiguration : utils::getJsonAttr.
     */
    public function getConfiguration($_key = '', $_default = '') {
        return utils::getJsonAttr($this->configuration, $_key, $_default);
    }

    /**
     * cmd::setConfiguration : utils::setJsonAttr.
     */
    public function setConfiguration($_key, $_value) {
        $this->configuration = utils::setJsonAttr($this->configuration, $_key, $_value);
        return $this;
    }

    public function getIsHistorized() {
        return $this->isHistorized;
    }

    public function setIsHistorized($_isHistorized) {
        $this->isHistorized = $_isHistorized;
        return $this;
    }

    public function getUnite() {
        return $this->unite;
    }

    public function setUnite($_unite) {
        $this->unite = $_unite;
        return $this;
    }

    public function getOrder() {
        return $this->order;
    }

    public function setOrder($order) {
        $this->order = $order;
        return $this;
    }

    /**
     * cmd::getValue : ID de la commande info liée (commande action).
     */
    public function getValue() {
        return $this->value;
    }

    public function setValue($_value) {
        $this->value = $_value;
        return $this;
    }

    /**
     * cmd::getDisplay : utils::getJsonAttr.
     */
    public function getDisplay($_key = '', $_default = '') {
        return utils::getJsonAttr($this->display, $_key, $_default);
    }

    /**
     * cmd::setDisplay : utils::setJsonAttr.
     */
    public function setDisplay($_key, $_value) {
        $this->display = utils::setJsonAttr($this->display, $_key, $_value);
        return $this;
    }

    /**
     * cmd::getTemplate : utils::getJsonAttr.
     */
    public function getTemplate($_key = '', $_default = '') {
        return utils::getJsonAttr($this->template, $_key, $_default);
    }

    /**
     * cmd::setTemplate : « core:: » ajouté au modèle du dashboard ou du mobile qui n'a pas de préfixe, puis
     * utils::setJsonAttr.
     */
    public function setTemplate($_key, $_value) {
        if (($_key == 'dashboard' || $_key == 'mobile') && strpos($_value, '::') === false) {
            $_value = 'core::' . $_value;
        }
        $this->template = utils::setJsonAttr($this->template, $_key, $_value);
        return $this;
    }

    /**
     * cmd::execCmd d'une commande info : sa dernière valeur (checkAndUpdateCmd), chaîne vide si elle n'en a pas.
     */
    public function execCmd($_options = null, $_sendNodeJsEvent = false, $_quote = false) {
        return $this->lastValue ?? '';
    }

    public function getLastValue() {
        return $this->lastValue;
    }

    public function setLastValue($_value) {
        $this->lastValue = $_value;
        return $this;
    }

    /**
     * cmd::event : nouvelle valeur d'une commande info (les autres types sont ignorés).
     */
    public function event($_value, $_datetime = null, $_loop = 1) {
        if ($this->getType() === 'info') {
            $this->lastValue = $_value;
        }
    }
}

class cron {
    private string $class = '';
    private string $function = '';
    /** @var mixed */
    private $option = '';
    private int $enable = 0;
    private string $schedule = '';
    private int $timeout = 0;
    private int $deamon = 0;

    /**
     * cron::byClassAndFunction : tâche du registre, ou null.
     */
    public static function byClassAndFunction($_class, $_function, $_option = '') {
        return JeedomCoreFake::$crons[self::key($_class, $_function, $_option)] ?? null;
    }

    private static function key($_class, $_function, $_option): string {
        return $_class . '::' . $_function . '::' . json_encode($_option);
    }

    public function save() {
        JeedomCoreFake::$crons[self::key($this->class, $this->function, $this->option)] = $this;
        return $this;
    }

    public function remove() {
        unset(JeedomCoreFake::$crons[self::key($this->class, $this->function, $this->option)]);
        return true;
    }

    public function setClass($_class) {
        $this->class = $_class;
        return $this;
    }

    public function setFunction($_function) {
        $this->function = $_function;
        return $this;
    }

    public function setOption($_option) {
        $this->option = $_option;
        return $this;
    }

    public function setEnable($_enable) {
        $this->enable = (int) $_enable;
        return $this;
    }

    public function getEnable() {
        return $this->enable;
    }

    public function setSchedule($_schedule) {
        $this->schedule = $_schedule;
        return $this;
    }

    public function getSchedule() {
        return $this->schedule;
    }

    public function setTimeout($_timeout) {
        $this->timeout = (int) $_timeout;
        return $this;
    }

    public function getTimeout() {
        return $this->timeout;
    }

    public function setDeamon($_deamon) {
        $this->deamon = (int) $_deamon;
        return $this;
    }
}

class update {
    /**
     * Entrées du centre de mises à jour, par identifiant logique (tests de l'installation d'un plugin par un autre) ;
     * null : chaque plugin a une entrée GitHub de version « tests » (installation de développement).
     *
     * @var array<string, update>|null
     */
    public static ?array $entries = null;
    /** @var (callable(update): void)|null doUpdate() : téléchargement simulé (écrit les fichiers, ou lève une exception) */
    public static $onDoUpdate = null;
    /** @var list<string> identifiants logiques des entrées retirées par deleteObjet() */
    public static array $deleted = [];

    private string $logicalId = '';
    private string $type = '';
    private string $source = 'github';
    /** @var array<string, mixed> */
    private array $configuration = ['version' => 'tests'];

    public static function reset(): void {
        self::$entries = null;
        self::$onDoUpdate = null;
        self::$deleted = [];
    }

    /**
     * update::byLogicalId : l'entrée du plugin, null s'il n'en a pas.
     */
    public static function byLogicalId($_logicalId) {
        if (self::$entries === null) {
            return new self();
        }
        return self::$entries[$_logicalId] ?? null;
    }

    public function getConfiguration($_key = '', $_default = '') {
        return $this->configuration[$_key] ?? $_default;
    }

    public function setConfiguration($_key, $_value) {
        $this->configuration[$_key] = $_value;
        return $this;
    }

    public function getSource() {
        return $this->source;
    }

    public function setSource($_source) {
        $this->source = $_source;
        return $this;
    }

    public function getLogicalId() {
        return $this->logicalId;
    }

    public function setLogicalId($_logicalId) {
        $this->logicalId = $_logicalId;
        return $this;
    }

    public function getType() {
        return $this->type;
    }

    public function setType($_type) {
        $this->type = $_type;
        return $this;
    }

    public function save() {
        if (self::$entries !== null) {
            self::$entries[$this->logicalId] = $this;
        }
        return $this;
    }

    /**
     * update::doUpdate : téléchargement et installation (simulés par $onDoUpdate).
     */
    public function doUpdate() {
        if (self::$onDoUpdate !== null) {
            (self::$onDoUpdate)($this);
        }
    }

    /**
     * update::deleteObjet : entrée et fichiers du plugin retirés.
     */
    public function deleteObjet() {
        self::$deleted[] = $this->logicalId;
        unset(self::$entries[$this->logicalId]);
    }
}

class system {
    public static function getOsVersion() {
        return 'Debian (tests)';
    }
}

/**
 * scenario : seulement l'ID, pour les résultats de getUsedBy().
 */
class scenario {
    protected $id = '';

    public function getId() {
        return $this->id;
    }

    public function setId($_id) {
        $this->id = $_id;
        return $this;
    }
}
