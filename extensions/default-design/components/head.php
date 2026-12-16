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
 * @var \gestalt\Entry|null $entry The entry being rendered, for entry doors (DES-08 reads the SEO groups from it).
 * @var string|null $locale Current locale, defaulted below.
 * @var string|null $template The resolved template's basename — the router's
 *   third scope addition (DES-10's selection door). Null degrades to the
 *   shared sheets, never to the landing-only trio.
 */

$locale = $locale ?? $site->option('site.language', 'en');
// Raw until the echo: the attribute gate (AttributeContextEscapingTest)
// measures what reaches an attribute — every sink wraps with e() at the
// echo, the values stay raw here (double-escaping would show &amp;).
$pageTitle = isset($page) ? (string) $page->title() : (isset($collection) ? $collection->name() : '');
$siteTitle = (string) $site->option('site.title', 'gestalt');

// DES-08 — the SEO field groups reach the head. The decision, named in the
// row: WIRE (the groups are advertised in the designer guide and pulled into
// blueprints — decorative fields are not kept). The entry door reads the
// entry's fields; the page door reads the page's front matter; both fall
// back to the values this head carried before. JSON-LD is the natural
// sibling and stays a separate ticket (the row's decision: the row exists
// for the filled-but-unread contradiction).
$seoFields = [];
if (isset($entry)) {
    // The @var contract above IS the guard: the scope's entry is a
    // gestalt\Entry (the router injects it), method_exists would be a
    // second source of truth that PHPStan rightly refuses.
    $seoFields = [
        'seo_title' => (string) ($entry->get('seo_title') ?? ''),
        'seo_description' => (string) ($entry->get('seo_description') ?? ''),
        'seo_image' => (string) ($entry->get('seo_image') ?? ''),
    ];
} elseif (isset($page)) {
    // The page door reads the SAME fields through Page::content($field) —
    // the shipped accessor. The Content class itself is a module internal
    // (Decision 0031 § 2: extensions reach modules through hooks and the
    // public model surface, never internals) — the boundary gate measures
    // it, and the accessor keeps the reading inside the designed door.
    $seoFields = [
        'seo_title' => (string) $page->content('seo_title'),
        'seo_description' => (string) $page->content('seo_description'),
        'seo_image' => (string) $page->content('seo_image'),
    ];
}
$seoTitle = trim((string) ($seoFields['seo_title'] ?? ''));
$seoDescription = trim((string) ($seoFields['seo_description'] ?? ''));
$seoImage = trim((string) ($seoFields['seo_image'] ?? ''));

// The title: seo_title replaces the page/collection title inside the
// shipped shape ("X — site"), falling back to the old value when unset.
// Raw — every echo wraps with e() (the attribute gate's measurement).
$titlePart = $seoTitle !== '' ? $seoTitle : $pageTitle;
$title = $titlePart !== '' ? "$titlePart — $siteTitle" : $siteTitle;

// The description: seo_description first, then the old fallback; EMPTY
// omits the tag (the starter config ships no description — the acceptance's
// second half: no empty meta noise).
$description = $seoDescription !== ''
    ? $seoDescription
    : (isset($collection)
        ? $collection->name() . ' — ' . $site->option('site.description', '')
        : (string) $site->option('site.description', ''));
$description = trim($description);

// The image: portable references (/uploads/...) made absolute — og:image
// must be crawlable. Already-absolute values ride as written.
$imageUrl = $seoImage === ''
    ? ''
    : (preg_match('#^https?://#', $seoImage) === 1 ? $seoImage : absolute_url($seoImage));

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
    <?php /* DES-14 (issue #536) — the icon: the shipped logo SVG, the form
       the recorded decision chose ("the shipped logo SVG or a derived
       icon" — a derived square mark is a design act, recorded as a
       follow-up). The declared icon stops the implicit /favicon.ico
       request the audit measured 404ing on every visit. */ ?>
    <link rel="icon" type="image/svg+xml" href="<?= url('/assets/gestalt.svg') ?>">
    <?php if ($description !== ''): ?>
    <meta name="description" content="<?= e($description) ?>">
    <?php endif; ?>
    <title><?= e($title) ?></title>
    <meta property="og:title" content="<?= e($title) ?>">
    <meta property="og:type" content="website">
    <?php if ($description !== ''): ?>
    <meta property="og:description" content="<?= e($description) ?>">
    <?php endif; ?>
    <?php if ($imageUrl !== ''): ?>
    <meta property="og:image" content="<?= e($imageUrl) ?>">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:image" content="<?= e($imageUrl) ?>">
    <?php endif; ?>
    <meta name="twitter:title" content="<?= e($title) ?>">
    <?php /* DES-08 — the duplicate-content guard the locale prefixes need:
       absolute, following the site's own prefix rule (Locale::urlFor — the
       same door the hreflang alternates ride). */ ?>
    <link rel="canonical" href="<?= e(absolute_url(Locale::urlFor($relativePath, $locale))) ?>">
    <?php if (count($availableLocales) > 1): ?>
        <?php /* DES-08 — self-referencing: the page lists ITSELF (Google's
       expectation; main's loop skipped the active locale) and every href is
       absolute. The prefix rule is Locale::urlFor's: the default locale
       carries none. */ ?>
        <?php foreach ($availableLocales as $altLocale): ?>
            <link rel="alternate" hreflang="<?= $altLocale ?>" href="<?= e(absolute_url(Locale::urlFor($relativePath, $altLocale))) ?>">
        <?php endforeach; ?>
        <link rel="alternate" hreflang="x-default" href="<?= e(absolute_url(Locale::urlFor($relativePath, $defaultLocale))) ?>">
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
