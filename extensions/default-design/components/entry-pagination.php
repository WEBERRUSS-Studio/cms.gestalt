<?php
/**
 * Render scope contract (DES-06): the doors hand this file these variables;
 * `extensions/` is a phpstan-analysed path, so this @var block is the scope the
 * static gate reads — the declaration, not a guard.
 * @var \gestalt\Collection $collection
 * @var \gestalt\Entry $entry
 */

/**
 * Vor/Zurück-Navigation zwischen Einträgen einer Collection —
 * der stille nächste Schritt am Ende einer Detailseite.
 *
 * Erwartet im Scope: $collection, $entry, $locale.
 * Sortierung wie die Listenansicht: published, Datum absteigend.
 */
$paginationEntries = $collection->getEntries($locale ?? null)->published()->sortByDate('desc')->toArray();

$currentIndex = null;
foreach ($paginationEntries as $i => $e) {
    if ($e->slug() === $entry->slug()) {
        $currentIndex = $i;
        break;
    }
}

// Liste ist neueste → älteste: davor = neuer, danach = älter
$newer = $currentIndex !== null && $currentIndex > 0 ? $paginationEntries[$currentIndex - 1] : null;
$older = $currentIndex !== null && $currentIndex < count($paginationEntries) - 1 ? $paginationEntries[$currentIndex + 1] : null;
?>
<?php if ($newer || $older): ?>
    <nav class="entry-pagination" aria-label="<?= __('pagination-older') ?> / <?= __('pagination-newer') ?>">
        <?php if ($older): ?>
            <a class="entry-pagination-link" href="<?= $older->url() ?>">
                <span class="entry-pagination-label">← <?= __('pagination-older') ?></span>
                <span class="entry-pagination-title"><?= e($older->title()) ?></span>
            </a>
        <?php else: ?>
            <span></span>
        <?php endif; ?>
        <?php if ($newer): ?>
            <a class="entry-pagination-link entry-pagination-link--newer" href="<?= $newer->url() ?>">
                <span class="entry-pagination-label"><?= __('pagination-newer') ?> →</span>
                <span class="entry-pagination-title"><?= e($newer->title()) ?></span>
            </a>
        <?php endif; ?>
    </nav>
<?php endif; ?>
