<?php
/**
 * Render scope contract (DES-06): the doors hand this file these variables;
 * `extensions/` is a phpstan-analysed path, so this @var block is the scope the
 * static gate reads — the declaration, not a guard.
 * @var \gestalt\Page $page
 */
/**
 * Landing template — SOT: FigCraft "page.landing" (03 · Landing,
 * design/cms.gestalt-latest.figcraft). Messprotokoll: ops repo
 * design/measurements/landing-page-2026-12-25.md.
 *
 * Every string is a page field with the board text as design fallback;
 * every number in the markup lives in the landing CSS trio (landing-sot-a/b).
 * Decorative, non-editable chrome: the panel mockup component — a picture
 * of the product, not content.
 */
// Scope contract (DES-06): the page renderer injects $page — a page
// template without it answers nothing. The old `?? new Page(...)` fallback
// was the direct-URL-execution era's residue: the shipped host rules refuse
// that door (DES-04) and Core's renderer always supplies the scope, so the
// fallback only smuggled a module-class reference into a presentation
// package (CoreBoundary caught it the day the template became one).

$landingField = static function (string $key, string $default) use ($page): string {
    $value = (string) $page->$key();
    return $value !== '' ? $value : $default;
};
$landingItems = static function (string $key) use ($page): array {
    $raw = $page->$key();
    if (is_array($raw)) {
        return $raw;
    }
    if (is_string($raw) && $raw !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            return $decoded;
        }
    }
    return [];
};

// EDT-09 (issue #522): the front door ships no links that do nothing. An
// empty or '#' URL is the dead shape — items and CTAs carrying it render
// nothing (the recorded decision: strip, not wire). The content's '#'
// values stay placeholders: an operator filling a real URL brings the
// link back.
$landingLiveUrl = static function (mixed $url): bool {
    $url = (string) $url;
    return $url !== '' && $url !== '#';
};
$landingLiveItems = static function (array $items) use ($landingLiveUrl): array {
    return array_values(
        array_filter($items, static fn(array $item): bool => $landingLiveUrl($item['url'] ?? '')),
    );
};

$navItems = $landingItems('nav_items');
if ($navItems === []) {
    $navItems = [
        ['label' => 'Philosophy', 'url' => ''],
        ['label' => 'Content', 'url' => ''],
        ['label' => 'Design', 'url' => ''],
        ['label' => 'Agents', 'url' => ''],
        ['label' => 'Stack', 'url' => ''],
        ['label' => 'Docs', 'url' => ''],
    ];
}
$navItems = $landingLiveItems($navItems);
$benefits = $landingItems('client_benefits');
if ($benefits === []) {
    $benefits = [
        ['title' => 'Tailored Panels', 'text' => 'Blueprints define exactly which fields a role sees — no clutter, no guesswork.'],
        ['title' => 'Headless by Nature', 'text' => 'Content is decoupled from the render layer and portable to any frontend.'],
        ['title' => 'Intuitive Editing', 'text' => 'A vanilla JS interface designed for clarity and immediate response.'],
        ['title' => 'No Lock-in', 'text' => 'Markdown and YAML stay readable by any editor, forever.'],
    ];
}
$loopCards = $landingItems('loop_cards');
if ($loopCards === []) {
    $loopCards = [
        ['title' => 'Design to Code', 'text' => 'Visual designs and tokens are translated into structured, semantic templates.'],
        ['title' => 'Code to Design', 'text' => 'Technical refinements update the design source, keeping both in sync.'],
        ['title' => 'Design Authority', 'text' => 'Humans hold the visual decisions; the system enforces them through measured tokens, never estimates.'],
    ];
}
$principles = $landingItems('agentic_principles');
if ($principles === []) {
    $principles = [
        ['title' => 'Human Intent First', 'text' => 'Standards and decisions are defined by humans; agents execute against them.'],
        ['title' => 'Knowledge Layer', 'text' => 'Architecture, rules, and lessons live in committed project knowledge, not transient context.'],
        ['title' => 'Verified by Proof', 'text' => 'Every agentic change passes the same test suite as any human change. No exception.'],
    ];
}
$pillars = $landingItems('core_pillars');
if ($pillars === []) {
    $pillars = [
        ['title' => 'Core', 'text' => 'Routing, security, and events — decoupled from every domain.'],
        ['title' => 'Modules', 'text' => 'Feature domains, co-located and self-contained.'],
        ['title' => 'Extensions', 'text' => 'Behavioral hooks that integrate without modifying the foundation.'],
        ['title' => 'Flat Files', 'text' => 'Markdown and YAML as the single source of truth.'],
    ];
}
$gridStats = $landingItems('grid_stats');
if ($gridStats === []) {
    $gridStats = [
        ['title' => 'immediate response', 'text' => 'Zero-build architecture — edits render the moment they are saved.'],
        ['title' => 'targeted caching', 'text' => 'A focused runtime cache, no heavyweight abstraction layers.'],
        ['title' => 'security by design', 'text' => 'Hardened routing, CSRF protection, and atomic IO.'],
        ['title' => 'host anywhere', 'text' => 'Plain PHP on any standard web server — no platform dependency.'],
    ];
}
$stackRows = $landingItems('stack_rows');
if ($stackRows === []) {
    $stackRows = [
        ['component' => 'Runtime', 'detail' => 'PHP 8.2+ (Strict Types, PSR-12)'],
        ['component' => 'Frontend', 'detail' => 'Pure PHP / CSS / Vanilla JavaScript'],
        ['component' => 'Content', 'detail' => 'Flat Files (Markdown & YAML) · Blueprint-driven'],
        ['component' => 'Working Model', 'detail' => 'Human-led · Client-ready · Agent-assisted'],
    ];
}
$footerLinks = $landingItems('footer_links');
if ($footerLinks === []) {
    // Decision 0031: the shipped word for the layer is Extensions — the
    // board's "Plugins" is the pre-rename word and stays out of shipped copy.
    $footerLinks = [
        ['label' => 'Documentation', 'url' => ''],
        ['label' => 'Extensions', 'url' => ''],
        ['label' => 'Changelog', 'url' => ''],
        ['label' => 'License', 'url' => ''],
    ];
}
$footerLinks = $landingLiveItems($footerLinks);

