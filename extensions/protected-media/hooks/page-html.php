<?php

declare(strict_types=1);

/**
 * protected-media — page.html filter hook (MEDIA-05).
 *
 * The render rewrite's registered seam: every HTML response passes through
 * the page.html filter before send (Response::html()), so a reference
 * rewritten here is unavoidable for templates — Markdown bodies, field
 * renders and template literals all funnel through the page response.
 *
 * Why page.html and not content.markdown (the row's recorded measurement):
 * every Str::markdown()/Field::html() call site in this tree lands in a page
 * response that passes through page.html; there is no feed/RSS/JSON context
 * that renders markdown outside it. If such a context arrives, register the
 * content.markdown hook then — the rewrite is idempotent (an already-signed
 * URL is not a portable reference), so adding it later collides with nothing.
 *
 * Deactivated = inert: the manager loads this file only for an activated
 * extension, so a deactivated protected-media registers no listener at all
 * (the switch contract, Decision 0019 rule 1) — and the endpoint answers 404
 * regardless (MEDIA-04). Config-level inertness too: an empty protected_dirs
 * rewrites nothing.
 *
 * The file declares no functions on purpose: it returns one closure, so
 * loading it twice in a process (test copies, manager cache) can never
 * collide (the img-alt pattern).
 */

if (!defined('BASE_PATH')) {
    exit;
}

require_once __DIR__ . '/../lib/bootstrap.php';
require_once __DIR__ . '/../lib/render-rewrite.php';

return static function (string $html, mixed $data = null): ?string {
    // Boot is idempotent (first-set) and config is read per call — a
    // long-lived process (mod_php) must see an edited runtime/config.json
    // (the img-alt lesson).
    protected_media_boot();

    return \ProtectedMedia\RenderRewrite::rewrite($html, \ProtectedMedia\TokenService::config());
};
