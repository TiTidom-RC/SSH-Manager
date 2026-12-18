<?php

/*
 * Prépare les tests : arborescence temporaire de type Jeedom, puis chargement de la vraie classe du plugin.
 *
 * sshmanager.class.php charge le Core par un chemin relatif à son propre emplacement
 * (__DIR__ . '/../../../../core/php/core.inc.php') : le plugin est donc copié dans
 * <racine>/plugins/sshmanager/, à côté d'un faux <racine>/core/php/core.inc.php qui charge le faux Core.
 * vendor/ est un lien vers celui du dépôt (son chargeur ne dépend pas de son emplacement).
 * Rien n'est écrit dans le dépôt.
 */

$repository = dirname(__DIR__);
$root = sys_get_temp_dir() . '/sshmanager-tests';
$plugin = $root . '/plugins/sshmanager';

sshmanagerTestsRemoveTree($root);
mkdir($root . '/core/php', 0777, true);
mkdir($plugin, 0777, true);
foreach (['core', 'data', 'plugin_info'] as $directory) {
    sshmanagerTestsCopyTree($repository . '/' . $directory, $plugin . '/' . $directory);
}
if (!symlink($repository . '/vendor', $plugin . '/vendor')) {
    throw new RuntimeException('Lien vers vendor/ impossible : ' . $plugin . '/vendor');
}
file_put_contents(
    $root . '/core/php/core.inc.php',
    "<?php\n// Faux Core des tests (tests/bootstrap.php)\nrequire_once " . var_export(__DIR__ . '/Support/JeedomCore.php', true) . ";\n"
);

require_once $plugin . '/core/class/sshmanager.class.php';
JeedomCoreFake::$root = $root;
require_once __DIR__ . '/Support/SshTestEnv.php';
require_once __DIR__ . '/Support/HostFactory.php';
require_once __DIR__ . '/Support/SshManagerTestCase.php';

/**
 * Supprime l'arborescence de test. Un lien symbolique est supprimé sans être suivi : le vendor/ du dépôt
 * n'est jamais touché.
 */
function sshmanagerTestsRemoveTree(string $path): void {
    if (strpos($path, sys_get_temp_dir() . '/') !== 0) {
        throw new RuntimeException('Suppression refusée hors du dossier temporaire : ' . $path);
    }
    if (is_link($path) || is_file($path)) {
        unlink($path);
        return;
    }
    if (!is_dir($path)) {
        return;
    }
    foreach (scandir($path) as $entry) {
        if ($entry !== '.' && $entry !== '..') {
            sshmanagerTestsRemoveTree($path . '/' . $entry);
        }
    }
    rmdir($path);
}

/**
 * Copie récursive d'un dossier du dépôt.
 */
function sshmanagerTestsCopyTree(string $source, string $destination): void {
    if (!is_dir($source)) {
        return;
    }
    mkdir($destination, 0777, true);
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($items as $item) {
        $target = $destination . '/' . substr($item->getPathname(), strlen($source) + 1);
        if ($item->isDir()) {
            mkdir($target, 0777, true);
        } else {
            copy($item->getPathname(), $target);
        }
    }
}
