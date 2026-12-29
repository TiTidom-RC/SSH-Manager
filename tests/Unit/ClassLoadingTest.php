<?php

namespace SshManager\Tests\Unit;

use SshManager\Tests\Support\SshManagerTestCase;

/**
 * Chargement des classes des méthodes publiques, comme sur une box : par le chargeur de Jeedom (imité par le faux
 * Core), qui trouve toute classe sshmanager_<Nom> par le fichier principal du plugin.
 */
final class ClassLoadingTest extends SshManagerTestCase {
    private const PUBLIC_CLASSES = [
        'sshmanager_exception',
        'sshmanager_configurationException',
        'sshmanager_connectionException',
        'sshmanager_hostKeyException',
        'sshmanager_authenticationException',
        'sshmanager_fileTransferException',
        'sshmanager_commandResult',
        'sshmanager_commandStatus',
    ];

    public function testEachClassLivesInMainPluginFile(): void {
        $file = \JeedomCoreFake::$root . '/plugins/sshmanager/core/class/sshmanager.class.php';
        foreach (self::PUBLIC_CLASSES as $class) {
            $this->assertSame($file, (new \ReflectionClass($class))->getFileName(), $class);
        }
    }

    /**
     * Un plugin client qui attrape ou crée l'une de ces classes avant toute utilisation de sshmanager doit la trouver.
     */
    public function testEachClassIsFoundByJeedomLoaderInFreshProcess(): void {
        foreach (self::PUBLIC_CLASSES as $class) {
            $script = sprintf(
                'require %s; JeedomCoreFake::$root = %s; echo (class_exists(%s) || enum_exists(%s)) ? "trouvée" : "absente";',
                var_export(dirname(__DIR__) . '/Support/JeedomCore.php', true),
                var_export(\JeedomCoreFake::$root, true),
                var_export($class, true),
                var_export($class, true)
            );
            $output = [];
            exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($script) . ' 2>&1', $output, $code);

            $this->assertSame(0, $code, $class . ' : ' . implode("\n", $output));
            $this->assertSame('trouvée', end($output), $class);
        }
    }
}
