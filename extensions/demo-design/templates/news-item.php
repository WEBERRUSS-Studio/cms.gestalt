<?php use gestalt\Str; ?>
<?php /*
 * Demo Design override of `news-item` (v1.3 TASK-14, Decision 0066).
 *
 * The one honest demonstration: a design extension is an extension that
 * declares a `templates` directory (extension.json) — Core resolves
 * {name}.php here through the template.file filter, no package code, no
 * second templating engine. Same scope as the site template it replaces:
 * $entry, $collection.
 *
 * No self-guard (DES-04, Decision 0067 R2): the shipped host rules refuse
 * direct execution of presentation roots — Apache root config, the
 * extensions/.htaccess layer guard, and the nginx reference all deny this
 * path, so a package needs no per-file convention to stay safe. This file
 * is the dogfood proof: it answers ONLY through the render scope. (The
 * isset assert below is the SCOPE CONTRACT for the static-analysis gate —
 * `extensions/` is an analysed path — not the old web guard: it answers
 * nothing to the web, it only stops a scope-less include.)
 */ ?>
<?php
if (!isset($entry, $collection)) {
    exit;
}
?>
<?php echo component('head', [], true) ?>
<?php echo component('header', [], true) ?>

<link rel="stylesheet" href="<?= url('extensions/demo-design/css/design.css') ?>">

<main id="main-content" class="container">

    <article class="entry-single--narrow demo-design-article">
        <p class="demo-design-badge" aria-label="rendered-by">Demo Design</p>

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
