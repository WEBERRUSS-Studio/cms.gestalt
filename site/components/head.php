<?php
use gestalt\Locale;

$locale = $locale ?? $site->option('site.language', 'en');
$pageTitle = isset($page) ? htmlspecialchars($page->title(), ENT_QUOTES) : (isset($collection) ? htmlspecialchars($collection->name(), ENT_QUOTES) : '');
$siteTitle = htmlspecialchars($site->option('site.title', 'gestalt'), ENT_QUOTES);
$description = isset($collection)
    ? htmlspecialchars($collection->name() . ' — ' . $site->option('site.description', ''), ENT_QUOTES)
    : htmlspecialchars($site->option('site.description', ''), ENT_QUOTES);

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
    <link rel="stylesheet" href="<?= url('style.css') ?>">
</head>
<body>
