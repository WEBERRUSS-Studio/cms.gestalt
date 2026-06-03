<?php use gestalt\Str; ?>
<?php echo snippet('head', [], true) ?>
<?php echo snippet('header', [], true) ?>

<main class="container">
    <nav class="breadcrumb">
        <a href="<?= $collection->url() ?>">Events</a>
        <span class="breadcrumb-sep">/</span>
        <span><?= htmlspecialchars($entry->title(), ENT_QUOTES) ?></span>
    </nav>

    <article>
        <header class="entry-header">
            <div class="entry-meta">
                <?php if ($entry->get('date', '')): ?>
                    <time datetime="<?= htmlspecialchars($entry->get('date'), ENT_QUOTES) ?>">
                        <?= formatDate($entry->get('date')) ?>
                    </time>
                <?php endif; ?>
                <?php if ($entry->get('location', '')): ?>
                    <span>— <?= htmlspecialchars($entry->get('location'), ENT_QUOTES) ?></span>
                <?php endif; ?>
                <?php if ($entry->get('startTime', '') && $entry->get('endTime', '')): ?>
                    <span><?= htmlspecialchars($entry->get('startTime'), ENT_QUOTES) ?>–<?= htmlspecialchars($entry->get('endTime'), ENT_QUOTES) ?> Uhr</span>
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

        <?php if ($entry->get('organizer', '') || $entry->get('price', '')): ?>
            <div style="margin-top: var(--space-32px); padding-top: var(--space-24px); border-top: 1px solid var(--color-border-subtle);">
                <div class="entry-meta">
                    <?php if ($entry->get('organizer', '')): ?>
                        <span>Veranstalter: <strong><?= htmlspecialchars($entry->get('organizer'), ENT_QUOTES) ?></strong></span>
                    <?php endif; ?>
                    <?php if ($entry->get('price', '') !== ''): ?>
                        <span>Eintritt: <strong><?= $entry->get('price') == 0 ? 'Kostenlos' : htmlspecialchars($entry->get('price') . ' €', ENT_QUOTES) ?></strong></span>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </article>

    <div style="margin-top: var(--space-32px);">
        <a href="<?= $collection->url() ?>" class="btn btn-outline">&larr; Alle Events</a>
    </div>
</main>

<?php echo snippet('footer', [], true) ?>
</body>
</html>
