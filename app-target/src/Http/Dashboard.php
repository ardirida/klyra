<?php
declare(strict_types=1);

namespace Wf\Http;

use Throwable;
use Wf\Core\FileCache;
use Wf\Core\ForbiddenError;
use Wf\Core\Logger;
use Wf\Core\Response;
use Wf\Core\Routes;
use Wf\Data\Accounts as AccountStore;
use Wf\Data\Freshness;
use Wf\Data\Labels;
use Wf\Data\Onboarding;
use Wf\Data\Recurring as RecurringStore;
use Wf\Data\Settings as SettingsStore;
use Wf\Data\Users;
use Wf\Data\WealthHistory;
use Wf\Domain\Budget;
use Wf\Domain\CalendarDate;
use Wf\Domain\Frequency;
use Wf\Domain\Label;
use Wf\Domain\Liquidity;
use Wf\Domain\Money;
use Wf\Domain\MonteCarlo;
use Wf\Domain\Movement;
use Wf\Domain\Projection;
use Wf\Domain\Schedule;
use Wf\Domain\Series;
use Wf\Domain\Variation;
use Wf\Security\Membership;
use Wf\Security\Permissions;
use Wf\View\Board;
use Wf\View\Chart;
use Wf\View\Component;
use Wf\View\Curve;
use Wf\View\Formatter;

/**
 * Il quadro: quanto c'è, quanto si muove e quanto a lungo regge.
 *
 * Ogni numero dice quanto è cambiato nella finestra scelta. Un valore che non si calcola dice perché.
 */
final class Dashboard
{
    /** Le scadenze mostrate prima di rimandare all'elenco. */
    public const UPCOMING_MAX = 4;

    /** I conti mostrati prima di rimandare all'elenco. */
    public const ACCOUNTS_MAX = 6;

    /** L'orizzonte massimo della proiezione, in anni; più in là si usano gli scenari. */
    public const PROJECTION_YEARS = 10;

    /** L'orizzonte in mesi, come lo riceve il modello. */
    public const PROJECTION_MONTHS = self::PROJECTION_YEARS * Frequency::MONTHS;

    /** Le storie simulate per la fascia; il risultato si tiene da parte finché i dati non cambiano. */
    public const PROJECTION_PATHS = 1000;

    /** Quanto resta una fascia nel deposito condiviso, in secondi: la chiave cambia già con i dati. */
    public const PROJECTION_TTL_SECONDS = 86400;

    /** Gli intervalli della proiezione, in anni: cambiarlo non ricalcola. */
    public const PROJECTION_SPANS = [1, 3, 5, 10];

    /** Il nome dell'intervallo nell'indirizzo. */
    public const PROJECTION_SPAN = 'span';

    /** L'identificativo della fila degli intervalli. */
    public const PROJECTION_SPAN_ID = 'projection-span';

    /** Il frammento della scheda della proiezione, a cui riporta ogni scelta di intervallo. */
    public const PROJECTION_CARD_ID = 'projection';

    /** Il nome della simulazione nella cache, con la revisione del motore. */
    public const PROJECTION_CALCULATION = 'wealthBand/' . MonteCarlo::REVISION;

    /** Il nome della finestra delle variazioni nell'indirizzo. */
    public const PERIOD = 'periodo';

    /** Il riquadro del disegno della proiezione, in unità del disegno. */
    private const AREA_WIDTH = 820;
    private const AREA_HEIGHT = 220;
    private const AREA_TOP = 10;
    private const AREA_BOTTOM = 200;

    /** Le righe orizzontali della griglia della proiezione. */
    private const AREA_GRID = [40, 84, 128, 172];

    /** Il riquadro della linea dell'andamento nella scheda madre. */
    private const TREND_WIDTH = 120;
    private const TREND_HEIGHT = 28;
    private const TREND_TOP = 3;
    private const TREND_BOTTOM = 23;

    /** Le quattro tinte dei conti, per posizione; poi ricominciano. */
    private const ACCOUNT_TONES = ['cyan', 'violet', 'amber', 'green'];

    /** Le tinte dei tre gruppi della ripartizione e quella dei risparmi sul conto. */
    private const BUCKET_TONES = [Budget::NEEDS => 'violet', Budget::WANTS => 'cyan', Budget::SAVINGS => 'green'];
    private const REST_TONE = 'greenSoft';

    /**
     * Le tacche della barra della regola, in percento del reddito.
     *
     * @var list<int>
     */
    private const RULE_TICKS = [50, 80];

    /** Il nome del disegno della forma dell'anno nella pagina. */
    private const SEASON_CHART = 'dashboard-season';

    /** Riceve il contesto della richiesta: da lì vengono sessione, spazio, configurazione e database. */
    public function __construct(private readonly Context $context)
    {
    }

    /** Il quadro intero, calcolato a ogni richiesta. */
    public function show(): Response
    {
        $membership = $this->membership();
        $this->context->streamHead();

        $currency = $this->currency();
        $settings = $this->context->settings();
        $plan = $settings === null
            ? ['income' => 0, 'payments' => 0, 'months' => 0]
            : $settings->plan();

        $accounts = new AccountStore($this->context->database(), $membership);
        $recurring = new RecurringStore($this->context->database(), $membership);
        $figures = $this->figures($accounts, $recurring, $plan, $currency);
        $wealth = $figures['wealth'];
        $monthly = $figures['monthly'];
        $period = $this->period();
        $history = $this->history($membership, $currency, $wealth, $period);

        $spending = $this->spending($recurring);

        $built = [
            Board::PROJECTION => $this->projectionCard($wealth, $monthly, $plan, $spending, $this->projectionSpan()),
            Board::ACCOUNTS => $this->accountsCard($accounts, $wealth, $currency),
            Board::RULE => $this->ruleCard($figures['rule'], $figures['buckets'], $figures['income'], (int) $figures['net'], $currency),
            Board::UPCOMING => $this->upcomingCard($recurring, $currency),
            Board::FLOW => $this->flowCard($monthly, $figures['declared'], $plan, $figures['income'], $figures['net']),
            Board::SEASON => $this->seasonCard($spending, $currency),
            Board::LABELS => $this->labelsCard($currency),
        ];

        $needsCount = (int) $figures['buckets']['counts'][Budget::NEEDS];
        $hero = $this->hero($wealth, $figures['runway'], $needsCount, $currency, $history, $period);
        $fund = ['emergency' => $figures['emergency'], 'months' => $plan['months'], 'essentialCount' => $needsCount];
        $indicators = $this->indicators($figures, $fund, $history['then'], $period);

        $twin = Budget::salaryTwin($recurring->currentIncoming(CalendarDate::today($this->context->now())), $plan['income'], $plan['payments']);

        return Response::html(Response::STATUS_OK, $this->page($membership, $hero, $indicators, $built, $period, $twin));
    }

    /**
     * I numeri del quadro, calcolati una volta.
     *
     * @param array{income: int, payments: int, months: int} $plan
     * @return array<string, mixed>
     */
    private function figures(AccountStore $accounts, RecurringStore $recurring, array $plan, string $currency): array
    {
        $groups = $accounts->groups();
        $wealth = Liquidity::wealth($groups, $currency);
        $today = CalendarDate::today($this->context->now());
        $monthly = Movement::monthly($recurring->monthlyGroups($today));
        $buckets = Budget::buckets($recurring->bucketGroups($today));

        $monthly['changes'] = Movement::changes($recurring->changing($today), $today, self::PROJECTION_MONTHS);

        $monthly['kept'] = (int) $buckets['kept'];
        $monthly['contribution'] = (int) $buckets['invested'];

        $flow = Budget::monthlyFlow($plan['income'], $plan['payments'], (int) $monthly['incomingShare'], (int) $monthly['total']);
        $declared = $flow['salary'];
        $income = $flow['income'];
        $net = $flow['net'];

        $needs = (int) $buckets['totals'][Budget::NEEDS];
        $setAside = (int) $buckets['totals'][Budget::SAVINGS];
        $runway = Liquidity::runwayMonths($wealth['available'], $needs);
        $emergency = Budget::emergency($wealth['available'], $needs, $plan['months'], $net + (int) $buckets['kept']);
        $rule = Budget::rule(Budget::ruleTotals($buckets['totals'], $net), $income);
        $rate = Budget::savingsRate($income, Budget::monthlySaving($net, $setAside));

        return [
            'groups' => $groups,
            'wealth' => $wealth,
            'monthly' => $monthly,
            'buckets' => $buckets,
            'declared' => $declared,
            'income' => $income,
            'net' => $net,
            'runway' => $runway,
            'emergency' => $emergency,
            'rule' => $rule,
            'rate' => $rate,
        ];
    }

