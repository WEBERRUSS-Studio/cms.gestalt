/**
 * GODFILE-22 stage 3 — Bulk operations (issue #164).
 *
 * The FileArea mass's bulk regions moved verbatim out of app.js: Bulk File
 * Operations + Bulk Entry Operations (298 lines @ 5 223). The 5 registry
 * registrations ride with the region — components load after app.js, so
 * registerAction resolves at module load time (the collectionActions.js
 * load contract).
 *
 * Publications: the five the region already made (toggleFileSelection,
 * toggleSelectAllFiles, clearBulkSelection, toggleEntrySelection,
 * toggleSelectAllEntries — the assignment IS the declaration) move with it,
 * their name-keyed rows surviving; clearBulkSelection is read bare at call
 * time by keyboardShortcuts.js. One new one: updateBulkActionBar (the
 * collections route ctx holds it as a bare entry, resolved at
 * ctx-construction time — the stage-2 fileDisplaySrc precedent).
 *
 * Free variables, all window globals resolved at call time: escapeHtml,
 * store, router, showToast, showLoading, hideLoading, showConfirm,
 * registerAction, window.invalidateFileUsage (the File usage section moved
 * to components/fileUsage.js, issue #167). filesRoutePath resolves bare
 * through the file-area core module's publication.
 */
