/**
 * GODFILE-22 stage 3 — the File usage section (issue #167).
 *
 * The File usage region moved verbatim out of app.js (197 lines @ 4 465):
 * badges, the orphan filter, "used by" — the server-side scan (core
 * FileUsage) is shown by the panel through one cached index request. The
 * four registry registrations ride with the region — components load after
 * app.js, so registerAction resolves at module load time (the
 * collectionActions.js load contract).
 *
 * Publications: invalidateFileUsage (the region already made — the
 * assignment IS the declaration) moves with it; fileArea.js and
 * bulkOperations.js read it as a window global at call time. Two new ones:
 * applyFileFilters and decorateFileUsage — the /files route ctx holds both
 * as bare entries, resolved at ctx-construction time (the stage-2
 * fileDisplaySrc precedent).
 *
 * Free variables, all window globals resolved at call time: api, i18n,
 * escapeHtml, showConfirm, showToast, store, router, registerAction,
 * wireEscClose (app.js publishes it — the Escape wiring the usage modal
 * calls). The document-level "change" listener for #orphans-only registers
 * at module load, as it did at app.js evaluation.
 */
(() => {
	// ── File usage (badges, orphan filter, "used by") ──────────────
	//
	// One index request decorates the whole grid; details are per-click.
	// The scan lives server-side (core FileUsage) — the panel just shows it.
	let _usageIndex = null;
	let _usageIndexAt = 0;
	const USAGE_INDEX_TTL = 30_000; // ms — file mutations invalidate it anyway

	async function fetchUsageIndex() {
		if (_usageIndex && Date.now() - _usageIndexAt < USAGE_INDEX_TTL) {
			return _usageIndex;
		}
		_usageIndex = null;
		try {
			const res = await api.get(api.path("/api/files/usage-index.php"));
			if (res?.success) {
				_usageIndex = res.counts || {};
				_usageIndexAt = Date.now();
			}
		} catch {
			_usageIndex = null;
		}
		return _usageIndex;
	}

	/** Drop the cached usage index after any file mutation. */
	window.invalidateFileUsage = () => {
		_usageIndex = null;
		_usageIndexAt = 0;
	};

	/**
	 * One filter pass for the Files grid: search text and the orphan filter
	 * COMPOSE (AND) instead of overwriting each other's display values, and
	 * the "nothing visible" state gets its own feedback row.
	 */
	function applyFileFilters() {
		const query =
			(document.getElementById("file-search-input")?.value || "")
				.toLowerCase()
				.trim();
		const only = document.getElementById("orphans-only")?.checked;
		const items = document.querySelectorAll(".file-item");
		let visible = 0;
		items.forEach((item) => {
			const name = item.dataset.filename || "";
			const matchesSearch = !query || name.includes(query);
			const badge = item.querySelector("[data-usage-badge]");
			const orphan = !!badge?.classList.contains("is-orphan");
			const show = matchesSearch && (!only || orphan);
			item.style.display = show ? "" : "none";
			if (show) visible++;
		});
		const emptyEl = document.getElementById("files-filter-empty");
		if (emptyEl) emptyEl.hidden = visible > 0 || items.length === 0;
	}

	async function decorateFileUsage() {
		const counts = await fetchUsageIndex();
		if (!counts) {
			// Without the index the filter would hide everything silently —
			// only offer it while its data is actually there.
			document.querySelector(".usage-toolbar")?.remove();
			return;
		}
		let orphans = 0;
		document.querySelectorAll("[data-usage-badge]").forEach((badge) => {
			const n = counts[badge.dataset.usageBadge];
			if (n === undefined) return;
			if (n === 0) {
				badge.textContent = i18n.t("files.orphan_badge");
				badge.classList.add("is-orphan");
				orphans++;
			} else {
				badge.textContent = n + "×";
				badge.classList.add("is-used");
			}
		});
		const countEl = document.getElementById("orphans-count");
		if (countEl) countEl.textContent = orphans > 0 ? `(${orphans})` : "";
		applyFileFilters();
	}

	document.addEventListener("change", (e) => {
		if (e.target && e.target.id === "orphans-only") applyFileFilters();
	});

	/** Route a content path to the panel view that shows it. */
	function usageHref(path) {
		const m = path.match(/^collections\/([^/]+)\/(.+)\.md$/);
		if (m) return `#/collections/${m[1]}/entries/${m[2].replace(/\.(de|en|fr)$/, "")}`;
		if (/^pages\//.test(path)) return "#/pages";
		return "";
	}

	// Registry dispatch spreads params: {file} arrives as the plain string.
	const showFileUsage = async (file) => {
		if (!file || typeof file !== "string") return;
		const res = await api.get(api.path(`/api/files/usage.php?file=${encodeURIComponent(file)}`));
		const usages = (res && res.usages) || [];
		const rows = usages.length
			? usages
					.map((u) => {
						const href = usageHref(u.path);
						const label = u.title || u.path.split("/").pop();
						return `<li>${href ? `<a href="${href}">${escapeHtml(label)}</a>` : escapeHtml(label)}<span class="usage-row-path">${escapeHtml(u.path)}</span></li>`;
					})
					.join("")
				: `<li class="usage-none">${escapeHtml(i18n.t("files.usage_none"))}</li>`;
		document.body.insertAdjacentHTML(
			"beforeend",
			`<div class="modal-overlay" id="file-usage-modal">
				<div class="modal" style="max-width:520px;">
					<div class="modal-header">
						<h3>${escapeHtml(i18n.t("files.used_by", { filename: file }))}</h3>
						<button type="button" class="modal-close" data-action="closeModal">✕</button>
					</div>
					<div class="modal-body"><ul class="usage-list">${rows}</ul></div>
				</div>
			</div>`,
		);
		wireEscClose();
	};
	registerAction("showFileUsage", showFileUsage);

	// The /trash route moved verbatim to panel/js/routes/trash.js (QUALITY-02
	// route wave); its dependency closure is injected via trashRouteCtx() in
	// app.js, and initRoutes() awaits the module's import(). The trash actions
	// below are data-action handlers, not the route — they moved to this module
	// with the File usage section (GODFILE-22 stage 3, issue #167).

	const restoreTrashItem = async (collection, slug) => {
		if (
			!(await showConfirm(i18n.t("confirm.restore_entry").replace("{slug}", slug)))
		)
			return;
		store.set("loading", true);
		try {
			const result = await store.restoreTrash(collection, slug);
			if (result?.success) {
				showToast(i18n.t("toast.entry_restored"), "success");
				router.navigate("/trash");
			} else {
				showToast(result?.message || "Failed to restore entry.", "error");
			}
		} catch {
			showToast(i18n.t("toast.failed_restore"), "error");
		} finally {
			store.set("loading", false);
		}
	};
	registerAction("restoreTrashItem", restoreTrashItem);

	const deleteTrashItem = async (collection, slug) => {
		if (
			!(await showConfirm(`Permanently delete "${slug}"? This cannot be undone.`))
		)
			return;
		store.set("loading", true);
		try {
			const result = await store.deleteTrash(collection, slug);
			if (result?.success) {
				showToast(i18n.t("toast.entry_permanently_deleted"), "success");
				router.navigate("/trash");
			} else {
				showToast(result?.message || "Failed to delete entry.", "error");
			}
		} catch {
			showToast(i18n.t("toast.failed_delete_entry"), "error");
		} finally {
			store.set("loading", false);
		}
	};
	registerAction("deleteTrashItem", deleteTrashItem);

	// The success toast belongs to the state where the items are actually
	// gone (QUALITY-106): a sweep with failures never reports success — it
	// names what remain.
	const emptyTrashToast = (deleted, total, failed) =>
		failed === 0
			? `Deleted ${deleted} item(s) permanently.`
			: `Deleted ${deleted} of ${total} item(s) — ${failed} remain.`;

	const emptyTrashAll = async () => {
		if (!(await showConfirm(i18n.t("confirm.empty_trash")))) return;
		store.set("loading", true);
		try {
			// reload trash to show current items, then delete each
			const trashItems = await store.loadTrash("");
			// Do not turn a failed load into a confirmed zero-item sweep.
			const loadError = store.get("error");
			if (loadError) throw new Error(loadError);
			let deleted = 0;
			let failed = 0;
			for (const item of trashItems) {
				const result = await store.deleteTrash(
					item.collectionName || "",
					item.slug || "",
				);
				if (result?.success) deleted++;
				else failed++;
			}
			showToast(
				emptyTrashToast(deleted, trashItems.length, failed),
				failed === 0 ? "success" : "error",
			);
			router.navigate("/trash");
		} catch {
			showToast(i18n.t("toast.failed_empty_trash"), "error");
		} finally {
			store.set("loading", false);
		}
	};
	registerAction("emptyTrashAll", emptyTrashAll);
	// The two new publications — the /files route ctx holds both as bare
	// entries, resolved at ctx-construction time (filesRouteCtx in app.js).
	window.applyFileFilters = applyFileFilters;
	window.decorateFileUsage = decorateFileUsage;
})();
