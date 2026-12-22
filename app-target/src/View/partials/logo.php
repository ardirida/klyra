<?php
declare(strict_types=1);

/**
 * Il logo, intero e in linea: il logotipo in currentColor segue il tema senza lampo.
 *
 * @markup logo
 *
 * @var array{name: string} $data
 */
$logo = (string) file_get_contents(dirname(__DIR__) . '/brand/logo-full.svg');

// Il colore sull'elemento radice serve solo al file aperto da solo: qui si toglie.
$logo = (string) preg_replace('/(<svg\b[^>]*?)\scolor="[^"]*"/', '$1', $logo, 1);

// Il titolo del disegno è il nome del prodotto, dal catalogo.
$logo = (string) preg_replace(
    '~<title id="logo-full-title">[^<]*</title>~',
    '<title id="logo-full-title">' . htmlspecialchars($data['name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</title>',
    $logo,
    1,
);
?>
<?= $logo ?>
