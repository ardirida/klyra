<?php
declare(strict_types=1);

namespace Wf\Domain;

/**
 * Che cosa dire di un dispositivo nell'elenco delle sessioni.
 *
 * La stringa del browser non si conserva: restano tre parole da insiemi chiusi. Il confronto più specifico va prima. Pura.
 */
final class Device
{
    /** La risposta quando la stringa non dice niente di riconoscibile. */
    public const UNKNOWN = 'unknown';

    /** Le tre parti della descrizione, che sono anche le tre colonne. */
    public const BROWSER = DevicePart::Browser->value;
    public const PLATFORM = DevicePart::Platform->value;
    public const KIND = DevicePart::Kind->value;

    /** Lunghezza massima della stringa da esaminare. */
    public const MAX_LENGTH = 512;

    /**
     * I browser riconosciuti, nell'ordine dei confronti: Edge si dichiara anche come Chrome.
     *
     * @var array<string, list<string>>
     */
    public const BROWSERS = [
        'edge' => ['Edg/', 'EdgiOS/', 'EdgA/'],
        'opera' => ['OPR/', 'OPiOS/', 'Opera'],
        'samsung' => ['SamsungBrowser'],
        'firefox' => ['Firefox/', 'FxiOS/'],
        'chrome' => ['Chrome/', 'CriOS/', 'Chromium/'],
        'safari' => ['Safari/'],
    ];

    /**
     * I sistemi riconosciuti: Android e iOS vengono prima di Linux e Mac.
     *
     * @var array<string, list<string>>
     */
    public const PLATFORMS = [
        'android' => ['Android'],
        'ios' => ['iPhone', 'iPad', 'iPod'],
        'windows' => ['Windows'],
        'macos' => ['Macintosh', 'Mac OS X'],
        'linux' => ['Linux', 'X11', 'CrOS'],
    ];

    /** Il telefono. */
    public const PHONE = DeviceKind::Phone->value;

    /** Il tablet: uno schermo grande da toccare. */
    public const TABLET = DeviceKind::Tablet->value;

    /** Il computer, anche per chi non dichiara altro. */
    public const DESKTOP = DeviceKind::Desktop->value;

    /** I frammenti di uno schermo grande da toccare. */
    public const TABLET_MARKS = ['iPad', 'Tablet', 'PlayBook', 'Silk'];

    /** I frammenti di un oggetto da tenere in mano. */
    public const PHONE_MARKS = ['Mobile', 'iPhone', 'iPod', 'Windows Phone'];

    /**
     * La descrizione di un dispositivo dalla stringa del browser. Pura.
     *
     * @return array{browser: string, platform: string, kind: string}
     */
    public static function describe(?string $agent): array
    {
        if ($agent === null || $agent === '' || strlen($agent) > self::MAX_LENGTH) {
            return [
                self::BROWSER => self::UNKNOWN,
                self::PLATFORM => self::UNKNOWN,
                self::KIND => self::UNKNOWN,
            ];
        }

        return [
            self::BROWSER => self::firstMatch($agent, self::BROWSERS),
            self::PLATFORM => self::firstMatch($agent, self::PLATFORMS),
            self::KIND => self::kindOf($agent),
        ];
    }

    /** Il tipo di oggetto: il tablet si guarda per primo. */
    public static function kindOf(string $agent): string
    {
        if (strlen($agent) > self::MAX_LENGTH) {
            return self::UNKNOWN;
        }

        if (self::contains($agent, self::TABLET_MARKS)) {
            return self::TABLET;
        }

        if (self::contains($agent, self::PHONE_MARKS)) {
            return self::PHONE;
        }

        if (self::contains($agent, self::PLATFORMS['android'])) {
            return self::TABLET;
        }

        return self::DESKTOP;
    }

    /**
     * Se una descrizione è fra quelle dichiarate per la sua parte.
     *
     * @param string $part una delle tre parti
     */
    public static function known(string $part, ?string $value): bool
    {
        if ($value === null) {
            return false;
        }

        $declared = match ($part) {
            self::BROWSER => array_keys(self::BROWSERS),
            self::PLATFORM => array_keys(self::PLATFORMS),
            self::KIND => [self::PHONE, self::TABLET, self::DESKTOP],
            default => [],
        };

        return in_array($value, $declared, true);
    }

    /** Riporta una descrizione riletta all'insieme dichiarato. */
    public static function normalise(string $part, ?string $value): string
    {
        return self::known($part, $value) ? (string) $value : self::UNKNOWN;
    }

    /**
     * La prima chiave i cui frammenti compaiono nella stringa, o quella sconosciuta.
     *
     * @param array<string, list<string>> $catalogue
     */
    private static function firstMatch(string $agent, array $catalogue): string
    {
        foreach ($catalogue as $name => $marks) {
            if (self::contains($agent, $marks)) {
                return $name;
            }
        }

        return self::UNKNOWN;
    }

    /**
     * Il confronto distingue le maiuscole.
     *
     * @param list<string> $marks
     */
    private static function contains(string $agent, array $marks): bool
    {
        foreach ($marks as $mark) {
            if (str_contains($agent, $mark)) {
                return true;
            }
        }

        return false;
    }
}
