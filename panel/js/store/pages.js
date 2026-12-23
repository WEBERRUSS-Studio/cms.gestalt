/**
 * The Pages domain of the Store — loadPages, loadPage, createPage, updatePage, deletePage (QUALITY-43).
 *
 * Moved verbatim from store.js (180-277); the façade keeps the class core
 * (state map, permissions, subscribe/notify) and the load contract. Browser:
 * panel/index.php loads this file as a classic <script> right after store.js —
 * the bare `Store` below is the class declaration in store.js, a global
 * lexical binding shared across classic scripts. Jest: store.js requires this
 * file after publishing the class as globalThis.Store. Either way the methods
 * land on Store.prototype — same class, same singleton, same subscription
 * semantics; store.js keeps the import path.
 */

Object.assign(Store.prototype, {
	async loadPages() {
		this.update({ loading: true, error: null });

		try {
			const res = await api.getPages(this.state.currentLocale);
			if (res.success) {
				this.update({ pages: res.data?.pages || [], loading: false });
			} else {
				this.update({ error: res.message, loading: false });
			}
		} catch (err) {
			this.update({ error: err.message, loading: false });
		}
	},

	async loadPage(slug) {
		this.update({ loading: true, error: null });

		try {
			const res = await api.getPage(slug, this.state.currentLocale);
			if (res.success) {
				this.update({ currentPage: res.data, loading: false });
				return res.data;
			}
			const notFound = res.status === 404 || res.message === "page not found.";
			this.update({
				currentPage: null,
				error: notFound ? null : res.message,
				loading: false,
			});
			return null;
		} catch (err) {
			this.update({
				currentPage: null,
				error: err.status === 404 ? null : err.message,
				loading: false,
			});
			return null;
		}
	},

	async createPage(data) {
		this.update({ loading: true, error: null });

		try {
			// Ensure all required fields are sent to the API endpoint
			const payload = {
				slug: data.slug || "",
				title: data.title || data.slug || "",
				content: data.content || "",
				template: data.template || "default",
				locale: this.state.currentLocale || undefined,
			};

			const res = await api.createPage(payload);
			if (res.success) {
				await this.loadPages();
				this.set("loading", false);
				return res;
			}
			this.update({ error: res.message, loading: false });
			return { success: false, message: res.message || "Unknown error" };
		} catch (err) {
			this.update({ error: err.message, loading: false });
			return { success: false, message: err.message };
		}
	},

	async updatePage(slug, data) {
		this.update({ loading: true, error: null });

		try {
			const payload = {
				...data,
				locale: this.state.currentLocale || undefined,
			};
			// Decision 0063: the page write door carries the same precondition
			// as entries — explicit saves AND the block editor's autosave ride
			// this one seam; the claim itself lives on the Store façade.
			this._versionClaimPayload(payload, this.state.currentPage);
			const res = await api.updatePage(slug, payload);
			if (res.success) {
				// The next autosave claims the state THIS save produced.
				this._refreshVersionClaim("currentPage", res.data);
				await this.loadPages();
				this.set("loading", false);
				return res;
			}
			this.update({ error: res.message, loading: false });
			return { success: false, message: res.message || "Unknown error" };
		} catch (err) {
			// Decision 0063: a conflict rides through with its payload — the
			// save flow needs it to offer the dialog (Store::_saveFailure).
			return this._saveFailure(err);
		}
	},

	async deletePage(slug, locale = null) {
		this.update({ loading: true, error: null });

		try {
			const res = await api.deletePage(slug, locale);
			if (res.success) {
				await this.loadPages();
				this.set("loading", false);
				return res;
			}
			this.update({ error: res.message, loading: false });
			return { success: false, message: res.message || "Unknown error" };
		} catch (err) {
			this.update({ error: err.message, loading: false });
			return { success: false, message: err.message };
		}
	},
});
