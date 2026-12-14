<?php
/**
 * Render scope contract (DES-06): the doors hand this file these variables;
 * `extensions/` is a phpstan-analysed path, so this @var block is the scope the
 * static gate reads — the declaration, not a guard.
 * @var \gestalt\Collection $collection
 * @var \gestalt\Entry $entry
 */
use gestalt\Str; ?>
<?php echo component('head', [], true) ?>
<?php echo component('header', [], true) ?>

<main id="main-content" class="container">
    <nav class="breadcrumb">
        <a href="<?= $collection->url() ?>"><?= e($collection->name()) ?></a>
        <span class="breadcrumb-sep">/</span>
        <span><?= e($entry->title()) ?></span>
    </nav>

    <article>
        <header class="entry-header">
            <h1><?= e($entry->title()) ?></h1>
            <?php if ($entry->excerpt()): ?>
                <p class="subtitle"><?= e($entry->excerpt()) ?></p>
            <?php endif; ?>
            <div class="entry-meta">
                <?php if ($entry->get('projectType', '')): ?>
                    <span class="tag tag-type"><?= e($entry->get('projectType')) ?></span>
                <?php endif; ?>
                <?php if ($entry->get('year', '')): ?>
                    <span class="card-date"><?= e($entry->get('year')) ?></span>
                <?php endif; ?>
                <?php if ($entry->get('client', '')): ?>
                    <span><?= __('client') ?>: <strong><?= e($entry->get('client')) ?></strong></span>
                <?php endif; ?>
                <?php if ($entry->tags()): ?>
                    <?php foreach ($entry->tags() as $tag): ?>
                        <span class="tag"><?= e($tag) ?></span>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            <?php if ($entry->get('liveUrl', '')): ?>
                <div class="entry-header-cta">
                    <a href="<?= e($entry->get('liveUrl')) ?>" target="_blank" rel="noopener"><?= __('view-project') ?> →</a>
                </div>
            <?php endif; ?>
        </header>

        <?php if ($entry->get('image', '')): ?>
            <div class="entry-featured-image">
                <img src="<?= e(url(image_variant($entry->get('image'), 'hero'))) ?>" alt="<?= e($entry->title()) ?>">
            </div>
        <?php endif; ?>

        <div class="content">
            <?php if (hasBlocks($entry->get('blocks', ''))): ?>
                <?= component('blocks', ['blocks' => $entry->get('blocks')], true) ?>
            <?php else: ?>
                <?= Str::markdown($entry->get('content')) ?>
            <?php endif; ?>
        </div>
    </article>

    <?= component('entry-pagination', [], true) ?>

    <div class="entry-back">
        <a href="<?= $collection->url() ?>">← <?= e($collection->name()) ?></a>
    </div>
</main>

<?php echo component('footer', [], true) ?>
</body>
</html>
