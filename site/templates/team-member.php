<?php use gestalt\Str; ?>
<?php echo snippet('head', [], true) ?>
<?php echo snippet('header', [], true) ?>

<main class="container">
    <nav class="breadcrumb">
        <a href="<?= $collection->url() ?>">Team</a>
        <span class="breadcrumb-sep">/</span>
        <span><?= htmlspecialchars($entry->title(), ENT_QUOTES) ?></span>
    </nav>

    <article>
        <header class="entry-header">
            <?php if ($entry->get('image', '')): ?>
                <div style="width: 120px; height: 120px; overflow: hidden; border-radius: var(--radius-default); border: 1px solid var(--color-border); margin-bottom: var(--space-16px);">
                    <img src="<?= url($entry->get('image')) ?>" alt="<?= htmlspecialchars($entry->title(), ENT_QUOTES) ?>" style="width:100%;height:100%;object-fit:cover;">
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
                <p class="subtitle" style="margin-top: var(--space-12px);"><?= htmlspecialchars($entry->excerpt(), ENT_QUOTES) ?></p>
            <?php endif; ?>

            <div style="display:flex; gap: var(--space-12px); margin-top: var(--space-16px); flex-wrap: wrap;">
                <?php if ($entry->get('email', '')): ?>
                    <a href="mailto:<?= htmlspecialchars($entry->get('email'), ENT_QUOTES) ?>" class="btn btn-primary">
                        E-Mail schreiben
                    </a>
                <?php endif; ?>
                <?php if ($entry->get('phone', '')): ?>
                    <a href="tel:<?= htmlspecialchars($entry->get('phone'), ENT_QUOTES) ?>" class="btn btn-outline">
                        <?= htmlspecialchars($entry->get('phone'), ENT_QUOTES) ?>
                    </a>
                <?php endif; ?>
            </div>
        </header>

        <div class="content">
            <?php if ($entry->get('blocks', '')): ?>
                <?= snippet('blocks', ['blocks' => $entry->get('blocks')], true) ?>
            <?php else: ?>
                <?= Str::markdown($entry->get('content')) ?>
            <?php endif; ?>
        </div>

        <?php if ($entry->tags()): ?>
            <div style="margin-top: var(--space-32px); padding-top: var(--space-16px); border-top: 1px solid var(--color-border-subtle);">
                <p style="font-size: var(--font-size-xs); text-transform: uppercase; letter-spacing: 0.1em; color: var(--color-text-light); margin-bottom: var(--space-8px);">Skills</p>
                <div class="tags-list">
                    <?php foreach ($entry->tags() as $tag): ?>
                        <span class="tag"><?= htmlspecialchars($tag, ENT_QUOTES) ?></span>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </article>

    <div style="margin-top: var(--space-32px);">
        <a href="<?= $collection->url() ?>" class="btn btn-outline">&larr; Alle Teammitglieder</a>
    </div>
</main>

<?php echo snippet('footer', [], true) ?>
</body>
</html>
