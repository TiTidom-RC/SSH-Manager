<?php

namespace SshManager\Tests\Unit;

use phpseclib4\Net\SSH2;
use SshManager\Tests\Support\SshManagerTestCase;

/**
 * Raison de déconnexion envoyée par le serveur, ajoutée aux messages d'échec. phpseclib la garde parmi ses
 * messages de débogage, pour chaque connexion, sans journal ; getDebugMessages() ne reconnecte pas.
 */
final class ServerDisconnectReasonTest extends SshManagerTestCase {
    /**
     * @param list<string>|null $messages messages de débogage gardés par phpseclib ; null : pas de connexion
     */
    private static function disconnectReason(?array $messages): string {
        $client = null;
        if ($messages !== null) {
            // Aucune connexion : le constructeur de SSH2 n'ouvre rien tant que login() n'est pas appelé.
            $client = new class('127.0.0.1') extends SSH2 {
                /** @var list<string> */
                public array $messages = [];

                public function getDebugMessages(): array {
                    return $this->messages;
                }
            };
            $client->messages = $messages;
        }
        return (new \ReflectionMethod(\sshmanager::class, 'serverDisconnectReason'))->invoke(null, $client);
    }

    public function testReasonIsKeptOnOneLineWithoutItsPrefix(): void {
        $this->assertSame(
            ' (server: BY_APPLICATION Too many authentication failures)',
            self::disconnectReason(["DISCONNECT: BY_APPLICATION\r\nToo many authentication failures"])
        );
    }

    public function testOtherServerMessagesAreIgnored(): void {
        $this->assertSame(
            ' (server: CONNECTION_LOST)',
            self::disconnectReason([
                'GLOBAL_REQUEST (hostkeys-00@openssh.com) made by the server and REQUEST_FAILURE sent in response',
                'DEBUG: agent forwarding disabled',
                'DISCONNECT: CONNECTION_LOST',
            ])
        );
        $this->assertSame('', self::disconnectReason(['DEBUG: agent forwarding disabled']));
    }

    public function testNothingWithoutReason(): void {
        $this->assertSame('', self::disconnectReason([]));
        $this->assertSame('', self::disconnectReason(null));
    }
}
