/**
 * Store - Centralized state management for the admin panel.
 */

class Store {
    constructor() {
        this.state = {
            user: null,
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
            loading: false,
            error: null,
        };

        this.listeners = [];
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
                this.update({ user: response.data?.user || response.user, loading: false });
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
            const res = await api.getPages();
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
            const res = await api.getPage(slug);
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
            const res = await api.updatePage(slug, data);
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

    // ── Collections ─────────────────────────────────────────

    async loadCollections() {
        this.update({ loading: true, error: null });

        try {
            const res = await api.getCollections();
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
            const res = await api.getCollection(name);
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
            const res = await api.getEntries(collectionName);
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
            const res = await api.getEntry(collectionName, entryId);
            if (res.success) {
                this.update({
                    currentEntry: res.data || null,
                    loading: false
                });
                return res.data;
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
            const payload = { collection: collectionName, ...data };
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
            const res = await api.updateEntry(collectionName, entryId, data);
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

    async deleteEntry(collectionName, entryId) {
        this.update({ loading: true, error: null });

        try {
            const res = await api.deleteEntry(collectionName, entryId);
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
}

const store = new Store();
