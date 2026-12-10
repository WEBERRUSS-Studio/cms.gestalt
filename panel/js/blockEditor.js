/**
 * The block editor subsystem (QUALITY-05 wave 3).
 *
 * Moved verbatim out of the app.js IIFE (regions 1587-2304 + 2784-3476) on
 * 2026-12-09: the block model and rendering, the unified block actions, the
 * drag & drop, the bubble menu, the slash command and the inline block
 * helpers — the row's "block/structure editing subsystem" megazone.
 *
 * Seam decisions (measured before the move):
 * - The state map (_blockEditors) and the core helpers (_makeBlockState,
 *   _renderBlockList, _collectFromDom, _syncBlocks) are SHARED with five
 *   app.js zones that stay (the page editor, the live preview, the
 *   autosave, the client-side validation, the revision history — ~20 call
 *   sites). The module owns them and exports the core API; app.js keeps
 *   IIFE-scope aliases assigned at init, so those call sites keep working
 *   verbatim — same object reference, same semantics.
 * - ctx carries what the zone borrows from app.js: store, i18n, icon,
 *   escapeHtml, showConfirm + the two schedulers that live in
 *   zones that stay (scheduleAutosave, schedulePreviewUpdate) plus
 *   openFilePickerModal. api and registerAction stay bare window globals
 *   (api.js sets window.api; app.js sets window.registerAction) — resolved
 *   at call time exactly as in app.js. (The first draft of this ctx carried
 *   `toast` — a scan false positive: the panel's toast helper is showToast()
 *   and the zone never called a bare toast; the shorthand read an undefined
 *   identifier and killed initRoutes at the first panel load — measured
 *   2026-12-09.)
 * - The four internal-only window handlers (initEntryBlockField,
 *   insertMarkdownBlock, autoGrow, handleSlashCommand) became module-local
 *   consts: measured, their only callers sit inside the zone, so the bare
 *   calls resolve lexically and the tripwire entries leave with them.
 * - _scheduleAutosave/_schedulePreviewUpdate calls read the ctx names —
 *   the only textual change beyond the four above.
 *
 * Characterized by tests/panelBlockEditor.test.js (reads the module, not
 * app.js — the row's DoD) and by the retargeted panelBlockPickerModal
 * spec.
 */

import { initBlockPicker } from "./blockPicker.js";
import { initBlockMenu } from "./blockMenu.js";
import { initBlockDragDrop } from "./blockDragDrop.js";

let store, i18n, icon, escapeHtml, showConfirm;
let scheduleAutosave, schedulePreviewUpdate, openFilePickerModal;

/**
 * Init the subsystem with app.js's borrowed dependencies. Runs once, from
 * initRoutes(), before the first route resolves — the registerAction and
 * addEventListener wiring below fires here, with the ctx in hand.
 */
