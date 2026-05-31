<header class="site-header">
    <div class="container">
        <nav class="navigation">
            <a href="<?= url('/') ?>" class="logo"><?= htmlspecialchars($site->option('site.title', 'gestalt'), ENT_QUOTES) ?></a>

            <?php if ($site->children()->count() > 0): ?>
                <ul class="nav-menu">
                    <?php foreach ($site->children() as $child): ?>
                        <li class="<?= $page && $child->slug() === $page->slug() ? 'active' : '' ?>">
                            <a href="<?= $child->url() ?>"><?= htmlspecialchars($child->title() ?: $child->slug(), ENT_QUOTES) ?></a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <a href="<?= url('panel/') ?>" class="btn btn-admin">
                <?= auth::check() ? 'Admin Panel' : 'Login' ?>
            </a>
        </nav>
    </div>
</header>
