<?php
declare(strict_types=1);

/**
 * Il campo in cui si sceglie una password, con le sue regole sotto.
 *
 * La seconda regola non si spunta: l'elenco delle password diffuse sta sul server.
 *
 * @var array{password: array{invalid?: bool, id: string, name: string, label: string, hint: string, min: int, max: int, autofocus: bool, describedBy: ?string, rulesLabel: string, rules: list<array{key: ?string, min: ?int, text: string, note: ?string, met: string, unmet: string, announceMet: string, announceUnmet: string}>, reveal: string}} $data
 */

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$password = $data['password'];

/* Fuori dal guscio le regole stanno sotto il campo senza titolo visibile. */
$outside = $passwordOutside ?? false;
$id = $password['id'];
$described = [$id . '-rules', $id . '-hint'];

if ($password['describedBy'] !== null) {
    $described[] = $password['describedBy'];
}
?>
        <div class="wf-field wf-field--secret k-ip-segreto" data-wf-password>
            <div class="k-lab">
            <label class="wf-field__label" for="<?= $escape($id) ?>"><?= $escape($password['label']) ?></label>
            <span class="k-in"<?= ($password['invalid'] ?? false) ? ' data-errore' : '' ?>><span class="wf-field__control k-ip-password">
                <input class="wf-field__input wf-field__input--secret" id="<?= $escape($id) ?>" type="password" name="<?= $escape($password['name']) ?>" autocomplete="new-password" enterkeyhint="send" maxlength="<?= (int) $password['max'] ?>" required<?= $password['autofocus'] ? ' autofocus' : '' ?><?= ($password['invalid'] ?? false) ? ' aria-invalid="true"' : '' ?> aria-describedby="<?= $escape(implode(' ', $described)) ?>">
                <button class="wf-field__reveal k-i" type="button" aria-pressed="false" aria-controls="<?= $escape($id) ?>" data-wf-show-password hidden>
                    <svg class="wf-field__reveal-show" width="24" height="24" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-eye"/></svg>
                    <svg class="wf-field__reveal-hide" width="24" height="24" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-eye-off"/></svg>
                    <span class="sr-only"><?= $escape($password['reveal']) ?></span>
                </button>
            </span></span>
            <span class="wf-field__hint k-aiuto" id="<?= $escape($id) ?>-hint"><?= $escape($password['hint']) ?></span>
            </div>
            <div class="<?= $outside ? 'k-fuori-regole' : 'k-ip-regole' ?>">
                <strong class="<?= $outside ? 'sr-only' : '' ?>" id="<?= $escape($id) ?>-rules-title"><?= $escape($password['rulesLabel']) ?></strong>
                <ul class="wf-rules" id="<?= $escape($id) ?>-rules" aria-labelledby="<?= $escape($id) ?>-rules-title">
<?php foreach ($password['rules'] as $rule): ?>
<?php if ($rule['key'] !== null): ?>
                    <li class="wf-rules__item" data-wf-rule="<?= $escape($rule['key']) ?>" data-wf-min="<?= (int) $rule['min'] ?>" data-wf-met-text="<?= $escape($rule['met']) ?>" data-wf-unmet-text="<?= $escape($rule['unmet']) ?>" data-wf-announce-met="<?= $escape($rule['announceMet']) ?>" data-wf-announce-unmet="<?= $escape($rule['announceUnmet']) ?>"><svg class="wf-rules__mark" width="24" height="24" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-check"/></svg> <?= $escape($rule['text']) ?><span class="sr-only" data-wf-rule-state>: <?= $escape($rule['unmet']) ?></span></li>
<?php else: ?>
                    <li class="wf-rules__item wf-rules__item--deferred"><svg class="wf-rules__mark" width="24" height="24" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-check"/></svg> <?= $escape($rule['text']) ?> <small class="wf-rules__note"><?= $escape((string) $rule['note']) ?></small></li>
<?php endif; ?>
<?php endforeach; ?>
                </ul>
            </div>
            <p class="sr-only" role="status" data-wf-rules-status></p>
        </div>
