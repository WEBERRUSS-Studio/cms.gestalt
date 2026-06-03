<?php
use gestalt\Auth;

$currentUri = rtrim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
$basePath = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/');

function isActiveNav(string $path, string $currentUri, string $basePath): bool {
    $full = rtrim($basePath . $path, '/');
    return $currentUri === $full || str_starts_with($currentUri, $full . '/');
}

$navItems = [
    '/portfolio' => 'Portfolio',
    '/events'    => 'Events',
    '/news'      => 'News',
    '/team'      => 'Team',
];
?>
<header class="site-header">
    <div class="container">
        <nav class="navigation">
            <a href="<?= url('/') ?>" class="logo">
                <img src="<?= url('/assets/gestalt.svg') ?>" alt="gestalt" />
            </a>

            <ul class="nav-menu">
                <?php foreach ($navItems as $path => $label): ?>
                    <li class="<?= isActiveNav($path, $currentUri, $basePath) ? 'active' : '' ?>">
                        <a href="<?= url($path) ?>"><?= $label ?></a>
                    </li>
                <?php endforeach; ?>
            </ul>

            <div class="nav-actions">
                <a href="<?= url('/about') ?>" class="btn btn-sm btn-outline">Über gestalt</a>
                <a href="<?= url('panel/') ?>" class="btn btn-sm btn-primary">
                    <?= Auth::check() ? 'Admin' : 'Login' ?>
                </a>
            </div>
        </nav>
    </div>
</header>
