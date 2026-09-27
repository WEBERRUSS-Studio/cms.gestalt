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
            <?php if ($entry->get('image', '')): ?>
                <div class="member-avatar">
                    <img src="<?= url($entry->get('image')) ?>" alt="<?= htmlspecialchars($entry->title(), ENT_QUOTES) ?>">
                </div>
            <?php endif; ?>

            <h1><?= htmlspecialchars($entry->title(), ENT_QUOTES) ?></h1>

            <div class="entry-meta">
                <?php if ($entry->get('role', '')): ?>
                    <span><?= htmlspecialchars($entry->get('role'), ENT_QUOTES) ?></span>
                <?php endif; ?>
                <?php if ($entry->get('department', '')): ?>
                    <span class="tag"><?= htmlspecialchars($entry->get('department'), ENT_QUOTES) ?></span>
                <?php endif; ?>
            </div>

            <?php if ($entry->excerpt()): ?>
                <p class="subtitle"><?= htmlspecialchars($entry->excerpt(), ENT_QUOTES) ?></p>
            <?php endif; ?>

            <div class="member-actions">
                <?php if ($entry->get('email', '')): ?>
                    <a class="btn btn-outline btn-sm" href="mailto:<?= htmlspecialchars($entry->get('email'), ENT_QUOTES) ?>">
                        <?= __('send-email') ?>
                    </a>
                <?php endif; ?>
                <?php if ($entry->get('phone', '')): ?>
                    <a class="btn btn-outline btn-sm" href="tel:<?= htmlspecialchars($entry->get('phone'), ENT_QUOTES) ?>">
                        <?= htmlspecialchars($entry->get('phone'), ENT_QUOTES) ?>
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
                        <span class="tag"><?= htmlspecialchars($tag, ENT_QUOTES) ?></span>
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
