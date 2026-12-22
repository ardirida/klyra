<?php
declare(strict_types=1);

use Wf\Core\Routes;
use Wf\Security\Validator;
use Wf\Data\PublicId;
use Wf\Data\Trash as TrashStore;
use Wf\Http\Trash;

/**
 * Il cestino e il ritorno di una o più righe. Il controller verifica ogni specie contro l'elenco chiuso.
 */

return [
    'index' => [
        Validator::QUERY => [
            Routes::OUTCOME => ['type' => Validator::CHOICE, 'values' => Routes::OUTCOMES],
        ],
    ],
    'restore' => [
        Validator::FORM => [
            Trash::KIND_FIELD => ['type' => Validator::CHOICE, 'values' => TrashStore::KINDS],
            Trash::ITEM_FIELD => [
                'type' => Validator::PATTERN,
                'shape' => PublicId::SHAPE,
                'max' => PublicId::LENGTH,
            ],
            Trash::BACK_FIELD => [
                'type' => Validator::CHOICE,
                'values' => [Trash::BACK_LIST],
            ],
        ],
    ],
    'restoreMany' => [
        Validator::FORM => [
            Trash::CHOSEN_FIELD => [
                'type' => Validator::PATTERN,
                'shape' => Trash::CHOSEN_SHAPE,
                'max' => Trash::CHOSEN_MAX,
            ],
        ],
    ],
];
