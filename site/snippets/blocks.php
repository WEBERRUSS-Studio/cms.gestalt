<?php
/**
 * Block renderer — renders a JSON blocks array as HTML.
 * Usage: echo snippet('blocks', ['blocks' => $blocksJson], true);
 */
use gestalt\Str;

if (empty($blocks)) {
    return;
}

$blockList = [];
if (is_string($blocks)) {
    $blockList = json_decode($blocks, true) ?: [];
} elseif (is_array($blocks)) {
    $blockList = $blocks;
}

if (empty($blockList)) {
    return;
}
?>
<div class="blocks-content">
<?php foreach ($blockList as $block): ?>
    <?php $type = $block['type'] ?? ''; ?>

    <?php if ($type === 'heading'): ?>
        <?php
        $level = max(2, min(6, (int)($block['level'] ?? 2)));
        $text = htmlspecialchars($block['text'] ?? '', ENT_QUOTES);
        echo "<h{$level}>{$text}</h{$level}>\n";
        ?>

    <?php elseif ($type === 'text'): ?>
        <div class="block-text">
            <?= Str::markdown($block['content'] ?? '') ?>
        </div>

    <?php elseif ($type === 'image'): ?>
        <?php if (!empty($block['src'])): ?>
            <figure class="block-image">
                <img src="<?= htmlspecialchars($block['src'], ENT_QUOTES) ?>"
                     alt="<?= htmlspecialchars($block['alt'] ?? '', ENT_QUOTES) ?>">
                <?php if (!empty($block['caption'])): ?>
                    <figcaption><?= htmlspecialchars($block['caption'], ENT_QUOTES) ?></figcaption>
                <?php endif; ?>
            </figure>
        <?php endif; ?>

    <?php elseif ($type === 'quote'): ?>
        <blockquote class="block-quote">
            <p><?= htmlspecialchars($block['text'] ?? '', ENT_QUOTES) ?></p>
            <?php if (!empty($block['cite'])): ?>
                <cite>— <?= htmlspecialchars($block['cite'], ENT_QUOTES) ?></cite>
            <?php endif; ?>
        </blockquote>

    <?php endif; ?>
<?php endforeach; ?>
</div>
