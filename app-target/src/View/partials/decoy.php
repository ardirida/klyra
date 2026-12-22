<?php
declare(strict_types=1);

/**
 * Le due trappole di ogni modulo pubblico: il campo esca e il marcatore temporale.
 *
 * Il campo esca è nascosto in tre modi che non si sostituiscono l'uno con l'altro.
 *
 * @var array{decoyId: string, decoyLabel: string, decoyField: string, stampField: string, stamp: string} $data
 */

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
        <input type="hidden" name="<?= $escape($data['stampField']) ?>" value="<?= $escape($data['stamp']) ?>">
        <p class="wf-field wf-decoy" aria-hidden="true" inert>
            <label class="wf-field__label" for="<?= $escape($data['decoyId']) ?>"><?= $escape($data['decoyLabel']) ?></label>
            <input class="wf-field__input" id="<?= $escape($data['decoyId']) ?>" type="text" name="<?= $escape($data['decoyField']) ?>" autocomplete="off" tabindex="-1">
        </p>
