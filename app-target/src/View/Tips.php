<?php
declare(strict_types=1);

namespace Wf\View;

use DateTimeImmutable;
use Wf\Core\Routes;
use Wf\Domain\CalendarDate;

/**
 * I consigli per risparmiare: le aree nell'ordine della pagina, i consigli di ciascuna e l'area di ogni categoria.
 *
 * I testi stanno nel catalogo sotto advice.area e advice.tip, qui c'è solo l'ordine. Un consiglio può portare
 * alla schermata dove si mette in pratica.
 */
final class Tips
{
    /** L'area delle entrate, che non hanno categoria: quello che entra in più si mette da parte. */
    public const INCOMING_AREA = 'habits';

    /** L'area di una categoria che non ne ha una sua. */
    public const FALLBACK_AREA = 'basics';

    /**
     * Le aree e i loro consigli; la prima va in ordine di peso, le altre per argomento.
     *
     * @var array<string, list<string>>
     */
    public const AREAS = [
        'start' => ['bigThree', 'costlyDebt', 'bills', 'automatic', 'oneHabit'],
        'basics' => ['track', 'payFirst', 'threePlaces', 'emergency', 'yearly', 'rule', 'review'],
        'bank' => ['noFee', 'stampDuty', 'deposit', 'noOverdraft', 'abroad', 'instant'],
        'debt' => ['avalanche', 'totalCost', 'surrogation', 'consolidation', 'noConsumerLoans'],
        'home' => ['energyOffers', 'socialBonus', 'heating', 'electricity', 'timeBands', 'water', 'phone', 'premium', 'television', 'waste', 'rent', 'homeInsurance'],
        'food' => ['list', 'unitPrice', 'ownBrand', 'shelves', 'expiring', 'ready', 'batch', 'lunch', 'coffee', 'tapWater', 'legumes', 'pantry', 'delivery', 'loyalty'],
        'transport' => ['needCar', 'insurance', 'fuel', 'maintenance', 'fines', 'transit', 'bike', 'sharing', 'travel'],
        'subscriptions' => ['audit', 'rotate', 'trials', 'family', 'yearlyPlan', 'gym'],
        'shopping' => ['wait', 'hours', 'used', 'sell', 'priceHistory', 'lastYear', 'perUse', 'rights', 'repair', 'library', 'temptations', 'discount'],
        'leisure' => ['envelope', 'free', 'homeDinner', 'lunchMenu', 'trips', 'gifts', 'hobbies'],
        'health' => ['generics', 'receipt', 'prevention', 'exemption', 'smoking', 'drinksOut', 'glasses'],
        'taxes' => ['declaration', 'pension', 'welfare', 'isee', 'children', 'payslip', 'renovation', 'onTime'],
        'habits' => ['automate', 'raise', 'cash', 'noSpend', 'emotional', 'notifications', 'compare', 'celebrate'],
        'limits' => ['time', 'bulk', 'safety', 'extreme', 'smallOnly'],
    ];

    /** L'area che si legge come una sequenza di passi, in ordine di peso. */
    public const ORDERED_AREA = 'start';

    /** Le due sezioni che Klyra calcola sui movimenti, prima delle aree. */
    public const ENVELOPE_ANCHOR = 'advice-envelope';
    public const SET_ASIDE_ANCHOR = 'advice-set-aside';

    /**
     * I consigli che portano alla schermata in cui si mettono in pratica.
     *
     * @var array<string, string>
     */
    public const LINKS = [
        'start.automatic' => Routes::ADVICE . '#' . self::ENVELOPE_ANCHOR,
        'basics.track' => Routes::MOVEMENTS,
        'basics.payFirst' => Routes::GOALS,
        'basics.emergency' => Routes::SETTINGS . '#settings-plan-section',
        'basics.yearly' => Routes::ADVICE . '#' . self::SET_ASIDE_ANCHOR,
        'basics.review' => Routes::ACCOUNTS,
        'debt.totalCost' => Routes::LOANS,
        'debt.surrogation' => Routes::LOANS,
        'subscriptions.audit' => Routes::MOVEMENTS,
        'leisure.envelope' => Routes::ADVICE . '#' . self::ENVELOPE_ANCHOR,
        'habits.celebrate' => Routes::GOALS,
    ];

    /**
     * L'area dei consigli di ogni categoria di uscita.
     *
     * @var array<string, string>
     */
    public const CATEGORY_AREAS = [
        'home' => 'home',
        'groceries' => 'food',
        'health' => 'health',
        'transport' => 'transport',
        'insurance' => 'basics',
        'taxes' => 'taxes',
        'debt' => 'debt',
        'family' => 'taxes',
        'pets' => 'shopping',
        'personal' => 'shopping',
        'leisure' => 'leisure',
        'shopping' => 'shopping',
        'travel' => 'leisure',
        'technology' => 'shopping',
        'education' => 'taxes',
        'other' => 'basics',
        'investments' => 'basics',
        'savings' => 'basics',
        'emergency_fund' => 'basics',
        'crypto' => 'basics',
    ];

    /** Il segno della sezione di un'area nella pagina dei consigli. */
    public static function anchorOf(string $area): string
    {
        return 'advice-area-' . $area;
    }

    /** L'area di una categoria, o quella di ripiego. */
    public static function areaOf(string $category): string
    {
        return self::CATEGORY_AREAS[$category] ?? self::FALLBACK_AREA;
    }

    /** Il consiglio della settimana di un'area: cambia il lunedì ed è lo stesso per chiunque guardi. */
    public static function ofTheWeek(string $area, string $today): ?string
    {
        $tips = self::AREAS[$area] ?? [];

        if ($tips === [] || !CalendarDate::valid($today)) {
            return null;
        }

        $week = (int) (new DateTimeImmutable($today))->format('oW');

        return $tips[$week % count($tips)];
    }
}
