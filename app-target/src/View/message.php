<?php
declare(strict_types=1);

/**
 * Una pagina con un solo messaggio e, se serve, un passo avanti.
 *
 * @var array{view: string, title: string, name: string, share: ?array, heading: string, text: string, linkLabel: ?string, linkPath: ?string} $data
 */
$linkLabel = $data['linkLabel'];
?>
<?php
$script = false;
require __DIR__ . '/partials/document.php';
?>
<body class="wf-body wf-body--centred k-fondo k-fuori" data-direzione="lastra">
<?php require __DIR__ . '/partials/icons.php'; ?>
<main class="wf-panel k-fuori-colonna">
    <div class="k-card k-fuori-carta">
    <p class="wf-panel__mark k-fuori-logo">
<?php require __DIR__ . '/partials/logo.php'; ?>
    </p>
    <h1 class="wf-panel__title k-display"><?= htmlspecialchars($data['heading'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></h1>
    <div class="k-fuori-intro"><p><?= htmlspecialchars($data['text'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p></div>
<?php if ($linkLabel !== null): ?>
    <div class="k-fuori-azioni">
        <a class="k-b k-b-principale" href="<?= htmlspecialchars(\Wf\Core\Url::to((string) $data['linkPath']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><?= htmlspecialchars($linkLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></a>
    </div>
<?php endif; ?>
<?php if (($data['signOut'] ?? null) !== null): $signOut = $data['signOut']; ?>
    <form class="wf-form wf-panel__exit k-fuori-azioni" method="post" action="<?= htmlspecialchars(\Wf\Core\Url::to((string) $signOut['path']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
        <input type="hidden" name="<?= htmlspecialchars((string) $signOut['tokenField'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" value="<?= htmlspecialchars((string) $signOut['token'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
        <button class="k-b k-b-quieto" type="submit"><?= htmlspecialchars((string) $signOut['label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></button>
    </form>
<?php endif; ?>
    </div>
</main>
<?php require __DIR__ . '/partials/foot.php'; ?>
