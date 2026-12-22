<?php
declare(strict_types=1);

use Wf\View\Asset;

/**
 * L'apertura del documento: tipo, elemento radice, intestazione e script del prodotto.
 *
 * Le regole critiche stanno in linea e la politica dei contenuti ne porta l'impronta,
 * calcolata sullo stesso testo che si stampa.
 *
 * @markup view, critical
 *
 * @var array{view: string, share: array{site: string, title: string, description: string, imageAlt: string, url: string, image: string, imageWidth: string, imageHeight: string, type: string, locale: string, card: string}|null} $data
 */
$withScript = $script ?? true;
$revisionNote = $revision ?? null;
$critical = Asset::inlineStyle();
?>
<!doctype html>
<html<?= $data['view'] ?><?= $withScript ? ' data-wf-starting' : '' ?>>
<head>
<?php if ($revisionNote !== null): ?>
<!-- <?= htmlspecialchars($revisionNote, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?> -->
<?php endif; ?>
<?php require __DIR__ . '/head.php'; ?>
<style><?= $critical ?></style>
<?php if ($withScript): ?>
<script src="<?= htmlspecialchars(Asset::url('/assets/js/app.js'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" defer></script>
<?php endif; ?>
