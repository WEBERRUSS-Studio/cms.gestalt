/**
 * Store - Centralized state management for the admin panel.
 */

class Store {
    constructor() {
        this.state = {
            user: null,
            role: (typeof window !== 'undefined' && window.cms_role) ? window.cms_role : 'user',
            theme: 'auto',
            pages: [],
            currentPage: null,
            files: [],
            folders: [],
            currentSubdir: '/',
            siteConfig: null,
            collections: [],
            currentCollection: null,
            collectionBlueprint: null,
            collectionFormSchema: null,
            entries: [],
            selectedEntries: [],
            currentEntry: null,
            users: [],
            // Locale state
            currentLocale: null,
            availableLocales: [],
            defaultLocale: 'en',
            uiTranslations: {},
            translationStatus: null,
            loading: false,
            error: null,
        };

        this.listeners = [];

        this.permissions = {
            admin: ['page.view', 'page.edit', 'page.create', 'page.delete', 'collection.view', 'collection.edit', 'collection.create', 'collection.delete', 'entry.view', 'entry.edit', 'entry.create', 'entry.delete', 'file.view', 'file.edit', 'file.create', 'file.delete', 'site.settings', 'user.manage', 'cache.clear'],
            redakteur: ['page.view', 'page.edit', 'page.create', 'page.delete', 'collection.view', 'entry.view', 'entry.edit', 'entry.create', 'entry.delete', 'file.view', 'file.edit', 'file.create', 'file.delete'],
            editor: ['page.view', 'page.edit', 'collection.view', 'entry.view', 'entry.edit', 'entry.create'],
            user: ['page.view', 'collection.view', 'entry.view'],
        };
    }

    /** Check if current user has a permission. */
    can(permission) {
        const role = this.state.role || 'user';
        if (role === 'admin') return true;
        const perms = this.permissions[role] || [];
        return perms.includes(permission);
    }

    get(key) {
        return key ? this.state[key] : this.state;
    }

    /** Set a single key. */
    set(key, value) {
        this.state[key] = value;
        this.notify();
    }

    /** Merge a partial object into state. */
    update(partial) {
        Object.assign(this.state, partial);
        this.notify();
    }

    subscribe(callback) {
        this.listeners.push(callback);
        return () => {
            this.listeners = this.listeners.filter(l => l !== callback);
        };
    }

    notify() {
        this.listeners.forEach(cb => cb(this.state));
    }

    // ── Auth ────────────────────────────────────────────────

    async login(username, password) {
        this.update({ loading: true, error: null });

        try {
            const response = await api.login(username, password);

            if (response.success) {
                const userData = response.data?.user || response.user || {};
                this.update({ user: userData, role: userData.role || 'user', loading: false });
                return true;
            }

            this.update({ error: response.message, loading: false });
            return false;
        } catch (err) {
            this.update({ error: err.message || 'Login failed', loading: false });
            return false;
        }
    }

    async logout() {
        try { await api.logout(); } catch (_) {}
        this.update({ user: null, currentPage: null });
        window.location.reload();
    }

