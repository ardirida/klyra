<?php
declare(strict_types=1);

namespace Wf\Core;

use RuntimeException;

/**
 * I marcatori di funzionalità: che cosa aprono, con che valore nascono, entro quando vanno rivisti.
 * Nessun marcatore salta un controllo di sicurezza.
 */
final class Features
{
    /** Le chiavi di configurazione che sono marcatori. */
    public const REGISTRATIONS = ConfigSchema::APP_OPEN_REGISTRATIONS;
    public const DEVELOPMENT = ConfigSchema::APP_DEVELOPMENT;
    public const RETENTION = ConfigSchema::APP_RETENTION_ENFORCED;

    /** Gli interruttori di continuità: nascono accesi, e spenti chiudono una funzione già in servizio. */
    public const IMPORT = ConfigSchema::APP_IMPORT_ENABLED;
    public const INVITATIONS = ConfigSchema::APP_INVITATIONS_ENABLED;
    public const PROJECTIONS = ConfigSchema::APP_PROJECTIONS_ENABLED;
    public const MAIL = ConfigSchema::APP_MAIL_ENABLED;

    /** Il giorno in cui i marcatori tornano in discussione. */
    public const REVIEW = '2027-03-31';

    /**
     * Ogni marcatore: nome nel catalogo, valore sicuro con cui nasce, giorno entro cui va rivisto.
     *
     * @var array<string, array{name: string, safe: bool, expires: string}>
     */
    public const MARKERS = [
        self::REGISTRATIONS => ['name' => 'registrations', 'safe' => false, 'expires' => self::REVIEW],
        self::DEVELOPMENT => ['name' => 'development', 'safe' => false, 'expires' => self::REVIEW],
        self::RETENTION => ['name' => 'retention', 'safe' => false, 'expires' => self::REVIEW],
        self::IMPORT => ['name' => 'import', 'safe' => true, 'expires' => self::REVIEW],
        self::INVITATIONS => ['name' => 'invitations', 'safe' => true, 'expires' => self::REVIEW],
        self::PROJECTIONS => ['name' => 'projections', 'safe' => true, 'expires' => self::REVIEW],
        self::MAIL => ['name' => 'mail', 'safe' => true, 'expires' => self::REVIEW],
    ];

    /** La forma di una scadenza: anno, mese e giorno. */
    private const DAY = '/^\d{4}-\d{2}-\d{2}$/';

    /**
     * L'istante da cui il marcatore è scaduto: la mezzanotte dopo il giorno dichiarato.
     *
     * @throws RuntimeException se il marcatore non esiste o la data non ha la forma giusta
     */
    public static function expiresAt(string $marker): int
    {
        $declared = self::MARKERS[$marker]['expires'] ?? null;

        if (!is_string($declared) || preg_match(self::DAY, $declared) !== 1) {
            throw new RuntimeException('Marcatore senza una scadenza dichiarata: ' . $marker . '.');
        }

        [$year, $month, $day] = explode('-', $declared);

        return (int) gmmktime(0, 0, 0, (int) $month, (int) $day + 1, (int) $year);
    }

    /**
     * I marcatori con la decisione scaduta, nell'ordine dichiarato.
     *
     * @return list<string>
     */
    public static function expired(int $now): array
    {
        $found = [];

        foreach (array_keys(self::MARKERS) as $marker) {
            if ($now >= self::expiresAt($marker)) {
                $found[] = $marker;
            }
        }

        return $found;
    }

    /**
     * I marcatori che l'installazione ha cambiato rispetto al valore di nascita.
     *
     * @param array<string, bool> $values
     * @return list<string>
     * @throws RuntimeException se manca il valore di un marcatore dichiarato
     */
    public static function drifted(array $values): array
    {
        $found = [];

        foreach (self::MARKERS as $marker => $declaration) {
            if (!array_key_exists($marker, $values)) {
                throw new RuntimeException('Marcatore dichiarato senza un valore corrente: ' . $marker . '.');
            }

            if ($values[$marker] !== $declaration['safe']) {
                $found[] = $marker;
            }
        }

        return $found;
    }
}
