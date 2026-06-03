<?php echo snippet('head', [], true) ?>
<?php echo snippet('header', [], true) ?>

<main class="container">
    <header class="collection-header">
        <h1>Portfolio</h1>
        <p>Projekte aus Grafikdesign, Typografie, Editorial und visueller Kommunikation</p>
    </header>

    <?php if ($entries->isEmpty()): ?>
        <div class="empty-state">
            <p>Noch keine Projekte vorhanden.</p>
        </div>
    <?php else: ?>
        <div class="card-grid" style="margin-bottom: var(--space-48px);">
            <?php foreach ($entries as $item): ?>
                <a href="<?= $item->url() ?>" class="collection-card">
                    <div class="card-image">
                        <?php if ($item->get('image', '')): ?>
                            <img src="<?= url($item->get('image')) ?>" alt="<?= htmlspecialchars($item->title(), ENT_QUOTES) ?>">
                        <?php else: ?>
                            <div class="card-image-placeholder"><?= htmlspecialchars($item->get('projectType', 'Projekt'), ENT_QUOTES) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="card-body">
                        <div class="card-meta">
                            <?php if ($item->get('projectType', '')): ?>
                                <span class="tag tag-type"><?= htmlspecialchars($item->get('projectType'), ENT_QUOTES) ?></span>
                            <?php endif; ?>
                            <?php if ($item->get('year', '')): ?>
                                <span class="card-date"><?= htmlspecialchars($item->get('year'), ENT_QUOTES) ?></span>
                            <?php endif; ?>
                        </div>
                        <h2><?= htmlspecialchars($item->title(), ENT_QUOTES) ?></h2>
                        <?php if ($item->get('client', '')): ?>
                            <p class="card-date">Kunde: <?= htmlspecialchars($item->get('client'), ENT_QUOTES) ?></p>
                        <?php endif; ?>
                        <?php if ($item->get('excerpt', '')): ?>
                            <p class="card-excerpt"><?= htmlspecialchars($item->get('excerpt'), ENT_QUOTES) ?></p>
                        <?php endif; ?>
                        <?php if ($item->tags()): ?>
                            <div class="tags-list">
                                <?php foreach ($item->tags() as $tag): ?>
                                    <span class="tag"><?= htmlspecialchars($tag, ENT_QUOTES) ?></span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>

<?php echo snippet('footer', [], true) ?>
</body>
</html>
