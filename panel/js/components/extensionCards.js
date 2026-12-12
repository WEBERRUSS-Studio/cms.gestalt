/**
 * The extensions wiring module (GODFILE-17 PR C, issue #109).
 *
 * Named extensionCards.js, not extensions.js: MarketplaceStaysGoneTest pins
 * panel/js/components/extensions.js as deleted (the deleted marketplace
 * component, decision 0031 §5) — the name stays deleted, the module takes
 * the seam's name instead (the ExtensionCards shape).
 *
 * Two regions moved verbatim out of app.js: the generator action
 * (8 870-8 896 — generateExtension + its TASK-11 comment) and the
 * "Extensions: expandable settings cards" region (9 076-9 218 — getPanelNonce,
 * loadExtensionSettings, toggleExtensionCard with the schema branch,
 * bindExtensionCardToggles, the toggle/filter actions, the panel:settings-saved
 * reload listener, extensionDescriptionParts).
 *
 * Free variables measured: every dep is a window global, a built-in or an
 * existing component seam — ExtensionGenerator/ExtensionSettings (the
 * components' seam rows), lucide, store-free api/i18n/escapeHtml/
 * showToast/showLoading/hideLoading, registerAction, and router (the global
 * lexical binding from router.js). contentArea is the module's own capture of
 * the static #content-area element (the component runs at end of body — same
 * identity app.js captured), so the bodies stay verbatim.
 *
 * The export seam: siteRouteCtx/extensionsRouteCtx inject
 * bindExtensionCardToggles + extensionDescriptionParts into the route modules
 * and switchSettingsTab calls toggleExtensionCard — all in app.js, reaching
 * the module through window.ExtensionCards (the GODFILE-14/PR-B shape — the
 * module's one new global row, pre-declared in issue #109). The actions need
 * no seam: registerAction is the registry.
 *
 * The deliberate boundary (issue #109): the activate/deactivate/delete/upload
 * action cluster stays in app.js — PR D's remaining-mass analysis decides its
 * fate (measured: no cross-calls with the moved code).
 */

