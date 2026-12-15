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

<main id="main-content" class="container">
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
