<?php use gestalt\Str; ?>
<?php echo snippet('head', [], true) ?>
<?php echo snippet('header', [], true) ?>

<main class="container">
    <nav class="breadcrumb">
        <a href="<?= $collection->url() ?>">Portfolio</a>
        <span class="breadcrumb-sep">/</span>
        <span><?= htmlspecialchars($entry->title(), ENT_QUOTES) ?></span>
    </nav>

    <article>
        <header class="entry-header">
            <div class="entry-meta">
                <?php if ($entry->get('projectType', '')): ?>
                    <span class="tag tag-type"><?= htmlspecialchars($entry->get('projectType'), ENT_QUOTES) ?></span>
                <?php endif; ?>
                <?php if ($entry->get('year', '')): ?>
                    <span class="card-date"><?= htmlspecialchars($entry->get('year'), ENT_QUOTES) ?></span>
                <?php endif; ?>
                <?php if ($entry->get('client', '')): ?>
                    <span>Kunde: <strong><?= htmlspecialchars($entry->get('client'), ENT_QUOTES) ?></strong></span>
                <?php endif; ?>
                <?php if ($entry->tags()): ?>
                    <?php foreach ($entry->tags() as $tag): ?>
                        <span class="tag"><?= htmlspecialchars($tag, ENT_QUOTES) ?></span>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            <h1><?= htmlspecialchars($entry->title(), ENT_QUOTES) ?></h1>
            <?php if ($entry->excerpt()): ?>
                <p class="subtitle"><?= htmlspecialchars($entry->excerpt(), ENT_QUOTES) ?></p>
            <?php endif; ?>
            <?php if ($entry->get('liveUrl', '')): ?>
                <div style="margin-top: var(--space-16px);">
                    <a href="<?= htmlspecialchars($entry->get('liveUrl'), ENT_QUOTES) ?>" class="btn btn-primary" target="_blank" rel="noopener">Projekt ansehen →</a>
                </div>
            <?php endif; ?>
        </header>

        <?php if ($entry->get('image', '')): ?>
            <div class="entry-featured-image">
                <img src="<?= url($entry->get('image')) ?>" alt="<?= htmlspecialchars($entry->title(), ENT_QUOTES) ?>">
            </div>
        <?php endif; ?>

        <div class="content">
            <?php if ($entry->get('blocks', '')): ?>
                <?= snippet('blocks', ['blocks' => $entry->get('blocks')], true) ?>
            <?php else: ?>
                <?= Str::markdown($entry->get('content')) ?>
            <?php endif; ?>
        </div>
    </article>

    <div style="margin-top: var(--space-32px);">
        <a href="<?= $collection->url() ?>" class="btn btn-outline">&larr; Portfolio</a>
    </div>
</main>

<?php echo snippet('footer', [], true) ?>
</body>
</html>
