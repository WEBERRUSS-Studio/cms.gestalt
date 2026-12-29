<?php
/**
 * Decorative panel mockup from the landing board (mod.landing-client ›
 * panel-window). It is a PICTURE of the admin panel, not editable content:
 * every number and label is a measured board value (measurement record:
 * ops repo design/measurements/landing-page-2026-12-25.md). Board-hidden
 * chrome stays hidden here too (status badge, revisions note, drop-zone
 * icon+copy) — the picture shows what the board shows. No $data by design.
 */
?>
<div class="landing-mock" aria-hidden="true">
    <div class="landing-mock-bar">
        <span class="landing-mock-brand">gestalt</span>
        <span class="landing-btn landing-btn-primary">Save</span>
    </div>
    <div class="landing-mock-body">
        <div class="landing-mock-sidebar">
            <nav class="landing-mock-nav">
                <span class="is-active">
                    <svg viewBox="0 0 24 24"><path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"/><path d="M14 2v4a2 2 0 0 0 2 2h4"/><path d="M10 9H8"/><path d="M16 13H8"/><path d="M16 17H8"/></svg>
                    Pages
                </span>
                <span>
                    <svg viewBox="0 0 24 24"><path d="M12 2 2 7l10 5 10-5Z"/><path d="m2 17 10 5 10-5"/><path d="m2 12 10 5 10-5"/></svg>
                    Collections
                </span>
                <span>
                    <svg viewBox="0 0 24 24"><path d="M20 20a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-7.9a2 2 0 0 1-1.69-.9L9.6 3.9A2 2 0 0 0 7.93 3H4a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2Z"/></svg>
                    Files
                </span>
                <span>
                    <svg viewBox="0 0 24 24"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                    Users
                </span>
            </nav>
        </div>
        <div class="landing-mock-fields">
            <div>
                <div class="landing-mock-label">Title</div>
                <div class="landing-mock-control">Intervals — Notes on Space</div>
            </div>
            <div>
                <div class="landing-mock-label">Text</div>
                <div class="landing-mock-control landing-mock-control-subtle landing-mock-textarea">
                    Text
                    <div class="landing-mock-skeleton"></div>
                    <div class="landing-mock-skeleton landing-mock-skeleton-short"></div>
                </div>
            </div>
            <div class="landing-mock-image">
                <div class="landing-mock-label">Image</div>
                <div class="landing-mock-drop"></div>
            </div>
            <div>
                <div class="landing-mock-control landing-mock-control-subtle landing-mock-quote">
                    Quote
                    <div class="landing-mock-skeleton"></div>
                </div>
            </div>
        </div>
    </div>
</div>