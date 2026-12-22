<?php
declare(strict_types=1);

use Wf\Security\ApiToken;

/**
 * Gli obiettivi dell'API pubblica. Nessun parametro in ingresso.
 */
return [
    'index' => [
        'doc' => [
            'summary' => 'Gli obiettivi dello spazio, con la cifra da raggiungere.',
            'scope' => ApiToken::GOALS_READ,
            'item' => [
                ['field' => 'id', 'type' => 'string', 'note' => 'l\'identificativo pubblico dell\'obiettivo'],
                ['field' => 'name', 'type' => 'string', 'note' => 'il nome dell\'obiettivo'],
                ['field' => 'target.amount', 'type' => 'integer', 'note' => 'la cifra da raggiungere in centesimi'],
                ['field' => 'target.currency', 'type' => 'string', 'note' => 'la moneta, tre lettere'],
                ['field' => 'due', 'type' => 'string|null', 'note' => 'la data entro cui, oppure nullo se non c\'è'],
                ['field' => 'status', 'type' => 'string', 'note' => 'lo stato dell\'obiettivo'],
            ],
        ],
    ],
];
