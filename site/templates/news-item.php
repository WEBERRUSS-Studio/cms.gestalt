<?php use gestalt\Str; ?>
<?php echo component('head', [], true) ?>
<?php echo component('header', [], true) ?>

<main class="container">

    <article class="entry-single--narrow">
        <header class="entry-header">
            <?php if ($entry->get('category', '')): ?>
                <p class="entry-category-label"><?= htmlspecialchars($entry->get('category'), ENT_QUOTES) ?></p>
            <?php endif; ?>

            <h1><?= htmlspecialchars($entry->get('title', ''), ENT_QUOTES) ?></h1>

            <?php if ($entry->get('excerpt', '')): ?>
                <p class="entry-excerpt"><?= htmlspecialchars($entry->get('excerpt', ''), ENT_QUOTES) ?></p>
            <?php endif; ?>

            <div class="entry-meta">
                <?php if ($entry->get('date', '')): ?>
                    <time datetime="<?= htmlspecialchars($entry->get('date'), ENT_QUOTES) ?>">
                        <?= formatDate($entry->get('date')) ?>
                    </time>
                <?php endif; ?>
                <?php if ($entry->get('author', '')): ?>
                    <span>— <?= htmlspecialchars($entry->get('author'), ENT_QUOTES) ?></span>
                <?php endif; ?>
                <?php if ($entry->get('readTime', '')): ?>
                    <span>· <?= __('read-time', ['n' => htmlspecialchars($entry->get('readTime'), ENT_QUOTES)]) ?></span>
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
                        <span class="tag"><?= htmlspecialchars($tag, ENT_QUOTES) ?></span>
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