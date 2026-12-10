<?php

use gestalt\Str;

/**
 * Sektions-Kopf der Essay-Grammatik:
 * Label (EN, uppercase) → Headline (EN) → Fließtext (DE).
 *
 * Aufruf:
 *   component('essay-section-head', [
 *       'label'     => $page->x_label(),      // optional
 *       'headline'  => $page->x_headline(),   // optional
 *       'body'      => $page->x_text(),       // optional, Markdown
 *       'bodyClass' => 'section-intro',       // optional Zusatzklasse
 *   ], true)
 */
$label = $label ?? '';
$headline = $headline ?? '';
$body = $body ?? '';
$bodyClass = $bodyClass ?? '';
?>
<?php if ($label): ?>
    <p class="essay-label"><?= e($label) ?></p>
<?php endif; ?>
<?php if ($headline): ?>
    <h2 class="essay-headline"><?= e($headline) ?></h2>
<?php endif; ?>
<?php if ($body): ?>
    <div class="essay-body<?= $bodyClass ? ' ' . e($bodyClass) : '' ?>"><?= Str::markdown($body) ?></div>
<?php endif; ?>
