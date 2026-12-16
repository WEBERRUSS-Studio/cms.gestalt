/**
 * GODFILE-22 stage 3 — File Area core (issue #164).
 *
 * The FileArea mass's core region moved verbatim out of app.js: File
 * Actions, Folder Navigation, Drag and Drop Upload, File Rename, Folder
 * Operations (473 lines @ 5 223). The 11 registry registrations ride with
 * the region — components load after app.js, so registerAction resolves at
 * module load time (the collectionActions.js load contract).
 *
 * Publications: the two the region already made (handleFileUpload,
 * handleFolderRenameKey — the assignment IS the declaration) move with it,
 * their name-keyed rows surviving. Two new ones: filesRoutePath (the
 * bulk-operations module reads it bare at call time) and
 * initFileDragAndDrop (the /files route ctx holds it as a bare entry,
 * resolved at ctx-construction time — the stage-2 fileDisplaySrc
 * precedent).
 *
 * Free variables, all window globals resolved at call time: escapeHtml,
 * icon, store, router, showToast, showLoading, hideLoading, showConfirm,
 * registerAction, window.invalidateFileUsage (the File usage section moved
 * to components/fileUsage.js, issue #167), DataTransfer (browser).
 * toggleSelectAllFiles resolves bare
 * through the bulk-operations module's publication. The one declared
 * resolution: contentArea — the way components/collectionActions.js
 * resolves it; the body line that reads it stays verbatim.
 */
