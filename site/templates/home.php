<?php use gestalt\Str; ?>
<?php echo snippet('head', [], true) ?>
<?php echo snippet('header', [], true) ?>

<main>
    <div class="container">

        <!-- Hero -->
        <header class="hero">
            <p class="hero-label">gestalt — cms for substance</p>
            <h1><?= htmlspecialchars($page->title(), ENT_QUOTES) ?></h1>
            <?php if ($page->subtitle()): ?>
                <p class="subtitle"><?= htmlspecialchars($page->subtitle(), ENT_QUOTES) ?></p>
            <?php endif; ?>
            <div class="hero-actions">
                <a href="<?= url('panel/') ?>" class="btn btn-primary">Panel öffnen →</a>
                <a href="<?= url('/portfolio') ?>" class="btn btn-outline">Demo ansehen</a>
            </div>
        </header>

        <!-- Features -->
        <section class="features-section" style="margin-bottom: var(--space-48px);">
            <div class="section-header">
                <h2>Was gestalt kann</h2>
            </div>
            <div class="features-grid">
                <div class="feature-card">
                    <p class="feature-icon">[ db ]</p>
                    <h3>Kein Datenbankserver</h3>
                    <p>Alle Inhalte liegen als Markdown-Dateien auf dem Server. Kein MySQL, kein PostgreSQL — einfaches Setup, leicht zu versionieren.</p>
                </div>
                <div class="feature-card">
                    <p class="feature-icon">[ &lt;&gt; ]</p>
                    <h3>Flexible Inhaltstypen</h3>
                    <p>Pages und Collections lassen sich frei definieren — mit eigenen Feldern, Templates und Strukturen. Von Portfolio bis Eventkalender.</p>
                </div>
                <div class="feature-card">
                    <p class="feature-icon">[ ¶ ]</p>
                    <h3>Block-Editor</h3>
                    <p>Inhalte werden als strukturierte Blöcke gespeichert: Text, Bild, Zitat, Code. Erweiterbar, portabel, sauber.</p>
                </div>
                <div class="feature-card">
                    <p class="feature-icon">[ i18n ]</p>
                    <h3>Mehrsprachigkeit</h3>
                    <p>Gestalt unterstützt mehrere Sprachen ohne Plugins. Inhalte, Panel und URLs lassen sich vollständig lokalisieren.</p>
                </div>
                <div class="feature-card">
                    <p class="feature-icon">[ img ]</p>
                    <h3>Medienmanagement</h3>
                    <p>Upload, Verwaltung und Einbettung von Bildern und Dateien direkt im Panel. Thumbnails und Vorschauen inklusive.</p>
                </div>
                <div class="feature-card">
                    <p class="feature-icon">[ + ]</p>
                    <h3>Plugin-System</h3>
                    <p>Funktionen lassen sich per Plugin erweitern. Eigene Felder, API-Endpunkte und Panel-Bereiche sind möglich.</p>
                </div>
            </div>
        </section>

        <!-- Demo Notice -->
        <section class="demo-notice" style="margin-bottom: var(--space-48px);">
            <div class="demo-notice-inner">
                <p class="demo-notice-label">Live-Demo</p>
                <p class="demo-notice-text">Diese Website läuft auf gestalt. Portfolio, Events, News und Team sind echte Inhalte, die über das Admin-Panel verwaltet werden. Alles, was du siehst, wurde damit gebaut.</p>
                <a href="<?= url('panel/') ?>" class="btn btn-sm btn-outline">Panel öffnen →</a>
            </div>
        </section>

        <!-- Content Types -->
        <section style="margin-bottom: var(--space-48px);">
            <div class="section-header">
                <h2>Inhaltstypen im Demo</h2>
            </div>
            <div class="card-grid">
                <a href="<?= url('/portfolio') ?>" class="overview-card">
                    <p class="overview-card-label">Collection</p>
                    <h3>Portfolio</h3>
                    <p>Projekte mit Bild, Tags, Beschreibung und Detailseite — typischer Anwendungsfall für eine kreative Agentur.</p>
                </a>
                <a href="<?= url('/events') ?>" class="overview-card">
                    <p class="overview-card-label">Collection</p>
                    <h3>Events</h3>
                    <p>Termine mit Datum, Ort und Beschreibung. Zeigt, wie datumbasierte Inhalte in gestalt strukturiert werden.</p>
                </a>
                <a href="<?= url('/news') ?>" class="overview-card">
                    <p class="overview-card-label">Collection</p>
                    <h3>News & Texte</h3>
                    <p>Redaktionelle Inhalte mit Block-Editor, Featured Image und Kategorisierung per Tags.</p>
                </a>
                <a href="<?= url('/team') ?>" class="overview-card">
                    <p class="overview-card-label">Collection</p>
                    <h3>Team</h3>
                    <p>Personenprofile mit Rolle, Bild und Beschreibung — für Studios, Agenturen und kollektive Projekte.</p>
                </a>
            </div>
        </section>

        <!-- Philosophy -->
        <?php if ($page->content('content')): ?>
        <section style="margin-bottom: var(--space-48px);">
            <article class="content">
                <?= Str::markdown($page->content('content')) ?>
            </article>
        </section>
        <?php endif; ?>

        <!-- CTA Banner -->
        <section class="cta-banner" style="margin-bottom: var(--space-48px);">
            <div class="cta-banner-inner">
                <h2>Selbst ausprobieren</h2>
                <p>Öffne das Admin-Panel und erlebe gestalt von innen. Inhalte anlegen, bearbeiten, strukturieren — in Echtzeit auf dieser Demo-Website.</p>
                <div class="cta-banner-actions">
                    <a href="<?= url('panel/') ?>" class="btn btn-primary">Zum Panel →</a>
                    <a href="<?= url('/about') ?>" class="btn btn-outline">Mehr über gestalt</a>
                </div>
            </div>
        </section>

    </div>
</main>

<?php echo snippet('footer', [], true) ?>
</body>
</html>
