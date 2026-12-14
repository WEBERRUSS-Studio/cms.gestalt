<?php
/**
 * Render scope contract (DES-06): the doors hand this file these variables;
 * `extensions/` is a phpstan-analysed path, so this @var block is the scope the
 * static gate reads — the declaration, not a guard.
 * @var \gestalt\Page $page
 */
use gestalt\Str; ?>
<?php echo component('head', [], true) ?>
<?php echo component('header', [], true) ?>

<main id="main-content">

    <!-- Hero -->
    <section class="essay-hero container">
        <p class="essay-hero-sub"><?= e($page->hero_subtitle() ?: 'The System') ?></p>
        <h1 class="essay-hero-headline"><?= e($page->hero_headline() ?: 'A tool that recedes.') ?></h1>
        <?php if ($page->hero_text()): ?>
            <div class="essay-body hero-intro"><?= Str::markdown($page->hero_text()) ?></div>
        <?php endif; ?>
    </section>

    <!-- Das Panel -->
    <?php if ($page->panel_headline() || $page->panel_text()): ?>
    <section class="essay-section container">
        <?= component('essay-section-head', [
            'label' => $page->panel_label(),
            'headline' => $page->panel_headline(),
            'body' => $page->panel_text(),
        ], true) ?>

        <!-- Statische Miniatur des Panels — rein illustrativ -->
        <div class="mock-panel" aria-hidden="true">
            <div class="mock-panel-topbar">
                <span class="mock-panel-brand">gestalt</span>
                <span class="mock-panel-btn mock-panel-btn--primary">Save</span>
            </div>
            <div class="mock-panel-body">
                <div class="mock-panel-sidebar">
                    <span class="mock-panel-nav mock-panel-nav--active">Pages</span>
                    <span class="mock-panel-nav">Collections</span>
                    <span class="mock-panel-nav">Files</span>
                    <span class="mock-panel-nav">Users</span>
                </div>
                <div class="mock-panel-main">
                    <div class="mock-panel-field">
                        <span class="mock-panel-field-label">Title</span>
                        <span class="mock-panel-field-input">Intervals — Notes on Space</span>
                    </div>
                    <div class="mock-panel-field">
                        <span class="mock-panel-field-label">Text</span>
                        <div class="mock-panel-block">
                            <span class="mock-panel-block-tag">text</span>
                            <span class="mock-panel-line"></span>
                            <span class="mock-panel-line mock-panel-line--short"></span>
                        </div>
                        <div class="mock-panel-block">
                            <span class="mock-panel-block-tag">image</span>
                            <span class="mock-panel-image"></span>
                        </div>
                        <div class="mock-panel-block">
                            <span class="mock-panel-block-tag">quote</span>
                            <span class="mock-panel-line mock-panel-line--short"></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <!-- Die Funktionen -->
    <?php
    $featuresRaw = $page->features_items();
    $featuresItems = $featuresRaw ? (is_string($featuresRaw) ? json_decode($featuresRaw, true) : $featuresRaw) : null;
    ?>
    <?php if ($page->features_headline() || $featuresItems): ?>
    <section class="essay-section container">
        <?= component('essay-section-head', [
            'label' => $page->features_label(),
            'headline' => $page->features_headline(),
            'body' => $page->features_intro(),
            'bodyClass' => 'section-intro',
        ], true) ?>
        <?php if ($featuresItems): ?>
            <div class="feature-grid">
                <?php $i = 1; foreach ($featuresItems as $item): ?>
                    <article class="feature-card">
                        <span class="feature-card-num"><?= str_pad((string)$i, 2, '0', STR_PAD_LEFT) ?></span>
                        <?php if (!empty($item['name'])): ?>
                            <h3 class="feature-card-name"><?= e($item['name']) ?></h3>
                        <?php endif; ?>
                        <?php if (!empty($item['text'])): ?>
                            <div class="feature-card-text"><?= Str::markdown($item['text']) ?></div>
                        <?php endif; ?>
                    </article>
                <?php $i++; endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <!-- Das Fundament -->
    <?php
    $factsRaw = $page->foundation_facts();
    $factsItems = $factsRaw ? (is_string($factsRaw) ? json_decode($factsRaw, true) : $factsRaw) : null;
    ?>
    <?php if ($page->foundation_headline() || $page->foundation_text()): ?>
    <section class="essay-section container">
        <?= component('essay-section-head', [
            'label' => $page->foundation_label(),
            'headline' => $page->foundation_headline(),
            'body' => $page->foundation_text(),
        ], true) ?>

        <!-- Content-Verzeichnis als Dateibaum — rein illustrativ -->
        <pre class="file-tree" aria-hidden="true">content/
├─ 01.home/
│  └─ index.md
├─ exhibitions/
│  ├─ 2026-05-12.arrival.md
│  └─ 2026-06-02.intervals.md
└─ journal/
   └─ 2026-07-01.on-space.md</pre>

        <?php if ($factsItems): ?>
            <dl class="entry-facts">
                <?php foreach ($factsItems as $item): ?>
                    <div class="entry-fact">
                        <?php if (!empty($item['name'])): ?>
                            <dt><?= e($item['name']) ?></dt>
                        <?php endif; ?>
                        <?php if (!empty($item['text'])): ?>
                            <dd><?= Str::markdown($item['text']) ?></dd>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </dl>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <!-- Der Ablauf -->
    <?php
    $stepsRaw = $page->rhythm_steps();
    $stepsItems = $stepsRaw ? (is_string($stepsRaw) ? json_decode($stepsRaw, true) : $stepsRaw) : null;
    ?>
    <?php if ($page->rhythm_headline() || $stepsItems): ?>
    <section class="essay-section container">
        <?= component('essay-section-head', [
            'label' => $page->rhythm_label(),
            'headline' => $page->rhythm_headline(),
            'body' => '',
        ], true) ?>
        <?php if ($stepsItems): ?>
            <div class="essay-principles">
                <?php $i = 1; foreach ($stepsItems as $item): ?>
                    <article class="essay-principle">
                        <span class="essay-principle-num">0<?= $i ?></span>
                        <?php if (!empty($item['name'])): ?>
                            <h3 class="essay-principle-name"><?= e($item['name']) ?></h3>
                        <?php endif; ?>
                        <?php if (!empty($item['text'])): ?>
                            <div class="essay-principle-text"><?= Str::markdown($item['text']) ?></div>
                        <?php endif; ?>
                    </article>
                <?php $i++; endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <!-- Der Abschluss -->
    <?php if ($page->closing_headline() || $page->closing_text()): ?>
    <section class="essay-closing container">
        <?php if ($page->closing_headline()): ?>
            <h2 class="essay-closing-headline"><?= e($page->closing_headline()) ?></h2>
        <?php endif; ?>
        <?php if ($page->closing_text()): ?>
            <div class="essay-body"><?= Str::markdown($page->closing_text()) ?></div>
        <?php endif; ?>
        <div class="closing-actions">
            <a href="<?= url('panel/') ?>" class="btn btn-outline"><?= __('open-panel') ?></a>
            <a href="<?= url('/about') ?>" class="back-link"><?= __('nav-about') ?></a>
        </div>
    </section>
    <?php endif; ?>

</main>

<?php echo component('footer', [], true) ?>
</body>
</html>
