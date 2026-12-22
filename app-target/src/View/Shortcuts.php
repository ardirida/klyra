<?php

declare(strict_types=1);

namespace Wf\View;

/**
 * Le scorciatoie da tastiera, in un posto solo.
 *
 * Sono una seconda strada, poche e con tasti che non si premono scrivendo. Dentro un campo di testo agisce
 * solo Escape.
 */
final class Shortcuts
{
    /** Dove vale una scorciatoia: ovunque o nel solo strato che la dichiara. */
    public const SCOPE_GLOBAL = ShortcutScope::Global->value;
    public const SCOPE_LAYER = ShortcutScope::Layer->value;

    public const MAP_ID = 'shortcuts';

    /** Le combinazioni di browser e sistema, che nessuna scorciatoia può prendere. */
    public const RESERVED = [
        'Control+K', 'Meta+K',
        '/', "'",
        'Control+E', 'Meta+E',
        'Control+F', 'Meta+F',
        'Control+G', 'Meta+G',
        'Control+H', 'Meta+H',
        'Control+J', 'Meta+J',
        'Control+P', 'Meta+P',
        'Control+S', 'Meta+S',
        'Control+R', 'Meta+R',
        'Control+L', 'Meta+L',
        'Control+T', 'Meta+T',
        'Control+U', 'Meta+U',
        'Control+W', 'Meta+W',
        'Control+N', 'Meta+N',
        'Control+D', 'Meta+D',
        'Control+O', 'Meta+O',
        'Control+Q', 'Meta+Q',
        'Control+Shift+J', 'Control+Shift+K', 'Control+Shift+O', 'Control+Shift+P',
        'Alt+ArrowLeft', 'Alt+ArrowRight',
        'F1', 'F3', 'F5', 'F6', 'F11', 'F12',
        'Tab', 'Shift+Tab',
    ];

    /** Le riservate che il prodotto prende lo stesso: K con il modificatore apre il pannello dei comandi. */
    public const CLAIMED = ['Meta+K', 'Control+K'];

    /** Le scorciatoie: combinazione, testo, dove vale e se agisce dentro un campo. */
    private const ENTRIES = [
        ['Escape', 'shortcut.escape', self::SCOPE_LAYER, true],
        ['Shift+?', 'shortcut.map', self::SCOPE_GLOBAL, false],
        ['Shift+>', 'shortcut.palette', self::SCOPE_GLOBAL, false],
        ['Meta+K', 'shortcut.search.mac', self::SCOPE_GLOBAL, false],
        ['Control+K', 'shortcut.search', self::SCOPE_GLOBAL, false],
    ];

    /**
     * Le scorciatoie con il testo, prima quelle globali.
     *
     * @param callable(string): string $text
     * @return list<array{keys: string, label: string, scope: string, inFields: bool}>
     */
    public static function all(callable $text): array
    {
        $global = [];
        $layer = [];

        foreach (self::ENTRIES as [$keys, $key, $scope, $inFields]) {
            $entry = ['keys' => $keys, 'label' => $text($key), 'scope' => $scope, 'inFields' => $inFields];

            if ($scope === self::SCOPE_GLOBAL) {
                $global[] = $entry;

                continue;
            }

            $layer[] = $entry;
        }

        return array_merge($global, $layer);
    }

    /**
     * Le combinazioni in vigore.
     *
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_map(static fn (array $entry): string => (string) $entry[0], self::ENTRIES);
    }

    /**
     * Le combinazioni in vigore che sono riservate senza dichiararlo: deve essere sempre vuoto.
     *
     * @return list<string>
     */
    public static function conflicts(): array
    {
        return array_values(array_diff(array_intersect(self::keys(), self::RESERVED), self::CLAIMED));
    }
}
