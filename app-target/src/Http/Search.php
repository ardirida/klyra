<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Core\ForbiddenError;
use Wf\Core\Response;
use Wf\Core\Routes;
use Wf\Data\Accounts;
use Wf\Data\Goals;
use Wf\Data\Recurring;
use Wf\Domain\Money;
use Wf\Domain\Search as Term;
use Wf\Security\Membership;
use Wf\View\Component;

/**
 * La ricerca unica: conti, movimenti e obiettivi il cui nome comincia con il testo.
 *
 * Il testo sta nell'indirizzo, quindi la pagina si ricarica uguale e si salva fra i segnalibri.
 * Si cerca sull'inizio del nome perché è la forma che gli indici sanno servire.
 */
final class Search
{
    /** Le tre cose che si cercano, nell'ordine della pagina. */
    private const ACCOUNTS = SearchKind::Accounts->value;
    private const MOVEMENTS = SearchKind::Movements->value;
    private const GOALS = SearchKind::Goals->value;
    private const KINDS = [self::ACCOUNTS, self::MOVEMENTS, self::GOALS];

    /** Riceve il contesto della richiesta: da lì vengono sessione, spazio, configurazione e database. */
    public function __construct(private readonly Context $context)
    {
    }

    /** Il campo e, se c'è un testo, i risultati. */
    public function index(): Response
    {
        $this->context->streamHead();

        $written = Term::tidy($this->context->query(Routes::SEARCH_TEXT) ?? '');
        $searchable = Term::searchable($written);
        $results = $searchable ? $this->results($written) : [];

        return Response::html(Response::STATUS_OK, Response::view(__DIR__ . '/../View/search.php', [
            'view' => $this->context->viewAttributes(),
            'colophon' => $this->context->colophon(),
            'title' => $this->context->text('search.title'),
            'name' => $this->context->text('app.name'),
            'share' => $this->context->share(),
            'navigation' => $this->context->navigation(),
            'intro' => $this->context->text('search.intro'),
            'form' => [
                'action' => Routes::SEARCH,
                'submit' => $this->context->text('search.submit'),
                'fields' => Component::fields([
                    [Component::FIELD, [
                        'id' => 'search-text',
                        'name' => Routes::SEARCH_TEXT,
                        'label' => $this->context->text('search.field.label'),
                        'type' => 'search',
                        'value' => $written,
                        'hint' => $this->context->text('search.field.hint', ['number' => (string) Term::TERM_MIN]),
                        'error' => $written !== '' && !$searchable
                            ? $this->context->text('search.field.short', ['number' => (string) Term::TERM_MIN])
                            : null,
                        'required' => true,
                        'disabled' => false,
                        'autocomplete' => 'off',
                        'inputmode' => null,
                        'enterkeyhint' => 'search',
                        'maxlength' => Term::TERM_MAX,
                        'options' => [],
                    ]],
                ], $this->context->text('field.optional')),
            ],
            'term' => $searchable ? $written : null,
            'summary' => $searchable ? $this->summary($results, $written) : null,
            'cards' => $searchable ? $this->cards($results, $written) : [],
        ]));
    }

    /**
     * Le tre letture, con una riga in più per sapere se c'è altro senza contare.
     *
     * @return array<string, array{rows: list<array<string, mixed>>, more: bool}>
     */
    private function results(string $written): array
    {
        $prefix = Term::prefix($written);
        $limit = Term::PER_KIND_MAX + 1;
        $membership = $this->membership();
        $database = $this->context->database();

        $found = [
            self::ACCOUNTS => (new Accounts($database, $membership))->search($prefix, $limit),
            self::MOVEMENTS => (new Recurring($database, $membership))->search($prefix, $limit),
            self::GOALS => (new Goals($database, $membership))->search($prefix, $limit),
        ];

        $results = [];

        foreach ($found as $kind => $rows) {
            $results[$kind] = [
                'rows' => array_slice($rows, 0, Term::PER_KIND_MAX),
                'more' => count($rows) > Term::PER_KIND_MAX,
            ];
        }

        return $results;
    }

