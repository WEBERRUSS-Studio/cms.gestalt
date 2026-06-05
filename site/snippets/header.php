<?php
use gestalt\Auth;
use gestalt\Locale;

$currentUri = rtrim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
$basePath = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/');
$relativePath = strlen($basePath) > 0 ? substr($currentUri, strlen($basePath)) : $currentUri;
$relativePath = $relativePath ?: '/';

$locale = $locale ?? $site->option('site.language', 'en');
$availableLocales = Locale::available();

function isActiveNav(string $path, string $currentUri, string $basePath): bool {
    $full = rtrim($basePath . $path, '/');
    return $currentUri === $full || str_starts_with($currentUri, $full . '/');
}

$navItems = [
    '/about'     => __('nav-about'),
    '/portfolio' => __('nav-portfolio'),
    '/events'    => __('nav-events'),
    '/news'      => __('nav-news'),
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
                    <li class="<?= isActiveNav($path, $currentUri, $basePath) ? 'active' : '' ?>">
                        <a href="<?= url($path) ?>"><?= htmlspecialchars($label, ENT_QUOTES) ?></a>
                    </li>
                <?php endforeach; ?>
            </ul>

            <div class="nav-actions">
                <?php if (count($availableLocales) > 1): ?>
                    <div class="locale-switcher" aria-label="<?= __('locale-switcher') ?>">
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
                        aria-label="<?= __('open-menu') ?>">
                    <span></span>
                    <span></span>
                    <span></span>
                </button>
            </div>
        </nav>
    </div>
</header>
<script>
(function() {
    var toggle = document.getElementById('nav-toggle');
    var menu = document.getElementById('nav-menu');
    if (!toggle || !menu) return;
    toggle.addEventListener('click', function() {
        var expanded = this.getAttribute('aria-expanded') === 'true';
        this.setAttribute('aria-expanded', !expanded);
        this.setAttribute('aria-label', expanded
            ? <?= json_encode(__('open-menu')) ?>
            : <?= json_encode(__('close-menu')) ?>);
        menu.classList.toggle('is-open');
    });
})();
</script>
