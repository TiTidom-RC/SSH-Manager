<?php

namespace SshManager\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use SshManager\Tests\Support\SshManagerTestCase;

/**
 * Protection des valeurs des mots-clés (#password#…) pour le shell : la valeur entre apostrophes, chaque apostrophe
 * remplacée par '\''. Vérifiée par un vrai sh local, lancé sans shell intermédiaire (proc_open avec un tableau).
 */
final class ShellQuoteTest extends SshManagerTestCase {
    /**
     * @return array<string, array{string}>
     */
    public static function values(): array {
        return [
            'apostrophe' => ["mot'de'passe"],
            'dollar et accent grave' => ['$HOME `id` $(id)'],
            'espaces et accents' => ['été à Noël'],
            'antislash' => ['a\\b\\'],
            'guillemets' => ['"double" et \'simple\''],
            'séparateurs shell' => ['a; touch /tmp/x && b | c > d'],
            'commentaire et joker' => ['#motif * ?'],
            'vide' => [''],
        ];
    }

    #[DataProvider('values')]
    public function testValueReachesTheCommandUnchanged(string $value): void {
        $quoted = (new \ReflectionMethod(\sshmanager::class, 'shellQuote'))->invoke(null, $value);

        $process = proc_open(['sh', '-c', 'printf %s ' . $quoted], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $this->assertIsResource($process);
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        $this->assertSame(0, proc_close($process), $errors);
        $this->assertSame($value, $output);
    }
}
