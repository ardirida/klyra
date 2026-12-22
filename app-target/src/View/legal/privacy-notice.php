<?php
declare(strict_types=1);

/**
 * L'informativa che si accetta alla registrazione.
 *
 * Il testo è un documento: si legge per intero, si cita per versione, e la
 * sua impronta è ciò che il registro dei consensi conserva. Le sue frasi stanno
 * nel catalogo come ogni altra frase che una persona legge, una chiave per
 * paragrafo nell'ordine di LegalText::TEXTS; questo file ne è l'impaginazione.
 *
 * Ogni modifica a questo file o alle sue frasi nel catalogo produce un'impronta
 * nuova, e da quel momento i
 * consensi raccolti prima continuano a nominare la versione precedente. È
 * voluto: è l'unico modo di sapere che cosa una persona aveva davvero davanti.
 *
 * Gli attributi delle preferenze visive arrivano già composti e già
 * codificati, e per questo si stampano senza passare da una seconda
 * codifica: la riga che li porta è identica in ogni schermata, e il posto
 * dove scriverla una volta sola è chi la compone.
 *
 * Sta nella carta larga delle schede centrate, e ogni sezione è il suo titolo
 * accanto ai suoi paragrafi.
 *
 * @var array{view: string, title: string, name: string, share: ?array, version: string, updated: string, channel: string, back: string, backLabel: string} $data
 * @markup notice.contact.text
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

    <div class="k-fuori-intro"><p class="wf-panel__text"><?= $say('notice.intro') ?></p></div>
    <p class="wf-panel__meta k-fuori-versione"><?= htmlspecialchars(\Wf\View\Text::fill($document['notice.version'], ['version' => $data['version'], 'updated' => $data['updated']]), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>

    <div class="k-fuori-testo">
    <section>
        <h2 class="wf-panel__heading"><?= $say('notice.holder.heading') ?></h2>
        <div>
        <p class="wf-panel__text"><?= $say('notice.holder.text') ?></p>
        </div>
    </section>
    <section>
        <h2 class="wf-panel__heading"><?= $say('notice.data.heading') ?></h2>
        <div>
        <p class="wf-panel__text"><?= $say('notice.data.identity') ?></p>
        <p class="wf-panel__text"><?= $say('notice.data.content') ?></p>
        <p class="wf-panel__text"><?= $say('notice.data.log') ?></p>
        </div>
    </section>
    <section>
        <h2 class="wf-panel__heading"><?= $say('notice.purpose.heading') ?></h2>
        <div>
        <p class="wf-panel__text"><?= $say('notice.purpose.text') ?></p>
        </div>
    </section>
    <section>
        <h2 class="wf-panel__heading"><?= $say('notice.basis.heading') ?></h2>
        <div>
        <p class="wf-panel__text"><?= $say('notice.basis.text') ?></p>
        </div>
    </section>
    <section>
        <h2 class="wf-panel__heading"><?= $say('notice.recipients.heading') ?></h2>
        <div>
        <p class="wf-panel__text"><?= $say('notice.recipients.text') ?></p>
        </div>
    </section>
    <section>
        <h2 class="wf-panel__heading"><?= $say('notice.cookies.heading') ?></h2>
        <div>
        <p class="wf-panel__text"><?= $say('notice.cookies.text') ?></p>
        <p class="wf-panel__text"><?= $say('notice.cookies.storage') ?></p>
        </div>
    </section>
    <section>
        <h2 class="wf-panel__heading"><?= $say('notice.retention.heading') ?></h2>
        <div>
        <p class="wf-panel__text"><?= $say('notice.retention.text') ?></p>
        <p class="wf-panel__text"><?= $say('notice.retention.backups') ?></p>
        </div>
    </section>
    <section>
        <h2 class="wf-panel__heading"><?= $say('notice.rights.heading') ?></h2>
        <div>
        <p class="wf-panel__text"><?= $say('notice.rights.text') ?></p>
        <p class="wf-panel__text"><?= $say('notice.rights.consent') ?></p>
        </div>
    </section>
    <section>
        <h2 class="wf-panel__heading"><?= $say('notice.changes.heading') ?></h2>
        <div>
        <p class="wf-panel__text"><?= $say('notice.changes.text') ?></p>
        </div>
    </section>
    <section>
        <h2 class="wf-panel__heading"><?= $say('notice.contact.heading') ?></h2>
        <div>
        <p class="wf-panel__text"><?= str_replace('{channel}', '<a class="wf-link" href="mailto:' . $channel . '">' . $channel . '</a>', $say('notice.contact.text')) ?></p>
        </div>
    </section>
    </div>
    <a class="k-collegamento" href="<?= htmlspecialchars(\Wf\Core\Url::to($data['back']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><?= htmlspecialchars($data['backLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></a>
    </div>
</main>
<?php require __DIR__ . '/../partials/foot.php'; ?>
