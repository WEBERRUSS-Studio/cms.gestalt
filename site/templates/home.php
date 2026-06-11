<?php use gestalt\Str; ?>
<?php echo snippet('head', [], true) ?>
<?php echo snippet('header', [], true) ?>

<main id="main-content">

    <!-- Hero -->
    <section class="page-hero container">
        <h1><?= htmlspecialchars($page->hero_headline() ?: $page->title(), ENT_QUOTES) ?></h1>
        <?php if ($lead = $page->hero_lead()): ?>
            <p class="hero-lead"><?= Str::markdown($lead) ?></p>
        <?php endif; ?>
        <?php
        $images = $page->hero_images();
        if ($images):
            $imageArr = is_string($images) ? json_decode($images, true) : $images;
            if (is_array($imageArr)):
        ?>
        <div class="hero-images">
            <?php foreach ($imageArr as $img): ?>
                <figure>
                    <img src="<?= htmlspecialchars($img['src'] ?? '', ENT_QUOTES) ?>"
                         alt="<?= htmlspecialchars($img['alt'] ?? '', ENT_QUOTES) ?>">
                    <?php if (!empty($img['caption'])): ?>
                        <figcaption><?= htmlspecialchars($img['caption'], ENT_QUOTES) ?></figcaption>
                    <?php endif; ?>
                </figure>
            <?php endforeach; ?>
        </div>
        <?php
            endif;
        endif;
        ?>
    </section>

    <!-- Was ist gestalt -->
    <?php if ($text = $page->was_text()): ?>
    <section class="container section-text">
        <h2>Was ist gestalt?</h2>
        <?= Str::markdown($text) ?>
    </section>
    <?php endif; ?>

    <!-- Für wen -->
    <?php if ($text = $page->fuir_wen_text()): ?>
    <section class="container section-text">
        <h2>Für wen?</h2>
        <?= Str::markdown($text) ?>
    </section>
    <?php endif; ?>

    <!-- Haltung -->
    <?php
    $haltung = $page->haltung_items();
    if ($haltung):
        $items = is_string($haltung) ? json_decode($haltung, true) : $haltung;
        if (is_array($items)):
    ?>
    <section class="container section-haltung">
        <h2>Haltung</h2>
        <?php foreach ($items as $item): ?>
            <div class="haltung-item">
                <?php if (!empty($item['headline'])): ?>
                    <h3><?= htmlspecialchars($item['headline'], ENT_QUOTES) ?></h3>
                <?php endif; ?>
                <?php if (!empty($item['text'])): ?>
                    <?= Str::markdown($item['text']) ?>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </section>
    <?php
        endif;
    endif;
    ?>

    <!-- Funktionen -->
    <?php if ($text = $page->funktionen_text()): ?>
    <section class="container section-text">
        <h2>Funktionen</h2>
        <?= Str::markdown($text) ?>
    </section>
    <?php endif; ?>

    <!-- CTA -->
    <?php if ($headline = $page->cta_headline()): ?>
    <section class="container section-cta">
        <h2><?= htmlspecialchars($headline, ENT_QUOTES) ?></h2>
        <?php if ($sub = $page->cta_sub()): ?>
            <?= Str::markdown($sub) ?>
        <?php endif; ?>
    </section>
    <?php endif; ?>

</main>

<?php echo snippet('footer', [], true) ?>
</body>
</html>
