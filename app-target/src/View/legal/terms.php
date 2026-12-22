<?php
declare(strict_types=1);

/**
 * I termini di servizio.
 *
 * Documento e non microcopy: dal catalogo arriva la sola cornice, cioè il
 * titolo, il nome del prodotto e il collegamento per tornare indietro.
 *
 * La vetrina ne serve la versione statica, composta da `php tools/marchio.php
 * --genera` come quella dell'informativa: lo stesso testo e un'altra cornice.
 *
 * @prose il testo di questo file è un documento e non microcopy, quindi non
 * passa dal catalogo: si legge per intero come l'informativa.
 *
 * Sta nella carta larga delle schede centrate, e ogni sezione è il suo titolo
 * accanto ai suoi paragrafi.
 *
 * @var array{view: string, title: string, name: string, share: ?array, back: string, backLabel: string} $data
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

    <div class="k-fuori-intro"><p class="wf-panel__text">Questi termini regolano l'uso di <?= htmlspecialchars($data['name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>. Usando il servizio li accetti.</p></div>

    <div class="k-fuori-testo">
    <section>
        <h2 class="wf-panel__heading">Che cos'è questo servizio</h2>
        <div>
        <p class="wf-panel__text">Uno strumento per registrare i tuoi conti e i tuoi movimenti e per vedere come potrebbero evolvere nel tempo. Non è un servizio di consulenza finanziaria, non è un intermediario e non gestisce denaro per te.</p>
        </div>
    </section>
    <section>
        <h2 class="wf-panel__heading">Le proiezioni sono stime</h2>
        <div>
        <p class="wf-panel__text">Le proiezioni e gli scenari che il prodotto mostra sono il risultato di una simulazione statistica (metodo Monte Carlo) applicata ai dati che inserisci tu e alle ipotesi che scegli. Sono stime, non previsioni certe e non promesse di rendimento: il futuro reale può discostarsene, anche di molto. Nessuna decisione finanziaria dovrebbe fondarsi soltanto su questi numeri.</p>
        </div>
    </section>
    <section>
        <h2 class="wf-panel__heading">Limitazioni di responsabilità</h2>
        <div>
        <p class="wf-panel__text">Il servizio è fornito così com'è. Chi gestisce l'installazione fa il possibile perché funzioni e perché i tuoi dati siano al sicuro, ma non risponde delle decisioni che prendi sulla base delle stime, né dei danni che derivano da un uso improprio del servizio o da eventi fuori dal suo controllo. Restano fermi i diritti che la legge ti riconosce e che non si possono escludere.</p>
        </div>
    </section>
    <section>
        <h2 class="wf-panel__heading">Foro competente</h2>
        <div>
        <p class="wf-panel__text">Per le controversie che riguardano questi termini è competente il foro del luogo in cui ha sede chi gestisce l'installazione, salvo il foro inderogabile del consumatore quando la legge lo prevede.</p>
        </div>
    </section>
    <section>
        <h2 class="wf-panel__heading">Dove leggere il resto</h2>
        <div>
        <p class="wf-panel__text">Per i tuoi dati personali vale l'<a class="wf-link" href="<?= htmlspecialchars(\Wf\Core\Url::to(\Wf\Core\Routes::NOTICE), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">informativa</a>, dove trovi anche l'indirizzo a cui scrivere.</p>
        </div>
    </section>
    </div>
    <a class="k-collegamento" href="<?= htmlspecialchars(\Wf\Core\Url::to($data['back']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><?= htmlspecialchars($data['backLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></a>
    </div>
</main>
<?php require __DIR__ . '/../partials/foot.php'; ?>
