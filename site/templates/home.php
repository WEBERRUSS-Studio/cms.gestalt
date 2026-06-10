<?php use gestalt\Str; ?>
<?php echo snippet('head', [], true) ?>
<?php echo snippet('header', [], true) ?>

<main id="main-content">

    <!-- Hero -->
    <section class="lp-hero">
        <div class="container">
            <h1 class="lp-headline"><?= __('lp-hero-headline') ?></h1>
            <div class="lp-hero-lower">
                <div class="lp-hero-lead">
                    <p class="lp-sub"><?= __('lp-hero-sub') ?></p>
                    <div class="lp-hero-actions">
                        <a href="<?= url('panel/') ?>" class="btn btn-primary"><?= __('open-panel') ?> →</a>
                        <a href="<?= url('/portfolio') ?>" class="btn btn-outline"><?= __('explore-demo') ?> →</a>
                    </div>
                </div>
                <ul class="lp-hero-facts">
                    <li>Flat-file, keine Datenbank</li>
                    <li>Open source, MIT</li>
                    <li>PHP vanilla, kein Framework</li>
                    <li>Mehrsprachig im Core</li>
                    <li>Erweiterbar durch Plugins</li>
                </ul>
            </div>
        </div>
    </section>

    <!-- What / For whom -->
    <section class="lp-intro">
        <div class="container">
            <div class="lp-intro-grid">
                <div class="lp-intro-col">
                    <h2 class="lp-intro-label"><?= __('lp-what-label') ?></h2>
                    <p><?= __('lp-what-text') ?></p>
                </div>
                <div class="lp-intro-col">
                    <h2 class="lp-intro-label"><?= __('lp-for-label') ?></h2>
                    <p><?= __('lp-for-text') ?></p>
                </div>
            </div>
        </div>
    </section>

    <!-- Pillars -->
    <section class="lp-pillars">
        <div class="container">
            <div class="lp-section-header">
                <span class="lp-section-label"><?= __('lp-pillars-label') ?></span>
            </div>
            <div class="lp-pillars-grid">
                <div class="lp-pillar">
                    <span class="lp-pillar-num">01</span>
                    <h3 class="lp-pillar-name"><?= __('lp-pillar-files-name') ?></h3>
                    <p class="lp-pillar-desc"><?= __('lp-pillar-files-desc') ?></p>
                </div>
                <div class="lp-pillar">
                    <span class="lp-pillar-num">02</span>
                    <h3 class="lp-pillar-name"><?= __('lp-pillar-open-name') ?></h3>
                    <p class="lp-pillar-desc"><?= __('lp-pillar-open-desc') ?></p>
                </div>
                <div class="lp-pillar">
                    <span class="lp-pillar-num">03</span>
                    <h3 class="lp-pillar-name"><?= __('lp-pillar-focused-name') ?></h3>
                    <p class="lp-pillar-desc"><?= __('lp-pillar-focused-desc') ?></p>
                </div>
            </div>
        </div>
    </section>

    <!-- Features -->
    <section class="lp-features">
        <div class="container">
            <div class="lp-section-header">
                <span class="lp-section-label"><?= __('features-heading') ?></span>
            </div>
            <div class="features-table">
                <div class="feature-row">
                    <span class="feature-name"><?= __('home-feature-files') ?></span>
                    <span class="feature-desc"><?= __('home-feature-files-desc') ?></span>
                </div>
                <div class="feature-row">
                    <span class="feature-name"><?= __('home-feature-blocks') ?></span>
                    <span class="feature-desc"><?= __('home-feature-blocks-desc') ?></span>
                </div>
                <div class="feature-row">
                    <span class="feature-name"><?= __('home-feature-types') ?></span>
                    <span class="feature-desc"><?= __('home-feature-types-desc') ?></span>
                </div>
                <div class="feature-row">
                    <span class="feature-name"><?= __('home-feature-i18n') ?></span>
                    <span class="feature-desc"><?= __('home-feature-i18n-desc') ?></span>
                </div>
                <div class="feature-row">
                    <span class="feature-name"><?= __('home-feature-media') ?></span>
                    <span class="feature-desc"><?= __('home-feature-media-desc') ?></span>
                </div>
                <div class="feature-row">
                    <span class="feature-name"><?= __('home-feature-plugins') ?></span>
                    <span class="feature-desc"><?= __('home-feature-plugins-desc') ?></span>
                </div>
            </div>
        </div>
    </section>

    <!-- Demo -->
    <section class="lp-demo">
        <div class="container">
            <div class="lp-section-header">
                <span class="lp-section-label"><?= __('demo-heading') ?></span>
                <span class="lp-section-note"><?= __('lp-demo-intro') ?></span>
            </div>
            <div class="demo-index">
                <a href="<?= url('/portfolio') ?>" class="demo-index-item">
                    <span class="demo-index-type">Collection</span>
                    <span class="demo-index-title"><?= __('nav-portfolio') ?></span>
                    <span class="demo-index-desc"><?= __('demo-portfolio-desc') ?></span>
                </a>
                <a href="<?= url('/events') ?>" class="demo-index-item">
                    <span class="demo-index-type">Collection</span>
                    <span class="demo-index-title"><?= __('nav-events') ?></span>
                    <span class="demo-index-desc"><?= __('demo-events-desc') ?></span>
                </a>
                <a href="<?= url('/news') ?>" class="demo-index-item">
                    <span class="demo-index-type">Collection</span>
                    <span class="demo-index-title"><?= __('nav-news') ?></span>
                    <span class="demo-index-desc"><?= __('demo-news-desc') ?></span>
                </a>
                <a href="<?= url('/team') ?>" class="demo-index-item">
                    <span class="demo-index-type">Collection</span>
                    <span class="demo-index-title">Team</span>
                    <span class="demo-index-desc"><?= __('demo-team-desc') ?></span>
                </a>
            </div>
        </div>
    </section>

    <!-- CMS Page Content -->
    <?php if ($page->content('content')): ?>
    <section class="lp-content">
        <div class="container">
            <article class="content">
                <?= Str::markdown($page->content('content')) ?>
            </article>
        </div>
    </section>
    <?php endif; ?>

    <!-- CTA -->
    <section class="lp-cta">
        <div class="container">
            <p class="lp-cta-eyebrow">gestalt</p>
            <h2 class="lp-cta-headline"><?= __('lp-cta-headline') ?></h2>
            <p class="lp-cta-sub"><?= __('lp-cta-sub') ?></p>
            <div class="lp-cta-actions">
                <a href="<?= url('panel/') ?>" class="btn btn-primary"><?= __('open-panel') ?> →</a>
                <a href="<?= url('/portfolio') ?>" class="btn btn-outline"><?= __('explore-demo') ?> →</a>
            </div>
        </div>
    </section>

</main>

<?php echo snippet('footer', [], true) ?>
</body>
</html>
