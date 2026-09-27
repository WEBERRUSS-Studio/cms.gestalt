<?php use gestalt\Str; ?>
<?php echo component('head', [], true) ?>
<?php echo component('header', [], true) ?>

<main id="main-content" class="container">

    <nav class="breadcrumb">
        <a href="<?= $collection->url() ?>"><?= htmlspecialchars($collection->name(), ENT_QUOTES) ?></a>
        <span class="breadcrumb-sep">/</span>
        <span><?= htmlspecialchars($entry->title(), ENT_QUOTES) ?></span>
    </nav>

    <article class="entry-single">

        <header class="entry-header">
            <h1><?= htmlspecialchars($entry->title(), ENT_QUOTES) ?></h1>
            <div class="entry-meta">
                <?php if ($entry->get('category', '')): ?>
                    <span class="tag"><?= htmlspecialchars($entry->get('category'), ENT_QUOTES) ?></span>
                <?php endif; ?>
                <?php if ($entry->get('price', '')): ?>
                    <span class="entry-price">
                        <?= __('price-from') ?> <?= htmlspecialchars($entry->get('price'), ENT_QUOTES) ?>
                        <?= htmlspecialchars($entry->get('currency', ''), ENT_QUOTES) ?>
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
                <img src="<?= url($entry->get('image')) ?>" alt="<?= htmlspecialchars($entry->title(), ENT_QUOTES) ?>">
            </div>
        <?php endif; ?>

        <?php if ($entry->excerpt()): ?>
            <p class="entry-excerpt"><?= htmlspecialchars($entry->excerpt(), ENT_QUOTES) ?></p>
        <?php endif; ?>

        <div class="entry-content content">
            <?= Str::markdown($entry->get('content')) ?>
        </div>

        <?php if ($entry->get('features', '')): ?>
            <section class="entry-features">
                <h2><?= __('product-features') ?></h2>
                <ul>
                    <?php foreach (explode(',', $entry->get('features')) as $feature): ?>
                        <li><?= htmlspecialchars(trim($feature), ENT_QUOTES) ?></li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>

    </article>

    <div class="entry-navigation closing-actions">
        <a href="mailto:<?= __('contact-email') ?>" class="btn btn-outline"><?= __('contact-email') ?></a>
        <a href="<?= $collection->url() ?>" class="back-link">&larr; <?= htmlspecialchars($collection->name(), ENT_QUOTES) ?></a>
    </div>

</main>

<?php echo component('footer', [], true) ?>
</body>
</html>