export function initBlockEditor(ctx) {
	({
		store,
		i18n,
		icon,
		escapeHtml,
		showConfirm,
		scheduleAutosave,
		schedulePreviewUpdate,
		openFilePickerModal,
	} = ctx);

	// The subsystem references (QUALITY-05 block sub-split): assigned at the
	// end of init, from the subsystem modules' returns. The core calls them at
	// run time (addBlockAt closes the picker, the input listeners route the
	// slash command, the block list wires the drag & drop) — always after init.
	let closeBlockPicker;
	let handleSlashCommand;
	let initDragDrop;

	// ── Block Editor ─────────────────────────────────────────────

	const BLOCK_TYPES = [
		{
			type: "text",
			label: "block.text",
			icon: "pilcrow",
			desc: "block.text_desc",
		},
		{
			type: "heading",
			label: "block.heading",
			icon: "heading-2", // the picker offers H2–H4; the H1 glyph promised more
			desc: "block.heading_desc",
		},
		{
			type: "image",
			label: "block.image",
			icon: "image",
			desc: "block.image_desc",
		},
		{
			type: "quote",
			label: "block.quote",
			icon: "quote",
			desc: "block.quote_desc",
		},
		{
			type: "divider",
			label: "block.divider",
			icon: "minus",
			desc: "block.divider_desc",
		},
		{
			type: "code",
			label: "block.code",
			icon: "code",
			desc: "block.code_desc",
		},
		{
			type: "callout",
			label: "block.callout",
			icon: "info",
			desc: "block.callout_desc",
		},
		{
			type: "video",
			label: "block.video",
			icon: "play-circle",
			desc: "block.video_desc",
		},
	];

	// Unified editor state keyed by editorKey.
	// Page editor uses '__page__'; entry fields use the field name.
	// Shape: { blocks, containerId, syncInputId }
	const _blockEditors = {};

	// With native CSS field-sizing support, textareas grow on their own and
	// the JS autoGrow fallback must stay inert — an inline height would
	// permanently override the CSS behavior.
	const SUPPORTS_FIELD_SIZING =
		typeof CSS !== "undefined" && CSS.supports("field-sizing", "content");

	function _makeBlockState(containerId, syncInputId = null) {
		// containerEl/syncInputEl are set for entry-style fields: the page
		// translation source panel duplicates the whole form (same IDs), so
		// getElementById would hit the source panel's copy instead of the
		// editable one. Element refs are re-established on every init.
		return {
			blocks: [],
			containerId,
			syncInputId,
			containerEl: null,
			syncInputEl: null,
		};
	}

	function _blockContainerOf(state) {
		if (state.containerEl?.isConnected) return state.containerEl;
		return document.getElementById(state.containerId);
	}

	function _syncBlocks(state) {
		const el = state.syncInputEl?.isConnected
			? state.syncInputEl
			: state.syncInputId
				? document.getElementById(state.syncInputId)
				: null;
		if (el) el.value = JSON.stringify(state.blocks);
	}

	function _collectFromDom(state) {
		state.blocks.forEach((block) => {
			const id = block.id;
			if (block.type === "text") {
				const ta = document.getElementById(`block-content-${id}`);
				if (ta) block.content = ta.value;
			} else if (block.type === "heading") {
				const lvl = document.getElementById(`block-level-${id}`);
				const txt = document.getElementById(`block-text-${id}`);
				if (lvl) block.level = parseInt(lvl.value, 10);
				if (txt) block.text = txt.value;
			} else if (block.type === "image") {
				const src = document.getElementById(`block-src-${id}`);
				const alt = document.getElementById(`block-alt-${id}`);
				const cap = document.getElementById(`block-caption-${id}`);
				if (src) block.src = src.value;
				if (alt) block.alt = alt.value;
				if (cap) block.caption = cap.value;
			} else if (block.type === "quote") {
				const txt = document.getElementById(`block-text-${id}`);
				const cite = document.getElementById(`block-cite-${id}`);
				if (txt) block.text = txt.value;
				if (cite) block.cite = cite.value;
			} else if (block.type === "code") {
				const lang = document.getElementById(`block-lang-${id}`);
				const code = document.getElementById(`block-content-${id}`);
				if (lang) block.language = lang.value;
				if (code) block.content = code.value;
			} else if (block.type === "callout") {
				const container = document.getElementById(`block-callout-${id}`);
				const text = document.getElementById(`block-text-${id}`);
				if (container?.dataset.variant) block.variant = container.dataset.variant;
				if (text) block.text = text.value;
			} else if (block.type === "video") {
				const url = document.getElementById(`block-url-${id}`);
				const cap = document.getElementById(`block-caption-${id}`);
				if (url) block.url = url.value;
				if (cap) block.caption = cap.value;
			}
		});
		_syncBlocks(state);
	}

	function _renderBlockCard(editorKey, _state, block, index) {
		const typeInfo = BLOCK_TYPES.find((t) => t.type === block.type) || {
			label: block.type,
			icon: "square",
			desc: "",
		};
		const k = escapeHtml(editorKey);
		const id = escapeHtml(block.id);
		return `
            <div class="block-wrapper" data-block-id="${id}" data-editor-key="${k}">
                <button type="button" class="block-between-add" data-action="showBlockPickerAt" data-params='{"key":"${k}","insertIndex":${index}}' title="${escapeHtml(i18n.t("block.add_block_btn"))}" aria-label="${escapeHtml(i18n.t("block.add_after"))}">
                    <span class="block-between-line"></span>
                    <span class="block-between-plus">${icon("plus", 14)}</span>
                    <span class="block-between-line"></span>
                </button>
                <div class="block-card block-inline" data-block-id="${id}" data-editor-key="${k}" id="block-card-${id}">
                    <div class="block-card-gutter">
                        <span class="block-drag-handle" title="${escapeHtml(i18n.t("block.drag_sort"))}" aria-hidden="true">${icon("grip-vertical", 14)}</span>
                    </div>
                    <div class="block-card-inner">
                        <div class="block-card-body block-inline-body">
                            ${renderBlockEditForm(block, editorKey)}
                        </div>
                    </div>
                    <div class="block-inline-actions">
                        <span class="block-type-chip block-type-${block.type}" title="${escapeHtml(i18n.t(typeInfo.label))}">${icon(typeInfo.icon, 13)}<span class="sr-only">${escapeHtml(i18n.t(typeInfo.label))}</span></span>
                        <button type="button" class="block-kebab-btn" data-action="showBlockMenu" data-params='{"key":"${k}","id":"${id}"}' title="${escapeHtml(i18n.t("block.options"))}" aria-haspopup="menu" aria-label="${escapeHtml(i18n.t("block.options"))}">${icon("more-horizontal", 16)}</button>
                    </div>
                </div>
            </div>`;
	}

	function _renderBlockList(editorKey, state) {
		const container = _blockContainerOf(state);
		if (!container) return;
		if (state.blocks.length === 0) {
			// Built with DOM methods (no innerHTML): this branch renders user-facing
			// copy and must stay free of HTML-string assembly. The icon is a
			// trusted static SVG from icons.js, imported via DOMParser.
			const btn = document.createElement("button");
			btn.type = "button";
			btn.className = "block-empty-state";
			btn.dataset.action = "showBlockPickerAt";
			btn.dataset.params = JSON.stringify({ key: editorKey, insertIndex: 0 });
			const iconHtml = icon("layout-grid", 40);
			if (iconHtml) {
				const parsed = new DOMParser().parseFromString(iconHtml, "image/svg+xml");
				const svg = parsed.documentElement;
				if (svg && svg.tagName.toLowerCase() === "svg") {
					btn.appendChild(document.importNode(svg, true));
				}
			}
			const emptyP = document.createElement("p");
			emptyP.textContent = i18n.t("block.empty_state");
			btn.appendChild(emptyP);
			container.replaceChildren(btn);
			initDragDrop(editorKey);
			_initBlockInputListeners(editorKey);
			return;
		}
		container.innerHTML = state.blocks
			.map((b, i) => _renderBlockCard(editorKey, state, b, i))
			.join("");
		// Final "add block" button after the last block
		container.insertAdjacentHTML(
			"beforeend",
			`
            <button type="button" class="block-add-bottom" data-action="showBlockPickerAt" data-params='{"key":"${escapeHtml(editorKey)}","insertIndex":${state.blocks.length}}'>
                ${icon("plus", 14)} ${escapeHtml(i18n.t("block.add_block"))}
            </button>`,
		);
		initDragDrop(editorKey);
		_initBlockInputListeners(editorKey);
		schedulePreviewUpdate(editorKey);
		if (!SUPPORTS_FIELD_SIZING) {
			container.querySelectorAll("textarea").forEach((ta) => {
				// scrollHeight is 0 while the container is hidden (e.g. inactive
				// locale tab) — sizing then would collapse the textarea.
				if (!ta.scrollHeight) return;
				ta.style.height = "auto";
				ta.style.height = ta.scrollHeight + "px";
			});
		}
	}

	function _initBlockInputListeners(editorKey) {
		const state = _blockEditors[editorKey];
		if (!state) return;
		const container = _blockContainerOf(state);
		if (!container || container._blockListenersAttached) return;
		container._blockListenersAttached = true;
		// Delegated replacement for the former inline oninput="" handlers —
		// the CSP (script-src without 'unsafe-inline') silently blocks those.
		const handler = (e) => {
			const t = e.target;
			if (e.type === "input" && t instanceof HTMLTextAreaElement) {
				autoGrow(t);
				if (t.dataset.blockId) {
					handleSlashCommand(t.dataset.editorKey || editorKey, t.dataset.blockId, e);
				}
			}
			schedulePreviewUpdate(editorKey);
			scheduleAutosave(editorKey);
		};
		container.addEventListener("input", handler);
		container.addEventListener("change", handler);
	}

	const initEntryBlockField = (fieldName, rawJson, rootEl = null) => {
		let blocks = [];
		try {
			if (rawJson) blocks = JSON.parse(rawJson);
		} catch {
			blocks = [];
		}
		const root =
			rootEl ||
			document.querySelector(
				`#entry-form .entry-block-editor[data-field="${CSS.escape(fieldName)}"]`,
			) ||
			document.querySelector(
				`.entry-block-editor[data-field="${CSS.escape(fieldName)}"]`,
			);
		const state = _makeBlockState(
			"entry-block-list-" + fieldName,
			"entry-blocks-json-" + fieldName,
		);
		if (root) {
			state.containerEl = root.querySelector(".block-list");
			state.syncInputEl = root.querySelector('input[type="hidden"]');
		}
		state.blocks = blocks;
		_blockEditors[fieldName] = state;
		_renderBlockList(fieldName, state);
		_syncBlocks(state);
	};

	function initAllEntryBlockFields() {
		// Scope to the editable form: the page translation source panel renders
		// a second copy of every field with identical IDs — it must stay inert.
		const scope = document.getElementById("entry-form") || document;
		scope.querySelectorAll(".entry-block-editor[data-field]").forEach((el) => {
			const fieldName = el.dataset.field;
			const input = el.querySelector('input[type="hidden"]');
			initEntryBlockField(fieldName, input?.value || "", el);
		});
	}

	function genBlockId() {
		return "b" + Math.random().toString(36).slice(2, 9);
	}

	function makeBlock(type) {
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
	function decodeHtmlEntities(str) {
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
	function safeUrl(url) {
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
	function safeMarkdown(text) {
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

	function blocksToMarkdown(blocks) {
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

	function blocksToHtml(blocks) {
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

	function renderBlockEditForm(block, editorKey) {
		const ek = escapeHtml(editorKey || "__page__");
		const bid = block.id;

		if (block.type === "text") {
			const content = escapeHtml(block.content || "");
			return `<textarea
                id="block-content-${bid}"
                class="block-inline-textarea"
                data-block-id="${bid}"
                data-editor-key="${ek}"
                aria-label="${escapeHtml(i18n.t("block.text"))}"
                placeholder="${i18n.t("block.textarea_placeholder")}"
            >${content}</textarea>`;
		}

		if (block.type === "heading") {
			const lvl = block.level || 2;
			const lvlOptions = [2, 3, 4]
				.map(
					(n) => `<option value="${n}" ${lvl === n ? "selected" : ""}>${n}</option>`,
				)
				.join("");
			// The H2/H3/H4 button group is the control the author operates; the
			// select below is only the state mirror _collectFromDom() reads. Left
			// as a plain select it reaches the a11y tree as an unnamed dropdown, so
			// it is taken out of the tree and the tab order.
			return `
                <div class="block-inline-heading-wrap">
                    <div class="block-inline-level-bar" id="lvlpick-${bid}" role="group" aria-label="${escapeHtml(i18n.t("block.heading_level"))}">
                        ${[2, 3, 4]
																									.map(
																										(n) =>
																											`<button type="button"
                                     data-action="setHeadingLevel" data-params='{"bid":"${bid}","level":${n}}'
                                     aria-pressed="${lvl === n}"
                                     class="${lvl === n ? "active" : ""}">H${n}</button>`,
																									)
																									.join("")}
                    </div>
                    <select id="block-level-${bid}" class="sr-only" tabindex="-1" aria-hidden="true">${lvlOptions}</select>
                    <input type="text" id="block-text-${bid}"
                           class="block-inline-heading level-${lvl}"
                           value="${escapeHtml(block.text || "")}"
                           aria-label="${escapeHtml(i18n.t("block.heading"))}"
                           placeholder="${i18n.t("block.heading_placeholder")}">
                </div>`;
		}

		if (block.type === "image") {
			if (!block.src) {
				return `
                    <div class="block-inline-image-empty" data-action="openBlockImagePicker" data-params='{"raw":"${bid}"}'>
                        ${icon("image", 32)}
                        <span>${escapeHtml(i18n.t("block.image_placeholder"))}</span>
                        <input type="hidden" id="block-src-${bid}" value="">
                        <input type="hidden" id="block-alt-${bid}" value="">
                        <input type="hidden" id="block-caption-${bid}" value="">
                    </div>`;
			}
			return `
                <figure class="block-inline-image-figure">
                    <div class="block-inline-image-container">
                        <img src="${escapeHtml(block.src)}" alt="${escapeHtml(block.alt || "")}">
                        <div class="block-inline-image-overlay" data-action="openBlockImagePicker" data-params='{"raw":"${bid}"}'>
                            ${icon("image", 16)} ${escapeHtml(i18n.t("block.image_change"))}
                        </div>
                    </div>
                    <label class="block-field-label" for="block-alt-${bid}">${escapeHtml(i18n.t("block.image_alt_placeholder"))}</label>
                    <input id="block-alt-${bid}" type="text"
                           class="block-inline-caption block-inline-alt"
                           aria-label="${escapeHtml(i18n.t("block.image_alt_placeholder"))}"
                           placeholder="${i18n.t("block.image_alt_placeholder")}"
                           value="${escapeHtml(block.alt || "")}">
                    <label class="block-field-label" for="block-caption-${bid}">${escapeHtml(i18n.t("block.image_caption_placeholder"))}</label>
                    <input id="block-caption-${bid}" type="text"
                           class="block-inline-caption"
                           aria-label="${escapeHtml(i18n.t("block.image_caption_placeholder"))}"
                           placeholder="${i18n.t("block.image_caption_placeholder")}"
                           value="${escapeHtml(block.caption || "")}">
                    <input type="hidden" id="block-src-${bid}" value="${escapeHtml(block.src || "")}">
                </figure>`;
		}

		if (block.type === "quote") {
			return `
                <blockquote class="block-inline-quote">
                    <textarea id="block-text-${bid}"
                              class="block-inline-textarea"
                              aria-label="${escapeHtml(i18n.t("block.quote"))}"
                              placeholder="${i18n.t("block.quote_placeholder")}">${escapeHtml(block.text || "")}</textarea>
                    <footer class="block-inline-quote-footer">
                        <span class="quote-dash">—</span>
                        <input id="block-cite-${bid}" type="text"
                               class="block-inline-cite"
                               aria-label="${escapeHtml(i18n.t("block.quote_cite_placeholder"))}"
                               placeholder="${i18n.t("block.quote_cite_placeholder")}"
                               value="${escapeHtml(block.cite || "")}">
                    </footer>
                </blockquote>`;
		}

		if (block.type === "divider") {
			return '<hr class="block-inline-divider">';
		}

		if (block.type === "code") {
			const langs = [
				"",
				"php",
				"javascript",
				"typescript",
				"html",
				"css",
				"json",
				"yaml",
				"bash",
				"python",
				"sql",
				"rust",
				"go",
			];
			const langOptions = langs
				.map(
					(l) =>
						`<option value="${l}" ${block.language === l ? "selected" : ""}>${l || escapeHtml(i18n.t("block.code_lang_placeholder"))}</option>`,
				)
				.join("");
			return `
                <div class="block-inline-code">
                    <div class="block-inline-code-header">
                        <select id="block-lang-${bid}" class="block-inline-lang-select" aria-label="${escapeHtml(i18n.t("block.code_lang_placeholder"))}">${langOptions}</select>
                    </div>
                    <textarea id="block-content-${bid}"
                              class="block-inline-code-textarea"
                              aria-label="${escapeHtml(i18n.t("block.code"))}"
                              placeholder="${i18n.t("block.code_placeholder")}"
                              spellcheck="false" autocorrect="off" autocapitalize="off">${escapeHtml(block.content || "")}</textarea>
                </div>`;
		}

		if (block.type === "callout") {
			const v = block.variant || "info";
			const ICONS = { info: "ℹ", warning: "⚠", tip: "💡" };
			return `
                <div class="block-inline-callout block-callout--${v}"
                     id="block-callout-${bid}" data-variant="${v}">
                    <div class="block-inline-callout-header">
                        <span class="block-callout-icon">${ICONS[v] || "ℹ"}</span>
                        <div class="block-inline-callout-types" role="group" aria-label="${escapeHtml(i18n.t("block.callout_variant"))}">
                            <button type="button" class="${v === "info" ? "active" : ""}"
                                    data-action="setCalloutVariant" data-params='{"bid":"${bid}","variant":"info"}'
                                    aria-pressed="${v === "info"}"
                                    title="Info">ℹ</button>
                            <button type="button" class="${v === "warning" ? "active" : ""}"
                                    data-action="setCalloutVariant" data-params='{"bid":"${bid}","variant":"warning"}'
                                    aria-pressed="${v === "warning"}"
                                    title="Warnung">⚠</button>
                            <button type="button" class="${v === "tip" ? "active" : ""}"
                                    data-action="setCalloutVariant" data-params='{"bid":"${bid}","variant":"tip"}'
                                    aria-pressed="${v === "tip"}"
                                    title="Tipp">💡</button>
                        </div>
                    </div>
                    <textarea id="block-text-${bid}"
                              class="block-inline-textarea block-inline-callout-text-area"
                              aria-label="${escapeHtml(i18n.t("block.callout"))}"
                              placeholder="${i18n.t("block.callout_placeholder")}">${escapeHtml(block.text || "")}</textarea>
                </div>`;
		}

		if (block.type === "video") {
			return `
                <div class="block-inline-video">
                    <div class="block-inline-video-url-row">
                        ${icon("play-circle", 16)}
                        <input id="block-url-${bid}" type="url"
                               class="block-inline-url-input"
                               aria-label="${escapeHtml(i18n.t("block.video"))}"
                               placeholder="${i18n.t("block.video_placeholder")}"
                               value="${escapeHtml(block.url || "")}">
                    </div>
                    <input id="block-caption-${bid}" type="text"
                           class="block-inline-caption"
                           aria-label="${escapeHtml(i18n.t("block.caption_placeholder"))}"
                           placeholder="${i18n.t("block.caption_placeholder")}"
                           value="${escapeHtml(block.caption || "")}">
                </div>`;
		}

		return "";
	}

	// ── Block Editor Actions (unified) ─────────────────────────────────

	const removeBlock = async (key, id) => {
		if (!(await showConfirm(i18n.t("confirm.block_remove")))) return;
		const state = _blockEditors[key];
		if (!state) return;
		_collectFromDom(state);
		const idx = state.blocks.findIndex((b) => b.id === id);
		state.blocks = state.blocks.filter((b) => b.id !== id);
		_renderBlockList(key, state);
		_syncBlocks(state);
		scheduleAutosave(key);
		// Keep focus inside the editor: the removed block's field is gone,
		// so focus its former neighbor (or the empty-state button) instead of
		// dropping focus to <body>.
		setTimeout(() => {
			const neighbor = state.blocks[Math.max(0, idx - 1)];
			if (neighbor) {
				const card = document.getElementById(`block-card-${neighbor.id}`);
				const field = card?.querySelector("textarea,input:not([type=hidden])");
				field?.focus();
				return;
			}
			const emptyState = _blockContainerOf(state)?.querySelector(".block-empty-state");
			emptyState?.focus();
		}, 40);
	};
	registerAction("removeBlock", removeBlock);


	const addBlockAt = (key, type, insertIndex) => {
		closeBlockPicker();
		const state = _blockEditors[key];
		if (!state) return;
		_collectFromDom(state);
		const newBlock = makeBlock(type);
		state.blocks.splice(insertIndex, 0, newBlock);
		_renderBlockList(key, state);
		_syncBlocks(state);
		scheduleAutosave(key);
		setTimeout(() => {
			const card = document.getElementById(`block-card-${newBlock.id}`);
			card?.scrollIntoView({ behavior: "smooth", block: "nearest" });
			card?.querySelector("textarea,input:not([type=hidden])")?.focus();
		}, 40);
	};
	registerAction("addBlockAt", addBlockAt);


	const duplicateBlock = (key, id) => {
		document.querySelectorAll(".block-context-menu").forEach((m) => m.remove());
		const state = _blockEditors[key];
		if (!state) return;
		_collectFromDom(state);
		const idx = state.blocks.findIndex((b) => b.id === id);
		if (idx < 0) return;
		const copy = JSON.parse(JSON.stringify(state.blocks[idx]));
		copy.id = genBlockId();
		state.blocks.splice(idx + 1, 0, copy);
		_renderBlockList(key, state);
		_syncBlocks(state);
		scheduleAutosave(key);
		// Focus the duplicated block so assistive tech announces the new one.
		setTimeout(() => {
			const card = document.getElementById(`block-card-${copy.id}`);
			card?.querySelector("textarea,input:not([type=hidden])")?.focus();
		}, 40);
	};
	registerAction("duplicateBlock", duplicateBlock);

	// Keyboard-accessible alternative to drag & drop reordering.
	const moveBlock = (key, id, dir) => {
		document.querySelectorAll(".block-context-menu").forEach((m) => m.remove());
		const state = _blockEditors[key];
		if (!state) return;
		_collectFromDom(state);
		const idx = state.blocks.findIndex((b) => b.id === id);
		const to = idx + (typeof dir === "string" ? parseInt(dir, 10) : dir);
		if (idx < 0 || to < 0 || to >= state.blocks.length) return;
		const [moved] = state.blocks.splice(idx, 1);
		state.blocks.splice(to, 0, moved);
		_renderBlockList(key, state);
		_syncBlocks(state);
		scheduleAutosave(key);
		setTimeout(() => {
			const card = document.getElementById(`block-card-${id}`);
			card?.scrollIntoView({ behavior: "smooth", block: "nearest" });
			// Move by keyboard: keep focus on the moved block's field.
			const field = card?.querySelector("textarea,input:not([type=hidden])");
			field?.focus();
		}, 0);
	};
	registerAction("moveBlock", moveBlock);

	const insertMarkdownBlock = (blockId, before, after) => {
		const ta = document.getElementById(`block-content-${blockId}`);
		if (!ta) return;
		const s = ta.selectionStart,
			e = ta.selectionEnd;
		const sel = ta.value.substring(s, e);
		ta.value =
			ta.value.substring(0, s) + before + sel + after + ta.value.substring(e);
		ta.setSelectionRange(s + before.length, s + before.length + sel.length);
		ta.focus();
		// Programmatic value changes fire no events — dispatch input so the
		// delegated listeners run (auto-grow, preview refresh, autosave).
		ta.dispatchEvent(new Event("input", { bubbles: true }));
	};

	const openBlockImagePicker = async (blockId) => {
		store.set("blockImageTarget", blockId, { silent: true });
		// A block image is an image: the picker must not offer a pdf.
		store.set("fileInputAccept", "image/*", { silent: true });
		await openFilePickerModal();
	};
	registerAction("openBlockImagePicker", openBlockImagePicker);




	// ── Inline Block Helpers ──────────────────────────────────────────────────

	const autoGrow = (ta) => {
		if (SUPPORTS_FIELD_SIZING) return;
		ta.style.height = "auto";
		// scrollHeight excludes the border; offsetHeight - clientHeight adds it
		// back so bordered form textareas don't stay 2px short (scrollbar flicker).
		ta.style.height =
			ta.scrollHeight + (ta.offsetHeight - ta.clientHeight) + "px";
	};

	// Fallback auto-grow for regular form textareas in browsers without CSS
	// field-sizing (the primary path lives in admin.css). Delegated because
	// forms re-render constantly; focusin fixes fields that start out clipped.
	if (!SUPPORTS_FIELD_SIZING) {
		const growFormTextarea = (e) => {
			const t = e.target;
			if (
				t instanceof HTMLTextAreaElement &&
				t.closest(".form-field, .editor-field, .form-group, .config-field")
			) {
				autoGrow(t);
			}
		};
		document.addEventListener("input", growFormTextarea);
		document.addEventListener("focusin", growFormTextarea);
	}

	const setHeadingLevel = (blockId, level, btn) => {
		const sel = document.getElementById(`block-level-${blockId}`);
		if (sel) sel.value = level;
		const input = document.getElementById(`block-text-${blockId}`);
		if (input)
			input.className = input.className.replace(/level-\d/, `level-${level}`);
		btn
			?.closest(".block-inline-level-bar")
			?.querySelectorAll("button")
			?.forEach((b) => {
				b.classList.toggle("active", b === btn);
			});
		input?.focus();
		// Trigger preview + autosave
		const editorKey =
			input?.closest("[data-editor-key]")?.dataset.editorKey || "__page__";
		schedulePreviewUpdate(editorKey);
		scheduleAutosave(editorKey);
	};
	registerAction("setHeadingLevel", setHeadingLevel);

	const setCalloutVariant = (blockId, variant, btn) => {
		const container = document.getElementById(`block-callout-${blockId}`);
		if (!container) return;
		container.dataset.variant = variant;
		container.className = container.className.replace(
			/block-callout--\S+/,
			`block-callout--${variant}`,
		);
		const ICONS = { info: "ℹ", warning: "⚠", tip: "💡" };
		const iconEl = container.querySelector(".block-callout-icon");
		if (iconEl) iconEl.textContent = ICONS[variant] || "ℹ";
		btn
			?.closest(".block-inline-callout-types")
			?.querySelectorAll("button")
			?.forEach((b) => {
				b.classList.toggle("active", b === btn);
			});
		// Trigger preview update
		const editorKey =
			container.closest("[data-editor-key]")?.dataset.editorKey || "__page__";
		schedulePreviewUpdate(editorKey);
		scheduleAutosave(editorKey);
	};
	registerAction("setCalloutVariant", setCalloutVariant);

	// api and registerAction stay bare window globals — resolved at call time.

	// ── Subsystems (QUALITY-05 block sub-split) ───────────────────────────
	// The picker, the popovers (bubble/kebab/slash) and the drag & drop moved
	// to their own modules. They are initialized here with the core's state
	// and borrowed deps, and hand back the references the core calls.
	const pickerApi = initBlockPicker({ blockTypes: BLOCK_TYPES, store, i18n, icon });
	closeBlockPicker = pickerApi.closeBlockPicker;
	const menuApi = initBlockMenu({
		blockTypes: BLOCK_TYPES,
		blockEditors: _blockEditors,
		escapeHtml,
		i18n,
		icon,
		insertMarkdownBlock,
		collectFromDom: _collectFromDom,
		makeBlock,
		renderBlockList: _renderBlockList,
		syncBlocks: _syncBlocks,
		scheduleAutosave,
	});
	handleSlashCommand = menuApi.handleSlashCommand;
	const dndApi = initBlockDragDrop({
		blockEditors: _blockEditors,
		blockContainerOf: _blockContainerOf,
		collectFromDom: _collectFromDom,
		renderBlockList: _renderBlockList,
		syncBlocks: _syncBlocks,
		scheduleAutosave,
	});
	initDragDrop = dndApi.initDragDrop;

	return {
		// The core API the remaining app.js zones share (aliases at init).
		state: _blockEditors,
		makeBlockState: _makeBlockState,
		renderBlockList: _renderBlockList,
		collectFromDom: _collectFromDom,
		syncBlocks: _syncBlocks,
		// The five functions the page editor, the blueprint form generation,
		// the live preview and the validation call by bare name.
		initAllEntryBlockFields,
		genBlockId,
		safeMarkdown,
		blocksToMarkdown,
		blocksToHtml,
	};
}
