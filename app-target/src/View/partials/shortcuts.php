<?php
declare(strict_types=1);

/**
 * La mappa delle scorciatoie da tastiera, dalla stessa classe che lo script legge.
 *
 * @var array{title: string, text: string, rule: string, columns: array{keys: string, what: string, where: string}, scopes: array{global: string, layer: string}, close: string, entries: list<array{keys: string, label: string, scope: string, inFields: bool}>, id: string} $shortcuts
 */
$out = (static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
?>
<dialog class="wf-shortcuts k-finestra" id="<?= $out($shortcuts['id']) ?>" aria-labelledby="shortcuts-title" aria-describedby="shortcuts-text" closedby="any">
    <div class="k-finestra-corpo">
        <div>
            <h2 class="m-0 [font-size:var(--k-a-title)]! [font-weight:var(--k-w-strong)]! [letter-spacing:-0.02em]!" id="shortcuts-title"><?= $out($shortcuts['title']) ?></h2>
        </div>
        <p class="k-scheda-riga m-0!" id="shortcuts-text"><?= $out($shortcuts['text']) ?></p>
        <p class="k-scheda-riga m-0!"><?= $out($shortcuts['rule']) ?></p>
        <div class="[overflow-x:auto]!">
            <table class="k-tab">
                <caption class="sr-only"><?= $out($shortcuts['title']) ?></caption>
                <thead>
                    <tr>
                        <th scope="col"><?= $out($shortcuts['columns']['keys']) ?></th>
                        <th scope="col"><?= $out($shortcuts['columns']['what']) ?></th>
                        <th scope="col"><?= $out($shortcuts['columns']['where']) ?></th>
                    </tr>
                </thead>
                <tbody>
<?php foreach ($shortcuts['entries'] as $entry): ?>
                    <tr>
                        <th scope="row"><kbd class="k-tasto"><?= $out($entry['keys']) ?></kbd></th>
                        <td><?= $out($entry['label']) ?></td>
                        <td class="[color:var(--k-ink-2)]!"><?= $out($entry['scope'] === \Wf\View\Shortcuts::SCOPE_GLOBAL ? $shortcuts['scopes']['global'] : $shortcuts['scopes']['layer']) ?></td>
                    </tr>
<?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="flex! justify-end!">
            <form class="contents" method="dialog"><button class="k-b k-b-quieto k-b-sm" type="submit"><?= $out($shortcuts['close']) ?></button></form>
        </div>
    </div>
</dialog>
