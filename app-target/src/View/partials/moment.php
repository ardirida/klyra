<?php
declare(strict_types=1);

/**
 * A quando si riferiscono i numeri della schermata: il server stampa «adesso» e lo script tiene la riga vera.
 *
 * @var array{navigation: array{moment: array{received: string, at: string, moment: string, minute: string, minutes: string, hour: string, hours: string, stale: string, changed: string, reload: string}}} $data
 */
$moment = $data['navigation']['moment'];
$momentOut = (static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
?>
    <div class="wf-moment k-agg"
       data-wf-moment="<?= $momentOut($moment['received']) ?>"
       data-wf-moment-moment="<?= $momentOut($moment['moment']) ?>"
       data-wf-moment-minute="<?= $momentOut($moment['minute']) ?>"
       data-wf-moment-minutes="<?= $momentOut($moment['minutes']) ?>"
       data-wf-moment-hour="<?= $momentOut($moment['hour']) ?>"
       data-wf-moment-hours="<?= $momentOut($moment['hours']) ?>"
       data-wf-moment-stale="<?= $momentOut($moment['stale']) ?>"
       data-wf-moment-changed="<?= $momentOut($moment['changed']) ?>">
        <svg width="14" height="14" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-clock"/></svg>
        <span class="wf-moment__age" title="<?= $momentOut($moment['at']) ?>"><?= $momentOut($moment['moment']) ?></span>
        <span class="wf-moment__note [color:var(--k-ink-2)]!" role="status"></span>
        <button class="wf-moment__reload k-b k-b-quieto k-b-sm [margin-inline-start:auto]!" type="button" hidden><svg class="k-ico" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-reload"/></svg><?= $momentOut($moment['reload']) ?></button>
    </div>