    // ── Pages ───────────────────────────────────────────────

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
    }

    async loadPage(slug) {
        this.update({ loading: true, error: null });

        try {
            const res = await api.getPage(slug, this.state.currentLocale);
            if (res.success) {
                this.update({ currentPage: res.data, loading: false });
                return res.data;
            }
            this.update({ error: res.message, loading: false });
            return null;
        } catch (err) {
            this.update({ error: err.message, loading: false });
            return null;
        }
    }

    async createPage(data) {
        this.update({ loading: true, error: null });

        try {
            // Ensure all required fields are sent to the API endpoint
            const payload = {
                slug: data.slug || '',
                title: data.title || data.slug || '',
                content: data.content || '',
                template: data.template || 'default',
                locale: this.state.currentLocale || undefined,
            };

            const res = await api.createPage(payload);
            if (res.success) {
                await this.loadPages();
                this.set('loading', false);
                return res;
            }
            this.update({ error: res.message, loading: false });
            return { success: false, message: res.message || 'Unknown error' };
        } catch (err) {
            this.update({ error: err.message, loading: false });
            return { success: false, message: err.message };
        }
    }

    async updatePage(slug, data) {
        this.update({ loading: true, error: null });

        try {
            const payload = { ...data, locale: this.state.currentLocale || undefined };
            const res = await api.updatePage(slug, payload);
            if (res.success) {
                await this.loadPages();
                this.set('loading', false);
                return res;
            }
            this.update({ error: res.message, loading: false });
            return { success: false, message: res.message || 'Unknown error' };
        } catch (err) {
            this.update({ error: err.message, loading: false });
            return { success: false, message: err.message };
        }
    }

    async deletePage(slug) {
        this.update({ loading: true, error: null });

        try {
            const res = await api.deletePage(slug);
            if (res.success) {
                await this.loadPages();
                this.set('loading', false);
                return res;
            }
            this.update({ error: res.message, loading: false });
            return { success: false, message: res.message || 'Unknown error' };
        } catch (err) {
            this.update({ error: err.message, loading: false });
            return { success: false, message: err.message };
        }
    }

    // ── Files ───────────────────────────────────────────────

    async loadFiles(subdir = '') {
        this.update({ loading: true, error: null });

        try {
            const res = await api.getFiles(subdir);
            if (res.success) {
                this.update({
                    files: res.data?.files || [],
                    folders: res.data?.folders || [],
                    currentSubdir: res.data?.directory || '/',
                    loading: false
                });
            } else {
                this.update({ error: res.message, loading: false });
            }
        } catch (err) {
            this.update({ error: err.message, loading: false });
        }
    }

    async uploadFile(file, subdir = '') {
        this.update({ loading: true, error: null });

        try {
            const res = await api.uploadFile(file, subdir);
            if (res.success) {
                await this.loadFiles(subdir);
                this.set('loading', false);
                return res;
            }
            this.update({ error: res.message, loading: false });
            return { success: false, message: res.message || 'Unknown error' };
        } catch (err) {
            this.update({ error: err.message, loading: false });
            return { success: false, message: err.message };
        }
    }

    async deleteFile(filename) {
        this.update({ loading: true, error: null });

        try {
            const res = await api.deleteFile(filename);
            if (res.success) {
                await this.loadFiles();
                this.set('loading', false);
                return res;
            }
            this.update({ error: res.message, loading: false });
            return { success: false, message: res.message || 'Unknown error' };
        } catch (err) {
            this.update({ error: err.message, loading: false });
            return { success: false, message: err.message };
        }
    }

    async renameFile(oldName, newName) {
        this.update({ loading: true, error: null });

        try {
            const res = await api.renameFile(oldName, newName);
            if (res.success) {
                await this.loadFiles();
                this.set('loading', false);
                return res;
            }
            this.update({ error: res.message, loading: false });
            return { success: false, message: res.message || 'Unknown error' };
        } catch (err) {
            this.update({ error: err.message, loading: false });
            return { success: false, message: err.message };
        }
    }

    async createFolder(name, subdir = '') {
        this.update({ loading: true, error: null });

        try {
            const res = await api.createFolder(name, subdir);
            if (res.success) {
                await this.loadFiles(subdir);
                this.set('loading', false);
                return res;
            }
            this.update({ error: res.message, loading: false });
            return { success: false, message: res.message || 'Unknown error' };
        } catch (err) {
            this.update({ error: err.message, loading: false });
            return { success: false, message: err.message };
        }
    }

    async deleteFolder(path, recursive = false) {
        this.update({ loading: true, error: null });

        try {
            const res = await api.deleteFolder(path, recursive);
            if (res.success) {
                await this.loadFiles(path.includes('/') ? path.substring(0, path.lastIndexOf('/')) : '');
                this.set('loading', false);
                return res;
            }
            this.update({ error: res.message, loading: false });
            return { success: false, message: res.message || 'Unknown error' };
        } catch (err) {
            this.update({ error: err.message, loading: false });
            return { success: false, message: err.message };
        }
    }

    async renameFolder(oldPath, newName) {
        this.update({ loading: true, error: null });

        try {
            const res = await api.renameFolder(oldPath, newName);
            if (res.success) {
                await this.loadFiles(oldPath.includes('/') ? oldPath.substring(0, oldPath.lastIndexOf('/')) : '');
                this.set('loading', false);
                return res;
            }
            this.update({ error: res.message, loading: false });
            return { success: false, message: res.message || 'Unknown error' };
        } catch (err) {
            this.update({ error: err.message, loading: false });
            return { success: false, message: err.message };
        }
    }

    // ── Site Config ─────────────────────────────────────────

    async loadSiteConfig() {
        try {
            const res = await api.getSiteConfig();
            if (res.success) {
                this.set('siteConfig', res.data);
                return res.data;
            }
        } catch (err) {
            console.error('Failed to load site config:', err);
        }
        return null;
    }

    async updateSiteConfig(data) {
        this.update({ loading: true, error: null });
        try {
            const res = await api.updateSiteConfig(data);
            if (res.success) {
                await this.loadSiteConfig();
                this.set('loading', false);
                return res;
            }
            this.update({ error: res.message, loading: false });
            return { success: false, message: res.message || 'Unknown error' };
        } catch (err) {
            this.update({ error: err.message, loading: false });
            return { success: false, message: err.message };
        }
    }

    // ── Collections ─────────────────────────────────────────

    async loadCollections() {
        this.update({ loading: true, error: null });

        try {
            const res = await api.getCollections(this.state.currentLocale);
            if (res.success) {
                this.update({
                    collections: res.data?.collections || [],
                    loading: false
                });
                return res.data?.collections || [];
            }
            this.update({ error: res.message, loading: false });
        } catch (err) {
            this.update({ error: err.message, loading: false });
        }
        return [];
    }

    async loadCollection(name) {
        this.update({ loading: true, error: null });

        try {
            const res = await api.getCollection(name, this.state.currentLocale);
            if (res.success) {
                const data = res.data || {};
                this.update({
                    currentCollection: data.collection || null,
                    collectionBlueprint: data.blueprint || null,
                    collectionFormSchema: data.formSchema || null,
                    entries: data.entries || [],
                    loading: false
                });
                return data;
            }
            this.update({ error: res.message, loading: false });
        } catch (err) {
            this.update({ error: err.message, loading: false });
        }
        return null;
    }

    async createCollection(data) {
        this.update({ loading: true, error: null });

        try {
            const res = await api.createCollection(data);
            if (res.success) {
                await this.loadCollections();
                this.set('loading', false);
                return res;
            }
            this.update({ error: res.message, loading: false });
            return { success: false, message: res.message || 'Unknown error' };
        } catch (err) {
            this.update({ error: err.message, loading: false });
            return { success: false, message: err.message };
        }
    }

    async updateCollection(name, data) {
        this.update({ loading: true, error: null });

        try {
            const res = await api.updateCollection(name, data);
            if (res.success) {
                await this.loadCollections();
                this.set('loading', false);
                return res;
            }
            this.update({ error: res.message, loading: false });
            return { success: false, message: res.message || 'Unknown error' };
        } catch (err) {
            this.update({ error: err.message, loading: false });
            return { success: false, message: err.message };
        }
    }

    async updateCollectionBlueprint(name, blueprint) {
        this.update({ loading: true, error: null });

        try {
            const res = await api.updateCollectionBlueprint(name, blueprint);
            if (res.success) {
                await this.loadCollection(name);
                this.set('loading', false);
                return res;
            }
            this.update({ error: res.message, loading: false });
            return { success: false, message: res.message || 'Unknown error' };
        } catch (err) {
            this.update({ error: err.message, loading: false });
            return { success: false, message: err.message };
        }
    }

    async deleteCollection(name) {
        this.update({ loading: true, error: null });

        try {
            const res = await api.deleteCollection(name);
            if (res.success) {
                await this.loadCollections();
                this.set('loading', false);
                return res;
            }
            this.update({ error: res.message, loading: false });
            return { success: false, message: res.message || 'Unknown error' };
        } catch (err) {
            this.update({ error: err.message, loading: false });
            return { success: false, message: err.message };
        }
    }

    async duplicateCollection(name, newName) {
        this.update({ loading: true, error: null });

        try {
            const res = await api.duplicateCollection(name, newName);
            if (res.success) {
                await this.loadCollections();
                this.set('loading', false);
                return res;
            }
            this.update({ error: res.message, loading: false });
            return { success: false, message: res.message || 'Unknown error' };
        } catch (err) {
            this.update({ error: err.message, loading: false });
            return { success: false, message: err.message };
        }
    }

    // ── Entries ─────────────────────────────────────────────

    async loadEntries(collectionName) {
        this.update({ loading: true, error: null });

        try {
            const res = await api.getEntries(collectionName, this.state.currentLocale);
            if (res.success) {
                this.update({
                    entries: res.data?.entries || [],
                    loading: false
                });
                return res.data?.entries || [];
            }
            this.update({ error: res.message, loading: false });
        } catch (err) {
            this.update({ error: err.message, loading: false });
        }
        return [];
    }

    async loadEntry(collectionName, entryId) {
        this.update({ loading: true, error: null });

        try {
            const res = await api.getEntry(collectionName, entryId, this.state.currentLocale);
            if (res.success) {
                const entry = res.data?.entry || null;
                
                // Also load the default locale entry for comparison (if different from current)
                const defaultLocale = this.state.defaultLocale || 'de';
                const currentLocale = this.state.currentLocale;
                let defaultEntry = null;
                
                if (currentLocale !== defaultLocale) {
                    try {
                        const defaultRes = await api.getEntry(collectionName, entryId, defaultLocale);
                        if (defaultRes.success) {
                            defaultEntry = defaultRes.data?.entry || null;
                        }
                    } catch (e) {
                        // Default entry might not exist, that's ok
                    }
                }
                
                this.update({
                    currentEntry: entry,
                    defaultEntry: defaultEntry,
                    loading: false
                });
                return entry;
            }
            this.update({ error: res.message, loading: false });
            return null;
        } catch (err) {
            this.update({ error: err.message, loading: false });
            return null;
        }
    }

    async createEntry(collectionName, data) {
        this.update({ loading: true, error: null });

        try {
            const payload = { collection: collectionName, ...data, locale: this.state.currentLocale || undefined };
            const res = await api.createEntry(payload);
            if (res.success) {
                await this.loadCollection(collectionName);
                this.set('loading', false);
                return res;
            }
            this.update({ error: res.message, loading: false });
            return {
                success: false,
                message: res.message || 'Unknown error',
                errors: res.errors || null
            };
        } catch (err) {
            this.update({ error: err.message, loading: false });
            return { success: false, message: err.message };
        }
    }

    async updateEntry(collectionName, entryId, data) {
        this.update({ loading: true, error: null });

        try {
            const payload = { ...data, locale: this.state.currentLocale || undefined };
            const res = await api.updateEntry(collectionName, entryId, payload);
            if (res.success) {
                await this.loadCollection(collectionName);
                this.set('loading', false);
                return res;
            }
            this.update({ error: res.message, loading: false });
            return {
                success: false,
                message: res.message || 'Unknown error',
                errors: res.errors || null
            };
        } catch (err) {
            this.update({ error: err.message, loading: false });
            return { success: false, message: err.message };
        }
    }

   // ── Users ───────────────────────────────────────────────

    async loadUsers() {
        this.update({ loading: true, error: null });
        try {
            const res = await api.getUsers();
            if (res.success) {
                this.update({ users: res.data?.users || [], loading: false });
                return res.data?.users || [];
            }
            this.update({ error: res.message, loading: false });
        } catch (err) {
            this.update({ error: err.message, loading: false });
        }
        return [];
    }

    async createUser(data) {
        this.update({ loading: true, error: null });
        try {
            const res = await api.createUser(data);
            if (res.success) {
                await this.loadUsers();
                this.set('loading', false);
                return res;
            }
            this.update({ error: res.message, loading: false });
            return { success: false, message: res.message || 'Unknown error' };
        } catch (err) {
            this.update({ error: err.message, loading: false });
            return { success: false, message: err.message };
        }
    }

    async updateUser(username, data) {
        this.update({ loading: true, error: null });
        try {
            const res = await api.updateUser(username, data);
            if (res.success) {
                await this.loadUsers();
                this.set('loading', false);
                return res;
            }
            this.update({ error: res.message, loading: false });
            return { success: false, message: res.message || 'Unknown error' };
        } catch (err) {
            this.update({ error: err.message, loading: false });
            return { success: false, message: err.message };
        }
    }

    async deleteUser(username) {
        this.update({ loading: true, error: null });
        try {
            const res = await api.deleteUser(username);
            if (res.success) {
                await this.loadUsers();
                this.set('loading', false);
                return res;
            }
            this.update({ error: res.message, loading: false });
            return { success: false, message: res.message || 'Unknown error' };
        } catch (err) {
            this.update({ error: err.message, loading: false });
            return { success: false, message: err.message };
        }
    }

    // ── Entries ─────────────────────────────────────────────

    async deleteEntry(collectionName, entryId) {
        this.update({ loading: true, error: null });

        try {
            const res = await api.deleteEntry(collectionName, entryId, this.state.currentLocale);
            if (res.success) {
                await this.loadCollection(collectionName);
                this.set('loading', false);
                return res;
            }
            this.update({ error: res.message, loading: false });
            return { success: false, message: res.message || 'Unknown error' };
        } catch (err) {
            this.update({ error: err.message, loading: false });
            return { success: false, message: err.message };
        }
    }

    async duplicateEntry(collectionName, entryId, newTitle) {
        this.update({ loading: true, error: null });

        try {
            const res = await api.duplicateEntry(collectionName, entryId, newTitle);
            if (res.success) {
                await this.loadEntries(collectionName);
                this.set('loading', false);
                return res;
            }
            this.update({ error: res.message, loading: false });
            return { success: false, message: res.message || 'Unknown error' };
        } catch (err) {
            this.update({ error: err.message, loading: false });
            return { success: false, message: err.message };
        }
    }

    // ── Trash ───────────────────────────────────────────────

    async loadTrash(collectionName) {
        this.update({ loading: true, error: null });

        try {
            const res = await api.getTrash(collectionName);
            if (res.success) {
                this.update({
                    trash: res.data?.entries || [],
                    trashPagination: res.data?.pagination || null,
                    loading: false
                });
                return res.data?.entries || [];
            }
            this.update({ error: res.message, loading: false });
        } catch (err) {
            this.update({ error: err.message, loading: false });
        }
        return [];
    }

    async restoreTrash(collectionName, slug) {
        this.update({ loading: true, error: null });

        try {
            const res = await api.restoreTrash(collectionName, slug);
            if (res.success) {
                await this.loadTrash(collectionName);
                this.set('loading', false);
                return res;
            }
            this.update({ error: res.message, loading: false });
            return { success: false, message: res.message || 'Unknown error' };
        } catch (err) {
            this.update({ error: err.message, loading: false });
            return { success: false, message: err.message };
        }
    }

    async deleteTrash(collectionName, slug) {
        this.update({ loading: true, error: null });

        try {
            const res = await api.deleteTrash(collectionName, slug);
            if (res.success) {
                await this.loadTrash(collectionName);
                this.set('loading', false);
                return res;
            }
            this.update({ error: res.message, loading: false });
            return { success: false, message: res.message || 'Unknown error' };
        } catch (err) {
            this.update({ error: err.message, loading: false });
            return { success: false, message: err.message };
        }
    }

    // ── Revisions ───────────────────────────────────────────

    async loadRevisions(collectionName, entryId) {
        this.update({ loading: true, error: null });

        try {
            const res = await api.getRevisions(collectionName, entryId);
            if (res.success) {
                this.update({
                    revisions: res.data?.revisions || [],
                    loading: false
                });
                return res.data?.revisions || [];
            }
            this.update({ error: res.message, loading: false });
        } catch (err) {
            this.update({ error: err.message, loading: false });
        }
        return [];
    }

    async restoreRevision(collectionName, entryId, revisionId) {
        this.update({ loading: true, error: null });

        try {
            const res = await api.restoreRevision(collectionName, entryId, revisionId);
            if (res.success) {
                await this.loadEntry(collectionName, entryId);
                await this.loadRevisions(collectionName, entryId);
                this.set('loading', false);
                return res;
            }
            this.update({ error: res.message, loading: false });
            return { success: false, message: res.message || 'Unknown error' };
        } catch (err) {
            this.update({ error: err.message, loading: false });
            return { success: false, message: err.message };
        }
    }

    // ── Locales ──────────────────────────────────────────────

    async loadLocales() {
        try {
            const res = await api.getLocales();
            if (res.success) {
                const data = res.data || {};
                // Derive default locale from first position in array
                const locales = data.locales || [];
                this.update({
                    availableLocales: locales,
                    defaultLocale: (locales.length > 0) ? locales[0].code : 'en',
                });
                // Restore locale from localStorage or default to configured default
                const savedLocale = localStorage.getItem('gestalt.locale');
                if (savedLocale && (data.locales || []).some(l => l.code === savedLocale)) {
                    this.set('currentLocale', savedLocale);
                } else {
                    this.set('currentLocale', data.default_locale || 'en');
                }
                return data;
            }
        } catch (err) {
            console.error('Failed to load locales:', err);
        }
        return null;
    }

    async setLocale(locale) {
        if (!this.state.availableLocales.some(l => l.code === locale)) {
            return false;
        }
        this.set('currentLocale', locale);
        localStorage.setItem('gestalt.locale', locale);

        // Reload UI translations for the new locale
        await this.loadTranslations(locale);

        // Refresh current data with new locale
        await this.refreshAllData();

        return true;
    }

    /**
     * Load UI translations from the server and initialize i18n.
     */
    async loadTranslations(locale) {
        const targetLocale = locale || this.state.currentLocale || this.state.defaultLocale;
        try {
            const res = await api.getUITranslations(targetLocale);
            if (res.success && res.data) {
                this.set('uiTranslations', res.data.translations || {});

                // Initialize the global i18n instance if available
                if (typeof window.i18n !== 'undefined') {
                    window.i18n.init(res.data);
                }

                return res.data;
            }
        } catch (err) {
            console.error('Failed to load UI translations:', err);
        }
        return null;
    }

    /**
     * Refresh all current data after a locale change.
     * Reloads the active view data with the new locale filter.
     */
    async refreshAllData() {
        // Notify listeners so the UI can re-render with new translations
        this.notify();

        // If we have an active route handler, trigger a refresh via router
        if (typeof window.router !== 'undefined' && typeof window.router.refresh === 'function') {
            await window.router.refresh();
        }
    }

    async loadTranslationStatus(collectionName) {
        try {
            const res = await api.getTranslationStatus(collectionName, this.state.currentLocale);
            if (res.success) {
                this.set('translationStatus', res.data);
                return res.data;
            }
        } catch (err) {
            console.error('Failed to load translation status:', err);
        }
        return null;
    }

    async translateEntry(collectionName, entryId, targetLocale) {
        this.update({ loading: true, error: null });
        try {
            // Handle pages separately
            if (collectionName === 'pages') {
                const res = await api.translatePage(entryId, targetLocale);
                if (res.success) {
                    await this.loadPages();
                    this.set('loading', false);
                    return res;
                }
                this.update({ error: res.message, loading: false });
                return { success: false, message: res.message || 'Unknown error' };
            }

            const res = await api.translateEntry(collectionName, entryId, targetLocale);
            if (res.success) {
                await this.loadCollection(collectionName);
                this.set('loading', false);
                return res;
            }
            this.update({ error: res.message, loading: false });
            return { success: false, message: res.message || 'Unknown error' };
        } catch (err) {
            this.update({ error: err.message, loading: false });
            return { success: false, message: err.message };
        }
    }

    async updateLocaleConfig(config) {
        this.update({ loading: true, error: null });
        try {
            const res = await api.updateLocaleConfig(config);
            if (res.success) {
                await this.loadLocales();
                this.set('loading', false);
                return res;
            }
            this.update({ error: res.message, loading: false });
            return { success: false, message: res.message || 'Unknown error' };
        } catch (err) {
            this.update({ error: err.message, loading: false });
            return { success: false, message: err.message };
        }
    }

    async loadTranslationOverview(type, collection) {
        try {
            const res = await api.getTranslationOverview(type, collection);
            if (res.success) {
                this.set('translationOverview', res.data);
                return res.data;
            }
        } catch (err) {
            console.error('Failed to load translation overview:', err);
        }
        return null;
    }

    async bulkCreateEntryTranslations(collectionName, items, targetLocale) {
        this.update({ loading: true, error: null });
        try {
            const res = await api.bulkCreateTranslations(collectionName, items, targetLocale);
            if (res.success) {
                await this.loadCollection(collectionName);
                this.set('loading', false);
                return res;
            }
            this.update({ error: res.message, loading: false });
            return { success: false, message: res.message || 'Unknown error' };
        } catch (err) {
            this.update({ error: err.message, loading: false });
            return { success: false, message: err.message };
        }
    }

    async bulkCreatePageTranslations(items, targetLocale) {
        this.update({ loading: true, error: null });
        try {
            const res = await api.bulkCreatePageTranslations(items, targetLocale);
            if (res.success) {
                await this.loadPages();
                this.set('loading', false);
                return res;
            }
            this.update({ error: res.message, loading: false });
            return { success: false, message: res.message || 'Unknown error' };
        } catch (err) {
            this.update({ error: err.message, loading: false });
            return { success: false, message: err.message };
        }
    }
}

// Global instance — explicitly on window for reliable cross-script visibility
window.store = new Store();
