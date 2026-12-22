<?php
declare(strict_types=1);

use Wf\Core\Routes;
use Wf\Core\Sort;
use Wf\Http\ListView;
use Wf\Security\Validator;
use Wf\Http\SavedViewForms;
use Wf\Domain\SavedView;
use Wf\Data\Page;
use Wf\Data\Repository;
use Wf\Data\Version;
use Wf\Domain\Liquidity;
use Wf\Domain\Money;
use Wf\Http\Accounts;
use Wf\View\Conflict;

/**
 * Che cosa può arrivare alle schermate dei conti. Creazione e salvataggio usano gli stessi limiti.
 */

$plan = [
    Accounts::NAME_FIELD => ['type' => Validator::TEXT, 'max' => Accounts::NAME_MAX],
    Accounts::TYPE_FIELD => ['type' => Validator::TEXT, 'max' => Accounts::TYPE_MAX],
    Accounts::LIQUIDITY_FIELD => ['type' => Validator::CHOICE, 'values' => Liquidity::CHOICES],
    Accounts::CURRENCY_FIELD => ['type' => Validator::TEXT, 'max' => Money::CURRENCY_LENGTH],
    Accounts::BALANCE_FIELD => ['type' => Validator::DECIMAL, 'max' => Money::MAX_LENGTH],
    Accounts::POSITION_FIELD => ['type' => Validator::NUMBER, 'max' => Accounts::POSITION_DIGITS],
];

$named = [
    Accounts::IDENTIFIER_FIELD => ['type' => Validator::PATTERN, 'shape' => Repository::IDENTIFIER_SHAPE],
    Version::FIELD => ['type' => Validator::PATTERN, 'shape' => Version::SHAPE, 'max' => Version::DIGITS],
];

// La vista dell'elenco: la porta anche la scheda di una riga, il segnalibro no.
$pair = [
    Routes::FILTER => ['type' => Validator::CHOICE, 'values' => [Routes::FILTER_ARCHIVED]],

    // Qui si controlla la forma; che i nomi esistano lo controlla chi legge i dati.
    Routes::SORT => ['type' => Validator::PATTERN, 'shape' => Sort::SHAPE, 'max' => 48],
    Routes::ROWS => ['type' => Validator::CHOICE, 'values' => array_map(strval(...), ListView::ROW_CHOICES)],
    Routes::COLUMNS => ['type' => Validator::PATTERN, 'shape' => ListView::COLUMNS_SHAPE, 'max' => 64],
];

$list = $pair + [Routes::CURSOR => ['type' => Validator::PATTERN, 'shape' => Page::SHAPE]];

$outcome = [Routes::OUTCOME => ['type' => Validator::CHOICE, 'values' => Routes::OUTCOMES]];

// La vista da salvare o togliere, nella forma che l'elenco compone.
$view = [
    SavedViewForms::QUERY_FIELD => ['type' => Validator::PATTERN, 'shape' => SavedView::QUERY_SHAPE, 'max' => SavedView::QUERY_MAX],
];

// L'aggiornamento insieme dei saldi: conto, revisione letta e saldo nuovo per ogni riga.
$balances = [];

for ($row = 1; $row <= Accounts::BALANCES_MAX; $row++) {
    $balances[Accounts::BALANCES_ACCOUNT . $row] = $named[Accounts::IDENTIFIER_FIELD];
    $balances[Accounts::BALANCES_VERSION . $row] = $named[Version::FIELD];
    $balances[Accounts::BALANCES_AMOUNT . $row] = $plan[Accounts::BALANCE_FIELD];
}

return [
    'saveBalances' => [Validator::FORM => $balances],
    'index' => [Validator::QUERY => $list + $outcome],
    'show' => [Validator::QUERY => $pair + $outcome],

    // Il rifiuto riscrive l'elenco sotto il modulo, quindi servono anche filtro e segnalibro.
    'create' => [Validator::QUERY => $list, Validator::FORM => $plan],
    // Le scelte che risolvono un conflitto, una per campo.
    'save' => [Validator::FORM => $plan + $named + Conflict::schema($plan)],
    'archive' => [Validator::FORM => $named],
    'restore' => [Validator::FORM => $named],
    'saveView' => [Validator::FORM => $view + [
        SavedViewForms::NAME_FIELD => ['type' => Validator::TEXT, 'max' => SavedView::NAME_MAX],
    ]],
    'forgetView' => [Validator::FORM => $view + [
        SavedViewForms::IDENTIFIER_FIELD => ['type' => Validator::PATTERN, 'shape' => Repository::IDENTIFIER_SHAPE],
    ]],
];
