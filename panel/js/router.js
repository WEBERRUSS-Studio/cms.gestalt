/**
 * Router - Client-side hash-based routing for the admin panel SPA.
 * Supports exact routes ('#/pages') and named-parameter patterns ('#/pages/:slug').
 */

class Router {
    constructor() {
        this.routes = [];
        this.currentPath = null;

        window.addEventListener('hashchange', () => this.handleRoute());
    }

    /**
     * Register a route.
     *
     * @param {string}   pattern  Hash path, e.g. '#/pages' or '#/pages/:slug'
     * @param {Function} handler  Called with a params object, e.g. { slug: 'about' }
     */
    register(pattern, handler) {
        // Convert ':param' segments to named capture groups
        const regexStr = '^' + pattern.replace(/:([a-zA-Z_]+)/g, '(?<$1>[^/]+)') + '$';
        this.routes.push({ pattern, regex: new RegExp(regexStr), handler });
    }

    navigate(path) {
        window.location.hash = path;
    }

    getCurrentPath() {
        return window.location.hash || '#/';
    }

    async handleRoute() {
        const path = this.getCurrentPath();

        if (path === this.currentPath) {
            return;
        }

        this.currentPath = path;

        for (const route of this.routes) {
            const match = path.match(route.regex);
            if (match) {
                try {
                    await route.handler(match.groups || {});
                    // Move focus to content area for keyboard/screen-reader users
                    const contentArea = document.getElementById('content-area');
                    if (contentArea && document.activeElement?.tagName !== 'INPUT' && document.activeElement?.tagName !== 'TEXTAREA') {
                        contentArea.focus();
                    }
                } catch (err) {
                    console.error('Route error [' + route.pattern + ']:', err);
                }
                return;
            }
        }
    }

    start() {
        this.handleRoute();
    }

    /** Re-run the current route handler (used after locale switch). */
    refresh() {
        // Reset currentPath so handleRoute() will re-fire
        this.currentPath = null;
        return this.handleRoute();
    }
}

const router = new Router();
