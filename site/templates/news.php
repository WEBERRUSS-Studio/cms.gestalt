<?php echo snippet('head', [], true) ?>
<?php echo snippet('header', [], true) ?>

<main class="container">
    <header class="collection-header">
        <h1>News & Kritik</h1>
        <p>Interviews, Rezensionen, Werkschauen und Berichte aus der visuellen Kultur</p>
    </header>

    <?php if ($entries->isEmpty()): ?>
        <div class="empty-state">
            <p>Noch keine Beiträge vorhanden.</p>
        </div>
    <?php else: ?>
        <div class="card-grid" style="margin-bottom: var(--space-48px);">
            <?php foreach ($entries as $item): ?>
                <a href="<?= $item->url() ?>" class="collection-card">
                    <div class="card-body" style="padding: var(--space-24px);">
                        <div class="card-meta">
                            <?php if ($item->get('date', '')): ?>
                                <time class="card-date" datetime="<?= htmlspecialchars($item->get('date'), ENT_QUOTES) ?>">
                                    <?= formatDate($item->get('date')) ?>
                                </time>
                            <?php endif; ?>
                            <?php if ($item->get('author', '')): ?>
                                <span class="card-date">— <?= htmlspecialchars($item->get('author'), ENT_QUOTES) ?></span>
                            <?php endif; ?>
                        </div>
                        <h2><?= htmlspecialchars($item->title(), ENT_QUOTES) ?></h2>
                        <?php if ($item->get('excerpt', '')): ?>
                            <p class="card-excerpt"><?= htmlspecialchars($item->get('excerpt'), ENT_QUOTES) ?></p>
                        <?php endif; ?>
                        <?php if ($item->tags()): ?>
                            <div class="tags-list">
                                <?php foreach ($item->tags() as $tag): ?>
                                    <span class="tag"><?= htmlspecialchars($tag, ENT_QUOTES) ?></span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>

<?php echo snippet('footer', [], true) ?>
</body>
</html>
