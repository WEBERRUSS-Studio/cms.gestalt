<?php use gestalt\Str; ?>
<?php echo component('head', [], true) ?>
<?php echo component('header', [], true) ?>

<main id="main-content" class="container">
    <nav class="breadcrumb">
        <a href="<?= $collection->url() ?>"><?= htmlspecialchars($collection->name(), ENT_QUOTES) ?></a>
        <span class="breadcrumb-sep">/</span>
        <span><?= htmlspecialchars($entry->title(), ENT_QUOTES) ?></span>
    </nav>

    <article>
        <header class="entry-header">
            <h1><?= htmlspecialchars($entry->title(), ENT_QUOTES) ?></h1>
            <?php if ($entry->excerpt()): ?>
                <p class="subtitle"><?= htmlspecialchars($entry->excerpt(), ENT_QUOTES) ?></p>
            <?php endif; ?>
            <div class="entry-meta">
                <?php if ($entry->get('projectType', '')): ?>
                    <span class="tag tag-type"><?= htmlspecialchars($entry->get('projectType'), ENT_QUOTES) ?></span>
                <?php endif; ?>
                <?php if ($entry->get('year', '')): ?>
                    <span class="card-date"><?= htmlspecialchars($entry->get('year'), ENT_QUOTES) ?></span>
                <?php endif; ?>
                <?php if ($entry->get('client', '')): ?>
                    <span><?= __('client') ?>: <strong><?= htmlspecialchars($entry->get('client'), ENT_QUOTES) ?></strong></span>
                <?php endif; ?>
                <?php if ($entry->tags()): ?>
                    <?php foreach ($entry->tags() as $tag): ?>
                        <span class="tag"><?= htmlspecialchars($tag, ENT_QUOTES) ?></span>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            <?php if ($entry->get('liveUrl', '')): ?>
                <div class="entry-header-cta">
                    <a href="<?= htmlspecialchars($entry->get('liveUrl'), ENT_QUOTES) ?>" target="_blank" rel="noopener"><?= __('view-project') ?> →</a>
                </div>
            <?php endif; ?>
        </header>

        <?php if ($entry->get('image', '')): ?>
            <div class="entry-featured-image">
                <img src="<?= url($entry->get('image')) ?>" alt="<?= htmlspecialchars($entry->title(), ENT_QUOTES) ?>">
            </div>
        <?php endif; ?>

        <div class="content">
            <?php if (hasBlocks($entry->get('blocks', ''))): ?>
                <?= component('blocks', ['blocks' => $entry->get('blocks')], true) ?>
            <?php else: ?>
                <?= Str::markdown($entry->get('content')) ?>
            <?php endif; ?>
        </div>
    </article>

    <?= component('entry-pagination', [], true) ?>

    <div class="entry-back">
        <a href="<?= $collection->url() ?>">← <?= htmlspecialchars($collection->name(), ENT_QUOTES) ?></a>
    </div>
</main>

<?php echo component('footer', [], true) ?>
</body>
</html>
