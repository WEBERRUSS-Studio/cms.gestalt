<?php
/**
 * Render scope contract (DES-06): the doors hand this file these variables;
 * `extensions/` is a phpstan-analysed path, so this @var block is the scope the
 * static gate reads — the declaration, not a guard.
 * @var \gestalt\Site $site
 */
use gestalt\Auth;
use gestalt\Locale;

$currentUri = rtrim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
$basePath = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/');
$relativePath = strlen($basePath) > 0 ? substr($currentUri, strlen($basePath)) : $currentUri;
// Strip an existing locale prefix so switcher links don't double it (/de/de/...)
$relativePath = rtrim(Locale::stripFromUrl($relativePath ?: '/'), '/');
$relativePath = $relativePath ?: '/';
// Locale-free URI for nav active-state matching
$navUri = rtrim($basePath . $relativePath, '/');

$locale = $locale ?? $site->option('site.language', 'en');
$availableLocales = Locale::available();

function isActiveNav(string $path, string $currentUri, string $basePath): bool {
    $full = rtrim($basePath . $path, '/');
    return $currentUri === $full || str_starts_with($currentUri, $full . '/');
}

$navItems = [
    '/product' => __('nav-product'),
    '/news'    => __('nav-news'),
    '/demo'    => __('nav-demo'),
    '/about'   => __('nav-about'),
];
?>
<a href="#main-content" class="skip-to-content"><?= __('skip-to-content') ?></a>
<header class="site-header">
    <div class="container">
        <nav class="navigation" aria-label="Main navigation">
            <a href="<?= url('/') ?>" class="logo">
                <img src="<?= url('/assets/gestalt.svg') ?>" alt="gestalt — cms for substance" />
            </a>

            <ul class="nav-menu" id="nav-menu" role="list">
                <?php foreach ($navItems as $path => $label): ?>
                    <li class="<?= isActiveNav($path, $navUri, $basePath) ? 'active' : '' ?>">
                        <a href="<?= url(Locale::urlFor($path)) ?>"><?= e($label) ?></a>
                    </li>
                <?php endforeach; ?>
                <!-- Locale switcher — only visible inside mobile menu -->
                <?php if (count($availableLocales) > 1): ?>
                    <li class="nav-menu-locale">
                        <div class="locale-switcher locale-switcher-mobile" aria-label="<?= __('locale-switcher') ?>">
                            <?php foreach ($availableLocales as $altLocale): ?>
                                <a href="<?= url('/' . $altLocale . $relativePath) ?>"
                                   class="locale-btn <?= $locale === $altLocale ? 'locale-btn--active' : '' ?>"
                                   <?= $locale === $altLocale ? 'aria-current="true"' : '' ?>>
                                    <?= strtoupper($altLocale) ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </li>
                <?php endif; ?>
            </ul>

            <!-- Mobile Nav Overlay -->
            <div class="nav-overlay" id="nav-overlay" aria-hidden="true"></div>

            <div class="nav-actions">
                <!-- Locale switcher — visible in header on desktop, hidden on mobile -->
                <?php if (count($availableLocales) > 1): ?>
                    <div class="locale-switcher locale-switcher-desktop" aria-label="<?= __('locale-switcher') ?>">
                        <?php foreach ($availableLocales as $altLocale): ?>
                            <a href="<?= url('/' . $altLocale . $relativePath) ?>"
                               class="locale-btn <?= $locale === $altLocale ? 'locale-btn--active' : '' ?>"
                               <?= $locale === $altLocale ? 'aria-current="true"' : '' ?>>
                                <?= strtoupper($altLocale) ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <a href="<?= url('panel/') ?>" class="btn btn-sm btn-primary">
                    <?= Auth::check() ? 'Panel' : __('open-panel') ?>
                </a>
                <button class="nav-toggle" id="nav-toggle"
                        aria-expanded="false"
                        aria-controls="nav-menu"
                        aria-label="<?= __('open-menu') ?>"
                        data-label-open="<?= __('open-menu') ?>"
                        data-label-close="<?= __('close-menu') ?>">
                    <span></span>
                    <span></span>
                    <span></span>
                </button>
            </div>
        </nav>
    </div>
</header>
