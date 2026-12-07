<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - the shape Core needs from a page (PILLAR-08 contract)
 *
 * Decision 0031 § 2: Core knows the SHAPE of a content object, never its name.
 * `object` in the ContentProvider signature did not express that — PHP checks
 * only "returns some object", so the methods Core calls were declared nowhere
 * and nothing in the repository checked them (no static analyser is
 * configured). This interface is the list of what Core actually calls, read
 * off core/router.php and core/template/renderer.php; the content module's
 * `Page` implements it, so a provider returning anything else fails at load or
 * at the call, not in the middle of a render.
 *
 * `content()` stays `mixed` on purpose: this module's Page answers
 * `Content|string` depending on the argument, and Core's only use is the
 * no-argument form followed by `->toArray()`. A provider whose no-argument
 * content() is not an object with toArray() therefore breaks the renderer —
 * that one call is duck-typed, and saying so here is cheaper than widening the
 * contract for a single call site.
 */
interface ProviderPage
{
    /** Template name this page renders with (front matter `template:`, or the convention default). */
    public function template(): string;

    /** Page slug without its directory prefix. */
    public function slug(): string;

    /** Field values / parsed content — the no-argument form must carry toArray(). */
    public function content(): mixed;
}
