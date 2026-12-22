<?php
declare(strict_types=1);

use Wf\Core\Routes;
use Wf\Security\Validator;
use Wf\Data\Page;
use Wf\Data\PublicId;
use Wf\Data\Repository;
use Wf\Data\Version;
use Wf\Domain\CalendarDate;
use Wf\Domain\Money;
use Wf\Http\Loans;
use Wf\View\Conflict;

/**
 * I finanziamenti e la simulazione. Stessi limiti, con nomi leggibili nell'indirizzo della simulazione.
 */

$plan = [
    Loans::NAME_FIELD => ['type' => Validator::TEXT, 'max' => Loans::NAME_MAX],
    Loans::PRINCIPAL_FIELD => ['type' => Validator::DECIMAL, 'max' => Money::MAX_LENGTH],
    Loans::RATE_FIELD => ['type' => Validator::DECIMAL, 'max' => Money::MAX_LENGTH],
    Loans::TERM_FIELD => ['type' => Validator::NUMBER, 'max' => Loans::TERM_MAX_LENGTH],
    Loans::FEES_FIELD => ['type' => Validator::DECIMAL, 'max' => Money::MAX_LENGTH],
    Loans::START_FIELD => ['type' => Validator::DATE, 'max' => CalendarDate::LENGTH],
];

$simulation = [
    Routes::LOAN_PRINCIPAL => $plan[Loans::PRINCIPAL_FIELD],
    Routes::LOAN_RATE => $plan[Loans::RATE_FIELD],
    Routes::LOAN_TERM => $plan[Loans::TERM_FIELD],
    Routes::LOAN_FEES => $plan[Loans::FEES_FIELD],
    Routes::LOAN_START => $plan[Loans::START_FIELD],
];

$named = [
    Loans::IDENTIFIER_FIELD => ['type' => Validator::PATTERN, 'shape' => Repository::IDENTIFIER_SHAPE],
    Version::FIELD => ['type' => Validator::PATTERN, 'shape' => Version::SHAPE, 'max' => Version::DIGITS],
];

$year = [Routes::YEAR => ['type' => Validator::PATTERN, 'shape' => Repository::IDENTIFIER_SHAPE]];
$cursor = [Routes::CURSOR => ['type' => Validator::PATTERN, 'shape' => Page::SHAPE]];
/*
 * L'esito di un invio e la riga che una cancellazione offre di riportare indietro.
 */
$outcome = [
    Routes::OUTCOME => ['type' => Validator::CHOICE, 'values' => Routes::OUTCOMES],
    Routes::UNDO => ['type' => Validator::PATTERN, 'shape' => PublicId::SHAPE, 'max' => PublicId::LENGTH],
];

return [
    'index' => [Validator::QUERY => $simulation + $year + $cursor + $outcome],
    'show' => [Validator::QUERY => $year + $outcome],
    'create' => [Validator::QUERY => $year + $cursor, Validator::FORM => $plan],
    // Le scelte che risolvono un conflitto, una per campo.
    'save' => [Validator::QUERY => $year, Validator::FORM => $plan + $named + Conflict::schema($plan)],
    'remove' => [Validator::FORM => $named],
    // La rata nasce dal finanziamento com'è adesso: basta dire quale.
    'instalment' => [Validator::FORM => [Loans::IDENTIFIER_FIELD => $named[Loans::IDENTIFIER_FIELD]]],
];
