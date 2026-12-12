<?php

declare(strict_types=1);

/**
 * The panel's stylesheet list — ordered, the cascade contract (GODFILE-19).
 *
 * admin.css (10 536 lines) splits into thematic files, five waves; the list
 * order reproduces the original file's line order, so the cascade cannot
 * shift by one rule. During waves 1–4 the list ends with admin.css (the
 * remainder); wave 5 drops it and the baseline row leaves the list.
 * tests/core/PanelStylesheetOrderTest.php pins the order and the consumers.
 *
 * Consumers: panel/index.php and the two extension settings pages
 * (password, webhooks) — one list, three consumers; no hand-written
 * panel stylesheet link survives the split.
 */

return [
    'tokens.css',
    'controls.css',
    'layout.css',
    'lists-editors-dialogs.css',
    'extensions-responsive.css',
    'blueprint-form.css',
    'blueprint-form-feedback.css',
    'blueprint-editor.css',
    'blueprint-editor-picker.css',
    'collections.css',
    'phases.css',
    'collection-duplicate.css',
    'trash-revisions-search.css',
    'mobile.css',
    'misc.css',
    'block-editor.css',
    'block-editor-picker.css',
    'block-types.css',
    'extension-settings.css',
    'panel-utils.css',
    'admin.css', // the remainder, until wave 5 (campaign map: issue #115)
];