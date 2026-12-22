<?php
declare(strict_types=1);

/**
 * Come risparmiare: la busta della settimana e le spese che non arrivano ogni mese, calcolate sui movimenti,
 * poi i consigli per area, con l'indice a sinistra che da 1024 px resta fermo mentre si scorre.
 *
 * @var array{view: string, title: string, name: string, share: ?array, navigation: array{label: string, skip: string, toggle: string, brand: string, entries: list<array{path: string, label: string, current: ?string}>, signOut: ?array{path: string, label: string, token: string, tokenField: string}}, intro: string, indexLabel: string, envelope: array{id: string, title: string, intro: string, empty: ?string, summary: ?string, wants: ?string, needsLead: string, needs: ?string, basis: string, glossary: string, rulesTitle: string, rules: list<string>}, setAside: array{id: string, title: string, intro: string, empty: ?string, summary: ?string, list: ?string, unknown: ?string, basis: string, glossary: string}, areas: list<array{id: string, title: string, intro: string, ordered: bool, tips: list<array{title: string, text: string, link: ?array{label: string, path: string}}>}>} $data
 *
 * @markup empty, summary, wants, needs, list, glossary
 */
$envelope = $data['envelope'];
$setAside = $data['setAside'];

$out = (static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
?>
<?php require __DIR__ . '/partials/document.php'; ?>
<body class="wf-body">
<div class="wf-shell k-fondo k-guscio" data-direzione="lastra">
<?php require __DIR__ . '/partials/menu.php'; ?>
<main class="wf-page k-contenuto" id="content">
    <div class="k-ge-pagina">
    <header class="k-ge-testata">
        <h1 class="wf-page__title k-display"><?= $out($data['title']) ?></h1>
        <p><?= $out($data['intro']) ?></p>
    </header>
    <div class="wf-sections k-ip-layout">
        <nav class="wf-sections__index k-ge-indice k-ip-indice" aria-label="<?= $out($data['indexLabel']) ?>">
            <ul class="wf-sections__list">
                <li><a class="wf-sections__link" href="#<?= $out($envelope['id']) ?>"><?= $out($envelope['title']) ?></a></li>
                <li><a class="wf-sections__link" href="#<?= $out($setAside['id']) ?>"><?= $out($setAside['title']) ?></a></li>
<?php foreach ($data['areas'] as $area): ?>
                <li><a class="wf-sections__link" href="#<?= $out($area['id']) ?>"><?= $out($area['title']) ?></a></li>
<?php endforeach; ?>
            </ul>
        </nav>
        <div class="wf-sections__body k-ip-sezioni">
            <section class="k-scheda k-ge-scheda k-ip-ancora" id="<?= $out($envelope['id']) ?>" aria-labelledby="<?= $out($envelope['id'] . '-title') ?>">
                <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo" id="<?= $out($envelope['id'] . '-title') ?>"><?= $out($envelope['title']) ?></h2><p class="k-scheda-riga"><?= $out($envelope['intro']) ?></p></div></div>
<?php if ($envelope['empty'] !== null): ?>
<?= $envelope['empty'] ?>
<?php else: ?>
<?= $envelope['summary'] ?>
<?= $envelope['wants'] ?>
<?php endif; ?>
<?php if ($envelope['needs'] !== null): ?>
                <p class="k-scheda-nota"><?= $out($envelope['needsLead']) ?></p>
<?= $envelope['needs'] ?>
<?php endif; ?>
                <p class="k-scheda-nota"><?= $out($envelope['basis']) ?></p>
<?= $envelope['glossary'] ?>
                <h3 class="k-consigli-sotto"><?= $out($envelope['rulesTitle']) ?></h3>
                <ul class="k-consigli k-consigli--regole">
<?php foreach ($envelope['rules'] as $rule): ?>
                    <li class="k-consigli-voce"><p class="k-consigli-testo"><?= $out($rule) ?></p></li>
<?php endforeach; ?>
                </ul>
            </section>
            <section class="k-scheda k-ge-scheda k-ip-ancora" id="<?= $out($setAside['id']) ?>" aria-labelledby="<?= $out($setAside['id'] . '-title') ?>">
                <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo" id="<?= $out($setAside['id'] . '-title') ?>"><?= $out($setAside['title']) ?></h2><p class="k-scheda-riga"><?= $out($setAside['intro']) ?></p></div></div>
<?php if ($setAside['empty'] !== null): ?>
<?= $setAside['empty'] ?>
<?php else: ?>
<?= $setAside['summary'] ?>
<?= $setAside['list'] ?>
<?php endif; ?>
<?php if ($setAside['unknown'] !== null): ?>
                <p class="k-scheda-nota"><?= $out($setAside['unknown']) ?></p>
<?php endif; ?>
                <p class="k-scheda-nota"><?= $out($setAside['basis']) ?></p>
<?= $setAside['glossary'] ?>
            </section>
<?php foreach ($data['areas'] as $area): ?>
            <section class="k-scheda k-ge-scheda k-ip-ancora" id="<?= $out($area['id']) ?>" aria-labelledby="<?= $out($area['id'] . '-title') ?>">
                <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo" id="<?= $out($area['id'] . '-title') ?>"><?= $out($area['title']) ?></h2><p class="k-scheda-riga"><?= $out($area['intro']) ?></p></div></div>
                <<?= $area['ordered'] ? 'ol' : 'ul' ?> class="k-consigli<?= $area['ordered'] ? ' k-consigli--passi' : '' ?>">
<?php foreach ($area['tips'] as $tip): ?>
                    <li class="k-consigli-voce">
                        <h3 class="k-consigli-titolo"><?= $out($tip['title']) ?></h3>
                        <p class="k-consigli-testo"><?= $out($tip['text']) ?></p>
<?php if ($tip['link'] !== null): ?>
                        <p class="m-0"><a class="k-collegamento" href="<?= $out(\Wf\Core\Url::to($tip['link']['path'])) ?>"><?= $out($tip['link']['label']) ?></a></p>
<?php endif; ?>
                    </li>
<?php endforeach; ?>
                </<?= $area['ordered'] ? 'ol' : 'ul' ?>>
            </section>
<?php endforeach; ?>
        </div>
    </div>
    </div>
</main>
<?php require __DIR__ . '/partials/coda.php'; ?>
</div>
</div>
<?php require __DIR__ . '/partials/foot.php'; ?>
