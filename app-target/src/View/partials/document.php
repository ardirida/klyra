<?php
declare(strict_types=1);

use Wf\Core\Response;

/**
 * La testa del documento, dalla prima riga alla chiusura dell'intestazione.
 *
 * Se il prologo è già partito qui si stampano solo il titolo e la chiusura.
 *
 * @var array{view: string, title: string, name: string, share: ?array} $data
 */
if (!Response::streaming()) {
    require __DIR__ . '/prologue.php';
}
?>
<title><?= htmlspecialchars($data['title'] . ' - ' . $data['name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></title>
</head>
