<?php

/*
 * Compléments au faux Core (JeedomCore.php) pour appeler une page ajax du plugin dans un test. Fichier à part, chargé
 * par les seuls tests qui en ont besoin : Monitoring et NUT Free reprennent JeedomCore.php et déclarent leurs propres
 * include_file, isConnect et plugin.
 */

/**
 * Réponse de la page : le vrai Core l'écrit et arrête le script (ajax::success, ajax::error). C'est une Error : la page
 * n'attrape que les Exception.
 */
final class AjaxPageAnswer extends Error {
    public function __construct(public readonly bool $success, public readonly mixed $result) {
        parent::__construct(is_string($result) ? $result : '');
    }
}

class ajax {
    public static function init($_allowGetAction = []) {
    }

    public static function success($_data = '') {
        throw new AjaxPageAnswer(true, $_data);
    }

    public static function error($_data = '', $_errorCode = 0) {
        throw new AjaxPageAnswer(false, $_data);
    }
}

/**
 * plugin::byId : plugin introuvable, l'encart « Références » affiche alors l'équipement sans icône.
 */
class plugin {
    public static function byId($_id) {
        throw new Exception('Plugin introuvable : ' . $_id);
    }
}

function include_file($_folder, $_fn, $_type, $_plugin = '') {
}

function isConnect($_right = '') {
    return true;
}

function init($_name, $_default = '') {
    return $_GET[$_name] ?? $_default;
}

function displayException($e) {
    return $e->getMessage();
}

/**
 * Objet de Jeedom qui utilise un hôte (vue, design, scénario…) : ce que l'encart « Références » en lit.
 */
final class UsedByObjectFake {
    public function __construct(private int $id, private string $name) {
    }

    public function getId() {
        return $this->id;
    }

    public function getName() {
        return $this->name;
    }

    public function getHumanName() {
        return $this->name;
    }

    public function getIsActive() {
        return 1;
    }

    public function getIsEnable() {
        return 1;
    }

    public function getEqType_name() {
        return 'virtual';
    }

    public function getEqLogic() {
        return null;
    }

    public function getLinkToConfiguration() {
        return 'index.php?id=' . $this->id;
    }
}
