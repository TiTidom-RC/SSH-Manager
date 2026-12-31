<?php

namespace SshManager\Tests\Unit;

use SshManager\Tests\Support\HostFactory;
use SshManager\Tests\Support\SshManagerTestCase;

/**
 * Masquage des secrets écrits dans le log (sshmanager::maskSecrets). Commande et résultat réels : Integration/LogSecretsTest.
 */
final class MaskSecretsTest extends SshManagerTestCase {
    private const COMMON_CASES = __DIR__ . '/../Fixtures/mask_secrets_common.json';

    /** Règle de masquage commune aux plugins : mêmes cas partout ; un texte déjà masqué ne change plus */
    public function testCommonCases(): void {
        $cases = json_decode((string) file_get_contents(self::COMMON_CASES), true, 512, JSON_THROW_ON_ERROR);
        $this->assertNotEmpty($cases);
        foreach ($cases as $case) {
            $this->assertSame($case['expected'], \sshmanager::maskSecrets($case['input']), $case['label']);
            $this->assertSame($case['expected'], \sshmanager::maskSecrets($case['expected']), $case['label']);
        }
    }

    /** Copie des cas à jour, quand le dépôt de référence (mcpIA) est à côté de celui-ci */
    public function testCommonCasesAreUpToDate(): void {
        $reference = dirname(__DIR__, 3) . '/mcpIA/resources/mcpiad/tests/mask_secrets_cases.json';
        if (!is_file($reference)) {
            $this->markTestSkipped('Dépôt mcpIA absent.');
        }
        $this->assertJsonFileEqualsJsonFile($reference, self::COMMON_CASES);
    }

    public function testOrdinaryCommandsAreUnchanged(): void {
        foreach ([
            "echo #password# | sudo -S -p '' id -un",
            "awk -F'=' '/^VERSION_ID/ { gsub(/\"/, \"\", $2); print $2; exit }' /etc/*-release",
            "LC_ALL=C ip -o -f inet a | awk -v iface=\"eth0\" '$2 == iface { sub(/\\/.*/, \"\", $4); print $4 }'",
            "upsc 'ups' 2>/dev/null",
            'grep -c "Failed password" /var/log/auth.log',
        ] as $command) {
            $this->assertSame($command, \sshmanager::maskSecrets($command));
        }
    }

    /** Long résultat : temps proportionnel à sa longueur, et jamais d'échec du filtrage */
    public function testLongTextStaysFast(): void {
        foreach (['password="' . str_repeat('ab ', 60000), 'pwd=x' . str_repeat('\\', 200000) . 'z', 'http://' . str_repeat('a.', 100000), str_repeat("/usr/lib/x86_64-linux-gnu/file.so 0 0\n", 30000)] as $text) {
            $started = microtime(true);
            $this->assertStringNotContainsString('filtering failed', \sshmanager::maskSecrets($text));
            $this->assertLessThan(5.0, microtime(true) - $started);
        }
    }

    /** Erreur : masquée dans le log, inchangée dans l'exception rendue au plugin appelant */
    public function testExceptionIsMaskedInTheLogOnly(): void {
        $host = HostFactory::passwordHost('utilisateur', 'inutile');
        $message = 'Connection failed (http://moi:zq1@nas.local)';
        $exception = (new \ReflectionMethod(\sshmanager::class, 'loggedException'))->invoke($host, \sshmanager_connectionException::class, 'error', $message);

        $this->assertSame($message, $exception->getMessage());
        $this->assertCount(1, $this->logMessagesContaining('Connection failed (http://uSeR:sEcReT@nas.local)', 'sshmanager', 'error'));
    }
}
