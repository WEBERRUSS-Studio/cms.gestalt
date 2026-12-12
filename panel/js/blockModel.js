/**
 * The block model module (GODFILE-15, issue #103).
 *
 * The block model moved verbatim out of blockEditor.js (region 354-594):
 * genBlockId, makeBlock, decodeHtmlEntities, safeUrl, safeMarkdown,
 * blocksToMarkdown, blocksToHtml — the pure model and the serialization the
 * page editor, the blueprint form generation, the live preview and the
 * validation call. The row's named follow-up: "the block model + rendering +
 * the edit form".
 *
 * Free variables measured: escapeHtml (safeMarkdown, blocksToHtml) and i18n
 * (blocksToHtml's video hint) — the only two deps, assigned at init. * The borrowed-deps pattern is blockEditor.js's own (its lines 43-44): the
 * deps are module-level lets, assigned once from initBlockEditor's ctx at
 * init; every function resolves them at call time. Bodies verbatim out of
 * blockEditor.js (GODFILE-15, issue #103) — the only mechanical exception is
 * the documented dep-name rewrite inside blockRender.js.
 */

let escapeHtml, i18n;

export function initBlockModel(deps) {
	({ escapeHtml, i18n } = deps);
}

export function genBlockId() {
	return "b" + Math.random().toString(36).slice(2, 9);
}

export function makeBlock(type) {
	const base = { id: genBlockId(), type };
	if (type === "text") return { ...base, content: "" };
	if (type === "heading") return { ...base, level: 2, text: "" };
	if (type === "image") return { ...base, src: "", alt: "", caption: "" };
	if (type === "quote") return { ...base, text: "", cite: "" };
	if (type === "divider") return { ...base };
	if (type === "code") return { ...base, language: "", content: "" };
	if (type === "callout") return { ...base, variant: "info", text: "" };
	if (type === "video") return { ...base, url: "", caption: "" };
	return { ...base, content: "" };
}

/**
 * Decode the entities escapeHtml added (mirrors htmlspecialchars_decode
 * in Str::markdown's link/image callbacks).
 */
