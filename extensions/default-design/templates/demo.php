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
        <p class="essay-hero-sub"><?= e($page->hero_subtitle() ?: 'The Showcase') ?></p>
        <h1 class="essay-hero-headline"><?= e($page->hero_headline() ?: 'Built with gestalt.') ?></h1>
        <?php if ($page->hero_text()): ?>
            <div class="essay-body hero-intro"><?= Str::markdown($page->hero_text()) ?></div>
        <?php endif; ?>
    </section>

    <!-- Die Exponate -->
    <?php
    $exhibitsRaw = $page->exhibits_items();
    $exhibitsItems = $exhibitsRaw ? (is_string($exhibitsRaw) ? json_decode($exhibitsRaw, true) : $exhibitsRaw) : null;
    ?>
    <?php if ($page->exhibits_headline() || $exhibitsItems): ?>
    <section class="essay-section container">
        <?= component('essay-section-head', [
            'label' => $page->exhibits_label(),
            'headline' => $page->exhibits_headline(),
            'body' => '',
        ], true) ?>
        <?php if ($exhibitsItems): ?>
            <div class="feature-grid">
                <?php foreach ($exhibitsItems as $item): ?>
                    <a class="feature-card feature-card--link" href="<?= url(gestalt\Locale::urlFor($item['url'] ?? '/')) ?>">
                        <?php if (!empty($item['name'])): ?>
                            <h3 class="feature-card-name"><?= e($item['name']) ?></h3>
                        <?php endif; ?>
                        <?php if (!empty($item['text'])): ?>
                            <div class="feature-card-text"><?= Str::markdown($item['text']) ?></div>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <!-- Die Machart -->
    <?php
    $makingRaw = $page->making_items();
    $makingItems = $makingRaw ? (is_string($makingRaw) ? json_decode($makingRaw, true) : $makingRaw) : null;
    ?>
    <?php if ($page->making_headline() || $makingItems): ?>
    <section class="essay-section container">
        <?= component('essay-section-head', [
            'label' => $page->making_label(),
            'headline' => $page->making_headline(),
            'body' => '',
        ], true) ?>
        <?php if ($makingItems): ?>
            <dl class="entry-facts">
                <?php foreach ($makingItems as $item): ?>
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
            <a href="<?= url(gestalt\Locale::urlFor('/product')) ?>" class="back-link"><?= __('nav-product') ?></a>
        </div>
    </section>
    <?php endif; ?>

</main>

<?php echo component('footer', [], true) ?>
</body>
</html>