// Hard line breaks are board truth (characters carries \n) -> <br>.
$landingBr = static fn (string $text): string => nl2br(e($text));
?>
<?php echo component('head', [], true) ?>
<?php // DES-13 (issue #532): the front door's skip link — the first element
// of the body, the position header.php holds on every other page. The
// target rides on the hero section below: the landing's nav sits inside
// <main> (the FigCraft SOT), so a target on <main> itself would land
// focus back at the nav — degenerate. ?>
<a href="#main-content" class="skip-to-content"><?= __('skip-to-content') ?></a>
<main class="landing">

    <nav class="landing-nav" aria-label="Primary">
        <a class="landing-nav-brand" href="<?= url('') ?>"><?= e($landingField('nav_brand', 'cms.gestalt')) ?></a>
        <div class="landing-nav-links">
            <?php foreach ($navItems as $item): ?>
                <a href="<?= e((string) ($item['url'] ?? '')) ?>"><?= e((string) ($item['label'] ?? '')) ?></a>
            <?php endforeach; ?>
        </div>
        <div class="landing-nav-actions">
            <?php $navCtaUrl = (string) $landingField('nav_cta_url', '#'); ?>
            <?php if ($landingLiveUrl($navCtaUrl)): ?>
            <a class="landing-btn landing-btn-primary" href="<?= e($navCtaUrl) ?>"><?= e($landingField('nav_cta_label', 'Donate')) ?></a>
            <?php endif; ?>
        </div>
    </nav>

    <?php // DES-13: the skip link's target — the first content section after
    // the nav, so activating the link moves the focus start past the nav. ?>
    <section class="landing-hero" id="main-content">
        <div class="landing-hero-copy">
            <p class="landing-eyebrow"><?= e($landingField('hero_eyebrow', 'PHP 8.2+ · FLAT-FILE · HUMAN-LED')) ?></p>
            <h1 class="landing-h1"><?= $landingBr($landingField('hero_title', "Built for people.\nGoverned by standards.")) ?></h1>
            <p class="landing-lead"><?= e($landingField('hero_lead', 'cms.gestalt places the human at the center of web orchestration. Content stays editable, designs stay faithful, and agents extend the system — all on a foundation with low latency and no hidden layers.')) ?></p>
            <div class="landing-cta-row">
                <?php $heroPrimaryUrl = (string) $landingField('hero_cta_primary_url', '#'); ?>
                <?php if ($landingLiveUrl($heroPrimaryUrl)): ?>
                <a class="landing-btn landing-btn-primary" href="<?= e($heroPrimaryUrl) ?>"><?= e($landingField('hero_cta_primary_label', 'See how it works')) ?></a>
                <?php endif; ?>
                <?php $heroSecondaryUrl = (string) $landingField('hero_cta_secondary_url', '#'); ?>
                <?php if ($landingLiveUrl($heroSecondaryUrl)): ?>
                <a class="landing-btn landing-btn-outline" href="<?= e($heroSecondaryUrl) ?>"><?= e($landingField('hero_cta_secondary_label', 'View on GitHub')) ?></a>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <section class="landing-client landing-bordered">
        <div class="landing-split">
            <div class="landing-split-head">
                <p class="landing-eyebrow"><?= e($landingField('client_eyebrow', 'CLIENT-READY')) ?></p>
                <h2 class="landing-h2"><?= $landingBr($landingField('client_title', "Content ownership.\nWithout the technical tax.")) ?></h2>
                <p class="landing-lead"><?= e($landingField('client_lead', 'A CMS proves its worth in the hands of the people maintaining it. cms.gestalt gives content owners a focused, client-ready interface — and stores everything as flat files, so the content outlives every system it was written for.')) ?></p>
            </div>
            <?php echo component('landing-panel-mockup', [], true) ?>
        </div>
        <div class="landing-benefits">
            <?php foreach ($benefits as $card): ?>
                <article class="landing-benefit">
                    <h3 class="landing-card-title"><?= e((string) ($card['title'] ?? '')) ?></h3>
                    <p class="landing-card-text"><?= e((string) ($card['text'] ?? '')) ?></p>
                </article>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="landing-loop landing-bordered">
        <div class="landing-split">
            <div class="landing-split-head">
                <p class="landing-eyebrow"><?= e($landingField('loop_eyebrow', 'DESIGN ↔ CODE')) ?></p>
                <h2 class="landing-h2"><?= e($landingField('loop_title', 'Templates, not translations.')) ?></h2>
                <p class="landing-lead"><?= e($landingField('loop_lead', 'Design files from MCP-connected tools become working templates, not flattened exports. Visual intent, spacing, and tokens carry through into the codebase, and refinements in the code flow back to the design.')) ?></p>
            </div>
            <div class="landing-split-main">
                <div class="landing-loop-grid">
                    <?php foreach ($loopCards as $card): ?>
                        <article class="landing-loop-card">
                            <h3 class="landing-card-title"><?= e((string) ($card['title'] ?? '')) ?></h3>
                            <p class="landing-card-text"><?= e((string) ($card['text'] ?? '')) ?></p>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </section>

    <section class="landing-agentic landing-bordered">
        <div class="landing-split">
            <div class="landing-agentic-copy">
                <p class="landing-eyebrow"><?= e($landingField('agentic_eyebrow', 'AGENTIC CO-PILOT')) ?></p>
                <h2 class="landing-h2"><?= $landingBr($landingField('agentic_title', "Assistance\nwithin boundaries.")) ?></h2>
                <p class="landing-lead"><?= e($landingField('agentic_lead', 'Agents extend the system as skilled co-pilots, never as unreviewed authors. A codified knowledge layer — decisions, rules, and memory — keeps every agentic action inside defined standards.')) ?></p>
                <div class="landing-cta-row">
                    <?php $agenticCtaUrl = (string) $landingField('agentic_cta_url', '#'); ?>
                    <?php if ($landingLiveUrl($agenticCtaUrl)): ?>
                    <a class="landing-btn landing-btn-outline" href="<?= e($agenticCtaUrl) ?>"><?= e($landingField('agentic_cta_label', 'Read the knowledge layer')) ?></a>
                    <?php endif; ?>
                </div>
            </div>
            <div class="landing-principles">
                <?php foreach ($principles as $card): ?>
                    <article class="landing-principle">
                        <h3 class="landing-card-title"><?= e((string) ($card['title'] ?? '')) ?></h3>
                        <p class="landing-card-text"><?= e((string) ($card['text'] ?? '')) ?></p>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <section class="landing-core">
        <p class="landing-eyebrow"><?= e($landingField('core_eyebrow', 'THE SKELETON')) ?></p>
        <h2 class="landing-h2"><?= e($landingField('core_title', 'A calm, predictable core.')) ?></h2>
        <div class="landing-core-copy">
            <p class="landing-lead"><?= e($landingField('core_text', 'The essentials of web orchestration, handled once and handled well — so content, design, and agents never compete with infrastructure.')) ?></p>
        </div>
        <div class="landing-pillars">
            <?php foreach ($pillars as $card): ?>
                <article class="landing-pillar">
                    <h3 class="landing-card-title"><?= e((string) ($card['title'] ?? '')) ?></h3>
                    <p class="landing-card-text"><?= e((string) ($card['text'] ?? '')) ?></p>
                </article>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="landing-features landing-bordered">
        <div class="landing-features-inner">
            <div class="landing-features-head">
                <p class="landing-eyebrow"><?= e($landingField('features_eyebrow', 'LOW LATENCY')) ?></p>
                <h2 class="landing-h2"><?= e($landingField('features_title', 'Responsive where humans feel it.')) ?></h2>
            </div>
            <div class="landing-features-body">
                <p class="landing-lead"><?= e($landingField('features_closing', 'Latency is what people perceive; raw throughput is what machines measure. cms.gestalt is engineered for the former — every interaction answered without the user noticing the system.')) ?></p>
            </div>
        </div>
    </section>

    <section class="landing-features-grid">
        <div class="landing-features-grid-row">
            <?php foreach ($gridStats as $card): ?>
                <article class="landing-stat">
                    <h3 class="landing-card-title"><?= e((string) ($card['title'] ?? '')) ?></h3>
                    <p class="landing-card-text"><?= e((string) ($card['text'] ?? '')) ?></p>
                </article>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="landing-stack landing-bordered">
        <p class="landing-eyebrow"><?= e($landingField('stack_eyebrow', 'the stack')) ?></p>
        <div class="landing-table">
            <div class="landing-table-row landing-table-head">
                <span>component</span>
                <span>detail</span>
            </div>
            <?php foreach ($stackRows as $row): ?>
                <div class="landing-table-row">
                    <span class="landing-table-cell"><?= e((string) ($row['component'] ?? '')) ?></span>
                    <span class="landing-table-cell"><?= e((string) ($row['detail'] ?? '')) ?></span>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="landing-cta">
        <div class="landing-cta-inner">
            <div class="landing-cta-copy">
                <p class="landing-eyebrow"><?= e($landingField('cta_eyebrow', 'READY')) ?></p>
                <h2 class="landing-h2-s"><?= e($landingField('cta_title', 'Your content. Your design. Your standards.')) ?></h2>
                <p class="landing-lead"><?= e($landingField('cta_text', 'A system that serves the people behind it.')) ?></p>
            </div>
            <div class="landing-cta-actions">
                <?php $ctaPrimaryUrl = (string) $landingField('cta_btn_primary_url', '#'); ?>
                <?php if ($landingLiveUrl($ctaPrimaryUrl)): ?>
                <a class="landing-btn landing-btn-outline" href="<?= e($ctaPrimaryUrl) ?>"><?= e($landingField('cta_btn_primary_label', 'Read the docs')) ?></a>
                <?php endif; ?>
                <?php $ctaSecondaryUrl = (string) $landingField('cta_btn_secondary_url', '#'); ?>
                <?php if ($landingLiveUrl($ctaSecondaryUrl)): ?>
                <a class="landing-btn landing-btn-outline" href="<?= e($ctaSecondaryUrl) ?>"><?= e($landingField('cta_btn_secondary_label', 'View on GitHub')) ?></a>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <footer class="landing-footer">
        <div class="landing-footer-row">
            <span><?= e($landingField('footer_legal', 'cms.gestalt  ·  unreleased')) ?></span>
            <span class="landing-footer-links">
                <?php foreach ($footerLinks as $item): ?>
                    <a href="<?= e((string) ($item['url'] ?? '')) ?>"><?= e((string) ($item['label'] ?? '')) ?></a>
                <?php endforeach; ?>
            </span>
        </div>
    </footer>

</main>
</body>
</html>