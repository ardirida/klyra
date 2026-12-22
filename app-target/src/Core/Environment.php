<?php
declare(strict_types=1);

namespace Wf\Core;

/**
 * Che cosa sa fare questa macchina rispetto a quello che serve all'applicazione. Pura.
 * Un fatto non accertato è sconosciuto, non negativo.
 */
final class Environment
{
    /** Il controllo è soddisfatto. */
    public const PASS = CheckOutcome::Pass->value;

    /** Il controllo non è soddisfatto. */
    public const FAIL = CheckOutcome::Fail->value;

    /** Il controllo non si è potuto eseguire su questa macchina. */
    public const UNKNOWN = CheckOutcome::Unknown->value;

    /** La versione minima di PHP, su un ramo che riceve ancora correzioni; il numero vive solo qui. */
    public const MINIMUM_PHP = '8.4';

    /** Quanti millisecondi può durare una derivazione di password prima di segnalarlo: è usabilità, non sicurezza. */
    public const SLOW_ARGON2_MS = 1000;

    /** Il nome del controllo che misura la velocità di Argon2id, l'unico con un dettaglio in millisecondi. */
    public const ARGON2_SPEED = 'password.argon2_speed';

    /**
     * I controlli nell'ordine in cui si mostrano, dal fondamento alla rifinitura.
     *
     * @var array<string, bool> nome verso «un suo fallimento ferma l'installazione»
     */
    public const CHECKS = [
        'php.version' => true,
        'extension.pdo_mysql' => true,
        'extension.mbstring' => true,
        'extension.sodium' => true,
        'extension.openssl' => true,
        'extension.ctype' => true,
        'writable.config' => true,
        'writable.var' => true,
        'password.argon2' => true,
        self::ARGON2_SPEED => false,
        'module.rewrite' => true,
        'module.headers' => false,
    ];

    /**
     * Il giudizio su ogni controllo; un fatto assente dà esito sconosciuto. Pura.
     *
     * @param array<string, mixed> $survey i fatti raccolti sulla macchina
     * @return list<array{check: string, outcome: string, detail: string}>
     */
    public static function report(array $survey): array
    {
        $extensions = is_array($survey['extensions'] ?? null) ? $survey['extensions'] : [];
        $writable = is_array($survey['writable'] ?? null) ? $survey['writable'] : [];
        $modules = is_array($survey['modules'] ?? null) ? $survey['modules'] : [];
        $argon2 = is_array($survey['argon2'] ?? null) ? $survey['argon2'] : [];

        $milliseconds = $argon2['milliseconds'] ?? null;
        $measured = is_int($milliseconds) && $milliseconds >= 0;

        $rows = [
            'php.version' => [
                self::versionOutcome($survey['php'] ?? null),
                is_string($survey['php'] ?? null) ? (string) $survey['php'] : '',
            ],
            'extension.pdo_mysql' => [self::flagOutcome($extensions['pdo_mysql'] ?? null), ''],
            'extension.mbstring' => [self::flagOutcome($extensions['mbstring'] ?? null), ''],
            'extension.sodium' => [self::flagOutcome($extensions['sodium'] ?? null), ''],
            'extension.openssl' => [self::flagOutcome($extensions['openssl'] ?? null), ''],
            'extension.ctype' => [self::flagOutcome($extensions['ctype'] ?? null), ''],
            'writable.config' => [self::flagOutcome($writable['config'] ?? null), ''],
            'writable.var' => [self::flagOutcome($writable['var'] ?? null), ''],
            'password.argon2' => [self::flagOutcome($argon2['works'] ?? null), ''],
            self::ARGON2_SPEED => [
                $measured
                    ? ($milliseconds <= self::SLOW_ARGON2_MS ? self::PASS : self::FAIL)
                    : self::UNKNOWN,
                $measured ? (string) $milliseconds : '',
            ],
            'module.rewrite' => [self::flagOutcome($modules['rewrite'] ?? null), ''],
            'module.headers' => [self::flagOutcome($modules['headers'] ?? null), ''],
        ];

        $report = [];

        foreach (array_keys(self::CHECKS) as $check) {
            $report[] = [
                'check' => $check,
                'outcome' => $rows[$check][0],
                'detail' => $rows[$check][1],
            ];
        }

        return $report;
    }

    /**
     * Se il rilievo ferma l'installazione: basta un controllo bloccante fallito, non uno sconosciuto. Pura.
     *
     * @param list<array{check: string, outcome: string, detail: string}> $report
     */
    public static function blocked(array $report): bool
    {
        foreach ($report as $row) {
            if ($row['outcome'] === self::FAIL && (self::CHECKS[$row['check']] ?? false)) {
                return true;
            }
        }

        return false;
    }

    /** La versione del linguaggio deve essere almeno quella minima, confrontata come versione. */
    private static function versionOutcome(mixed $version): string
    {
        if (!is_string($version) || $version === '') {
            return self::UNKNOWN;
        }

        return version_compare($version, self::MINIMUM_PHP, '>=') ? self::PASS : self::FAIL;
    }

    /** Un fatto che il rilievo non ha potuto stabilire arriva come null e resta sconosciuto. */
    private static function flagOutcome(mixed $value): string
    {
        if (!is_bool($value)) {
            return self::UNKNOWN;
        }

        return $value ? self::PASS : self::FAIL;
    }

    /**
     * Quanti controlli chiedono attenzione: i fallimenti e quelli non accertati. Pura.
     *
     * @param list<array{check: string, outcome: string, detail: string}> $report
     */
    public static function pending(array $report): int
    {
        return count(array_filter(
            $report,
            static fn (array $row): bool => $row['outcome'] !== self::PASS,
        ));
    }
}