(() => {
	const contentArea = document.getElementById("content-area");

	// ── File Actions ─────────────────────────────────────────

	window.handleFileUpload = async (event) => {
		const fileList = event.target.files;
		if (!fileList || fileList.length === 0) return;

		// handle multiple files
		const files = Array.from(fileList);
		const progressContainer = document.getElementById("upload-progress");
		if (progressContainer) progressContainer.innerHTML = "";

		for (const file of files) {
			// add progress bar for this file
			const progressId = "progress-" + Math.random().toString(36).substr(2, 9);
			if (progressContainer) {
				progressContainer.insertAdjacentHTML(
					"beforeend",
					`
                    <div class="upload-progress-item" id="${progressId}">
                        <span class="file-name">${escapeHtml(file.name)}</span>
                        <div class="upload-progress-bar">
                            <div class="upload-progress-bar-fill" id="${progressId}-fill"></div>
                        </div>
                        <span class="upload-progress-status" id="${progressId}-status"></span>
                    </div>`,
				);
			}

			try {
				const subdir = store.get("currentSubdir") || "/";
				const result = await store.uploadFile(
					file,
					subdir === "/" ? "" : subdir,
				);
				if (result?.success) {
					if (progressContainer) {
						const fill = document.getElementById(`${progressId}-fill`);
						const status = document.getElementById(`${progressId}-status`);
						if (fill) fill.style.width = "100%";
						if (status) {
							status.classList.add("success");
							status.innerHTML = icon("check", 18);
						}
					}
					showToast(`"${file.name}" uploaded successfully.`, "success", 1500);
				} else {
					if (progressContainer) {
						const status = document.getElementById(`${progressId}-status`);
						if (status) {
							status.classList.add("error");
							status.innerHTML = icon("x", 18);
						}
					}
					showToast(
						`"${file.name}": ${result?.message || "Upload failed."}`,
						"error",
					);
				}
			} catch (err) {
				if (progressContainer) {
					const status = document.getElementById(`${progressId}-status`);
					if (status) {
						status.classList.add("error");
						status.innerHTML = icon("x", 18);
					}
				}
				showToast(`"${file.name}": ${err.message || "Upload failed."}`, "error");
			}
		}

		// reload files in the folder the user uploaded into
		const subdir = store.get("currentSubdir");
		await store.loadFiles(subdir === "/" ? "" : subdir);
		window.invalidateFileUsage();
		router.navigate(filesRoutePath(subdir));
	};

	const deleteFile = async (filename) => {
		if (
			!(await showConfirm(
				i18n.t("confirm.delete_file").replace("{filename}", filename),
			))
		)
			return;

		showLoading();
		const subdirRaw = store.get("currentSubdir");
		const subdir = subdirRaw === "/" ? "" : subdirRaw;
		try {
			const result = await store.deleteFile(filename, subdir);
			if (result?.success) {
				window.invalidateFileUsage();
				showToast(i18n.t("toast.file_deleted"), "success");
				router.navigate(filesRoutePath(subdir));
			} else {
				showToast(result?.message || "Failed to delete file.", "error");
			}
		} finally {
			hideLoading();
		}
	};
	registerAction("deleteFile", deleteFile);

	// ── Folder Navigation ─────────────────────────────────────

	/**
	 * Route to the Files view at a given uploads subdir. The subdir rides as
	 * a query param — router.handleRoute() merges query values into the route
	 * params (a second navigate() argument would be silently dropped).
	 */
	function filesRoutePath(subdir) {
		return subdir && subdir !== "/"
			? `/files?subdir=${encodeURIComponent(subdir)}`
			: "/files";
	}

	const navigateToFolder = (subdir) => {
		router.navigate(filesRoutePath(subdir));
	};
	registerAction("navigateToFolder", navigateToFolder);

	// PANELUI-15 (issue #516): the create-folder modal joins the dialog
	// contract (QUALITY-46/52). It already has the focus-in (the name
	// input — measured); what it lacked was the Tab trap and the focus
	// return. The trap state lives at module level: the open arms it, the
	// family's close (the cancel button, the overlay's Escape, and the
	// success path all ride closeCreateFolderModal) releases and returns.
	let folderTrapRelease = null;
	let folderTrapTrigger = null;

	const armFolderTrap = (triggerEl) => {
		const modal = document.getElementById("create-folder-modal");
		if (!modal) return;
		// A navigation can remove an open modal without the close path —
		// arming again releases the previous trap so listeners never stack.
		if (folderTrapRelease) folderTrapRelease();
		folderTrapTrigger = triggerEl || document.activeElement;
		folderTrapRelease = trapDialogFocus(modal, closeCreateFolderModal);
	};

	const showCreateFolderModal = () => {
		const triggerEl = document.activeElement;
		const currentSubdir = store.get("currentSubdir") || "/";
		contentArea.insertAdjacentHTML(
			"beforeend",
			`
            <div class="modal-overlay" id="create-folder-modal">
                <div class="modal" style="max-width:400px;">
                    <div class="modal-header">
                        <h3>${escapeHtml(i18n.t("heading.create_folder"))}</h3>
                        <button class="modal-close" data-action="closeCreateFolderModal" title="${escapeHtml(i18n.t("action.cancel"))}">&times;</button>
                    </div>
                    <div class="modal-body">
                        <div class="form-field">
                            <label>${escapeHtml(i18n.t("folder.name"))}</label>
                            <input type="text" id="new-folder-name" placeholder="${escapeHtml(i18n.t("folder.name"))}" autofocus>
                        </div>
                        ${
																									currentSubdir === "/"
																										? ""
																										: `<div class="form-field">
                            <label>${escapeHtml(i18n.t("folder.parent"))}</label>
                            <input type="text" id="create-folder-parent" value="${escapeHtml(currentSubdir)}" readonly>
                        </div>`
																								}
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-outline" data-action="closeCreateFolderModal">${escapeHtml(i18n.t("action.cancel"))}</button>
                        <button class="btn btn-primary" data-action="createFolder">${escapeHtml(i18n.t("folder.create_btn"))}</button>
                    </div>
                </div>
            </div>`,
		);
		const input = document.getElementById("new-folder-name");
		if (input) input.focus();
		armFolderTrap(triggerEl);
	};
	registerAction("showCreateFolderModal", showCreateFolderModal);

	const closeCreateFolderModal = () => {
		document.getElementById("create-folder-modal")?.remove();
		// PANELUI-15: the trap releases and the focus returns (the cleanup
		// arrangement of the persistent dialogs — dialogs.js showConfirm).
		if (folderTrapRelease) {
			folderTrapRelease();
			folderTrapRelease = null;
		}
		if (folderTrapTrigger && document.contains(folderTrapTrigger)) {
			folderTrapTrigger.focus();
		}
		folderTrapTrigger = null;
	};
	registerAction("closeCreateFolderModal", closeCreateFolderModal);

	const createFolder = async () => {
		const nameInput = document.getElementById("new-folder-name");
		if (!nameInput) return;
		const name = nameInput.value.trim();
		if (!name) {
			showToast(i18n.t("toast.folder_name_required"), "error");
			return;
		}
		const parentInput = document.getElementById("create-folder-parent");
		const subdir = parentInput ? parentInput.value : "";

		showLoading();
		try {
			const result = await store.createFolder(name, subdir);
			if (result?.success) {
				showToast(i18n.t("toast.folder_created"), "success");
				closeCreateFolderModal();
				router.navigate(filesRoutePath(subdir));
			} else {
				showToast(result?.message || i18n.t("toast.folder_create_failed"), "error");
			}
		} finally {
			hideLoading();
		}
	};
	registerAction("createFolder", createFolder);

	// ── Drag and Drop Upload ───────────────────────────────────
	// Named distinctly from the blueprint field-reordering initDragAndDrop()
	// further below — two functions sharing that name in this scope meant the
	// second declaration silently won and this one never ran.

	function initFileDragAndDrop() {
		const dropZone = document.getElementById("file-drop-zone");
		if (!dropZone) return;

		// CSP blocks inline onchange="" attributes, so the file input's change
		// event (native file picker, opened via the dropzone's click handler)
		// is wired up here instead.
		const fileInput = document.getElementById("file-upload-input");
		if (fileInput) {
			fileInput.addEventListener("change", handleFileUpload);
		}

		const selectAll = document.getElementById("select-all-files");
		if (selectAll) {
			selectAll.addEventListener("change", () =>
				toggleSelectAllFiles(selectAll.checked),
			);
		}

		const handleDragOver = (e) => {
			e.preventDefault();
			e.stopPropagation();
			dropZone.classList.add("drop-zone--active");
		};

		const handleDragLeave = (e) => {
			e.preventDefault();
			e.stopPropagation();
			dropZone.classList.remove("drop-zone--active");
		};

		const handleDrop = (e) => {
			e.preventDefault();
			e.stopPropagation();
			dropZone.classList.remove("drop-zone--active");

			const files = Array.from(e.dataTransfer.files);
			if (files.length === 0) return;

			// simulate file input change event
			const fileInput = document.getElementById("file-upload-input");
			if (fileInput) {
				const dataTransfer = new DataTransfer();
				files.forEach((f) => dataTransfer.items.add(f));
				fileInput.files = dataTransfer.files;
				handleFileUpload({ target: fileInput });
			}
		};

		dropZone.addEventListener("dragover", handleDragOver);
		dropZone.addEventListener("dragleave", handleDragLeave);
		dropZone.addEventListener("drop", handleDrop);

		// also handle drag on the entire content area
		const contentArea = document.getElementById("content-area");
		if (contentArea) {
			contentArea.addEventListener("dragover", (e) => {
				e.preventDefault();
				dropZone.classList.add("drop-zone--active");
			});
			contentArea.addEventListener("dragleave", (e) => {
				e.preventDefault();
				dropZone.classList.remove("drop-zone--active");
			});
			contentArea.addEventListener("drop", (e) => {
				e.preventDefault();
				dropZone.classList.remove("drop-zone--active");
				const files = Array.from(e.dataTransfer.files);
				if (files.length === 0) return;
				const fileInput = document.getElementById("file-upload-input");
				if (fileInput) {
					const dataTransfer = new DataTransfer();
					files.forEach((f) => dataTransfer.items.add(f));
					fileInput.files = dataTransfer.files;
					handleFileUpload({ target: fileInput });
				}
			});
		}
	}

	// ── File Rename ────────────────────────────────────────────

	const startRename = (filename, btn) => {
		const fileItem = btn.closest(".file-item");
		const nameEl = fileItem.querySelector(".file-name");
		const currentName = filename;

		// replace name with input
		nameEl.innerHTML = `<input type="text" class="rename-input" value="${escapeHtml(currentName)}" id="rename-input-${escapeHtml(currentName)}">`;
		const input = document.getElementById(
			`rename-input-${escapeHtml(currentName)}`,
		);
		input.focus();
		input.select();

		// hide rename button, show save/cancel
		btn.style.display = "none";
		const actionsDiv = fileItem.querySelector(".file-actions");
		actionsDiv.insertAdjacentHTML(
			"beforeend",
			`
            <button class="btn-copy" data-action="confirmRename" data-params='{"raw":"${escapeHtml(currentName)}"}' title="Save">
                ${icon("check", 18)}
            </button>
            <button class="btn-icon btn-danger" data-action="cancelRename" data-params='{"raw":"${escapeHtml(currentName)}"}' title="Cancel">
                ${icon("x", 18)}
            </button>`,
		);

		// handle enter key
		input.addEventListener("keydown", (e) => {
			if (e.key === "Enter") {
				confirmRename(currentName, currentName);
			} else if (e.key === "Escape") {
				cancelRename(currentName);
			}
		});
	};
	registerAction("startRename", startRename);

	const confirmRename = async (originalName, _placeholder) => {
		const input = document.getElementById(
			`rename-input-${escapeHtml(originalName)}`,
		);
		if (!input) return;

		const newName = input.value.trim();
		if (!newName) {
			showToast(i18n.t("toast.filename_cannot_be_empty"), "error");
			return;
		}
		if (newName === originalName) {
			cancelRename(originalName);
			return;
		}

		showLoading();
		const subdirRaw = store.get("currentSubdir");
		const subdir = subdirRaw === "/" ? "" : subdirRaw;
		try {
			const result = await store.renameFile(originalName, newName, subdir);
			if (result?.success) {
				window.invalidateFileUsage();
				showToast(i18n.t("toast.file_renamed", { filename: newName }), "success");
				router.navigate(filesRoutePath(subdir));
			} else {
				showToast(result?.message || "Rename failed.", "error");
				cancelRename(originalName);
			}
		} finally {
			hideLoading();
		}
	};
	registerAction("confirmRename", confirmRename);

	const cancelRename = (_filename) => {
		router.navigate(filesRoutePath(store.get("currentSubdir")));
	};
	registerAction("cancelRename", cancelRename);

	// ── Folder Operations ──────────────────────────────────────

	const startFolderRename = (folderPath, currentName) => {
		const folderName = folderPath.includes("/")
			? folderPath.substring(folderPath.lastIndexOf("/") + 1)
			: folderPath;
		const parentDir = folderPath.includes("/")
			? folderPath.substring(0, folderPath.lastIndexOf("/"))
			: "";

		const folderEl = document.querySelector(
			`.folder-item[data-folder-name="${folderName.toLowerCase()}"]`,
		);
		if (!folderEl) return;

		const nameEl = folderEl.querySelector(".file-name");
		if (!nameEl) return;

		nameEl.innerHTML = `<input type="text" class="rename-input" id="folder-rename-input" value="${escapeHtml(currentName)}">`;
		const input = folderEl.querySelector("#folder-rename-input");
		if (input) {
			// Bound directly (not inline onkeydown= — the CSP blocks those).
			input.addEventListener("keydown", (e) =>
				handleFolderRenameKey(e, folderPath),
			);
			input.focus();
			input.select();
		}

		const actionsEl = folderEl.querySelector(".folder-actions");
		if (actionsEl) {
			// PANELUI-14 (issue #514): the bilingual module's buttons come
			// from the catalog — hardcoding one language made the other
			// always wrong.
			actionsEl.innerHTML = `
                <button class="btn btn-sm btn-primary" data-action="confirmFolderRename" data-params='{"raw":"${escapeHtml(folderPath)}"}'>${escapeHtml(i18n.t("action.save"))}</button>
                <button class="btn btn-sm btn-outline" data-action="router.navigate" data-params='{"url":"/files${parentDir ? "?subdir=" + encodeURIComponent(parentDir) : ""}"}'>${escapeHtml(i18n.t("action.cancel"))}</button>
            `;
		}
	};
	registerAction("startFolderRename", startFolderRename);

	window.handleFolderRenameKey = (e, folderPath) => {
		if (e.key === "Enter") {
			e.preventDefault();
			confirmFolderRename(folderPath);
		} else if (e.key === "Escape") {
			const parentDir = folderPath.includes("/")
				? folderPath.substring(0, folderPath.lastIndexOf("/"))
				: "";
			router.navigate(filesRoutePath(parentDir));
		}
	};

	const confirmFolderRename = async (folderPath) => {
		const input = document.getElementById("folder-rename-input");
		if (!input) return;

		const newName = input.value.trim();
		if (!newName) {
			showToast(i18n.t("toast.folder_name_cannot_be_empty"), "error");
			return;
		}

		showLoading();
		try {
			const result = await store.renameFolder(folderPath, newName);
			if (result?.success) {
				window.invalidateFileUsage();
				showToast(i18n.t("toast.folder_renamed", { name: newName }), "success");
				const parentDir = folderPath.includes("/")
					? folderPath.substring(0, folderPath.lastIndexOf("/"))
					: "";
				router.navigate(
					"/files" + (parentDir ? `?subdir=${encodeURIComponent(parentDir)}` : ""),
				);
			} else {
				showToast(result?.message || "Failed to rename folder.", "error");
			}
		} catch {
			showToast(i18n.t("toast.failed_rename_folder"), "error");
		} finally {
			hideLoading();
		}
	};
	registerAction("confirmFolderRename", confirmFolderRename);

	const deleteFolder = async (folderPath) => {
		const folderName = folderPath.includes("/")
			? folderPath.substring(folderPath.lastIndexOf("/") + 1)
			: folderPath;
		if (
			!(await showConfirm(
				i18n.t("confirm.delete_folder_contents", { name: folderName }),
			))
		)
			return;

		showLoading();
		try {
			const result = await store.deleteFolder(folderPath, true);
			if (result?.success) {
				window.invalidateFileUsage();
				showToast(i18n.t("toast.folder_deleted"), "success");
				const parentDir = folderPath.includes("/")
					? folderPath.substring(0, folderPath.lastIndexOf("/"))
					: "";
				router.navigate(
					"/files" + (parentDir ? `?subdir=${encodeURIComponent(parentDir)}` : ""),
				);
			} else {
				showToast(result?.message || "Failed to delete folder.", "error");
			}
		} catch {
			showToast(i18n.t("toast.failed_delete_folder"), "error");
		} finally {
			hideLoading();
		}
	};
	registerAction("deleteFolder", deleteFolder);
	// The two new publications — the region's names the host reaches from
	// outside (measured: filesRoutePath is read only by the bulk-operations
	// module; initFileDragAndDrop only by the /files route ctx).
	window.filesRoutePath = filesRoutePath;
	window.initFileDragAndDrop = initFileDragAndDrop;
})();
