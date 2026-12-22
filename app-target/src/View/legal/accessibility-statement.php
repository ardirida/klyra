<?php
declare(strict_types=1);

/**
 * La dichiarazione di accessibilità.
 *
 * Come l'informativa, è un documento che si legge per intero: le frasi stanno
 * nel catalogo, una chiave per paragrafo, nell'ordine di LegalText::TEXTS, e
 * questo file è l'impaginazione. La data dell'ultima verifica con una persona e
 * l'indirizzo per segnalare una barriera arrivano già pronti: un documento che
 * li ripetesse comincerebbe a mentire quando cambiano. Le parti che non
 * raggiungono il livello sono gli scostamenti dichiarati, letti uno per uno:
 * quando non ce n'è nessuno la pagina lo dice, e dice che cosa resta fuori
 * dalla verifica.
 *
 * Sta nella carta larga delle schede centrate, e ogni sezione è il suo titolo
 * accanto ai suoi paragrafi.
 *
 * @var array{view: string, title: string, name: string, share: ?array, verified: ?string, channel: string, back: string, backLabel: string} $data
 * @markup statement.barrier.write
 */
?>
<?php
$script = false;
require __DIR__ . '/../partials/document.php';
?>
<?php require __DIR__ . '/../partials/reading.php'; ?>
<main class="wf-panel wf-panel--wide k-fuori-colonna k-fuori-larga">
    <div class="k-card k-fuori-carta k-fuori-lettura">
    <p class="wf-panel__mark k-fuori-logo">
<?php require __DIR__ . '/../partials/logo.php'; ?>
    </p>
    <h1 class="wf-panel__title k-display"><?= htmlspecialchars($data['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></h1>
<?php
$document = $data['document'];
$say = static fn (string $key): string => htmlspecialchars($document[$key], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$channel = htmlspecialchars($data['channel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>

    <div class="k-fuori-intro"><p class="wf-panel__text"><?= $say('statement.intro') ?></p></div>

    <div class="k-fuori-testo">
    <section>
        <h2 class="wf-panel__heading"><?= $say('statement.level.heading') ?></h2>
        <div>
        <p class="wf-panel__text"><?= $say('statement.level.threshold') ?></p>
        <p class="wf-panel__text"><?= $say('statement.level.contrast') ?></p>
        <p class="wf-panel__text"><?= $say('statement.level.keyboard') ?></p>
        <p class="wf-panel__text"><?= $say('statement.level.names') ?></p>
        <p class="wf-panel__text"><?= $say('statement.level.colour') ?></p>
        <p class="wf-panel__text"><?= $say('statement.level.motion') ?></p>
        </div>
    </section>
    <section>
        <h2 class="wf-panel__heading"><?= $say('statement.checks.heading') ?></h2>
        <div>
        <p class="wf-panel__text"><?= $say('statement.checks.machine') ?></p>
        <p class="wf-panel__text"><?= $say('statement.checks.people') ?></p>
<?php if ($data['verified'] !== null): ?>
        <p class="wf-panel__text"><?= htmlspecialchars(\Wf\View\Text::fill($document['statement.checks.verified'], ['date' => $data['verified']]), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
<?php endif; ?>
        </div>
    </section>
    <section>
        <h2 class="wf-panel__heading"><?= $say('statement.gaps.heading') ?></h2>
        <div>
        <p class="wf-panel__text"><?= $say('statement.gaps.none') ?></p>
        <p class="wf-panel__text"><?= $say('statement.gaps.limits') ?></p>
        <p class="wf-panel__text"><?= $say('statement.gaps.platform') ?></p>
        <p class="wf-panel__text"><?= $say('statement.gaps.independent') ?></p>
        <p class="wf-panel__text"><?= $say('statement.gaps.narrow') ?></p>
        <p class="wf-panel__text"><?= $say('statement.gaps.forced') ?></p>
        </div>
    </section>
    <section>
        <h2 class="wf-panel__heading"><?= $say('statement.barrier.heading') ?></h2>
        <div>
        <p class="wf-panel__text"><?= str_replace('{channel}', '<a class="wf-link" href="mailto:' . $channel . '">' . $channel . '</a>', $say('statement.barrier.write')) ?></p>
        <p class="wf-panel__text"><?= $say('statement.barrier.details') ?></p>
        <p class="wf-panel__text"><?= $say('statement.barrier.reply') ?></p>
        </div>
    </section>
    </div>
    <a class="k-collegamento" href="<?= htmlspecialchars(\Wf\Core\Url::to($data['back']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><?= htmlspecialchars($data['backLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></a>
    </div>
</main>
<?php require __DIR__ . '/../partials/foot.php'; ?>
