<?php
declare(strict_types=1);

use Wf\View\Text;

/*
 * L'italiano riflesso, per guardare il prodotto scritto al contrario: calcolato
 * su ogni chiave del catalogo, rovescia i caratteri interi e lascia i segnaposto.
 *
 * @return array<string, string>
 */

/** @var array<string, string> $source */
$source = require __DIR__ . '/it.php';

$mirror = static function (string $value): string {
    $parts = preg_split(
        '/(' . preg_quote(Text::OPEN, '/') . '[^' . preg_quote(Text::CLOSE, '/') . ']*' . preg_quote(Text::CLOSE, '/') . ')/u',
        $value,
        -1,
        PREG_SPLIT_DELIM_CAPTURE,
    );

    if ($parts === false) {
        return $value;
    }

    $mirrored = '';

    foreach ($parts as $index => $part) {
        $mirrored .= $index % 2 === 1
            ? $part
            : implode('', array_reverse((array) preg_split('//u', $part, -1, PREG_SPLIT_NO_EMPTY)));
    }

    return $mirrored;
};

$catalog = [];

foreach ($source as $key => $value) {
    $catalog[$key] = $mirror($value);
}

return $catalog;
