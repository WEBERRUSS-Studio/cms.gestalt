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

    <article class="entry-single--narrow">
        <header class="entry-header">
            <?php if ($entry->get('category', '')): ?>
                <p class="entry-category-label"><?= e($entry->get('category')) ?></p>
            <?php endif; ?>

            <h1><?= e($entry->get('title', '')) ?></h1>

            <?php if ($entry->get('excerpt', '')): ?>
                <p class="entry-excerpt"><?= e($entry->get('excerpt', '')) ?></p>
            <?php endif; ?>

            <div class="entry-meta">
                <?php if ($entry->get('date', '')): ?>
                    <time datetime="<?= e($entry->get('date')) ?>">
                        <?= formatDate($entry->get('date')) ?>
                    </time>
                <?php endif; ?>
                <?php if ($entry->get('author', '')): ?>
                    <span>— <?= e($entry->get('author')) ?></span>
                <?php endif; ?>
                <?php if ($entry->get('readTime', '')): ?>
                    <span>· <?= __('read-time', ['n' => e($entry->get('readTime'))]) ?></span>
                <?php endif; ?>
            </div>
        </header>

        <div class="content">
            <?php if (hasBlocks($entry->get('blocks', ''))): ?>
                <?= component('blocks', ['blocks' => $entry->get('blocks')], true) ?>
            <?php else: ?>
                <?= Str::markdown($entry->get('content', '')) ?>
            <?php endif; ?>
        </div>

        <?php if ($entry->tags()): ?>
            <div class="entry-tags-section">
                <div class="tags-list">
                    <?php foreach ($entry->tags() as $tag): ?>
                        <span class="tag"><?= e($tag) ?></span>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </article>

    <?= component('entry-pagination', [], true) ?>

    <nav class="entry-back">
        <a href="<?= $collection->url() ?>">← <?= __('back-to-news') ?></a>
    </nav>
</main>

<?php echo component('footer', [], true) ?>
</body>
</html>