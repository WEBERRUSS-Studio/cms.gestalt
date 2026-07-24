<?php use gestalt\Str; ?>
<?php echo snippet('head', [], true) ?>
<?php echo snippet('header', [], true) ?>

<main class="container">
    <article class="page-content">
        <h1><?= htmlspecialchars($page->title(), ENT_QUOTES) ?></h1>

        <?php if ($page->subtitle()): ?>
            <p class="subtitle"><?= htmlspecialchars($page->subtitle(), ENT_QUOTES) ?></p>
        <?php endif; ?>

        <div class="content">
            <?php $blocksJson = $page->content('blocks'); ?>
            <?php if (hasBlocks($blocksJson)): ?>
                <?= snippet('blocks', ['blocks' => $blocksJson], true) ?>
            <?php else: ?>
                <?= Str::markdown($page->content('content')) ?>
            <?php endif; ?>
        </div>
    </article>
</main>

<?php echo snippet('footer', [], true) ?>
</body>
</html>
