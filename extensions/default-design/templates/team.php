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
        <p><?= __('team-subtitle') ?></p>
    </header>

    <?php if ($entries->isEmpty()): ?>
        <div class="empty-state">
            <p><?= __('no-team-members') ?></p>
        </div>
    <?php else: ?>
        <div class="card-grid card-grid-3">
            <?php foreach ($entries as $member): ?>
                <a href="<?= $member->url() ?>" class="collection-card member-card">
                    <div class="card-image">
                        <?php if ($member->get('image', '')): ?>
                            <img src="<?= e(url(image_variant($member->get('image'), 'card'))) ?>" alt="<?= e($member->title()) ?>">
                        <?php else: ?>
                            <div class="card-image-placeholder"><?= e(mb_substr($member->title(), 0, 2)) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="card-body">
                        <h2><?= e($member->title()) ?></h2>
                        <?php if ($member->get('role', '')): ?>
                            <p class="member-card-role"><?= e($member->get('role')) ?></p>
                        <?php endif; ?>
                        <?php if ($member->get('department', '')): ?>
                            <div class="tags-list">
                                <span class="tag"><?= e($member->get('department')) ?></span>
                            </div>
                        <?php endif; ?>
                        <?php if ($member->get('excerpt', '')): ?>
                            <p class="card-excerpt"><?= e($member->get('excerpt')) ?></p>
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
