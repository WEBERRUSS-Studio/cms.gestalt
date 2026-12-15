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
            <div class="entry-meta">
                <?php if ($entry->get('date', '')): ?>
                    <time datetime="<?= e($entry->get('date')) ?>">
                        <?= formatDate($entry->get('date')) ?>
                    </time>
                <?php endif; ?>
                <?php if ($entry->get('location', '')): ?>
                    <span>— <?= e($entry->get('location')) ?></span>
                <?php endif; ?>
                <?php if ($entry->get('startTime', '') && $entry->get('endTime', '')): ?>
                    <span>· <?= e($entry->get('startTime')) ?>–<?= e($entry->get('endTime')) ?></span>
                <?php endif; ?>
                <?php if ($entry->tags()): ?>
                    <?php foreach ($entry->tags() as $tag): ?>
                        <span class="tag"><?= e($tag) ?></span>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            <h1><?= e($entry->title()) ?></h1>
            <?php if ($entry->excerpt()): ?>
                <p class="subtitle"><?= e($entry->excerpt()) ?></p>
            <?php endif; ?>
        </header>

        <?php if ($entry->get('image', '')): ?>
            <div class="entry-featured-image">
                <img src="<?= e(url(image_variant($entry->get('image'), 'hero'))) ?>" alt="<?= e($entry->title()) ?>">
            </div>
        <?php endif; ?>

        <div class="content">
            <?php if (hasBlocks($entry->get('blocks', ''))): ?>
                <?= component('blocks', ['blocks' => $entry->get('blocks')], true) ?>
            <?php else: ?>
                <?= Str::markdown($entry->get('content')) ?>
            <?php endif; ?>
        </div>

        <?php if ($entry->get('organizer', '') || $entry->get('price', '')): ?>
            <dl class="entry-facts">
                <?php if ($entry->get('organizer', '')): ?>
                    <div class="entry-fact">
                        <dt><?= __('organizer') ?></dt>
                        <dd><?= e($entry->get('organizer')) ?></dd>
                    </div>
                <?php endif; ?>
                <?php if ($entry->get('price', '') !== ''): ?>
                    <div class="entry-fact">
                        <dt><?= __('admission') ?></dt>
                        <dd><?= $entry->get('price') == 0 ? __('free-admission') : e($entry->get('price') . ' €') ?></dd>
                    </div>
                <?php endif; ?>
            </dl>
        <?php endif; ?>
    </article>

    <div class="entry-back">
        <a href="<?= $collection->url() ?>">← <?= __('back-to-events') ?></a>
    </div>
</main>

<?php echo component('footer', [], true) ?>
</body>
</html>
