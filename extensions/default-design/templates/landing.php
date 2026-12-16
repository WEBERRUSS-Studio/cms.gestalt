<?php
/**
 * Render scope contract (DES-06): the doors hand this file these variables;
 * `extensions/` is a phpstan-analysed path, so this @var block is the scope the
 * static gate reads — the declaration, not a guard.
 * @var \gestalt\Page $page
 */
/**
 * Landing template — SOT: FigCraft "page.landing" (03 · Landing).
 * Messprotokoll: removed with design/ on 2026-12-11; values stand in style.css.
 *
 * Every string is a page field with the board text as design fallback;
 * every number in the markup lives in style.css (landing block).
 * Decorative, non-editable chrome: the panel mockup component — a picture
 * of the product, not content. (The topology artwork was removed 2026-12-11.)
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
$landingHref = static function (array $item): string {
    $url = (string) ($item['url'] ?? '');
    return $url !== '' ? $url : '#';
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

$navItems = $landingItems('nav_items');
if ($navItems === []) {
    $navItems = [
        ['label' => 'Panel', 'url' => ''],
        ['label' => 'Files', 'url' => ''],
        ['label' => 'Agents', 'url' => ''],
        ['label' => 'Stack', 'url' => ''],
        ['label' => 'Docs', 'url' => ''],
        ['label' => 'Donate', 'url' => ''],
    ];
}
$navItems = array_values(
    array_filter($navItems, static fn(array $item): bool => $landingLiveUrl($item['url'] ?? '')),
);
$loopCards = $landingItems('loop_cards');
if ($loopCards === []) {
    $loopCards = [
        ['title' => 'Design → Code', 'text' => 'Visual intent translated into structured Markdown and YAML.'],
        ['title' => 'Code → Design', 'text' => 'Schema changes reflected back to the design environment.'],
        ['title' => 'Human → Agent', 'text' => 'The human defines the standards; the agents execute the orchestration.'],
    ];
}
$benefits = $landingItems('client_benefits');
if ($benefits === []) {
    $benefits = [
        ['title' => 'Headless Flexibility', 'text' => 'Content is decoupled, enabling it to be served to any frontend.'],
        ['title' => 'Custom-Tailored Panels', 'text' => 'Blueprints ensure clients see only the fields required for their specific role.'],
        ['title' => 'Intuitive Editing', 'text' => 'A vanilla JS interface designed for speed and clarity.'],
    ];
}
$featureCards = $landingItems('feature_cards');
if ($featureCards === []) {
    $featureCards = [
        ['title' => 'Secure core', 'text' => 'Argon2id hashing, CSRF protection, and strict request sanitization'],
        ['title' => 'Structured content', 'text' => 'Markdown and YAML as the single source of truth'],
        ['title' => 'Real-time rendering', 'text' => 'Zero-build architecture. Edits are live immediately.'],
        ['title' => 'Predictable routing', 'text' => 'Direct mapping from URL to file. No complex rewrite rules.'],
    ];
}
$stackRows = $landingItems('stack_rows');
if ($stackRows === []) {
    $stackRows = [
        ['component' => 'Engine', 'detail' => 'PHP 8.1+ · Strict Types · PSR-12'],
        ['component' => 'Intelligence', 'detail' => 'Human-led · Agent-assisted · Editorial MCP interface'],
        ['component' => 'Workflow', 'detail' => 'Design-to-Code ↔ Code-to-Design'],
        ['component' => 'Maintenance', 'detail' => 'Client-ready Panel · Headless by Nature'],
        ['component' => 'Storage', 'detail' => 'Flat Files · Markdown · YAML Blueprints'],
        ['component' => 'Interface', 'detail' => 'Vanilla JS SPA · REST API · Session & Token Auth'],
    ];
}
$footerLinks = $landingItems('footer_links');
if ($footerLinks === []) {
    $footerLinks = [
        ['label' => 'Documentation', 'url' => ''],
        ['label' => 'Extensions', 'url' => ''],
        ['label' => 'Changelog', 'url' => ''],
        ['label' => 'License', 'url' => ''],
    ];
}
$footerLinks = array_values(
    array_filter($footerLinks, static fn(array $item): bool => $landingLiveUrl($item['url'] ?? '')),
);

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
                <a href="<?= e($landingHref($item)) ?>"><?= e((string) ($item['label'] ?? '')) ?></a>
            <?php endforeach; ?>
        </div>
        <div class="landing-nav-actions">
            <?php $navCtaUrl = (string) $landingField('nav_cta_url', '#'); ?>
            <?php if ($landingLiveUrl($navCtaUrl)): ?>
            <a class="landing-btn landing-btn-primary" href="<?= e($navCtaUrl) ?>"><?= e($landingField('nav_cta_label', 'GitHub')) ?></a>
            <?php endif; ?>
        </div>
    </nav>

    <?php // DES-13: the skip link's target — the first content section after
    // the nav, so activating the link moves the focus start past the nav. ?>
    <section class="landing-hero" id="main-content">
        <div class="landing-hero-copy">
            <p class="landing-eyebrow"><?= e($landingField('hero_eyebrow', 'PHP 8.1 · FLAT-FILE · AGENT-READY')) ?></p>
            <h1 class="landing-h1"><?= $landingBr($landingField('hero_title', "Lean core.\nAgentic extension.")) ?></h1>
            <p class="landing-lead"><?= e($landingField('hero_lead', 'cms.gestalt provides a stable, lightweight skeleton that handles the essentials of web orchestration. From this lean foundation, the system is designed to be shaped and scaled through agentic engineering—allowing you to build custom extensions that evolve with your specific needs.')) ?></p>
            <div class="landing-cta-row">
                <?php $heroPrimaryUrl = (string) $landingField('hero_cta_primary_url', '#'); ?>
                <?php if ($landingLiveUrl($heroPrimaryUrl)): ?>
                <a class="landing-btn landing-btn-primary" href="<?= e($heroPrimaryUrl) ?>"><?= e($landingField('hero_cta_primary_label', 'Read the docs')) ?></a>
                <?php endif; ?>
                <?php $heroSecondaryUrl = (string) $landingField('hero_cta_secondary_url', '#'); ?>
                <?php if ($landingLiveUrl($heroSecondaryUrl)): ?>
                <a class="landing-btn landing-btn-outline" href="<?= e($heroSecondaryUrl) ?>"><?= e($landingField('hero_cta_secondary_label', 'View on GitHub')) ?></a>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <section class="landing-loop landing-bordered">
        <div class="landing-split">
            <div class="landing-split-head">
                <p class="landing-eyebrow"><?= e($landingField('loop_eyebrow', 'The continuous loop')) ?></p>
                <h2 class="landing-h2"><?= $landingBr($landingField('loop_title', "Design to Code.\nCode to Design.")) ?></h2>
                <p class="landing-lead"><?= e($landingField('loop_lead', 'Visual environments connect directly to technical implementation. Designs from MCP-enabled tools transform into structured code, while codebase refinements update design tokens. cms.gestalt ensures a consistent data flow, allowing for rapid iteration while maintaining visual fidelity.')) ?></p>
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

    <section class="landing-client landing-bordered">
        <div class="landing-split">
            <div class="landing-split-head">
                <p class="landing-eyebrow"><?= e($landingField('client_eyebrow', 'Client empowerment')) ?></p>
                <h2 class="landing-h2"><?= $landingBr($landingField('client_title', "Professional maintenance.\nMinimized friction.")) ?></h2>
                <p class="landing-lead"><?= e($landingField('client_lead', 'A CMS is only as effective as the experience it provides to the content owner. cms.gestalt delivers a focused, decoupled interface that allows clients to manage their presence without technical overhead. Because content is stored as flat files, the system is headless by nature—easily accessible, portable, and independent of the render layer.')) ?></p>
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

    <section class="landing-core">
        <p class="landing-eyebrow"><?= e($landingField('core_eyebrow', 'Core infrastructure')) ?></p>
        <h2 class="landing-h2" style="margin-bottom:0"><?= e($landingField('core_title', 'Purpose-built stability.')) ?></h2>
        <div class="landing-core-copy">
            <p class="landing-lead"><?= e($landingField('core_text', 'The system provides the essential web foundations to support any specific use case: a high-performance routing engine, role-based security, and a strict, type-safe PHP core.')) ?></p>
            <p class="landing-lead"><?= e($landingField('core_note', 'No databases, no build steps, minimized overhead.')) ?></p>
        </div>
    </section>

    <section class="landing-features">
        <div class="landing-features-row">
            <?php foreach ($featureCards as $card): ?>
                <article class="landing-feature">
                    <h3 class="landing-card-title"><?= e((string) ($card['title'] ?? '')) ?></h3>
                    <p class="landing-card-text"><?= e((string) ($card['text'] ?? '')) ?></p>
                </article>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="landing-agentic landing-bordered">
        <div class="landing-agentic-copy">
            <p class="landing-eyebrow"><?= e($landingField('agentic_eyebrow', 'Agentic orchestration')) ?></p>
            <h2 class="landing-h2" style="margin-bottom:0"><?= e($landingField('agentic_title', 'Scale the workflow.')) ?></h2>
            <p class="landing-lead"><?= e($landingField('agentic_p1', 'Agents serve as tools for augmentation. By providing a structured “knowledge layer”—comprising decisions, rules, and memory—cms.gestalt allows AI agents to operate within defined constraints.')) ?></p>
            <p class="landing-lead"><?= e($landingField('agentic_p2', 'They act as skilled assistants, maintaining standards and handling repetition while the user maintains control. The editorial MCP interface ships: an agent reads the corpus, runs analysis reports and drafts revisions under its own bound identity — publishing stays a human act in the panel.')) ?></p>
            <div class="landing-cta-row">
                <?php $agenticCtaUrl = (string) $landingField('agentic_cta_url', '#'); ?>
                <?php if ($landingLiveUrl($agenticCtaUrl)): ?>
                <a class="landing-btn landing-btn-outline" href="<?= e($agenticCtaUrl) ?>"><?= e($landingField('agentic_cta_label', 'Read the knowledge layer')) ?></a>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <section class="landing-ext landing-bordered">
        <div class="landing-ext-inner">
            <div class="landing-ext-head">
                <p class="landing-eyebrow"><?= e($landingField('ext_eyebrow', 'Modularity')) ?></p>
                <h2 class="landing-h2"><?= e($landingField('ext_title', 'Built to be extended.')) ?></h2>
            </div>
            <div class="landing-ext-body">
                <p class="landing-lead"><?= e($landingField('ext_text', 'The architecture is designed for growth. Whether covering essential use cases or building a complex custom platform, the system adapts.')) ?></p>
            </div>
        </div>
    </section>

    <section class="landing-stack landing-bordered">
        <p class="landing-eyebrow"><?= e($landingField('stack_eyebrow', 'The stack')) ?></p>
        <div class="landing-table">
            <div class="landing-table-row landing-table-head">
                <span>Component</span>
                <span>Detail</span>
            </div>
            <?php $lastKey = array_key_last($stackRows); ?>
            <?php foreach ($stackRows as $rowKey => $row): ?>
                <div class="landing-table-row<?= $rowKey === $lastKey ? ' landing-table-row-last' : '' ?>">
                    <span class="landing-table-cell"><?= e((string) ($row['component'] ?? '')) ?></span>
                    <span class="landing-table-cell"><?= e((string) ($row['detail'] ?? '')) ?></span>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="landing-cta">
        <div class="landing-cta-inner">
            <div class="landing-cta-copy">
                <p class="landing-eyebrow"><?= e($landingField('cta_eyebrow', 'Ready')) ?></p>
                <h2 class="landing-h2-s"><?= e($landingField('cta_title', 'Control the process.')) ?></h2>
                <p class="landing-lead"><?= e($landingField('cta_text', 'From the first design token to the final client hand-off.')) ?></p>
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
                    <a href="<?= e($landingHref($item)) ?>"><?= e((string) ($item['label'] ?? '')) ?></a>
                <?php endforeach; ?>
            </span>
        </div>
    </footer>

</main>
</body>
</html>
