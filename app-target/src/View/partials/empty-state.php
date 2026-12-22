<?php
declare(strict_types=1);

/**
 * Lo stato vuoto: "non c'è ancora niente" e "il filtro non trova niente" si dicono in modo diverso.
 *
 * @var array{filtered: bool, title: string, text: string, action: array{label: string, path: string}} $component
 */
$family = $component['filtered'] ? 'filtered' : 'absolute';
?>
<div class="wf-empty k-vuoto" data-wf-empty="<?= $family ?>">
    <div class="k-vuoto-figura" aria-hidden="true"><svg width="24" height="24" stroke-width="2" focusable="false"><use href="#wf-icon-<?= $family ?>"/></svg></div>
    <p><?= htmlspecialchars($component['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
    <p><?= htmlspecialchars($component['text'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
    <p class="m-0"><a class="k-b k-b-secondario k-b-sm" href="<?= htmlspecialchars(\Wf\Core\Url::to($component['action']['path']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><?= htmlspecialchars($component['action']['label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></a></p>
</div>
