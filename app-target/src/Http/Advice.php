<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Core\ForbiddenError;
use Wf\Core\Response;
use Wf\Core\Routes;
use Wf\Data\Categories;
use Wf\Data\Recurring as RecurringStore;
use Wf\Domain\CalendarDate;
use Wf\Domain\Envelope;
use Wf\Domain\Money;
use Wf\Domain\Schedule;
use Wf\Security\Membership;
use Wf\View\Component;
use Wf\View\Formatter;
use Wf\View\Tips;

/** Come risparmiare: due conti fatti sui movimenti, poi i consigli per area. Legge e non scrive niente. */
final class Advice
{
    /** Riceve il contesto della richiesta: da lì vengono sessione, spazio, configurazione e database. */
    public function __construct(private readonly Context $context)
    {
    }

    /** La pagina dei consigli: la busta della settimana, le spese che non tornano ogni mese e i consigli per area. */
    public function page(): Response
    {
        $membership = $this->membership();
        $this->context->streamHead();

        $settings = $this->context->settings();
        $currency = $settings === null ? Money::DEFAULT_CURRENCY : $settings->currency();
        $today = CalendarDate::today($this->context->now());
        $store = new RecurringStore($this->context->database(), $membership);

        $envelope = Envelope::weekly($store->bucketGroups($today));
        $setAside = Envelope::setAside($this->dated($store->nonMonthlyOutgoing($today), $today), $today);

        return Response::html(Response::STATUS_OK, Response::view(__DIR__ . '/../View/advice.php', [
            'view' => $this->context->viewAttributes(),
            'colophon' => $this->context->colophon(),
            'title' => $this->context->text('advice.title'),
            'name' => $this->context->text('app.name'),
            'share' => $this->context->share(),
            'navigation' => $this->context->navigation(),
            'intro' => $this->context->text('advice.intro'),
            'indexLabel' => $this->context->text('advice.index'),
            'envelope' => $this->envelopeSection($envelope, $currency),
            'setAside' => $this->setAsideSection($setAside, $currency),
            'areas' => $this->areas(),
        ]));
    }

    /**
     * Le uscite non mensili con la prossima data, null quando i dati non bastano a calcolarla.
     *
     * @param list<array{id: int, name: string, amount: int, frequency: string, day: ?int, month: ?int, startsOn: ?string, endsOn: ?string}> $rows
     * @return list<array{id: int, name: string, amount: int, frequency: string, next: ?string}>
     */
    private function dated(array $rows, string $today): array
    {
        return array_map(
            static fn (array $row): array => [
                'id' => $row['id'],
                'name' => $row['name'],
                'amount' => $row['amount'],
                'frequency' => $row['frequency'],
                'next' => $row['day'] === null
                    ? null
                    : Schedule::nextCharge($today, $row['frequency'], $row['day'], $row['month'], $row['startsOn'], $row['endsOn']),
            ],
            $rows,
        );
    }

