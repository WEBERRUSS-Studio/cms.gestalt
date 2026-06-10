<?php use gestalt\Str; ?>
<?php echo snippet('head', [], true) ?>
<?php echo snippet('header', [], true) ?>

<main id="main-content">

    <section class="page-hero container">
        <h1><?= htmlspecialchars($page->title(), ENT_QUOTES) ?></h1>
        <?php if ($page->subtitle()): ?>
            <p class="subtitle"><?= htmlspecialchars($page->subtitle(), ENT_QUOTES) ?></p>
        <?php endif; ?>
    </section>

    <div class="container page-blocks">
        <?php $blocksJson = $page->content('blocks'); ?>
        <?php if ($blocksJson): ?>
            <?= snippet('blocks', ['blocks' => $blocksJson], true) ?>
        <?php else: ?>
            <?= Str::markdown($page->content('content')) ?>
        <?php endif; ?>
    </div>

</main>

<?php echo snippet('footer', [], true) ?>
</body>
</html>
