<?php
declare(strict_types=1);

use Wf\Core\Routes;
use Wf\Security\Validator;
use Wf\Data\Version;
use Wf\Domain\Money;
use Wf\Domain\SavedView;
use Wf\Http\Settings;
use Wf\Security\Authentication;
use Wf\Security\Destination;
use Wf\Security\Password;
use Wf\View\Board;
use Wf\View\Preferences;

/**
 * Le impostazioni: piano dei conti, aspetto, indirizzo. Uno schema per gesto.
 */

$appearance = [];

foreach (Preferences::VALUES as $field => $allowed) {
    $appearance[$field] = ['type' => Validator::CHOICE, 'values' => $allowed];
}

return [
    'index' => [
        Validator::QUERY => [
            Routes::OUTCOME => ['type' => Validator::CHOICE, 'values' => Routes::OUTCOMES],
        ],
    ],
    'save' => [
        Validator::FORM => [
            Settings::INCOME_FIELD => ['type' => Validator::DECIMAL, 'max' => Money::MAX_LENGTH],
            Settings::PAYMENTS_FIELD => ['type' => Validator::NUMBER, 'max' => Settings::SHORT_DIGITS],
            Settings::MONTHS_FIELD => ['type' => Validator::NUMBER, 'max' => Settings::SHORT_DIGITS],
            Settings::RETURN_FIELD => ['type' => Validator::DECIMAL, 'max' => Settings::RATE_LENGTH],
            Settings::CURRENCY_FIELD => ['type' => Validator::TEXT, 'max' => Money::CURRENCY_LENGTH],
            Version::FIELD => ['type' => Validator::PATTERN, 'shape' => Version::SHAPE, 'max' => Version::DIGITS],
        ],
    ],
    'appearance' => [Validator::FORM => $appearance],
    'privacy' => [
        Validator::FORM => [
            Routes::DESTINATION => [
                'type' => Validator::PATTERN,
                'shape' => Destination::SHAPE,
                'max' => Destination::MAX_LENGTH,
            ],
            Settings::BACK_QUERY_FIELD => [
                'type' => Validator::PATTERN,
                'shape' => SavedView::QUERY_SHAPE,
                'max' => SavedView::QUERY_MAX,
            ],
        ],
    ],
    'board' => [
        Validator::FORM => [
            Settings::BOARD_UP_FIELD => ['type' => Validator::CHOICE, 'values' => Board::DECLARED],
            Settings::BOARD_DOWN_FIELD => ['type' => Validator::CHOICE, 'values' => Board::DECLARED],
            Settings::BOARD_RESET_FIELD => ['type' => Validator::CHOICE, 'values' => [Settings::BOARD_RESET_FIELD]],
        ],
    ],
    'name' => [
        Validator::FORM => [
            Settings::NAME_FIELD => [
                'type' => Validator::TEXT,
                'max' => Settings::NAME_MAX,
                'autocomplete' => 'name',
            ],
        ],
    ],
    'address' => [
        Validator::FORM => [
            Settings::ADDRESS_FIELD => [
                'type' => Validator::EMAIL,
                'max' => Authentication::EMAIL_MAX,
                'autocomplete' => 'email',
            ],
            Settings::PASSWORD_FIELD => [
                'type' => Validator::SECRET,
                'max' => Password::MAX_LENGTH,
                'autocomplete' => 'current-password',
            ],
        ],
    ],
    'offerAddress' => [],
    'confirmAddress' => [],
];
