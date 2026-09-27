<?php echo component('head', [], true) ?>
<?php echo component('header', [], true) ?>

<main id="main-content" class="container">
    <header class="collection-header">
        <h1><?= htmlspecialchars($collection->name(), ENT_QUOTES) ?></h1>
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
                            <img src="<?= url($member->get('image')) ?>" alt="<?= htmlspecialchars($member->title(), ENT_QUOTES) ?>">
                        <?php else: ?>
                            <div class="card-image-placeholder"><?= htmlspecialchars(mb_substr($member->title(), 0, 2), ENT_QUOTES) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="card-body">
                        <h2><?= htmlspecialchars($member->title(), ENT_QUOTES) ?></h2>
                        <?php if ($member->get('role', '')): ?>
                            <p class="member-card-role"><?= htmlspecialchars($member->get('role'), ENT_QUOTES) ?></p>
                        <?php endif; ?>
                        <?php if ($member->get('department', '')): ?>
                            <div class="tags-list">
                                <span class="tag"><?= htmlspecialchars($member->get('department'), ENT_QUOTES) ?></span>
                            </div>
                        <?php endif; ?>
                        <?php if ($member->get('excerpt', '')): ?>
                            <p class="card-excerpt"><?= htmlspecialchars($member->get('excerpt'), ENT_QUOTES) ?></p>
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
