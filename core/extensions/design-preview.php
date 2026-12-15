<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - design preview (DES-07, Decision 0067 D3)
 *
 * One request's state: "render this request through that design package,
 * even though it is inactive". The state is per-request by construction —
 * the web answers one request per PHP process, and the export gives every
 * route its own — so a static here is the honest shape; nothing about the
 * installation changes. The token is the whole story (Preview::designToken
 * signs slug + expiry); this class verifies it against the installed tree
 * and answers the two resolution doors, template and component.
 *
 * Precedence stays R1's sentence with the preview inserted at the design
 * slot, never above the site layer:
 *
 *     site/ override → PREVIEWED package → active design extensions
 *
 * The guards the row names as non-negotiable, and where each lives:
 *  - signature + TTL — Preview's door, plus the installed-design check here;
 *  - noindex — Router::dispatch stamps X-Robots-Tag on the preview response;
 *  - cache bypass — the router's page branch answers the preview around the
 *    page cache (no-store floor, no validator — QUALITY-76 / Decision 0088;
 *    the app-level store bypass it replaces died with renderCached());
 *  - absent from the export — cli/render-route.php refuses a query-carrying
 *    route, so a preview parameter never reaches a frozen page.
 *
 * The preview never activates anything: the settings store is not touched
 * (R4 in the preview direction), and the package stays inactive to every
 * other request and to every other door.
 */
class DesignPreview
{
    /** The previewed slug for this request, or null when no preview answers. */
    private static ?string $slug = null;

    /**
     * Open (or close) the preview for this request from the raw parameter.
     *
     * A bad token, an uninstalled slug, or a package without a design
     * surface all answer the same way: no preview, no log-of-death, the
     * live chain renders. Refusal is silence because the parameter is a
     * public URL an outsider may try — the signature is the door.
     */
    public static function begin(?string $token): void
    {
        self::$slug = null;

        $slug = Preview::validateDesignToken($token);
        if ($slug === null) {
            return;
        }

        $extension = ExtensionManager::instance()->get($slug);
        if ($extension === null) {
            return; // a signature over a slug this install does not have
        }
        if ($extension->templatesDir() === '' && $extension->componentsDir() === '') {
            return; // 0066's category, at the resolution level: design surfaces only
        }

        self::$slug = $slug;
    }

    public static function end(): void
    {
        self::$slug = null;
    }

    public static function active(): bool
    {
        return self::$slug !== null;
    }

    public static function slug(): ?string
    {
        return self::$slug;
    }

    /**
     * The previewed package's answer to a template name, or null.
     *
     * The name gate is the audit-2026-11-28 rule, re-derived here as the
     * wiring's lookup re-derives it there — a door never inherits a
     * neighbor's hygiene (C23).
     */
    public static function templateFile(string $name): ?string
    {
        $dir = self::declaredDir('templates');
        if ($dir === null || $name === '' || !preg_match('/^[a-zA-Z0-9._-]+$/', $name) || strpos($name, '..') !== false) {
            return null;
        }

        $candidate = $dir . '/' . $name . '.php';

        return is_file($candidate) ? (realpath($candidate) ?: null) : null;
    }

    /** The previewed package's declared components dir, or '' for none. */
    public static function componentsDir(): string
    {
        return self::declaredDir('components') ?? '';
    }

    /**
     * The package's declared presentation dir, containment re-derived by
     * the accessor's own rule (templatesDir/componentsDir answer '' when
     * the manifest lies or the directory escapes the package).
     */
    private static function declaredDir(string $key): ?string
    {
        if (self::$slug === null) {
            return null;
        }

        $extension = ExtensionManager::instance()->get(self::$slug);
        if ($extension === null) {
            return null;
        }

        $dir = $key === 'templates' ? $extension->templatesDir() : $extension->componentsDir();

        return $dir === '' ? null : $dir;
    }
}
