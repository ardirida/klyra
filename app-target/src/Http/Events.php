<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Core\ForbiddenError;
use Wf\Core\Response;
use Wf\Core\Routes;
use Wf\Data\EventLog;
use Wf\Domain\Activity;
use Wf\Domain\CalendarDate;
use Wf\View\Component;
use Wf\View\Formatter;

/**
 * Il registro delle azioni del proprio conto, in sola lettura.
 *
 * Aprirlo non lascia righe: chi entra con una sessione rubata non deve poter coprire il proprio ingresso.
 */
final class Events
{
    /** L'avviso per un filtro che non si legge. */
    private const NOTICE_ID = 'activity-notice';


    /** Riceve il contesto della richiesta: da lì vengono sessione, spazio, configurazione e database. */
    public function __construct(private readonly Context $context)
    {
    }

    /** L'elenco, con i filtri dell'indirizzo già applicati. */
    public function index(): Response
    {
        $this->context->streamHead();

        $writtenSince = $this->context->query(Routes::SINCE);
        $writtenUntil = $this->context->query(Routes::UNTIL);
        $since = Activity::boundary($writtenSince);
        $until = Activity::boundary($writtenUntil);
        $kind = Activity::kind($this->context->query(Routes::KIND));

        $page = $this->context->events()->pageOf(
            $this->identity(),
            $this->context->query(Routes::CURSOR),
            $since,
            $until,
            Activity::namesOf($kind),
        );

        return Response::html(Response::STATUS_OK, Response::view(__DIR__ . '/../View/activity.php', [
            'view' => $this->context->viewAttributes(),
            'colophon' => $this->context->colophon(),
            'title' => $this->context->text('activity.title'),
            'name' => $this->context->text('app.name'),
            'share' => $this->context->share(),
            'navigation' => $this->context->navigation(),
            'intro' => $this->context->text('activity.intro'),
            'notices' => $this->notices($writtenSince, $since, $writtenUntil, $until),
            'filters' => $this->filterCard($since, $until, $kind),
            'applied' => $this->appliedFilters($since, $until, $kind),
            'list' => $this->listCard($page, $since, $until, $kind),
            'more' => $page['next'] === null ? null : [
                'label' => $this->context->text('activity.more'),
                'path' => $this->listPath($since, $until, $kind, $page['next']),
            ],
            'backLabel' => $this->context->text('activity.back'),
            'backPath' => Routes::PROFILE,
        ]));
    }

    /**
     * L'avviso per una data scritta a mano che non si legge.
     *
     * @return list<string>
     */
    private function notices(?string $writtenSince, ?string $since, ?string $writtenUntil, ?string $until): array
    {
        $refused = ($writtenSince !== null && $writtenSince !== '' && $since === null)
            || ($writtenUntil !== null && $writtenUntil !== '' && $until === null);

        if (!$refused) {
            return [];
        }

        return [Component::render(Component::TOAST, [
            'id' => self::NOTICE_ID,
            'tone' => Component::TONE_DANGER,
            'title' => $this->context->text('notice.failed'),
            'text' => $this->context->text('activity.date.refused'),
            'dismissible' => true,
            'transient' => false,
            'close' => $this->context->text('toast.close'),
            'action' => null,
        ])];
    }

    /** Il modulo dei filtri, in lettura perché i valori restino nell'indirizzo. */
    private function filterCard(?string $since, ?string $until, ?string $kind): array
    {
        $choices = [['value' => '', 'label' => $this->context->text('activity.kind.all')]];

        foreach (Activity::KINDS as $value) {
            $choices[] = ['value' => $value, 'label' => $this->context->text('activity.kind.' . $value)];
        }

        return [
            'action' => Routes::ACTIVITY,
            'legend' => $this->context->text('activity.filter.legend'),
            'submit' => $this->context->text('activity.filter.submit'),
            'fields' => Component::fields([
                [Component::FIELD, $this->dateField('since', Routes::SINCE, $since)],
                [Component::FIELD, $this->dateField('until', Routes::UNTIL, $until)],
                [Component::FIELD, [
                    'id' => 'activity-kind',
                    'name' => Routes::KIND,
                    'label' => $this->context->text('activity.filter.kind'),
                    'type' => 'select',
                    'value' => $kind ?? '',
                    'hint' => null,
                    'error' => null,
                    'required' => false,
                    'disabled' => false,
                    'autocomplete' => null,
                    'inputmode' => null,
                    'maxlength' => null,
                    'options' => $choices,
                ]],
            ], $this->context->text('field.optional')),
        ];
    }

    /** I filtri attivi, che si tolgono uno per volta. */
    private function appliedFilters(?string $since, ?string $until, ?string $kind): string
    {
        $items = [];

        if ($since !== null) {
            $items[] = [
                'label' => $this->context->text('activity.applied.since', ['date' => (string) Formatter::date($since)]),
                'path' => $this->listPath(null, $until, $kind, null),
            ];
        }

        if ($until !== null) {
            $items[] = [
                'label' => $this->context->text('activity.applied.until', ['date' => (string) Formatter::date($until)]),
                'path' => $this->listPath($since, null, $kind, null),
            ];
        }

        if ($kind !== null) {
            $items[] = [
                'label' => $this->context->text('activity.applied.kind', ['kind' => $this->context->text('activity.kind.' . $kind)]),
                'path' => $this->listPath($since, $until, null, null),
            ];
        }

        return Component::render(Component::APPLIED_FILTERS, [
            'name' => $this->context->text('applied.name'),
            'id' => 'activity-applied',
            'items' => $items,
            'remove' => $this->context->text('applied.remove'),
            'clear' => [
                'label' => $this->context->text('activity.filter.clear'),
                'path' => Routes::ACTIVITY,
            ],
        ]);
    }

