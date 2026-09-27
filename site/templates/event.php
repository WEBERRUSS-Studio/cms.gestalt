<?php use gestalt\Str; ?>
<?php echo component('head', [], true) ?>
<?php echo component('header', [], true) ?>

<main class="container">
    <nav class="breadcrumb">
        <a href="<?= $collection->url() ?>"><?= htmlspecialchars($collection->name(), ENT_QUOTES) ?></a>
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
                    <span>· <?= htmlspecialchars($entry->get('startTime'), ENT_QUOTES) ?>–<?= htmlspecialchars($entry->get('endTime'), ENT_QUOTES) ?></span>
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
                        <dd><?= htmlspecialchars($entry->get('organizer'), ENT_QUOTES) ?></dd>
                    </div>
                <?php endif; ?>
                <?php if ($entry->get('price', '') !== ''): ?>
                    <div class="entry-fact">
                        <dt><?= __('admission') ?></dt>
                        <dd><?= $entry->get('price') == 0 ? __('free-admission') : htmlspecialchars($entry->get('price') . ' €', ENT_QUOTES) ?></dd>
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
