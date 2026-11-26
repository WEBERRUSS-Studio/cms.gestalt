<?php
/**
 * Block renderer — renders a JSON blocks array as HTML.
 * Usage: echo component('blocks', ['blocks' => $blocksJson], true);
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
        <?php
        // External URLs unchanged; local (base-relative) paths resolved via
        // url() — url() dedupes already-prefixed legacy values.
        // Scheme-bearing URLs restricted to http/https: anything else
        // (javascript:, data:, vbscript:) renders nothing.
        $blockSrc = Str::safeUrl($block['src'] ?? '');
        if ($blockSrc !== '') {
            if (preg_match('#^(https?:)?//#', $blockSrc)) {
                $blockSrc = $blockSrc; // absolute URL, unchanged
            } else {
                $blockSrc = url($blockSrc);
            }
        }
        ?>
        <?php if ($blockSrc !== ''): ?>
            <figure class="block-image">
                <img src="<?= htmlspecialchars($blockSrc, ENT_QUOTES) ?>"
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

    <?php elseif ($type === 'divider'): ?>
        <hr class="block-divider">

    <?php elseif ($type === 'code'): ?>
        <?php
        $lang = htmlspecialchars($block['language'] ?? '', ENT_QUOTES);
        $code = htmlspecialchars($block['content'] ?? '', ENT_QUOTES);
        $langClass = $lang ? " language-{$lang}" : '';
        ?>
        <figure class="block-code">
            <?php if ($lang): ?><figcaption class="block-code-lang"><?= $lang ?></figcaption><?php endif; ?>
            <pre><code class="<?= $langClass ?>"><?= $code ?></code></pre>
        </figure>

    <?php elseif ($type === 'callout'): ?>
        <?php
        $variant = htmlspecialchars($block['variant'] ?? 'info', ENT_QUOTES);
        $icons = ['info' => 'ℹ', 'warning' => '⚠', 'tip' => '💡'];
        $calloutIcon = $icons[$block['variant'] ?? 'info'] ?? 'ℹ';
        ?>
        <div class="block-callout block-callout--<?= $variant ?>">
            <span class="block-callout-icon"><?= $calloutIcon ?></span>
            <div class="block-callout-text"><?= Str::markdown($block['text'] ?? '') ?></div>
        </div>

    <?php elseif ($type === 'video'): ?>
        <?php $safeUrl = Str::safeUrl($block['url'] ?? ''); ?>
        <?php if ($safeUrl !== ''): ?>
            <?php
            $url = $safeUrl;
            $embedUrl = null;
            // YouTube
            if (preg_match('/(?:youtube\.com\/watch\?v=|youtu\.be\/)([a-zA-Z0-9_-]{11})/', $url, $m)) {
                $embedUrl = 'https://www.youtube-nocookie.com/embed/' . $m[1];
            }
            // Vimeo
            elseif (preg_match('/vimeo\.com\/(\d+)/', $url, $m)) {
                $embedUrl = 'https://player.vimeo.com/video/' . $m[1];
            }
            ?>
            <figure class="block-video">
                <?php if ($embedUrl): ?>
                    <div class="block-video-wrapper">
                        <iframe src="<?= htmlspecialchars($embedUrl, ENT_QUOTES) ?>"
                                frameborder="0" allowfullscreen loading="lazy"
                                allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture">
                        </iframe>
                    </div>
                <?php else: ?>
                    <a href="<?= htmlspecialchars($url, ENT_QUOTES) ?>" class="block-video-link" target="_blank" rel="noopener">
                        ▶ <?= htmlspecialchars($url, ENT_QUOTES) ?>
                    </a>
                <?php endif; ?>
                <?php if (!empty($block['caption'])): ?>
                    <figcaption><?= htmlspecialchars($block['caption'], ENT_QUOTES) ?></figcaption>
                <?php endif; ?>
            </figure>
        <?php endif; ?>

    <?php endif; ?>
<?php endforeach; ?>
</div>