    /**
     * La busta della settimana: la cifra del lunedì, le categorie che la fanno e le regole che la tengono in piedi.
     *
     * @param array{wants: list<array{category: string, monthly: int, weekly: int}>, needs: list<array{category: string, monthly: int, weekly: int}>, monthly: int, weekly: int} $envelope
     * @return array{id: string, title: string, intro: string, empty: ?string, summary: ?string, wants: ?string, needsLead: string, needs: ?string, basis: string, glossary: string, rulesTitle: string, rules: list<string>}
     */
    private function envelopeSection(array $envelope, string $currency): array
    {
        $labels = $this->categoryLabels();
        $empty = $envelope['wants'] === []
            ? Component::render(Component::EMPTY_STATE, [
                'filtered' => false,
                'title' => $this->context->text('advice.envelope.empty.title'),
                'text' => $this->context->text('advice.envelope.empty.text'),
                'action' => ['label' => $this->context->text('advice.envelope.empty.action'), 'path' => Routes::MOVEMENTS . '#' . Recurring::CREATE_FORM],
            ])
            : null;

        $categoryTable = fn (array $rows, string $caption, ?int $total): string => Component::render(Component::TABLE, [
            'caption' => $caption,
            'captionHidden' => false,
            'numeric' => false,
            'columns' => [
                ['label' => $this->context->text('advice.envelope.column.category'), 'numeric' => false],
                ['label' => $this->context->text('advice.envelope.column.monthly'), 'numeric' => true],
                ['label' => $this->context->text('advice.envelope.column.weekly'), 'numeric' => true],
            ],
            'rows' => array_map(
                fn (array $row): array => ['cells' => [
                    $labels[$row['category']] ?? $row['category'],
                    $this->context->amount($row['monthly'], $currency),
                    $this->context->amount($row['weekly'], $currency),
                ], 'current' => false],
                $rows,
            ),
            'footer' => $total === null ? null : [
                $this->context->text('advice.envelope.total'),
                $this->context->amount($envelope['monthly'], $currency),
                $this->context->amount($total, $currency),
            ],
        ]);

        return [
            'id' => Tips::ENVELOPE_ANCHOR,
            'title' => $this->context->text('advice.envelope.title'),
            'intro' => $this->context->text('advice.envelope.intro'),
            'empty' => $empty,
            'summary' => $empty !== null ? null : $this->summary('advice.envelope.summary', [
                ['advice.envelope.weekly', $this->context->amount($envelope['weekly'], $currency)],
                ['advice.envelope.monthly', $this->context->amount($envelope['monthly'], $currency)],
            ]),
            'wants' => $empty !== null ? null : $categoryTable($envelope['wants'], $this->context->text('advice.envelope.wants'), $envelope['weekly']),
            'needsLead' => $this->context->text('advice.envelope.needs.lead'),
            'needs' => $envelope['needs'] === [] ? null : $categoryTable($envelope['needs'], $this->context->text('advice.envelope.needs'), null),
            'basis' => $this->context->text('advice.envelope.basis'),
            'glossary' => Component::render(...$this->context->glossary('weeklyEnvelope')),
            'rulesTitle' => $this->context->text('advice.envelope.rules.title'),
            'rules' => array_map(
                fn (string $rule): string => $this->context->text('advice.envelope.rule.' . $rule),
                ['monday', 'leftover', 'never', 'card', 'groceries'],
            ),
        ];
    }

    /**
     * Le spese che non arrivano ogni mese: la quota del mese, quello già da parte e l'elenco.
     *
     * @param array{rows: list<array{id: int, name: string, amount: int, frequency: string, next: ?string, monthly: int, reserve: ?int}>, monthly: int, reserve: int, unknown: int} $setAside
     * @return array{id: string, title: string, intro: string, empty: ?string, summary: ?string, list: ?string, unknown: ?string, basis: string, glossary: string}
     */
    private function setAsideSection(array $setAside, string $currency): array
    {
        $rows = $setAside['rows'];

        if ($rows === []) {
            return [
                'id' => Tips::SET_ASIDE_ANCHOR,
                'title' => $this->context->text('advice.setAside.title'),
                'intro' => $this->context->text('advice.setAside.intro'),
                'empty' => Component::render(Component::EMPTY_STATE, [
                    'filtered' => false,
                    'title' => $this->context->text('advice.setAside.empty.title'),
                    'text' => $this->context->text('advice.setAside.empty.text'),
                    'action' => ['label' => $this->context->text('advice.setAside.empty.action'), 'path' => Routes::MOVEMENTS . '#' . Recurring::CREATE_FORM],
                ]),
                'summary' => null,
                'list' => null,
                'unknown' => null,
                'basis' => $this->context->text('advice.setAside.basis'),
                'glossary' => Component::render(...$this->context->glossary('setAside')),
            ];
        }

        $known = count($rows) > $setAside['unknown'];

        $list = Component::render(Component::TABLE, [
            'caption' => $this->context->text('advice.setAside.caption'),
            'captionHidden' => false,
            'numeric' => false,
            'columns' => [
                ['label' => $this->context->text('advice.setAside.column.name'), 'numeric' => false],
                ['label' => $this->context->text('advice.setAside.column.frequency'), 'numeric' => false],
                ['label' => $this->context->text('advice.setAside.column.amount'), 'numeric' => true],
                ['label' => $this->context->text('advice.setAside.column.monthly'), 'numeric' => true],
                ['label' => $this->context->text('advice.setAside.column.next'), 'numeric' => false],
                ['label' => $this->context->text('advice.setAside.column.reserve'), 'numeric' => true],
            ],
            'rows' => array_map(
                fn (array $row): array => ['cells' => [
                    ['text' => $row['name'], 'path' => Routes::MOVEMENTS . '/' . $row['id']],
                    $this->context->text('movements.frequency.' . $row['frequency']),
                    $this->context->amount($row['amount'], $currency),
                    $this->context->amount($row['monthly'], $currency),
                    $row['next'] === null ? $this->context->text('advice.setAside.next.unknown') : (Formatter::date($row['next']) ?? $row['next']),
                    $row['reserve'] === null ? $this->context->text('advice.setAside.reserve.unknown') : $this->context->amount($row['reserve'], $currency),
                ], 'current' => false],
                $rows,
            ),
        ]);

        return [
            'id' => Tips::SET_ASIDE_ANCHOR,
            'title' => $this->context->text('advice.setAside.title'),
            'intro' => $this->context->text('advice.setAside.intro'),
            'empty' => null,
            'summary' => $this->summary('advice.setAside.summary', [
                ['advice.setAside.monthly', $this->context->amount($setAside['monthly'], $currency)],
                ['advice.setAside.reserve', $known ? $this->context->amount($setAside['reserve'], $currency) : $this->context->text('advice.setAside.reserve.unknown')],
            ]),
            'list' => $list,
            'unknown' => $setAside['unknown'] === 0 ? null : $this->context->plural('advice.setAside.undated', $setAside['unknown']),
            'basis' => $this->context->text('advice.setAside.basis'),
            'glossary' => Component::render(...$this->context->glossary('setAside')),
        ];
    }