    /**
     * La frase sopra i risultati: quante cose portano quel nome.
     *
     * @param array<string, array{rows: list<array<string, mixed>>, more: bool}> $results
     */
    private function summary(array $results, string $written): string
    {
        $count = 0;
        $more = false;

        foreach ($results as $result) {
            $count += count($result['rows']);
            $more = $more || $result['more'];
        }

        if ($count === 0) {
            return $this->context->text('search.summary.none', ['term' => $written]);
        }

        if ($more) {
            return $this->context->text('search.summary.more', ['number' => (string) $count, 'term' => $written]);
        }

        return $this->context->text($count === 1 ? 'search.summary.one' : 'search.summary.many', [
            'number' => (string) $count,
            'term' => $written,
        ]);
    }

    /**
     * Le tre schede, una per cosa cercata. Una scheda vuota resta e dice che non c'è niente.
     *
     * @param array<string, array{rows: list<array<string, mixed>>, more: bool}> $results
     * @return list<string>
     */
    private function cards(array $results, string $written): array
    {
        $cards = [];

        foreach (self::KINDS as $kind) {
            $result = $results[$kind];
            $body = $result['rows'] === []
                ? Component::render(Component::EMPTY_STATE, [
                    'filtered' => true,
                    'title' => $this->context->text('search.' . $kind . '.empty.title'),
                    'text' => $this->context->text('search.' . $kind . '.empty.text', ['term' => $written]),
                    'action' => ['label' => $this->context->text('search.empty.action'), 'path' => '#search-text'],
                ])
                : $this->table($kind, $result['rows']);

            $cards[] = Component::render(Component::CARD, [
                'title' => $this->context->text('search.' . $kind . '.title'),
                'level' => 2,
                'hidden' => false,
                'lead' => null,
                'body' => $body,
                'note' => $result['more']
                    ? $this->context->text('search.more', ['number' => (string) Term::PER_KIND_MAX])
                    : null,
                'action' => null,
            ]);
        }

        return $cards;
    }

    /**
     * La tabella con nome, importo e stato.
     *
     * @param list<array<string, mixed>> $rows
     */
    private function table(string $kind, array $rows): string
    {
        $currency = $this->currency();
        $lines = [];

        foreach ($rows as $row) {
            $lines[] = [
                'cells' => [
                    ['text' => (string) $row['name'], 'path' => $this->pathOf($kind, (int) $row['id'])],
                    $this->context->amount(
                        (int) ($row[$kind === self::ACCOUNTS ? 'balance_cents' : 'amount_cents']),
                        $kind === self::ACCOUNTS ? (string) $row['currency'] : $currency,
                    ),
                    $this->stateOf($kind, $row),
                ],
                'current' => false,
            ];
        }

        return Component::render(Component::TABLE, [
            'caption' => $this->context->text('search.' . $kind . '.caption'),
            'captionHidden' => true,
            'numeric' => false,
            'columns' => [
                ['label' => $this->context->text('search.column.name'), 'numeric' => false],
                ['label' => $this->context->text('search.column.' . ($kind === self::ACCOUNTS ? 'balance' : 'amount')), 'numeric' => true],
                ['label' => $this->context->text('search.column.state'), 'numeric' => false],
            ],
            'rows' => $lines,
        ]);
    }

    /** L'indirizzo della scheda di una riga. */
    private function pathOf(string $kind, int $id): string
    {
        return match ($kind) {
            self::ACCOUNTS => Routes::ACCOUNTS . '/' . $id,
            self::MOVEMENTS => Routes::MOVEMENTS . '/' . $id,
            default => Routes::GOALS . '/' . $id,
        };
    }

    /**
     * Lo stato di una riga, con le parole del suo elenco.
     *
     * @param array<string, mixed> $row
     */
    private function stateOf(string $kind, array $row): string
    {
        return match ($kind) {
            self::ACCOUNTS => $this->context->text($row['archived'] ? 'search.accounts.archived' : 'search.accounts.open'),
            self::MOVEMENTS => $this->context->text('search.movements.state', [
                'direction' => $this->context->text('movements.direction.' . (string) $row['direction']),
                'status' => $this->context->text('movements.status.' . (string) $row['status']),
            ]),
            default => $this->context->text('goals.status.' . (string) $row['status']),
        };
    }

    /** La valuta dello spazio. */
    private function currency(): string
    {
        $settings = $this->context->settings();

        return $settings === null ? Money::DEFAULT_CURRENCY : $settings->currency();
    }

    /** L'appartenenza di chi cerca; il controllo resta anche se la rotta è già riservata. */
    private function membership(): Membership
    {
        $membership = $this->context->membership();

        if ($membership === null) {
            throw new ForbiddenError('Ricerca raggiunta senza appartenenza.');
        }

        return $membership;
    }
}
