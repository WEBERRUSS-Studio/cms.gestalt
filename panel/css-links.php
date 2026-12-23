<?php

declare(strict_types=1);

/**
 * The panel's stylesheet list — ordered, the cascade contract (GODFILE-19).
 *
 * admin.css (10 536 lines) split into twenty-four thematic files, five waves;
 * the list order reproduces the original file's line order, so the cascade
 * never shifted by one rule. Wave 5 (2026-12-12) deleted admin.css and its
 * baseline row — this list is the whole panel stylesheet now.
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
    'locale.css',
    'translation-badges.css',
    'translation.css',
    'translation-fields.css',
    'presence.css',
    'modal-variants.css',
];