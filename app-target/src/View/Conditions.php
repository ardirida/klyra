<?php
declare(strict_types=1);

namespace Wf\View;

/**
 * Le condizioni della libreria dei componenti nell'indirizzo: larghezza, tema ed effetti.
 *
 * La larghezza agisce solo sui riquadri dei campioni, non sul guscio.
 */
final class Conditions
{
    /** Il parametro della larghezza; tema ed effetti usano i nomi delle preferenze. */
    public const WIDTH = 'width';

    /** La larghezza della finestra, cioè nessuna cornice. */
    public const WIDTH_WINDOW = 'window';

    /**
     * Le quattro larghezze di controllo, con la cornice che ciascuna accende.
     *
     * @var array<int, string>
     */
    public const WIDTHS = [
        '320' => 'narrow',
        '390' => 'phone',
        '768' => 'tablet',
        '1440' => 'desktop',
    ];

    /**
     * Le quattro larghezze come testo, dalla più stretta.
     *
     * @return list<string>
     */
    public static function widths(): array
    {
        return array_map(strval(...), array_keys(self::WIDTHS));
    }

    private const FRAME_CLASS = 'wf-gallery--';

    private const FRAMED_CLASS = 'wf-gallery--framed';

    /**
     * Le condizioni scelte, ripulite: un valore sconosciuto vale come non scelto.
     *
     * @return array{width: string, theme: ?string, effects: ?string}
     */
    public static function chosen(?string $width, ?string $theme, ?string $effects): array
    {
        return [
            self::WIDTH => $width !== null && isset(self::WIDTHS[$width]) ? $width : self::WIDTH_WINDOW,
            Preferences::THEME => in_array($theme, Preferences::VALUES[Preferences::THEME], true) ? $theme : null,
            Preferences::EFFECTS => in_array($effects, Preferences::VALUES[Preferences::EFFECTS], true) ? $effects : null,
        ];
    }

    /**
     * Le preferenze della pagina con tema ed effetti delle condizioni.
     *
     * @param array<string, string> $preferences
     * @param array{width: string, theme: ?string, effects: ?string} $chosen
     * @return array<string, string>
     */
    public static function preferences(array $preferences, array $chosen): array
    {
        foreach ([Preferences::THEME, Preferences::EFFECTS] as $field) {
            if ($chosen[$field] !== null) {
                $preferences = Preferences::with($preferences, $field, $chosen[$field]);
            }
        }

        return $preferences;
    }

    /**
     * Le classi della cornice scelta; nessuna per la finestra.
     *
     * @param array{width: string, theme: ?string, effects: ?string} $chosen
     * @return list<string>
     */
    public static function classes(array $chosen): array
    {
        $frame = self::WIDTHS[$chosen[self::WIDTH]] ?? null;

        return $frame === null ? [] : [self::FRAMED_CLASS, self::FRAME_CLASS . $frame];
    }

    /**
     * Il valore in vigore di una condizione.
     *
     * @param array<string, string> $preferences
     * @param array{width: string, theme: ?string, effects: ?string} $chosen
     */
    public static function current(array $preferences, array $chosen, string $field): string
    {
        if ($field === self::WIDTH) {
            return $chosen[self::WIDTH];
        }

        return $chosen[$field] ?? $preferences[$field] ?? Preferences::FALLBACK[$field];
    }

    /**
     * L'indirizzo che cambia una condizione e tiene le altre; un valore uguale a quello di partenza non compare.
     *
     * @param array<string, string> $preferences
     * @param array{width: string, theme: ?string, effects: ?string} $chosen
     */
    public static function path(string $base, array $preferences, array $chosen, string $field, string $value): string
    {
        $next = $chosen;
        $next[$field] = $value;

        $query = [];

        if ($next[self::WIDTH] !== self::WIDTH_WINDOW) {
            $query[self::WIDTH] = $next[self::WIDTH];
        }

        foreach ([Preferences::THEME, Preferences::EFFECTS] as $preference) {
            $own = $preferences[$preference] ?? Preferences::FALLBACK[$preference];

            if ($next[$preference] !== null && $next[$preference] !== $own) {
                $query[$preference] = $next[$preference];
            }
        }

        return $query === [] ? $base : $base . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }
}
