/**
 * /files — the file manager view (QUALITY-02, first cut).
 *
 * Moved verbatim out of the app.js IIFE (registration at the old line
 * 850) on 2026-12-06. The handler body is the moved code; the one adapted
 * seam is the lightbox image list: it is computed into a local, handed to
 * app.js through setLightboxImages() (the lightbox subsystem reads that
 * state from app.js), and the index lookup reads the local — the same
 * value the closure variable held before. Characterized by
 * tests/panelFilesRoute.test.js, written against this seam before the move.
 *
 * register(router, ctx) — the route's dependency closure arrives injected;
 * app.js assembles it where the registration used to live. No build step:
 * the browser loads this module with a dynamic import() awaited inside
 * initRoutes(), and the panel CSP (script-src 'self' 'nonce-…') covers the
 * same-origin module fetch.
 */

export function register(router, ctx) {
	const {
		store,
		i18n,
		icon,
		escapeHtml,
		safeRender,
		pageTitle,
		contentArea,
		setActiveNav,
		setBreadcrumbs,
		getFileTypeCategory,
		fileDisplaySrc,
		getFileIcon,
		fileTypeLabel,
		applyFileFilters,
		initFileDragAndDrop,
		decorateFileUsage,
		setLightboxImages,
	} = ctx;	router.register("/files", async (params = {}) => {
		if (!store.can("file.view")) {
			pageTitle.textContent = i18n.t("page.access_denied");
			contentArea.innerHTML =
				'<p class="text-center">You do not have permission to view files.</p>';
			return;
		}
		setActiveNav("files");
		pageTitle.textContent = i18n.t("page.files");
		setBreadcrumbs([]);
		// subdir arrives as a query param ("/files?subdir=work") from folder
		// navigation; a plain "/files" always resets to the root listing.
		await store.loadFiles(params.subdir || "");

		const files = store.get("files") || [];
		const folders = store.get("folders") || [];
		const currentSubdir = store.get("currentSubdir") || "/";

		// reset bulk selection state
		store.set("selectedFiles", [], { silent: true });

		// Build the image list for lightbox keyboard navigation (arrow left/right)
		const lightboxList = files
			.filter(
				(f) => getFileTypeCategory((f.extension || "").toLowerCase()) === "image",
			)
			.map((f) => ({
				url: f.url,
				filename: f.filename,
				size: f.sizeHuman || "",
				type: f.type || "",
				date: f.date || "",
			}));
		setLightboxImages(lightboxList);

		// The count covers everything in the current directory (files and
		// folders) — "(2)" next to three visible cards reads as a bug. It hangs on
		// the current breadcrumb item now: the heading said "Uploads" and the
		// breadcrumb root said "Uploads", so the number doubled a word instead of
		// saying something. The heading keeps it for screen readers (sr-only).
		const headingCount = files.length + folders.length;
		const countHtml = `<span class="breadcrumb-count">(${headingCount})</span>`;

		// build breadcrumb path segments
		let breadcrumbHtml = "";
		if (currentSubdir === "/") {
			breadcrumbHtml = `<span class="breadcrumb-item">${escapeHtml(i18n.t("files.root_label"))}${countHtml}</span>`;
		} else {
			const parts = currentSubdir.split("/");
			breadcrumbHtml = `<a href="#" class="breadcrumb-item" data-action="navigateToFolder" data-params='{"path":""}'>${escapeHtml(i18n.t("files.root_label"))}</a>`;
			let pathSoFar = "";
			for (let i = 0; i < parts.length; i++) {
				pathSoFar += (pathSoFar ? "/" : "") + parts[i];
				const isLast = i === parts.length - 1;
				if (isLast) {
					breadcrumbHtml += `<span class="breadcrumb-sep">›</span><span class="breadcrumb-item breadcrumb-current">${escapeHtml(parts[i])}${countHtml}</span>`;
				} else {
					breadcrumbHtml += `<span class="breadcrumb-sep">›</span><a href="#" class="breadcrumb-item" data-action="navigateToFolder" data-params='{"path":"${escapeHtml(pathSoFar)}"}'>${escapeHtml(parts[i])}</a>`;
				}
			}
		}

		let html = `
            <div class="file-browser-header">
                <h3 class="sr-only" data-i18n="heading.uploads" data-i18n-params='{"count":${headingCount}}'>${escapeHtml(i18n.t("heading.uploads", { count: headingCount }))}</h3>
                <div class="file-search">
                    ${icon("search", 18, { class: "search-icon" })}
                    <input type="text" id="file-search-input" data-i18n-attr="placeholder:files.search_placeholder" placeholder="${escapeHtml(i18n.t("files.search_placeholder"))}" aria-label="${escapeHtml(i18n.t("files.search_placeholder"))}">
                </div>
                <div style="display:flex;gap:var(--space-8px);align-items:center;">
                    ${
						store.can("file.create")
							? `<button class="btn btn-sm btn-outline" data-action="showCreateFolderModal" title="${escapeHtml(i18n.t("folder.create"))}">
                        ${icon("folder-plus", 16)}${escapeHtml(i18n.t("folder.create"))}
                    </button>`
							: ""
						}
                    ${
						store.can("file.edit") && files.length > 0
							? `<div class="select-all-wrapper">
                        <input type="checkbox" id="select-all-files">
                        <label for="select-all-files">${escapeHtml(i18n.t("bulk.select_all"))}</label>
                    </div>`
							: ""
						}
                    ${
						store.can("file.create")
							? `<input type="file" id="file-upload-input" style="display:none;" multiple>`
							: ""
						}
                </div>
            </div>`;

		// folder breadcrumb navigation
		html += `<div class="folder-breadcrumb">${breadcrumbHtml}</div>`;

		// usage filter: orphan = uploaded, referenced by nothing any more
		html += `
			<div class="usage-toolbar">
				<label class="usage-filter"><input type="checkbox" id="orphans-only"> ${escapeHtml(i18n.t("files.orphans_only"))} <span class="usage-filter-count" id="orphans-count"></span></label>
			</div>`;

		// drag-and-drop zone — only with upload permission: for read-only
		// roles a dropzone is a dead affordance (click and drop do nothing).
		// A <button>, not a div: the div was unreachable by keyboard, so the
		// upload path had no keyboard entry at all (QUALITY-52 wave B). The
		// CSS reset in phases.css keeps the look; the drag bindings key off
		// the id and are element-agnostic.
		if (store.can("file.create")) {
			if (files.length === 0 && folders.length === 0) {
				html += `
                <button type="button" class="drop-zone" id="file-drop-zone" data-action="manual:triggerFileUpload">
                    ${icon("upload", 24)}
                    <p>${escapeHtml(i18n.t("upload.drop_files"))}</p>
                </button>`;
			} else {
				html += `
                <button type="button" class="drop-zone drop-zone--compact" id="file-drop-zone" data-action="manual:triggerFileUpload">
                    ${icon("upload", 20)}
                    <p>${escapeHtml(i18n.t("upload.drop_files_compact"))}</p>
                </button>`;
			}
		}

		// upload progress container
		html += '<div class="upload-progress" id="upload-progress"></div>';

		// Floating bulk bar for file selection — updateBulkActionBar() fills it;
		// hidden while empty via CSS :empty. Was never rendered before, so file
		// bulk actions (Copy URLs / Delete Selected) had no UI at all.
		html += '<div class="bulk-action-bar" id="bulk-action-bar"></div>';

		if (files.length === 0 && folders.length === 0) {
			html += `
                <div class="empty-state">
                    ${icon("image", 48)}
                    <h3 data-i18n="heading.no_files">No files yet</h3>
                    <p data-i18n="heading.no_files_desc">Upload images, documents, and other files to your media library.</p>
                </div>`;
		} else {
			html += '<div class="file-grid" id="file-grid">';

			// render folders first
			folders.forEach((folder) => {
				const folderPath =
					currentSubdir === "/" ? folder.name : currentSubdir + "/" + folder.name;
				html += `
                    <div class="folder-item" data-folder-name="${escapeHtml(folder.name).toLowerCase()}">
                        <div class="folder-icon" data-action="navigateToFolder" data-params='{"raw":"${escapeHtml(folderPath)}"}' style="cursor:pointer;">
                            ${icon("folder", 18)}
                        </div>
                        <div class="file-info" data-action="navigateToFolder" data-params='{"raw":"${escapeHtml(folderPath)}"}' style="cursor:pointer;">
                            <div class="file-name">${escapeHtml(folder.name)}</div>
                            <div class="file-meta">
                                <span class="folder-badge">${escapeHtml(i18n.t("files.folder_badge"))}</span>
                                <span>${escapeHtml(folder.modifiedHuman || "")}</span>
                            </div>
                        </div>
                        ${
																									store.can("file.edit")
																										? `<div class="folder-actions">
                            <button class="btn btn-sm btn-outline btn-rename" data-action="startFolderRename" data-params='{"folderPath":"${escapeHtml(folderPath)}","folderName":"${escapeHtml(folder.name)}"}' title="${escapeHtml(i18n.t("folder.rename_title"))}">
                                ${icon("pencil", 14)}
                            </button>
                            <button class="btn btn-sm btn-danger" data-action="deleteFolder" data-params='{"folderPath":"${escapeHtml(folderPath)}"}' title="${escapeHtml(i18n.t("folder.delete_title"))}">
                                ${icon("trash-2", 14)}
                            </button>
                        </div>`
																										: ""
																								}
                    </div>`;
			});

			// render files
			files.forEach((file) => {
				const ext = (file.extension || "").toLowerCase();
				const fileType = getFileTypeCategory(ext);
				const thumbUrl = file.thumbnailUrl || null;
				const hasThumb = file.hasThumbnail || false;
				const fileUrl = file.url;
				// Display URLs resolve against the panel's proxy-proof base;
				// copyUrl and field insertion keep the portable file.url.
				const fileSrc = fileDisplaySrc(fileUrl);

				let thumbnailHtml = "";
				if (thumbUrl && hasThumb) {
					thumbnailHtml = `<img src="${escapeHtml(fileDisplaySrc(thumbUrl))}" alt="${escapeHtml(file.filename)}" loading="lazy">`;
				} else if (fileType === "image") {
					thumbnailHtml = `<img src="${escapeHtml(fileSrc)}" alt="${escapeHtml(file.filename)}" loading="lazy">`;
				} else {
					thumbnailHtml = `<div class="file-icon">${getFileIcon(ext)}</div>`;
				}

				const lightboxIndex =
					fileType === "image"
						? lightboxList.findIndex((img) => img.url === fileUrl)
						: -1;

				html += `
                    <div class="file-item" data-filename="${escapeHtml(file.filename).toLowerCase()}">
                        ${store.can("file.edit") ? `<input type="checkbox" class="file-checkbox" data-filename="${escapeHtml(file.filename)}" data-action-change="fileCheckboxChanged" data-params='{"raw":"${escapeHtml(file.filename)}"}' aria-label="${escapeHtml(i18n.t("files.select_file", { name: file.filename }))}">` : ""}
                        ${fileType === "image" ? `<button type="button" class="file-thumbnail" data-action="openImageLightbox" data-params='{"raw":${lightboxIndex}}' aria-label="${escapeHtml(i18n.t("files.open_image_preview", { name: file.filename }))}">${thumbnailHtml}</button>` : `<div class="file-thumbnail">${thumbnailHtml}</div>`}
                        <div class="file-info">
                            <div class="file-name" title="${escapeHtml(file.filename)}">${escapeHtml(file.filename)}</div>
                            <div class="file-meta">
                                <span class="file-type-badge ${escapeHtml(fileType)}">${escapeHtml(fileTypeLabel(fileType))}</span>
                                <span>${escapeHtml(file.sizeHuman || "")}</span>
                                <span class="usage-badge" data-usage-badge="${escapeHtml(file.filename)}" title="${escapeHtml(i18n.t("files.usage_title"))}"></span>
                            </div>
                        </div>
                        <div class="file-actions">
                            <button class="btn-icon-min" data-action="showFileUsage" data-params='{"file":"${escapeHtml(file.filename)}"}' title="${escapeHtml(i18n.t("files.usage_title"))}">
                                ${icon("link", 14)}
                            </button>
                            <button class="btn-copy btn-icon-min" data-action="copyUrl" data-params='{"url":"${escapeHtml(fileUrl)}"}' title="${escapeHtml(i18n.t("files.copy_url"))}">
                                ${icon("copy", 14)}
                            </button>
                            ${
																													store.can("file.edit")
																														? `<button class="btn-rename btn-icon-min" data-action="startRename" data-params='{"filename":"${escapeHtml(file.filename)}"}' title="${escapeHtml(i18n.t("files.rename_title"))}">
                                ${icon("pencil", 14)}
                            </button>`
																														: ""
																												}
                            ${
																													store.can("file.delete")
																														? `<button class="btn-icon btn-icon-min btn-danger" data-action="deleteFile" data-params='{"raw":"${escapeHtml(file.filename)}"}' title="${escapeHtml(i18n.t("action.delete"))}">
                                ${icon("trash-2", 14)}
                            </button>`
																														: ""
																												}
                        </div>
                    </div>`;
			});
			html += "</div>";
		}

		// Feedback when search/filters hide everything — an empty grid with
		// no word about why reads as "my files are gone".
		html += `<div class="files-filter-empty" id="files-filter-empty" hidden>${escapeHtml(i18n.t("files.no_results"))}</div>`;

		safeRender(contentArea, html);

		// attach search handler
		const searchInput = document.getElementById("file-search-input");
		if (searchInput) {
			searchInput.addEventListener("input", applyFileFilters);
		}

		// attach drag-and-drop handlers
		initFileDragAndDrop();
		decorateFileUsage();
	});
	}
