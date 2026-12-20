/**
 * GODFILE-22 stage 3 — Revision History + the File Picker (issue #171).
 *
 * The Revision History region moved verbatim out of app.js (419 lines @
 * 4 168): the entry and page revision modals, the restore actions, and the
 * file picker (the modal file browser the entry/block editors open). The
 * eight registry registrations ride with the region — components load after
 * app.js, so registerAction resolves at module load time (the
 * collectionActions.js load contract).
 *
 * The six block-editor aliases the region reads (_blockEditors,
 * _collectFromDom, _renderBlockList, _syncBlocks, _scheduleAutosave,
 * _schedulePreviewUpdate) are assigned through initRevisionHistory — the
 * cut-1 host-seam idiom: app.js calls it in initRoutes() right after it
 * assigns the same references to its own aliases, so the module holds the
 * same objects the region always read. The declarations sit in the IIFE
 * preamble; the region body stays byte-identical.
 *
 * Publications: openFilePickerDir (the region already made — the assignment
 * IS the declaration) moves with it; the app.js tail registration reads it
 * bare at call time. One new one: openFilePickerModal — the block-editor
 * ctx holds it as a bare entry, resolved at ctx-construction time (the
 * stage-2 fileDisplaySrc precedent).
 *
 * Free variables, all window globals resolved at call time: api, i18n,
 * escapeHtml, icon, showToast, showLoading, hideLoading, showConfirm,
 * router, store, registerAction, acceptAllows/getFileTypeCategory/
 * getFileIcon/fileTypeLabel/fileDisplaySrc (components/utilities.js). The
 * one declared resolution: contentArea — the way components/fileArea.js
 * resolves it; the body lines that read it stay verbatim.
 */
