<?php use gestalt\Str; ?>
<?php echo component('head', [], true) ?>
<?php echo component('header', [], true) ?>

<main id="main-content">

    <!-- Hero: Minimalist -->
    <section class="essay-hero container">
        <p class="essay-hero-sub"><?= htmlspecialchars($page->hero_subtitle() ?: 'gestalt.page', ENT_QUOTES) ?></p>
        <h1 class="essay-hero-headline"><?= htmlspecialchars($page->hero_headline() ?: 'Depth requires space.', ENT_QUOTES) ?></h1>
    </section>

    <!-- Die Beobachtung -->
    <?php
    $obsHeadline = $page->observation_headline();
    $obsText = $page->observation_text();
    if ($obsHeadline || $obsText):
    ?>
    <section class="essay-section container">
        <?php if ($obsHeadline): ?>
            <h2 class="essay-headline"><?= htmlspecialchars($obsHeadline, ENT_QUOTES) ?></h2>
        <?php endif; ?>
        <?php if ($obsText): ?>
            <div class="essay-body"><?= Str::markdown($obsText) ?></div>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <!-- Die Prinzipien -->
    <?php
    $principlesRaw = $page->principles_items();
    $principlesItems = null;
    if ($principlesRaw) {
        $principlesItems = is_string($principlesRaw) ? json_decode($principlesRaw, true) : $principlesRaw;
    }
    $principlesLabel = $page->principles_label();
    ?>
    <section class="essay-section container">
        <?php if ($principlesLabel): ?>
            <p class="essay-label"><?= htmlspecialchars($principlesLabel, ENT_QUOTES) ?></p>
        <?php endif; ?>
        <?php if ($principlesItems): ?>
            <div class="essay-principles">
                <?php $i = 1; foreach ($principlesItems as $item): ?>
                    <article class="essay-principle">
                        <span class="essay-principle-num">0<?= $i ?></span>
                        <?php if (!empty($item['name'])): ?>
                            <h3 class="essay-principle-name"><?= htmlspecialchars($item['name'], ENT_QUOTES) ?></h3>
                        <?php endif; ?>
                        <?php if (!empty($item['text'])): ?>
                            <div class="essay-principle-text"><?= Str::markdown($item['text']) ?></div>
                        <?php endif; ?>
                    </article>
                <?php $i++; endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- Die Manifestation -->
    <?php
    $manHeadline = $page->manifestation_headline();
    $manText = $page->manifestation_text();
    if ($manHeadline || $manText):
    ?>
    <section class="essay-section container">
        <?php if ($manHeadline): ?>
            <h2 class="essay-headline"><?= htmlspecialchars($manHeadline, ENT_QUOTES) ?></h2>
        <?php endif; ?>
        <?php if ($manText): ?>
            <div class="essay-body"><?= Str::markdown($manText) ?></div>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <!-- Der Abschluss -->
    <?php
    $closeHeadline = $page->closing_headline();
    $closeText = $page->closing_text();
    if ($closeHeadline || $closeText):
    ?>
    <section class="essay-closing container">
        <?php if ($closeHeadline): ?>
            <h2 class="essay-closing-headline"><?= htmlspecialchars($closeHeadline, ENT_QUOTES) ?></h2>
        <?php endif; ?>
        <?php if ($closeText): ?>
            <div class="essay-body"><?= Str::markdown($closeText) ?></div>
        <?php endif; ?>
    </section>
    <?php endif; ?>

</main>

<?php echo component('footer', [], true) ?>
</body>
</html>