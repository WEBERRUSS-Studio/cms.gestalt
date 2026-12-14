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

    <article class="entry-single">

        <header class="entry-header">
            <h1><?= e($entry->title()) ?></h1>
            <div class="entry-meta">
                <?php if ($entry->get('category', '')): ?>
                    <span class="tag"><?= e($entry->get('category')) ?></span>
                <?php endif; ?>
                <?php if ($entry->get('price', '')): ?>
                    <span class="entry-price">
                        <?= __('price-from') ?> <?= e($entry->get('price')) ?>
                        <?= e($entry->get('currency', '')) ?>
                    </span>
                <?php endif; ?>
                <?php if ($entry->get('inStock', '') !== ''): ?>
                    <span class="entry-availability <?= $entry->get('inStock') === 'true' ? 'entry-availability--in' : 'entry-availability--out' ?>">
                        <?= $entry->get('inStock') === 'true' ? __('in-stock') : __('out-of-stock') ?>
                    </span>
                <?php endif; ?>
            </div>
        </header>

        <?php if ($entry->get('image', '')): ?>
            <div class="entry-featured-image">
                <img src="<?= e(url(image_variant($entry->get('image'), 'hero'))) ?>" alt="<?= e($entry->title()) ?>">
            </div>
        <?php endif; ?>

        <?php if ($entry->excerpt()): ?>
            <p class="entry-excerpt"><?= e($entry->excerpt()) ?></p>
        <?php endif; ?>

        <div class="entry-content content">
            <?= Str::markdown((string) $entry->get('content')) ?>
        </div>

        <?php if ($entry->get('features', '')): ?>
            <section class="entry-features">
                <h2><?= __('product-features') ?></h2>
                <ul>
                    <?php foreach (explode(',', $entry->get('features')) as $feature): ?>
                        <li><?= e(trim($feature)) ?></li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>

    </article>

    <div class="entry-navigation closing-actions">
        <a href="mailto:<?= __('contact-email') ?>" class="btn btn-outline"><?= __('contact-email') ?></a>
        <a href="<?= $collection->url() ?>" class="back-link">&larr; <?= e($collection->name()) ?></a>
    </div>

</main>

<?php echo component('footer', [], true) ?>
</body>
</html>
