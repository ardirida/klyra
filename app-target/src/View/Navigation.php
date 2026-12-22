<?php
declare(strict_types=1);

namespace Wf\View;

use Wf\Core\Routes;

/** Le voci del menu laterale, in ordine dichiarato. Una voce compare solo se la sua pagina esiste. */
final class Navigation
{
    /** La pagina aperta e la sezione che la contiene. */
    public const CURRENT_PAGE = 'page';
    public const CURRENT_SECTION = 'true';

    /** I gruppi della barra laterale, come chiavi del catalogo; l'ultimo è la scheda della persona. */
    public const GROUP_NOW = 'nav.group.now';
    public const GROUP_NEXT = 'nav.group.next';
    public const GROUP_ACCOUNT = 'nav.group.account';
    public const GROUP_PERSON = 'nav.group.person';

    public const SIDEBAR_GROUPS = [self::GROUP_NOW, self::GROUP_NEXT, self::GROUP_ACCOUNT];

    /** Le voci della barra del telefono: a 320 pixel cinque bersagli sono il massimo. */
    public const DOCK_SIZE = 5;

    /** Le voci in ordine: percorso, testo, icona, gruppo, testo breve. */
    private const ENTRIES = [
        [Routes::HOME, 'nav.overview', 'overview', self::GROUP_NOW, 'nav.short.overview'],
        [Routes::ACCOUNTS, 'nav.accounts', 'accounts', self::GROUP_NOW, 'nav.short.accounts'],
        [Routes::MOVEMENTS, 'nav.movements', 'movements', self::GROUP_NOW, 'nav.short.movements'],
        [Routes::GOALS, 'nav.goals', 'goals', self::GROUP_NEXT, 'nav.short.goals'],
        [Routes::SCENARIOS, 'nav.scenarios', 'scenarios', self::GROUP_NEXT, 'nav.short.scenarios'],
        [Routes::LOANS, 'nav.loans', 'loans', self::GROUP_NEXT, 'nav.short.loans'],
        [Routes::ADVICE, 'nav.advice', 'advice', self::GROUP_NEXT, 'nav.short.advice'],
        [Routes::TRASH, 'nav.trash', 'trash', self::GROUP_ACCOUNT, 'nav.short.trash'],
        [Routes::SETTINGS, 'nav.settings', 'settings', self::GROUP_ACCOUNT, 'nav.short.settings'],
        [Routes::SEARCH, 'nav.search', 'search', self::GROUP_PERSON, 'nav.short.search'],
        [Routes::PROFILE, 'nav.profile', 'profile', self::GROUP_PERSON, 'nav.short.profile'],
        [Routes::MEMBERS, 'nav.members', 'members', self::GROUP_PERSON, 'nav.short.members'],
        [Routes::HELP, 'nav.help', 'help', self::GROUP_PERSON, 'nav.short.help'],
    ];

    /**
     * Le voci raggiungibili con il loro stato; senza secondo fattore nessuna.
     *
     * @param list<array<string, mixed>> $routes
     * @param string $path
     * @param bool $unlocked se il conto può raggiungere il prodotto
     * @return list<array{path: string, key: string, icon: string, group: string, short: string, current: ?string}>
     */
    public static function entries(array $routes, string $path, bool $unlocked): array
    {
        if (!$unlocked) {
            return [];
        }

        $pages = [];

        foreach ($routes as $route) {
            if ($route['method'] === 'GET') {
                $pages[(string) $route['path']] = true;
            }
        }

        $entries = [];

        foreach (self::ENTRIES as [$entryPath, $key, $icon, $group, $short]) {
            if (!isset($pages[$entryPath])) {
                continue;
            }

            $entries[] = [
                'path' => $entryPath,
                'key' => $key,
                'icon' => $icon,
                'group' => $group,
                'short' => $short,
                'current' => self::mark($entryPath, $path),
            ];
        }

        return $entries;
    }

    /**
     * Le voci della barra del telefono: le prime della barra laterale.
     *
     * @param list<array{path: string, label: string, short: string, icon: string, group: string, current: ?string}> $entries
     * @return list<array{path: string, label: string, short: string, icon: string, group: string, current: ?string}>
     */
    public static function dock(array $entries): array
    {
        return array_slice(
            array_values(array_filter($entries, static fn (array $entry): bool => $entry['group'] !== self::GROUP_PERSON)),
            0,
            self::DOCK_SIZE,
        );
    }

    /**
     * Le voci della scheda della persona.
     *
     * @param list<array{path: string, label: string, short: string, icon: string, group: string, current: ?string}> $entries
     * @return list<array{path: string, label: string, short: string, icon: string, group: string, current: ?string}>
     */
    public static function person(array $entries): array
    {
        return array_values(array_filter($entries, static fn (array $entry): bool => $entry['group'] === self::GROUP_PERSON));
    }

    /**
     * Le voci della barra laterale per gruppo; un gruppo vuoto non compare.
     *
     * @param list<array{path: string, label: string, short: string, icon: string, group: string, current: ?string}> $entries
     * @return list<array{key: string, entries: list<array{path: string, label: string, short: string, icon: string, group: string, current: ?string}>}>
     */
    public static function groups(array $entries): array
    {
        $groups = [];

        foreach (self::SIDEBAR_GROUPS as $group) {
            $own = array_values(array_filter(
                $entries,
                static fn (array $entry): bool => $entry['group'] === $group,
            ));

            if ($own !== []) {
                $groups[] = ['key' => $group, 'entries' => $own];
            }
        }

        return $groups;
    }

    /** Se una voce è la pagina aperta, il suo ramo o nessuna delle due. */
    public static function mark(string $entryPath, string $path): ?string
    {
        if ($entryPath === $path) {
            return self::CURRENT_PAGE;
        }

        return str_starts_with($path, $entryPath . '/') ? self::CURRENT_SECTION : null;
    }
}
