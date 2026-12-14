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
 *
 * @method string audience_headline() Starter blueprint field read via __call.
 * @method string audience_intro() Starter blueprint field read via __call.
 * @method mixed audience_items() Starter blueprint field read via __call.
 * @method string audience_label() Starter blueprint field read via __call.
 * @method string blocks_headline() Starter blueprint field read via __call.
 * @method string blocks_intro() Starter blueprint field read via __call.
 * @method mixed blocks_items() Starter blueprint field read via __call.
 * @method string blocks_label() Starter blueprint field read via __call.
 * @method string closing_headline() Starter blueprint field read via __call.
 * @method string closing_text() Starter blueprint field read via __call.
 * @method string contact_email() Starter blueprint field read via __call.
 * @method string difference_headline() Starter blueprint field read via __call.
 * @method mixed difference_items() Starter blueprint field read via __call.
 * @method string difference_label() Starter blueprint field read via __call.
 * @method string exhibits_headline() Starter blueprint field read via __call.
 * @method mixed exhibits_items() Starter blueprint field read via __call.
 * @method string exhibits_label() Starter blueprint field read via __call.
 * @method string features_headline() Starter blueprint field read via __call.
 * @method string features_intro() Starter blueprint field read via __call.
 * @method mixed features_items() Starter blueprint field read via __call.
 * @method string features_label() Starter blueprint field read via __call.
 * @method mixed foundation_facts() Starter blueprint field read via __call.
 * @method string foundation_headline() Starter blueprint field read via __call.
 * @method string foundation_label() Starter blueprint field read via __call.
 * @method string foundation_text() Starter blueprint field read via __call.
 * @method string hero_headline() Starter blueprint field read via __call.
 * @method string hero_subtitle() Starter blueprint field read via __call.
 * @method string hero_text() Starter blueprint field read via __call.
 * @method string making_headline() Starter blueprint field read via __call.
 * @method mixed making_items() Starter blueprint field read via __call.
 * @method string making_label() Starter blueprint field read via __call.
 * @method string manifestation_headline() Starter blueprint field read via __call.
 * @method string manifestation_text() Starter blueprint field read via __call.
 * @method string observation_headline() Starter blueprint field read via __call.
 * @method string observation_text() Starter blueprint field read via __call.
 * @method string panel_headline() Starter blueprint field read via __call.
 * @method string panel_label() Starter blueprint field read via __call.
 * @method string panel_text() Starter blueprint field read via __call.
 * @method mixed principles_items() Starter blueprint field read via __call.
 * @method string principles_label() Starter blueprint field read via __call.
 * @method string rhythm_headline() Starter blueprint field read via __call.
 * @method string rhythm_label() Starter blueprint field read via __call.
 * @method mixed rhythm_steps() Starter blueprint field read via __call.
 * @method string subtitle() Starter blueprint field read via __call.
 * @method string title() Starter blueprint field read via __call.
 * @method string x_headline() Starter blueprint field read via __call.
 * @method string x_label() Starter blueprint field read via __call.
 * @method string x_text() Starter blueprint field read via __call.
 *
 * Each @method above: a starter-blueprint field read through Page::__call
 * (DES-06: packaged presentation names the whole surface; documenting it
 * here keeps the class file and the magic honest to the static gate).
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
