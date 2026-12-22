<?php
declare(strict_types=1);

use Wf\Security\ApiToken;

/**
 * L'elenco dei conti dell'API pubblica. Non accetta niente e dichiara la forma della risposta.
 */
return [
    'index' => [
        'doc' => [
            'summary' => 'I conti in servizio dello spazio, con il saldo di ciascuno.',
            'scope' => ApiToken::ACCOUNTS_READ,
            'item' => [
                ['field' => 'id', 'type' => 'string', 'note' => 'l\'identificativo pubblico del conto'],
                ['field' => 'name', 'type' => 'string', 'note' => 'il nome del conto'],
                ['field' => 'type', 'type' => 'string', 'note' => 'il tipo di conto'],
                ['field' => 'liquid', 'type' => 'boolean', 'note' => 'se il saldo è denaro subito disponibile'],
                ['field' => 'balance.amount', 'type' => 'integer', 'note' => 'il saldo in centesimi'],
                ['field' => 'balance.currency', 'type' => 'string', 'note' => 'la moneta del conto, tre lettere'],
            ],
        ],
    ],
];
