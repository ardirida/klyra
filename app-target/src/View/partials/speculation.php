<?php
declare(strict_types=1);

/**
 * Le destinazioni che il browser prepara prima che qualcuno le chieda.
 *
 * Il testo è JSON e non si codifica come HTML: la composizione codifica a monte
 * le sequenze che chiuderebbero l'elemento.
 *
 * @markup speculation
 *
 * @var array{nonce: string, speculation: ?string} $navigation
 */
if (($navigation['speculation'] ?? null) === null) {
    return;
}
?>
<script type="<?= htmlspecialchars(\Wf\View\Speculation::TYPE, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" nonce="<?= htmlspecialchars($navigation['nonce'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><?= $navigation['speculation'] ?></script>
