<?php
declare(strict_types=1);

/**
 * Il campo del codice a sei cifre: un campo solo, disegnato a caselle.
 *
 * @var array{passcode: array{invalid?: bool, id: string, name: string, label: string, hint: string, length: int, autofocus: bool, describedBy: ?string}} $data
 */

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$passcode = $data['passcode'];
$id = $passcode['id'];
$described = $passcode['describedBy'] === null ? $id . '-hint' : $id . '-hint ' . $passcode['describedBy'];
?>
        <div class="wf-field wf-field--passcode k-lab k-fuori-otp">
            <label class="wf-field__label" for="<?= $escape($id) ?>"><?= $escape($passcode['label']) ?></label>
            <span class="wf-passcode">
                <span class="wf-passcode__cells k-fuori-caselle" aria-hidden="true"<?= ($passcode['invalid'] ?? false) ? ' data-errore' : '' ?>>
<?php for ($cell = 0; $cell < (int) $passcode['length']; $cell++): ?>
                    <span class="wf-passcode__cell"></span>
<?php endfor; ?>
                </span>
                <input class="wf-field__input wf-field__input--passcode" id="<?= $escape($id) ?>" type="text" name="<?= $escape($passcode['name']) ?>" inputmode="numeric" autocomplete="one-time-code" enterkeyhint="send" autocapitalize="off" autocorrect="off" spellcheck="false" maxlength="<?= (int) $passcode['length'] ?>" required<?= $passcode['autofocus'] ? ' autofocus' : '' ?><?= ($passcode['invalid'] ?? false) ? ' aria-invalid="true"' : '' ?> aria-describedby="<?= $escape($described) ?>" data-wf-passcode>
            </span>
            <span class="wf-field__hint k-aiuto" id="<?= $escape($id) ?>-hint"><?= $escape($passcode['hint']) ?></span>
        </div>