(() => {
	// ── Bulk File Operations ───────────────────────────────────

	window.toggleFileSelection = (filename, checked) => {
		const selected = store.get("selectedFiles");

		if (checked) {
			if (!selected.includes(filename)) {
				store.set("selectedFiles", [...selected, filename], { silent: true });
			}
		} else {
			store.set(
				"selectedFiles",
				selected.filter((f) => f !== filename),
				{ silent: true },
			);
		}

		updateBulkActionBar();
	};

	window.toggleSelectAllFiles = (checked) => {
		const checkboxes = document.querySelectorAll(".file-checkbox");
		let selected = store.get("selectedFiles");
		checkboxes.forEach((cb) => {
			// Hidden cards (search/orphan filter) must never join the selection —
			// bulk-deleting something the user cannot see is a trap.
			const item = cb.closest(".file-item");
			if (item && item.style.display === "none") {
				cb.checked = false;
				return;
			}
			cb.checked = checked;
			const filename = cb.dataset.filename;
			if (checked && !selected.includes(filename)) {
				selected = [...selected, filename];
			}
		});
		store.set("selectedFiles", checked ? selected : [], { silent: true });
		updateBulkActionBar();
	};

	function updateBulkActionBar() {
		// Handle file bulk actions
		const fileBar = document.querySelector(".bulk-action-bar");
		if (fileBar) {
			const selectedFiles = store.get("selectedFiles");
			if (selectedFiles.length === 0) {
				fileBar.innerHTML = "";
				return;
			}
			let fileActionsHtml = `<span class="bulk-count">${escapeHtml(i18n.t("bulk.selected", { count: selectedFiles.length }))}</span>`;
			fileActionsHtml += `<button data-action="bulkCopyUrls">${escapeHtml(i18n.t("bulk.copy_urls"))}</button>`;
			if (store.can("file.delete")) {
				fileActionsHtml += `<button class="bulk-danger" data-action="bulkDeleteFiles">${escapeHtml(i18n.t("bulk.delete_selected"))}</button>`;
			}
			fileBar.innerHTML = fileActionsHtml;
		}

		// Handle entry bulk actions
		const entryBar = document.querySelector(".bulk-entry-actions");
		if (entryBar) {
			const selectedEntries = store.get("selectedEntries");
			if (selectedEntries.length === 0) {
				entryBar.className = "bulk-entry-actions";
				entryBar.innerHTML = "";
				return;
			}
			entryBar.className = "bulk-entry-actions active";
			let entryActionsHtml = `<span class="bulk-count">${escapeHtml(i18n.t("bulk.selected", { count: selectedEntries.length }))}</span>`;
			if (store.can("entry.edit")) {
				entryActionsHtml += `<button data-action="bulkPublishEntries">${escapeHtml(i18n.t("bulk.publish"))}</button>
            <button data-action="bulkUnpublishEntries">${escapeHtml(i18n.t("bulk.unpublish"))}</button>`;
			}
			if (store.can("entry.delete")) {
				entryActionsHtml += `<button class="bulk-danger" data-action="bulkDeleteEntries">${escapeHtml(i18n.t("bulk.delete_selected"))}</button>`;
			}
			entryBar.innerHTML = entryActionsHtml;
		}
	}

	const bulkCopyUrls = () => {
		const selected = store.get("selectedFiles");
		// Project root as seen by the browser (window.BASE_URL is derived from
		// location.pathname in the panel bootstrap — proxy-proof).
		const baseUrl = window.location.origin + (window.BASE_URL || "");
		const urls = selected.map((f) => baseUrl + "/uploads/" + f).join("\n");

		navigator.clipboard
			.writeText(urls)
			.then(() => {
				showToast(`${selected.length} url(s) copied to clipboard.`, "success");
			})
			.catch(() => {
				showToast(i18n.t("toast.failed_copy_urls"), "error");
			});
	};
	registerAction("bulkCopyUrls", bulkCopyUrls);

	const bulkDeleteFiles = async () => {
		const selected = store.get("selectedFiles");
		if (selected.length === 0) return;

		const subdir = store.get("currentSubdir");
		if (!(await showConfirm(i18n.t("confirm.delete_files", { count: selected.length }))))
			return;

		showLoading();
		let successCount = 0;
		let failCount = 0;

		for (const filename of selected) {
			try {
				const result = await store.deleteFile(filename);
				if (result?.success) {
					successCount++;
				} else {
					failCount++;
				}
			} catch {
				failCount++;
			}
		}

		hideLoading();
		window.invalidateFileUsage();
		showToast(
			i18n.t("toast.files_deleted", { count: successCount }) +
				(failCount > 0
					? ` ${i18n.t("files.bulk_failed", { count: failCount })}`
					: ""),
			successCount > 0 ? "success" : "error",
		);
		router.navigate(filesRoutePath(subdir));
	};
	registerAction("bulkDeleteFiles", bulkDeleteFiles);

	window.clearBulkSelection = () => {
		store.set("selectedFiles", [], { silent: true });
		// Empty, don't remove — the container is rendered once with the files
		// view and must survive for the next selection.
		const bar = document.querySelector(".bulk-action-bar");
		if (bar) bar.innerHTML = "";
		document
			.querySelectorAll(".file-checkbox:checked")
			.forEach((cb) => (cb.checked = false));
		const selectAll = document.getElementById("select-all-files");
		if (selectAll) selectAll.checked = false;
	};

	// ── Bulk Entry Operations ─────────────────────────────────

	window.toggleEntrySelection = (entryId, checked) => {
		const selected = store.get("selectedEntries");

		if (checked) {
			if (!selected.includes(entryId)) {
				store.set("selectedEntries", [...selected, entryId], { silent: true });
			}
		} else {
			store.set(
				"selectedEntries",
				selected.filter((e) => e !== entryId),
				{ silent: true },
			);
		}

		updateBulkActionBar();
	};

	window.toggleSelectAllEntries = (checked) => {
		const checkboxes = document.querySelectorAll(".entry-checkbox");
		let selected = store.get("selectedEntries");
		checkboxes.forEach((cb) => {
			cb.checked = checked;
			const entryId = cb.dataset.entryId;
			if (checked && !selected.includes(entryId)) {
				selected = [...selected, entryId];
			}
		});
		store.set("selectedEntries", checked ? selected : [], { silent: true });
		updateBulkActionBar();
	};

	const bulkCollectionName = (withCard) => {
		const match = window.location.hash.match(/\/collections\/([^/]+)/);
		if (match) return match[1];
		if (!withCard) return "";
		return (
			new URLSearchParams(window.location.search).get("name") ||
			document.querySelector(".collection-card")?.dataset.name ||
			""
		);
	};

	const retryBulkEntry = async (collectionName, entryId, status) => {
		showLoading();
		let result;
		try {
			result = await store.updateEntry(
				collectionName,
				entryId,
				{ status },
				{ claimFromList: true },
			);
		} finally {
			hideLoading();
		}
		if (result?.conflict) {
			return resolveBulkEntryConflict(collectionName, entryId, status, result.conflict);
		}
		return result;
	};

	/** Reuse the decided 0063 dialog for one selected record. */
	const resolveBulkEntryConflict = async (
		collectionName,
		entryId,
		status,
		conflict,
	) => {
		let result = { success: false, conflict, entryId };
		await window.SaveConflict.handle(conflict, {
			kind: "entry",
			refreshClaim: (fresh) => store.refreshEntryClaim(entryId, fresh),
			reload: () => {
				store.invalidateEntryCache?.(collectionName, entryId);
				return router.refresh();
			},
			retry: async () => {
				result = await retryBulkEntry(collectionName, entryId, status);
			},
		});
		return result;
	};

	const updateBulkEntries = async (collectionName, selected, status) => {
		const outcome = { succeeded: 0, failed: [], conflicts: [] };
		for (const entryId of selected) {
			try {
				const result = await store.updateEntry(
					collectionName,
					entryId,
					{ status },
					{ claimFromList: true },
				);
				if (result?.success) outcome.succeeded++;
				else if (result?.conflict) {
					outcome.conflicts.push({ entryId, conflict: result.conflict });
				} else outcome.failed.push(entryId);
			} catch {
				outcome.failed.push(entryId);
			}
		}
		return outcome;
	};

	const resolveBulkConflicts = async (collectionName, conflicts, status) => {
		const outcome = { succeeded: 0, failed: [] };
		for (const { entryId, conflict } of conflicts) {
			try {
				const result = await resolveBulkEntryConflict(
					collectionName,
					entryId,
					status,
					conflict,
				);
				if (result?.success) outcome.succeeded++;
				else outcome.failed.push(entryId);
			} catch {
				outcome.failed.push(entryId);
			}
		}
		return outcome;
	};

	const bulkStatusMessage = (status, succeeded, failed) => {
		const action = status === "published" ? "published" : "unpublished";
		const failure = failed.length > 0 ? ` ${failed.length} failed.` : "";
		const ids = failed.length > 0 ? ` Failed entries: ${failed.join(", ")}.` : "";
		return `${succeeded} entry(ies) ${action}.${failure}${ids}`;
	};

	const runBulkEntryStatus = async (status, withCard) => {
		const selected = store.get("selectedEntries");
		if (selected.length === 0) return;
		showLoading();
		const collectionName = bulkCollectionName(withCard);
		const initial = await updateBulkEntries(collectionName, selected, status);
		// The conflict dialog must not sit behind the bulk loading overlay.
		hideLoading();
		const resolved = await resolveBulkConflicts(
			collectionName,
			initial.conflicts,
			status,
		);
		const succeeded = initial.succeeded + resolved.succeeded;
		const failed = [...initial.failed, ...resolved.failed];
		showToast(
			bulkStatusMessage(status, succeeded, failed),
			succeeded > 0 ? "success" : "error",
		);
		await router.refresh();
	};

	const bulkPublishEntries = () => runBulkEntryStatus("published", true);
	registerAction("bulkPublishEntries", bulkPublishEntries);

	const bulkUnpublishEntries = () => runBulkEntryStatus("draft", false);
	registerAction("bulkUnpublishEntries", bulkUnpublishEntries);

	const bulkDeleteOutcomeMessage = (results) => {
		const outcome = { trashed: 0, deleted: 0, unknown: 0, failed: 0 };
		for (const result of results) {
			if (!result?.success) outcome.failed++;
			else if (result.data?.trashed === true) outcome.trashed++;
			else if (result.data?.trashed === false) outcome.deleted++;
			else outcome.unknown++;
		}

		const messages = [];
		if (outcome.trashed > 0) {
			messages.push(i18n.t("toast.entries_trashed", { count: outcome.trashed }));
		}
		if (outcome.deleted > 0) {
			messages.push(
				i18n.t("toast.entries_permanently_deleted", { count: outcome.deleted }),
			);
		}
		if (outcome.unknown > 0) {
			messages.push(i18n.t("toast.entries_deleted", { count: outcome.unknown }));
		}
		if (outcome.failed > 0) {
			messages.push(i18n.t("files.bulk_failed", { count: outcome.failed }));
		}
		return messages.join(" ");
	};

	const bulkDeleteEntries = async () => {
		const selected = store.get("selectedEntries");
		if (selected.length === 0) return;

		const confirmed = await showConfirm(
			i18n.t("confirm.delete_entries", { count: selected.length }),
		);
		if (!confirmed) return;

		showLoading();
		const results = [];
		const match = window.location.hash.match(/\/collections\/([^/]+)/);
		const colName = match ? match[1] : "";

		for (const entryId of selected) {
			try {
				results.push(await store.deleteEntry(colName, entryId));
			} catch {
				results.push(null);
			}
		}

		hideLoading();
		showToast(
			bulkDeleteOutcomeMessage(results),
			results.some((result) => result?.success) ? "success" : "error",
		);
		await router.refresh();
	};
	registerAction("bulkDeleteEntries", bulkDeleteEntries);
	// The one new publication — the collections route ctx reads it as a bare
	// entry, resolved at ctx-construction time (routes/collections.js).
	window.updateBulkActionBar = updateBulkActionBar;
})();
