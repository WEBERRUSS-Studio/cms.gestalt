<?php use gestalt\Str; ?>
<?php echo snippet('head', [], true) ?>
<?php echo snippet('header', [], true) ?>

<main>
    <div class="container">
        <header class="hero">
            <p class="hero-label">gestalt — Plattform für Grafikdesign & visuelle Kultur</p>
            <h1><?= htmlspecialchars($page->title(), ENT_QUOTES) ?></h1>
            <?php if ($page->subtitle()): ?>
                <p class="subtitle"><?= htmlspecialchars($page->subtitle(), ENT_QUOTES) ?></p>
            <?php endif; ?>
            <div class="hero-actions">
                <a href="<?= url('/portfolio') ?>" class="btn btn-primary">Portfolio ansehen</a>
                <a href="<?= url('/about') ?>" class="btn btn-outline">Über gestalt</a>
            </div>
        </header>

        <section class="collections-overview" style="margin-bottom: var(--space-48px);">
            <div class="section-header">
                <h2>Bereiche</h2>
            </div>
            <div class="card-grid">
                <a href="<?= url('/portfolio') ?>" class="overview-card">
                    <p class="overview-card-label">Sammlung</p>
                    <h3>Portfolio</h3>
                    <p>Projekte aus Grafikdesign, Typografie, Editorial und visueller Kommunikation.</p>
                </a>
                <a href="<?= url('/events') ?>" class="overview-card">
                    <p class="overview-card-label">Veranstaltungen</p>
                    <h3>Events</h3>
                    <p>Workshops, Ausstellungen, Vorträge und Vernissagen für die Designcommunity.</p>
                </a>
                <a href="<?= url('/news') ?>" class="overview-card">
                    <p class="overview-card-label">Redaktion</p>
                    <h3>News & Kritik</h3>
                    <p>Interviews, Rezensionen, Werkschauen und Berichte aus der visuellen Kultur.</p>
                </a>
                <a href="<?= url('/team') ?>" class="overview-card">
                    <p class="overview-card-label">Menschen</p>
                    <h3>Team</h3>
                    <p>Gestalterinnen und Gestalter, die hinter gestalt stehen.</p>
                </a>
            </div>
        </section>

        <?php if ($page->content('content')): ?>
        <section style="margin-bottom: var(--space-48px);">
            <article class="content">
                <?= Str::markdown($page->content('content')) ?>
            </article>
        </section>
        <?php endif; ?>
    </div>
</main>

<?php echo snippet('footer', [], true) ?>
</body>
</html>