(() => {
	const contentArea = document.getElementById("content-area");

	// The six block-editor aliases — assigned through initRevisionHistory
	// (below), the same references app.js assigns to its own aliases in
	// initRoutes(). The region body reads them bare, as it always did.
	let _blockEditors;
	let _collectFromDom;
	let _renderBlockList;
	let _syncBlocks;
	let _scheduleAutosave;
	let _schedulePreviewUpdate;

	// ── Revision History ──────────────────────────────────────

	// PANELUI-15 (issue #516): the revision modals join the dialog contract
	// (QUALITY-46/52) — measured: Tab walked the page behind the modals, and
	// closing dropped focus to the document. The two variants share the
	// modal id, so the trap state is shared: every open captures the
	// trigger, focuses the close button and traps; the family's one close
	// releases the trap and hands focus back when the trigger is still on
	// screen (the shortcuts modal's arrangement — keyboardShortcuts.js).
	let revisionTrapRelease = null;
	let revisionTrapTrigger = null;

	const armRevisionTrap = (triggerEl) => {
		const modal = document.getElementById("revision-history-modal");
		if (!modal) return;
		// A navigation can remove an open modal without the close path —
		// arming again releases the previous trap so listeners never stack.
		if (revisionTrapRelease) revisionTrapRelease();
		revisionTrapTrigger = triggerEl || document.activeElement;
		modal.querySelector(".modal-close")?.focus();
		revisionTrapRelease = trapDialogFocus(modal, closeRevisionHistory);
	};

	// PANELUI-15 (issue #516): the two variants duplicated the modal shell;
	// the extraction keeps the trap's close button one markup, not two.
	const renderRevisionModalShell = (headingHtml) => `
                <div class="modal-overlay" id="revision-history-modal" data-action="closeRevisionHistory">
                    <div class="modal" style="max-width:650px;max-height:80vh;overflow-y:auto;">
                        <div class="modal-header">
                            <h3>${headingHtml}</h3>
                            <button class="modal-close" data-action="closeRevisionHistory">
                                ${icon("x", 18)}
                            </button>
                        </div>
                        <div class="modal-body">`;

	const renderDiffButton = (action, params, older, newer) => {
		if (older === null && newer === null) return "";
		return `<button class="btn btn-sm btn-outline" data-action="${action}" data-params='${params}'>${escapeHtml(i18n.t("revision.what_changed"))}</button>`;
	};

	const openRevisionHistory = async (collectionName, entryId) => {
		const triggerEl = document.activeElement;
		showLoading();
		try {
			const revisions = await store.loadRevisions(collectionName, entryId);
			let html = renderRevisionModalShell(i18n.t("page.history"));

			if (revisions.length === 0) {
				html += `
                    <div class="empty-state">
                        ${icon("rotate-ccw", 48)}
                        <h3>No revisions yet</h3>
                        <p>Revisions will be created when you save changes.</p>
                    </div>`;
			} else {
				html += '<div class="revision-timeline">';
				revisions.forEach((rev, index) => {
					const date = rev.createdAtFormatted || "unknown";
					const author = rev.changedBy || "unknown";
					const summary = rev.changeSummary || i18n.t("revision.no_summary");
					const revId = rev.version || "";
					// EDT-06: the two legs a selection answers — older → this
					// and this → newer, when the neighbours exist.
					const older = revisions[index + 1] ? revisions[index + 1].version : null;
					const newer = revisions[index - 1] ? revisions[index - 1].version : null;
					html += `
                        <div class="revision-item" id="revision-item-${revId}">
                            <div class="revision-header">
                                <span class="revision-author">${escapeHtml(author)}</span>
                                <span class="revision-date">v${revId} — ${escapeHtml(date)}</span>
                            </div>
                            <div class="revision-summary">${escapeHtml(summary)}</div>
                            <div class="revision-actions">
                                ${renderDiffButton("showRevisionDiff", `{"collectionName":"${escapeHtml(collectionName)}","entryId":"${escapeHtml(entryId)}","version":${revId},"older":${older ?? "null"},"newer":${newer ?? "null"}}`, older, newer)}
                                <button class="btn btn-sm btn-outline" data-action="restoreRevision" data-params='{"collectionName":"${escapeHtml(collectionName)}","entryId":"${escapeHtml(entryId)}","revisionId":${revId}}'>${escapeHtml(i18n.t("revision.restore"))}</button>
                            </div>
                        </div>`;
				});
				html += "</div>";
			}

			html += `
                        </div>
                    </div>
                </div>`;

			contentArea.insertAdjacentHTML("beforeend", html);
			armRevisionTrap(triggerEl);
		} catch {
			showToast(i18n.t("toast.failed_load_revisions"), "error");
		} finally {
			hideLoading();
		}
	};
	registerAction("openRevisionHistory", openRevisionHistory);

	const closeRevisionHistory = () => {
		document.getElementById("revision-history-modal")?.remove();
		// PANELUI-15: the trap releases and the focus returns (the cleanup
		// arrangement of the persistent dialogs — dialogs.js showConfirm).
		if (revisionTrapRelease) {
			revisionTrapRelease();
			revisionTrapRelease = null;
		}
		if (revisionTrapTrigger && document.contains(revisionTrapTrigger)) {
			revisionTrapTrigger.focus();
		}
		revisionTrapTrigger = null;
	};
	registerAction("closeRevisionHistory", closeRevisionHistory);

	// EDT-10: the diff region — the selection answer both modals render —
	// lives in components/revisionDiff.js (the file-ceiling mechanics the
	// row's issue records; the region registers its own actions).

	/**
	 * Open revision history for a page.
	 */
	const openPageRevisionHistory = async (pageSlug) => {
		const triggerEl = document.activeElement;
		showLoading();
		try {
			const res = await api.getRevisionsWithType("", pageSlug, "page");
			const data = res?.data || {};
			const revisions = data.revisions || [];

			let html = renderRevisionModalShell(
				`${i18n.t("page.history")} — ${escapeHtml(pageSlug)}`,
			);

			if (revisions.length === 0) {
				html += `
					<div class="empty-state">
						${icon("rotate-ccw", 48)}
						<h3>No revisions yet</h3>
						<p>Revisions will be created when you save changes.</p>
					</div>`;
			} else {
				html += '<div class="revision-timeline">';
				revisions.forEach((rev, index) => {
					const date = rev.createdAtFormatted || "unknown";
					const author = rev.changedBy || "unknown";
					const summary = rev.changeSummary || i18n.t("revision.no_summary");
					const revId = rev.version || "";
					// EDT-10: the page half grows the same selection answer
					// the entry half has (EDT-06) — the two legs a selection
					// answers, older → this and this → newer (the history
					// is newest-first, the entry's own arithmetic).
					const older = revisions[index + 1] ? revisions[index + 1].version : null;
					const newer = revisions[index - 1] ? revisions[index - 1].version : null;
					html += `
						<div class="revision-item" id="revision-item-${revId}">
							<div class="revision-header">
								<span class="revision-author">${escapeHtml(author)}</span>
								<span class="revision-date">v${revId} — ${escapeHtml(date)}</span>
							</div>
							<div class="revision-summary">${escapeHtml(summary)}</div>
							<div class="revision-actions">
								${renderDiffButton("showPageRevisionDiff", `{"pageSlug":"${escapeHtml(pageSlug)}","version":${revId},"older":${older ?? "null"},"newer":${newer ?? "null"}}`, older, newer)}
								<button class="btn btn-sm btn-outline" data-action="restorePageRevision" data-params='{"pageSlug":"${escapeHtml(pageSlug)}","revisionId":${revId}}'>${escapeHtml(i18n.t("revision.restore"))}</button>
							</div>
						</div>`;
				});
				html += "</div>";
			}

			html += `
						</div>
					</div>
				</div>`;

			contentArea.insertAdjacentHTML("beforeend", html);
			armRevisionTrap(triggerEl);
		} catch {
			showToast(i18n.t("toast.failed_load_page_revisions"), "error");
		} finally {
			hideLoading();
		}
	};
	registerAction("openPageRevisionHistory", openPageRevisionHistory);

	// EDT-10: the enrichment builder both restore confirms share — the field
	// names between the target and the latest version, fetched on demand.
	// "" when there is nothing to name (an empty list, the target already
	// the latest, no changed fields) or the fetches fail: the confirm keeps
	// its standing sentence — EDT-06's rule. The audit measured the old
	// shape: the confirm waited on the fetches before it appeared.
	const buildRestoreEnrichment = (fetchRevisions, fetchDiff, targetVersion) => async () => {
		try {
			const revisions = await fetchRevisions();
			const latest = Math.max(...revisions.map((rev) => rev.version || 0));
			if (latest <= targetVersion) {
				return "";
			}
			const res = await fetchDiff(targetVersion, latest);
			const names = Object.keys((res && res.data && res.data.fields) || {});
			if (names.length === 0) {
				return "";
			}
			return i18n.t("revision.diff_undone", { fields: names.join(", ") });
		} catch {
			return "";
		}
	};

	// EDT-10: the two confirms' enrichment closures — the entry's fetches
	// ride the store, the page's ride the page-keyed API.
	const entryRestoreEnrichment = (collectionName, entryId, revisionId) =>
		buildRestoreEnrichment(
			() => store.loadRevisions(collectionName, entryId),
			(from, to) =>
				api.getRevisionDiff(
					collectionName,
					entryId,
					from,
					to,
					store.get("currentLocale") || "",
				),
			revisionId,
		);

	const pageRestoreEnrichment = (pageSlug, revisionId) =>
		buildRestoreEnrichment(
			() =>
				api
					.getRevisionsWithType("", pageSlug, "page")
					.then((res) => (res && res.data && res.data.revisions) || []),
			(from, to) =>
				api.getPageRevisionDiff(pageSlug, from, to, store.get("currentLocale") || ""),
			revisionId,
		);

	/**
	 * Restore a page revision.
	 */
	const restorePageRevision = async (pageSlug, revisionId) => {
		// EDT-10: the page confirm carries the entry's own enrichment — what
		// the restore would undo, arriving in place when it resolves.
		if (
			!(await showConfirm(
				i18n.t("revision.restore_confirm"),
				undefined,
				pageRestoreEnrichment(pageSlug, revisionId),
			))
		)
			return;
		showLoading();
		try {
			const res = await api.restorePageRevision(pageSlug, revisionId);
			if (res?.success) {
				showToast(i18n.t("toast.page_revision_restored"), "success");
				closeRevisionHistory();
				// Refresh the page by navigating back to its route
				router.navigate("/pages/" + pageSlug);
			} else {
				showToast(res?.message || i18n.t("toast.failed_restore_revision"), "error");
			}
		} catch {
			showToast(i18n.t("toast.failed_restore_revision"), "error");
		} finally {
			hideLoading();
		}
	};
	registerAction("restorePageRevision", restorePageRevision);

	const restoreRevision = async (collectionName, entryId, revisionId) => {
		// EDT-06: the confirm keeps its standing sentence and names what the
		// restore would undo — the field names between the target and the
		// latest version. EDT-10: the name arrives in place, when the fetches
		// resolve — the dialog no longer waits for them (the audit measured
		// the wait). A failed fetch keeps the standing sentence.
		if (
			!(await showConfirm(
				i18n.t("revision.restore_confirm"),
				undefined,
				entryRestoreEnrichment(collectionName, entryId, revisionId),
			))
		)
			return;
		showLoading();
		try {
			const result = await store.restoreRevision(
				collectionName,
				entryId,
				revisionId,
			);
			if (result?.success) {
				showToast(i18n.t("toast.revision_restored"), "success");
				closeRevisionHistory();
				// reload the entry editor
				router.navigate("/collections/" + collectionName + "/entries/" + entryId);
			} else {
				showToast(
					result?.message || i18n.t("toast.failed_restore_revision"),
					"error",
				);
			}
		} catch {
			showToast(i18n.t("toast.failed_restore_revision"), "error");
		} finally {
			hideLoading();
		}
	};
	registerAction("restoreRevision", restoreRevision);

	const browseFiles = (fieldName) => {
		// Store the target field so file selection can populate it
		store.set("fileInputTarget", fieldName, { silent: true });
		// The picker must offer what saving will accept. The rendered input
		// carries the field's accept (formSchema emits it), so read it from
		// there instead of re-deriving it from the type.
		const input = document.getElementById(`field-${fieldName}`);
		store.set("fileInputAccept", (input && input.getAttribute("accept")) || "", {
			silent: true,
		});
		openFilePickerModal();
	};
	registerAction("browseFiles", browseFiles);

	/**
	 * Open a modal file picker for selecting files to populate form fields.
	 *
	 * Two rules shape the list (task E30):
	 *
	 * 1. It is filtered by the target field's accept declaration: an image
	 *    field never offers a pdf, and a field that declares image/png never
	 *    offers a webp.
	 * 2. It reaches the whole uploads tree, not just its top level. The studio
	 *    originals live in uploads/studio/ (B12) — a picker that could not walk
	 *    into a folder could not reach the frontpage assets at all. Folders are
	 *    navigable, and the path bar says which directory is listed.
	 */
	async function openFilePickerModal() {
		store.set("filePickerDir", "", { silent: true });
		const body = await renderFilePickerBody();

		contentArea.insertAdjacentHTML(
			"beforeend",
			`
            <div class="modal-overlay" id="file-picker-modal">
                <div class="modal file-picker-modal">
                    <div class="modal-header">
                        <h3>${escapeHtml(i18n.t("file.picker_title"))}</h3>
                        <button class="modal-close" data-action="closeFilePicker">&times;</button>
                    </div>
                    <div class="modal-body" id="file-picker-body">
                        ${body}
                    </div>
                </div>
            </div>`,
		);
	}

	/**
	 * The picker body for the current directory: path bar, search, folders,
	 * files. Rendered on open and on every folder change, so navigation never
	 * rebuilds the modal.
	 */
	async function renderFilePickerBody() {
		const dir = store.get("filePickerDir") || "";
		await store.loadFiles(dir);
		const allFiles = store.get("files") || [];
		const folders = store.get("folders") || [];
		const accept = store.get("fileInputAccept") || "";
		const files = accept ? allFiles.filter((f) => acceptAllows(accept, f.filename)) : allFiles;

		let gridHtml = "";

		// Folders first, and never filtered away: a folder can hold a matching
		// file even when its own name does not match anything.
		folders.forEach((folder) => {
			const childDir = dir ? `${dir}/${folder.name}` : folder.name;
			gridHtml += `
                <div class="file-item file-folder-item" data-action="openFilePickerDir" data-params='{"dir":"${escapeHtml(childDir)}"}'>
                    <div class="file-thumbnail"><div class="file-icon">${icon("folder", 22)}</div></div>
                    <div class="file-info">
                        <div class="file-name" title="${escapeHtml(folder.name)}">${escapeHtml(folder.name)}</div>
                        <div class="file-meta">
                            <span class="file-type-badge folder">${escapeHtml(i18n.t("file.picker_folder"))}</span>
                        </div>
                    </div>
                </div>`;
		});

		files.forEach((file) => {
			const ext = (file.extension || "").toLowerCase();
			const fileType = getFileTypeCategory(ext);
			const thumbUrl = file.thumbnailUrl || null;
			const hasThumb = file.hasThumbnail || false;
			const fileUrl = file.url;
			// Display through the proxy-proof base; selection stores the
			// portable reference in the field.
			const fileSrc = fileDisplaySrc(fileUrl);

			let thumbnailHtml = "";
			if (thumbUrl && hasThumb) {
				thumbnailHtml = `<img src="${escapeHtml(fileDisplaySrc(thumbUrl))}" alt="${escapeHtml(file.filename)}" loading="lazy">`;
			} else if (fileType === "image") {
				thumbnailHtml = `<img src="${escapeHtml(fileSrc)}" alt="${escapeHtml(file.filename)}" loading="lazy">`;
			} else {
				thumbnailHtml = `<div class="file-icon">${getFileIcon(ext)}</div>`;
			}

			gridHtml += `
                <div class="file-item" data-action="selectFileForField" data-params='{"url":"${escapeHtml(fileUrl)}","filename":"${escapeHtml(file.filename)}"}'>
                    <div class="file-thumbnail">${thumbnailHtml}</div>
                    <div class="file-info">
                        <div class="file-name" title="${escapeHtml(file.filename)}">${escapeHtml(file.filename)}</div>
                        <div class="file-meta">
                            <span class="file-type-badge ${escapeHtml(fileType)}">${escapeHtml(fileTypeLabel(fileType))}</span>
                            <span>${escapeHtml(file.sizeHuman || "")}</span>
                        </div>
                    </div>
                </div>`;
		});

		const emptyMessage = accept
			? escapeHtml(i18n.t("file.picker_none_match"))
			: escapeHtml(i18n.t("file.picker_none"));

		return `
			${accept ? `<p class="file-picker-filter">${escapeHtml(i18n.t("file.picker_filter"))} ${escapeHtml(accept)}</p>` : ""}
			${renderFilePickerPath(dir)}
                        <div class="file-picker-search">
                            <input type="text" id="file-picker-search-input" placeholder="${escapeHtml(i18n.t("files.search_placeholder"))}" data-action-input="filePickerSearchChanged">
                        </div>
                        <div class="file-picker-grid" id="file-picker-grid">
                            ${gridHtml || `<p style="padding:var(--space-16px);color:var(--color-text-light);">${emptyMessage}</p>`}
                        </div>`;
	}

	/**
	 * Path bar of the picker: uploads root plus the current subdirectory,
	 * every segment clickable. The label of the root comes from the API
	 * (files.root_label), not from a hard-coded path.
	 */
	function renderFilePickerPath(dir) {
		const rootLabel = i18n.t("files.root_label");
		const segments = dir ? dir.split("/").filter(Boolean) : [];

		let html = `<nav class="file-picker-path" aria-label="${escapeHtml(i18n.t("file.picker_path"))}">`;
		html += `<button type="button" class="file-picker-path-segment" data-action="openFilePickerDir" data-params='{"dir":""}'>${escapeHtml(rootLabel)}</button>`;

		let acc = "";
		segments.forEach((segment, index) => {
			acc = acc ? `${acc}/${segment}` : segment;
			html += `<span class="file-picker-path-separator" aria-hidden="true">/</span>`;
			if (index === segments.length - 1) {
				html += `<span class="file-picker-path-segment is-current" aria-current="true">${escapeHtml(segment)}</span>`;
			} else {
				html += `<button type="button" class="file-picker-path-segment" data-action="openFilePickerDir" data-params='{"dir":"${escapeHtml(acc)}"}'>${escapeHtml(segment)}</button>`;
			}
		});

		return html + "</nav>";
	}

	/**
	 * Navigate the picker into a subdirectory.
	 *
	 * The directory is rebuilt from folder names the API itself returned, and
	 * it is checked against the same shape the API accepts before it is sent —
	 * the containment decision stays on the server (api/files/index.php
	 * validates the shape and that the resolved path stays inside uploads).
	 */
	window.openFilePickerDir = async (dir) => {
		const candidate = String(dir || "").replace(/^\/|\/$/g, "");
		if (candidate !== "" && !/^[a-zA-Z0-9_-]+(\/[a-zA-Z0-9_-]+)*$/.test(candidate)) {
			return;
		}

		store.set("filePickerDir", candidate, { silent: true });
		const body = document.getElementById("file-picker-body");
		if (!body) return;

		body.innerHTML = await renderFilePickerBody();
	};

	const closeFilePicker = () => {
		document.getElementById("file-picker-modal")?.remove();
	};
	registerAction("closeFilePicker", closeFilePicker);

	const selectFileForField = (url, filename) => {
		// Block image picker takes priority
		const blockId = store.get("blockImageTarget");
		if (blockId) {
			store.set("blockImageTarget", null, { silent: true });
			// Find block in any editor state and re-render with new src
			for (const [editorKey, state] of Object.entries(_blockEditors)) {
				const block = state.blocks.find((b) => b.id === blockId);
				if (block) {
					_collectFromDom(state);
					block.src = url;
					_renderBlockList(editorKey, state);
					_syncBlocks(state);
					_schedulePreviewUpdate(editorKey);
					_scheduleAutosave(editorKey);
					break;
				}
			}
			closeFilePicker();
			showToast(`"${filename}" ausgewählt`, "success", 2000);
			return;
		}

		const fieldName = store.get("fileInputTarget");
		if (!fieldName) {
			closeFilePicker();
			return;
		}
		const input = document.getElementById(`field-${fieldName}`);
		if (input) {
			// Defence in depth: the list is already filtered, but a selection
			// that does not satisfy the field's accept is refused here as well.
			const accept = input.getAttribute("accept") || "";
			if (!acceptAllows(accept, filename)) {
				showToast(
					i18n.t("file.picker_reject") + " (" + accept + ")",
					"error",
					3000
				);
				return;
			}
			input.value = url;
			// Programmatic value changes don't fire input events — dispatch one
			// so the delegated preview handler (updateImageFieldPreview) runs.
			input.dispatchEvent(new Event("input", { bubbles: true }));
		}
		closeFilePicker();
		showToast(`Selected "${filename}"`, "success", 2000);
	};
	registerAction("selectFileForField", selectFileForField);
	// The init — app.js calls it in initRoutes() right after the alias
	// assignments, with the two API objects (the cut-1 host-seam idiom:
	// window.initBlueprintForm({ fieldOptionRows })). Same objects, same
	// assignment point, same semantics as the aliases themselves.
	window.initRevisionHistory = ({ blockEditorApi, pageEditorApi }) => {
		_blockEditors = blockEditorApi.state;
		_collectFromDom = blockEditorApi.collectFromDom;
		_renderBlockList = blockEditorApi.renderBlockList;
		_syncBlocks = blockEditorApi.syncBlocks;
		_schedulePreviewUpdate = pageEditorApi.schedulePreviewUpdate;
		_scheduleAutosave = pageEditorApi.scheduleAutosave;
	};

	// The one new publication — the block-editor ctx holds
	// openFilePickerModal as a bare entry, resolved at ctx-construction
	// time (blockEditorCtx in app.js).
	window.openFilePickerModal = openFilePickerModal;
})();
