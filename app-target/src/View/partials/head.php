<?php
declare(strict_types=1);

use Wf\View\Asset;
use Wf\View\Preferences;

/**
 * L'intestazione del documento, uguale per ogni schermata tranne il titolo.
 *
 * I colori di tema sono scritti alla lettera perché un documento non legge le
 * proprietà personalizzate: un controllo statico li confronta con il foglio.
 *
 * @var array{view: string, share: array{site: string, title: string, description: string, imageAlt: string, url: string, image: string, imageWidth: string, imageHeight: string, type: string, locale: string, card: string}|null} $data
 */
$share = $data['share'];
$escape = (static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
$forced = Preferences::forcedTheme($data['view']);
$bars = [Preferences::THEME_LIGHT => Preferences::BAR_LIGHT, Preferences::THEME_DARK => Preferences::BAR_DARK];
?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover, interactive-widget=resizes-content">
<meta name="color-scheme" content="<?= $escape($forced ?? 'light dark') ?>">
<link rel="icon" href="<?= $escape(\Wf\Core\Url::to('/favicon.svg')) ?>" type="image/svg+xml">
<link rel="icon" href="<?= $escape(\Wf\Core\Url::to('/favicon.ico')) ?>" sizes="any">
<link rel="apple-touch-icon" href="<?= $escape(\Wf\Core\Url::to('/apple-touch-icon.png')) ?>">
<link rel="manifest" href="<?= $escape(\Wf\Core\Url::to('/site.webmanifest')) ?>">
<meta name="theme-color" media="(prefers-color-scheme: light)" content="<?= $escape($bars[$forced ?? Preferences::THEME_LIGHT]) ?>" data-wf-own="<?= $escape(Preferences::BAR_LIGHT) ?>">
<meta name="theme-color" media="(prefers-color-scheme: dark)" content="<?= $escape($bars[$forced ?? Preferences::THEME_DARK]) ?>" data-wf-own="<?= $escape(Preferences::BAR_DARK) ?>">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="robots" content="noindex">
<?php if ($share !== null): ?>
<meta name="description" content="<?= $escape($share['description']) ?>">
<meta property="og:type" content="<?= $escape($share['type']) ?>">
<meta property="og:site_name" content="<?= $escape($share['site']) ?>">
<meta property="og:title" content="<?= $escape($share['title']) ?>">
<meta property="og:description" content="<?= $escape($share['description']) ?>">
<meta property="og:url" content="<?= $escape($share['url']) ?>">
<meta property="og:locale" content="<?= $escape($share['locale']) ?>">
<meta property="og:image" content="<?= $escape($share['image']) ?>">
<meta property="og:image:type" content="image/png">
<meta property="og:image:width" content="<?= $escape($share['imageWidth']) ?>">
<meta property="og:image:height" content="<?= $escape($share['imageHeight']) ?>">
<meta property="og:image:alt" content="<?= $escape($share['imageAlt']) ?>">
<meta name="twitter:card" content="<?= $escape($share['card']) ?>">
<?php endif; ?>
<link rel="preload" href="<?= $escape(Asset::url('/assets/font/instrument-sans-latin-wght-normal.woff2')) ?>" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="<?= $escape(Asset::url('/assets/font/geist-mono-latin-wght-normal.woff2')) ?>" as="font" type="font/woff2" crossorigin>
