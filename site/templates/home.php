<?php use gestalt\Str; ?>
<?php echo snippet('head', [], true) ?>
<?php echo snippet('header', [], true) ?>

<main>
    <div class="container">

        <!-- Hero -->
        <header class="hero">
            <h1><?= htmlspecialchars($page->title(), ENT_QUOTES) ?></h1>
            <?php if ($page->subtitle()): ?>
                <p class="subtitle"><?= htmlspecialchars($page->subtitle(), ENT_QUOTES) ?></p>
            <?php endif; ?>
            <div class="hero-actions">
                <a href="<?= url('panel/') ?>" class="btn btn-primary">Panel öffnen →</a>
            </div>
        </header>

        <!-- Features -->
        <section class="section-block">
            <div class="section-header">
                <h2>Funktionen</h2>
            </div>
            <div class="features-table">
                <div class="feature-row">
                    <span class="feature-name">Dateibasiert</span>
                    <span class="feature-desc">Kein Datenbankserver. Inhalte liegen als Markdown-Dateien auf dem Server — leicht zu versionieren, einfach zu deployen.</span>
                </div>
                <div class="feature-row">
                    <span class="feature-name">Block-Editor</span>
                    <span class="feature-desc">Text, Bild, Zitat, Code — als strukturierte Blöcke gespeichert. Erweiterbar und portabel.</span>
                </div>
                <div class="feature-row">
                    <span class="feature-name">Inhaltstypen</span>
                    <span class="feature-desc">Pages und Collections frei definierbar, mit eigenen Feldern, Templates und Strukturen.</span>
                </div>
                <div class="feature-row">
                    <span class="feature-name">Mehrsprachigkeit</span>
                    <span class="feature-desc">Vollständige i18n: Inhalte, Panel-Texte und URLs — ohne externe Plugins.</span>
                </div>
                <div class="feature-row">
                    <span class="feature-name">Medien</span>
                    <span class="feature-desc">Upload, Verwaltung und Einbettung direkt im Panel. Thumbnails und Vorschauen inklusive.</span>
                </div>
                <div class="feature-row">
                    <span class="feature-name">Plugins</span>
                    <span class="feature-desc">Eigene Felder, API-Routen und Panel-Bereiche. Klar definierte Erweiterungspunkte.</span>
                </div>
            </div>
        </section>

        <!-- Demo Index -->
        <section class="section-block">
            <div class="section-header">
                <h2>Demo</h2>
                <span class="section-note">Diese Website läuft auf gestalt.</span>
            </div>
            <div class="demo-index">
                <a href="<?= url('/portfolio') ?>" class="demo-index-item">
                    <span class="demo-index-type">Collection</span>
                    <span class="demo-index-title">Portfolio</span>
                    <span class="demo-index-desc">Projekte mit Bild, Tags und Detailseite.</span>
                </a>
                <a href="<?= url('/events') ?>" class="demo-index-item">
                    <span class="demo-index-type">Collection</span>
                    <span class="demo-index-title">Events</span>
                    <span class="demo-index-desc">Datumbasierte Einträge mit Ort und Beschreibung.</span>
                </a>
                <a href="<?= url('/news') ?>" class="demo-index-item">
                    <span class="demo-index-type">Collection</span>
                    <span class="demo-index-title">News</span>
                    <span class="demo-index-desc">Redaktionelle Texte mit Block-Editor und Tags.</span>
                </a>
                <a href="<?= url('/team') ?>" class="demo-index-item">
                    <span class="demo-index-type">Collection</span>
                    <span class="demo-index-title">Team</span>
                    <span class="demo-index-desc">Personenprofile mit Rolle, Bild und Beschreibung.</span>
                </a>
            </div>
        </section>

        <!-- Page Content -->
        <?php if ($page->content('content')): ?>
        <section class="section-block">
            <article class="content">
                <?= Str::markdown($page->content('content')) ?>
            </article>
        </section>
        <?php endif; ?>

        <!-- CTA -->
        <section class="home-cta">
            <a href="<?= url('panel/') ?>" class="btn btn-primary">Panel öffnen →</a>
            <p>Inhalte anlegen, bearbeiten, strukturieren — in Echtzeit auf dieser Demo-Website.</p>
        </section>

    </div>
</main>

<?php echo snippet('footer', [], true) ?>
</body>
</html>