    /** La finestra delle variazioni scelta nell'indirizzo, o quella di partenza. */
    private function period(): string
    {
        $chosen = $this->context->query(self::PERIOD);

        return $chosen !== null && Variation::known($chosen) ? $chosen : Variation::DEFAULT_PERIOD;
    }

    /**
     * La fotografia di confronto e i punti della linea dell'andamento, quando ci sono.
     *
     * @param array<string, mixed> $wealth
     * @return array{then: ?array{day: string, total: int, available: int, net: int, essential: int}, trend: list<int>}
     */
    private function history(Membership $membership, string $currency, array $wealth, string $period): array
    {
        $today = CalendarDate::today($this->context->now());
        $store = new WealthHistory($this->context->database(), $membership);
        $then = $store->at(Variation::start($today, $period), $currency);
        $from = Schedule::afterMonths($today, -(Variation::TREND_POINTS + 1)) ?? $today;
        $rows = array_map(
            static fn (array $row): array => ['day' => $row['day'], 'value' => $row['total']],
            $store->recent($from, $currency),
        );

        return [
            'then' => $then,
            'trend' => Variation::trend($rows, $today, (int) $wealth['total']),
        ];
    }

    /**
     * La pagina del quadro, con le schede nell'ordine scelto da chi guarda.
     *
     * @param array<string, mixed>       $hero
     * @param list<array<string, mixed>> $indicators
     * @param array<string, array<string, mixed>> $built
     * @param array{id: int, name: string, amount: int, frequency: string}|null $twin l'entrata che somiglia allo stipendio
     */
    private function page(Membership $membership, array $hero, array $indicators, array $built, string $period, ?array $twin = null): string
    {
        $navigation = $this->context->navigation();
        $navigation['period'] = $this->periodChoices($period);

        return Response::view(__DIR__ . '/../View/dashboard.php', [
            'view' => $this->context->viewAttributes(),
            'colophon' => $this->context->colophon(),
            'title' => $this->context->text('dashboard.title'),
            'name' => $this->context->text('app.name'),
            'share' => $this->context->share(),
            'navigation' => $navigation,
            'heading' => $this->heading(),
            'intro' => $this->context->text('dashboard.intro'),
            'notices' => array_merge($this->notices(), $this->salaryNotice($twin), $this->balancesNotice()),
            'samples' => $this->samplesNote($membership),
            'hero' => $hero,
            'indicators' => $indicators,
            'cards' => array_values(array_filter(
                array_map(
                    static fn (string $name): array => $built[$name],
                    (new Users($this->context->database()))->boardOrderOf($this->identity()),
                ),
                static fn (array $card): bool => $card !== [],
            )),
        ]);
    }

    /**
     * La fila delle finestre delle variazioni, che conserva l'intervallo della proiezione.
     *
     * @return array{label: string, choices: list<array{label: string, path: string, current: bool}>}
     */
    private function periodChoices(string $period): array
    {
        $span = $this->context->query(self::PROJECTION_SPAN);
        $choices = [];

        foreach (Variation::PERIODS as $choice) {
            $query = array_filter([
                self::PERIOD => $choice === Variation::DEFAULT_PERIOD ? null : $choice,
                self::PROJECTION_SPAN => $span,
            ], static fn (?string $value): bool => $value !== null);

            $choices[] = [
                'label' => $this->context->text('dashboard.period.' . $choice),
                'path' => Routes::HOME . ($query === [] ? '' : '?' . http_build_query($query)),
                'current' => $choice === $period,
            ];
        }

        return ['label' => $this->context->text('dashboard.period.legend'), 'choices' => $choices];
    }

    /** L'intervallo della proiezione scelto nell'indirizzo; se manca vale il massimo. */
    private function projectionSpan(): int
    {
        $chosen = $this->context->query(self::PROJECTION_SPAN);

        return $chosen === null ? self::PROJECTION_YEARS : (int) $chosen;
    }

    /** Il saluto con il nome, letto a ogni richiesta. */
    private function heading(): string
    {
        $person = (new Users($this->context->database()))->nameOf($this->identity());
        $greeting = $this->context->text('dashboard.greeting');

        return $person === '' ? $greeting : $greeting . ', ' . $person;
    }

    /**
     * Gli avvisi dell'avvio guidato e della rimozione degli esempi.
     *
     * @return list<string>
     */
    private function notices(): array
    {
        $text = match ($this->context->query(Routes::OUTCOME)) {
            Routes::STARTED => $this->context->text('dashboard.started'),
            Routes::UPROOTED => $this->context->text('dashboard.uprooted'),
            default => null,
        };

        if ($text === null) {
            return [];
        }

        return [Component::render(Component::TOAST, [
            'id' => 'dashboard-notice',
            'tone' => Component::TONE_SUCCESS,
            'title' => $this->context->text('notice.done'),
            'text' => $text,
            'dismissible' => true,
            'transient' => true,
            'close' => $this->context->text('toast.close'),
            'action' => null,
        ])];
    }

    /**
     * L'invito ad aggiornare i saldi quando un conto non è guardato da più di un mese.
     *
     * @return list<string>
     */
    private function balancesNotice(): array
    {
        $membership = $this->membership();

        if (!$membership->allows(Permissions::ACCOUNTS_WRITE)) {
            return [];
        }

        $listed = (new AccountStore($this->context->database(), $membership))->listed(Accounts::BALANCES_MAX);
        $stale = count(Liquidity::staleOf($listed, CalendarDate::today($this->context->now())));

        if ($stale === 0) {
            return [];
        }

        return [Component::render(Component::TOAST, [
            'id' => 'dashboard-balances',
            'tone' => Component::TONE_WARNING,
            'title' => $this->context->text('notice.attention'),
            'text' => $this->context->plural('dashboard.balances.stale', $stale, ['days' => (string) Liquidity::STALE_DAYS]),
            'dismissible' => true,
            'transient' => false,
            'close' => $this->context->text('toast.close'),
            'action' => [
                'label' => $this->context->text('dashboard.balances.open'),
                'path' => Routes::ACCOUNTS . '#account-balances',
            ],
        ])];
    }

    /**
     * L'avviso di un'entrata che somiglia allo stipendio e lo farebbe contare due volte.
     *
     * @param array{id: int, name: string, amount: int, frequency: string}|null $twin
     * @return list<string>
     */
    private function salaryNotice(?array $twin): array
    {
        if ($twin === null) {
            return [];
        }

        return [Component::render(Component::TOAST, [
            'id' => 'dashboard-salary',
            'tone' => Component::TONE_WARNING,
            'title' => $this->context->text('notice.attention'),
            'text' => $this->context->text('dashboard.salary.twin', ['name' => $twin['name']]),
            'dismissible' => true,
            'transient' => false,
            'close' => $this->context->text('toast.close'),
            'action' => [
                'label' => $this->context->text('dashboard.salary.open'),
                'path' => Routes::MOVEMENTS . '/' . $twin['id'],
            ],
        ])];
    }

    /**
     * La riga che segnala le righe di esempio, escluse dai numeri della pagina.
     *
     * @return array{text: string, label: string, path: string}|null
     */
    private function samplesNote(Membership $membership): ?array
    {
        $counts = (new Onboarding($this->context->database(), $membership))->counts();

        if (array_sum($counts) === 0) {
            return null;
        }

        return [
            'text' => $this->context->text('dashboard.samples.text'),
            'label' => $this->context->text('dashboard.samples.link'),
            'path' => Routes::START,
        ];
    }

