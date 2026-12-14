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
        <p class="essay-hero-sub"><?= e($page->hero_subtitle() ?: 'About') ?></p>
        <h1 class="essay-hero-headline"><?= e($page->hero_headline() ?: 'Content that counts.') ?></h1>
        <?php if ($page->hero_text()): ?>
            <div class="essay-body hero-intro"><?= Str::markdown($page->hero_text()) ?></div>
        <?php endif; ?>
    </section>

    <!-- Zielgruppen -->
    <?php
    $audienceRaw = $page->audience_items();
    $audienceItems = $audienceRaw ? (is_string($audienceRaw) ? json_decode($audienceRaw, true) : $audienceRaw) : null;
    ?>
    <?php if ($page->audience_headline() || $audienceItems): ?>
    <section class="essay-section container">
        <?= component('essay-section-head', [
            'label' => $page->audience_label(),
            'headline' => $page->audience_headline(),
            'body' => $page->audience_intro(),
        ], true) ?>
        <?php if ($audienceItems): ?>
            <dl class="entry-facts">
                <?php foreach ($audienceItems as $item): ?>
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

    <!-- Bausteine -->
    <?php
    $blocksRaw = $page->blocks_items();
    $blocksItems = $blocksRaw ? (is_string($blocksRaw) ? json_decode($blocksRaw, true) : $blocksRaw) : null;
    ?>
    <?php if ($page->blocks_headline() || $blocksItems): ?>
    <section class="essay-section container">
        <?= component('essay-section-head', [
            'label' => $page->blocks_label(),
            'headline' => $page->blocks_headline(),
            'body' => $page->blocks_intro(),
        ], true) ?>
        <?php if ($blocksItems): ?>
            <dl class="entry-facts">
                <?php foreach ($blocksItems as $item): ?>
                    <div class="entry-fact">
                        <?php if (!empty($item['name'])): ?>
                            <dt>
                                <?= e($item['name']) ?>
                                <?php if (!empty($item['planned'])): ?>
                                    <span class="tag"><?= e($item['planned']) ?></span>
                                <?php endif; ?>
                            </dt>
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

    <!-- Der Unterschied -->
    <?php
    $diffRaw = $page->difference_items();
    $diffItems = $diffRaw ? (is_string($diffRaw) ? json_decode($diffRaw, true) : $diffRaw) : null;
    ?>
    <?php if ($page->difference_headline() || $diffItems): ?>
    <section class="essay-section container">
        <?= component('essay-section-head', [
            'label' => $page->difference_label(),
            'headline' => $page->difference_headline(),
            'body' => '',
        ], true) ?>
        <?php if ($diffItems): ?>
            <div class="feature-grid">
                <?php foreach ($diffItems as $item): ?>
                    <article class="feature-card">
                        <?php if (!empty($item['name'])): ?>
                            <h3 class="feature-card-name"><?= e($item['name']) ?></h3>
                        <?php endif; ?>
                        <?php if (!empty($item['text'])): ?>
                            <div class="feature-card-text"><?= Str::markdown($item['text']) ?></div>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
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
            <?php if ($page->contact_email()): ?>
                <a href="mailto:<?= e($page->contact_email()) ?>" class="btn btn-outline"><?= e($page->contact_email()) ?></a>
            <?php endif; ?>
            <a href="<?= url(gestalt\Locale::urlFor('/product')) ?>" class="back-link"><?= __('nav-product') ?></a>
        </div>
    </section>
    <?php endif; ?>

</main>

<?php echo component('footer', [], true) ?>
</body>
</html>
