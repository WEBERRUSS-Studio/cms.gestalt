<?php use gestalt\Str; ?>
<?php echo component('head', [], true) ?>
<?php echo component('header', [], true) ?>

<main class="container">
    <article class="page-content">
        <h1><?= e($page->title()) ?></h1>

        <?php if ($page->subtitle()): ?>
            <p class="subtitle"><?= e($page->subtitle()) ?></p>
        <?php endif; ?>

        <div class="content">
            <?php $blocksJson = $page->content('blocks'); ?>
            <?php if (hasBlocks($blocksJson)): ?>
                <?= component('blocks', ['blocks' => $blocksJson], true) ?>
            <?php else: ?>
                <?= Str::markdown($page->content('content')) ?>
            <?php endif; ?>
        </div>
    </article>
</main>

<?php echo component('footer', [], true) ?>
</body>
</html>
