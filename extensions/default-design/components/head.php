<?php

use gestalt\Locale;

/**
 * Render scope contract (DES-06): the renderer injects the variables a
 * template or component reads. `extensions/` is a phpstan-analysed path,
 * so these @var lines are the contract the static-analysis gate reads —
 * the packaged presentation declares what the doors hand it, instead of
 * an isset-guard per file.
 *
 * @var \gestalt\Site $site The installation's site surface — always present.
 * @var \gestalt\Page|null $page The page being rendered, for page doors.
 * @var \gestalt\Collection|null $collection The collection, for entry doors.
 * @var string|null $locale Current locale, defaulted below.
 * @var string|null $template The resolved template's basename — the router's
 *   third scope addition (DES-10's selection door). Null degrades to the
 *   shared sheets, never to the landing-only trio.
 */

$locale = $locale ?? $site->option('site.language', 'en');
$pageTitle = isset($page) ? e($page->title()) : (isset($collection) ? e($collection->name()) : '');
$siteTitle = e($site->option('site.title', 'gestalt'));
$description = isset($collection)
    ? e($collection->name() . ' — ' . $site->option('site.description', ''))
    : e($site->option('site.description', ''));

// Build the current URL path for hreflang alternates
$currentPath = rtrim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
$basePath = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/');
// Remove base path from current path to get the relative route
$relativePath = strlen($basePath) > 0 ? substr($currentPath, strlen($basePath)) : $currentPath;
// Strip an existing locale prefix so alternates don't double it (/de/de/...)
$relativePath = rtrim(Locale::stripFromUrl($relativePath ?: '/'), '/');
$relativePath = $relativePath ?: '/';

// Available locales from configuration
$availableLocales = Locale::available();
$defaultLocale = Locale::default();
$isRtl = Locale::isRtl($locale);
?>
<!DOCTYPE html>
<html lang="<?= $locale ?>" dir="<?= $isRtl ? 'rtl' : 'ltr' ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="<?= $description ?>">
    <title><?= $pageTitle ? "$pageTitle — $siteTitle" : $siteTitle ?></title>
    <?php if (count($availableLocales) > 1): ?>
        <?php foreach ($availableLocales as $altLocale): ?>
            <?php if ($altLocale !== $locale): ?>
                <link rel="alternate" hreflang="<?= $altLocale ?>" href="<?= url("/{$altLocale}{$relativePath}") ?>">
            <?php endif; ?>
        <?php endforeach; ?>
        <link rel="alternate" hreflang="x-default" href="<?= url("/{$defaultLocale}{$relativePath}") ?>">
    <?php endif; ?>
    <?php /* GODFILE-18: the frontend stylesheets, in cascade order — the
       order IS the contract (tests/core/SiteHeadStylesheetOrderTest pins
       it); the two responsive files carry the halves of the original
       mobile @media block, same query, same rule order.

       DES-10 — selection, not reordering: the landing-only trio (measured:
       their classes appear in no template but landing.php) loads only for
       the landing page class; print-essay.css is entirely inside
       @media print and rides media="print". The relative order of the
       selected sheets is the partition order, untouched. */ ?>
    <link rel="stylesheet" href="<?= url('extensions/default-design/css/base.css') ?>">
    <link rel="stylesheet" href="<?= url('extensions/default-design/css/components.css') ?>">
    <link rel="stylesheet" href="<?= url('extensions/default-design/css/collections.css') ?>">
    <link rel="stylesheet" href="<?= url('extensions/default-design/css/content-blocks.css') ?>">
    <link rel="stylesheet" href="<?= url('extensions/default-design/css/chrome.css') ?>">
    <link rel="stylesheet" href="<?= url('extensions/default-design/css/responsive-a.css') ?>">
    <link rel="stylesheet" href="<?= url('extensions/default-design/css/responsive-b.css') ?>">
    <link rel="stylesheet" href="<?= url('extensions/default-design/css/entry-detail.css') ?>">
    <?php if (($template ?? '') === 'landing'): ?>
    <link rel="stylesheet" href="<?= url('extensions/default-design/css/landing.css') ?>">
    <?php endif; ?>
    <link rel="stylesheet" href="<?= url('extensions/default-design/css/essay-misc.css') ?>">
    <link rel="stylesheet" href="<?= url('extensions/default-design/css/print-essay.css') ?>" media="print">
    <?php if (($template ?? '') === 'landing'): ?>
    <link rel="stylesheet" href="<?= url('extensions/default-design/css/landing-sot-a.css') ?>">
    <link rel="stylesheet" href="<?= url('extensions/default-design/css/landing-sot-b.css') ?>">
    <?php endif; ?>
</head>
<body>