    /**
     * La scheda madre: patrimonio, variazione, andamento e divisione fra disponibile e non. Con gli importi nascosti variazione e linea non compaiono.
     *
     * @param array<string, mixed> $wealth
     * @param array{then: ?array<string, int|string>, trend: list<int>} $history
     * @return array<string, mixed>
     */
    private function hero(array $wealth, ?int $runway, int $essentialCount, string $currency, array $history, string $period): array
    {
        $total = (int) $wealth['total'];
        $available = (int) $wealth['available'];
        [$major, $minor] = $this->split($total, $currency);
        $concealed = $this->context->concealed();
        $then = $history['then'];
        $change = null;

        if (!$concealed && $then !== null) {
            $share = Variation::change($total, (int) $then['total'])['share'];

            if ($share !== null) {
                $change = ['text' => $this->context->text('dashboard.change.share', [
                    'number' => $this->signedShare($share),
                    'window' => $this->context->text('dashboard.window.' . $period),
                ])];
            }
        }

        $trend = null;

        if (!$concealed && count($history['trend']) >= 2) {
            $values = $history['trend'];
            $trend = [
                'width' => self::TREND_WIDTH,
                'height' => self::TREND_HEIGHT,
                'path' => Curve::polyline(
                    Curve::spread(count($values), self::TREND_WIDTH),
                    Curve::heights($values, min($values), max($values), self::TREND_TOP, self::TREND_BOTTOM),
                ),
                'label' => $this->context->plural('dashboard.trend.label', count($values) - 1),
            ];
        }

        return [
            'label' => $this->context->text('dashboard.indicator.wealth'),
            'major' => $major,
            'minor' => $minor,
            'glyphs' => Formatter::splitGlyphs($major, $minor),
            'change' => $change,
            'trend' => $trend,
            'share' => $total > 0 ? intdiv(Budget::share(max(0, min($available, $total)), $total) * Budget::WHOLE, Budget::BASIS) : null,
            'rows' => [
                ['label' => $this->context->text('dashboard.wealth.available'), 'text' => $this->figure($available)],
                ['label' => $this->context->text('dashboard.wealth.locked'), 'text' => $this->figure((int) $wealth['locked'])],
            ],
            'note' => $runway === null
                ? $this->context->text('dashboard.wealth.note.missing')
                : $this->context->text('dashboard.wealth.note', [
                    'months' => $this->context->plural('dashboard.span', $runway),
                    'items' => $this->context->plural('dashboard.essentials', $essentialCount),
                ]),
        ];
    }

    /**
     * I quattro indicatori accanto alla scheda madre.
     *
     * @param array<string, mixed> $figures
     * @param array{emergency: array<string, mixed>, months: int, essentialCount: int} $fund
     * @param array<string, int|string|null>|null $then
     * @return list<array<string, mixed>>
     */
    private function indicators(array $figures, array $fund, ?array $then, string $period): array
    {
        $currency = $this->currency();
        $net = (int) $figures['net'];
        $runway = $figures['runway'];
        $rate = $figures['rate'];
        $window = $this->context->text('dashboard.window.' . $period);
        $concealed = $this->context->concealed();

        [$netMajor, $netMinor] = $this->split($net, $currency);
        $netChange = null;

        if (!$concealed && $then !== null) {
            $delta = $net - (int) $then['net'];
            $netChange = [
                'text' => $this->context->text('dashboard.change.amount', ['number' => $this->signedAmount($delta), 'window' => $window]),
                'tone' => $this->tone($delta),
            ];
        }

        $indicators = [[
            'label' => $this->context->text('dashboard.indicator.net'),
            'major' => $netMajor,
            'minor' => $netMinor,
            'glyphs' => Formatter::splitGlyphs($netMajor, $netMinor),
            'text' => $this->context->amount($net, $currency),
            'size' => 'xl',
            'change' => $netChange,
            'share' => null,
            'meter' => 'brand',
            'note' => null,
            'detail' => $this->detail('dashboard.indicator.net', $this->context->text('dashboard.indicator.net.note')),
        ]];

        if ($runway === null) {
            $indicators[] = $this->missing('dashboard.indicator.runway', 'dashboard.indicator.runway.missing', 'xl');
        } else {
            $runwayChange = null;
            $before = $then === null || ($then['needs'] ?? null) === null
                ? null
                : Liquidity::runwayMonths((int) $then['available'], (int) $then['needs']);

            if ($before !== null) {
                $runwayChange = [
                    'text' => $this->context->text('dashboard.change.count', [
                        'number' => ($runway - $before > 0 ? '+' : '') . (string) ($runway - $before),
                        'window' => $window,
                    ]),
                    'tone' => $this->tone($runway - $before),
                ];
            }

            $indicators[] = [
                'label' => $this->context->text('dashboard.indicator.runway'),
                'major' => (string) $runway,
                'minor' => $this->context->text('dashboard.unit.' . ($runway === 1 ? 'month' : 'months')),
                'glyphs' => Formatter::GLYPH_FLOOR,
                'text' => $this->context->plural('dashboard.months', $runway, ['number' => (string) $runway]),
                'size' => 'xl',
                'change' => $runwayChange,
                'share' => null,
                'meter' => 'brand',
                'note' => null,
                'detail' => $this->detail('dashboard.indicator.runway', $this->context->text('dashboard.wealth.note', [
                    'months' => $this->context->plural('dashboard.span', $runway),
                    'items' => $this->context->plural('dashboard.essentials', $fund['essentialCount']),
                ])),
            ];
        }

        $emergency = $fund['emergency'];
        $state = (string) $emergency['state'];

        $indicators[] = $state === Budget::UNKNOWN
            ? $this->missing('dashboard.fund.title', 'dashboard.fund.empty.text', 'l')
            : $this->fundIndicator($emergency, $state, $fund['months'], $fund['essentialCount']);

        $indicators[] = $rate === null
            ? $this->missing('dashboard.indicator.rate', 'dashboard.indicator.rate.missing', 'l')
            : $this->rateIndicator($rate, (int) $figures['buckets']['invested'], (int) $figures['buckets']['kept']);

        return $indicators;
    }

    /**
     * Il fondo di emergenza come indicatore, con quanto manca e in quanti mesi.
     *
     * @param array<string, mixed> $emergency
     * @return array<string, mixed>
     */
    private function fundIndicator(array $emergency, string $state, int $months, int $essentialCount): array
    {
        $share = (int) ($emergency['share'] ?? 0);
        $currency = $this->currency();
        [$major, $minor] = $this->percentParts($share);

        return [
            'label' => $this->context->text('dashboard.fund.title'),
            'major' => $major,
            'minor' => $minor,
            'glyphs' => Formatter::splitGlyphs($major, $minor),
            'text' => $this->percent($share),
            'size' => 'l',
            'change' => null,
            'share' => intdiv(min($share, Budget::BASIS) * Budget::WHOLE, Budget::BASIS),
            'meter' => 'brand',
            'note' => $this->context->text('dashboard.fund.short.' . $state, [
                'amount' => $this->context->amount((int) $emergency['gap'], $currency),
                'number' => $this->context->plural('dashboard.span', (int) ($emergency['months'] ?? 0)),
            ]),
            'detail' => $this->detail('dashboard.fund.title', $this->context->text('dashboard.fund.note.' . $state, [
                'months' => $this->context->plural('dashboard.span', $months),
                'share' => $this->percent($share),
                'items' => $this->context->plural('dashboard.essentials', $essentialCount),
                'number' => $this->context->plural('dashboard.span', (int) ($emergency['months'] ?? 0)),
            ])),
        ];
    }

    /**
     * La parte di reddito che non diventa spesa, confrontata con il riferimento dei risparmi.
     *
     * @return array<string, mixed>
     */
    private function rateIndicator(int $rate, int $invested, int $kept): array
    {
        [$major, $minor] = $this->percentParts($rate);
        $target = Budget::TARGETS[Budget::SAVINGS] * Budget::BASIS / Budget::WHOLE;

        return [
            'label' => $this->context->text('dashboard.indicator.rate'),
            'major' => $major,
            'minor' => $minor,
            'glyphs' => Formatter::splitGlyphs($major, $minor),
            'text' => $this->percent($rate),
            'size' => 'l',
            'change' => null,
            'share' => intdiv(max(0, min($rate, Budget::BASIS)) * Budget::WHOLE, Budget::BASIS),
            'meter' => 'green',
            'note' => $this->context->text('dashboard.rate.short.' . ($rate >= $target ? 'above' : 'below'), [
                'share' => $this->percent((int) $target),
            ]),
            'detail' => $this->detail('dashboard.indicator.rate', $this->context->text('dashboard.indicator.rate.note', [
                'invested' => $this->context->amount($invested, $this->currency()),
                'kept' => $this->context->amount($kept, $this->currency()),
            ])),
        ];
    }

