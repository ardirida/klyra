<?php
declare(strict_types=1);

/**
 * Il piccolo calcolo che il modulo chiede a chi ha già sbagliato una volta.
 *
 * I due campi ci sono sempre, anche a difficoltà zero, per non dire chi ha sbagliato.
 *
 * @var array{view: string, challengeField: string, solutionField: string, challenge: string} $data
 */

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$proofWait = \Wf\View\Text::catalog(\Wf\View\Preferences::rootAttributes($data['view'])['lang'] ?? \Wf\Core\Language::DEFAULT)['proof.wait'] ?? '';
?>
        <input type="hidden" name="<?= $escape($data['challengeField']) ?>" value="<?= $escape($data['challenge']) ?>">
        <input type="hidden" name="<?= $escape($data['solutionField']) ?>" value="" data-wf-proof="<?= $escape($data['challengeField']) ?>" data-wf-proof-wait="<?= $escape($proofWait) ?>">