export function decodeHtmlEntities(str) {
	return String(str ?? "")
		.replace(/&amp;/g, "&")
		.replace(/&lt;/g, "<")
		.replace(/&gt;/g, ">")
		.replace(/&quot;/g, '"')
		.replace(/&#39;/g, "'");
}

/**
 * Validate a URL for href/src use. Scheme-bearing URLs are only allowed
 * for http/https/mailto (the same policy Str::markdown applies to its
 * links and images, plus the video/image blocks which used a bare
 * escapeHtml — a `javascript:` URL would have passed through).
 * Protocol-relative and relative paths carry no scheme and are allowed.
 * @param {string} url
 * @returns {string} the URL if safe, else ""
 */
export function safeUrl(url) {
	const u = String(url ?? "").trim();
	if (!u) return "";
	// Decide the scheme on the control-char-stripped form: URL parsers
	// delete tab/newline before parsing, so "java\tscript:" would
	// otherwise slip through (same C16 reasoning as Str::markdown).
	const norm = u.replace(/[\x00-\x1F\x7F]/g, "");
	const scheme = norm.match(/^([a-z][a-z0-9+.-]*):/i);
	if (scheme) {
		const s = scheme[1].toLowerCase();
		if (s === "http" || s === "https" || s === "mailto") return u;
		return "";
	}
	return u;
}

/**
 * Render the Markdown subset the site renderer supports (Str::markdown)
 * — headings, hr, paragraphs, unordered lists, bold/italic/strike/code,
 * images and links — with raw HTML always escaped. The panel preview
 * must show the same safe story as the live site, not raw markup.
 * @param {string} text
 * @returns {string} HTML
 */
export function safeMarkdown(text) {
	const t = escapeHtml(String(text ?? ""));
	const lines = t.split(/\r?\n/);
	const out = [];
	let para = [];
	let list = [];
	const flushPara = () => {
		if (para.length) out.push(`<p>${para.join(" ")}</p>`);
		para = [];
	};
	const flushList = () => {
		if (list.length) out.push(`<ul>${list.join("")}</ul>`);
		list = [];
	};
	const inline = (s) => {
		s = s.replace(/\*\*(.+?)\*\*/g, "<strong>$1</strong>");
		s = s.replace(/__(.+?)__/g, "<strong>$1</strong>");
		s = s.replace(/\*(.+?)\*/g, "<em>$1</em>");
		s = s.replace(/_(.+?)_/g, "<em>$1</em>");
		s = s.replace(/~~(.+?)~~/g, "<del>$1</del>");
		s = s.replace(/`(.+?)`/g, "<code>$1</code>");
		// Images before links so ![alt](src) is not parsed as a link
		s = s.replace(/!\[(.+?)\]\((.+?)\)/g, (_m, alt, src) => {
			const raw = decodeHtmlEntities(src);
			const safe = safeUrl(raw);
			if (!safe) return escapeHtml(decodeHtmlEntities(alt));
			return `<img src="${escapeHtml(safe)}" alt="${escapeHtml(decodeHtmlEntities(alt))}">`;
		});
		s = s.replace(/\[(.+?)\]\((.+?)\)/g, (_m, label, href) => {
			const raw = decodeHtmlEntities(href);
			const safe = safeUrl(raw);
			if (!safe) return escapeHtml(decodeHtmlEntities(label));
			return `<a href="${escapeHtml(safe)}">${escapeHtml(decodeHtmlEntities(label))}</a>`;
		});
		return s;
	};
	for (const rawLine of lines) {
		const line = rawLine.trim();
		if (line === "") {
			flushPara();
			flushList();
			continue;
		}
		const heading = line.match(/^(#{1,6})\s+(.*)$/);
		if (heading) {
			flushPara();
			flushList();
			out.push(`<h${heading[1].length}>${inline(heading[2])}</h${heading[1].length}>`);
			continue;
		}
		if (/^(---|\*\*\*|___)$/.test(line)) {
			flushPara();
			flushList();
			out.push("<hr>");
			continue;
		}
		const item = line.match(/^-\s+(.*)$/);
		if (item) {
			flushPara();
			list.push(`<li>${inline(item[1])}</li>`);
			continue;
		}
		flushList();
		para.push(inline(line));
	}
	flushPara();
	flushList();
	return out.join("\n");
}

export function blocksToMarkdown(blocks) {
	return blocks
		.map((b) => {
			if (b.type === "text") return b.content || "";
			if (b.type === "heading")
				return "#".repeat(b.level || 2) + " " + (b.text || "");
			if (b.type === "image") {
				const md = b.src ? `![${b.alt || ""}](${b.src})` : "";
				return b.caption ? md + "\n*" + b.caption + "*" : md;
			}
			if (b.type === "quote") {
				const lines = (b.text || "")
					.split("\n")
					.map((l) => "> " + l)
					.join("\n");
				return b.cite ? lines + "\n>\n> — " + b.cite : lines;
			}
			if (b.type === "divider") return "---";
			if (b.type === "code")
				return "```" + (b.language || "") + "\n" + (b.content || "") + "\n```";
			if (b.type === "callout")
				return (
					"> **" + (b.variant || "Info").toUpperCase() + "**: " + (b.text || "")
				);
			if (b.type === "video") return b.url ? `[Video](${b.url})` : "";
			return b.content || "";
		})
		.filter(Boolean)
		.join("\n\n");
}

export function blocksToHtml(blocks) {
	const parse = (t) => safeMarkdown(t);
	const CALLOUT_ICONS = { info: "ℹ", warning: "⚠", tip: "💡" };
	return blocks
		.map((b) => {
			if (b.type === "text") {
				return `<div class="block-text">${parse(b.content || "")}</div>`;
			}
			if (b.type === "heading") {
				const lvl = Math.max(2, Math.min(6, b.level || 2));
				return `<h${lvl}>${escapeHtml(b.text || "")}</h${lvl}>`;
			}
			if (b.type === "image") {
				const safeSrc = safeUrl(b.src);
				if (!safeSrc) return "";
				const fig = `<img src="${escapeHtml(safeSrc)}" alt="${escapeHtml(b.alt || "")}">`;
				const cap = b.caption
					? `<figcaption>${escapeHtml(b.caption)}</figcaption>`
					: "";
				return `<figure class="block-image">${fig}${cap}</figure>`;
			}
			if (b.type === "quote") {
				const cite = b.cite ? `<cite>— ${escapeHtml(b.cite)}</cite>` : "";
				return `<blockquote class="block-quote"><p>${escapeHtml(b.text || "")}</p>${cite}</blockquote>`;
			}
			if (b.type === "divider") {
				return '<hr class="block-divider">';
			}
			if (b.type === "code") {
				const lang = escapeHtml(b.language || "");
				const cls = lang ? ` class="language-${lang}"` : "";
				const langCap = lang
					? `<figcaption class="block-code-lang">${lang}</figcaption>`
					: "";
				return `<figure class="block-code">${langCap}<pre><code${cls}>${escapeHtml(b.content || "")}</code></pre></figure>`;
			}
			if (b.type === "callout") {
				const v = escapeHtml(b.variant || "info");
				const ico = CALLOUT_ICONS[b.variant] || "ℹ";
				return `<div class="block-callout block-callout--${v}">
                    <span class="block-callout-icon">${ico}</span>
                    <div class="block-callout-text">${parse(b.text || "")}</div>
                </div>`;
			}
			if (b.type === "video") {
				const safeVideoUrl = safeUrl(b.url);
				if (!safeVideoUrl) return "";
				const ytM = safeVideoUrl.match(
					/(?:youtube\.com\/watch\?v=|youtu\.be\/)([a-zA-Z0-9_-]{11})/,
				);
				const vimeoM = safeVideoUrl.match(/vimeo\.com\/(\d+)/);
				const cap = b.caption
					? `<figcaption>${escapeHtml(b.caption)}</figcaption>`
					: "";
				// No iframes in the editor preview: the panel CSP has no frame-src
				// (default-src 'self'), so embeds render as blank boxes. Show a
				// placeholder instead — the real embed happens on the live site.
				const providerBox = (provider, vid) => `
                    <figure class="block-video"><div class="block-video-wrapper block-video-placeholder">
                        <span class="block-video-play">▶</span>
                        <span class="block-video-provider">${provider}</span>
                        <span class="block-video-vid">${escapeHtml(vid)}</span>
                        <span class="block-video-hint">${escapeHtml(i18n.t("block.video_embed_hint"))}</span>
                    </div>${cap}</figure>`;
				if (ytM) {
					return providerBox("YouTube", ytM[1]);
				}
				if (vimeoM) {
					return providerBox("Vimeo", vimeoM[1]);
				}
				return `<figure class="block-video"><a href="${escapeHtml(safeVideoUrl)}" class="block-video-link" target="_blank" rel="noopener">▶ ${escapeHtml(safeVideoUrl)}</a>${cap}</figure>`;
			}
			return "";
		})
		.filter(Boolean)
		.join("\n");
}
