<?php echo component('head', [], true) ?>
<?php echo component('header', [], true) ?>

<main id="main-content" class="container">
    <header class="collection-header">
        <h1><?= htmlspecialchars($collection->name(), ENT_QUOTES) ?></h1>
        <p><?= __('events-subtitle') ?></p>
    </header>

    <?php if ($entries->isEmpty()): ?>
        <div class="empty-state">
            <p><?= __('no-events') ?></p>
        </div>
    <?php else: ?>
        <div class="card-grid">
            <?php foreach ($entries as $i => $item): ?>
                <a href="<?= $item->url() ?>" class="collection-card<?= $i === 0 ? ' collection-card--featured' : '' ?>">
                    <div class="card-image">
                        <?php if ($item->get('image', '')): ?>
                            <img src="<?= url($item->get('image')) ?>" alt="<?= htmlspecialchars($item->title(), ENT_QUOTES) ?>">
                        <?php else: ?>
                            <div class="card-image-placeholder">
                                <?= $item->get('date', '') ? formatDate($item->get('date'), 'medium') : 'Event' ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="card-body">
                        <div class="card-meta">
                            <?php if ($item->get('date', '')): ?>
                                <time class="card-date" datetime="<?= htmlspecialchars($item->get('date'), ENT_QUOTES) ?>">
                                    <?= formatDate($item->get('date')) ?>
                                </time>
                            <?php endif; ?>
                            <?php if ($item->get('location', '')): ?>
                                <span class="card-date">— <?= htmlspecialchars($item->get('location'), ENT_QUOTES) ?></span>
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

<?php echo component('footer', [], true) ?>
</body>
</html>
