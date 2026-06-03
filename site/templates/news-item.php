<?php use gestalt\Str; ?>
<?php echo snippet('head', [], true) ?>
<?php echo snippet('header', [], true) ?>

<main class="container">
    <nav class="breadcrumb">
        <a href="<?= $collection->url() ?>">News & Kritik</a>
        <span class="breadcrumb-sep">/</span>
        <span><?= htmlspecialchars($entry->get('title', ''), ENT_QUOTES) ?></span>
    </nav>

    <article style="max-width: 720px;">
        <header class="entry-header">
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
                    <span><?= htmlspecialchars($entry->get('readTime'), ENT_QUOTES) ?> Min. Lesezeit</span>
                <?php endif; ?>
                <?php if ($entry->get('category', '')): ?>
                    <span class="tag tag-type"><?= htmlspecialchars($entry->get('category'), ENT_QUOTES) ?></span>
                <?php endif; ?>
            </div>
            <h1><?= htmlspecialchars($entry->get('title', ''), ENT_QUOTES) ?></h1>
            <?php if ($entry->get('excerpt', '')): ?>
                <p class="subtitle"><?= htmlspecialchars($entry->get('excerpt', ''), ENT_QUOTES) ?></p>
            <?php endif; ?>
        </header>

        <div class="content">
            <?php if ($entry->get('blocks', '')): ?>
                <?= snippet('blocks', ['blocks' => $entry->get('blocks')], true) ?>
            <?php else: ?>
                <?= Str::markdown($entry->get('content', '')) ?>
            <?php endif; ?>
        </div>

        <?php if ($entry->tags()): ?>
            <div class="tags-list" style="margin-top: var(--space-32px); padding-top: var(--space-16px); border-top: 1px solid var(--color-border-subtle);">
                <?php foreach ($entry->tags() as $tag): ?>
                    <span class="tag"><?= htmlspecialchars($tag, ENT_QUOTES) ?></span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </article>

    <div style="margin-top: var(--space-32px);">
        <a href="<?= $collection->url() ?>" class="btn btn-outline">&larr; Alle Beiträge</a>
    </div>
</main>

<?php echo snippet('footer', [], true) ?>
</body>
</html>
