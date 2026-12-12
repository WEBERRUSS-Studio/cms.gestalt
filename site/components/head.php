<?php
use gestalt\Locale;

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
       mobile @media block, same query, same rule order. */ ?>
    <link rel="stylesheet" href="<?= url('css/base.css') ?>">
    <link rel="stylesheet" href="<?= url('css/components.css') ?>">
    <link rel="stylesheet" href="<?= url('css/collections.css') ?>">
    <link rel="stylesheet" href="<?= url('css/content-blocks.css') ?>">
    <link rel="stylesheet" href="<?= url('css/chrome.css') ?>">
    <link rel="stylesheet" href="<?= url('css/responsive-a.css') ?>">
    <link rel="stylesheet" href="<?= url('css/responsive-b.css') ?>">
    <link rel="stylesheet" href="<?= url('css/entry-detail.css') ?>">
    <link rel="stylesheet" href="<?= url('css/landing.css') ?>">
    <link rel="stylesheet" href="<?= url('css/essay-misc.css') ?>">
    <link rel="stylesheet" href="<?= url('css/print-essay.css') ?>">
    <link rel="stylesheet" href="<?= url('css/landing-sot-a.css') ?>">
    <link rel="stylesheet" href="<?= url('css/landing-sot-b.css') ?>">
</head>
<body>
