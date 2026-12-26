<?php

namespace SshManager\Tests\Support;

/**
 * Cible SSH des tests d'intégration : distribution WSL ssh-test, décrite dans ~/.ssh-test/env
 * (écrit par setup-control.sh, dépôt Documentation, _docs/ssh-test/).
 */
final class SshTestEnv {
    private const SETUP_DOC = 'Documentation/_docs/ssh-test/README.md';

    /** @var array<string, string>|null */
    private static ?array $values = null;
    private static ?string $unavailableReason = null;
    private static bool $checked = false;

    public static function file(): string {
        return (getenv('HOME') ?: '') . '/.ssh-test/env';
    }

    /**
     * Raison pour laquelle la cible n'est pas utilisable, ou null si elle l'est.
     */
    public static function unavailableReason(): ?string {
        if (!self::$checked) {
            self::$checked = true;
            self::$unavailableReason = self::check();
        }
        return self::$unavailableReason;
    }

    /**
     * Valeur d'une clé de ~/.ssh-test/env.
     */
    public static function get(string $key): string {
        $values = self::values();
        if (!isset($values[$key]) || $values[$key] === '') {
            throw new \RuntimeException(sprintf('Clé %s absente de %s : relancer setup-control.sh (%s)', $key, self::file(), self::SETUP_DOC));
        }
        return $values[$key];
    }

    private static function check(): ?string {
        if (!is_readable(self::file())) {
            return sprintf('Cible ssh-test non configurée (%s absent) : voir %s', self::file(), self::SETUP_DOC);
        }
        $host = self::get('SSH_TEST_HOST');
        $port = (int) self::get('SSH_TEST_PORT');
        $socket = @fsockopen($host, $port, $errno, $errstr, 1.0);
        if ($socket === false) {
            return sprintf('ssh-test ne répond pas sur %s:%d (%s) : lancer la distribution avec sa fenêtre htop (%s, § 3)', $host, $port, $errstr, self::SETUP_DOC);
        }
        fclose($socket);
        return null;
    }

    /**
     * @return array<string, string>
     */
    private static function values(): array {
        if (self::$values === null) {
            $values = @parse_ini_file(self::file(), false, INI_SCANNER_RAW);
            self::$values = is_array($values) ? array_map('strval', $values) : [];
        }
        return self::$values;
    }
}