    /**
     * Un indicatore senza valore, che dice che cosa manca.
     *
     * @return array<string, mixed>
     */
    private function missing(string $label, string $note, string $size): array
    {
        return [
            'label' => $this->context->text($label),
            'major' => null,
            'minor' => '',
            'glyphs' => Formatter::GLYPH_FLOOR,
            'text' => $this->context->text('dashboard.value.missing'),
            'size' => $size,
            'change' => null,
            'share' => null,
            'meter' => 'brand',
            'note' => $this->context->text($note),
            'detail' => null,
        ];
    }

    /**
     * Il dettaglio che si apre accanto a un'etichetta.
     *
     * @return array{label: string, text: string}
     */
    private function detail(string $label, string $text): array
    {
        return [
            'label' => $this->context->text('dashboard.detail.label', ['name' => $this->context->text($label)]),
            'text' => $text,
        ];
    }

    /**
     * Un importo diviso in parte intera e decimali con la valuta.
     *
     * @return array{0: string, 1: string}
     */
    private function split(int $cents, string $currency): array
    {
        $written = $this->context->amount($cents, $currency);
        $comma = strpos($written, ',');

        if ($this->context->concealed() || $comma === false) {
            $space = strrpos($written, Formatter::TIED_SPACE);

            return $space === false ? [$written, ''] : [substr($written, 0, $space), substr($written, $space)];
        }

        return [substr($written, 0, $comma), substr($written, $comma)];
    }

    /**
     * Una quota in punti base divisa come un importo.
     *
     * @return array{0: string, 1: string}
     */
    private function percentParts(int $basisPoints): array
    {
        return [Formatter::number($basisPoints, Money::DECIMALS), $this->context->text('dashboard.unit.percent')];
    }

    /** Un importo senza valuta. */
    private function figure(int $cents): string
    {
        return $this->context->concealed() ? Formatter::VEIL : Formatter::number($cents, Money::DECIMALS);
    }

    /** Una differenza di importo con il segno sempre scritto e senza valuta. */
    private function signedAmount(int $cents): string
    {
        $written = Formatter::number($cents, Money::DECIMALS);

        return $cents > 0 ? '+' . $written : $written;
    }

    /** Una variazione in punti base con un decimale e il segno sempre scritto. */
    private function signedShare(int $basisPoints): string
    {
        $tenths = Projection::divide($basisPoints, 10);
        $written = Formatter::number($tenths, 1);

        return $tenths > 0 ? '+' . $written : $written;
    }

    /** Il verso di una variazione, per il suo colore. */
    private function tone(int $delta): string
    {
        return match (true) {
            $delta > 0 => 'up',
            $delta < 0 => 'down',
            default => 'flat',
        };
    }

    /**
     * La scheda dei conti; quelli in altra valuta restano fuori da barra e totale.
     *
     * @param array<string, mixed> $wealth
     * @return array<string, mixed>
     */
    private function accountsCard(AccountStore $accounts, array $wealth, string $currency): array
    {
        $listed = $accounts->listed(self::ACCOUNTS_MAX);
        $today = CalendarDate::today($this->context->now());
        $total = (int) $wealth['total'];
        $rows = [];
        $bar = [];
        $at = 0.0;
        $locked = 0;

        foreach ($listed as $index => $account) {
            $tone = self::ACCOUNT_TONES[$index % count(self::ACCOUNT_TONES)];
            $same = $account['currency'] === $currency;
            $locked += $account['liquid'] === 1 ? 0 : 1;
            $rows[] = [
                'name' => $account['name'],
                'text' => $same ? $this->figure($account['balance']) : $this->context->amount($account['balance'], $account['currency']),
                'tone' => $tone,
                'path' => Routes::ACCOUNTS . '/' . $account['id'],

                'note' => Liquidity::stale($account['updated'], $today)
                    ? $this->context->text('dashboard.accounts.updated', ['date' => Formatter::date($account['updated']) ?? $account['updated']])
                    : null,
            ];

            if ($same && $total > 0 && $account['balance'] > 0) {
                $share = round(100 * $account['balance'] / $total, 2);
                $bar[] = ['at' => round($at, 2), 'share' => $share, 'tone' => $tone];
                $at += $share;
            }
        }

        return [
            'kind' => 'accounts',
            'name' => Board::ACCOUNTS,
            'id' => 'accounts',
            'title' => $this->context->text('dashboard.accounts.title'),
            'lead' => $listed === []
                ? null
                : $this->context->plural('dashboard.accounts.lead', count($listed), [
                    'locked' => $locked === 0
                        ? $this->context->text('dashboard.accounts.locked.none')
                        : $this->context->plural('dashboard.accounts.locked', $locked),
                ]),
            'figure' => null,
            'action' => ['label' => $this->context->text('dashboard.accounts.link'), 'path' => Routes::ACCOUNTS],
            'rows' => $rows,
            'bar' => $bar,
            'barLabel' => $this->context->text('dashboard.accounts.bar'),
            'total' => $listed === [] ? null : ['label' => $this->context->text('dashboard.accounts.total'), 'text' => $this->figure($total)],
            'empty' => $this->context->text('dashboard.accounts.empty'),
            'detail' => null,
        ];
    }

    /**
     * Entrate, uscite e differenza del mese, con le due fonti del reddito su due righe.
     *
     * @param array<string, mixed> $monthly
     * @param array{income: int, payments: int, months: int} $plan
     */
    private function flowCard(array $monthly, int $declared, array $plan, int $income, int $net): array
    {
        $currency = $this->currency();

        $rows = [
            [$this->context->text('dashboard.flow.declared'), $declared],
            [$this->context->text('dashboard.flow.recurring'), (int) $monthly['incomingShare']],
            [$this->context->text('dashboard.flow.income'), $income],
            [$this->context->text('dashboard.flow.outgoing'), (int) $monthly['total']],
            [$this->context->text('dashboard.flow.net'), $net],
        ];

        $table = $this->amountTable(
            $this->context->text('dashboard.flow.caption'),
            $this->context->text('dashboard.column.kind'),
            $rows,
            $currency,
        );

        return $this->card(Board::FLOW, 'dashboard.flow.title', $table, $this->context->text('dashboard.flow.note', [
            'payments' => (string) $plan['payments'],
            'amount' => $this->context->amount((int) $plan['income'], $currency),
        ]), [
            'label' => $this->context->text('dashboard.flow.link'),
            'path' => Routes::MOVEMENTS,
        ]);
    }

    /** Quanto pesa ogni etichetta su un mese; senza etichette non compare. */
    private function labelsCard(string $currency): array
    {
        $weighed = Label::monthly((new Labels($this->context->database(), $this->membership()))->groups());

        if ($weighed === []) {
            return [];
        }

        $shown = array_slice($weighed, 0, \Wf\Data\Page::MAX_SIZE);
        $rows = [];

        foreach ($shown as $entry) {
            $rows[] = [
                'cells' => [
                    [
                        'text' => $entry['label'],
                        'path' => Routes::MOVEMENTS . '?' . Routes::LABEL . '=' . rawurlencode(Label::key($entry['label'])),
                        'continuity' => null,
                    ],
                    $this->context->amount($entry['amount'], $currency),
                    (string) $entry['movements'],
                ],
                'current' => false,
            ];
        }

        return $this->card(
            Board::LABELS,
            'dashboard.labels.title',
            Component::render(Component::TABLE, [
                'caption' => $this->context->text('dashboard.labels.caption'),
                'captionHidden' => true,
                'numeric' => false,
                'columns' => [
                    ['label' => $this->context->text('dashboard.labels.column.label'), 'numeric' => false, 'sort' => ['path' => null, 'descending' => false]],
                    ['label' => $this->context->text('dashboard.labels.column.amount'), 'numeric' => true],
                    ['label' => $this->context->text('dashboard.labels.column.movements'), 'numeric' => true],
                ],
                'rows' => $rows,
            ]),
            $this->context->text('dashboard.labels.note'),
            count($weighed) > count($shown) ? [
                'label' => $this->context->text('dashboard.upcoming.link'),
                'path' => Routes::MOVEMENTS,
            ] : null,
        );
    }