    /**
     * Un estremo dell'intervallo come campo del modulo, con la data già letta.
     *
     * @return array<string, mixed>
     */
    private function dateField(string $name, string $field, ?string $value): array
    {
        return [
            'id' => 'activity-' . $name,
            'name' => $field,
            'label' => $this->context->text('activity.filter.' . $name),
            'type' => 'date',
            'value' => $value ?? '',
            'hint' => null,
            'error' => null,
            'required' => false,
            'disabled' => false,
            'autocomplete' => null,
            'inputmode' => null,
            'maxlength' => CalendarDate::LENGTH,
            'options' => [],
        ];
    }

    /**
     * L'elenco, oppure il motivo per cui è vuoto.
     *
     * @param array{rows: list<array<string, mixed>>, next: string|null, size: int, reduced: bool} $page
     */
    private function listCard(array $page, ?string $since, ?string $until, ?string $kind): string
    {
        $filtered = $since !== null || $until !== null || $kind !== null;

        if ($page['rows'] === []) {
            $state = Activity::inverted($since, $until) ? 'inverted' : ($filtered ? 'filtered' : 'empty');

            return Component::render(Component::EMPTY_STATE, [
                'filtered' => $filtered,
                'title' => $this->context->text('activity.' . $state . '.title'),
                'text' => $this->context->text('activity.' . $state . '.text'),
                'action' => $filtered ? [
                    'label' => $this->context->text('activity.filter.clear'),
                    'path' => Routes::ACTIVITY,
                ] : [
                    'label' => $this->context->text('activity.empty.action'),
                    'path' => Routes::HOME,
                ],
            ]);
        }

        $rows = $this->eventRows($page);

        $table = Component::render(Component::TABLE, [
            'caption' => $this->context->text('activity.caption'),
            'captionHidden' => true,
            'numeric' => false,
            'columns' => [
                ['label' => $this->context->text('activity.column.when'), 'numeric' => false, 'sort' => ['path' => null, 'descending' => true]],
                ['label' => $this->context->text('activity.column.event'), 'numeric' => false],
                ['label' => $this->context->text('activity.column.outcome'), 'numeric' => false],
                ['label' => $this->context->text('activity.column.resource'), 'numeric' => false],
            ],
            'rows' => $rows,
        ]);

        return Component::render(Component::CARD, [
            'title' => $this->context->text('activity.list.title'),
            'level' => 2,
            'hidden' => false,
            'lead' => null,
            'body' => $table,
            'note' => $this->context->text('activity.list.note', ['number' => (string) EventLog::RETENTION_MONTHS]),
            'action' => null,
        ]);
    }

    /**
     * Le righe della tabella.
     *
     * @param array{rows: list<array<string, mixed>>, next: string|null, size: int, reduced: bool} $page
     * @return list<array{cells: list<string>, current: bool}>
     */
    private function eventRows(array $page): array
    {
        $rows = [];

        foreach ($page['rows'] as $row) {
            $rows[] = [
                'cells' => [
                    $this->whenText((string) $row['created_at']),
                    $this->eventText((string) $row['event']),
                    $this->context->text('activity.outcome.' . (string) $row['outcome']),
                    $row['resource_id'] === null
                        ? $this->context->text('activity.resource.none')
                        : (string) (int) $row['resource_id'],
                ],
                'current' => false,
            ];
        }

        return $rows;
    }

    /** Giorno e ora di una riga; un istante illeggibile si dice tale. */
    private function whenText(string $stamp): string
    {
        $day = Formatter::date($stamp);
        $clock = Activity::clock($stamp);

        if ($day === null || $clock === null) {
            return $this->context->text('activity.when.unknown');
        }

        return $this->context->text('activity.when', ['date' => $day, 'clock' => $clock]);
    }

    /** La frase del catalogo che descrive una riga. */
    private function eventText(string $event): string
    {
        return $this->context->text(
            'activity.event.' . (Activity::known($event) ? $event : Activity::UNKNOWN),
        );
    }

    /** L'indirizzo dell'elenco, con filtri e segnalibro. */
    private function listPath(?string $since, ?string $until, ?string $kind, ?string $cursor): string
    {
        $query = [];

        if ($since !== null) {
            $query[Routes::SINCE] = $since;
        }

        if ($until !== null) {
            $query[Routes::UNTIL] = $until;
        }

        if ($kind !== null) {
            $query[Routes::KIND] = $kind;
        }

        if ($cursor !== null) {
            $query[Routes::CURSOR] = $cursor;
        }

        return $query === [] ? Routes::ACTIVITY : Routes::ACTIVITY . '?' . http_build_query($query);
    }

    /** L'identità di chi chiede, controllata comunque. */
    private function identity(): int
    {
        $identity = $this->context->identity();

        if ($identity === null) {
            throw new ForbiddenError('Registro delle attività raggiunto senza identità.');
        }

        return $identity;
    }
}
