<?php

namespace SshManager\Tests\Unit;

use SshManager\Tests\Support\SshManagerTestCase;

/**
 * Le Core prend toute propriété d'une classe d'équipement ou de commande (statiques comprises) pour une colonne de sa
 * table, sauf si son nom commence par « _» (DB::getFields) : une autre propriété fait échouer l'enregistrement d'un
 * nouvel équipement (« Unknown column … in 'INSERT INTO' »).
 */
final class JeedomPropertiesTest extends SshManagerTestCase {
    public function testOwnPropertiesStartWithAnUnderscore(): void {
        foreach ([\sshmanager::class, \sshmanagerCmd::class] as $class) {
            foreach ((new \ReflectionClass($class))->getProperties() as $property) {
                if ($property->getDeclaringClass()->getName() !== $class) {
                    continue;
                }
                $this->assertStringStartsWith('_', $property->getName(), $class . '::$' . $property->getName() . ' serait pris pour une colonne par le Core');
            }
        }
    }
}