(() => {
	const contentArea = document.getElementById("content-area");
	// v1.3 TASK-11 — create form on #/extensions (window.ExtensionGenerator
	// renders it). The act posts to the panel door onto the one PHP
	// generator; the new package lands INERT and the list re-renders it as
	// an inactive card, so activating stays a separate deliberate act.
	// On refusal the view stays put — the typed name is not thrown away.
	const generateExtension = async () => {
		const form = window.ExtensionGenerator?.readForm(document.getElementById("extension-generator"));
		if (!form || !form.name) {
			showToast(i18n.t("extension.generate_name_required"), "error");
			return;
		}
		showLoading();
		try {
			const res = await api.post(api.path("/api/extensions/generate.php"), form);
			if (res.success) {
				showToast(i18n.t("extension.generated_ok", { name: form.name }), "success");
				router.navigate("#/extensions");
			} else {
				showToast(res.message || i18n.t("extension.generate_failed"), "error");
			}
		} catch (err) {
			showToast(i18n.t("error.occurred_detail", { error: err.message }), "error");
		} finally {
			hideLoading();
		}
	};
	registerAction("generateExtension", generateExtension);

	// ── Extensions: expandable settings cards ────────────────────────────
	// A extension card with a settings page expands on click and embeds the
	// extension's own settings UI (?fragment=1). Extension scripts are re-injected
	// with the panel's CSP nonce. Shared look: .pf-* in the panel stylesheet set.

	function getPanelNonce() {
		// Chrome hides the nonce content attribute from getAttribute() once it has
		// been used ("nonce hiding") — the IDL property still exposes it. Read the
		// property first, fall back to the attribute for other engines.
		const el = document.querySelector("script[nonce]");
		return el?.nonce || el?.getAttribute("nonce") || "";
	}

	async function loadExtensionSettings(container, url) {
		if (container.dataset.loaded === "1") return;
		const res = await fetch(url, { credentials: "same-origin" });
		if (!res.ok) throw new Error("HTTP " + res.status);
		const doc = new DOMParser().parseFromString(await res.text(), "text/html");
		const style = doc.querySelector("style");
		const scripts = Array.from(doc.body.querySelectorAll("script"));
		doc.body.querySelectorAll("style, script").forEach((n) => n.remove());
		container.innerHTML = "";
		if (style) container.appendChild(style.cloneNode(true));
		container.appendChild(document.importNode(doc.body, true));
		const nonce = getPanelNonce();
		for (const s of scripts) {
			const el = document.createElement("script");
			if (nonce) el.setAttribute("nonce", nonce);
			el.textContent = s.textContent;
			container.appendChild(el);
		}
		container.dataset.loaded = "1";
	}

	function toggleExtensionCard(card) {
		const slot = card?.querySelector(".extension-settings");
		const btn = card?.querySelector(".extension-toggle");
		// C35: a card can also open for its own full description - such a card has
		// no settings slot, so only the open class and the aria state are needed.
		if (!card) return;
		const open = card.classList.toggle("is-open");
		btn?.setAttribute("aria-expanded", String(open));
		if (slot) slot.hidden = !open;
		// Cards without a settingsUrl render their content inline (settings page).
		if (open && slot?.dataset.settingsUrl && slot.dataset.loaded !== "1") {
			slot.innerHTML = '<div class="pf-loading">Loading settings…</div>';
			loadExtensionSettings(slot, slot.dataset.settingsUrl)
				.catch((err) => {
					slot.innerHTML = `<div class="alert alert-error">${escapeHtml("Settings could not be loaded: " + err.message)}</div>`;
				})
				.then(() => lucide.createIcons());
		}
		// v1.3 TASK-13: a package that declares manifest `settings` instead of
		// shipping a panel.php gets the generated form — the schema and the
		// stored values travel on the slot from routes/extensions.js.
		if (open && slot?.dataset.settingsSchema && slot.dataset.loaded !== "1") {
			slot.dataset.loaded = "1";
			window.ExtensionSettings?.render(slot, (key, vars) => i18n.t(key, vars));
		}
	}

	function bindExtensionCardToggles() {
		const interactive =
			"button, a, input, select, textarea, label, form, summary, pre, code, [data-action]";
		contentArea
			.querySelectorAll(".extension-card.has-settings, .extension-card.has-more")
			.forEach((card) => {
			card.addEventListener("click", (e) => {
				if (e.target.closest(interactive)) return;
				// Clicks inside the settings body work on settings, never toggle
				if (e.target.closest(".extension-settings")) return;
				toggleExtensionCard(card);
			});
		});
	}

	window.registerAction("toggleExtensionSettings", (_slug, el) => {
		toggleExtensionCard(el?.closest(".extension-card"));
	});

	function filterExtensionCards(filter) {
		const cards = contentArea.querySelectorAll(".extension-card");
		let visible = 0;
		cards.forEach((card) => {
			const state = card.dataset.state || "active";
			const show = filter === "all" || state === filter;
			card.style.display = show ? "" : "none";
			if (show) visible++;
		});
		document.querySelectorAll(".extension-filter-btn").forEach((btn) => {
			btn.classList.toggle("active", btn.dataset.filter === filter);
		});
		const empty = document.getElementById("extension-filter-empty");
		if (empty) empty.hidden = visible > 0;
	}
	registerAction("filterExtensionCards", filterExtensionCards);

	// A extension that saved its settings in place tells the panel to refresh
	// the embedded fragment (current values, status boxes, masked inputs).
	document.addEventListener("panel:settings-saved", async (e) => {
		const slug = e?.detail?.extension;
		if (!slug) return;
		const card = contentArea.querySelector(
			`.extension-card[data-extension="${CSS.escape(slug)}"]`,
		);
		const slot = card?.querySelector(".extension-settings");
		if (!card?.classList.contains("is-open") || !slot) return;
		// Only extension fragments reload themselves; inline cards (Settings page)
		// have no settingsUrl and must not be replaced by a fetch("undefined").
		if (!slot.dataset.settingsUrl) return;
		slot.dataset.loaded = "0";
		slot.innerHTML = '<div class="pf-loading">Reloading settings…</div>';
		try {
			await loadExtensionSettings(slot, slot.dataset.settingsUrl);
		} catch (err) {
			slot.innerHTML = `<div class="alert alert-error">${escapeHtml(err.message)}</div>`;
		}
	});

	/**
	 * C35: split a extension description into the one-sentence teaser the collapsed
	 * card shows and the rest that only the open card shows.
	 *
	 * Measured 2026-10-31 (panel at 1440 px, 720 px reading measure, line-height
	 * 19.5 px): the descriptions this installation ships run 145-286 characters,
	 * which renders as 3-4 lines per card; eleven cards made 38 description lines,
	 * so the list could not be scanned. The sentence boundary keeps the teaser
	 * readable, the 2-line clamp in the panel stylesheet set is the ceiling for a first sentence
	 * that runs longer.
	 *
	 * A sentence ends at . ! ? followed by whitespace or end of string, so
	 * "api.php" and "RSS 2.0" stay inside the sentence.
	 *
	 * shortcut: an abbreviation that ends on a period ("e.g. ") ends the teaser
	 * early. No shipped description uses one (measured: all 13 teaser strings are
	 * whole sentences); add an abbreviation guard if one ever does.
	 */
	function extensionDescriptionParts(description) {
		const text = String(description || "").trim();
		const match = text.match(/^(.*?[.!?])(?=\s|$)/);
		if (!match) return { teaser: text, rest: "" };
		return { teaser: match[1], rest: text.slice(match[1].length).trim() };
	}
	// The export seam (issue #109): the three helpers cross the file boundary —
	// the route ctxs inject them, switchSettingsTab calls the toggle. Both
	// resolve window.ExtensionCards at interaction time.
	window.ExtensionCards = {
		toggleExtensionCard,
		bindExtensionCardToggles,
		extensionDescriptionParts,
	};
})();
