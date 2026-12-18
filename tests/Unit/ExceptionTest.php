<?php

namespace SshManager\Tests\Unit;

use SshManager\Tests\Support\SshManagerTestCase;

/**
 * Exceptions levées vers les plugins clients (sshmanager_exception et ses sous-classes).
 */
final class ExceptionTest extends SshManagerTestCase {
    /**
     * @return list<class-string>
     */
    private static function concreteExceptions(): array {
        return [
            \sshmanager_configurationException::class,
            \sshmanager_connectionException::class,
            \sshmanager_hostKeyException::class,
            \sshmanager_authenticationException::class,
            \sshmanager_fileTransferException::class,
        ];
    }

    public function testHierarchy(): void {
        $this->assertTrue((new \ReflectionClass(\sshmanager_exception::class))->isAbstract());
        $this->assertTrue(is_subclass_of(\sshmanager_exception::class, \RuntimeException::class));
        foreach (self::concreteExceptions() as $class) {
            $this->assertTrue(is_subclass_of($class, \sshmanager_exception::class), $class);
        }
        $this->assertTrue(is_subclass_of(\sshmanager_hostKeyException::class, \sshmanager_connectionException::class));
    }

    public function testDefaultsWithMessageOnly(): void {
        $exception = new \sshmanager_configurationException('Hôte SSH introuvable');

        $this->assertSame('Hôte SSH introuvable', $exception->getMessage());
        $this->assertNull($exception->getHostId());
        $this->assertSame('', $exception->getHostName());
        $this->assertSame('', $exception->getLabel());
        $this->assertSame([], $exception->getResults());
        $this->assertSame('', $exception->getDebugLog());
        $this->assertNull($exception->getPrevious());
    }

    public function testContextIsKept(): void {
        $previous = new \RuntimeException('Connection closed by server');
        $result = new \sshmanager_commandResult('uptime', \sshmanager_commandStatus::Completed, '12345.67', '', 0, 0.05);

        $exception = new \sshmanager_connectionException(
            'Connexion impossible',
            hostId: 12,
            hostName: 'NAS',
            label: 'load',
            results: ['uptime' => $result],
            debugLog: 'journal',
            previous: $previous
        );

        $this->assertSame(12, $exception->getHostId());
        $this->assertSame('NAS', $exception->getHostName());
        $this->assertSame('load', $exception->getLabel());
        $this->assertSame(['uptime' => $result], $exception->getResults());
        $this->assertSame('journal', $exception->getDebugLog());
        $this->assertSame($previous, $exception->getPrevious());
    }
}
