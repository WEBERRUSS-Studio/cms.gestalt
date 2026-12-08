<?php
/**
 * Landing template — SOT: FigCraft "page.landing" (03 · Landing).
 * Messprotokoll: design/measurements/landing-page-2026-12-04.md
 *
 * Every string is a page field with the board text as design fallback;
 * every number in the markup lives in style.css (landing block).
 * Decorative, non-editable chrome: topology artwork (CSS background) and
 * the panel mockup component — both are pictures of the product, not content.
 */
/** @var \gestalt\Page $page Injected by the page renderer for page templates. */
$page = $page ?? new \gestalt\Page('', 'landing');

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
        ['component' => 'Intelligence', 'detail' => 'Human-led · Agent-assisted · MCP-ready'],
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

// Hard line breaks are board truth (characters carries \n) -> <br>.
$landingBr = static fn (string $text): string => nl2br(htmlspecialchars($text, ENT_QUOTES));
?>
<?php echo component('head', [], true) ?>
<main class="landing">

    <nav class="landing-nav" aria-label="Primary">
        <a class="landing-nav-brand" href="<?= url('') ?>"><?= htmlspecialchars($landingField('nav_brand', 'cms.gestalt'), ENT_QUOTES) ?></a>
        <div class="landing-nav-links">
            <?php foreach ($navItems as $item): ?>
                <a href="<?= htmlspecialchars($landingHref($item), ENT_QUOTES) ?>"><?= htmlspecialchars((string) ($item['label'] ?? ''), ENT_QUOTES) ?></a>
            <?php endforeach; ?>
        </div>
        <div class="landing-nav-actions">
            <a class="landing-btn landing-btn-primary" href="<?= htmlspecialchars($landingField('nav_cta_url', '#'), ENT_QUOTES) ?>"><?= htmlspecialchars($landingField('nav_cta_label', 'GitHub'), ENT_QUOTES) ?></a>
        </div>
    </nav>

    <section class="landing-hero">
        <div class="landing-hero-topology" aria-hidden="true"></div>
        <div class="landing-hero-copy">
            <p class="landing-eyebrow"><?= htmlspecialchars($landingField('hero_eyebrow', 'PHP 8.1 · FLAT-FILE · AGENT-READY'), ENT_QUOTES) ?></p>
            <h1 class="landing-h1"><?= $landingBr($landingField('hero_title', "Lean core.\nAgentic extension.")) ?></h1>
            <p class="landing-lead"><?= htmlspecialchars($landingField('hero_lead', 'cms.gestalt provides a stable, lightweight skeleton that handles the essentials of web orchestration. From this lean foundation, the system is designed to be shaped and scaled through agentic engineering—allowing you to build custom extensions that evolve with your specific needs.'), ENT_QUOTES) ?></p>
            <div class="landing-cta-row">
                <a class="landing-btn landing-btn-primary" href="<?= htmlspecialchars($landingField('hero_cta_primary_url', '#'), ENT_QUOTES) ?>"><?= htmlspecialchars($landingField('hero_cta_primary_label', 'Read the docs'), ENT_QUOTES) ?></a>
                <a class="landing-btn landing-btn-outline" href="<?= htmlspecialchars($landingField('hero_cta_secondary_url', '#'), ENT_QUOTES) ?>"><?= htmlspecialchars($landingField('hero_cta_secondary_label', 'View on GitHub'), ENT_QUOTES) ?></a>
            </div>
        </div>
    </section>

    <section class="landing-loop landing-bordered">
        <div class="landing-split">
            <div class="landing-split-head">
                <p class="landing-eyebrow"><?= htmlspecialchars($landingField('loop_eyebrow', 'The continuous loop'), ENT_QUOTES) ?></p>
                <h2 class="landing-h2"><?= $landingBr($landingField('loop_title', "Design to Code.\nCode to Design.")) ?></h2>
                <p class="landing-lead"><?= htmlspecialchars($landingField('loop_lead', 'Visual environments connect directly to technical implementation. Designs from MCP-enabled tools transform into structured code, while codebase refinements update design tokens. cms.gestalt ensures a consistent data flow, allowing for rapid iteration while maintaining visual fidelity.'), ENT_QUOTES) ?></p>
            </div>
            <div class="landing-split-main">
                <div class="landing-loop-grid">
                    <?php foreach ($loopCards as $card): ?>
                        <article class="landing-loop-card">
                            <h3 class="landing-card-title"><?= htmlspecialchars((string) ($card['title'] ?? ''), ENT_QUOTES) ?></h3>
                            <p class="landing-card-text"><?= htmlspecialchars((string) ($card['text'] ?? ''), ENT_QUOTES) ?></p>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </section>

    <section class="landing-client landing-bordered">
        <div class="landing-split">
            <div class="landing-split-head">
                <p class="landing-eyebrow"><?= htmlspecialchars($landingField('client_eyebrow', 'Client empowerment'), ENT_QUOTES) ?></p>
                <h2 class="landing-h2"><?= $landingBr($landingField('client_title', "Professional maintenance.\nMinimized friction.")) ?></h2>
                <p class="landing-lead"><?= htmlspecialchars($landingField('client_lead', 'A CMS is only as effective as the experience it provides to the content owner. cms.gestalt delivers a focused, decoupled interface that allows clients to manage their presence without technical overhead. Because content is stored as flat files, the system is headless by nature—easily accessible, portable, and independent of the render layer.'), ENT_QUOTES) ?></p>
            </div>
            <?php echo component('landing-panel-mockup', [], true) ?>
        </div>
        <div class="landing-benefits">
            <?php foreach ($benefits as $card): ?>
                <article class="landing-benefit">
                    <h3 class="landing-card-title"><?= htmlspecialchars((string) ($card['title'] ?? ''), ENT_QUOTES) ?></h3>
                    <p class="landing-card-text"><?= htmlspecialchars((string) ($card['text'] ?? ''), ENT_QUOTES) ?></p>
                </article>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="landing-core">
        <p class="landing-eyebrow"><?= htmlspecialchars($landingField('core_eyebrow', 'Core infrastructure'), ENT_QUOTES) ?></p>
        <h2 class="landing-h2" style="margin-bottom:0"><?= htmlspecialchars($landingField('core_title', 'Purpose-built stability.'), ENT_QUOTES) ?></h2>
        <div class="landing-core-copy">
            <p class="landing-lead"><?= htmlspecialchars($landingField('core_text', 'The system provides the essential web foundations to support any specific use case: a high-performance routing engine, role-based security, and a strict, type-safe PHP core.'), ENT_QUOTES) ?></p>
            <p class="landing-lead"><?= htmlspecialchars($landingField('core_note', 'No databases, no build steps, minimized overhead.'), ENT_QUOTES) ?></p>
        </div>
    </section>

    <section class="landing-features">
        <div class="landing-features-row">
            <?php foreach ($featureCards as $card): ?>
                <article class="landing-feature">
                    <h3 class="landing-card-title"><?= htmlspecialchars((string) ($card['title'] ?? ''), ENT_QUOTES) ?></h3>
                    <p class="landing-card-text"><?= htmlspecialchars((string) ($card['text'] ?? ''), ENT_QUOTES) ?></p>
                </article>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="landing-agentic landing-bordered">
        <div class="landing-agentic-copy">
            <p class="landing-eyebrow"><?= htmlspecialchars($landingField('agentic_eyebrow', 'Agentic orchestration'), ENT_QUOTES) ?></p>
            <h2 class="landing-h2" style="margin-bottom:0"><?= htmlspecialchars($landingField('agentic_title', 'Scale the workflow.'), ENT_QUOTES) ?></h2>
            <p class="landing-lead"><?= htmlspecialchars($landingField('agentic_p1', 'Agents serve as tools for augmentation. By providing a structured “knowledge layer”—comprising decisions, rules, and memory—cms.gestalt allows AI agents to operate within defined constraints.'), ENT_QUOTES) ?></p>
            <p class="landing-lead"><?= htmlspecialchars($landingField('agentic_p2', 'They act as skilled assistants, maintaining standards and handling repetition while the user maintains control. Next: Native MCP integration to enable direct interaction with any MCP-enabled design or development tool.'), ENT_QUOTES) ?></p>
            <div class="landing-cta-row">
                <a class="landing-btn landing-btn-outline" href="<?= htmlspecialchars($landingField('agentic_cta_url', '#'), ENT_QUOTES) ?>"><?= htmlspecialchars($landingField('agentic_cta_label', 'Read the knowledge layer'), ENT_QUOTES) ?></a>
            </div>
        </div>
    </section>

    <section class="landing-ext landing-bordered">
        <div class="landing-ext-inner">
            <div class="landing-ext-head">
                <p class="landing-eyebrow"><?= htmlspecialchars($landingField('ext_eyebrow', 'Modularity'), ENT_QUOTES) ?></p>
                <h2 class="landing-h2"><?= htmlspecialchars($landingField('ext_title', 'Built to be extended.'), ENT_QUOTES) ?></h2>
            </div>
            <div class="landing-ext-body">
                <p class="landing-lead"><?= htmlspecialchars($landingField('ext_text', 'The architecture is designed for growth. Whether covering essential use cases or building a complex custom platform, the system adapts.'), ENT_QUOTES) ?></p>
            </div>
        </div>
    </section>

    <section class="landing-stack landing-bordered">
        <p class="landing-eyebrow"><?= htmlspecialchars($landingField('stack_eyebrow', 'The stack'), ENT_QUOTES) ?></p>
        <div class="landing-table">
            <div class="landing-table-row landing-table-head">
                <span>Component</span>
                <span>Detail</span>
            </div>
            <?php $lastKey = array_key_last($stackRows); ?>
            <?php foreach ($stackRows as $rowKey => $row): ?>
                <div class="landing-table-row<?= $rowKey === $lastKey ? ' landing-table-row-last' : '' ?>">
                    <span class="landing-table-cell"><?= htmlspecialchars((string) ($row['component'] ?? ''), ENT_QUOTES) ?></span>
                    <span class="landing-table-cell"><?= htmlspecialchars((string) ($row['detail'] ?? ''), ENT_QUOTES) ?></span>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="landing-cta">
        <div class="landing-cta-inner">
            <div class="landing-cta-copy">
                <p class="landing-eyebrow"><?= htmlspecialchars($landingField('cta_eyebrow', 'Ready'), ENT_QUOTES) ?></p>
                <h2 class="landing-h2-s"><?= htmlspecialchars($landingField('cta_title', 'Control the process.'), ENT_QUOTES) ?></h2>
                <p class="landing-lead"><?= htmlspecialchars($landingField('cta_text', 'From the first design token to the final client hand-off.'), ENT_QUOTES) ?></p>
            </div>
            <div class="landing-cta-actions">
                <a class="landing-btn landing-btn-outline" href="<?= htmlspecialchars($landingField('cta_btn_primary_url', '#'), ENT_QUOTES) ?>"><?= htmlspecialchars($landingField('cta_btn_primary_label', 'Read the docs'), ENT_QUOTES) ?></a>
                <a class="landing-btn landing-btn-outline" href="<?= htmlspecialchars($landingField('cta_btn_secondary_url', '#'), ENT_QUOTES) ?>"><?= htmlspecialchars($landingField('cta_btn_secondary_label', 'View on GitHub'), ENT_QUOTES) ?></a>
            </div>
        </div>
    </section>

    <footer class="landing-footer">
        <div class="landing-footer-row">
            <span><?= htmlspecialchars($landingField('footer_legal', 'cms.gestalt  ·  unreleased'), ENT_QUOTES) ?></span>
            <span class="landing-footer-links">
                <?php foreach ($footerLinks as $item): ?>
                    <a href="<?= htmlspecialchars($landingHref($item), ENT_QUOTES) ?>"><?= htmlspecialchars((string) ($item['label'] ?? ''), ENT_QUOTES) ?></a>
                <?php endforeach; ?>
            </span>
        </div>
    </footer>

</main>
</body>
</html>
