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

    <article>
        <header class="entry-header">
            <?php if ($entry->get('image', '')): ?>
                <div class="member-avatar">
                    <img src="<?= e(url(image_variant($entry->get('image'), 'hero'))) ?>" alt="<?= e($entry->title()) ?>">
                </div>
            <?php endif; ?>

            <h1><?= e($entry->title()) ?></h1>

            <div class="entry-meta">
                <?php if ($entry->get('role', '')): ?>
                    <span><?= e($entry->get('role')) ?></span>
                <?php endif; ?>
                <?php if ($entry->get('department', '')): ?>
                    <span class="tag"><?= e($entry->get('department')) ?></span>
                <?php endif; ?>
            </div>

            <?php if ($entry->excerpt()): ?>
                <p class="subtitle"><?= e($entry->excerpt()) ?></p>
            <?php endif; ?>

            <div class="member-actions">
                <?php if ($entry->get('email', '')): ?>
                    <a class="btn btn-outline btn-sm" href="mailto:<?= e($entry->get('email')) ?>">
                        <?= __('send-email') ?>
                    </a>
                <?php endif; ?>
                <?php if ($entry->get('phone', '')): ?>
                    <a class="btn btn-outline btn-sm" href="tel:<?= e($entry->get('phone')) ?>">
                        <?= e($entry->get('phone')) ?>
                    </a>
                <?php endif; ?>
            </div>
        </header>

        <div class="content">
            <?php if (hasBlocks($entry->get('blocks', ''))): ?>
                <?= component('blocks', ['blocks' => $entry->get('blocks')], true) ?>
            <?php else: ?>
                <?= Str::markdown($entry->get('content')) ?>
            <?php endif; ?>
        </div>

        <?php if ($entry->tags()): ?>
            <div class="entry-tags-section">
                <p class="skills-label"><?= __('skills') ?></p>
                <div class="tags-list">
                    <?php foreach ($entry->tags() as $tag): ?>
                        <span class="tag"><?= e($tag) ?></span>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </article>

    <div class="entry-back">
        <a href="<?= $collection->url() ?>">← <?= __('back-to-team') ?></a>
    </div>
</main>

<?php echo component('footer', [], true) ?>
</body>
</html>
