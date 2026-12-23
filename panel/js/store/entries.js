/**
 * The Entries domain of the Store — loadEntries, loadEntry, createEntry, updateEntry, deleteEntry, duplicateEntry (QUALITY-43).
 *
 * Moved verbatim from store.js (586-786 + 897-936 (the two ── Entries ── sections)); the façade keeps the class core
 * (state map, permissions, subscribe/notify) and the load contract. Browser:
 * panel/index.php loads this file as a classic <script> right after store.js —
 * the bare `Store` below is the class declaration in store.js, a global
 * lexical binding shared across classic scripts. Jest: store.js requires this
 * file after publishing the class as globalThis.Store. Either way the methods
 * land on Store.prototype — same class, same singleton, same subscription
 * semantics; store.js keeps the import path.
 */

Object.assign(Store.prototype, {
	async loadEntries(collectionName) {
		this.update({ loading: true, error: null });

		try {
			const res = await api.getEntries(collectionName, this.state.currentLocale);
			if (res.success) {
				this.update({
					entries: res.data?.entries || [],
					loading: false,
				});
				return res.data?.entries || [];
			}
			this.update({ error: res.message, loading: false });
		} catch (err) {
			this.update({ error: err.message, loading: false });
		}
		return [];
	},

	/**
	 * Decision 0063: "Load their version" reloads the record through the
	 * router — but loadEntry checks the PB-1 cache first, and the cache still
	 * holds the state THIS session last saw. Dropping the entry's keys makes
	 * the reload fetch from the server, which is the whole point of the
	 * answer. (Pages carry no such cache; only entries do.)
	 */
	invalidateEntryCache(collectionName, entryId) {
		const collectionCache = this._entryCache.get(collectionName);
		if (!collectionCache) return;
		for (const key of [...collectionCache.keys()]) {
			if (key.startsWith(entryId + "/")) {
				collectionCache.delete(key);
			}
		}
	},

	async loadEntry(collectionName, entryId) {
		this.update({ loading: true, error: null });

		const currentLocale = this.state.currentLocale;
		const defaultLocale = this.state.defaultLocale || "en";

		// PB-1: Check cache first
		const cacheKey = entryId + "/" + currentLocale;
		const collectionCache = this._entryCache.get(collectionName);
		if (collectionCache?.has(cacheKey)) {
			const cached = collectionCache.get(cacheKey);
			// Move to end for LRU
			collectionCache.delete(cacheKey);
			collectionCache.set(cacheKey, cached);

			const defaultCacheKey = entryId + "/" + defaultLocale;
			let defaultEntry = null;
			if (
				currentLocale !== defaultLocale &&
				collectionCache.has(defaultCacheKey)
			) {
				defaultEntry = collectionCache.get(defaultCacheKey);
			}

			this.update({
				currentEntry: cached,
				defaultEntry: defaultEntry,
				loading: false,
			});
			return cached;
		}

		let res = null;

		// Try current locale first
		try {
			res = await api.getEntry(collectionName, entryId, currentLocale);
		} catch {
			// Network/request error — try default locale
			if (currentLocale !== defaultLocale) {
				try {
					res = await api.getEntry(collectionName, entryId, defaultLocale);
				} catch {
					// Both locales failed
				}
			}
		}

		// If current locale request returned 404, try default locale
		if (!res?.success && currentLocale !== defaultLocale) {
			try {
				const fallbackRes = await api.getEntry(
					collectionName,
					entryId,
					defaultLocale,
				);
				if (fallbackRes?.success) {
					res = fallbackRes;
				}
			} catch {
				// Fallback also failed
			}
		}

		if (res?.success) {
			const entry = res.data?.entry || null;

			// Also load the default locale entry for comparison (if different from current and entry exists)
			let defaultEntry = null;
			if (currentLocale !== defaultLocale) {
				try {
					const defaultRes = await api.getEntry(
						collectionName,
						entryId,
						defaultLocale,
					);
					if (defaultRes.success) {
						defaultEntry = defaultRes.data?.entry || null;
					}
				} catch {
					// Default entry might not exist, that's ok
				}
			}

			// PB-1: Store in cache with LRU eviction
			const MAX_CACHE = 10;
			if (!this._entryCache.has(collectionName)) {
				this._entryCache.set(collectionName, new Map());
			}
			const cacheMap = this._entryCache.get(collectionName);

			// Evict oldest entries if over limit
			while (cacheMap.size >= MAX_CACHE) {
				const firstKey = cacheMap.keys().next().value;
				cacheMap.delete(firstKey);
			}

			cacheMap.set(entryId + "/" + currentLocale, entry);
			if (defaultEntry && currentLocale !== defaultLocale) {
				// Re-check and evict for default entry too
				while (cacheMap.size >= MAX_CACHE) {
					const firstKey = cacheMap.keys().next().value;
					cacheMap.delete(firstKey);
				}
				cacheMap.set(entryId + "/" + defaultLocale, defaultEntry);
			}

			this.update({
				currentEntry: entry,
				defaultEntry: defaultEntry,
				loading: false,
			});
			return entry;
		}

		// Entry not found in any locale
		this.update({
			error: `Entry "${entryId}" not found in collection "${collectionName}".`,
			loading: false,
		});
		return null;
	},

	async createEntry(collectionName, data) {
		this.update({ loading: true, error: null });

		try {
			const payload = {
				collection: collectionName,
				...data,
				locale: this.state.currentLocale || undefined,
			};
			const res = await api.createEntry(payload);
			if (res.success) {
				// Force a fresh load of the collection to ensure the new entry appears
				await this.loadCollection(collectionName);
				this.set("loading", false);
				return res;
			}
			this.update({ error: res.message, loading: false });
			return {
				success: false,
				message: res.message || "Unknown error",
				errors: res.errors || null,
			};
		} catch (err) {
			this.update({ error: err.message, loading: false });
			return { success: false, message: err.message };
		}
	},

	async updateEntry(collectionName, entryId, data, options = {}) {
		this.update({ loading: true, error: null });

		try {
			const payload = { ...data };
			if (!options.claimFromGlobals) {
				payload.locale = this.state.currentLocale || undefined;
			}
			// Decision 0063: every save carries back the version pair the
			// record was loaded with — the write precondition. The store owns
			// the claim (Store façade) so every path (explicit save, bulk,
			// script) rides it without knowing about it. A record loaded
			// before this contract carries no claim; the endpoint's 400 sends
			// the editor to reload.
			this._versionClaimPayload(
				payload,
				this._entryForUpdate(entryId, options.claimFromList === true, options.claimFromGlobals || null),
			);
			const res = await api.updateEntry(collectionName, entryId, payload);
			if (res.success) {
				// The save moved the token on disk; the next save must claim
				// the NEW state or it conflicts with its own writer.
				const fresh = res.data && res.data.data;
				this.refreshEntryClaim(entryId, fresh, options.claimFromList === true, options.claimFromGlobals || null);
				// PB-1: Invalidate cache on save
				const currentLocale = this.state.currentLocale;
				const collectionCache = this._entryCache.get(collectionName);
				if (collectionCache) {
					collectionCache.delete(entryId + "/" + currentLocale);
				}
				await this.loadCollection(collectionName);
				this.set("loading", false);
				return res;
			}
			this.update({ error: res.message, loading: false });
			return {
				success: false,
				message: res.message || "Unknown error",
				errors: res.errors || null,
			};
		} catch (err) {
			// Decision 0063: a conflict rides through with its payload — the
			// save flow needs it to offer the dialog (Store::_saveFailure).
			return this._saveFailure(err, options.claimFromGlobals || null);
		}
	},

	async deleteEntry(collectionName, entryId, translationOnly = false) {
		this.update({ loading: true, error: null });

		try {
			const res = await api.deleteEntry(
				collectionName,
				entryId,
				this.state.currentLocale,
				translationOnly,
			);
			if (res.success) {
				await this.loadCollection(collectionName);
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

	async duplicateEntry(collectionName, entryId, newTitle) {
		this.update({ loading: true, error: null });

		try {
			const res = await api.duplicateEntry(collectionName, entryId, newTitle);
			if (res.success) {
				await this.loadEntries(collectionName);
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
