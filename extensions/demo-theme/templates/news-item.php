<?php use gestalt\Str; ?>
<?php /*
 * Demo Theme override of `news-item` (v1.3 TASK-14).
 *
 * The one honest demonstration: a theme is an extension that declares a
 * `templates` directory (extension.json) — Core resolves {name}.php here
 * through the template.file filter, no package code, no second templating
 * engine. Same scope as the site template it replaces: $entry, $collection.
 *
 * The guard is not ceremony: a package's .php is web-reachable by the
 * shipped rules (only runtime/ is denied), and site/ .php is refused by
 * both shipped configs — a theme template must answer the direct hit
 * itself, where the render scope is absent.
 */ ?>
<?php
if (!isset($entry, $collection)) {
    http_response_code(403);
    exit;
}
?>
<?php echo component('head', [], true) ?>
<?php echo component('header', [], true) ?>

<link rel="stylesheet" href="<?= url('extensions/demo-theme/css/theme.css') ?>">

<main class="container">

    <article class="entry-single--narrow demo-theme-article">
        <p class="demo-theme-badge" aria-label="rendered-by">Demo Theme</p>

        <header class="entry-header">
            <h1><?= e($entry->get('title', '')) ?></h1>

            <?php if ($entry->get('date', '')): ?>
                <div class="entry-meta">
                    <time datetime="<?= e($entry->get('date')) ?>"><?= formatDate($entry->get('date')) ?></time>
                </div>
            <?php endif; ?>
        </header>

        <div class="content">
            <?= Str::markdown($entry->get('content', '')) ?>
        </div>

        <nav class="entry-back">
            <a href="<?= $collection->url() ?>">← <?= __('back-to-news') ?></a>
        </nav>
    </article>
</main>

<?php echo component('footer', [], true) ?>
</body>
</html>
