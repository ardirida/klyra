<?php

declare(strict_types=1);

namespace Wf\View;

use Wf\Core\Routes;

/**
 * Il pannello che porta a un posto o a un comando scrivendone il nome.
 *
 * Le voci sono sempre indirizzi, mai invii, e sono le stesse del menu: senza script non si perde niente.
 */
final class Palette
{
    public const PANEL_ID = 'palette';

    /** Il modulo del pannello, caricato alla prima apertura. */
    public const MODULE = '/assets/js/palette.mjs';

    /** Le famiglie di voci, nell'ordine in cui compaiono. */
    public const KIND_RECENT = PaletteKind::Recent->value;
    public const KIND_SECTION = PaletteKind::Section->value;
    public const KIND_ACTION = PaletteKind::Action->value;

    /** Le voci recenti ricordate: quattro si leggono con un colpo d'occhio. */
    public const RECENT_SIZE = 4;

    /** Entro quanti millisecondi deve comparire il primo risultato. */
    public const FIRST_RESULT_MS = 300;

    /**
     * Le azioni: sezione, punto di arrivo, testo e icona. Restano fuori quelle rare e pesanti, come chiudere il conto.
     */
    private const ACTIONS = [
        [Routes::ACCOUNTS, 'account-new', 'palette.action.account', 'accounts'],
        [Routes::MOVEMENTS, 'movement-new', 'palette.action.movement', 'movements'],
        [Routes::GOALS, 'goal-new', 'palette.action.goal', 'goals'],
        [Routes::LOANS, 'loan-new', 'palette.action.loan', 'loans'],
        [Routes::MOVEMENTS_IMPORT, '', 'palette.action.import', 'movements'],
        [Routes::SETTINGS_API, '', 'api.keys.title', 'settings'],
        [Routes::ACTIVITY, '', 'activity.title', 'profile'],
        [Routes::PROFILE_PASSKEYS, '', 'passkeys.title', 'profile'],
        [Routes::PROFILE_SECOND_FACTOR, '', 'factor.title', 'profile'],
    ];

    /**
     * Tutte le voci a campo vuoto: prima le sezioni, poi le azioni.
     *
     * @param list<array{path: string, label: string, icon: string}> $sections le voci del menu
     * @param list<array<string, mixed>> $routes
     * @param callable(string): string $text
     * @return list<array{path: string, label: string, icon: string, kind: string}>
     */
    public static function entries(array $sections, array $routes, callable $text): array
    {
        if ($sections === []) {
            return [];
        }

        $entries = [];

        foreach ($sections as $section) {
            $entries[] = [
                'path' => $section['path'],
                'label' => $section['label'],
                'icon' => $section['icon'],
                'kind' => self::KIND_SECTION,
            ];
        }

        foreach (self::actions($sections, $routes) as [$path, $anchor, $key, $icon]) {
            $entries[] = [
                'path' => $anchor === '' ? $path : $path . '#' . $anchor,
                'label' => $text($key),
                'icon' => $icon,
                'kind' => self::KIND_ACTION,
            ];
        }

        return $entries;
    }

    /**
     * Le azioni che valgono adesso: schermata servita e sotto una voce del menu.
     *
     * @param list<array{path: string, label: string, icon: string}> $sections
     * @param list<array<string, mixed>> $routes
     * @return list<array{0: string, 1: string, 2: string, 3: string}>
     */
    public static function actions(array $sections, array $routes): array
    {
        $pages = [];

        foreach ($routes as $route) {
            if ($route['method'] === 'GET') {
                $pages[(string) $route['path']] = true;
            }
        }

        $actions = [];

        foreach (self::ACTIONS as $action) {
            if (isset($pages[$action[0]]) && self::underSection($action[0], $sections)) {
                $actions[] = $action;
            }
        }

        return $actions;
    }

    /**
     * Se un percorso è una voce del menu o sta nel suo ramo.
     *
     * @param list<array{path: string, label: string, icon: string}> $sections
     */
    public static function underSection(string $path, array $sections): bool
    {
        foreach ($sections as $section) {
            if ($path === $section['path'] || str_starts_with($path, $section['path'] . '/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * I percorsi di tutte le azioni dichiarate.
     *
     * @return list<string>
     */
    public static function actionPaths(): array
    {
        return array_map(static fn (array $action): string => (string) $action[0], self::ACTIONS);
    }
}
