<?php use gestalt\Str; ?>
<?php echo snippet('head', [], true) ?>
<?php echo snippet('header', [], true) ?>

<main class="container">
    <nav class="breadcrumb">
        <a href="<?= $collection->url() ?>"><?= htmlspecialchars($collection->name(), ENT_QUOTES) ?></a>
        <span class="breadcrumb-sep">/</span>
        <span><?= htmlspecialchars($entry->get('title', ''), ENT_QUOTES) ?></span>
    </nav>

    <article class="entry-single--narrow">
        <header class="entry-header">
            <h1><?= htmlspecialchars($entry->get('title', ''), ENT_QUOTES) ?></h1>
            <?php if ($entry->get('excerpt', '')): ?>
                <p class="subtitle"><?= htmlspecialchars($entry->get('excerpt', ''), ENT_QUOTES) ?></p>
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
                    <span><?= __('read-time', ['n' => htmlspecialchars($entry->get('readTime'), ENT_QUOTES)]) ?></span>
                <?php endif; ?>
                <?php if ($entry->get('category', '')): ?>
                    <span class="tag tag-type"><?= htmlspecialchars($entry->get('category'), ENT_QUOTES) ?></span>
                <?php endif; ?>
            </div>
        </header>

        <div class="content">
            <?php if ($entry->get('blocks', '')): ?>
                <?= snippet('blocks', ['blocks' => $entry->get('blocks')], true) ?>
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

    <div class="entry-back">
        <a href="<?= $collection->url() ?>" class="btn btn-outline">&larr; <?= __('back-to-news') ?></a>
    </div>
</main>

<?php echo snippet('footer', [], true) ?>
</body>
</html>
