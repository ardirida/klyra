<?php
declare(strict_types=1);

use Wf\Security\ApiToken;

/**
 * I movimenti dell'API pubblica, e la forma con le sole uscite in via di dismissione.
 */
$item = [
    ['field' => 'id', 'type' => 'string', 'note' => 'l\'identificativo pubblico del movimento'],
    ['field' => 'name', 'type' => 'string', 'note' => 'il nome del movimento'],
    ['field' => 'direction', 'type' => 'string', 'note' => 'il verso: «in» per un\'entrata, «out» per un\'uscita'],
    ['field' => 'amount.amount', 'type' => 'integer', 'note' => 'l\'importo in centesimi'],
    ['field' => 'amount.currency', 'type' => 'string', 'note' => 'la moneta dello spazio, tre lettere'],
    ['field' => 'frequency', 'type' => 'string', 'note' => 'ogni quanto il movimento torna: «monthly», «bimonthly», «quarterly», «biannual», «annual» o «biennial»; l\'elenco può crescere, e un valore che il client non conosce non è un errore'],
    ['field' => 'category', 'type' => 'string', 'note' => 'il codice della categoria'],
    ['field' => 'essential', 'type' => 'boolean', 'note' => 'se è una spesa a cui non si può rinunciare'],
];

$make = static fn (string $summary): array => [
    'doc' => ['summary' => $summary, 'scope' => ApiToken::MOVEMENTS_READ, 'item' => $item],
];

return [
    'index' => $make('Le entrate e le uscite ricorrenti dello spazio.'),
    'expenses' => $make('Le sole uscite ricorrenti. In via di dismissione: l\'elenco intero porta già il verso.'),
];
