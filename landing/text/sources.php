<?php
declare(strict_types=1);

/**
 * Le fonti dei numeri della vetrina: il comando che produce il numero e il motivo che lo legge.
 */

return [
    'years' => [
        'command' => 'php tools/vetrina.php --prodotto',
        'pattern' => '/^Anni guardati da ogni proiezione: ([0-9]+)$/m',
    ],
    'stories' => [
        'command' => 'php tools/vetrina.php --prodotto',
        'pattern' => '/^Storie simulate per ogni stima: ([0-9]+)$/m',
    ],
];
