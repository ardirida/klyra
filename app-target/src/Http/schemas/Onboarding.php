<?php
declare(strict_types=1);

use Wf\Core\Routes;
use Wf\Data\Categories;
use Wf\Domain\Money;
use Wf\Http\Accounts;
use Wf\Http\Onboarding;
use Wf\Http\Recurring;
use Wf\Http\Settings;
use Wf\Security\Validator;

/**
 * L'avvio guidato: la pagina e i tre passi, ciascuno con i suoi soli campi.
 */

return [
    'index' => [
        Validator::QUERY => [
            Routes::START_STEP => ['type' => Validator::CHOICE, 'values' => Onboarding::STEP_NAMES],
            Routes::OUTCOME => ['type' => Validator::CHOICE, 'values' => Routes::OUTCOMES],
        ],
    ],
    'income' => [
        Validator::FORM => [
            Settings::INCOME_FIELD => ['type' => Validator::DECIMAL, 'max' => Money::MAX_LENGTH],
        ],
    ],
    'account' => [
        Validator::FORM => [
            Accounts::NAME_FIELD => ['type' => Validator::TEXT, 'max' => Accounts::NAME_MAX],
            Accounts::BALANCE_FIELD => ['type' => Validator::DECIMAL, 'max' => Money::MAX_LENGTH],
        ],
    ],
    'expense' => [
        Validator::FORM => [
            Recurring::NAME_FIELD => ['type' => Validator::TEXT, 'max' => Recurring::NAME_MAX],
            Recurring::AMOUNT_FIELD => ['type' => Validator::DECIMAL, 'max' => Money::MAX_LENGTH],
            Recurring::CATEGORY_FIELD => ['type' => Validator::TEXT, 'max' => Categories::CODE_MAX],
        ],
    ],
    'plant' => [],
    'uproot' => [],
];
