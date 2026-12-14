<?php
/**
 * Render scope contract (DES-06): the doors hand this file these variables;
 * `extensions/` is a phpstan-analysed path, so this @var block is the scope the
 * static gate reads — the declaration, not a guard.
 * @var \gestalt\Collection $collection
 * @var \gestalt\EntryList $entries
 */
echo component('head', [], true) ?>
<?php echo component('header', [], true) ?>

<main id="main-content" class="container">
    <header class="collection-header">
        <h1><?= e($collection->name()) ?></h1>
        <p><?= __('products-subtitle', ['default' => 'Unsere Produkte und Dienstleistungen']) ?></p>
    </header>

    <?php if ($entries->isEmpty()): ?>
        <div class="empty-state">
            <p><?= __('no-products', ['default' => 'Noch keine Produkte verfügbar']) ?></p>
        </div>
    <?php else: ?>
        <div class="card-grid">
            <?php foreach ($entries as $i => $item): ?>
                <a href="<?= $item->url() ?>" class="collection-card<?= $i === 0 ? ' collection-card--featured' : '' ?>">
                    <div class="card-image">
                        <?php if ($item->get('image', '')): ?>
                            <img src="<?= e(url(image_variant($item->get('image'), 'card'))) ?>" alt="<?= e($item->title()) ?>">
                        <?php else: ?>
                            <div class="card-image-placeholder">
                                <?= $item->get('category', '') ? e($item->get('category')) : 'Produkt' ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="card-body">
                        <div class="card-meta">
                            <?php if ($item->get('category', '')): ?>
                                <span class="tag tag-type"><?= e($item->get('category')) ?></span>
                            <?php endif; ?>
                            <?php if ($item->get('price', '') !== ''): ?>
                                <span class="card-date">
                                    <?= __('price-from', ['default' => 'ab']) ?> <?= e($item->get('price')) ?>
                                    <?= e($item->get('currency', '€')) ?>
                                </span>
                            <?php endif; ?>
                        </div>
                        <h2><?= e($item->title()) ?></h2>
                        <?php if ($item->get('excerpt', '')): ?>
                            <p class="card-excerpt"><?= e($item->get('excerpt')) ?></p>
                        <?php endif; ?>
                        <?php if ($item->tags()): ?>
                            <div class="tags-list">
                                <?php foreach ($item->tags() as $tag): ?>
                                    <span class="tag"><?= e($tag) ?></span>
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
