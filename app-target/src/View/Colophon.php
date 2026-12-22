<?php
declare(strict_types=1);

namespace Wf\View;

use Wf\Core\Routes;

/** Il piè di pagina, raggiungibile da ogni schermata. Pura, così la usa anche la pagina di errore. */
final class Colophon
{
    /** Le sole chiavi del catalogo che il piè di pagina usa. */
    public const LABEL = 'colophon.label';
    public const NOTICE = 'colophon.notice';
    public const STATEMENT = 'colophon.statement';
    public const HELP = 'nav.help';
    public const TERMS = 'colophon.terms';

    /** Il nome del prodotto, al posto dei dati di chi fornisce il servizio quando mancano. */
    public const PRODUCT = 'app.name';

    /**
     * Le voci del piè di pagina con il nome della regione.
     *
     * @param array<string, string> $catalog
     * @param string $operator i dati di chi fornisce il servizio, già composti
     * @return array{label: string, operator: string, entries: list<array{path: string, label: string}>}
     */
    public static function of(array $catalog, string $operator = ''): array
    {
        return [
            'label' => $catalog[self::LABEL] ?? '',
            'operator' => $operator !== '' ? $operator : ($catalog[self::PRODUCT] ?? ''),
            'entries' => [
                ['path' => Routes::NOTICE, 'label' => $catalog[self::NOTICE] ?? ''],
                ['path' => Routes::TERMS, 'label' => $catalog[self::TERMS] ?? ''],
                ['path' => Routes::STATEMENT, 'label' => $catalog[self::STATEMENT] ?? ''],
                ['path' => Routes::HELP, 'label' => $catalog[self::HELP] ?? ''],
            ],
        ];
    }
}