    /**
     * Una tabella di due colonne, la voce e il suo valore, che si legge per righe.
     *
     * @param list<array{0: string, 1: string}> $rows chiave del catalogo della voce e valore già scritto
     */
    private function summary(string $caption, array $rows): string
    {
        return Component::readByRow(Component::render(Component::TABLE, [
            'caption' => $this->context->text($caption),
            'captionHidden' => true,
            'numeric' => false,
            'columns' => [
                ['label' => $this->context->text('advice.column.field'), 'numeric' => false],
                ['label' => $this->context->text('advice.column.value'), 'numeric' => false],
            ],
            'rows' => array_map(
                fn (array $row): array => ['cells' => [$this->context->text($row[0]), $row[1]], 'current' => false],
                $rows,
            ),
        ]), false);
    }

    /**
     * Le aree dei consigli, nell'ordine della pagina.
     *
     * @return list<array{id: string, title: string, intro: string, ordered: bool, tips: list<array{title: string, text: string, link: ?array{label: string, path: string}}>}>
     */
    private function areas(): array
    {
        $areas = [];

        foreach (Tips::AREAS as $area => $tips) {
            $areas[] = [
                'id' => Tips::anchorOf($area),
                'title' => $this->context->text(Context::ADVICE_AREA_TEXT . $area . '.title'),
                'intro' => $this->context->text(Context::ADVICE_AREA_TEXT . $area . '.intro'),
                'ordered' => $area === Tips::ORDERED_AREA,
                'tips' => array_map(
                    function (string $tip) use ($area): array {
                        $key = Context::ADVICE_TEXT . $area . '.' . $tip;
                        $path = Tips::LINKS[$area . '.' . $tip] ?? null;

                        return [
                            'title' => $this->context->text($key . '.title'),
                            'text' => $this->context->text($key . '.text'),
                            'link' => $path === null ? null : ['label' => $this->context->text($key . '.link'), 'path' => $path],
                        ];
                    },
                    $tips,
                ),
            ];
        }

        return $areas;
    }

    /**
     * Il nome di ogni categoria, dal suo codice.
     *
     * @return array<string, string>
     */
    private function categoryLabels(): array
    {
        $labels = [];

        foreach ((new Categories($this->context->database()))->listed() as $category) {
            $labels[$category['code']] = $category['label'];
        }

        return $labels;
    }

    /** L'appartenenza di chi guarda, controllata comunque. */
    private function membership(): Membership
    {
        $membership = $this->context->membership();

        if ($membership === null) {
            throw new ForbiddenError('Consigli per risparmiare raggiunti senza appartenenza.');
        }

        return $membership;
    }
}
