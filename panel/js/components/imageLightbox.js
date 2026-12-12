/**
 * GODFILE-22 stage 3 — the Image Lightbox (issue #169).
 *
 * The Image Lightbox region moved verbatim out of app.js (125 lines @
 * 4 278): the viewer the file grid's image thumbnails open — stepping,
 * the focus trap, the focus return to the opening control (QUALITY-52
 * waves B/C). The three registry registrations ride with the region —
 * components load after app.js, so registerAction resolves at module load
 * time (the collectionActions.js load contract).
 *
 * Publications: navigateLightbox + closeLightbox — the keyboard-shortcuts
 * ctx holds both as bare entries, resolved at ctx-construction time (the
 * stage-2 fileDisplaySrc precedent). setLightboxImages is new: the /files
 * route ctx's setter used to close over the region's lightboxImages let —
 * the state moved into this module, so the setter publishes and the ctx
 * entry late-binds to it (the one declared adaptation, in app.js — the
 * region body itself is byte-identical).
 *
 * Free variables, all window globals resolved at call time: escapeHtml,
 * i18n, icon, registerAction, fileDisplaySrc (components/utilities.js),
 * trapDialogFocus (components/dialogs.js). The one declared resolution:
 * contentArea — the way components/fileArea.js resolves it; the body line
 * that reads it stays verbatim.
 */
(() => {
	const contentArea = document.getElementById("content-area");

	// ── Image Lightbox ─────────────────────────────────────────

	// Images shown in the currently rendered file grid, and the index of the
	// one the lightbox has open — lets ArrowLeft/ArrowRight step through them.
	let lightboxImages = [];
	let lightboxIndex = -1;
	// The control that opened the lightbox — close hands focus back to it
	// (QUALITY-52 wave B: without this, closing dropped focus to <body>).
	let lightboxTrigger = null;

	function renderLightboxContent(index) {
		const item = lightboxImages[index];
		if (!item) return;
		lightboxIndex = index;
		const hasMultiple = lightboxImages.length > 1;

		const lightbox = document.querySelector("#image-lightbox .lightbox");
		if (!lightbox) return;

		// The innerHTML swap below destroys the focused control — remember
		// which viewer control had focus (close / prev / next) and hand it
		// back after the re-render, so stepping through images with the
		// arrows or the nav buttons never drops focus to <body> (QUALITY-52
		// wave B — the same focus-management class as open/close).
		const active = document.activeElement;
		const refocusClass =
			active && active !== document.body && lightbox.contains(active)
				? ["lightbox-close", "lightbox-prev", "lightbox-next"].find((c) =>
						active.classList.contains(c),
					)
				: null;

		lightbox.innerHTML = `
            <button class="lightbox-close" data-action="closeLightbox" aria-label="${escapeHtml(i18n.t("media.close_lightbox"))}" title="${escapeHtml(i18n.t("media.close_lightbox"))}">
                ${icon("x", 18)}
            </button>
            ${
													hasMultiple
														? `<button class="lightbox-nav lightbox-prev" data-action="navigateLightbox" data-params='{"raw":-1}' aria-label="${escapeHtml(i18n.t("media.previous_image"))}" title="${escapeHtml(i18n.t("media.previous_image"))}">
                    ${icon("chevron-left", 20)}
                </button>
                <button class="lightbox-nav lightbox-next" data-action="navigateLightbox" data-params='{"raw":1}' aria-label="${escapeHtml(i18n.t("media.next_image"))}" title="${escapeHtml(i18n.t("media.next_image"))}">
                    ${icon("chevron-right", 20)}
                </button>`
														: ""
												}
            <div class="lightbox-image-container">
                <img src="${escapeHtml(fileDisplaySrc(item.url))}" alt="${escapeHtml(item.filename)}" id="lightbox-image">
            </div>
            <div class="lightbox-metadata">
                <div class="lightbox-filename">${escapeHtml(item.filename)}</div>
                <div class="lightbox-details">
                    ${item.size ? `<span>Size: ${escapeHtml(item.size)}</span>` : ""}
                    ${item.type ? `<span>Type: ${escapeHtml(item.type)}</span>` : ""}
                    ${item.date ? `<span>Date: ${escapeHtml(item.date)}</span>` : ""}
                    ${hasMultiple ? `<span>${index + 1} / ${lightboxImages.length}</span>` : ""}
                </div>
                <div class="lightbox-actions">
                    <button class="btn btn-sm btn-outline" data-action="copyUrl" data-params='{"url":"${escapeHtml(item.url)}"}'>
                        ${icon("copy", 14)}
                        Copy URL
                    </button>
                </div>
            </div>`;

		if (refocusClass) lightbox.querySelector("." + refocusClass)?.focus();
	}

	// The lightbox's active trap release, so closeLightbox releases it and a
	// second open never stacks a second listener (QUALITY-52 wave C).
	let lightboxTrapRelease = null;

	const openImageLightbox = (index, triggerEl) => {
		if (!lightboxImages[index]) return;
		lightboxTrigger = triggerEl || null;
		contentArea.insertAdjacentHTML(
			"beforeend",
			`
            <div class="modal-overlay" id="image-lightbox" data-action="closeLightbox">
                <div class="lightbox"></div>
            </div>`,
		);
		renderLightboxContent(index);
		// Focus enters the viewer: the close button is the first stop, so a
		// keyboard user lands inside the dialog instead of still standing on
		// the thumbnail (QUALITY-52 wave B).
		document.querySelector("#image-lightbox .lightbox-close")?.focus();
		// Tab cycles inside the viewer (QUALITY-52 wave C — measured: past the
		// copy-URL button Tab walked out to the page behind the overlay). The
		// trap's Escape routes through closeLightbox; its capture-phase listener
		// runs before the global Escape handler, so the close path stays single.
		// A release left over from an overlay wiped by another path (a route
		// re-render) is replaced here — one live trap, ever.
		if (lightboxTrapRelease) {
			lightboxTrapRelease();
			lightboxTrapRelease = null;
		}
		const overlay = document.getElementById("image-lightbox");
		if (overlay) lightboxTrapRelease = trapDialogFocus(overlay, closeLightbox);
	};
	registerAction("openImageLightbox", openImageLightbox);

	const navigateLightbox = (direction) => {
		if (lightboxImages.length === 0) return;
		const next =
			(lightboxIndex + direction + lightboxImages.length) % lightboxImages.length;
		renderLightboxContent(next);
	};
	registerAction("navigateLightbox", navigateLightbox);

	const closeLightbox = () => {
		if (lightboxTrapRelease) {
			lightboxTrapRelease();
			lightboxTrapRelease = null;
		}
		document.getElementById("image-lightbox")?.remove();
		lightboxIndex = -1;
		// Focus returns to the control that opened the viewer, when that
		// control is still on screen.
		if (lightboxTrigger && document.contains(lightboxTrigger)) {
			lightboxTrigger.focus();
		}
		lightboxTrigger = null;
	};
	registerAction("closeLightbox", closeLightbox);
	// The three publications — navigateLightbox + closeLightbox for the
	// keyboard-shortcuts ctx's bare entries (resolved at ctx-construction
	// time); setLightboxImages for the /files route ctx's setter (the state
	// lives in this module now).
	window.navigateLightbox = navigateLightbox;
	window.closeLightbox = closeLightbox;
	window.setLightboxImages = (images) => {
		lightboxImages = images;
	};
})();