    /**
     * La ripartizione del reddito in necessità, desideri e risparmi, con le tacche di riferimento.
     *
     * @param array<string, array<string, mixed>>|null $rule
     * @param array<string, mixed> $buckets
     * @return array<string, mixed>
     */
    private function ruleCard(?array $rule, array $buckets, int $income, int $net, string $currency): array
    {
        $card = [
            'kind' => 'rule',
            'name' => Board::RULE,
            'id' => 'rule',
            'title' => $this->context->text('dashboard.rule.title'),
            'lead' => $this->context->text('dashboard.rule.lead'),
            'figure' => null,
            'action' => null,
            'bar' => [],
            'ticks' => [],
            'barLabel' => '',
            'legend' => [],
            'table' => null,
            'reading' => null,
            'empty' => $this->context->text('dashboard.rule.empty.text'),
            'detail' => null,
        ];

        if ($rule === null) {
            return $card;
        }

        $setAside = (int) $buckets['totals'][Budget::SAVINGS];
        $rest = max(0, $net);
        $parts = [
            ['dashboard.bucket.needs', (int) $rule[Budget::NEEDS]['actual'], self::BUCKET_TONES[Budget::NEEDS]],
            ['dashboard.bucket.wants', (int) $rule[Budget::WANTS]['actual'], self::BUCKET_TONES[Budget::WANTS]],
            ['dashboard.rule.setAside', $setAside, self::BUCKET_TONES[Budget::SAVINGS]],
            ['dashboard.rule.rest', $rest, self::REST_TONE],
        ];

        $whole = max($income, array_sum(array_column($parts, 1)));
        $at = 0.0;

        foreach ($parts as [$label, $amount, $tone]) {
            $card['legend'][] = ['label' => $this->context->text($label), 'text' => $this->figure($amount), 'tone' => $tone];

            if ($whole > 0 && $amount > 0) {
                $share = round(100 * $amount / $whole, 2);
                $card['bar'][] = ['at' => round($at, 2), 'share' => $share, 'tone' => $tone];
                $at += $share;
            }
        }

        foreach (self::RULE_TICKS as $percent) {
            $card['ticks'][] = [
                'at' => Curve::number($whole > 0 ? $percent * $income / $whole : (float) $percent) . '%',
                'label' => $this->percent(intdiv($percent * Budget::BASIS, Budget::WHOLE)),
            ];
        }

        $card['barLabel'] = $this->context->text('dashboard.rule.bar', [
            'needs' => $this->percent((int) $rule[Budget::NEEDS]['share']),
            'wants' => $this->percent((int) $rule[Budget::WANTS]['share']),
            'savings' => $this->percent((int) $rule[Budget::SAVINGS]['share']),
            'setAside' => $this->context->amount($setAside, $currency),
            'rest' => $this->context->amount($rest, $currency),
        ]);

        $rows = [];

        foreach (Budget::BUCKETS as $bucket) {
            $part = $rule[$bucket];
            $status = (string) $part['status'];
            $good = $bucket === Budget::SAVINGS ? Budget::ABOVE : Budget::BELOW;

            $rows[] = [
                'name' => $this->context->text('dashboard.bucket.' . $bucket),
                'amount' => $this->figure((int) $part['actual']),
                'share' => $this->percent((int) $part['share']),
                'target' => $this->context->text('dashboard.rule.target.' . ($bucket === Budget::SAVINGS ? 'least' : 'most'), [
                    'share' => $this->percent((int) $part['targetShare']),
                ]),
                'status' => $this->context->text('dashboard.rule.pill.' . $status),
                'tone' => match (true) {
                    $status === Budget::ON_TARGET => 'flat',
                    $status === $good => 'up',
                    default => 'down',
                },
            ];
        }

        $card['table'] = [
            'caption' => $this->context->text('dashboard.rule.caption'),
            'columns' => [
                $this->context->text('dashboard.column.bucket'),
                $this->context->text('dashboard.column.amount'),
                $this->context->text('dashboard.column.share'),
                $this->context->text('dashboard.column.target'),
                $this->context->text('dashboard.column.status'),
            ],
            'rows' => $rows,
        ];

        $reading = Budget::savingsReading($income, $setAside, $net);
        $card['reading'] = $reading === null ? null : $this->context->text('dashboard.rule.reading.' . $reading['kind'], [
            'amount' => $this->context->amount($reading['amount'], $currency),
        ]);
        $card['action'] = ['label' => $this->context->text('dashboard.rule.link'), 'path' => '#rule-more'];
        $card['detail'] = [
            'label' => $this->context->text('dashboard.rule.more'),
            'html' => $this->ruleTable($rule, $currency) . '<p class="wf-note">' . htmlspecialchars($this->ruleNote($buckets, $currency), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>',
        ];

        return $card;
    }

    /**
     * La tabella della regola, gruppo per gruppo.
     *
     * @param array<string, array<string, mixed>> $rule
     */
    private function ruleTable(array $rule, string $currency): string
    {
        $rows = [];

        foreach (Budget::BUCKETS as $bucket) {
            $part = $rule[$bucket];

            $rows[] = [
                'cells' => [
                    $this->context->text('dashboard.bucket.' . $bucket),
                    $this->context->amount((int) $part['actual'], $currency),
                    $this->context->text('dashboard.rule.against', [
                        'share' => $this->percent((int) $part['share']),
                        'target' => $this->percent((int) $part['targetShare']),
                    ]),
                    $this->signed((int) $part['delta'], $currency),
                    $this->context->text('dashboard.rule.status.' . $part['status']),
                ],
                'current' => false,
            ];
        }

        return Component::render(Component::TABLE, [
            'caption' => $this->context->text('dashboard.rule.caption'),
            'captionHidden' => true,
            'numeric' => true,
            'columns' => [
                ['label' => $this->context->text('dashboard.column.bucket'), 'numeric' => false],
                ['label' => $this->context->text('dashboard.column.amount'), 'numeric' => true],
                ['label' => $this->context->text('dashboard.column.against'), 'numeric' => true],
                ['label' => $this->context->text('dashboard.column.delta'), 'numeric' => true],
                ['label' => $this->context->text('dashboard.column.status'), 'numeric' => false],
            ],
            'rows' => $rows,
        ]);
    }

    /**
     * La nota della ripartizione, con le spese senza gruppo.
     *
     * @param array<string, mixed> $buckets
     */
    private function ruleNote(array $buckets, string $currency): string
    {
        $note = $this->context->text('dashboard.rule.note');

        if ((int) $buckets['unknownCount'] > 0) {
            $note .= ' ' . $this->context->text('dashboard.rule.note.unknown', [
                'number' => (string) $buckets['unknownCount'],
                'amount' => $this->context->amount((int) $buckets['unknown'], $currency),
            ]);
        }

        return $note;
    }

    /** La forma dell'anno: indici, confronto con l'anno prima o storico che manca. */
    private function seasonCard(array $spending, string $currency): array
    {
        $season = Series::seasonality(
            $spending['values'],
            $spending['first'] === null ? Frequency::FIRST_MONTH : Series::solarMonth($spending['first']),
        );

        if (!$spending['complete']) {
            return $this->seasonMissing(Projection::OUT_OF_RANGE, $season['monthsOfData']);
        }

        if ($season['value'] !== null) {
            return $this->seasonIndexes($season);
        }

        if ($season['reason'] === Projection::FEW_POINTS) {
            return $this->seasonComparison($season, $currency);
        }

        return $this->seasonMissing((string) $season['reason'], $season['monthsOfData']);
    }

    /**
     * I dodici indici, disegnati e scritti.
     *
     * @param array<string, mixed> $season
     */
    private function seasonIndexes(array $season): array
    {
        $chart = $this->seasonChart($season);

        $note = $this->context->text('dashboard.season.note', [
            'years' => (string) $season['years'],
            'peak' => $this->context->text('month.' . $season['peak']),
            'trough' => $this->context->text('month.' . $season['trough']),
            'share' => $this->percent((int) $season['value']),
        ]);

        return $this->card(Board::SEASON, 'dashboard.season.title', $chart, $note, null);
    }

    /**
     * Il disegno degli indici stagionali.
     *
     * @param array<string, mixed> $season
     */
    private function seasonChart(array $season): string
    {
        $labels = [];
        $values = [];

        foreach ($season['indexes'] as $solar => $index) {
            $labels[] = $this->context->text('month.' . $solar);
            $values[] = (int) $index;
        }

        return Component::render(Component::CHART, [
            'name' => self::SEASON_CHART,
            'shape' => Chart::BARS,
            'caption' => $this->context->text('dashboard.season.caption'),
            'captionHidden' => true,
            'summary' => $this->context->text('chart.summary.bars'),
            'note' => $this->context->text('dashboard.season.chart.note'),
            'decimals' => Money::DECIMALS,
            'unit' => $this->context->text('dashboard.season.unit'),
            'labels' => $labels,
            'series' => [[
                'label' => $this->context->text('dashboard.season.series'),
                'slot' => 1,
                'values' => $values,
            ]],
            'thresholds' => [[
                'label' => $this->context->text('dashboard.season.threshold'),
                'value' => Budget::BASIS,
            ]],
            'aboveText' => $this->context->text('chart.threshold.above'),
            'belowText' => $this->context->text('chart.threshold.below'),
            'pending' => false,
            'pendingText' => '',
            'empty' => $this->emptyChart('dashboard.season.chart', Routes::MOVEMENTS),
            'guessLabel' => $this->context->text('chart.legend.guess'),
            'readLabel' => $this->context->text('chart.read.legend'),
            'dataLabel' => $this->context->text('chart.data.show'),
            'periodColumn' => $this->context->text('chart.column.period'),
            'shareColumn' => $this->context->text('chart.column.share'),
        ]);
    }

    /**
     * Il confronto con l'anno prima, solo per i mesi che esistono due volte.
     *
     * @param array<string, mixed> $season
     */
    private function seasonComparison(array $season, string $currency): array
    {
        $rows = [];

        foreach ($season['comparison'] as $solar => $change) {
            if ($change === null) {
                continue;
            }

            $rows[] = [
                'cells' => [
                    $this->context->text('month.' . $solar),
                    $this->signed((int) $change, $currency),
                ],
                'current' => false,
            ];
        }

        $table = Component::render(Component::TABLE, [
            'caption' => $this->context->text('dashboard.season.compare.caption'),
            'captionHidden' => true,
            'numeric' => true,
            'columns' => [
                ['label' => $this->context->text('dashboard.season.compare.column.month'), 'numeric' => false],
                ['label' => $this->context->text('dashboard.season.compare.column.change'), 'numeric' => true],
            ],
            'rows' => $rows,
        ]);

        $note = $this->context->text('dashboard.season.compare.note', [
            'months' => (string) $season['monthsOfData'],
            'number' => (string) Series::MIN_SEASON_MONTHS,
        ]);

        return $this->card(Board::SEASON, 'dashboard.season.title', $table, $note, null);
    }

    /** Il riquadro quando la forma dell'anno non si può dire, con il motivo. */
    private function seasonMissing(string $reason, int $months): array
    {
        $text = $this->context->text('dashboard.season.reason.' . $reason, [
            'months' => (string) $months,
            'number' => (string) Series::MIN_COMPARISON_MONTHS,
        ]);

        return $this->card(Board::SEASON, 'dashboard.season.title', Component::render(Component::EMPTY_STATE, [
            'filtered' => false,
            'title' => $this->context->text('dashboard.season.empty.title'),
            'text' => $text,
            'action' => ['label' => $this->context->text('dashboard.season.empty.action'), 'path' => Routes::MOVEMENTS],
        ]), $this->context->text('dashboard.season.empty.note'), null);
    }

    /**
     * La serie mensile della spesa, comune a tutti i riquadri.
     *
     * @return array{values: list<int>, first: ?int, complete: bool}
     */
    private function spending(RecurringStore $store): array
    {
        $history = $store->amountHistory();
        $last = Series::month(CalendarDate::today($this->context->now()));
        $built = $last === null || !$history['complete']
            ? ['values' => [], 'first' => null]
            : Series::spending($history['rows'], $last);

        return [
            'values' => $built['values'],
            'first' => $built['first'],
            'complete' => $history['complete'],
        ];
    }

    /**
     * La proiezione del patrimonio come fascia; un guasto del motore lascia la scheda con il motivo.
     *
     * @param array<string, mixed> $wealth
     * @param array<string, mixed> $monthly
     * @param array{income: int, payments: int, months: int} $plan
     * @param array{values: list<int>, first: ?int, complete: bool} $spending
     * @return array<string, mixed>
     */
    private function projectionCard(
        array $wealth,
        array $monthly,
        array $plan,
        array $spending,
        int $span,
    ): array {
        try {
            return $this->projection($wealth, $monthly, $plan, $spending, $span);
        } catch (Throwable $failure) {
            $this->context->logger()->write(
                Logger::WARNING,
                'forecast.band',
                'failure',
                'Simulazione del patrimonio non riuscita: ' . $failure->getMessage(),
                $this->context->identity(),
            );

            return $this->projectionMissing('unavailable', 0);
        }
    }

    /**
     * La fascia già calcolata, oppure la scheda d'attesa: la simulazione la fa l'attività periodica.
     *
     * @param array<string, mixed> $wealth
     * @param array<string, mixed> $monthly
     * @param array{income: int, payments: int, months: int} $plan
     * @param array{values: list<int>, first: ?int, complete: bool} $spending
     * @return array<string, mixed>
     */
    private function projection(
        array $wealth,
        array $monthly,
        array $plan,
        array $spending,
        int $span,
    ): array {
        $membership = $this->membership();
        $settings = $this->context->settings();
        $returnBp = $settings === null ? SettingsStore::RETURN_BP : $settings->expectedReturn();
        $moment = (new Freshness($this->context->database(), $membership))->moment();

        $parameters = $this->parametersOf($wealth, $monthly, $plan, $spending, $returnBp);

        $description = FileCache::print(
            self::PROJECTION_CALCULATION,
            $membership->workspaceId,
            $parameters,
            $moment ?? '',
        );
        $seed = FileCache::print(self::PROJECTION_CALCULATION, $membership->workspaceId, $parameters, '');

        $key = FileCache::keyOf($description);
        $band = $this->context->cache()->peek($key, self::PROJECTION_TTL_SECONDS);

        if ($band === null) {
            $this->context->scheduled()->defer($key, $parameters + ['seed' => $seed]);

            return $this->projectionMissing('pending', 0);
        }

        if ($band['value'] === null) {
            return $this->projectionMissing((string) $band['reason'], (int) $band['monthsOfData']);
        }

        $today = $parameters['available'] + $parameters['invested'];

        return $this->projectionBand($band, $returnBp, $this->currency(), $span, $today);
    }

    /**
     * I parametri della simulazione.
     *
     * @param array<string, mixed> $wealth
     * @param array<string, mixed> $monthly
     * @param array{income: int, payments: int, months: int} $plan
     * @param array{values: list<int>, first: ?int, complete: bool} $spending
     * @return array{available: int, invested: int, salary: int, payments: int, incoming: int, outgoing: int, kept: int, contribution: int, changes: list<array{month: int, incomeCents: int, expenseCents: int, keptCents: int, contributionCents: int}>, return: int, deviation: int, spending: list<int>, months: int, paths: int, firstMonth: int}
     */
    private function parametersOf(array $wealth, array $monthly, array $plan, array $spending, int $returnBp): array
    {
        $available = (int) $wealth['available'];
        $invested = (int) $wealth['locked'];
        $incoming = (int) $monthly['incomingShare'];
        $outgoing = (int) $monthly['total'];
        $firstMonth = $this->nextSolarMonth();

        return [
            'available' => $available,
            'invested' => $invested,
            'salary' => $plan['income'],
            'payments' => $plan['payments'],
            'incoming' => $incoming,
            'outgoing' => $outgoing,
            'kept' => (int) ($monthly['kept'] ?? 0),
            'contribution' => (int) ($monthly['contribution'] ?? 0),
            'changes' => $monthly['changes'] ?? [],
            'return' => $returnBp,
            'deviation' => MonteCarlo::DEVIATION_BP,
            'spending' => $spending['values'],
            'months' => self::PROJECTION_MONTHS,
            'paths' => self::PROJECTION_PATHS,
            'firstMonth' => $firstMonth,
        ];
    }

    /**
     * La scheda con il disegno della fascia.
     *
     * @param array<string, mixed> $band
     * @return array<string, mixed>
     */
    private function projectionBand(array $band, int $returnBp, string $currency, int $span, int $today): array
    {
        $allowed = MonteCarlo::horizonYears((int) $band['monthsOfData'], self::PROJECTION_YEARS);
        $span = min($span, $allowed);
        $points = $this->bandSeries($band['bands'], $span);
        $lower = array_merge([$today], $points['lower']);
        $upper = array_merge([$today], $points['upper']);
        $middle = array_merge([$today], $points['middle']);
        $low = min(0, min($lower));
        $high = max($upper);
        $xs = Curve::spread(count($middle), self::AREA_WIDTH);
        $ysUpper = Curve::heights($upper, $low, $high, self::AREA_TOP, self::AREA_BOTTOM);
        $ysLower = Curve::heights($lower, $low, $high, self::AREA_TOP, self::AREA_BOTTOM);
        $ysMiddle = Curve::heights($middle, $low, $high, self::AREA_TOP, self::AREA_BOTTOM);
        $last = count($middle) - 1;
        $concealed = $this->context->concealed();

        $chart = [
            'width' => self::AREA_WIDTH,
            'height' => self::AREA_HEIGHT,
            'grid' => self::AREA_GRID,
            'band' => Curve::smooth($xs, $ysUpper) . ' ' . Curve::smooth(array_reverse($xs), array_reverse($ysLower), true) . ' Z',
            'area' => Curve::smooth($xs, $ysMiddle) . ' L' . self::AREA_WIDTH . ' ' . self::AREA_HEIGHT . ' L0 ' . self::AREA_HEIGHT . ' Z',
            'line' => Curve::smooth($xs, $ysMiddle),
            'end' => ['x' => (float) self::AREA_WIDTH, 'y' => round($ysMiddle[$last], 1)],
            'label' => $this->context->plural('dashboard.projection.chart.label', $span, [
                'middle' => $this->context->amount($middle[$last], $currency),
                'amount' => $this->context->amount($lower[$last], $currency),
                'second' => $this->context->amount($upper[$last], $currency),
            ]),
        ];

        return $this->projectionFrame([
            'figure' => [
                'value' => $concealed ? Formatter::VEIL : Formatter::number($middle[$last], Money::DECIMALS),
                'range' => $this->context->text('dashboard.projection.range', [
                    'amount' => $concealed ? Formatter::VEIL : Formatter::number(intdiv($lower[$last], Money::CENTS), 0),
                    'second' => $concealed ? Formatter::VEIL : Formatter::number(intdiv($upper[$last], Money::CENTS), 0),
                ]),
            ],
            'lead' => $this->context->text('dashboard.projection.lead', [
                'horizon' => $this->context->plural('dashboard.projection.horizon', $span),
                'months' => (string) $band['monthsOfData'],
            ]),
            'chart' => $chart,
            'axis' => $this->projectionAxis($span),
            'detail' => [
                'label' => $this->context->text('dashboard.projection.more'),
                'html' => $this->projectionSpans($span, $allowed)
                    . '<p class="wf-note">' . htmlspecialchars($this->bandNote($band, $span, $returnBp, $currency), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>'
                    . Component::sequence([
                        $this->context->glossary('savingsPlan'),
                        $this->context->glossary('confidenceBand'),
                    ])
                    . $this->projectionTable($points, $currency),
            ],
        ]);
    }

    /**
     * Le parti fisse della scheda della proiezione.
     *
     * @param array<string, mixed> $parts
     * @return array<string, mixed>
     */
    private function projectionFrame(array $parts): array
    {
        return $parts + [
            'kind' => 'projection',
            'name' => Board::PROJECTION,
            'id' => self::PROJECTION_CARD_ID,
            'title' => $this->context->text('dashboard.projection.title'),
            'action' => null,
            'figure' => null,
            'lead' => null,
            'chart' => null,
            'state' => null,
            'legend' => [
                'middle' => $this->context->text('dashboard.projection.legend.middle'),
                'band' => $this->context->text('dashboard.projection.legend.band'),
            ],
            'axis' => $this->projectionAxis(self::PROJECTION_YEARS),
            'detail' => null,
        ];
    }

    /**
     * Le etichette degli anni sotto il disegno.
     *
     * @return list<string>
     */
    private function projectionAxis(int $span): array
    {
        $step = max(1, intdiv($span, 5));
        $axis = [$this->context->text('dashboard.projection.axis.today')];

        for ($year = $step; $year <= $span; $year += $step) {
            $axis[] = $year === $span
                ? $this->context->plural('dashboard.projection.axis.last', $year)
                : $this->context->text('dashboard.projection.axis.year', ['number' => (string) $year]);
        }

        return $axis;
    }

    /**
     * La tabella dei numeri disegnati, un anno per riga.
     *
     * @param array{labels: list<string>, lower: list<int>, upper: list<int>, middle: list<int>} $points
     */
    private function projectionTable(array $points, string $currency): string
    {
        $rows = [];

        foreach ($points['labels'] as $index => $year) {
            $rows[] = [
                'cells' => [
                    $this->context->plural('dashboard.projection.horizon', (int) $year),
                    $this->context->amount($points['lower'][$index], $currency),
                    $this->context->amount($points['middle'][$index], $currency),
                    $this->context->amount($points['upper'][$index], $currency),
                ],
                'current' => false,
            ];
        }

        return Component::render(Component::TABLE, [
            'caption' => $this->context->text('dashboard.projection.caption'),
            'captionHidden' => true,
            'numeric' => true,
            'columns' => [
                ['label' => $this->context->text('dashboard.projection.column'), 'numeric' => false],
                ['label' => $this->context->text('dashboard.projection.series.low'), 'numeric' => true],
                ['label' => $this->context->text('dashboard.projection.series.middle'), 'numeric' => true],
                ['label' => $this->context->text('dashboard.projection.series.high'), 'numeric' => true],
            ],
            'rows' => $rows,
        ]);
    }

    /**
     * Un punto all'anno delle tre serie, fino all'intervallo scelto.
     *
     * @param array<int, array<int, int>> $bands
     * @return array{labels: list<string>, lower: list<int>, upper: list<int>, middle: list<int>}
     */
    private function bandSeries(array $bands, int $span): array
    {
        $labels = [];
        $lower = [];
        $upper = [];
        $middle = [];

        for ($year = 1; $year <= $span; $year++) {
            $index = $year * Frequency::MONTHS - 1;
            $labels[] = (string) $year;
            $lower[] = (int) $bands[MonteCarlo::LOWER][$index];
            $upper[] = (int) $bands[MonteCarlo::UPPER][$index];
            $middle[] = (int) $bands[MonteCarlo::MEDIAN][$index];
        }

        return ['labels' => $labels, 'lower' => $lower, 'upper' => $upper, 'middle' => $middle];
    }

    /**
     * La riga che dichiara la fascia una stima e su quali dati poggia.
     *
     * @param array<string, mixed> $band
     */
    private function bandNote(array $band, int $span, int $returnBp, string $currency): string
    {
        $bands = $band['bands'];

        $last = $span * Frequency::MONTHS - 1;
        return $this->context->text('dashboard.projection.note.' . ($band['reason'] ?? 'measured'), [
            'number' => (string) $band['paths'],
            'horizon' => $this->context->plural('dashboard.projection.horizon', $span),
            'middle' => $this->context->amount((int) $band['value'], $currency),
            'amount' => $this->context->amount((int) $bands[MonteCarlo::NEAR_LOWER][$last], $currency),
            'second' => $this->context->amount((int) $bands[MonteCarlo::NEAR_UPPER][$last], $currency),
            'months' => (string) $band['monthsOfData'],
            'share' => $this->percent($returnBp),
            'swing' => $this->percent(MonteCarlo::DEVIATION_BP),
        ]);
    }

    /** La fila degli intervalli della proiezione, fatta di collegamenti. */
    private function projectionSpans(int $span, int $allowed): string
    {
        $choices = [];

        foreach (self::PROJECTION_SPANS as $years) {
            if ($years > $allowed) {
                continue;
            }

            $path = $years === self::PROJECTION_YEARS
                ? Routes::HOME
                : Routes::HOME . '?' . http_build_query([self::PROJECTION_SPAN => (string) $years]);

            $choices[] = [
                'label' => $this->context->plural('dashboard.projection.span', $years),
                'path' => $path . '#' . self::PROJECTION_CARD_ID,
                'current' => $years === $span,
            ];
        }

        return Component::render(Component::FILTERS, [
            'name' => $this->context->text('dashboard.projection.span.legend'),
            'id' => self::PROJECTION_SPAN_ID,
            'page' => false,
            'sort' => false,
            'choices' => $choices,
        ]);
    }

    /**
     * Lo stato vuoto di un grafico del quadro.
     *
     * @return array{filtered: bool, title: string, text: string}
     */
    private function emptyChart(string $key, string $path): array
    {
        return [
            'filtered' => false,
            'title' => $this->context->text($key . '.empty.title'),
            'text' => $this->context->text($key . '.empty.text'),
            'action' => ['label' => $this->context->text($key . '.empty.action'), 'path' => $path],
        ];
    }

    /**
     * La scheda quando la fascia non si può disegnare, con il motivo.
     *
     * @return array<string, mixed>
     */
    private function projectionMissing(string $reason, int $months): array
    {
        return $this->projectionFrame([
            'lead' => $this->context->text('dashboard.projection.lead.missing'),
            'state' => $this->context->text('dashboard.projection.reason.' . $reason, [
                'months' => (string) $months,
                'years' => (string) self::PROJECTION_YEARS,
            ]),
            'action' => $reason === Projection::NO_INCOME
                ? ['label' => $this->context->text('dashboard.projection.empty.action'), 'path' => Routes::SETTINGS]
                : null,
        ]);
    }

    /** Il mese da cui parte la proiezione: il prossimo. */
    private function nextSolarMonth(): int
    {
        $today = CalendarDate::today($this->context->now());
        $month = (int) substr($today, CalendarDate::MONTH_AT, CalendarDate::PART_DIGITS);

        return $month % Frequency::MONTHS + Frequency::FIRST_MONTH;
    }

    /**
     * Le scadenze del prossimo mese, in ordine di data.
     *
     * @return array<string, mixed>
     */
    private function upcomingCard(RecurringStore $store, string $currency): array
    {
        $today = CalendarDate::today($this->context->now());
        $scheduled = $store->scheduled();
        $due = $this->dueOf($scheduled['rows'], $today);
        $rows = [];

        foreach (array_slice($due, 0, self::UPCOMING_MAX) as $entry) {
            $movement = $entry['movement'];
            $date = (string) $entry['date'];
            $installment = Schedule::installment($movement['startsOn'], $movement['endsOn'], (string) $movement['frequency'], $date);

            $rows[] = [
                'date' => $date,
                'day' => (string) (int) substr($date, CalendarDate::DAY_AT, CalendarDate::PART_DIGITS),
                'month' => $this->context->text('month.short.' . (int) substr($date, CalendarDate::MONTH_AT, CalendarDate::PART_DIGITS)),
                'title' => (string) $movement['name'],
                'subtitle' => match (true) {
                    !$movement['outgoing'] => $this->context->text('dashboard.upcoming.incoming'),
                    $installment !== null => $this->context->text('dashboard.upcoming.installment', [
                        'number' => (string) $installment['index'],
                        'total' => (string) $installment['total'],
                    ]),
                    $movement['category'] === '' || $movement['frequency'] !== Frequency::MONTHLY => $this->context->text('movements.frequency.' . $movement['frequency']),
                    default => $this->context->text('dashboard.upcoming.kind', [
                        'category' => $movement['category'],
                        'frequency' => $this->context->text('dashboard.upcoming.every.' . $movement['frequency']),
                    ]),
                },
                'amount' => $movement['outgoing'] ? $this->figure((int) $movement['amount']) : '+' . $this->figure((int) $movement['amount']),
                'incoming' => !$movement['outgoing'],
                'path' => Routes::MOVEMENTS . '/' . $movement['id'],
            ];
        }

        return [
            'kind' => 'upcoming',
            'name' => Board::UPCOMING,
            'id' => 'upcoming',
            'title' => $this->context->text('dashboard.upcoming.title'),
            'lead' => $this->context->text('dashboard.upcoming.lead', ['days' => (string) Schedule::WINDOW_DAYS]),
            'figure' => null,
            'action' => count($due) > count($rows) ? ['label' => $this->context->text('dashboard.upcoming.link'), 'path' => Routes::MOVEMENTS] : null,
            'rows' => $rows,
            'empty' => $this->context->text('dashboard.upcoming.empty.text'),
            'detail' => [
                'label' => $this->context->text('dashboard.upcoming.more'),
                'html' => '<p class="wf-note">' . htmlspecialchars(
                    $this->context->text('dashboard.upcoming.note', ['days' => (string) Schedule::WINDOW_DAYS]) . ' ' . $this->missingDatesNote($scheduled['unknown']),
                    ENT_QUOTES | ENT_SUBSTITUTE,
                    'UTF-8',
                ) . '</p>',
            ],
        ];
    }

    /**
     * I movimenti con un addebito nei prossimi giorni, per data e identificativo.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array{date: string, movement: array<string, mixed>}>
     */
    private function dueOf(array $rows, string $today): array
    {
        $due = [];

        foreach ($rows as $movement) {
            $date = Schedule::nextCharge($today, $movement['frequency'], $movement['day'], $movement['month'], $movement['startsOn'], $movement['endsOn']);

            if ($date === null || !Schedule::within($today, $date, Schedule::WINDOW_DAYS)) {
                continue;
            }

            $due[] = ['date' => $date, 'movement' => $movement];
        }

        usort(
            $due,
            static fn (array $first, array $second): int => [$first['date'], $first['movement']['id']]
                <=> [$second['date'], $second['movement']['id']],
        );

        return $due;
    }

    /** La frase con le voci senza data calcolabile, anche quando sono zero. */
    private function missingDatesNote(int $unknown): string
    {
        if ($unknown < 1) {
            return $this->context->text('dashboard.upcoming.note.none');
        }

        return $this->context->text('dashboard.upcoming.note.unknown', ['number' => (string) $unknown]);
    }

    /**
     * Una tabella di voci e importi.
     *
     * @param list<array{0: string, 1: int}> $rows
     */
    private function amountTable(string $caption, string $kind, array $rows, string $currency): string
    {
        return Component::render(Component::TABLE, [
            'caption' => $caption,
            'captionHidden' => true,
            'numeric' => true,
            'columns' => [
                ['label' => $kind, 'numeric' => false],
                ['label' => $this->context->text('dashboard.column.amount'), 'numeric' => true],
            ],
            'rows' => array_map(
                fn (array $row): array => [
                    'cells' => [$row[0], $this->context->amount($row[1], $currency)],
                    'current' => false,
                ],
                $rows,
            ),
        ]);
    }

    /**
     * Una scheda resa con il componente condiviso.
     *
     * @param array{label: string, path: string}|null $action
     * @return array{kind: string, name: string, html: string}
     */
    private function card(string $name, string $title, string $body, string $note, ?array $action, ?string $id = null): array
    {
        return [
            'kind' => 'html',
            'name' => $name,
            'html' => Component::render(Component::CARD, [
                'title' => $this->context->text($title),
                'level' => 2,
                'hidden' => false,
                'lead' => null,
                'body' => $body,
                'note' => $note,
                'action' => $action,
                'id' => $id,
            ]),
        ];
    }

    /** Una quota in punti base, scritta per una persona. */
    private function percent(int $basisPoints): string
    {
        return $this->context->text('dashboard.percent', ['number' => Formatter::number($basisPoints, Money::DECIMALS)]);
    }

    /** Un importo con il segno sempre scritto, leggibile anche senza colore. */
    private function signed(int $cents, string $currency): string
    {
        $written = $this->context->amount($cents, $currency);

        return $cents > 0 ? '+' . $written : $written;
    }

    /** La valuta dei totali. */
    private function currency(): string
    {
        $settings = $this->context->settings();

        return $settings === null ? Money::DEFAULT_CURRENCY : $settings->currency();
    }

    /** Chi sta guardando, controllato comunque. */
    private function identity(): int
    {
        $identity = $this->context->identity();

        if ($identity === null) {
            throw new ForbiddenError('Quadro degli indicatori raggiunto senza identità.');
        }

        return $identity;
    }

    /** Lo spazio e il ruolo di chi guarda; senza appartenenza la schermata si ferma. */
    private function membership(): Membership
    {
        $membership = $this->context->membership();

        if ($membership === null) {
            throw new ForbiddenError('Cruscotto raggiunto senza appartenenza.');
        }

        return $membership;
    }
}
