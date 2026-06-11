/**
 * App - Main application controller for the admin panel SPA.
 */

(function () {
    'use strict';

    // DOM references
    const loginScreen = document.getElementById('login-screen');
    const appEl       = document.getElementById('app');
    const loginForm   = document.getElementById('login-form');
    const loginError  = document.getElementById('login-error');
    const logoutBtn   = document.getElementById('logout-btn');
    const contentArea = document.getElementById('content-area');
    const pageTitle   = document.getElementById('page-title');
    const navLinks    = document.querySelectorAll('.nav-link');

    // ── Dirty State Tracking ─────────────────────────────────

    let _isDirty = false;
    let _formDataSnapshot = null;
    let _saveInProgress = false;

    function captureFormSnapshot() {
        const formEl = document.querySelector('#entry-form, .editor-fields, .entry-form');
        if (!formEl) { _formDataSnapshot = null; return; }
        const inputs = formEl.querySelectorAll('input, textarea, select');
        const data = {};
        inputs.forEach(inp => { data[inp.id || inp.name] = inp.value; });
        _formDataSnapshot = JSON.stringify(data);
        _isDirty = false;
    }

    function checkDirty() {
        const formEl = document.querySelector('#entry-form, .editor-fields, .entry-form');
        if (!formEl || _formDataSnapshot === null) { _isDirty = false; return; }
        const inputs = formEl.querySelectorAll('input, textarea, select');
        const data = {};
        inputs.forEach(inp => { data[inp.id || inp.name] = inp.value; });
        _isDirty = JSON.stringify(data) !== _formDataSnapshot;
    }

    function markClean() {
        captureFormSnapshot();
        _isDirty = false;
    }

    function setSaveInProgress(inProgress) {
        _saveInProgress = inProgress;
        const saveBtn = document.getElementById('save-entry-btn');
        if (saveBtn) {
            saveBtn.classList.toggle('loading', inProgress);
            saveBtn.disabled = inProgress;
            saveBtn.setAttribute('aria-disabled', inProgress.toString());
        }
    }

    // Warn before navigating away with unsaved changes
    window.addEventListener('beforeunload', (e) => {
        if (_isDirty && !_saveInProgress) {
            e.preventDefault();
            e.returnValue = '';
        }
    });

    // Listen for form changes
    document.addEventListener('input', (e) => {
        if (e.target.closest('#entry-form, .editor-fields, .entry-form')) {
            checkDirty();
        }
    });

    // Listen for change events (for select, checkbox, radio)
    document.addEventListener('change', (e) => {
        if (e.target.closest('#entry-form, .editor-fields, .entry-form')) {
            checkDirty();
        }
    });

    // ── Login ────────────────────────────────────────────────

    if (loginForm) {
        loginForm.addEventListener('submit', async (e) => {
            e.preventDefault();

            const btn = loginForm.querySelector('button[type="submit"]');
            if (btn) { btn.disabled = true; btn.textContent = 'Signing in…'; }

            const username = document.getElementById('username').value;
            const password = document.getElementById('password').value;
            const success  = await store.login(username, password);

            if (success) {
                // Reload so panel/index.php creates a fresh CSRF token in the new
                // session (session_regenerate_id on login invalidates the old token).
                window.location.reload();
            } else {
                if (btn) { btn.disabled = false; btn.textContent = 'Sign In'; }
                loginError.textContent = store.get('error') || 'Login failed';
                loginError.style.display = 'block';
            }
        });
    }

    // ── Logout ───────────────────────────────────────────────

    if (logoutBtn) {
        logoutBtn.addEventListener('click', () => store.logout());
    }

    // ── Navigation ───────────────────────────────────────────

    navLinks.forEach(link => {
        link.addEventListener('click', () => {
            navLinks.forEach(l => l.classList.remove('active'));
            link.classList.add('active');
        });
    });

    // ── Show / hide screens ──────────────────────────────────

    function showApp(username) {
        loginScreen.style.display = 'none';
        loginScreen.classList.remove('active');
        appEl.style.display = 'flex';
        appEl.classList.add('active');

        const usernameEl = appEl.querySelector('.username');
        if (usernameEl && username) {
            usernameEl.textContent = username;
        }
    }

    function showLogin() {
        appEl.style.display = 'none';
        appEl.classList.remove('active');
        loginScreen.style.display = 'flex';
        loginScreen.classList.add('active');
        if (loginError) loginError.style.display = 'none';
    }

    // ── Dashboard ─────────────────────────────────────────────

    function renderDashboard(data, page) {
        const activities = data?.activities || [];
        const pagination = data?.pagination || {};
        const stats = data?.stats || {};
        page = page || 1;

        const totalPages = pagination.total_pages || 1;
        const currentPage = pagination.current_page || 1;

        let html = `
            <div class="dashboard">
                <div class="dashboard-stats">
                    <a href="#/pages" class="stat-card stat-card-link">
                        <div class="stat-icon" style="color: var(--color-primary);">
                            ${icon('file-text', 24)}
                        </div>
                        <div class="stat-value">${stats.pages ?? '—'}</div>
                        <div class="stat-label">Pages</div>
                    </a>
                    <a href="#/collections" class="stat-card stat-card-link">
                        <div class="stat-icon" style="color: var(--color-info, #0ea5e9);">
                            ${icon('align-justify', 24)}
                        </div>
                        <div class="stat-value">${stats.entries ?? '—'}</div>
                        <div class="stat-label">Entries</div>
                    </a>
                    <a href="#/files" class="stat-card stat-card-link">
                        <div class="stat-icon" style="color: var(--color-success);">
                            ${icon('monitor', 24)}
                        </div>
                        <div class="stat-value">${stats.files ?? '—'}</div>
                        <div class="stat-label">Files</div>
                    </a>
                    <a href="#/trash" class="stat-card stat-card-link">
                        <div class="stat-icon" style="color: var(--color-warning);">
                            ${icon('trash-2', 24)}
                        </div>
                        <div class="stat-value">${stats.trash ?? '—'}</div>
                        <div class="stat-label">In Trash</div>
                    </a>
                </div>

                <div class="dashboard-activity">
                    <div class="dashboard-activity-header">
                        <h3>Recent Activity</h3>
                        ${totalPages > 1 ? `<span class="activity-page-info">Page ${currentPage} / ${totalPages}</span>` : ''}
                    </div>`;

        if (activities.length === 0) {
            html += `
                    <div class="empty-state">
                        ${icon('clock', 48)}
                        <h3>No activity yet</h3>
                        <p>Activity will appear here as you make changes.</p>
                    </div>`;
        } else {
            html += '<div class="activity-list">';
            activities.forEach(a => {
                const icon = getActivityIcon(a.type);
                html += `
                    <div class="activity-item">
                        <div class="activity-icon ${escapeHtml(a.type)}">${icon}</div>
                        <div class="activity-content">
                            <div class="activity-title">${escapeHtml(a.title)}</div>
                            <div class="activity-meta">
                                <span>${escapeHtml(a.description)}</span>
                                ${a.collection ? `<span class="activity-collection">${escapeHtml(a.collection)}</span>` : ''}
                            </div>
                        </div>
                        <div class="activity-time">
                            <span>${escapeHtml(a.timestampFormatted)}</span>
                            <span class="activity-user">${escapeHtml(a.user)}</span>
                        </div>
                    </div>`;
            });
            html += '</div>';

            if (totalPages > 1) {
                html += `<div class="dashboard-pagination">`;
                if (currentPage > 1) {
                    html += `<button class="btn btn-sm btn-outline" onclick="loadDashboardPage(${currentPage - 1})">← Previous</button>`;
                }
                html += `<span class="pagination-pages">`;
                for (let p = 1; p <= totalPages; p++) {
                    html += `<button class="btn btn-sm ${p === currentPage ? 'btn-primary' : 'btn-outline'}" onclick="loadDashboardPage(${p})">${p}</button>`;
                }
                html += `</span>`;
                if (currentPage < totalPages) {
                    html += `<button class="btn btn-sm btn-outline" onclick="loadDashboardPage(${currentPage + 1})">Next →</button>`;
                }
                html += `</div>`;
            }
        }

        html += `
                </div>
            </div>`;

        pageTitle.textContent = 'Dashboard';
        contentArea.innerHTML = html;
    }

    window.loadDashboardPage = async function (page) {
        showLoading();
        try {
            const res = await api.getActivityLog(page);
            if (res.success) renderDashboard(res.data, page);
        } catch (err) {
            console.error('Dashboard error:', err);
        } finally {
            hideLoading();
        }
    };

    function getActivityIcon(type) {
        switch (type) {
            case 'revision':
                return icon('rotate-ccw', 18);
            case 'trash':
                return icon('trash-2', 18);
            case 'page':
                return icon('file-text', 18);
            default:
                return icon('circle', 18);
        }
    }

    // ── Collection Card Helper ───────────────────────────────

    function renderCollectionCard(col, options) {
        options = options || {};
        const name = col.name || col;
        const blueprint = col.blueprint || {};
        const entryCount = col.entryCount ?? null;
        const mode = options.mode || 'collection';

        let metaHtml = '';
        if (entryCount !== null) {
            metaHtml += `
                        <div class="meta-item">
                            ${icon('file-text', 16)}
                            <span class="badge">${entryCount}</span>
                            <span>${entryCount === 1 ? 'entry' : 'entries'}</span>
                        </div>`;
        }

        if (mode === 'blueprint') {
            const fieldCount = Object.keys(blueprint).length || 0;
            metaHtml += `
                        <div class="meta-item">
                            ${icon('table-2', 16)}
                            <span>${fieldCount} field${fieldCount !== 1 ? 's' : ''}</span>
                        </div>`;
            return `
                    <div class="collection-card">
                        <h3><a href="#/collections/${escapeHtml(name)}/blueprint" class="page-title-link">${escapeHtml(name)}</a></h3>
                        <div class="meta">${metaHtml}</div>
                        <div class="actions">
                            <a href="#/collections/${escapeHtml(name)}/blueprint" class="btn btn-sm btn-primary">Edit Blueprint</a>
                            <a href="#/collections/${escapeHtml(name)}" class="btn btn-sm btn-outline">View Entries</a>
                        </div>
                    </div>`;
        }

        const fieldCount = blueprint.fieldCount || 0;
        const lastModified = col.lastModified ?? null;
        const template = col.template ?? null;

        if (lastModified) {
            const dateStr = new Date(lastModified * 1000).toLocaleDateString('en-US', { day: 'numeric', month: 'short', year: 'numeric' });
            metaHtml += `
                        <div class="meta-item">
                            ${icon('clock', 16)}
                            <span>Updated ${dateStr}</span>
                        </div>`;
        }
        if (template) {
            metaHtml += `
                        <div class="meta-item">
                            ${icon('code-2', 16)}
                            <span class="template-badge">${escapeHtml(template)}</span>
                        </div>`;
        }
        if (fieldCount > 0) {
            metaHtml += `
                        <div class="meta-item">
                            ${icon('table-2', 16)}
                            <span>${fieldCount} field${fieldCount !== 1 ? 's' : ''}</span>
                        </div>`;
        }

        return `
                    <div class="collection-card">
                        <div class="card-header">
                            <h3><a href="#/collections/${escapeHtml(name)}" class="page-title-link">${escapeHtml(name)}</a></h3>
                            <div class="card-mgmt-actions">
                                ${store.can('collection.edit') ? `
                                <button class="btn btn-outline btn-icon-action" onclick="showCollectionSettings('${escapeHtml(name)}')" title="Settings">
                                    ${icon('settings', 14)}
                                </button>
                                <button class="btn btn-outline btn-icon-action" onclick="duplicateCollection('${escapeHtml(name)}')" title="Duplicate">
                                    ${icon('copy', 14)}
                                </button>` : ''}
                                ${store.can('collection.delete') ? `<button class="btn btn-danger btn-icon-action" onclick="deleteCollection('${escapeHtml(name)}')" title="Delete">
                                    ${icon('trash-2', 14)}
                                </button>` : ''}
                            </div>
                        </div>
                        <div class="meta">${metaHtml}</div>
                        <div class="actions">
                            <a href="#/collections/${escapeHtml(name)}" class="btn btn-sm btn-outline">Entries</a>
                            ${store.can('entry.create') ? `<a href="#/collections/${escapeHtml(name)}/entries/new" class="btn btn-sm btn-primary">New Entry</a>` : ''}
                        </div>
                    </div>`;
    }

    // ── Routes ───────────────────────────────────────────────

    router.register('#/dashboard', async () => {
        setBreadcrumbs([]);
        setActiveNav('dashboard');
        showLoading();
        try {
            const res = await api.getActivityLog();
            if (res.success) {
                renderDashboard(res.data);
            }
        } catch (err) {
            console.error('Dashboard error:', err);
        } finally {
            hideLoading();
        }
    });

    // ── Blueprints Overview Route ──────────────────────────────

    router.register('#/blueprints', async () => {
        if (!store.can('collection.edit')) {
            pageTitle.textContent = 'Access Denied';
            contentArea.innerHTML = '<p class="text-center">You do not have permission to manage blueprints.</p>';
            return;
        }

        setActiveNav('blueprints');
        pageTitle.textContent = 'Blueprints';
        setBreadcrumbs([]);
        await store.loadCollections();

        const collections = store.get('collections') || [];

        let html = `
            <div class="page-list-header">
                <h3>All Blueprints (${collections.length})</h3>
            </div>
            <div class="collection-grid">`;

        if (collections.length === 0) {
            html += `
                <div class="empty-state">
                    ${icon('align-justify', 48)}
                    <h3>No blueprints found</h3>
                    <p>Create a collection first to get a blueprint editor.</p>
                </div>`;
        } else {
            collections.forEach(col => {
                html += renderCollectionCard(col, { mode: 'blueprint' });
            });
        }

        html += '</div>';
        contentArea.innerHTML = html;
    });

    router.register('#/users', async () => {
        if (!store.can('user.manage')) {
            pageTitle.textContent = 'Access Denied';
            contentArea.innerHTML = '<p class="text-center">You do not have permission to manage users.</p>';
            return;
        }
        setActiveNav('users');
        pageTitle.textContent = 'Users';
        setBreadcrumbs([]);
        await store.loadUsers();

        const users = store.get('users') || [];

        let html = `
            <div class="page-list-header">
                <h3>All Users (${users.length})</h3>
                <button class="btn btn-primary" onclick="showCreateUserModal()">+ New User</button>
            </div>
            <div class="table-scroll-wrapper">
            <table class="page-table">
                <thead>
                    <tr>
                        <th>Username</th>
                        <th>Role</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>`;

        if (users.length === 0) {
            html += `<tr><td colspan="3" class="text-center">No users found. Create your first user!</td></tr>`;
        } else {
            users.forEach(user => {
                const username = user.username || user;
                const role = user.role || 'user';
                const roleBadge = `<span class="role-badge role-${escapeHtml(role)}">${escapeHtml(role)}</span>`;
                html += `
                    <tr>
                        <td>${escapeHtml(username)}</td>
                        <td>${roleBadge}</td>
                        <td>
                            <div class="page-actions">
                                <button class="btn btn-sm btn-outline" onclick="showEditUserModal('${escapeHtml(username)}', '${escapeHtml(role)}')">Edit</button>
                                <button class="btn btn-sm btn-danger" onclick="deleteUserConfirm('${escapeHtml(username)}')">Delete</button>
                            </div>
                        </td>
                    </tr>`;
            });
        }

        html += `</tbody></table></div>`;
        contentArea.innerHTML = html;
    });

    router.register('#/pages', async () => {
        if (!store.can('page.view')) {
            pageTitle.textContent = 'Access Denied';
            contentArea.innerHTML = '<p class="text-center">You do not have permission to view pages.</p>';
            return;
        }
        setActiveNav('pages');
        pageTitle.textContent = 'Pages';
        setBreadcrumbs([]);
        await Promise.all([store.loadPages(), store.loadLocales()]);

        const pages = store.get('pages') || [];
        const locales = store.get('availableLocales') || [];
        const showTranslations = locales.length > 1;

        let html = `
            <div class="page-list-header">
                <h3>All Pages (${pages.length})</h3>
                <div style="display:flex;gap:.5rem;">
                    ${store.can('page.create') ? '<button class="btn btn-primary" onclick="showCreatePageModal()">+ New Page</button>' : ''}
                    ${showTranslations && store.can('page.view') ? `<a href="#/pages/translations" class="btn btn-outline">Translations</a>` : ''}
                </div>
            </div>
            <div class="table-scroll-wrapper">
            <table class="page-table">
                <thead>
                    <tr>
                        <th>Title</th>
                        <th>Template</th>
                        ${showTranslations ? '<th>Translations</th>' : ''}
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>`;

        if (pages.length === 0) {
            const colspan = 3 + (showTranslations ? 1 : 0);
            html += `<tr><td colspan="${colspan}" class="text-center">No pages found. Create your first page!</td></tr>`;
        } else {
            pages.forEach(page => {
                const title = page.content?.title || page.title || page.slug;
                const translations = page.translations || {};
                html += `
                    <tr>
                        <td>
                            <a href="#/pages/${page.slug}" class="page-title-link">${escapeHtml(title)}</a>
                        </td>
                        <td>${escapeHtml(page.template || 'default')}</td>
                        ${showTranslations ? `<td>${renderPageTranslationsBadges(page, locales)}</td>` : ''}
                        <td>
                            <div class="page-actions">
                                ${store.can('page.edit') ? `<a href="#/pages/${page.slug}" class="btn btn-sm btn-outline">Edit</a>` : ''}
                                ${store.can('page.delete') ? `<button class="btn btn-sm btn-danger"
                                    onclick="deletePage('${escapeHtml(page.slug)}')">Delete</button>` : ''}
                            </div>
                        </td>
                    </tr>`;
            });
        }

        html += `</tbody></table></div>`;
        contentArea.innerHTML = html;
    });

    function renderPageTranslationsBadges(page, locales) {
        const translations = page.translations || {};
        return '<div class="translation-badges">' +
            locales.map(locale => {
                const trans = translations[locale.code] || {};
                const exists = trans.exists === true;
                const title = `${locale.name} (${locale.code})`;
                return `<span class="translation-badge ${exists ? 'translated' : 'missing'}" title="${escapeHtml(title)}" onclick="switchPageLocale('${escapeHtml(page.slug)}','${locale.code}')">${exists ? '●' : '○'}</span>`;
            }).join('') +
        '</div>';
    }

    window.switchPageLocale = function(slug, targetLocale) {
        store.setLocale(targetLocale);
        router.navigate('#/pages');
    };

    router.register('#/pages/create', async () => {
        if (!store.can('page.create')) {
            pageTitle.textContent = 'Access Denied';
            contentArea.innerHTML = '<p class="text-center">You do not have permission to create pages.</p>';
            return;
        }
        pageTitle.textContent = 'Pages';
        setBreadcrumbs([{ label: 'Pages', href: '#/pages' }, { label: 'New Page' }]);
        await store.loadSiteConfig();
        renderPageEditor(null);
    });

    // Dynamic route: #/pages/:slug  (must come after static /pages/create)
    router.register('#/pages/:slug', async ({ slug }) => {
        if (!store.can('page.edit')) {
            pageTitle.textContent = 'Access Denied';
            contentArea.innerHTML = '<p class="text-center">You do not have permission to edit pages.</p>';
            return;
        }
        pageTitle.textContent = 'Pages';
        setBreadcrumbs([{ label: 'Pages', href: '#/pages' }, { label: slug }]);
        await store.loadPage(slug);
        const page = store.get('currentPage');

        if (page) {
            renderPageEditor(page);
        } else {
            contentArea.innerHTML = '<p class="text-center">Page not found.</p>';
        }
    });

    router.register('#/files', async () => {
        if (!store.can('file.view')) {
            pageTitle.textContent = 'Access Denied';
            contentArea.innerHTML = '<p class="text-center">You do not have permission to view files.</p>';
            return;
        }
        setActiveNav('files');
        pageTitle.textContent = 'Files';
        setBreadcrumbs([]);
        await store.loadFiles();

        const files = store.get('files') || [];
        const folders = store.get('folders') || [];
        const currentSubdir = store.get('currentSubdir') || '/';

        // reset bulk selection state
        window._selectedFiles = [];

        // build breadcrumb path segments
        let breadcrumbHtml = '';
        if (currentSubdir === '/') {
            breadcrumbHtml = '<span class="breadcrumb-item">Uploads</span>';
        } else {
            const parts = currentSubdir.split('/');
            breadcrumbHtml = `<a href="#" class="breadcrumb-item" onclick="event.preventDefault(); navigateToFolder('')">Uploads</a>`;
            let pathSoFar = '';
            for (let i = 0; i < parts.length; i++) {
                pathSoFar += (pathSoFar ? '/' : '') + parts[i];
                const isLast = i === parts.length - 1;
                if (isLast) {
                    breadcrumbHtml += `<span class="breadcrumb-sep">›</span><span class="breadcrumb-item breadcrumb-current">${escapeHtml(parts[i])}</span>`;
                } else {
                    breadcrumbHtml += `<span class="breadcrumb-sep">›</span><a href="#" class="breadcrumb-item" onclick="event.preventDefault(); navigateToFolder('${escapeHtml(pathSoFar)}')">${escapeHtml(parts[i])}</a>`;
                }
            }
        }

        let html = `
            <div class="file-browser-header">
                <h3>Uploads (${files.length})</h3>
                <div class="file-search">
                    ${icon('search', 18, { class: 'search-icon' })}
                    <input type="text" id="file-search-input" placeholder="Search files...">
                </div>
                <div style="display:flex;gap:0.5rem;align-items:center;">
                    ${store.can('file.edit') && files.length > 0 ? `<div class="select-all-wrapper">
                        <input type="checkbox" id="select-all-files" onchange="toggleSelectAllFiles(this.checked)">
                        <label for="select-all-files">Select All</label>
                    </div>` : ''}
                    ${store.can('file.create') ? `<label class="btn btn-primary" style="cursor:pointer;">
                        Upload File
                        <input type="file" id="file-upload-input" style="display:none;"
                               onchange="handleFileUpload(event)" multiple>
                    </label>` : ''}
                </div>
            </div>`;

        // folder breadcrumb navigation
        html += `<div class="folder-breadcrumb">${breadcrumbHtml}</div>`;

        // drag-and-drop zone
        if (files.length === 0 && folders.length === 0) {
            html += `
                <div class="drop-zone" id="file-drop-zone" onclick="document.getElementById('file-upload-input').click()">
                    ${icon('upload', 24)}
                    <p>Drop files here or click to upload</p>
                </div>`;
        } else {
            html += `
                <div class="drop-zone drop-zone--compact" id="file-drop-zone" onclick="document.getElementById('file-upload-input').click()">
                    ${icon('upload', 20)}
                    <p>Drop files here to upload</p>
                </div>`;
        }

        // upload progress container
        html += '<div class="upload-progress" id="upload-progress"></div>';

        if (files.length === 0 && folders.length === 0) {
            html += `
                <div class="empty-state">
                    ${icon('image', 48)}
                    <h3>No files yet</h3>
                    <p>Upload images, documents, and other files to your media library.</p>
                </div>`;
        } else {
            html += '<div class="file-grid" id="file-grid">';

            // render folders first
            folders.forEach(folder => {
                const folderPath = currentSubdir === '/' ? folder.name : currentSubdir + '/' + folder.name;
                html += `
                    <div class="folder-item" data-folder-name="${escapeHtml(folder.name).toLowerCase()}">
                        <div class="folder-icon" onclick="navigateToFolder('${escapeHtml(folder.name)}')" style="cursor:pointer;">
                            ${icon('folder', 18)}
                        </div>
                        <div class="file-info" onclick="navigateToFolder('${escapeHtml(folder.name)}')" style="cursor:pointer;">
                            <div class="file-name">${escapeHtml(folder.name)}</div>
                            <div class="file-meta">
                                <span class="folder-badge">folder</span>
                                <span>${escapeHtml(folder.modifiedHuman || '')}</span>
                            </div>
                        </div>
                        ${store.can('file.edit') ? `<div class="folder-actions">
                            <button class="btn btn-sm btn-outline btn-rename" onclick="event.stopPropagation(); startFolderRename('${escapeHtml(folderPath)}', '${escapeHtml(folder.name)}')" title="Rename folder">
                                ${icon('pencil', 14)}
                            </button>
                            <button class="btn btn-sm btn-danger" onclick="event.stopPropagation(); deleteFolder('${escapeHtml(folderPath)}')" title="Delete folder">
                                ${icon('trash-2', 14)}
                            </button>
                        </div>` : ''}
                    </div>`;
            });

            // render files
            files.forEach(file => {
                const ext = (file.extension || '').toLowerCase();
                const fileType = getFileTypeCategory(ext);
                const thumbUrl = file.thumbnailUrl || null;
                const hasThumb = file.hasThumbnail || false;
                const fileUrl = file.url;

                let thumbnailHtml = '';
                if (thumbUrl && hasThumb) {
                    thumbnailHtml = `<img src="${escapeHtml(thumbUrl)}" alt="${escapeHtml(file.filename)}" loading="lazy">`;
                } else if (fileType === 'image') {
                    thumbnailHtml = `<img src="${escapeHtml(fileUrl)}" alt="${escapeHtml(file.filename)}" loading="lazy">`;
                } else {
                    thumbnailHtml = `<div class="file-icon">${getFileIcon(ext)}</div>`;
                }

                html += `
                    <div class="file-item" data-filename="${escapeHtml(file.filename).toLowerCase()}">
                        ${store.can('file.edit') ? `<input type="checkbox" class="file-checkbox" data-filename="${escapeHtml(file.filename)}" onchange="toggleFileSelection('${escapeHtml(file.filename)}', this.checked)">` : ''}
                        ${fileType === 'image' ? `<div class="file-thumbnail" onclick="openImageLightbox('${escapeHtml(fileUrl)}', '${escapeHtml(file.filename)}', '${escapeHtml(file.sizeHuman || '')}', '${escapeHtml(file.type || '')}', '${escapeHtml(file.date || '')}')" style="cursor:pointer;">${thumbnailHtml}</div>` : `<div class="file-thumbnail">${thumbnailHtml}</div>`}
                        <div class="file-info">
                            <div class="file-name" title="${escapeHtml(file.filename)}">${escapeHtml(file.filename)}</div>
                            <div class="file-meta">
                                <span class="file-type-badge ${escapeHtml(fileType)}">${escapeHtml(fileType)}</span>
                                <span>${escapeHtml(file.sizeHuman || '')}</span>
                            </div>
                        </div>
                        <div class="file-actions">
                            <button class="btn-copy btn-icon-min" onclick="copyUrl('${escapeHtml(fileUrl)}', this)" title="Copy URL">
                                ${icon('copy', 14)}
                            </button>
                            ${store.can('file.edit') ? `<button class="btn-rename btn-icon-min" onclick="startRename('${escapeHtml(file.filename)}', this)" title="Rename">
                                ${icon('pencil', 14)}
                            </button>` : ''}
                            ${store.can('file.delete') ? `<button class="btn-icon btn-icon-min btn-danger" onclick="deleteFile('${escapeHtml(file.filename)}')" title="Delete">
                                ${icon('trash-2', 14)}
                            </button>` : ''}
                        </div>
                    </div>`;
            });
            html += '</div>';
        }

        contentArea.innerHTML = html;

        // attach search handler
        const searchInput = document.getElementById('file-search-input');
        if (searchInput) {
            searchInput.addEventListener('input', function() {
                const query = this.value.toLowerCase().trim();
                const items = document.querySelectorAll('.file-item');
                items.forEach(item => {
                    const name = item.dataset.filename || '';
                    item.style.display = name.includes(query) ? '' : 'none';
                });
            });
        }

        // attach drag-and-drop handlers
        initDragAndDrop();
    });

    // ── Trash Route ──────────────────────────────────────────

    router.register('#/trash', async () => {
        if (!store.can('file.edit')) {
            pageTitle.textContent = 'Access Denied';
            contentArea.innerHTML = '<p class="text-center">You do not have permission to access the trash.</p>';
            return;
        }
        setActiveNav('trash');
        pageTitle.textContent = 'Trash';
        setBreadcrumbs([]);
        store.set('loading', true);

        try {
            const trashItems = await store.loadTrash('');
            let html = '';

            if (trashItems.length === 0) {
                html = `
                    <div class="empty-state">
                        ${icon('trash-2', 48)}
                        <h3>Trash is empty</h3>
                        <p>Deleted items will appear here.</p>
                    </div>`;
            } else {
                html = `
                    <div class="trash-toolbar">
                        <div class="trash-toolbar-left">
                            <span class="trash-count">${trashItems.length} item(s)</span>
                        </div>
                        <div class="trash-toolbar-right">
                            <button class="btn btn-sm btn-danger" onclick="emptyTrashAll()">Empty Trash</button>
                        </div>
                    </div>
                    <div class="trash-list">`;

                trashItems.forEach(item => {
                    const title = item.title || item.slug || 'untitled';
                    const collection = item.collectionName || 'unknown';
                    const deletedAt = item.deletedAtFormatted || 'unknown date';
                    const deletedBy = item.deletedBy || 'unknown';
                    html += `
                        <div class="trash-item" data-collection="${escapeHtml(collection)}" data-slug="${escapeHtml(item.slug || '')}">
                            <div class="trash-item-icon">
                                ${icon('file-text', 18)}
                            </div>
                            <div class="trash-item-info">
                                <div class="trash-item-title">${escapeHtml(title)}</div>
                                <div class="trash-item-meta">
                                    <span class="trash-item-collection">${escapeHtml(collection)}</span>
                                    <span>·</span>
                                    <span>deleted ${escapeHtml(deletedAt)}</span>
                                    <span>·</span>
                                    <span>by ${escapeHtml(deletedBy)}</span>
                                </div>
                            </div>
                            <div class="trash-item-actions">
                                <button class="btn btn-sm btn-outline btn-restore" onclick="restoreTrashItem('${escapeHtml(collection)}', '${escapeHtml(item.slug || '')}')">Restore</button>
                                <button class="btn btn-sm btn-danger btn-delete-permanent" onclick="deleteTrashItem('${escapeHtml(collection)}', '${escapeHtml(item.slug || '')}')">Delete</button>
                            </div>
                        </div>`;
                });

                html += '</div>';
            }

            contentArea.innerHTML = html;
        } catch (err) {
            contentArea.innerHTML = `<div class="alert alert-error">Failed to load trash: ${escapeHtml(err.message)}</div>`;
        } finally {
            store.set('loading', false);
        }
    });

    window.restoreTrashItem = async function (collection, slug) {
        if (!await showConfirm(`Restore "${slug}"?`)) return;
        store.set('loading', true);
        try {
            const result = await store.restoreTrash(collection, slug);
            if (result?.success) {
                showToast('Entry restored successfully.', 'success');
                router.navigate('#/trash');
            } else {
                showToast(result?.message || 'Failed to restore entry.', 'error');
            }
        } catch (err) {
            showToast('Failed to restore entry.', 'error');
        } finally {
            store.set('loading', false);
        }
    };

    window.deleteTrashItem = async function (collection, slug) {
        if (!await showConfirm(`Permanently delete "${slug}"? This cannot be undone.`)) return;
        store.set('loading', true);
        try {
            const result = await store.deleteTrash(collection, slug);
            if (result?.success) {
                showToast('Entry permanently deleted.', 'success');
                router.navigate('#/trash');
            } else {
                showToast(result?.message || 'Failed to delete entry.', 'error');
            }
        } catch (err) {
            showToast('Failed to delete entry.', 'error');
        } finally {
            store.set('loading', false);
        }
    };

    window.emptyTrashAll = async function () {
        if (!await showConfirm('Empty the entire trash? This cannot be undone.')) return;
        store.set('loading', true);
        try {
            // reload trash to show current items, then delete each
            const trashItems = await store.loadTrash('');
            let deleted = 0;
            for (const item of trashItems) {
                const result = await store.deleteTrash(item.collectionName || '', item.slug || '');
                if (result?.success) deleted++;
            }
            showToast(`Deleted ${deleted} item(s) permanently.`, 'success');
            router.navigate('#/trash');
        } catch (err) {
            showToast('Failed to empty trash.', 'error');
        } finally {
            store.set('loading', false);
        }
    };

    router.register('#/site', async () => {
        if (!store.can('site.settings')) {
            pageTitle.textContent = 'Access Denied';
            contentArea.innerHTML = '<p class="text-center">You do not have permission to access site settings.</p>';
            return;
        }
        setActiveNav('site');
        pageTitle.textContent = 'Site Settings';
        setBreadcrumbs([]);
        await Promise.all([
            store.loadSiteConfig(),
            store.loadLocales()
        ]);

        // Render tab bar
        contentArea.innerHTML = `
            <div class="settings-tabs">
                <button class="settings-tab active" data-tab="general" onclick="switchSettingsTab('general')">General</button>
                <button class="settings-tab" data-tab="languages" onclick="switchSettingsTab('languages')">Languages</button>
            </div>
            <div id="settings-tab-content"></div>`;

        // Load default tab
        renderGeneralSettingsTab();
    });

    function renderGeneralSettingsTab() {
        const config = store.get('siteConfig') || {};
        const site = config.site || {};

        document.getElementById('settings-tab-content').innerHTML = `
            <div class="editor-container">
                <div class="editor-header"><h3>General Settings</h3></div>
                <div class="editor-fields">
                    <div class="editor-field">
                        <label for="site-title">Site Title</label>
                        <input type="text" id="site-title" value="${escapeHtml(site.title || '')}">
                    </div>
                    <div class="editor-field">
                        <label for="site-description">Description</label>
                        <textarea id="site-description" rows="3">${escapeHtml(site.description || '')}</textarea>
                    </div>
                    <button class="btn btn-primary" onclick="saveSiteSettings()">Save Settings</button>
                </div>
            </div>`;
    }

    function renderLanguagesSettingsTab() {
        const locales = store.get('availableLocales') || [];

        // Quick-add language options
        const quickAddOptions = [
            { code: 'de', name: 'Deutsch' },
            { code: 'en', name: 'English' },
            { code: 'fr', name: 'Français' },
            { code: 'es', name: 'Español' },
            { code: 'it', name: 'Italiano' },
            { code: 'nl', name: 'Nederlands' },
            { code: 'pt', name: 'Português' },
            { code: 'ru', name: 'Русский' },
            { code: 'zh', name: '中文' },
            { code: 'ja', name: '日本語' },
            { code: 'ar', name: 'العربية' },
            { code: 'tr', name: 'Türkçe' },
        ];

        // Filter out already-added languages
        const addedCodes = locales.map(l => l.code);
        const availableToAdd = quickAddOptions.filter(q => !addedCodes.includes(q.code));

        let localesListHtml = '';
        if (locales.length === 0) {
            localesListHtml = '<p class="text-muted">No languages configured yet.</p>';
        } else {
            localesListHtml = locales.map((locale, index) => {
                const isFirst = index === 0;
                const canRemove = !isFirst && locales.length > 1;

                return `
                    <div class="locale-item" draggable="true" data-locale="${escapeHtml(locale.code)}">
                        <div class="locale-drag-handle" title="Drag to reorder">
                            <span></span>
                            <span></span>
                            <span></span>
                        </div>
                        <div class="locale-info">
                            <span class="locale-code">${escapeHtml(locale.code)}</span>
                            <span class="locale-name">${escapeHtml(locale.name)}</span>
                            ${isFirst ? '<span class="locale-badge default">Default</span>' : ''}
                        </div>
                        <div class="locale-actions">
                            ${canRemove ? `<button class="btn btn-sm btn-danger" onclick="removeLocale('${escapeHtml(locale.code)}')" title="Remove language">Remove</button>` : ''}
                        </div>
                    </div>`;
            }).join('');
        }

        let quickAddHtml = '';
        if (availableToAdd.length > 0) {
            quickAddHtml = `
                <div class="locale-quick-add">
                    <h4>Quick Add Languages</h4>
                    <div class="locale-quick-add-grid">
                        ${availableToAdd.map(q => `
                            <button class="btn btn-sm btn-outline locale-quick-add-btn" onclick="quickAddLocale('${escapeHtml(q.code)}', '${escapeHtml(q.name)}')">
                                + ${escapeHtml(q.name)}
                            </button>
                        `).join('')}
                    </div>
                </div>`;
        }

        document.getElementById('settings-tab-content').innerHTML = `
            <div class="editor-container">
                <div class="editor-header"><h3>Languages</h3></div>
                <div class="locale-settings">
                    <p class="text-muted">Configure the languages available on your site. The language at the top is the default. Drag to reorder.</p>

                    <div class="locale-list" id="locale-drag-list">
                        ${localesListHtml}
                    </div>

                    ${quickAddHtml}

                    <div class="locale-custom-add">
                        <h4>Add Custom Language</h4>
                        <div class="locale-custom-add-form">
                            <input type="text" id="custom-locale-code" placeholder="Code (e.g., sv, pt-BR)" class="form-input" maxlength="10">
                            <input type="text" id="custom-locale-name" placeholder="Display name (e.g., Svenska)" class="form-input" maxlength="50">
                            <button class="btn btn-primary" onclick="addCustomLocale()">Add</button>
                        </div>
                    </div>
                </div>
            </div>`;

        // Initialize drag and drop after DOM is ready
        setTimeout(initLocaleDragDrop, 50);
    }

    function initLocaleDragDrop() {
        const list = document.getElementById('locale-drag-list');
        if (!list) return;

        let draggedItem = null;

        list.addEventListener('dragstart', (e) => {
            draggedItem = e.target.closest('.locale-item');
            if (draggedItem) {
                draggedItem.classList.add('dragging');
                e.dataTransfer.effectAllowed = 'move';
                e.dataTransfer.setData('text/plain', draggedItem.dataset.locale);
            }
        });

        list.addEventListener('dragend', (e) => {
            if (draggedItem) {
                draggedItem.classList.remove('dragging');
                draggedItem = null;
            }
        });

        list.addEventListener('dragover', (e) => {
            e.preventDefault();
            e.dataTransfer.dropEffect = 'move';

            const afterElement = getDragAfterElement(list, e.clientY);
            if (draggedItem) {
                if (afterElement == null) {
                    list.appendChild(draggedItem);
                } else {
                    list.insertBefore(draggedItem, afterElement);
                }
            }
        });

        list.addEventListener('drop', async (e) => {
            e.preventDefault();
            const items = list.querySelectorAll('.locale-item');
            const newOrder = Array.from(items).map(item => item.dataset.locale);

            showLoading();
            try {
                const formData = new FormData();
                formData.append('action', 'reorder');
                formData.append('order', JSON.stringify(newOrder));

                const result = await api.request(api.path('/api/locales/'), {
                    method: 'POST',
                    body: formData
                });

                if (result?.success) {
                    await store.loadLocales();
                    renderLanguagesSettingsTab();
                    showToast('Language order updated.', 'success');
                } else {
                    // Revert visual order on failure
                    renderLanguagesSettingsTab();
                    showToast(result?.message || 'Failed to update order.', 'error');
                }
            } catch (err) {
                renderLanguagesSettingsTab();
                showToast(err.message, 'error');
            } finally {
                hideLoading();
            }
        });
    }

    function getDragAfterElement(container, y) {
        const draggableElements = [...container.querySelectorAll('.locale-item:not(.dragging)')];

        return draggableElements.reduce((closest, child) => {
            const box = child.getBoundingClientRect();
            const offset = y - box.top - box.height / 2;

            if (offset < 0 && offset > closest.offset) {
                return { offset: offset, element: child };
            } else {
                return closest;
            }
        }, { offset: Number.NEGATIVE_INFINITY }).element;
    }

    window.switchSettingsTab = function(tabName) {
        // Update tab buttons
        document.querySelectorAll('.settings-tab').forEach(btn => {
            btn.classList.toggle('active', btn.dataset.tab === tabName);
        });

        if (tabName === 'general') {
            renderGeneralSettingsTab();
        } else if (tabName === 'languages') {
            renderLanguagesSettingsTab();
        }
    }

    // ── Page Editor ──────────────────────────────────────────

    // ── Block Editor ─────────────────────────────────────────────

    const BLOCK_TYPES = [
        { type: 'text',    label: 'Text',    icon: 'pilcrow',      desc: 'Fließtext mit Markdown' },
        { type: 'heading', label: 'Heading', icon: 'heading-1',    desc: 'Überschrift H2–H4' },
        { type: 'image',   label: 'Bild',    icon: 'image',        desc: 'Bild mit Beschriftung' },
        { type: 'quote',   label: 'Zitat',   icon: 'quote',        desc: 'Blockzitat mit Quelle' },
        { type: 'divider', label: 'Trenner', icon: 'minus',        desc: 'Horizontale Trennlinie' },
        { type: 'code',    label: 'Code',    icon: 'code',         desc: 'Code-Block mit Sprache' },
        { type: 'callout', label: 'Hinweis', icon: 'info',         desc: 'Info, Warnung oder Tipp' },
        { type: 'video',   label: 'Video',   icon: 'play-circle',  desc: 'YouTube / Vimeo Embed' },
    ];

    // Unified editor state keyed by editorKey.
    // Page editor uses '__page__'; entry fields use the field name.
    // Shape: { blocks, containerId, syncInputId }
    const _blockEditors = {};

    function _makeBlockState(containerId, syncInputId = null) {
        return { blocks: [], containerId, syncInputId };
    }

    function _syncBlocks(state) {
        if (state.syncInputId) {
            const el = document.getElementById(state.syncInputId);
            if (el) el.value = JSON.stringify(state.blocks);
        }
    }

    function _collectFromDom(state) {
        state.blocks.forEach(block => {
            const id = block.id;
            if (block.type === 'text') {
                const ta = document.getElementById(`block-content-${id}`);
                if (ta) block.content = ta.value;
            } else if (block.type === 'heading') {
                const lvl = document.getElementById(`block-level-${id}`);
                const txt = document.getElementById(`block-text-${id}`);
                if (lvl) block.level = parseInt(lvl.value, 10);
                if (txt) block.text = txt.value;
            } else if (block.type === 'image') {
                const src = document.getElementById(`block-src-${id}`);
                const alt = document.getElementById(`block-alt-${id}`);
                const cap = document.getElementById(`block-caption-${id}`);
                if (src) block.src = src.value;
                if (alt) block.alt = alt.value;
                if (cap) block.caption = cap.value;
            } else if (block.type === 'quote') {
                const txt = document.getElementById(`block-text-${id}`);
                const cite = document.getElementById(`block-cite-${id}`);
                if (txt) block.text = txt.value;
                if (cite) block.cite = cite.value;
            } else if (block.type === 'code') {
                const lang = document.getElementById(`block-lang-${id}`);
                const code = document.getElementById(`block-content-${id}`);
                if (lang) block.language = lang.value;
                if (code) block.content = code.value;
            } else if (block.type === 'callout') {
                const container = document.getElementById(`block-callout-${id}`);
                const text = document.getElementById(`block-text-${id}`);
                if (container?.dataset.variant) block.variant = container.dataset.variant;
                if (text) block.text = text.value;
            } else if (block.type === 'video') {
                const url = document.getElementById(`block-url-${id}`);
                const cap = document.getElementById(`block-caption-${id}`);
                if (url) block.url = url.value;
                if (cap) block.caption = cap.value;
            }
        });
        _syncBlocks(state);
    }

    function _renderBlockCard(editorKey, state, block, index) {
        const typeInfo = BLOCK_TYPES.find(t => t.type === block.type) || { label: block.type, icon: 'square', desc: '' };
        const k  = escapeHtml(editorKey);
        const id = escapeHtml(block.id);
        return `
            <div class="block-wrapper" data-block-id="${id}" data-editor-key="${k}">
                <button type="button" class="block-between-add" onclick="showBlockPickerAt('${k}',${index})" title="Block hier einfügen">
                    <span class="block-between-line"></span>
                    <span class="block-between-plus">+</span>
                    <span class="block-between-line"></span>
                </button>
                <div class="block-card block-inline" draggable="true" data-block-id="${id}" data-editor-key="${k}" id="block-card-${id}">
                    <div class="block-card-gutter">
                        <span class="block-drag-handle" title="Ziehen zum Sortieren">⠿</span>
                    </div>
                    <div class="block-card-inner">
                        <div class="block-card-body block-inline-body">
                            ${renderBlockEditForm(block, editorKey)}
                        </div>
                    </div>
                    <div class="block-inline-actions">
                        <span class="block-type-chip block-type-${block.type}">${icon(typeInfo.icon, 11)} ${escapeHtml(typeInfo.label)}</span>
                        <button type="button" class="block-kebab-btn" onclick="showBlockMenu('${k}','${id}',this)" title="Block-Optionen">⋯</button>
                    </div>
                </div>
            </div>`;
    }

    function _renderBlockList(editorKey, state) {
        const container = document.getElementById(state.containerId);
        if (!container) return;
        if (state.blocks.length === 0) {
            container.innerHTML = `
                <div class="block-empty-state" onclick="showBlockPickerAt('${escapeHtml(editorKey)}',0)" style="cursor:pointer">
                    ${icon('layout-grid', 40)}
                    <p>Noch keine Blöcke — klicke zum Hinzufügen.</p>
                </div>`;
            _initDragDrop(editorKey);
            _initBlockInputListeners(editorKey);
            return;
        }
        container.innerHTML = state.blocks.map((b, i) => _renderBlockCard(editorKey, state, b, i)).join('');
        // Final "add block" button after the last block
        container.insertAdjacentHTML('beforeend', `
            <button type="button" class="block-add-bottom" onclick="showBlockPickerAt('${escapeHtml(editorKey)}',${state.blocks.length})">
                ${icon('plus', 14)} Block hinzufügen
            </button>`);
        _initDragDrop(editorKey);
        _initBlockInputListeners(editorKey);
        _schedulePreviewUpdate(editorKey);
        container.querySelectorAll('textarea').forEach(ta => {
            ta.style.height = 'auto';
            ta.style.height = ta.scrollHeight + 'px';
        });
    }

    function _initBlockInputListeners(editorKey) {
        const state = _blockEditors[editorKey];
        if (!state) return;
        const container = document.getElementById(state.containerId);
        if (!container || container._blockListenersAttached) return;
        container._blockListenersAttached = true;
        const handler = () => {
            _schedulePreviewUpdate(editorKey);
            _scheduleAutosave(editorKey);
        };
        container.addEventListener('input',  handler);
        container.addEventListener('change', handler);
    }

    window.initEntryBlockField = function(fieldName, rawJson) {
        let blocks = [];
        try { if (rawJson) blocks = JSON.parse(rawJson); } catch(e) { blocks = []; }
        _blockEditors[fieldName] = _makeBlockState(
            'entry-block-list-' + fieldName,
            'entry-blocks-json-' + fieldName
        );
        _blockEditors[fieldName].blocks = blocks;
        _renderBlockList(fieldName, _blockEditors[fieldName]);
        _syncBlocks(_blockEditors[fieldName]);
    };

    function initAllEntryBlockFields() {
        document.querySelectorAll('.entry-block-editor[data-field]').forEach(el => {
            const fieldName = el.dataset.field;
            const input = document.getElementById('entry-blocks-json-' + fieldName);
            initEntryBlockField(fieldName, input?.value || '');
        });
    }


    function genBlockId() {
        return 'b' + Math.random().toString(36).slice(2, 9);
    }

    function makeBlock(type) {
        const base = { id: genBlockId(), type };
        if (type === 'text')    return { ...base, content: '' };
        if (type === 'heading') return { ...base, level: 2, text: '' };
        if (type === 'image')   return { ...base, src: '', alt: '', caption: '' };
        if (type === 'quote')   return { ...base, text: '', cite: '' };
        if (type === 'divider') return { ...base };
        if (type === 'code')    return { ...base, language: '', content: '' };
        if (type === 'callout') return { ...base, variant: 'info', text: '' };
        if (type === 'video')   return { ...base, url: '', caption: '' };
        return { ...base, content: '' };
    }

    function blocksToMarkdown(blocks) {
        return blocks.map(b => {
            if (b.type === 'text')    return b.content || '';
            if (b.type === 'heading') return '#'.repeat(b.level || 2) + ' ' + (b.text || '');
            if (b.type === 'image') {
                const md = b.src ? `![${b.alt || ''}](${b.src})` : '';
                return b.caption ? md + '\n*' + b.caption + '*' : md;
            }
            if (b.type === 'quote') {
                const lines = (b.text || '').split('\n').map(l => '> ' + l).join('\n');
                return b.cite ? lines + '\n>\n> — ' + b.cite : lines;
            }
            if (b.type === 'divider') return '---';
            if (b.type === 'code')    return '```' + (b.language || '') + '\n' + (b.content || '') + '\n```';
            if (b.type === 'callout') return '> **' + (b.variant || 'Info').toUpperCase() + '**: ' + (b.text || '');
            if (b.type === 'video')   return b.url ? `[Video](${b.url})` : '';
            return b.content || '';
        }).filter(Boolean).join('\n\n');
    }

    function blocksToHtml(blocks) {
        const parse = (t) => window.marked?.parse(t || '') || escapeHtml(t || '');
        const CALLOUT_ICONS = { info: 'ℹ', warning: '⚠', tip: '💡' };
        return blocks.map(b => {
            if (b.type === 'text') {
                return `<div class="block-text">${parse(b.content || '')}</div>`;
            }
            if (b.type === 'heading') {
                const lvl = Math.max(2, Math.min(6, b.level || 2));
                return `<h${lvl}>${escapeHtml(b.text || '')}</h${lvl}>`;
            }
            if (b.type === 'image') {
                if (!b.src) return '';
                const fig = `<img src="${escapeHtml(b.src)}" alt="${escapeHtml(b.alt||'')}">`;
                const cap = b.caption ? `<figcaption>${escapeHtml(b.caption)}</figcaption>` : '';
                return `<figure class="block-image">${fig}${cap}</figure>`;
            }
            if (b.type === 'quote') {
                const cite = b.cite ? `<cite>— ${escapeHtml(b.cite)}</cite>` : '';
                return `<blockquote class="block-quote"><p>${escapeHtml(b.text||'')}</p>${cite}</blockquote>`;
            }
            if (b.type === 'divider') {
                return '<hr class="block-divider">';
            }
            if (b.type === 'code') {
                const lang    = escapeHtml(b.language || '');
                const cls     = lang ? ` class="language-${lang}"` : '';
                const langCap = lang ? `<figcaption class="block-code-lang">${lang}</figcaption>` : '';
                return `<figure class="block-code">${langCap}<pre><code${cls}>${escapeHtml(b.content||'')}</code></pre></figure>`;
            }
            if (b.type === 'callout') {
                const v   = escapeHtml(b.variant || 'info');
                const ico = CALLOUT_ICONS[b.variant] || 'ℹ';
                return `<div class="block-callout block-callout--${v}">
                    <span class="block-callout-icon">${ico}</span>
                    <div class="block-callout-text">${parse(b.text||'')}</div>
                </div>`;
            }
            if (b.type === 'video') {
                if (!b.url) return '';
                const ytM    = b.url.match(/(?:youtube\.com\/watch\?v=|youtu\.be\/)([a-zA-Z0-9_-]{11})/);
                const vimeoM = b.url.match(/vimeo\.com\/(\d+)/);
                const cap    = b.caption ? `<figcaption>${escapeHtml(b.caption)}</figcaption>` : '';
                if (ytM) {
                    return `<figure class="block-video"><div class="block-video-wrapper"><iframe src="https://www.youtube-nocookie.com/embed/${ytM[1]}" frameborder="0" allowfullscreen></iframe></div>${cap}</figure>`;
                }
                if (vimeoM) {
                    return `<figure class="block-video"><div class="block-video-wrapper"><iframe src="https://player.vimeo.com/video/${vimeoM[1]}" frameborder="0" allowfullscreen></iframe></div>${cap}</figure>`;
                }
                return `<figure class="block-video"><a href="${escapeHtml(b.url)}" class="block-video-link" target="_blank" rel="noopener">▶ ${escapeHtml(b.url)}</a>${cap}</figure>`;
            }
            return '';
        }).filter(Boolean).join('\n');
    }

    function blockPreview(block) {
        if (block.type === 'text')    return (block.content || '').slice(0, 100).replace(/[#*_`>\-]/g, '').trim() || '(leer)';
        if (block.type === 'heading') return (block.text || '(leer)').slice(0, 100);
        if (block.type === 'image')   return block.src ? block.src.split('/').pop() : '(kein Bild)';
        if (block.type === 'quote')   return '”' + (block.text || '').slice(0, 80) + '”';
        if (block.type === 'divider') return '────────';
        if (block.type === 'code')    return (block.language ? '[' + block.language + '] ' : '') + (block.content || '').slice(0, 60).trim();
        if (block.type === 'callout') return (block.variant || 'info').toUpperCase() + ': ' + (block.text || '').slice(0, 80);
        if (block.type === 'video')   return block.url || '(keine URL)';
        return '';
    }

    function renderBlockEditForm(block, editorKey) {
        const ek  = escapeHtml(editorKey || '__page__');
        const bid = block.id;

        if (block.type === 'text') {
            const content = escapeHtml(block.content || '');
            return `<textarea
                id="block-content-${bid}"
                class="block-inline-textarea"
                data-block-id="${bid}"
                data-editor-key="${ek}"
                placeholder="Text schreiben… tippe / für weitere Blöcke"
                oninput="autoGrow(this);handleSlashCommand('${ek}','${bid}',event)"
            >${content}</textarea>`;
        }

        if (block.type === 'heading') {
            const lvl = block.level || 2;
            const lvlOptions = [2,3,4].map(n =>
                `<option value="${n}" ${lvl===n?'selected':''}>${n}</option>`
            ).join('');
            return `
                <div class="block-inline-heading-wrap">
                    <div class="block-inline-level-bar" id="lvlpick-${bid}">
                        ${[2,3,4].map(n =>
                            `<button type="button"
                                     onclick="setHeadingLevel('${bid}',${n},this)"
                                     class="${lvl===n?'active':''}">H${n}</button>`
                        ).join('')}
                    </div>
                    <select id="block-level-${bid}" class="sr-only">${lvlOptions}</select>
                    <input type="text" id="block-text-${bid}"
                           class="block-inline-heading level-${lvl}"
                           value="${escapeHtml(block.text||'')}"
                           placeholder="Überschrift…">
                </div>`;
        }

        if (block.type === 'image') {
            if (!block.src) {
                return `
                    <div class="block-inline-image-empty" onclick="openBlockImagePicker('${bid}')">
                        ${icon('image', 32)}
                        <span>Bild auswählen…</span>
                        <input type="hidden" id="block-src-${bid}" value="">
                        <input type="hidden" id="block-alt-${bid}" value="">
                        <input type="hidden" id="block-caption-${bid}" value="">
                    </div>`;
            }
            return `
                <figure class="block-inline-image-figure">
                    <div class="block-inline-image-container">
                        <img src="${escapeHtml(block.src)}" alt="${escapeHtml(block.alt||'')}">
                        <div class="block-inline-image-overlay" onclick="openBlockImagePicker('${bid}')">
                            ${icon('image', 16)} Bild ändern
                        </div>
                    </div>
                    <input id="block-alt-${bid}" type="text"
                           class="block-inline-caption"
                           placeholder="Alt-Text (Bildbeschreibung)"
                           value="${escapeHtml(block.alt||'')}">
                    <input id="block-caption-${bid}" type="text"
                           class="block-inline-caption"
                           placeholder="Bildunterschrift (optional)"
                           value="${escapeHtml(block.caption||'')}">
                    <input type="hidden" id="block-src-${bid}" value="${escapeHtml(block.src||'')}">
                </figure>`;
        }

        if (block.type === 'quote') {
            return `
                <blockquote class="block-inline-quote">
                    <textarea id="block-text-${bid}"
                              class="block-inline-textarea"
                              placeholder="Das Zitat…"
                              oninput="autoGrow(this)">${escapeHtml(block.text||'')}</textarea>
                    <footer class="block-inline-quote-footer">
                        <span class="quote-dash">—</span>
                        <input id="block-cite-${bid}" type="text"
                               class="block-inline-cite"
                               placeholder="Quelle"
                               value="${escapeHtml(block.cite||'')}">
                    </footer>
                </blockquote>`;
        }

        if (block.type === 'divider') {
            return '<hr class="block-inline-divider">';
        }

        if (block.type === 'code') {
            const langs = ['','php','javascript','typescript','html','css','json','yaml','bash','python','sql','rust','go'];
            const langOptions = langs.map(l =>
                `<option value="${l}" ${block.language===l?'selected':''}>${l||'— Sprache wählen —'}</option>`
            ).join('');
            return `
                <div class="block-inline-code">
                    <div class="block-inline-code-header">
                        <select id="block-lang-${bid}" class="block-inline-lang-select">${langOptions}</select>
                    </div>
                    <textarea id="block-content-${bid}"
                              class="block-inline-code-textarea"
                              placeholder="Code hier…"
                              spellcheck="false" autocorrect="off" autocapitalize="off"
                              oninput="autoGrow(this)">${escapeHtml(block.content||'')}</textarea>
                </div>`;
        }

        if (block.type === 'callout') {
            const v = block.variant || 'info';
            const ICONS = { info: 'ℹ', warning: '⚠', tip: '💡' };
            return `
                <div class="block-inline-callout block-callout--${v}"
                     id="block-callout-${bid}" data-variant="${v}">
                    <div class="block-inline-callout-header">
                        <span class="block-callout-icon">${ICONS[v]||'ℹ'}</span>
                        <div class="block-inline-callout-types">
                            <button type="button" class="${v==='info'?'active':''}"
                                    onclick="setCalloutVariant('${bid}','info',this)"
                                    title="Info">ℹ</button>
                            <button type="button" class="${v==='warning'?'active':''}"
                                    onclick="setCalloutVariant('${bid}','warning',this)"
                                    title="Warnung">⚠</button>
                            <button type="button" class="${v==='tip'?'active':''}"
                                    onclick="setCalloutVariant('${bid}','tip',this)"
                                    title="Tipp">💡</button>
                        </div>
                    </div>
                    <textarea id="block-text-${bid}"
                              class="block-inline-textarea block-inline-callout-text-area"
                              placeholder="Hinweis-Text…"
                              oninput="autoGrow(this)">${escapeHtml(block.text||'')}</textarea>
                </div>`;
        }

        if (block.type === 'video') {
            return `
                <div class="block-inline-video">
                    <div class="block-inline-video-url-row">
                        ${icon('play-circle', 16)}
                        <input id="block-url-${bid}" type="url"
                               class="block-inline-url-input"
                               placeholder="YouTube oder Vimeo URL…"
                               value="${escapeHtml(block.url||'')}">
                    </div>
                    <input id="block-caption-${bid}" type="text"
                           class="block-inline-caption"
                           placeholder="Beschriftung (optional)"
                           value="${escapeHtml(block.caption||'')}">
                </div>`;
        }

        return '';
    }

    function renderPageEditor(page) {
        const formSchema = page?.formSchema ?? {};
        const hasBlueprint = Object.keys(formSchema).length > 0;

        if (hasBlueprint) {
            // Blueprint-driven editor — same field layout as entries, but with page-specific header and save handler.
            const fieldsHtml = generateFieldsHtml(formSchema, page?.content ?? {});

            contentArea.innerHTML = `
                <div class="editor-container">
                    <div class="editor-header">
                        <button class="btn btn-outline" onclick="router.navigate('#/pages')">← Zurück</button>
                        <div class="editor-header-actions">
                            <span class="autosave-status" id="autosave-status"></span>
                            <button class="btn btn-success" id="save-page-btn">Seite speichern</button>
                        </div>
                    </div>
                    ${page ? renderPageLocaleTabs(page) : ''}

                    <form id="entry-form" class="form-grid" onsubmit="return false">
                        <div class="editor-field">
                            <label for="page-slug">Slug</label>
                            <input type="text" id="page-slug" value="${escapeHtml(page?.slug || '')}" readonly>
                        </div>
                        ${fieldsHtml}
                    </form>
                </div>`;

            document.getElementById('save-page-btn')
                .addEventListener('click', () => savePage());
        } else {
            // Existing hardcoded block editor — unchanged
            _blockEditors['__page__'] = _makeBlockState('block-list');
            const rawBlocks = page?.content?.blocks;
            if (rawBlocks) {
                try { _blockEditors['__page__'].blocks = JSON.parse(rawBlocks); } catch (e) {}
            }
            // Migrate legacy plain-content page to a single text block
            if (_blockEditors['__page__'].blocks.length === 0) {
                const legacy = page?.content?.content || '';
                if (legacy.trim()) _blockEditors['__page__'].blocks = [{ id: genBlockId(), type: 'text', content: legacy }];
            }

            const templates = store.get('siteConfig')?.templates || {};
            const templateOptions = Object.entries(templates).map(([k, v]) =>
                `<option value="${escapeHtml(k)}" ${page?.template === k ? 'selected' : ''}>${escapeHtml(v)}</option>`
            ).join('');

            const slug     = page?.slug || '';
            const title    = page?.content?.title || page?.title || '';
            const subtitle = page?.content?.subtitle || '';
            const tmpl     = page?.template || 'default';

            contentArea.innerHTML = `
                <div class="editor-container block-page-editor">
                    <div class="editor-header">
                        <button class="btn btn-outline" onclick="router.navigate('#/pages')">← Zurück</button>
                        <div class="editor-header-actions">
                            <span class="autosave-status autosave-idle" id="autosave-status"></span>
                            <button type="button" class="btn btn-outline btn-preview-toggle" id="preview-toggle-btn-__page__" onclick="toggleBlockPreview('__page__')">
                                ${icon('eye', 15)} Vorschau
                            </button>
                            <button class="btn btn-success" id="save-page-btn">Seite speichern</button>
                        </div>
                    </div>
                    ${page ? renderPageLocaleTabs(page) : ''}

                    <div class="editor-fields">
                        <div class="editor-field">
                            <label for="page-slug">Slug</label>
                            <input type="text" id="page-slug" value="${escapeHtml(slug)}" ${page ? 'readonly' : ''} placeholder="my-page">
                        </div>
                        <div class="editor-field">
                            <label for="field-title">Titel</label>
                            <input type="text" id="field-title" value="${escapeHtml(title)}" placeholder="Seitentitel">
                        </div>
                        <div class="editor-field">
                            <label for="field-subtitle">Untertitel</label>
                            <input type="text" id="field-subtitle" value="${escapeHtml(subtitle)}" placeholder="Untertitel">
                        </div>
                        <div class="editor-field">
                            <label for="page-template">Template</label>
                            <select id="page-template">
                                <option value="default" ${tmpl === 'default' ? 'selected' : ''}>Default</option>
                                ${templateOptions}
                            </select>
                        </div>
                    </div>

                    <div class="block-editor-with-preview" id="editor-area-__page__">
                        <div class="block-editor-pane">
                            <div class="block-list" id="block-list"></div>
                        </div>
                        <div class="block-preview-pane" id="block-preview-pane-__page__" style="display:none">
                            <div class="block-preview-toolbar">
                                <span class="block-preview-label">${icon('eye', 14)} Vorschau</span>
                                <div class="preview-width-toggles">
                                    <button type="button" class="preview-width-btn active" data-width="desktop" onclick="setPreviewWidth('__page__','desktop',this)" title="Desktop">
                                        ${icon('monitor', 14)}
                                    </button>
                                    <button type="button" class="preview-width-btn" data-width="mobile" onclick="setPreviewWidth('__page__','mobile',this)" title="Mobil">
                                        ${icon('smartphone', 14)}
                                    </button>
                                </div>
                            </div>
                            <div class="block-preview-scroll">
                                <div class="block-preview-content" id="block-preview-content-__page__">
                                    <p class="preview-empty-state">Tippe etwas, um die Vorschau zu sehen.</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>`;

            document.getElementById('save-page-btn').addEventListener('click', () => savePage());
            _renderBlockList('__page__', _blockEditors['__page__']);
        }
    }

    /**
     * Render locale tabs for page editor.
     */
    function renderPageLocaleTabs(page) {
        const locales = store.get('availableLocales') || [];
        if (locales.length <= 1) return '';

        const translations = page.translations || {};
        const currentLocale = store.get('currentLocale') || page.locale || 'en';

        let tabsHtml = '<div class="locale-tabs">';
        tabsHtml += '<span class="locale-tabs-label">Languages:</span>';
        tabsHtml += '<div class="locale-tabs-list">';

        locales.forEach(locale => {
            const trans = translations[locale.code] || {};
            const exists = trans.exists === true;
            const isActive = locale.code === currentLocale;
            const statusClass = exists ? 'translated' : 'missing';
            const indicator = exists ? '●' : '○';

            tabsHtml += `<button class="locale-tab ${statusClass} ${isActive ? 'active' : ''}"
                onclick="switchPageToLocale('${escapeHtml(page.slug)}','${locale.code}')"
                title="${escapeHtml(locale.name)} (${locale.code}) - ${exists ? 'Translated' : 'Not translated'}">
                <span class="locale-tab-indicator">${indicator}</span>
                <span class="locale-tab-name">${escapeHtml(locale.name)}</span>
            </button>`;
        });

        tabsHtml += '</div></div>';
        return tabsHtml;
    }

    /**
     * Switch page to a different locale.
     */
    window.switchPageToLocale = async function(slug, targetLocale) {
        showLoading();
        try {
            await store.setLocale(targetLocale);
            // store.setLocale calls router.refresh() which re-runs the route handler
        } catch (err) {
            showToast(`Error switching locale: ${err.message}`, 'error');
        } finally {
            hideLoading();
        }
    };

    // ── Block Editor Actions (unified) ─────────────────────────────────

    window.removeBlock = async function(key, id) {
        if (!await showConfirm('Block entfernen?')) return;
        const state = _blockEditors[key];
        if (!state) return;
        _collectFromDom(state);
        state.blocks = state.blocks.filter(b => b.id !== id);
        _renderBlockList(key, state);
        _syncBlocks(state);
    };

    window.showBlockPickerAt = function(key, insertIndex) {
        window._blockPickerTarget = { key, insertIndex };
        document.getElementById('block-picker-modal')?.remove();
        const modal = document.createElement('div');
        modal.id = 'block-picker-modal';
        modal.className = 'modal-overlay';
        modal.innerHTML = `
            <div class="modal block-picker-dialog" role="dialog" aria-label="Block hinzufügen">
                <div class="modal-header">
                    <h3>Block hinzufügen</h3>
                    <button type="button" class="modal-close" onclick="closeBlockPicker()">✕</button>
                </div>
                <div class="block-picker-grid">
                    ${BLOCK_TYPES.map(t => `
                        <button type="button" class="block-picker-card" onclick="addBlockAt('${escapeHtml(key)}','${t.type}',${insertIndex})">
                            <span class="block-picker-icon">${icon(t.icon, 28)}</span>
                            <span class="block-picker-label">${escapeHtml(t.label)}</span>
                            <span class="block-picker-desc">${escapeHtml(t.desc)}</span>
                        </button>`).join('')}
                </div>
            </div>`;
        document.body.appendChild(modal);
        modal.addEventListener('click', e => { if (e.target === modal) closeBlockPicker(); });
        // Keyboard: Escape closes
        modal.addEventListener('keydown', e => { if (e.key === 'Escape') closeBlockPicker(); });
    };

    window.closeBlockPicker = function() {
        document.getElementById('block-picker-modal')?.remove();
        window._blockPickerTarget = null;
    };

    window.addBlockAt = function(key, type, insertIndex) {
        closeBlockPicker();
        const state = _blockEditors[key];
        if (!state) return;
        _collectFromDom(state);
        const newBlock = makeBlock(type);
        state.blocks.splice(insertIndex, 0, newBlock);
        _renderBlockList(key, state);
        _syncBlocks(state);
        setTimeout(() => {
            const card = document.getElementById(`block-card-${newBlock.id}`);
            card?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            card?.querySelector('textarea,input:not([type=hidden])')?.focus();
        }, 40);
    };

    window.addBlock = function(key, type) {
        const state = _blockEditors[key];
        if (!state) return;
        addBlockAt(key, type, state.blocks.length);
    };

    window.showBlockMenu = function(key, id, btn) {
        document.querySelectorAll('.block-context-menu').forEach(m => m.remove());
        const menu = document.createElement('div');
        menu.className = 'block-context-menu';
        menu.innerHTML = `
            <button type="button" onclick="duplicateBlock('${escapeHtml(key)}','${escapeHtml(id)}')">
                ${icon('copy', 14)} Duplizieren
            </button>
            <hr class="block-menu-divider">
            <button type="button" class="danger" onclick="removeBlock('${escapeHtml(key)}','${escapeHtml(id)}')">
                ${icon('trash-2', 14)} Entfernen
            </button>`;
        // Append to body and position fixed below the button
        document.body.appendChild(menu);
        const rect = btn.getBoundingClientRect();
        menu.style.position = 'fixed';
        menu.style.top  = (rect.bottom + 4) + 'px';
        menu.style.right = (window.innerWidth - rect.right) + 'px';
        menu.style.left  = 'auto';
        const close = (e) => {
            if (!menu.contains(e.target) && e.target !== btn) {
                menu.remove();
                document.removeEventListener('click', close);
            }
        };
        setTimeout(() => document.addEventListener('click', close), 0);
    };

    window.duplicateBlock = function(key, id) {
        document.querySelectorAll('.block-context-menu').forEach(m => m.remove());
        const state = _blockEditors[key];
        if (!state) return;
        _collectFromDom(state);
        const idx = state.blocks.findIndex(b => b.id === id);
        if (idx < 0) return;
        const copy = JSON.parse(JSON.stringify(state.blocks[idx]));
        copy.id = genBlockId();
        state.blocks.splice(idx + 1, 0, copy);
        _renderBlockList(key, state);
        _syncBlocks(state);
    };

    window.insertMarkdownBlock = function(blockId, before, after) {
        const ta = document.getElementById(`block-content-${blockId}`);
        if (!ta) return;
        const s = ta.selectionStart, e = ta.selectionEnd;
        const sel = ta.value.substring(s, e);
        ta.value = ta.value.substring(0, s) + before + sel + after + ta.value.substring(e);
        ta.setSelectionRange(s + before.length, s + before.length + sel.length);
        ta.focus();
    };

    window.openBlockImagePicker = async function(blockId) {
        window._blockImageTarget = blockId;
        await openFilePickerModal();
    };

    // ── Drag & Drop ───────────────────────────────────────────────────────────

    function _initDragDrop(editorKey) {
        const state = _blockEditors[editorKey];
        if (!state) return;
        const container = document.getElementById(state.containerId);
        // Guard: only attach once per container element lifetime
        if (!container || container._dndAttached) return;
        container._dndAttached = true;

        // Use state object to share drag state across all handlers
        state._dragId      = null;
        state._dropTarget  = null;

        container.addEventListener('dragstart', e => {
            // Block drag initiation from text inputs
            if (e.target.closest('textarea, input, select')) {
                e.preventDefault();
                return;
            }
            const card = e.target.closest('.block-card[draggable]');
            if (!card || card.dataset.editorKey !== editorKey) return;
            state._dragId = card.dataset.blockId;
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', state._dragId);
            card.classList.add('block-dragging');
        });

        container.addEventListener('dragend', () => {
            container.querySelectorAll('.block-dragging').forEach(el => el.classList.remove('block-dragging'));
            container.querySelectorAll('.drop-before,.drop-after').forEach(el => el.classList.remove('drop-before', 'drop-after'));
            state._dragId     = null;
            state._dropTarget = null;
        });

        container.addEventListener('dragover', e => {
            e.preventDefault();
            e.dataTransfer.dropEffect = 'move';
            const wrapper = e.target.closest('.block-wrapper');
            if (!wrapper || wrapper.dataset.blockId === state._dragId) return;
            if (state._dropTarget && state._dropTarget !== wrapper) {
                state._dropTarget.classList.remove('drop-before', 'drop-after');
            }
            state._dropTarget = wrapper;
            const rect  = wrapper.getBoundingClientRect();
            const isTop = e.clientY < rect.top + rect.height / 2;
            wrapper.classList.toggle('drop-before', isTop);
            wrapper.classList.toggle('drop-after', !isTop);
        });

        container.addEventListener('dragleave', e => {
            if (!container.contains(e.relatedTarget)) {
                state._dropTarget?.classList.remove('drop-before', 'drop-after');
                state._dropTarget = null;
            }
        });

        container.addEventListener('drop', e => {
            e.preventDefault();
            const fromId = state._dragId || e.dataTransfer.getData('text/plain');
            const wrapper = e.target.closest('.block-wrapper');
            if (!wrapper || !fromId) return;
            const toId = wrapper.dataset.blockId;
            if (!toId || fromId === toId) return;
            const before = wrapper.classList.contains('drop-before');
            wrapper.classList.remove('drop-before', 'drop-after');
            _collectFromDom(state);
            const fromIdx = state.blocks.findIndex(b => b.id === fromId);
            let   toIdx   = state.blocks.findIndex(b => b.id === toId);
            if (fromIdx < 0 || toIdx < 0) return;
            const [moved] = state.blocks.splice(fromIdx, 1);
            toIdx = state.blocks.findIndex(b => b.id === toId);
            state.blocks.splice(before ? toIdx : toIdx + 1, 0, moved);
            _renderBlockList(editorKey, state);
            _syncBlocks(state);
        });
    }

    // ── Bubble Menu ───────────────────────────────────────────────────────────

    function _showBubbleMenu(blockId, rect) {
        const existing = document.getElementById('block-bubble-menu');
        if (existing) existing.remove();
        const menu = document.createElement('div');
        menu.id = 'block-bubble-menu';
        menu.className = 'block-bubble-menu';
        menu.innerHTML = `
            <button type="button" onmousedown="event.preventDefault();insertMarkdownBlock('${blockId}','**','**')" title="Fett"><strong>B</strong></button>
            <button type="button" onmousedown="event.preventDefault();insertMarkdownBlock('${blockId}','*','*')" title="Kursiv"><em>I</em></button>
            <button type="button" onmousedown="event.preventDefault();insertMarkdownBlock('${blockId}','~~','~~')" title="Durchgestrichen"><s>S</s></button>
            <button type="button" onmousedown="event.preventDefault();insertMarkdownBlock('${blockId}','[','](url)')" title="Link">↗</button>
            <span class="bubble-sep"></span>
            <button type="button" onmousedown="event.preventDefault();insertMarkdownBlock('${blockId}','## ','')" title="H2">H2</button>
            <button type="button" onmousedown="event.preventDefault();insertMarkdownBlock('${blockId}','### ','')" title="H3">H3</button>`;
        document.body.appendChild(menu);
        const mRect = menu.getBoundingClientRect();
        const top  = Math.max(8, rect.top + window.scrollY - mRect.height - 6);
        const left = Math.max(8, Math.min(
            rect.left + window.scrollX + (rect.width - mRect.width) / 2,
            window.innerWidth - mRect.width - 8
        ));
        menu.style.top  = top + 'px';
        menu.style.left = left + 'px';
    }

    document.addEventListener('mouseup', e => {
        // Only show bubble menu for text blocks (not code blocks)
        const ta = e.target.closest('textarea.block-inline-textarea[id^="block-content-"]');
        if (!ta) {
            if (!e.target.closest('#block-bubble-menu')) {
                document.getElementById('block-bubble-menu')?.remove();
            }
            return;
        }
        setTimeout(() => {
            if (ta.selectionStart === ta.selectionEnd) {
                document.getElementById('block-bubble-menu')?.remove();
                return;
            }
            const blockId = ta.id.replace('block-content-', '');
            const rect = ta.getBoundingClientRect();
            _showBubbleMenu(blockId, { top: rect.top, left: rect.left, width: rect.width });
        }, 10);
    });

    document.addEventListener('keyup', e => {
        const ta = e.target.closest('textarea[id^="block-content-"]');
        if (!ta) return;
        if (ta.selectionStart === ta.selectionEnd) {
            document.getElementById('block-bubble-menu')?.remove();
        }
    });

    // ── Slash Command ─────────────────────────────────────────────────────────

    window.handleSlashCommand = function(editorKey, blockId, event) {
        const ta = event.target;
        const pos = ta.selectionStart;
        const val = ta.value;
        if (val[pos - 1] !== '/') { _hideSlashPicker(); return; }
        const before = val.substring(0, pos - 1);
        if (before !== '' && !/[\n\s]$/.test(before)) { _hideSlashPicker(); return; }
        _showSlashPicker(editorKey, blockId, ta, pos);
    };

    function _showSlashPicker(editorKey, blockId, ta, slashPos) {
        _hideSlashPicker();
        const picker = document.createElement('div');
        picker.id = 'slash-picker';
        picker.className = 'slash-picker';
        picker.innerHTML = BLOCK_TYPES.filter(t => t.type !== 'text').map(t => `
            <button type="button" class="slash-picker-item" data-type="${t.type}">
                ${icon(t.icon, 16)}
                <span class="slash-picker-name">${escapeHtml(t.label)}</span>
                <span class="slash-picker-desc">${escapeHtml(t.desc)}</span>
            </button>`).join('');
        const rect = ta.getBoundingClientRect();
        document.body.appendChild(picker);
        picker.style.top  = (rect.bottom + window.scrollY + 4) + 'px';
        picker.style.left = (rect.left  + window.scrollX) + 'px';
        picker.querySelectorAll('button').forEach(btn => {
            btn.addEventListener('mousedown', e => {
                e.preventDefault();
                ta.value = ta.value.substring(0, slashPos - 1) + ta.value.substring(slashPos);
                const state = _blockEditors[editorKey];
                if (!state) return;
                _collectFromDom(state);
                const idx = state.blocks.findIndex(b => b.id === blockId);
                const insertIdx = idx >= 0 ? idx + 1 : state.blocks.length;
                const newBlock = makeBlock(btn.dataset.type);
                state.blocks.splice(insertIdx, 0, newBlock);
                _renderBlockList(editorKey, state);
                _syncBlocks(state);
                _hideSlashPicker();
                setTimeout(() => {
                    const card = document.getElementById(`block-card-${newBlock.id}`);
                    card?.querySelector('textarea,input:not([type=hidden])')?.focus();
                }, 40);
            });
        });
        const close = e => {
            if (!picker.contains(e.target)) { _hideSlashPicker(); document.removeEventListener('click', close); }
        };
        setTimeout(() => document.addEventListener('click', close), 0);
    }

    function _hideSlashPicker() {
        document.getElementById('slash-picker')?.remove();
    }

    // ── Inline Block Helpers ──────────────────────────────────────────────────

    window.autoGrow = function(ta) {
        ta.style.height = 'auto';
        ta.style.height = ta.scrollHeight + 'px';
    };

    window.setHeadingLevel = function(blockId, level, btn) {
        const sel = document.getElementById(`block-level-${blockId}`);
        if (sel) sel.value = level;
        const input = document.getElementById(`block-text-${blockId}`);
        if (input) input.className = input.className.replace(/level-\d/, `level-${level}`);
        btn?.closest('.block-inline-level-bar')
           ?.querySelectorAll('button')
           ?.forEach(b => b.classList.toggle('active', b === btn));
        input?.focus();
        // Trigger preview + autosave
        const editorKey = input?.closest('[data-editor-key]')?.dataset.editorKey || '__page__';
        _schedulePreviewUpdate(editorKey);
        _scheduleAutosave(editorKey);
    };

    window.setCalloutVariant = function(blockId, variant, btn) {
        const container = document.getElementById(`block-callout-${blockId}`);
        if (!container) return;
        container.dataset.variant = variant;
        container.className = container.className.replace(/block-callout--\S+/, `block-callout--${variant}`);
        const ICONS = { info: 'ℹ', warning: '⚠', tip: '💡' };
        const iconEl = container.querySelector('.block-callout-icon');
        if (iconEl) iconEl.textContent = ICONS[variant] || 'ℹ';
        btn?.closest('.block-inline-callout-types')
           ?.querySelectorAll('button')
           ?.forEach(b => b.classList.toggle('active', b === btn));
        // Trigger preview update
        const editorKey = container.closest('[data-editor-key]')?.dataset.editorKey || '__page__';
        _schedulePreviewUpdate(editorKey);
        _scheduleAutosave(editorKey);
    };

    // ── Live Preview ─────────────────────────────────────────────────────────

    const _previewTimers    = {};
    const _autosaveTimers   = {};

    function _updatePreview(editorKey) {
        const state = _blockEditors[editorKey];
        const el    = document.getElementById(`block-preview-content-${editorKey}`);
        if (!el || !state) return;
        _collectFromDom(state);
        el.innerHTML = state.blocks.length
            ? `<div class="blocks-content">${blocksToHtml(state.blocks)}</div>`
            : '<p class="preview-empty-state">Noch kein Inhalt zum Anzeigen.</p>';
    }

    function _schedulePreviewUpdate(editorKey) {
        clearTimeout(_previewTimers[editorKey]);
        _previewTimers[editorKey] = setTimeout(() => _updatePreview(editorKey), 200);
    }

    window.toggleBlockPreview = function(editorKey) {
        const pane = document.getElementById(`block-preview-pane-${editorKey}`);
        const area = document.getElementById(`editor-area-${editorKey}`);
        const btn  = document.getElementById(`preview-toggle-btn-${editorKey}`);
        if (!pane) return;
        const willShow = pane.style.display === 'none';
        pane.style.display = willShow ? '' : 'none';
        area?.classList.toggle('preview-active', willShow);
        btn?.classList.toggle('active', willShow);
        if (willShow) _updatePreview(editorKey);
    };

    window.setPreviewWidth = function(editorKey, width, btn) {
        const content = document.getElementById(`block-preview-content-${editorKey}`);
        if (content) content.style.maxWidth = width === 'mobile' ? '375px' : '';
        btn?.closest('.preview-width-toggles')
           ?.querySelectorAll('.preview-width-btn')
           ?.forEach(b => b.classList.toggle('active', b === btn));
    };

    // ── Autosave ──────────────────────────────────────────────────────────────

    function _setAutosaveStatus(status) {
        const el = document.getElementById('autosave-status');
        if (!el) return;
        const map = {
            idle:    { text: '',                          cls: 'idle' },
            pending: { text: 'Ungespeichert…',           cls: 'pending' },
            saving:  { text: 'Speichern…',               cls: 'saving' },
            saved:   { text: '✓ ' + new Date().toLocaleTimeString('de', { hour: '2-digit', minute: '2-digit' }), cls: 'saved' },
            error:   { text: '✗ Fehler beim Speichern',  cls: 'error' },
        };
        const s = map[status] || map.idle;
        el.textContent = s.text;
        el.className   = `autosave-status autosave-${s.cls}`;
    }

    function _scheduleAutosave(editorKey) {
        _setAutosaveStatus('pending');
        clearTimeout(_autosaveTimers[editorKey]);
        _autosaveTimers[editorKey] = setTimeout(async () => {
            _setAutosaveStatus('saving');
            try {
                if (editorKey === '__page__') {
                    await savePage({ silent: true });
                }
                // Entry autosave is handled inline in the entry form
                _setAutosaveStatus('saved');
            } catch {
                _setAutosaveStatus('error');
            }
        }, 2000);
    }

    // ── Page Actions ─────────────────────────────────────────

    let _previouslyAutoGeneratedSlug = '';
    let _slugManuallyEdited = false;

    // ── Global Keyboard Shortcuts ──────────────────────────────

    /**
     * Handle Ctrl+S / Cmd+S keyboard shortcut for saving entries.
     * Prevents browser save dialog and triggers save if on entry form.
     */
    document.addEventListener('keydown', (e) => {
        if ((e.ctrlKey || e.metaKey) && e.key === 's') {
            e.preventDefault(); // Prevent browser save dialog
            // Trigger save if we're on the entry form page
            const saveBtn = document.getElementById('save-entry-btn');
            if (saveBtn && !saveBtn.disabled) {
                saveBtn.click();
            }
        }
    });

    /**
     * Generate a URL-friendly slug from text.
     * Converts to lowercase, replaces spaces and special characters with hyphens,
     * removes accents/diacritics, and ensures the result is URL-friendly.
     * @param {string} text - The text to convert to a slug
     * @returns {string} The generated slug
     */
    function generateSlug(text) {
        return text
            .normalize('NFD') // decompose accented characters
            .replace(/[\u0300-\u036f]/g, '') // remove accents
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, '-') // replace non-alphanumeric with hyphens
            .replace(/^-+|-+$/g, ''); // trim hyphens from start/end
    }

    window.showCreatePageModal = function () {
        contentArea.insertAdjacentHTML('beforeend', `
            <div class="modal-overlay" id="create-page-modal">
                <div class="modal">
                    <div class="modal-header">
                        <h3>Create New Page</h3>
                        <button class="modal-close" onclick="closeModal()">&times;</button>
                    </div>
                    <div class="modal-body">
                        <div class="editor-field">
                            <label for="new-page-slug">Slug (required)</label>
                            <input type="text" id="new-page-slug" placeholder="my-new-page">
                        </div>
                        <div class="editor-field">
                            <label for="new-page-title">Title</label>
                            <input type="text" id="new-page-title" placeholder="My New Page">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-outline" onclick="closeModal()">Cancel</button>
                        <button class="btn btn-primary" onclick="createPage()">Create</button>
                    </div>
                </div>
            </div>`);

        // Auto-generate slug from title
        const titleInput = document.getElementById('new-page-title');
        const slugInput = document.getElementById('new-page-slug');
        if (titleInput && slugInput) {
            titleInput.addEventListener('input', function () {
                const currentSlug = slugInput.value.trim();
                const autoSlug = this.value.trim().toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
                if (!currentSlug || currentSlug === _previouslyAutoGeneratedSlug) {
                    slugInput.value = autoSlug;
                    _previouslyAutoGeneratedSlug = autoSlug;
                }
            });
        }
    };

    window.closeModal = function () {
        document.getElementById('create-page-modal')?.remove();
    };

    window.createPage = async function () {
        const slug  = document.getElementById('new-page-slug').value.trim();
        const title = document.getElementById('new-page-title').value.trim();

        if (!slug) { showToast('Slug is required.', 'error'); return; }

        // Load templates from site config to set a default template
        await store.loadSiteConfig();
        const templates = store.get('siteConfig')?.templates || {};
        const firstTemplate = Object.keys(templates)[0] || 'default';

        const result = await store.createPage({ 
            slug, 
            title: title || slug,
            template: firstTemplate,
            content: ''
        });
        closeModal();

        if (result?.success) {
            router.navigate('#/pages/' + slug);
        } else {
            showToast(result?.message || 'Failed to create page.', 'error');
        }
    };

    window.savePage = async function (options = {}) {
        const silent   = options.silent === true;
        const currentPage = store.get('currentPage');
        const formSchema = currentPage?.formSchema ?? {};

        if (Object.keys(formSchema).length > 0) {
            // Blueprint-driven save: collect from form via FormData
            const form = document.getElementById('entry-form');
            const fd = new FormData(form);
            const payload = Object.fromEntries(fd.entries());

            // Handle multiselect arrays manually (FormData flattens them)
            for (const [name, schema] of Object.entries(formSchema)) {
                if (schema.type === 'multiselect' || schema.type === 'tags') {
                    payload[name] = fd.getAll(name);
                }
            }

            const slug = document.getElementById('page-slug')?.value.trim();
            const result = await store.updatePage(slug, payload);

            if (result?.success) {
                if (!silent) showToast('Seite gespeichert.', 'success');
                markClean();
            } else {
                if (!silent) showToast(result?.message || 'Fehler beim Speichern.', 'error');
                else throw new Error(result?.message || 'save failed');
            }
        } else {
            // Existing block editor save — unchanged
            const _pageState = _blockEditors['__page__'];
            _collectFromDom(_pageState);

            const slug     = document.getElementById('page-slug')?.value.trim();
            const title    = document.getElementById('field-title')?.value.trim();
            const subtitle = document.getElementById('field-subtitle')?.value.trim() ?? '';
            const template = document.getElementById('page-template')?.value;

            if (!slug) { if (!silent) showToast('Slug is required.', 'error'); return; }

            const content = blocksToMarkdown(_pageState.blocks);
            const blocks  = JSON.stringify(_pageState.blocks);

            const result = await store.updatePage(slug, { title, subtitle, template, content, blocks });

            if (result?.success) {
                if (!silent) showToast('Seite gespeichert.', 'success');
                markClean();
            } else {
                if (!silent) showToast(result?.message || 'Fehler beim Speichern.', 'error');
                else throw new Error(result?.message || 'save failed');
            }
        }
    };

    window.deletePage = async function (slug) {
        if (!await showConfirm(`Delete "${slug}"? This cannot be undone.`)) return;

        const result = await store.deletePage(slug);
        if (result?.success) {
            router.navigate('#/pages');
        } else {
            showToast(result?.message || 'Failed to delete page.', 'error');
        }
    };

    // ── File Actions ─────────────────────────────────────────

    window.handleFileUpload = async function (event) {
        const fileList = event.target.files;
        if (!fileList || fileList.length === 0) return;

        // handle multiple files
        const files = Array.from(fileList);
        const progressContainer = document.getElementById('upload-progress');
        if (progressContainer) progressContainer.innerHTML = '';

        for (const file of files) {
            // add progress bar for this file
            const progressId = 'progress-' + Math.random().toString(36).substr(2, 9);
            if (progressContainer) {
                progressContainer.insertAdjacentHTML('beforeend', `
                    <div class="upload-progress-item" id="${progressId}">
                        <span class="file-name">${escapeHtml(file.name)}</span>
                        <div class="upload-progress-bar">
                            <div class="upload-progress-bar-fill" id="${progressId}-fill"></div>
                        </div>
                        <span class="upload-progress-status" id="${progressId}-status"></span>
                    </div>`);
            }

            try {
                const result = await store.uploadFile(file);
                if (result?.success) {
                    if (progressContainer) {
                        const fill = document.getElementById(`${progressId}-fill`);
                        const status = document.getElementById(`${progressId}-status`);
                        if (fill) fill.style.width = '100%';
                        if (status) {
                            status.classList.add('success');
                            status.innerHTML = icon('check', 18);
                        }
                    }
                    showToast(`"${file.name}" uploaded successfully.`, 'success', 1500);
                } else {
                    if (progressContainer) {
                        const status = document.getElementById(`${progressId}-status`);
                        if (status) {
                            status.classList.add('error');
                            status.innerHTML = icon('x', 18);
                        }
                    }
                    showToast(`"${file.name}": ${result?.message || 'Upload failed.'}`, 'error');
                }
            } catch (err) {
                if (progressContainer) {
                    const status = document.getElementById(`${progressId}-status`);
                    if (status) {
                        status.classList.add('error');
                        status.innerHTML = icon('x', 18);
                    }
                }
                showToast(`"${file.name}": ${err.message || 'Upload failed.'}`, 'error');
            }
        }

        // reload files after all uploads
        await store.loadFiles();
        router.navigate('#/files');
    };

    window.deleteFile = async function (filename) {
        if (!await showConfirm(`Delete "${filename}"? This cannot be undone.`)) return;

        showLoading();
        try {
            const result = await store.deleteFile(filename);
            if (result?.success) {
                showToast(`"${filename}" deleted.`, 'success');
                router.navigate('#/files');
            } else {
                showToast(result?.message || 'Failed to delete file.', 'error');
            }
        } finally {
            hideLoading();
        }
    };

    // ── Folder Navigation ─────────────────────────────────────

    window.navigateToFolder = function (subdir) {
        router.navigate('#/files', { subdir: subdir });
    };

    window.showCreateFolderModal = function () {
        const currentSubdir = store.get('currentSubdir') || '/';
        contentArea.insertAdjacentHTML('beforeend', `
            <div class="modal-overlay" id="create-folder-modal">
                <div class="modal" style="max-width:400px;">
                    <div class="modal-header">
                        <h3>Create New Folder</h3>
                        <button class="modal-close" onclick="closeCreateFolderModal()">&times;</button>
                    </div>
                    <div class="modal-body">
                        <div class="form-field">
                            <label>Folder Name</label>
                            <input type="text" id="new-folder-name" placeholder="my-folder" autofocus>
                        </div>
                        ${currentSubdir !== '/' ? `<div class="form-field">
                            <label>Parent Folder</label>
                            <input type="text" id="create-folder-parent" value="${escapeHtml(currentSubdir)}" readonly>
                        </div>` : ''}
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-outline" onclick="closeCreateFolderModal()">Cancel</button>
                        <button class="btn btn-primary" onclick="createFolder()">Create Folder</button>
                    </div>
                </div>
            </div>`);
        const input = document.getElementById('new-folder-name');
        if (input) input.focus();
    };

    window.closeCreateFolderModal = function () {
        document.getElementById('create-folder-modal')?.remove();
    };

    window.createFolder = async function () {
        const nameInput = document.getElementById('new-folder-name');
        if (!nameInput) return;
        const name = nameInput.value.trim();
        if (!name) {
            showToast('Folder name is required.', 'error');
            return;
        }
        const parentInput = document.getElementById('create-folder-parent');
        const subdir = parentInput ? parentInput.value : '';

        showLoading();
        try {
            const result = await store.createFolder(name, subdir);
            if (result?.success) {
                showToast(`Folder "${name}" created successfully.`, 'success');
                closeCreateFolderModal();
                router.navigate('#/files', { subdir: subdir });
            } else {
                showToast(result?.message || 'Failed to create folder.', 'error');
            }
        } finally {
            hideLoading();
        }
    };

    // ── Drag and Drop Upload ───────────────────────────────────

    function initDragAndDrop() {
        const dropZone = document.getElementById('file-drop-zone');
        if (!dropZone) return;

        const handleDragOver = (e) => {
            e.preventDefault();
            e.stopPropagation();
            dropZone.classList.add('drop-zone--active');
        };

        const handleDragLeave = (e) => {
            e.preventDefault();
            e.stopPropagation();
            dropZone.classList.remove('drop-zone--active');
        };

        const handleDrop = (e) => {
            e.preventDefault();
            e.stopPropagation();
            dropZone.classList.remove('drop-zone--active');

            const files = Array.from(e.dataTransfer.files);
            if (files.length === 0) return;

            // simulate file input change event
            const fileInput = document.getElementById('file-upload-input');
            if (fileInput) {
                const dataTransfer = new DataTransfer();
                files.forEach(f => dataTransfer.items.add(f));
                fileInput.files = dataTransfer.files;
                handleFileUpload({ target: fileInput });
            }
        };

        dropZone.addEventListener('dragover', handleDragOver);
        dropZone.addEventListener('dragleave', handleDragLeave);
        dropZone.addEventListener('drop', handleDrop);

        // also handle drag on the entire content area
        const contentArea = document.getElementById('content-area');
        if (contentArea) {
            contentArea.addEventListener('dragover', (e) => {
                e.preventDefault();
                dropZone.classList.add('drop-zone--active');
            });
            contentArea.addEventListener('dragleave', (e) => {
                e.preventDefault();
                dropZone.classList.remove('drop-zone--active');
            });
            contentArea.addEventListener('drop', (e) => {
                e.preventDefault();
                dropZone.classList.remove('drop-zone--active');
                const files = Array.from(e.dataTransfer.files);
                if (files.length === 0) return;
                const fileInput = document.getElementById('file-upload-input');
                if (fileInput) {
                    const dataTransfer = new DataTransfer();
                    files.forEach(f => dataTransfer.items.add(f));
                    fileInput.files = dataTransfer.files;
                    handleFileUpload({ target: fileInput });
                }
            });
        }
    }

    // ── File Rename ────────────────────────────────────────────

    window.startRename = function (filename, btn) {
        const fileItem = btn.closest('.file-item');
        const nameEl = fileItem.querySelector('.file-name');
        const currentName = filename;

        // replace name with input
        nameEl.innerHTML = `<input type="text" class="rename-input" value="${escapeHtml(currentName)}" id="rename-input-${escapeHtml(currentName)}">`;
        const input = document.getElementById(`rename-input-${escapeHtml(currentName)}`);
        input.focus();
        input.select();

        // hide rename button, show save/cancel
        btn.style.display = 'none';
        const actionsDiv = fileItem.querySelector('.file-actions');
        actionsDiv.insertAdjacentHTML('beforeend', `
            <button class="btn-copy" onclick="confirmRename('${escapeHtml(currentName)}', '${escapeHtml(currentName)}')" title="Save">
                ${icon('check', 18)}
            </button>
            <button class="btn-icon btn-danger" onclick="cancelRename('${escapeHtml(currentName)}')" title="Cancel">
                ${icon('x', 18)}
            </button>`);

        // handle enter key
        input.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                confirmRename(currentName, currentName);
            } else if (e.key === 'Escape') {
                cancelRename(currentName);
            }
        });
    };

    window.confirmRename = async function (originalName, placeholder) {
        const input = document.getElementById(`rename-input-${escapeHtml(originalName)}`);
        if (!input) return;

        const newName = input.value.trim();
        if (!newName) {
            showToast('Filename cannot be empty.', 'error');
            return;
        }
        if (newName === originalName) {
            cancelRename(originalName);
            return;
        }

        showLoading();
        try {
            const result = await store.renameFile(originalName, newName);
            if (result?.success) {
                showToast(`Renamed to "${newName}".`, 'success');
                router.navigate('#/files');
            } else {
                showToast(result?.message || 'Rename failed.', 'error');
                cancelRename(originalName);
            }
        } finally {
            hideLoading();
        }
    };

    window.cancelRename = function (filename) {
        router.navigate('#/files');
    };

    // ── Folder Operations ──────────────────────────────────────

    window.startFolderRename = function(folderPath, currentName) {
        const folderName = folderPath.includes('/') ? folderPath.substring(folderPath.lastIndexOf('/') + 1) : folderPath;
        const parentDir = folderPath.includes('/') ? folderPath.substring(0, folderPath.lastIndexOf('/')) : '';

        const folderEl = document.querySelector(`.folder-item[data-folder-name="${folderName.toLowerCase()}"]`);
        if (!folderEl) return;

        const nameEl = folderEl.querySelector('.file-name');
        if (!nameEl) return;

        nameEl.innerHTML = `<input type="text" class="rename-input" id="folder-rename-input" value="${escapeHtml(currentName)}" onkeydown="handleFolderRenameKey(event, '${escapeHtml(folderPath)}')">`;
        const input = folderEl.querySelector('#folder-rename-input');
        if (input) {
            input.focus();
            input.select();
        }

        const actionsEl = folderEl.querySelector('.folder-actions');
        if (actionsEl) {
            actionsEl.innerHTML = `
                <button class="btn btn-sm btn-primary" onclick="confirmFolderRename('${escapeHtml(folderPath)}')">Save</button>
                <button class="btn btn-sm btn-outline" onclick="router.navigate('#/files${parentDir ? '?subdir=' + encodeURIComponent(parentDir) : ''}')">Cancel</button>
            `;
        }
    };

    window.handleFolderRenameKey = function(e, folderPath) {
        if (e.key === 'Enter') {
            e.preventDefault();
            confirmFolderRename(folderPath);
        } else if (e.key === 'Escape') {
            router.navigate('#/files');
        }
    };

    window.confirmFolderRename = async function(folderPath) {
        const input = document.getElementById('folder-rename-input');
        if (!input) return;

        const newName = input.value.trim();
        if (!newName) {
            showToast('Folder name cannot be empty.', 'error');
            return;
        }

        showLoading();
        try {
            const result = await store.renameFolder(folderPath, newName);
            if (result?.success) {
                showToast(`Folder renamed to "${newName}".`, 'success');
                const parentDir = folderPath.includes('/') ? folderPath.substring(0, folderPath.lastIndexOf('/')) : '';
                router.navigate('#/files' + (parentDir ? `?subdir=${encodeURIComponent(parentDir)}` : ''));
            } else {
                showToast(result?.message || 'Failed to rename folder.', 'error');
            }
        } catch (err) {
            showToast('Failed to rename folder.', 'error');
        } finally {
            hideLoading();
        }
    };

    window.deleteFolder = async function(folderPath) {
        const folderName = folderPath.includes('/') ? folderPath.substring(folderPath.lastIndexOf('/') + 1) : folderPath;
        if (!await showConfirm(`Delete folder "${folderName}" and all its contents? This cannot be undone.`)) return;

        showLoading();
        try {
            const result = await store.deleteFolder(folderPath, true);
            if (result?.success) {
                showToast(`Folder "${folderName}" deleted.`, 'success');
                const parentDir = folderPath.includes('/') ? folderPath.substring(0, folderPath.lastIndexOf('/')) : '';
                router.navigate('#/files' + (parentDir ? `?subdir=${encodeURIComponent(parentDir)}` : ''));
            } else {
                showToast(result?.message || 'Failed to delete folder.', 'error');
            }
        } catch (err) {
            showToast('Failed to delete folder.', 'error');
        } finally {
            hideLoading();
        }
    };

    // ── Bulk File Operations ───────────────────────────────────

    window.toggleFileSelection = function (filename, checked) {
        if (!window._selectedFiles) window._selectedFiles = [];

        if (checked) {
            if (!window._selectedFiles.includes(filename)) {
                window._selectedFiles.push(filename);
            }
        } else {
            window._selectedFiles = window._selectedFiles.filter(f => f !== filename);
        }

        updateBulkActionBar();
    };

    window.toggleSelectAllFiles = function (checked) {
        const checkboxes = document.querySelectorAll('.file-checkbox');
        checkboxes.forEach(cb => {
            cb.checked = checked;
            const filename = cb.dataset.filename;
            if (checked) {
                if (!window._selectedFiles.includes(filename)) {
                    window._selectedFiles.push(filename);
                }
            }
        });
        if (!checked) {
            window._selectedFiles = [];
        }
        updateBulkActionBar();
    };

    function updateBulkActionBar() {
        // remove existing bar
        const existing = document.querySelector('.bulk-action-bar');
        if (existing) existing.remove();

        const selected = window._selectedFiles || [];
        if (selected.length === 0) return;

        let actionsHtml = `<span class="bulk-count">${selected.length} selected</span>`;
        actionsHtml += `<button onclick="bulkCopyUrls()">Copy URLs</button>`;
        if (store.can('file.delete')) {
            actionsHtml += `<button class="bulk-danger" onclick="bulkDeleteFiles()">Delete Selected</button>`;
        }
        contentArea.insertAdjacentHTML('beforeend', `
            <div class="bulk-action-bar">
                ${actionsHtml}
            </div>`);
    }

    window.bulkCopyUrls = function () {
        const selected = window._selectedFiles || [];
        const baseUrl = window.location.origin + window.location.pathname;
        const urls = selected.map(f => baseUrl + 'uploads/' + f).join('\n');

        navigator.clipboard.writeText(urls).then(() => {
            showToast(`${selected.length} url(s) copied to clipboard.`, 'success');
        }).catch(() => {
            showToast('Failed to copy urls.', 'error');
        });
    };

    window.bulkDeleteFiles = async function () {
        const selected = window._selectedFiles || [];
        if (selected.length === 0) return;

        if (!await showConfirm(`Delete ${selected.length} file(s)? This cannot be undone.`)) return;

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
            } catch (err) {
                failCount++;
            }
        }

        hideLoading();
        showToast(`${successCount} file(s) deleted.${failCount > 0 ? ` ${failCount} failed.` : ''}`, successCount > 0 ? 'success' : 'error');
        router.navigate('#/files');
    };

    window.clearBulkSelection = function() {
        window._selectedFiles = [];
        document.querySelector('.bulk-action-bar')?.remove();
        document.querySelectorAll('.file-checkbox.checked').forEach(cb => {
            cb.classList.remove('checked');
            cb.querySelector('input')?.forEach?.(i => i.checked = false);
        });
        const selectAll = document.getElementById('select-all-checkbox');
        if (selectAll) selectAll.checked = false;
    };

    // ── Bulk Entry Operations ─────────────────────────────────

    window.toggleEntrySelection = function (entryId, checked) {
        if (!window._selectedEntries) window._selectedEntries = [];

        if (checked) {
            if (!window._selectedEntries.includes(entryId)) {
                window._selectedEntries.push(entryId);
            }
        } else {
            window._selectedEntries = window._selectedEntries.filter(e => e !== entryId);
        }

        updateBulkActionBar();
    };

    window.toggleSelectAllEntries = function (checked) {
        const checkboxes = document.querySelectorAll('.entry-checkbox');
        checkboxes.forEach(cb => {
            cb.checked = checked;
            const entryId = cb.dataset.entryId;
            if (checked && !window._selectedEntries.includes(entryId)) {
                window._selectedEntries.push(entryId);
            }
        });
        if (!checked) {
            window._selectedEntries = [];
        }
        updateBulkActionBar();
    };

    function updateBulkActionBar() {
        const existing = document.querySelector('.bulk-entry-actions');
        if (!existing) return;

        const selected = window._selectedEntries || [];
        if (selected.length === 0) {
            existing.className = 'bulk-entry-actions';
            existing.innerHTML = '';
            return;
        }

        existing.className = 'bulk-entry-actions active';
        let actionsHtml = `<span class="bulk-count">${selected.length} selected</span>`;
        if (store.can('entry.edit')) {
            actionsHtml += `<button onclick="bulkPublishEntries()">Publish Selected</button>
            <button onclick="bulkUnpublishEntries()">Unpublish Selected</button>`;
        }
        if (store.can('entry.delete')) {
            actionsHtml += `<button class="bulk-danger" onclick="bulkDeleteEntries()">Delete Selected</button>`;
        }
        existing.innerHTML = actionsHtml;
    }

    window.bulkPublishEntries = async function () {
        const selected = window._selectedEntries || [];
        if (selected.length === 0) return;

        showLoading();
        let successCount = 0;
        let failCount = 0;
        const collectionName = new URLSearchParams(window.location.search).get('name') ||
            document.querySelector('#/collections/')?.params?.name || '';

        // get current route name from the hash
        const match = window.location.hash.match(/#\/collections\/([^/]+)/);
        const colName = match ? match[1] : collectionName;

        for (const entryId of selected) {
            try {
                const result = await store.updateEntry(colName, entryId, { status: 'published' });
                if (result?.success) {
                    successCount++;
                } else {
                    failCount++;
                }
            } catch (err) {
                failCount++;
            }
        }

        hideLoading();
        showToast(`${successCount} entry(ies) published.${failCount > 0 ? ` ${failCount} failed.` : ''}`, successCount > 0 ? 'success' : 'error');
        await router.refresh();
    };

    window.bulkUnpublishEntries = async function () {
        const selected = window._selectedEntries || [];
        if (selected.length === 0) return;

        showLoading();
        let successCount = 0;
        let failCount = 0;

        const match = window.location.hash.match(/#\/collections\/([^/]+)/);
        const colName = match ? match[1] : '';

        for (const entryId of selected) {
            try {
                const result = await store.updateEntry(colName, entryId, { status: 'draft' });
                if (result?.success) {
                    successCount++;
                } else {
                    failCount++;
                }
            } catch (err) {
                failCount++;
            }
        }

        hideLoading();
        showToast(`${successCount} entry(ies) unpublished.${failCount > 0 ? ` ${failCount} failed.` : ''}`, successCount > 0 ? 'success' : 'error');
        await router.refresh();
    };

    window.bulkDeleteEntries = async function () {
        const selected = window._selectedEntries || [];
        if (selected.length === 0) return;

        if (!await showConfirm(`Delete ${selected.length} entry(ies)? This cannot be undone.`)) return;

        showLoading();
        let successCount = 0;
        let failCount = 0;

        const match = window.location.hash.match(/#\/collections\/([^/]+)/);
        const colName = match ? match[1] : '';

        for (const entryId of selected) {
            try {
                const result = await store.deleteEntry(colName, entryId);
                if (result?.success) {
                    successCount++;
                } else {
                    failCount++;
                }
            } catch (err) {
                failCount++;
            }
        }

        hideLoading();
        showToast(`${successCount} entry(ies) deleted.${failCount > 0 ? ` ${failCount} failed.` : ''}`, successCount > 0 ? 'success' : 'error');
        await router.refresh();
    };

    // ── Collection Create Wizard ──────────────────────────────

    // Wizard state
    let collectionWizardState = {
        step: 1,
        name: '',
        title: '',
        template: '',
        entryTemplate: '',
        fields: [],
    };

    window.showCreateCollectionModal = function () {
        collectionWizardState = { step: 1, name: '', title: '', template: '', entryTemplate: '', fields: [] };

        const fieldTypes = [
            { type: 'text', label: 'Text', desc: 'single-line text input' },
            { type: 'textarea', label: 'Textarea', desc: 'multi-line text' },
            { type: 'number', label: 'Number', desc: 'numeric value' },
            { type: 'email', label: 'Email', desc: 'email address' },
            { type: 'url', label: 'URL', desc: 'web address' },
            { type: 'date', label: 'Date', desc: 'date picker' },
            { type: 'checkbox', label: 'Checkbox', desc: 'yes/no toggle' },
            { type: 'select', label: 'Select', desc: 'dropdown list' },
            { type: 'tags', label: 'Tags', desc: 'comma-separated tags' },
            { type: 'image', label: 'Image', desc: 'image upload' },
            { type: 'markdown', label: 'Markdown', desc: 'markdown editor' },
        ];

        contentArea.insertAdjacentHTML('beforeend', `
            <div class="modal-overlay" id="create-collection-modal">
                <div class="modal" style="max-width:600px;">
                    <div class="modal-header">
                        <h3>Create New Collection</h3>
                        <button class="modal-close" onclick="closeCollectionWizard()">&times;</button>
                    </div>
                    <div class="modal-body">
                        <div class="wizard-steps">
                            <div class="wizard-step-indicator active" data-step="1">1</div>
                            <div class="wizard-step-indicator" data-step="2">2</div>
                            <div class="wizard-step-indicator" data-step="3">3</div>
                            <div class="wizard-step-indicator" data-step="4">4</div>
                        </div>
                        <div class="wizard-content" id="wizard-content">
                            ${renderWizardStep1(fieldTypes)}
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-outline" onclick="closeCollectionWizard()">Cancel</button>
                        <button class="btn btn-primary" id="wizard-next-btn" onclick="wizardNext()">Next</button>
                    </div>
                </div>
            </div>`);
    };

    function renderWizardStep1() {
        return `
            <h4>Step 1: Basic Info</h4>
            <div class="form-field">
                <label for="wizard-col-name">Name (slug) <span class="required">*</span></label>
                <input type="text" id="wizard-col-name" value="${escapeHtml(collectionWizardState.name)}" placeholder="my-collection" aria-describedby="wizard-col-name-help" oninput="collectionWizardState.name = this.value.trim().toLowerCase().replace(/[^a-z0-9_-]/g, '-')">
                <div class="help-text" id="wizard-col-name-help">Unique identifier using lowercase letters, numbers, hyphens and underscores.</div>
            </div>
            <div class="form-field">
                <label for="wizard-col-title">Title</label>
                <input type="text" id="wizard-col-title" value="${escapeHtml(collectionWizardState.title)}" placeholder="My Collection" aria-describedby="wizard-col-title-help">
                <div class="help-text" id="wizard-col-title-help">Display name for the collection.</div>
            </div>`;
    }

    function renderWizardStep2() {
        return `
            <h4>Step 2: Template Settings</h4>
            <div class="form-field">
                <label>Template</label>
                <input type="text" id="wizard-col-template" value="${escapeHtml(collectionWizardState.template)}" placeholder="news">
                <div class="help-text">Frontend template used to render entries (e.g., "news", "event"). Leave empty to use collection name.</div>
            </div>
            <div class="form-field">
                <label>Entry Template</label>
                <input type="text" id="wizard-col-entry-template" value="${escapeHtml(collectionWizardState.entryTemplate)}" placeholder="news-item">
                <div class="help-text">Template for individual entry pages. Leave empty for default.</div>
            </div>`;
    }

    function renderWizardStep3(fieldTypes) {
        let fieldsHtml = '';
        if (collectionWizardState.fields.length > 0) {
            fieldsHtml = '<div class="wizard-fields-list">';
            collectionWizardState.fields.forEach((f, i) => {
                fieldsHtml += `
                    <div class="wizard-field-item">
                        <span class="field-type-badge">${escapeHtml(f.type)}</span>
                        <span>${escapeHtml(f.name)}</span>
                        <button class="btn-icon btn-danger btn-sm" onclick="wizardRemoveField(${i})" title="Remove">
                            ${icon('x', 14)}
                        </button>
                    </div>`;
            });
            fieldsHtml += '</div>';
        }

        let typesGridHtml = fieldTypes.map(t => `
            <div class="field-type-option" onclick="wizardAddField('${t.type}')">
                <div class="type-name">${t.label}</div>
                <div class="type-desc">${t.desc}</div>
            </div>`).join('');

        return `
            <h4>Step 3: Add Fields</h4>
            <p style="font-size:0.85rem;color:var(--color-text-light);margin-bottom:1rem;">Click field types to add them to your collection. You can always add more later in the blueprint editor.</p>
            ${fieldsHtml}
            <div class="field-type-grid" style="margin-top:1rem;">
                ${typesGridHtml}
            </div>`;
    }

    function renderWizardStep4() {
        const fieldsList = collectionWizardState.fields.length > 0
            ? collectionWizardState.fields.map(f => `<li><code>${escapeHtml(f.name)}</code> (${f.type})</li>`).join('')
            : '<li>None (will use defaults)</li>';

        return `
            <h4>Step 4: Review and Create</h4>
            <div class="wizard-review">
                <div class="review-row">
                    <strong>Name:</strong> <code>${escapeHtml(collectionWizardState.name || '(empty)')}</code>
                </div>
                <div class="review-row">
                    <strong>Title:</strong> ${escapeHtml(collectionWizardState.title || '(uses name)')}
                </div>
                <div class="review-row">
                    <strong>Template:</strong> ${escapeHtml(collectionWizardState.template || '(uses name)')}
                </div>
                <div class="review-row">
                    <strong>Entry Template:</strong> ${escapeHtml(collectionWizardState.entryTemplate || '(default)')}
                </div>
                <div class="review-row">
                    <strong>Fields (${collectionWizardState.fields.length}):</strong>
                    <ul style="margin-top:0.25rem;padding-left:1.25rem;">${fieldsList}</ul>
                </div>
            </div>`;
    }

    window.wizardNext = function () {
        const state = collectionWizardState;

        if (state.step === 1) {
            const nameEl = document.getElementById('wizard-col-name');
            const titleEl = document.getElementById('wizard-col-title');
            state.name = nameEl ? nameEl.value.trim().toLowerCase().replace(/[^a-z0-9_-]/g, '-') : '';
            state.title = titleEl ? titleEl.value.trim() : '';
            if (!state.name) {
                showToast('Collection name is required.', 'error');
                return;
            }
            state.step = 2;
        } else if (state.step === 2) {
            const templateEl = document.getElementById('wizard-col-template');
            const entryTemplateEl = document.getElementById('wizard-col-entry-template');
            state.template = templateEl ? templateEl.value.trim() : '';
            state.entryTemplate = entryTemplateEl ? entryTemplateEl.value.trim() : '';
            state.step = 3;
        } else if (state.step === 3) {
            state.step = 4;
        } else if (state.step === 4) {
            createCollectionFromWizard();
            return;
        }

        // Re-render
        updateWizardUI();
    };

    window.wizardBack = function () {
        if (collectionWizardState.step > 1) {
            collectionWizardState.step--;
            updateWizardUI();
        }
    };

    function updateWizardUI() {
        const content = document.getElementById('wizard-content');
        const nextBtn = document.getElementById('wizard-next-btn');
        if (!content) return;

        // Update step indicators
        document.querySelectorAll('.wizard-step-indicator').forEach(el => {
            const step = parseInt(el.dataset.step);
            el.classList.toggle('active', step === collectionWizardState.step);
            el.classList.toggle('completed', step < collectionWizardState.step);
        });

        // Render current step
        const fieldTypes = [
            { type: 'text', label: 'Text', desc: 'single-line text input' },
            { type: 'textarea', label: 'Textarea', desc: 'multi-line text' },
            { type: 'number', label: 'Number', desc: 'numeric value' },
            { type: 'email', label: 'Email', desc: 'email address' },
            { type: 'url', label: 'URL', desc: 'web address' },
            { type: 'date', label: 'Date', desc: 'date picker' },
            { type: 'checkbox', label: 'Checkbox', desc: 'yes/no toggle' },
            { type: 'select', label: 'Select', desc: 'dropdown list' },
            { type: 'tags', label: 'Tags', desc: 'comma-separated tags' },
            { type: 'image', label: 'Image', desc: 'image upload' },
            { type: 'markdown', label: 'Markdown', desc: 'markdown editor' },
        ];

        switch (collectionWizardState.step) {
            case 1: content.innerHTML = renderWizardStep1(); break;
            case 2: content.innerHTML = renderWizardStep2(); break;
            case 3: content.innerHTML = renderWizardStep3(fieldTypes); break;
            case 4: content.innerHTML = renderWizardStep4(); break;
        }

        // Update buttons
        if (nextBtn) {
            if (collectionWizardState.step === 4) {
                nextBtn.textContent = 'Create Collection';
            } else {
                nextBtn.textContent = 'Next';
            }
        }

        // Add back button if not step 1
        const footer = document.querySelector('#create-collection-modal .modal-footer');
        if (footer && collectionWizardState.step > 1) {
            if (!footer.querySelector('#wizard-back-btn')) {
                const backBtn = document.createElement('button');
                backBtn.className = 'btn btn-outline';
                backBtn.id = 'wizard-back-btn';
                backBtn.textContent = 'Back';
                backBtn.onclick = wizardBack;
                footer.insertBefore(backBtn, footer.querySelector('#wizard-next-btn'));
            }
        } else if (footer) {
            const backBtn = footer.querySelector('#wizard-back-btn');
            if (backBtn) backBtn.remove();
        }
    }

    window.wizardAddField = function (type) {
        const baseName = type.toLowerCase();
        let fieldName = baseName;
        let counter = 1;
        while (collectionWizardState.fields.some(f => f.name === fieldName)) {
            fieldName = `${baseName}_${counter}`;
            counter++;
        }
        collectionWizardState.fields.push({ name: fieldName, type });
        updateWizardUI();
        showToast(`Added "${fieldName}" field.`, 'success', 1500);
    };

    window.wizardRemoveField = function (index) {
        collectionWizardState.fields.splice(index, 1);
        updateWizardUI();
    };

    async function createCollectionFromWizard() {
        const state = collectionWizardState;
        const fieldsArray = state.fields.length > 0
            ? state.fields.map(f => f.name)
            : ['title', 'date', 'excerpt', 'content'];

        showLoading();
        try {
            const result = await store.createCollection({
                name: state.name,
                title: state.title,
                template: state.template,
                entryTemplate: state.entryTemplate,
                fields: fieldsArray.join(','),
            });

            closeCollectionWizard();

            if (result?.success) {
                showToast(`Collection "${state.name}" created successfully.`, 'success');
                router.navigate('#/collections');
            } else {
                showToast(result?.message || 'Failed to create collection.', 'error');
            }
        } finally {
            hideLoading();
        }
    }

    window.closeCollectionWizard = function () {
        document.getElementById('create-collection-modal')?.remove();
    };

    // ── Site Settings ────────────────────────────────────────

    window.saveSiteSettings = async function () {
        const title = document.getElementById('site-title').value.trim();
        const description = document.getElementById('site-description').value.trim();

        showLoading();
        try {
            const result = await store.updateSiteConfig({ title, description });
            if (result?.success) {
                showToast('Site settings saved.', 'success');
            } else {
                showToast(result?.message || 'Failed to save settings.', 'error');
            }
        } finally {
            hideLoading();
        }
    };

    // ── Locale Actions ────────────────────────────────────────

    window.quickAddLocale = async function(code, name) {
        showLoading();
        try {
            const formData = new FormData();
            formData.append('action', 'add');
            formData.append('locale', code);
            formData.append('name', name);

            const result = await api.request(api.path('/api/locales/'), {
                method: 'POST',
                body: formData
            });
            if (result?.success) {
                await store.loadLocales();
                renderLanguagesSettingsTab();
                showToast(`Language "${name}" added.`, 'success');
            } else {
                showToast(result?.message || 'Failed to add language.', 'error');
            }
        } catch (err) {
            showToast(err.message, 'error');
        } finally {
            hideLoading();
        }
    };

    window.removeLocale = async function(code) {
        if (!await showConfirm(`Remove language "${code}"? This cannot be undone.`)) return;

        showLoading();
        try {
            const formData = new FormData();
            formData.append('action', 'remove');
            formData.append('locale', code);

            const result = await api.request(api.path('/api/locales/'), {
                method: 'POST',
                body: formData
            });
            if (result?.success) {
                await store.loadLocales();
                renderLanguagesSettingsTab();
                showToast('Language removed.', 'success');
            } else {
                showToast(result?.message || 'Failed to remove language.', 'error');
            }
        } catch (err) {
            showToast(err.message, 'error');
        } finally {
            hideLoading();
        }
    };

    window.addCustomLocale = async function() {
        const codeInput = document.getElementById('custom-locale-code');
        const nameInput = document.getElementById('custom-locale-name');
        const code = codeInput?.value?.trim() || '';
        const name = nameInput?.value?.trim() || '';

        if (!code || !name) {
            showToast('Please enter both a code and a display name.', 'error');
            return;
        }

        showLoading();
        try {
            const formData = new FormData();
            formData.append('action', 'add');
            formData.append('locale', code);
            formData.append('name', name);

            const result = await api.request(api.path('/api/locales/'), {
                method: 'POST',
                body: formData
            });
            if (result?.success) {
                // Clear form inputs on success
                codeInput.value = '';
                nameInput.value = '';
                await store.loadLocales();
                renderLanguagesSettingsTab();
                showToast(`Language "${name}" added.`, 'success');
            } else {
                showToast(result?.message || 'Failed to add language.', 'error');
            }
        } catch (err) {
            showToast(err.message, 'error');
        } finally {
            hideLoading();
        }
    };

    // ── User Actions ─────────────────────────────────────────

    window.showCreateUserModal = function () {
        contentArea.insertAdjacentHTML('beforeend', `
            <div class="modal-overlay" id="create-user-modal">
                <div class="modal">
                    <div class="modal-header">
                        <h3>Create New User</h3>
                        <button class="modal-close" onclick="closeCreateUserModal()">&times;</button>
                    </div>
                    <div class="modal-body">
                        <div class="form-field">
                            <label>Username <span class="required">*</span></label>
                            <input type="text" id="new-user-username" placeholder="new-username" autofocus>
                        </div>
                        <div class="form-field">
                            <label>Password <span class="required">*</span></label>
                            <input type="password" id="new-user-password" placeholder="Set a password">
                        </div>
                        <div class="form-field">
                            <label>Role</label>
                            <select id="new-user-role">
                                <option value="user">User</option>
                                <option value="redakteur">Redakteur</option>
                                <option value="admin">Admin</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-outline" onclick="closeCreateUserModal()">Cancel</button>
                        <button class="btn btn-primary" onclick="createUser()">Create User</button>
                    </div>
                </div>
            </div>`);
    };

    window.closeCreateUserModal = function () {
        document.getElementById('create-user-modal')?.remove();
    };

    window.createUser = async function () {
        const username = document.getElementById('new-user-username').value.trim();
        const password = document.getElementById('new-user-password').value;
        const role = document.getElementById('new-user-role').value;

        if (!username) {
            showToast('Username is required.', 'error');
            return;
        }
        if (!password) {
            showToast('Password is required.', 'error');
            return;
        }

        showLoading();
        try {
            const result = await store.createUser({ username, password, role });
            if (result?.success) {
                showToast(`User "${username}" created successfully.`, 'success');
                closeCreateUserModal();
                router.navigate('#/users');
            } else {
                showToast(result?.message || 'Failed to create user.', 'error');
            }
        } finally {
            hideLoading();
        }
    };

    window.showEditUserModal = function (username, role) {
        contentArea.insertAdjacentHTML('beforeend', `
            <div class="modal-overlay" id="edit-user-modal">
                <div class="modal">
                    <div class="modal-header">
                        <h3>Edit User</h3>
                        <button class="modal-close" onclick="closeEditUserModal()">&times;</button>
                    </div>
                    <div class="modal-body">
                        <div class="form-field">
                            <label>Username</label>
                            <input type="text" id="edit-user-username" value="${escapeHtml(username)}" readonly>
                        </div>
                        <div class="form-field">
                            <label>New Password (leave empty to keep current)</label>
                            <input type="password" id="edit-user-password" placeholder="New password">
                        </div>
                        <div class="form-field">
                            <label>Role</label>
                            <select id="edit-user-role">
                                <option value="user" ${role === 'user' ? 'selected' : ''}>User</option>
                                <option value="redakteur" ${role === 'redakteur' ? 'selected' : ''}>Redakteur</option>
                                <option value="admin" ${role === 'admin' ? 'selected' : ''}>Admin</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-outline" onclick="closeEditUserModal()">Cancel</button>
                        <button class="btn btn-primary" onclick="updateUser('${escapeHtml(username)}')">Save Changes</button>
                    </div>
                </div>
            </div>`);
    };

    window.closeEditUserModal = function () {
        document.getElementById('edit-user-modal')?.remove();
    };

    window.updateUser = async function (username) {
        const newPassword = document.getElementById('edit-user-password').value;
        const newRole = document.getElementById('edit-user-role').value;

        const data = { role: newRole };
        if (newPassword) {
            data.password = newPassword;
        }

        showLoading();
        try {
            const result = await store.updateUser(username, data);
            if (result?.success) {
                showToast(`User "${username}" updated successfully.`, 'success');
                closeEditUserModal();
                router.navigate('#/users');
            } else {
                showToast(result?.message || 'Failed to update user.', 'error');
            }
        } finally {
            hideLoading();
        }
    };

    window.deleteUserConfirm = async function (username) {
        if (!await showConfirm(`Delete user "${username}"? This cannot be undone.`)) return;

        showLoading();
        try {
            const result = await store.deleteUser(username);
            if (result?.success) {
                showToast(`User "${username}" deleted.`, 'success');
                router.navigate('#/users');
            } else {
                showToast(result?.message || 'Failed to delete user.', 'error');
            }
        } finally {
            hideLoading();
        }
    };

    // ── Markdown Toolbar ─────────────────────────────────────

    window.insertMarkdown = function (before, after) {
        const textarea = document.getElementById('page-content');
        if (!textarea) return;

        const start = textarea.selectionStart;
        const end   = textarea.selectionEnd;
        const sel   = textarea.value.substring(start, end);

        textarea.value =
            textarea.value.substring(0, start) + before + sel + after + textarea.value.substring(end);

        const preview = document.getElementById('markdown-preview');
        if (preview) preview.innerHTML = marked.parse(textarea.value);

        textarea.focus();
        textarea.setSelectionRange(start + before.length, start + before.length + sel.length);
    };

    // ── Blueprint Form Generation ────────────────────────────

    /**
     * Generate form field HTML from a blueprint formSchema field definition.
     * @param {string} name - Field name
     * @param {object} schema - Field schema from blueprint formSchema
     * @param {object} [entryData] - Current entry values (null for new entries)
     * @returns {string} HTML for the form field
     */
    function generateFieldHtml(name, schema, entryData) {
        // Custom fields live in entryData.fields; well-known fields (title, date…) are at top level
        const value = entryData
            ? (entryData.fields?.[name] !== undefined ? entryData.fields[name] : (entryData[name] ?? schema.default ?? ''))
            : (schema.default ?? '');
        const required = schema.required ? 'required' : '';
        const requiredMark = schema.required ? '<span class="required">*</span>' : '';
        const placeholder = schema.placeholder ? `placeholder="${escapeHtml(schema.placeholder)}"` : '';
        const fieldId = 'field-' + escapeHtml(name);
        const helpId = fieldId + '-help';
        const helpText = schema.help ? `<div class="help-text" id="${helpId}">${escapeHtml(schema.help)}</div>` : '';
        const ariaDescribedby = schema.help ? ` aria-describedby="${helpId}"` : '';
        const readonly = schema.readonly ? 'readonly' : '';
        const maxlength = schema.maxlength ? `maxlength="${schema.maxlength}"` : '';
        const widthClass = schema.width === '100%' ? ' full-width' : '';
        const ariaInvalid = 'aria-invalid="false"';

        let inputHtml = '';

        switch (schema.type) {
            case 'section':
                return '';

            case 'text':
                inputHtml = `<input type="text" name="${escapeHtml(name)}" id="field-${escapeHtml(name)}" value="${escapeHtml(value)}" ${required} ${placeholder} ${readonly} ${maxlength} ${ariaInvalid}>`;
                break;

            case 'textarea':
                inputHtml = `<textarea name="${escapeHtml(name)}" id="field-${escapeHtml(name)}" rows="4" ${required} ${placeholder} ${readonly} ${maxlength} ${ariaInvalid}>${escapeHtml(value)}</textarea>`;
                break;

            case 'number':
                const min = schema.min != null ? `min="${schema.min}"` : '';
                const max = schema.max != null ? `max="${schema.max}"` : '';
                inputHtml = `<input type="number" name="${escapeHtml(name)}" id="field-${escapeHtml(name)}" value="${escapeHtml(value)}" ${required} ${placeholder} ${readonly} ${min} ${max} ${ariaInvalid}>`;
                break;

            case 'email':
                inputHtml = `<input type="email" name="${escapeHtml(name)}" id="field-${escapeHtml(name)}" value="${escapeHtml(value)}" ${required} ${placeholder} ${readonly} ${ariaInvalid}>`;
                break;

            case 'url':
                inputHtml = `<input type="url" name="${escapeHtml(name)}" id="field-${escapeHtml(name)}" value="${escapeHtml(value)}" ${required} ${placeholder} ${readonly} ${ariaInvalid}>`;
                break;

            case 'date':
                inputHtml = `<input type="date" name="${escapeHtml(name)}" id="field-${escapeHtml(name)}" value="${escapeHtml(value)}" ${required} ${readonly} ${ariaInvalid}>`;
                break;

            case 'time':
                inputHtml = `<input type="time" name="${escapeHtml(name)}" id="field-${escapeHtml(name)}" value="${escapeHtml(value)}" ${required} ${readonly} ${ariaInvalid}>`;
                break;

            case 'checkbox':
                const checked = value ? 'checked' : '';
                inputHtml = `
                    <div class="checkbox-wrapper">
                        <input type="checkbox" name="${escapeHtml(name)}" id="field-${escapeHtml(name)}" ${checked} ${ariaInvalid}>
                        <label for="field-${escapeHtml(name)}">${escapeHtml(schema.label)}</label>
                    </div>`;
                break;

            case 'select':
                const selectOptions = (schema.options || []).map(opt =>
                    `<option value="${escapeHtml(opt.value)}" ${value === opt.value ? 'selected' : ''}>${escapeHtml(opt.label)}</option>`
                ).join('');
                inputHtml = `<select name="${escapeHtml(name)}" id="field-${escapeHtml(name)}" ${required} ${readonly} ${ariaInvalid}>${selectOptions}</select>`;
                break;

            case 'multiselect':
                const multiValues = Array.isArray(value) ? value : [];
                const multiOptions = (schema.options || []).map(opt =>
                    `<option value="${escapeHtml(opt.value)}" ${multiValues.includes(opt.value) ? 'selected' : ''}>${escapeHtml(opt.label)}</option>`
                ).join('');
                inputHtml = `<select name="${escapeHtml(name)}[]" id="field-${escapeHtml(name)}" multiple ${readonly} ${ariaInvalid}>${multiOptions}</select>`;
                break;

            case 'tags':
                const tagsValue = Array.isArray(value) ? value.join(', ') : (value || '');
                inputHtml = `<input type="text" name="${escapeHtml(name)}" id="field-${escapeHtml(name)}" class="tags-input" value="${escapeHtml(tagsValue)}" ${placeholder || 'placeholder="tag1, tag2, tag3"'} ${readonly} ${ariaInvalid}>`;
                break;

            case 'file':
            case 'image':
                const acceptAttr = schema.accept ? `accept="${escapeHtml(schema.accept)}"` : '';
                inputHtml = `
                    <div class="file-input-wrapper">
                        <input type="text" name="${escapeHtml(name)}" id="field-${escapeHtml(name)}" class="file-input" value="${escapeHtml(value)}" ${placeholder || 'placeholder="URL or filename"'} ${readonly} ${acceptAttr} ${ariaInvalid}>
                        <button type="button" class="btn btn-sm btn-outline" onclick="browseFiles('${escapeHtml(name)}')">Browse</button>
                    </div>`;
                break;

            case 'markdown':
                inputHtml = `<textarea name="${escapeHtml(name)}" id="field-${escapeHtml(name)}" class="markdown-editor" rows="8" ${required} ${placeholder || 'placeholder="Write content in Markdown..."'} ${readonly} ${ariaInvalid}>${escapeHtml(value)}</textarea>`;
                break;

            case 'blocks': {
                const blocksRaw = typeof value === 'string' ? value : (value ? JSON.stringify(value) : '[]');
                inputHtml = `
                    <div class="entry-block-editor block-editor-area" data-field="${escapeHtml(name)}">
                        <input type="hidden" name="${escapeHtml(name)}" id="entry-blocks-json-${escapeHtml(name)}" value="${escapeHtml(blocksRaw)}">
                        <div class="block-list" id="entry-block-list-${escapeHtml(name)}"></div>
                    </div>`;
                break;
            }

            case 'structure':
                const structureValue = Array.isArray(value) ? value : [];
                const structureFields = schema.fields || [];
                const structureId = `structure-${name}`;
                const fieldsJson = escapeHtml(JSON.stringify(structureFields));
                inputHtml = `
                    <div class="structure-field" id="${structureId}" data-field-name="${escapeHtml(name)}">
                        <div class="structure-blocks" id="${structureId}-blocks" data-structure-fields="${fieldsJson}">
                            ${structureValue.map((block, i) => renderStructureBlock(name, structureFields, block, i)).join('')}
                        </div>
                        <button type="button" class="structure-add-btn" onclick="addStructureBlock('${escapeHtml(name)}', '${structureId}')">
                            + Add Block
                        </button>
                    </div>`;
                break;

            default:
                inputHtml = `<input type="text" name="${escapeHtml(name)}" id="field-${escapeHtml(name)}" value="${escapeHtml(value)}" ${required} ${placeholder} ${readonly} ${ariaInvalid}>`;
        }

        // Inject aria-describedby into input HTML
        let enhancedInput = inputHtml;
        if (schema.help && ariaDescribedby) {
            // Insert aria-describedby before the closing '>' of the first tag
            enhancedInput = enhancedInput.replace(/^<([a-zA-Z0-9_-]+)/, '$1' + ariaDescribedby);
        }
        return `<div class="form-field${widthClass}">
            <label for="field-${escapeHtml(name)}">${escapeHtml(schema.label)} ${requiredMark}</label>
            ${enhancedInput}
            ${helpText}
        </div>`;
    }

    /**
     * Generate grouped field HTML from a formSchema (with section dividers).
     * Returns only the fields HTML — no container, header, or form tag.
     * Works for both Entry data shape (data.fields[name]) and Page data shape (data[name]).
     * The generateFieldHtml() function checks entryData.fields?.[name] first, then falls back to entryData[name], so pages with a flat data object work correctly via the fallback path.
     */
    function generateFieldsHtml(formSchema, data) {
        if (!formSchema || Object.keys(formSchema).length === 0) {
            return '';
        }

        const fields = Object.entries(formSchema);
        let formFieldsHtml = '';
        let currentSection = null;
        let sectionFieldsHtml = '';

        const closeSection = () => {
            if (currentSection) {
                formFieldsHtml += `
                <div class="form-section">
                    <div class="form-section-header">
                        <h3>${escapeHtml(currentSection.label || currentSection.name)}</h3>
                        ${currentSection.help ? `<p class="form-section-description">${escapeHtml(currentSection.help)}</p>` : ''}
                    </div>
                    <div class="form-section-fields form-grid">
                        ${sectionFieldsHtml}
                    </div>
                </div>`;
                sectionFieldsHtml = '';
                currentSection = null;
            }
        };

        fields.forEach(([name, schema]) => {
            if (schema.type === 'section') {
                closeSection();
                currentSection = schema;
            } else if (currentSection) {
                sectionFieldsHtml += generateFieldHtml(name, schema, data);
            } else {
                formFieldsHtml += generateFieldHtml(name, schema, data);
            }
        });

        closeSection();

        return formFieldsHtml;
    }

    /**
     * Render a complete entry form from blueprint formSchema.
     * @param {object} formSchema - The blueprint's formSchema object
     * @param {object} [entryData] - Current entry data (null for new entries)
     * @param {string} [collectionName] - Collection name for form submission
     * @param {string} [entryId] - Entry ID for editing (empty for new)
     * @returns {string} Complete form HTML
     */
    function renderEntryForm(formSchema, entryData, collectionName, entryId) {
        if (!formSchema || Object.keys(formSchema).length === 0) {
            return '<div class="text-center">No form fields defined for this collection.</div>';
        }

        const fieldsHtml = generateFieldsHtml(formSchema, entryData);

        return `
            <div class="editor-container">
                <div class="editor-header">
                    <div>
                        <button class="btn btn-outline" onclick="router.navigate('#/collections/${escapeHtml(collectionName)}')">← Back to ${escapeHtml(collectionName)}</button>
                    </div>
                    <div style="display:flex;gap:.5rem;">
                        ${entryId ? `<a href="index.php#/collections/${escapeHtml(collectionName)}/${escapeHtml(entryId)}" target="_blank" class="btn btn-outline" title="Preview on frontend">
                            ${icon('external-link', 14)}
                            Preview
                        </a>` : ''}
                        ${entryId ? `<button class="btn btn-outline" onclick="openRevisionHistory('${escapeHtml(collectionName)}','${escapeHtml(entryId)}')" title="Revision History">
                            ${icon('rotate-ccw', 14)}
                            History
                        </button>` : ''}
                        <button class="btn btn-outline" id="copy-default-btn" onclick="copyFromDefaultLocale()" title="Copy fields from default locale" style="display:none">Copy from Default</button>
                        <button class="btn btn-success" id="save-entry-btn">Save Entry</button>
                    </div>
                </div>
                ${entryId ? renderEntryLocaleTabs(entryData, collectionName, entryId) : ''}
                ${entryId && entryData ? renderMissingFieldsIndicator(entryData, collectionFormSchema || store.get('collectionFormSchema') || {}) : ''}
                <form id="entry-form" class="form-grid" method="post" action="javascript:void(0)" onsubmit="return false">
                    ${fieldsHtml}
                </form>
            </div>`;
    }

    /**
     * Render locale tabs for entry editor.
     * Shows available locales with translation status indicators.
     */
    /**
     * Calculate translation completion percentage for an entry.
     * Compares filled fields against the default locale entry.
     */
    function calculateTranslationProgress(entryData, formSchema) {
        if (!entryData || !formSchema || Object.keys(formSchema).length === 0) {
            return { percent: 0, filled: 0, total: 0 };
        }

        const formFields = Object.keys(formSchema);
        let filled = 0;
        let total = formFields.length;
        const missingFields = [];

        for (const fieldName of formFields) {
            const value = entryData.fields?.[fieldName] ?? entryData[fieldName];
            if (value !== undefined && value !== null && value !== '' && value !== false) {
                filled++;
            } else {
                missingFields.push(fieldName);
            }
        }

        return {
            percent: total > 0 ? Math.round((filled / total) * 100) : 0,
            filled: filled,
            total: total,
            missingFields: missingFields
        };
    }

    function renderEntryLocaleTabs(entryData, collectionName, entryId) {
        const locales = store.get('availableLocales') || [];
        if (locales.length <= 1) return '';

        const translations = (entryData && entryData.translations) || {};
        const currentLocale = store.get('currentLocale') || (entryData && entryData.locale) || 'en';
        const formSchema = store.get('collectionFormSchema') || {};
        const progress = calculateTranslationProgress(entryData, formSchema);

        let tabsHtml = '<div class="locale-tabs">';
        tabsHtml += '<span class="locale-tabs-label">Languages:</span>';
        tabsHtml += '<div class="locale-tabs-list">';

        locales.forEach(locale => {
            const trans = translations[locale.code] || {};
            const exists = trans.exists === true;
            const isActive = locale.code === currentLocale;
            const statusClass = exists ? 'translated' : 'missing';
            const indicator = exists ? '●' : '○';

            tabsHtml += `<button class="locale-tab ${statusClass} ${isActive ? 'active' : ''}"
                onclick="switchEntryLocale('${escapeHtml(collectionName)}','${escapeHtml(entryId)}','${locale.code}')"
                title="${escapeHtml(locale.name)} (${locale.code}) - ${exists ? 'Translated' : 'Not translated'}">
                <span class="locale-tab-indicator">${indicator}</span>
                <span class="locale-tab-name">${escapeHtml(locale.name)}</span>
                ${isActive && exists ? `<span class="locale-tab-progress" title="${progress.percent}% complete">(${progress.percent}%)</span>` : ''}
            </button>`;
        });

        tabsHtml += '</div></div>';
        
        // Add progress bar for current locale
        if (currentLocale && progress.percent > 0 && progress.percent < 100) {
            tabsHtml += `<div class="translation-progress-bar">
                <div class="translation-progress-label">Translation progress: ${progress.filled}/${progress.total} fields (${progress.percent}%)</div>
                <div class="translation-progress-track">
                    <div class="translation-progress-fill" style="width:${progress.percent}%"></div>
                </div>
            </div>`;
        } else if (currentLocale && progress.percent === 100) {
            tabsHtml += `<div class="translation-progress-bar translation-progress-complete">
                <div class="translation-progress-label">✓ Translation complete (${progress.filled}/${progress.total} fields)</div>
            </div>`;
        }

        return tabsHtml;
    }

    /**
     * Switch entry locale - reloads the entry in the selected locale.
     */
    window.switchEntryLocale = async function(collectionName, entryId, targetLocale) {
        showLoading();
        try {
            const ok = await store.setLocale(targetLocale);
            if (ok === false) {
                showToast(`Cannot switch to "${targetLocale}" — please reload the page.`, 'warning', 4000);
            }
            // router.refresh() called inside setLocale on success
        } catch (err) {
            showToast(`Error switching locale: ${err.message}`, 'error');
        } finally {
            hideLoading();
        }
    };

    // Creates a translation directly from the entry editor "no translation" state
    window.createEntryTranslationFromEditor = async function(collectionName, entryId, targetLocale) {
        showLoading();
        try {
            // First, check if translation already exists
            const currentEntry = store.get('currentEntry');
            if (currentEntry?.translations?.[targetLocale]?.exists) {
                showToast('Translation already exists — opening for editing.', 'info');
                router.navigate('#/collections/' + collectionName + '/entries/' + entryId);
                await store.setLocale(targetLocale);
                return;
            }

            // Create the translation
            const result = await store.translateEntry(collectionName, entryId, targetLocale);
            if (result?.success) {
                showToast(`Translation for ${targetLocale} created.`, 'success', 2000);
                // Navigate to the new translation to edit it
                router.navigate('#/collections/' + collectionName + '/entries/' + entryId);
                await store.setLocale(targetLocale);
            } else if (result?.message?.includes?.('already exists')) {
                // Translation already exists - open it for editing
                showToast('Translation exists — opening for editing.', 'info');
                router.navigate('#/collections/' + collectionName + '/entries/' + entryId);
                await store.setLocale(targetLocale);
            } else {
                showToast(result?.message || 'Failed to create translation.', 'error');
            }
        } catch (err) {
            showToast(`Error: ${err.message}`, 'error');
        } finally {
            hideLoading();
        }
    };

    /**
     * Copy fields from the default locale entry to the current entry.
     * Used when creating a new translation.
     */
    window.copyFromDefaultLocale = async function() {
        const collectionName = store.get('currentCollectionName');
        const entryData = store.get('currentEntry');
        if (!collectionName || !entryData) {
            showToast('No collection or entry loaded.', 'warning');
            return;
        }

        const currentLocale = store.get('currentLocale');
        const defaultLocale = store.get('defaultLocale') || 'de';
        
        if (currentLocale === defaultLocale) {
            showToast('Already editing the default locale.', 'info');
            return;
        }

        if (!confirm('Copy all fields from the default locale (' + defaultLocale + ') to this translation? This will overwrite any existing values.')) {
            return;
        }

        showLoading();
        try {
            // Get the default locale entry from the store (already loaded by loadEntry)
            let defaultEntry = store.get('defaultEntry');
            
            // If not in store, load it now
            if (!defaultEntry) {
                const baseId = entryData.base_id || entryData.id;
                await store.loadEntry(collectionName, baseId);
                defaultEntry = store.get('defaultEntry');
            }
            
            if (!defaultEntry) {
                showToast('Could not load default locale entry.', 'error');
                return;
            }

            // Get the form schema
            const formSchema = store.get('collectionFormSchema') || {};
            const formFields = Object.keys(formSchema);
            
            // Copy fields from default locale to current form
            let copiedCount = 0;
            for (const fieldName of formFields) {
                const defaultValue = defaultEntry.fields?.[fieldName] ?? defaultEntry[fieldName];
                if (defaultValue !== undefined && defaultValue !== null && defaultValue !== '') {
                    const fieldEl = document.getElementById('field-' + fieldName);
                    if (fieldEl) {
                        if (fieldEl.type === 'checkbox') {
                            fieldEl.checked = defaultValue === true || defaultValue === '1' || defaultValue === 'true';
                        } else {
                            fieldEl.value = defaultValue;
                        }
                        copiedCount++;
                    }
                }
            }

            // Trigger input events to update form state
            document.querySelectorAll('#entry-form input, #entry-form textarea, #entry-form select').forEach(el => {
                el.dispatchEvent(new Event('input', { bubbles: true }));
                el.dispatchEvent(new Event('change', { bubbles: true }));
            });

            showToast('Copied ' + copiedCount + ' fields from ' + defaultLocale + '.', 'success', 3000);
            captureFormSnapshot();
        } catch (err) {
            showToast('Error copying fields: ' + err.message, 'error');
        } finally {
            hideLoading();
        }
    };

    /**
     * Render a missing fields indicator below the locale tabs.
     * Shows which fields are missing in the current translation.
     */
    function renderMissingFieldsIndicator(entryData, formSchema) {
        const currentLocale = store.get('currentLocale');
        const defaultLocale = store.get('defaultLocale') || 'de';
        
        // Only show for non-default locales
        if (currentLocale === defaultLocale) return '';
        
        const progress = calculateTranslationProgress(entryData, formSchema);
        if (progress.missingFields.length === 0) return '';
        
        const defaultLocaleName = (store.get('availableLocales') || []).find(l => l.code === defaultLocale)?.name || defaultLocale;
        
        let html = '<div class="missing-fields-indicator">';
        html += '<div class="missing-fields-header">';
        html += '<span class="missing-fields-icon">⚠</span>';
        html += '<span class="missing-fields-text">' + progress.missingFields.length + ' field' + (progress.missingFields.length > 1 ? 's' : '') + ' missing from ' + defaultLocaleName + ':</span>';
        html += '<button class="btn btn-xs btn-outline" onclick="copyFromDefaultLocale()" title="Copy all fields from default locale">Copy all</button>';
        html += '</div>';
        html += '<div class="missing-fields-list">';
        
        for (const fieldName of progress.missingFields) {
            const fieldLabel = formSchema[fieldName]?.label || fieldName;
            html += `<span class="missing-field-tag">${escapeHtml(fieldLabel)}</span>`;
        }
        
        html += '</div></div>';
        return html;
    }

    // ── Collection Routes ────────────────────────────────────

    router.register('#/collections', async () => {    /**
     * Render a missing fields indicator below the locale tabs.
     * Shows which fields are missing in the current translation.
     */
    function renderMissingFieldsIndicator(entryData, formSchema) {
        const currentLocale = store.get('currentLocale');
        const defaultLocale = store.get('defaultLocale') || 'de';
        
        // Only show for non-default locales
        if (currentLocale === defaultLocale) return '';
        
        const progress = calculateTranslationProgress(entryData, formSchema);
        if (progress.missingFields.length === 0) return '';
        
        const defaultLocaleName = (store.get('availableLocales') || []).find(l => l.code === defaultLocale)?.name || defaultLocale;
        
        let html = '<div class="missing-fields-indicator">';
        html += '<div class="missing-fields-header">';
        html += '<span class="missing-fields-icon">⚠</span>';
        html += '<span class="missing-fields-text">' + progress.missingFields.length + ' field' + (progress.missingFields.length > 1 ? 's' : '') + ' missing from ' + defaultLocaleName + ':</span>';
        html += '<button class="btn btn-xs btn-outline" onclick="copyFromDefaultLocale()" title="Copy all fields from default locale">Copy all</button>';
        html += '</div>';
        html += '<div class="missing-fields-list">';
        
        for (const fieldName of progress.missingFields) {
            const fieldLabel = formSchema[fieldName]?.label || fieldName;
            html += `<span class="missing-field-tag">${escapeHtml(fieldLabel)}</span>`;
        }
        
        html += '</div></div>';
        return html;
    }

    // ── Collection Routes ────────────────────────────────────

    router.register('#/collections', async () => {
        if (!store.can('collection.view')) {
            pageTitle.textContent = 'Access Denied';
            contentArea.innerHTML = '<p class="text-center">You do not have permission to view collections.</p>';
            return;
        }
        setActiveNav('collections');
        pageTitle.textContent = 'Collections';
        setBreadcrumbs([]);
        await store.loadCollections();

        const collections = store.get('collections') || [];

        let html = `
            <div class="page-list-header">
                <h3>All Collections (${collections.length})</h3>
                ${store.can('collection.create') ? '<button class="btn btn-primary" onclick="showCreateCollectionModal()">+ New Collection</button>' : ''}
            </div>
            <div class="collection-grid">`;

        if (collections.length === 0) {
            html += `
                <div class="empty-state">
                    ${icon('align-justify', 48)}
                    <h3>No collections yet</h3>
                    <p>Create a collection to organize your content entries like news, events, or portfolio items.</p>
                </div>`;
        } else {
            collections.forEach(col => {
                html += renderCollectionCard(col, { mode: 'collection' });
            });
        }

        html += '</div>';
        contentArea.innerHTML = html;
    });

   router.register('#/collections/:name', async ({ name }) => {
        if (!store.can('collection.view')) {
            pageTitle.textContent = 'Access Denied';
            contentArea.innerHTML = '<p class="text-center">You do not have permission to view collections.</p>';
            return;
        }
        setActiveNav('collections');
        pageTitle.textContent = 'Collections';
        setBreadcrumbs([{ label: 'Collections', href: '#/collections' }, { label: name }]);

        // Load collection data and available locales in parallel
        await Promise.all([store.loadCollection(name), store.loadLocales()]);

        const collection = store.get('currentCollection') || {};
        const entries = store.get('entries') || [];
        const blueprint = store.get('collectionBlueprint') || {};

        // reset bulk selection state
        window._selectedEntries = [];

        const locales = store.get('availableLocales') || [];

        const renderTranslationsColumnHeader = () => {
            if (locales.length <= 1) return '';
            return '<th>Translations</th>';
        };

        const renderTranslationsBadges = (entry) => {
            if (locales.length <= 1) return '';
            const translations = entry.translations || {};

            return '<div class="translation-badges">' +
                locales.map(locale => {
                    const trans = translations[locale.code] || {};
                    const exists = trans.exists === true;
                    const title = `${locale.name} (${locale.code})`;
                    return `<span class="translation-badge ${exists ? 'translated' : 'missing'}" title="${escapeHtml(title)}" onclick="switchEntryLocale('${escapeHtml(name)}','${escapeHtml(entry.slug || entry.id || '')}','${locale.code}')">${exists ? '●' : '○'}</span>`;
                }).join('') +
            '</div>';
        };

        const renderEntriesTable = () => {
            const entriesList = store.get('entries') || [];
            const colspan = 5 + (locales.length > 1 ? 1 : 0);
            if (entriesList.length === 0) {
                return `<tr><td colspan="${colspan}" class="text-center">No entries yet. Create your first entry!</td></tr>`;
            }
            let tableHtml = '';
            entriesList.forEach(entry => {
                const title = entry.title || entry.slug || 'Untitled';
                const date = entry.date || '';
                const status = entry.status || 'draft';
                const entryId = entry.base_id || entry.slug || entry.id || '';
                tableHtml += `
                    <tr>
                        <td><input type="checkbox" class="entry-checkbox" data-entry-id="${escapeHtml(entryId)}" onchange="toggleEntrySelection('${escapeHtml(entryId)}', this.checked)"></td>
                        <td>
                            <a href="#/collections/${escapeHtml(name)}/entries/${escapeHtml(entryId)}" class="page-title-link">${escapeHtml(title)}</a>
                        </td>
                        <td>${escapeHtml(date)}</td>
                        <td><span class="entry-status ${escapeHtml(status)}">${escapeHtml(status)}</span></td>
                        ${locales.length > 1 ? `<td>${renderTranslationsBadges(entry)}</td>` : ''}
                        <td>
                            <div class="page-actions">
                                ${store.can('entry.edit') ? `<a href="#/collections/${escapeHtml(name)}/entries/${escapeHtml(entryId)}" class="btn btn-sm btn-outline">Edit</a>` : ''}
                                ${store.can('entry.create') ? `<button class="btn btn-sm btn-outline btn-duplicate" onclick="duplicateEntry('${escapeHtml(name)}','${escapeHtml(entryId)}')" title="Duplicate">
                                    ${icon('copy', 14)}
                                </button>` : ''}
                                ${store.can('entry.delete') ? `<button class="btn btn-sm btn-danger" onclick="deleteEntry('${escapeHtml(name)}','${escapeHtml(entryId)}')">Delete</button>` : ''}
                            </div>
                        </td>
                    </tr>`;
            });
            return tableHtml;
        };

        let html = `
            <div class="page-list-header">
                <div>
                    <button class="btn btn-outline" onclick="router.navigate('#/collections')">← Collections</button>
                    <h3 style="display:inline;margin-left:1rem;">${escapeHtml(collection.name || name)}</h3>
                </div>
                <div style="display:flex;gap:.5rem;align-items:center;">
                    ${store.can('collection.edit') ? `<a href="#/collections/${escapeHtml(name)}/blueprint" class="btn btn-outline">
                        ${icon('align-justify', 14)}
                        Blueprint
                    </a>` : ''}
                    ${locales.length > 1 && store.can('collection.view') ? `<a href="#/collections/${escapeHtml(name)}/translations" class="btn btn-outline">Translations</a>` : ''}
                    ${store.can('entry.create') ? `<a href="#/collections/${escapeHtml(name)}/entries/new" class="btn btn-primary">+ New Entry</a>` : ''}
                    <select class="sort-select" id="entry-sort-select" onchange="sortEntries('${escapeHtml(name)}', this.value)">
                        <option value="date-desc">Date (Newest)</option>
                        <option value="date-asc">Date (Oldest)</option>
                        <option value="title-asc">Title (A-Z)</option>
                        <option value="title-desc">Title (Z-A)</option>
                        <option value="status-asc">Status (A-Z)</option>
                        <option value="status-desc">Status (Z-A)</option>
                    </select>
                </div>
            </div>
            <div class="table-scroll-wrapper">
            <table class="entry-table">
                <thead>
                    <tr>
                        <th style="width:36px;"><input type="checkbox" id="select-all-entries" onchange="toggleSelectAllEntries(this.checked)"></th>
                        <th>Title</th>
                        <th>Date</th>
                        <th>Status</th>
                        ${renderTranslationsColumnHeader()}
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="entries-tbody">
                    ${renderEntriesTable()}
                </tbody>
            </table>
            </div>`;

        // bulk action bar placeholder
        html += '<div class="bulk-entry-actions" id="bulk-entry-actions"></div>';

        contentArea.innerHTML = html;
        updateBulkActionBar();
    });

    router.register('#/collections/:name/entries/new', async ({ name }) => {
        if (!store.can('entry.create')) {
            pageTitle.textContent = 'Access Denied';
            contentArea.innerHTML = '<p class="text-center">You do not have permission to create entries.</p>';
            return;
        }
        setActiveNav('collections');
        pageTitle.textContent = 'Collections';
        setBreadcrumbs([
            { label: 'Collections', href: '#/collections' },
            { label: name, href: `#/collections/${name}` },
            { label: 'New Entry' }
        ]);
        await store.loadCollection(name);

        const formSchema = store.get('collectionFormSchema') || {};
        contentArea.innerHTML = renderEntryForm(formSchema, null, name, '');
        initAllEntryBlockFields();

        // Slug auto-generation from title field
        _slugManuallyEdited = false;
        const titleField = document.getElementById('field-title');
        const slugField = document.getElementById('field-slug');

        if (titleField && slugField) {
            // Track manual edits to slug field
            slugField.addEventListener('focus', () => {
                _slugManuallyEdited = true;
            });
            slugField.addEventListener('input', () => {
                _slugManuallyEdited = true;
            });

            // Auto-generate slug from title
            titleField.addEventListener('input', () => {
                if (!_slugManuallyEdited) {
                    const autoSlug = generateSlug(titleField.value);
                    slugField.value = autoSlug;
                }
            });
        }

        document.getElementById('save-entry-btn')?.addEventListener('click', () => saveEntry(name, ''));
        captureFormSnapshot();
    });

    router.register('#/collections/:name/entries/:entryId', async ({ name, entryId }) => {
        if (!store.can('entry.edit')) {
            pageTitle.textContent = 'Access Denied';
            contentArea.innerHTML = '<p class="text-center">You do not have permission to edit entries.</p>';
            return;
        }
        setActiveNav('collections');
        pageTitle.textContent = 'Collections';
        setBreadcrumbs([
            { label: 'Collections', href: '#/collections' },
            { label: name, href: `#/collections/${name}` },
            { label: entryId }
        ]);

        // Only reload locales when not yet populated — avoids resetting currentLocale
        // after store.setLocale has already set the desired locale via router.refresh()
        if (!store.get('availableLocales')?.length) {
            await store.loadLocales();
        }
        await Promise.all([
            store.loadCollection(name),
            store.loadEntry(name, entryId)
        ]);

        const formSchema = store.get('collectionFormSchema') || {};
        const entry = store.get('currentEntry');

        if (entry) {
            contentArea.innerHTML = renderEntryForm(formSchema, entry, name, entryId);
            initAllEntryBlockFields();

            // Slug auto-generation from title field
            _slugManuallyEdited = false;
            const titleField = document.getElementById('field-title');
            const slugField = document.getElementById('field-slug');

            if (titleField && slugField) {
                // Track manual edits to slug field
                slugField.addEventListener('focus', () => {
                    _slugManuallyEdited = true;
                });
                slugField.addEventListener('input', () => {
                    _slugManuallyEdited = true;
                });

                // Auto-generate slug from title
                titleField.addEventListener('input', () => {
                    if (!_slugManuallyEdited) {
                        const autoSlug = generateSlug(titleField.value);
                        slugField.value = autoSlug;
                    }
                });
            }

            // Use base_id (without locale suffix) for save — ensures correct file is updated
            const saveId = store.get('currentEntry')?.base_id || entryId;
            document.getElementById('save-entry-btn')?.addEventListener('click', () => saveEntry(name, saveId));
            captureFormSnapshot();

            // Show "Copy from Default" button when editing a non-default locale translation
            const currentLocale = store.get('currentLocale');
            const defaultLocale = store.get('defaultLocale') || 'de';
            const copyBtn = document.getElementById('copy-default-btn');
            if (copyBtn && currentLocale && currentLocale !== defaultLocale) {
                copyBtn.style.display = 'inline-block';
            }
        } else {
            const currentLocale = store.get('currentLocale') || 'en';
            contentArea.innerHTML = `
                <div class="empty-state">
                    <p>No translation exists for <strong>${escapeHtml(currentLocale)}</strong>.</p>
                    ${store.can('entry.create') ? `<button class="btn btn-primary" onclick="createEntryTranslationFromEditor('${escapeHtml(name)}', '${escapeHtml(entryId)}', '${escapeHtml(currentLocale)}')">Create translation</button>` : ''}
                </div>`;
        }
    });

    // ── Blueprint Editor Route ───────────────────────────────

    router.register('#/collections/:name/blueprint', async ({ name }) => {
        if (!store.can('collection.edit')) {
            pageTitle.textContent = 'Access Denied';
            contentArea.innerHTML = '<p class="text-center">You do not have permission to edit blueprints.</p>';
            return;
        }
        setActiveNav('collections');
        pageTitle.textContent = 'Blueprints';
        setBreadcrumbs([
            { label: 'Collections', href: '#/collections' },
            { label: name, href: `#/collections/${name}` },
            { label: 'Blueprint' }
        ]);
        await store.loadCollection(name);

        const blueprint = store.get('collectionBlueprint') || {};
        // export() returns a flat field object { fieldName: { type, label, ... }, ... }
        // not wrapped in a 'fields' key, so use blueprint directly
        const fields = blueprint;

        // Convert fields object to ordered array for the editor
        const fieldsArray = Object.entries(fields).map(([name, config]) => ({
            name,
            ...config
        }));

        renderBlueprintEditor(name, fieldsArray);
    });

    // ── Translation Overview Route: Collection Entries ─────────

    router.register('#/collections/:name/translations', async ({ name }) => {
        if (!store.can('collection.view')) {
            pageTitle.textContent = 'Access Denied';
            contentArea.innerHTML = '<p class="text-center">You do not have permission to view collections.</p>';
            return;
        }
        setActiveNav('collections');
        pageTitle.textContent = 'Collections';
        setBreadcrumbs([
            { label: 'Collections', href: '#/collections' },
            { label: name, href: `#/collections/${name}` },
            { label: 'Translations' }
        ]);
        await Promise.all([store.loadCollection(name), store.loadLocales()]);

        const collection = store.get('currentCollection') || {};
        const overview = await store.loadTranslationOverview('entries', name);
        renderCollectionTranslationOverview(name, collection, overview || {});
    });

    // ── Translation Overview Route: Pages ─────────────────────

    router.register('#/pages/translations', async () => {
        if (!store.can('page.view')) {
            pageTitle.textContent = 'Access Denied';
            contentArea.innerHTML = '<p class="text-center">You do not have permission to view pages.</p>';
            return;
        }
        setActiveNav('pages');
        pageTitle.textContent = 'Pages';
        setBreadcrumbs([
            { label: 'Pages', href: '#/pages' },
            { label: 'Translations' }
        ]);
        await Promise.all([store.loadPages(), store.loadLocales()]);

        const overview = await store.loadTranslationOverview('pages');
        renderPageTranslationOverview(overview || {});
    });

    router.register('#/translations', async () => {
        if (!store.can('site.settings')) {
            pageTitle.textContent = 'Access Denied';
            contentArea.innerHTML = '<p class="text-center">You do not have permission to access the translation dashboard.</p>';
            return;
        }
        setActiveNav('settings');
        pageTitle.textContent = i18n.t('translation-dashboard-title');
        setBreadcrumbs([
            { label: 'Site Settings', href: '#/site' },
            { label: i18n.t('translation-dashboard-title') }
        ]);
        showLoading();

        try {
            const locales = store.get('availableLocales') || [];
            const localeCodes = locales.map(l => l.code);

            if (localeCodes.length < 2) {
                contentArea.innerHTML = `
                    <div class="translation-dashboard">
                        <p>${i18n.t('no-missing-keys')}</p>
                        <p class="text-muted">${i18n.t('compare-locales')} — ${i18n.t('locale-label')}: ${locales.map(l => l.name).join(', ')}</p>
                    </div>`;
                hideLoading();
                return;
            }

            const sourceLocale = localeCodes[0];
            let html = `
                <div class="translation-dashboard">
                    <h2>${i18n.t('translation-coverage-title')}</h2>
                    <div class="translation-stats">`;

            // Fetch diff for each target locale against the source (default) locale
            const diffs = await Promise.all(
                localeCodes.slice(1).map(target => api.getTranslationDiff(sourceLocale, target))
            );

            for (let i = 0; i < diffs.length; i++) {
                const diff = diffs[i];
                const target = localeCodes.slice(1)[i];
                const data = diff?.data || {};
                const totalKeys = data.total_keys || 0;
                const translatedKeys = data.translated_keys || 0;
                const missingKeys = data.missing_keys || [];
                const coveragePercent = data.coverage_percent || 0;
                const localeName = locales.find(l => l.code === target)?.name || target;

                html += `
                        <div class="translation-stat-card">
                            <div class="translation-stat-header">
                                <h3>${escapeHtml(localeName)}</h3>
                                <span class="coverage-percent">${coveragePercent}%</span>
                            </div>
                            <div class="progress-bar" role="progressbar" aria-valuenow="${coveragePercent}" aria-valuemin="0" aria-valuemax="100">
                                <div class="progress-fill" style="width: ${coveragePercent}%"></div>
                            </div>
                            <div class="translation-stat-details">
                                <span>${i18n.t('total-keys')}: ${totalKeys}</span>
                                <span>${i18n.t('translated')}: ${translatedKeys}</span>
                                <span>${i18n.t('missing-translations')}: ${missingKeys.length}</span>
                            </div>`;

                if (missingKeys.length > 0) {
                    html += `<details class="missing-keys-details">
                                <summary>Show missing (${missingKeys.length})</summary>
                                <ul class="missing-keys-list">`;
                    const maxShow = Math.min(missingKeys.length, 20);
                    for (let j = 0; j < maxShow; j++) {
                        html += `<li><code>${escapeHtml(missingKeys[j].key)}</code></li>`;
                    }
                    if (missingKeys.length > maxShow) {
                        html += `<li class="more-keys">... and ${missingKeys.length - maxShow} more</li>`;
                    }
                    html += `</ul>
                            </details>`;
                }

                html += `</div>`;
            }

            html += `
                    </div>
                </div>`;

            contentArea.innerHTML = html;
        } catch (err) {
            contentArea.innerHTML = `<div class="alert alert-error">Failed to load translation dashboard: ${escapeHtml(err.message)}</div>`;
        } finally {
            hideLoading();
        }
    });

    // ── Collection Translation Overview Renderer ──────────────

    function renderCollectionTranslationOverview(collectionName, collection, overview) {
        const locales = overview.locales || {};
        const localeCodes = Object.keys(locales);
        const items = overview.items || [];
        const coverage = overview.coverage || {};

        const html = `
            <div class="page-list-header">
                <div>
                    <button class="btn btn-outline" onclick="router.navigate('#/collections/${escapeHtml(collectionName)}')">← Back to ${escapeHtml(collection.name || collectionName)}</button>
                    <h3 style="display:inline;margin-left:1rem;">Translation Overview — ${escapeHtml(collection.name || collectionName)}</h3>
                </div>
                <div style="display:flex;gap:.5rem;align-items:center;">
                    ${renderBulkCreateDropdown(localeCodes, 'entry')}
                </div>
            </div>

            <!-- Coverage Summary -->
            <div class="translation-coverage-summary">
                <h4>Coverage by Language</h4>
                <div class="coverage-bars">
                    ${localeCodes.map(code => {
                        const loc = locales[code];
                        const pct = coverage[code] || 0;
                        return `
                            <div class="coverage-bar-item">
                                <div class="coverage-bar-label">
                                    <span class="coverage-bar-name">${escapeHtml(loc.name || code)}</span>
                                    <span class="coverage-bar-count">${loc.count || 0} / ${items.length}</span>
                                </div>
                                <div class="coverage-bar-track">
                                    <div class="coverage-bar-fill" style="width:${pct}%" role="progressbar" aria-valuenow="${pct}" aria-valuemin="0" aria-valuemax="100"></div>
                                </div>
                                <div class="coverage-bar-pct">${pct}%</div>
                            </div>`;
                    }).join('')}
                </div>
            </div>

            <!-- Translation Matrix -->
            <div class="table-scroll-wrapper">
                <table class="translation-matrix-table">
                    <thead>
                        <tr>
                            <th style="width:40%">Entry</th>
                            ${localeCodes.map(code => `<th>${escapeHtml(locales[code]?.name || code)}</th>`).join('')}
                            <th style="width:120px">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${items.length === 0 ? '<tr><td colspan="' + (localeCodes.length + 2) + '" class="text-center">No entries yet.</td></tr>' :
                          items.map(item => {
                              const translations = item.translations || {};
                              return `
                                <tr>
                                    <td class="translation-item-title">
                                        <a href="#/collections/${escapeHtml(collectionName)}/entries/${escapeHtml(item.slug)}">${escapeHtml(item.title || item.slug || 'Untitled')}</a>
                                    </td>
                                    ${localeCodes.map(code => {
                                        const exists = translations[code] === true;
                                        const loc = locales[code];
                                        return `<td class="translation-cell">
                                            ${exists
                                                ? `<span class="translation-status-badge exists" title="${escapeHtml(loc.name || code)} translation exists — Click to edit">
                                                       <span class="translation-checkmark">✓</span>
                                                       <button class="btn btn-xs btn-link" onclick="event.stopPropagation();editExistingTranslation('${escapeHtml(collectionName)}','${escapeHtml(item.slug)}','${code}')" title="Edit ${escapeHtml(loc.name || code)} translation">Edit</button>
                                                   </span>`
                                                : `<span class="translation-status-badge missing" title="Missing ${escapeHtml(loc.name || code)} translation">
                                                       <span class="translation-dash">—</span>
                                                   </span>`
                                            }
                                        </td>`;
                                    }).join('')}
                                    <td class="translation-actions">
                                        ${renderQuickCreateButtons(collectionName, item, localeCodes, translations)}
                                    </td>
                                </tr>`;
                          }).join('')}
                    </tbody>
                </table>
            </div>`;

        contentArea.innerHTML = html;
    }

    // ── Page Translation Overview Renderer ────────────────────

    function renderPageTranslationOverview(overview) {
        const locales = overview.locales || {};
        const localeCodes = Object.keys(locales);
        const items = overview.items || [];
        const coverage = overview.coverage || {};

        const html = `
            <div class="page-list-header">
                <div>
                    <button class="btn btn-outline" onclick="router.navigate('#/pages')">← Back to Pages</button>
                    <h3 style="display:inline;margin-left:1rem;">Translation Overview — Pages</h3>
                </div>
                <div style="display:flex;gap:.5rem;align-items:center;">
                    ${renderBulkCreateDropdown(localeCodes, 'page')}
                </div>
            </div>

            <!-- Coverage Summary -->
            <div class="translation-coverage-summary">
                <h4>Coverage by Language</h4>
                <div class="coverage-bars">
                    ${localeCodes.map(code => {
                        const loc = locales[code];
                        const pct = coverage[code] || 0;
                        return `
                            <div class="coverage-bar-item">
                                <div class="coverage-bar-label">
                                    <span class="coverage-bar-name">${escapeHtml(loc.name || code)}</span>
                                    <span class="coverage-bar-count">${loc.count || 0} / ${items.length}</span>
                                </div>
                                <div class="coverage-bar-track">
                                    <div class="coverage-bar-fill" style="width:${pct}%" role="progressbar" aria-valuenow="${pct}" aria-valuemin="0" aria-valuemax="100"></div>
                                </div>
                                <div class="coverage-bar-pct">${pct}%</div>
                            </div>`;
                    }).join('')}
                </div>
            </div>

            <!-- Translation Matrix -->
            <div class="table-scroll-wrapper">
                <table class="translation-matrix-table">
                    <thead>
                        <tr>
                            <th style="width:40%">Page</th>
                            ${localeCodes.map(code => `<th>${escapeHtml(locales[code]?.name || code)}</th>`).join('')}
                            <th style="width:120px">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${items.length === 0 ? '<tr><td colspan="' + (localeCodes.length + 2) + '" class="text-center">No pages found.</td></tr>' :
                          items.map(page => {
                              const translations = page.translations || {};
                              return `
                                <tr>
                                    <td class="translation-item-title">
                                        <a href="#/pages/${escapeHtml(page.slug)}">${escapeHtml(page.title || page.slug || 'Untitled')}</a>
                                    </td>
                                    ${localeCodes.map(code => {
                                        const exists = translations[code] === true;
                                        const loc = locales[code];
                                        return `<td class="translation-cell">
                                            ${exists
                                                ? `<span class="translation-status-badge exists" title="${escapeHtml(loc.name || code)} translation exists — Click to edit">
                                                       <span class="translation-checkmark">✓</span>
                                                       <button class="btn btn-xs btn-link" onclick="event.stopPropagation();editExistingTranslation('pages','${escapeHtml(item.slug)}','${code}')" title="Edit ${escapeHtml(loc.name || code)} translation">Edit</button>
                                                   </span>`
                                                : `<span class="translation-status-badge missing" title="Missing ${escapeHtml(loc.name || code)} translation">
                                                       <span class="translation-dash">—</span>
                                                   </span>`
                                            }
                                        </td>`;
                                    }).join('')}
                                    <td class="translation-actions">
                                        ${renderQuickCreateButtons(null, page, localeCodes, translations, 'page')}
                                    </td>
                                </tr>`;
                          }).join('')}
                    </tbody>
                </table>
            </div>`;

        contentArea.innerHTML = html;
    }

    // ── Bulk Create Dropdown ──────────────────────────────────

    function renderBulkCreateDropdown(localeCodes, type) {
        if (localeCodes.length === 0) return '';
        const options = localeCodes.map(code => {
            const loc = store.get('availableLocales', []).find(l => l.code === code);
            return `<option value="${code}">${escapeHtml(loc?.name || code)}</option>`;
        }).join('');

        return `<select class="sort-select" id="bulk-translate-locale">${options}</select>
                <button class="btn btn-primary" id="bulk-translate-btn" onclick="bulkCreateTranslations('${type}')">Create Missing Translations</button>`;
    }

    // ── Quick Create Buttons ──────────────────────────────────

    function renderQuickCreateButtons(collectionName, item, localeCodes, translations, pageType) {
        let html = '<div class="quick-create-dropdown">';
        html += `<button class="btn btn-sm btn-outline" onclick="toggleQuickCreate(this)" aria-label="Create translation">+</button>`;
        html += '<div class="quick-create-menu">';

        for (const code of localeCodes) {
            const exists = translations[code] === true;
            const loc = store.get('availableLocales', []).find(l => l.code === code);
            if (!exists) {
                const action = pageType === 'page'
                    ? `createPageTranslation('${item.slug}','${code}')`
                    : `createEntryTranslation('${collectionName}','${item.slug}','${code}')`;
                html += `<button type="button" onclick="${action}">+ ${escapeHtml(loc?.name || code)}</button>`;
            }
        }

        html += '</div></div>';
        return html;
    }

    // ── Quick Create Toggle ───────────────────────────────────

    window.toggleQuickCreate = function(btn) {
        const menu = btn.nextElementSibling;
        if (menu) {
            menu.classList.toggle('open');
        }
    };

    // ── Bulk Create Action ────────────────────────────────────

    window.bulkCreateTranslations = async function(type) {
        const localeSelect = document.getElementById('bulk-translate-locale');
        if (!localeSelect) return;
        const targetLocale = localeSelect.value;
        if (!targetLocale) return;

        const overview = store.get('translationOverview') || {};
        const items = overview.items || [];

        if (items.length === 0) {
            showToast('No items to translate.', 'info');
            return;
        }

        if (!confirm(`Create ${targetLocale} translations for all missing items?`)) return;

        // Extract collection name from the hash route, not the server URL path
        const collectionName = type === 'entry' ? window.location.hash.split('/')[2] || null : null;

        let result;
        if (type === 'entry') {
            const itemSlugs = items.filter(i => !i.translations?.[targetLocale]).map(i => ({ slug: i.slug, title: i.title }));
            result = await store.bulkCreateEntryTranslations(collectionName, itemSlugs, targetLocale);
        } else {
            const itemSlugs = items.filter(i => !i.translations?.[targetLocale]).map(i => ({ slug: i.slug, title: i.title }));
            result = await store.bulkCreatePageTranslations(itemSlugs, targetLocale);
        }

        if (result?.success) {
            showToast(`Created ${targetLocale} translations successfully.`, 'success');
            if (type === 'entry') {
                const overview = await store.loadTranslationOverview('entries', collectionName);
                const collection = store.get('currentCollection') || {};
                renderCollectionTranslationOverview(collectionName, collection, overview || {});
            } else {
                const overview = await store.loadTranslationOverview('pages');
                renderPageTranslationOverview(overview || {});
            }
        } else {
            showToast(result?.message || 'Failed to create translations.', 'error');
        }
    };

    // ── Single Entry Translation Creation ─────────────────────

    window.createEntryTranslation = async function(collectionName, entrySlug, targetLocale) {
        const result = await store.translateEntry(collectionName, entrySlug, targetLocale);
        if (result?.success) {
            showToast(`Created ${targetLocale} translation.`, 'success');
            const overview = await store.loadTranslationOverview('entries', collectionName);
            const collection = store.get('currentCollection') || {};
            renderCollectionTranslationOverview(collectionName, collection, overview || {});
        } else if (result?.message?.includes?.('already exists')) {
            // Translation already exists - open it for editing
            showToast('Translation exists — opening for editing.', 'info');
            router.navigate('#/collections/' + collectionName + '/entries/' + entrySlug);
            await store.setLocale(targetLocale);
        } else {
            showToast(result?.message || 'Failed to create translation.', 'error');
        }
    };

    // ── Single Page Translation Creation ──────────────────────

    window.createPageTranslation = async function(pageSlug, targetLocale) {
        const result = await store.translateEntry('pages', pageSlug, targetLocale);
        if (result?.success) {
            showToast(`Created ${targetLocale} translation.`, 'success');
            const overview = await store.loadTranslationOverview('pages');
            renderPageTranslationOverview(overview || {});
        } else if (result?.message?.includes?.('already exists')) {
            // Translation already exists - open it for editing
            showToast('Translation exists — opening for editing.', 'info');
            router.navigate('#/pages/' + pageSlug);
            await store.setLocale(targetLocale);
        } else {
            showToast(result?.message || 'Failed to create translation.', 'error');
        }
    };

    // ── Edit Existing Translation ─────────────────────────────

    window.editExistingTranslation = async function(collectionName, entrySlug, targetLocale) {
        // Navigate to the entry in the target locale
        router.navigate('#/collections/' + collectionName + '/entries/' + entrySlug);
        await store.setLocale(targetLocale);
    };

    // ── Blueprint Editor Functions ───────────────────────────

    /**
     * Field type definitions for the editor.
     */
    const BLUEPRINT_FIELD_TYPES = [
        { type: 'text', label: 'Text', desc: 'single-line text input', category: 'basic' },
        { type: 'textarea', label: 'Textarea', desc: 'multi-line text input', category: 'basic' },
        { type: 'number', label: 'Number', desc: 'numeric input', category: 'basic' },
        { type: 'email', label: 'Email', desc: 'email address input', category: 'basic' },
        { type: 'url', label: 'URL', desc: 'web address input', category: 'basic' },
        { type: 'date', label: 'Date', desc: 'date picker', category: 'basic' },
        { type: 'time', label: 'Time', desc: 'time picker', category: 'basic' },
        { type: 'checkbox', label: 'Checkbox', desc: 'yes/no toggle', category: 'choice' },
        { type: 'select', label: 'Select', desc: 'dropdown with options', category: 'choice' },
        { type: 'multiselect', label: 'Multi-Select', desc: 'multiple choices', category: 'choice' },
        { type: 'tags', label: 'Tags', desc: 'comma-separated tags', category: 'choice' },
        { type: 'file', label: 'File', desc: 'file upload field', category: 'media' },
        { type: 'image', label: 'Image', desc: 'image upload field', category: 'media' },
        { type: 'markdown', label: 'Markdown', desc: 'markdown editor', category: 'advanced' },
        { type: 'structure', label: 'Structure', desc: 'repeatable blocks', category: 'advanced' },
        { type: 'section', label: 'Section', desc: 'field grouping header', category: 'advanced' },
    ];

    /**
     * Blueprint editor state — stored on window for access across functions.
     */
    let blueprintState = {
        collectionName: '',
        fields: [],
        activeFieldIndex: -1,
        dragIndex: -1,
    };

    /**
     * Render the blueprint editor ui.
     */
    function renderBlueprintEditor(collectionName, fields) {
        blueprintState = {
            collectionName,
            fields,
            activeFieldIndex: fields.length > 0 ? 0 : -1,
            dragIndex: -1,
        };

        const html = `
            <div class="page-list-header">
                <div>
                    <button class="btn btn-outline" onclick="router.navigate('#/collections/${escapeHtml(collectionName)}')">← Back to ${escapeHtml(collectionName)}</button>
                    <h3 style="display:inline;margin-left:1rem;">Blueprint Editor</h3>
                </div>
                <div style="display:flex;gap:.5rem;">
                    <button class="btn btn-outline" id="load-preset-btn">Load Preset</button>
                    <button class="btn btn-outline" id="preview-blueprint-btn">Preview Form</button>
                    <button class="btn btn-success" id="save-blueprint-btn">Save Blueprint</button>
                </div>
            </div>
            <div class="blueprint-editor">
                <div class="blueprint-editor-sidebar">
                    <h4>Fields (${fields.length})</h4>
                    <div class="blueprint-field-list" id="blueprint-field-list">
                        ${renderFieldList()}
                    </div>
                    <button class="add-field-btn" id="add-field-btn">
                        ${icon('plus', 16)}
                        Add Field
                    </button>
                </div>
                <div class="blueprint-editor-main" id="blueprint-editor-main">
                    ${fields.length > 0 ? renderFieldConfigPanel(fields[0], 0) : renderBlueprintEmptyState()}
                </div>
            </div>`;

        contentArea.innerHTML = html;

        // Attach event listeners
        document.getElementById('add-field-btn')?.addEventListener('click', showFieldTypeSelector);
        document.getElementById('save-blueprint-btn')?.addEventListener('click', () => saveBlueprint(collectionName));
        document.getElementById('preview-blueprint-btn')?.addEventListener('click', () => previewBlueprintForm(collectionName));
        document.getElementById('load-preset-btn')?.addEventListener('click', openPresetModal);

        // Attach drag and drop to field cards
        initDragAndDrop();
    }

    /**
     * Render the list of field cards in the sidebar.
     */
    function renderFieldList() {
        if (blueprintState.fields.length === 0) {
            return '<p style="font-size:0.82rem;color:var(--color-text-light);padding:0.5rem;">No fields yet. Click "Add Field" to start.</p>';
        }

        let currentSection = null;
        return blueprintState.fields.map((field, index) => {
            const isSection = field.type === 'section';
            if (isSection) {
                currentSection = index;
            }
            const isInSection = !isSection && currentSection !== null;
            return `
            <div class="blueprint-field-card ${index === blueprintState.activeFieldIndex ? 'active' : ''} ${isSection ? 'is-section' : ''} ${isInSection ? 'in-section' : ''}"
                 data-index="${index}"
                 draggable="true"
                 onclick="selectField(${index})">
                ${icon('grip-vertical', 18, { class: 'drag-handle' })}
                ${isSection ? icon('panel-top', 14, { class: 'section-icon' }) : ''}
                <span class="field-label-text">${escapeHtml(field.label || field.name)}</span>
                <span class="field-type-badge">${escapeHtml(field.type)}</span>
                <button class="remove-field-btn" onclick="event.stopPropagation(); removeField(${index})" title="Remove field">
                    ${icon('x', 18)}
                </button>
            </div>`;
        }).join('');
    }

    /**
     * Render the field configuration panel for editing a field.
     */
    function renderFieldConfigPanel(field, index) {
        const typeInfo = BLUEPRINT_FIELD_TYPES.find(t => t.type === field.type) || { type: field.type, label: field.type };

        // Section fields have a simplified config panel
        if (field.type === 'section') {
            return `
            <div class="field-config-panel">
                <h3>Edit Section: ${escapeHtml(field.label || field.name)}</h3>
                <div class="config-section">
                    <h4>Section Settings</h4>
                    <div class="config-row">
                        <div class="config-field">
                            <label>Section Name</label>
                            <input type="text" id="config-name" value="${escapeHtml(field.name)}" placeholder="section-name">
                        </div>
                        <div class="config-field">
                            <label>Section Label</label>
                            <input type="text" id="config-label" value="${escapeHtml(field.label || '')}" placeholder="section header text">
                        </div>
                    </div>
                    <div class="config-field">
                        <label>Description</label>
                        <textarea id="config-help" rows="2" placeholder="optional section description">${escapeHtml(field.help || '')}</textarea>
                    </div>
                </div>
                <div style="display:flex;gap:0.5rem;justify-content:flex-end;margin-top:1.5rem;">
                    <button class="btn btn-primary" onclick="updateField(${index})">Update Section</button>
                </div>
            </div>`;
        }

        // Build type-specific options html
        let typeSpecificHtml = '';

        if (['select', 'multiselect'].includes(field.type)) {
            const options = field.options || [];
            typeSpecificHtml = `
                <div class="config-section">
                    <h4>Options</h4>
                    <div class="options-editor" id="options-editor">
                        ${options.map((opt, i) => `
                            <div class="option-row">
                                <input type="text" class="option-value" value="${escapeHtml(opt.value || '')}" placeholder="value" data-index="${i}">
                                <input type="text" class="option-label" value="${escapeHtml(opt.label || '')}" placeholder="label" data-index="${i}">
                                <button class="remove-option-btn" onclick="removeOption(${index}, ${i})">
                                    ${icon('x', 14)}
                                </button>
                            </div>
                        `).join('')}
                    </div>
                    <button class="add-option-btn" onclick="addOption(${index})">+ Add Option</button>
                </div>`;
        }

        // validation fields are now in the general validation section above

        return `
            <div class="field-config-panel">
                <h3>Edit: ${escapeHtml(field.label || field.name)}</h3>

                <div class="config-section">
                    <h4>Basic</h4>
                    <div class="config-row">
                        <div class="config-field">
                            <label>Field Name</label>
                            <input type="text" id="config-name" value="${escapeHtml(field.name)}" placeholder="field-name">
                        </div>
                        <div class="config-field">
                            <label>Label</label>
                            <input type="text" id="config-label" value="${escapeHtml(field.label || '')}" placeholder="display label">
                        </div>
                    </div>
                    <div class="config-row">
                        <div class="config-field">
                            <label>Type</label>
                            <select id="config-type">
                                ${BLUEPRINT_FIELD_TYPES.map(t =>
                                    `<option value="${t.type}" ${field.type === t.type ? 'selected' : ''}>${t.label}</option>`
                                ).join('')}
                            </select>
                        </div>
                        <div class="config-field">
                            <label>Default Value</label>
                            <input type="text" id="config-default" value="${escapeHtml(String(field.default ?? ''))}" placeholder="default value">
                        </div>
                    </div>
                </div>

                <div class="config-section">
                    <h4>Appearance</h4>
                    <div class="config-row">
                        <div class="config-field">
                            <label>Placeholder</label>
                            <input type="text" id="config-placeholder" value="${escapeHtml(field.placeholder || '')}" placeholder="hint text">
                        </div>
                        <div class="config-field">
                            <label>Width</label>
                            <select id="config-width">
                                <option value="100%" ${(field.width || '100%') === '100%' ? 'selected' : ''}>Full (100%)</option>
                                <option value="50%" ${(field.width || '100%') === '50%' ? 'selected' : ''}>Half (50%)</option>
                                <option value="33%" ${(field.width || '100%') === '33%' ? 'selected' : ''}>Third (33%)</option>
                            </select>
                        </div>
                    </div>
                    <div class="config-field">
                        <label>Help Text</label>
                        <textarea id="config-help" rows="2" placeholder="helper text shown below the field">${escapeHtml(field.help || '')}</textarea>
                    </div>
                </div>

                <div class="config-section">
                    <h4>Behavior</h4>
                    <div class="config-checkbox">
                        <input type="checkbox" id="config-required" ${field.required ? 'checked' : ''}>
                        <label for="config-required">Required field</label>
                    </div>
                    <div class="config-checkbox">
                        <input type="checkbox" id="config-readonly" ${(field.readonly || false) ? 'checked' : ''}>
                        <label for="config-readonly">Read-only</label>
                    </div>
                    <div class="config-checkbox">
                        <input type="checkbox" id="config-hidden" ${(field.hidden || false) ? 'checked' : ''}>
                        <label for="config-hidden">Hidden from form</label>
                    </div>
                </div>

                <div class="config-section">
                    <h4>Validation</h4>
                    <div class="config-row">
                        <div class="config-field">
                            <label>Min Length</label>
                            <input type="number" id="config-minlength" min="0" value="${field.minLength || ''}" placeholder="none">
                        </div>
                        <div class="config-field">
                            <label>Max Length</label>
                            <input type="number" id="config-maxlength" min="0" value="${field.maxLength || ''}" placeholder="none">
                        </div>
                    </div>
                    <div class="config-row">
                        <div class="config-field">
                            <label>Min Value</label>
                            <input type="text" id="config-min" value="${field.min !== undefined ? field.min : ''}" placeholder="none">
                        </div>
                        <div class="config-field">
                            <label>Max Value</label>
                            <input type="text" id="config-max" value="${field.max !== undefined ? field.max : ''}" placeholder="none">
                        </div>
                    </div>
                    <div class="config-field">
                        <label>Pattern (Regex)</label>
                        <input type="text" id="config-pattern" value="${escapeHtml(field.pattern || '')}" placeholder="e.g. ^[A-Z]{3}$">
                    </div>
                    <div class="config-field">
                        <label>Pattern Error Message</label>
                        <input type="text" id="config-pattern-error" value="${escapeHtml(field.patternError || '')}" placeholder="custom error message">
                    </div>
                </div>

                ${typeSpecificHtml}

                <div style="display:flex;gap:0.5rem;justify-content:flex-end;margin-top:1.5rem;">
                    <button class="btn btn-primary" onclick="updateField(${index})">Update Field</button>
                </div>
            </div>`;
    }

    /**
     * Render empty state when no fields exist.
     */
    function renderBlueprintEmptyState() {
        return `
            <div class="blueprint-empty-state">
                ${icon('align-justify', 48)}
                <h3>No fields defined</h3>
                <p>Click "Add Field" to start building your blueprint.</p>
            </div>`;
    }

    /**
     * Select a field to edit in the config panel.
     */
    window.selectField = function(index) {
        blueprintState.activeFieldIndex = index;
        const field = blueprintState.fields[index];
        if (!field) return;

        // Update active state in sidebar
        document.querySelectorAll('.blueprint-field-card').forEach((card, i) => {
            card.classList.toggle('active', i === index);
        });

        // Render config panel
        document.getElementById('blueprint-editor-main').innerHTML = renderFieldConfigPanel(field, index);
    };

    /**
     * Show the field type selector modal.
     */
    function showFieldTypeSelector() {
        const categories = {
            basic: 'basic input fields',
            choice: 'selection fields',
            media: 'file and image',
            advanced: 'advanced fields',
        };

        let gridHtml = '';
        for (const [cat, catLabel] of Object.entries(categories)) {
            const types = BLUEPRINT_FIELD_TYPES.filter(t => t.category === cat);
            if (types.length === 0) continue;
            gridHtml += `
                <div class="field-type-category">
                    <div class="field-type-category-label">${catLabel}</div>
                    <div class="field-type-grid">
                        ${types.map(t => `
                            <div class="field-type-option" onclick="addField('${t.type}')">
                                <div class="type-name">${t.label}</div>
                                <div class="type-desc">${t.desc}</div>
                            </div>
                        `).join('')}
                    </div>
                </div>`;
        }

        contentArea.insertAdjacentHTML('beforeend', `
            <div class="modal-overlay" id="field-type-modal">
                <div class="modal" style="max-width:600px;">
                    <div class="modal-header">
                        <h3>Add Field</h3>
                        <button class="modal-close" onclick="closeModal()">&times;</button>
                    </div>
                    <div class="modal-body">
                        ${gridHtml}
                    </div>
                </div>
            </div>`);
    }

    /**
     * Add a new field to the blueprint.
     */
    window.addField = function(type) {
        closeModal();

        // Generate unique field name
        const baseName = type.toLowerCase();
        let fieldName = baseName;
        let counter = 1;
        while (blueprintState.fields.some(f => f.name === fieldName)) {
            fieldName = `${baseName}_${counter}`;
            counter++;
        }

        const newField = {
            name: fieldName,
            type: type,
            label: fieldName.replace(/[-_]/g, ' ').replace(/\b\w/g, c => c.toUpperCase()),
            required: false,
            default: type === 'checkbox' ? false : (type === 'tags' || type === 'multiselect' ? [] : ''),
            placeholder: '',
            help: '',
            width: '100%',
            readonly: false,
            hidden: false,
            options: [],
            min: null,
            max: null,
            maxlength: null,
            pattern: '',
        };

        blueprintState.fields.push(newField);
        blueprintState.activeFieldIndex = blueprintState.fields.length - 1;

        // Re-render
        document.getElementById('blueprint-field-list').innerHTML = renderFieldList();
        document.getElementById('blueprint-editor-main').innerHTML = renderFieldConfigPanel(newField, blueprintState.activeFieldIndex);
        initDragAndDrop();

        // Update field count in sidebar
        const sidebarH4 = document.querySelector('.blueprint-editor-sidebar h4');
        if (sidebarH4) sidebarH4.textContent = `Fields (${blueprintState.fields.length})`;
    };

    /**
     * Update a field after editing in the config panel.
     */
    window.updateField = function(index) {
        const field = blueprintState.fields[index];
        if (!field) return;

        // Read values from config panel
        const nameEl = document.getElementById('config-name');
        const labelEl = document.getElementById('config-label');
        const typeEl = document.getElementById('config-type');
        const defaultEl = document.getElementById('config-default');
        const placeholderEl = document.getElementById('config-placeholder');
        const widthEl = document.getElementById('config-width');
        const helpEl = document.getElementById('config-help');
        const requiredEl = document.getElementById('config-required');
        const readonlyEl = document.getElementById('config-readonly');
        const hiddenEl = document.getElementById('config-hidden');

        const newName = nameEl?.value.trim() || field.name;
        const newLabel = labelEl?.value.trim() || newName;
        const newType = typeEl?.value || field.type;

        // Validate field name
        if (!newName || !/^[a-zA-Z_][a-zA-Z0-9_]*$/.test(newName)) {
            showToast('Field name must be alphanumeric with underscores (e.g. my_field).', 'error');
            return;
        }

        // Check for duplicate names
        const duplicate = blueprintState.fields.some((f, i) => i !== index && f.name === newName);
        if (duplicate) {
            showToast(`Field name "${newName}" is already in use.`, 'error');
            return;
        }

        // Update field
        field.name = newName;
        field.label = newLabel;
        field.type = newType;
        field.placeholder = placeholderEl?.value || '';
        field.width = widthEl?.value || '100%';
        field.help = helpEl?.value || '';
        field.required = requiredEl?.checked || false;
        field.readonly = readonlyEl?.checked || false;
        field.hidden = hiddenEl?.checked || false;

        // Handle default value based on type
        const defaultVal = defaultEl?.value || '';
        if (newType === 'number') {
            field.default = defaultVal ? Number(defaultVal) : 0;
        } else if (newType === 'checkbox') {
            field.default = requiredEl?.checked || false;
        } else if (newType === 'tags' || newType === 'multiselect') {
            field.default = [];
        } else {
            field.default = defaultVal;
        }

        // Read validation values
        const minlengthEl = document.getElementById('config-minlength');
        const maxlengthEl = document.getElementById('config-maxlength');
        const minEl = document.getElementById('config-min');
        const maxEl = document.getElementById('config-max');
        const patternEl = document.getElementById('config-pattern');
        const patternErrorEl = document.getElementById('config-pattern-error');

        if (minlengthEl) field.minLength = minlengthEl.value ? Number(minlengthEl.value) : null;
        if (maxlengthEl) field.maxLength = maxlengthEl.value ? Number(maxlengthEl.value) : null;
        if (minEl) field.min = minEl.value ? (isNaN(Number(minEl.value)) ? minEl.value : Number(minEl.value)) : null;
        if (maxEl) field.max = maxEl.value ? (isNaN(Number(maxEl.value)) ? maxEl.value : Number(maxEl.value)) : null;
        if (patternEl) field.pattern = patternEl.value || '';
        if (patternErrorEl) field.patternError = patternErrorEl.value || '';

        // Read options for select/multiselect
        if (['select', 'multiselect'].includes(newType)) {
            const optionValues = document.querySelectorAll('.option-value');
            const optionLabels = document.querySelectorAll('.option-label');
            field.options = [];
            optionValues.forEach((optVal, i) => {
                const val = optVal.value.trim();
                const lbl = optionLabels[i]?.value.trim() || val;
                if (val) field.options.push({ value: val, label: lbl });
            });
        }

        // Re-render sidebar and config panel
        document.getElementById('blueprint-field-list').innerHTML = renderFieldList();
        document.getElementById('blueprint-editor-main').innerHTML = renderFieldConfigPanel(field, index);
        initDragAndDrop();

        showToast('Field updated.', 'success', 2000);
    };

    /**
     * Remove a field from the blueprint.
     */
    window.removeField = async function(index) {
        const field = blueprintState.fields[index];
        if (!field) return;

        if (!await showConfirm(`Remove field "${field.label || field.name}"?`)) return;

        blueprintState.fields.splice(index, 1);

        // Adjust active index
        if (blueprintState.activeFieldIndex >= blueprintState.fields.length) {
            blueprintState.activeFieldIndex = blueprintState.fields.length - 1;
        }

        // Re-render
        document.getElementById('blueprint-field-list').innerHTML = renderFieldList();

        if (blueprintState.fields.length > 0) {
            document.getElementById('blueprint-editor-main').innerHTML = renderFieldConfigPanel(
                blueprintState.fields[blueprintState.activeFieldIndex],
                blueprintState.activeFieldIndex
            );
        } else {
            document.getElementById('blueprint-editor-main').innerHTML = renderBlueprintEmptyState();
        }

        initDragAndDrop();

        // Update field count
        const sidebarH4 = document.querySelector('.blueprint-editor-sidebar h4');
        if (sidebarH4) sidebarH4.textContent = `Fields (${blueprintState.fields.length})`;

        showToast(`Field "${field.label || field.name}" removed.`, 'success', 2000);
    };

    /**
     * Add an option to a select/multiselect field.
     */
    window.addOption = function(fieldIndex) {
        const field = blueprintState.fields[fieldIndex];
        if (!field || !['select', 'multiselect'].includes(field.type)) return;

        if (!Array.isArray(field.options)) field.options = [];
        field.options.push({ value: '', label: '' });

        // Re-render config panel
        document.getElementById('blueprint-editor-main').innerHTML = renderFieldConfigPanel(field, fieldIndex);
    };

    /**
     * Remove an option from a select/multiselect field.
     */
    window.removeOption = function(fieldIndex, optionIndex) {
        const field = blueprintState.fields[fieldIndex];
        if (!field || !Array.isArray(field.options)) return;

        field.options.splice(optionIndex, 1);

        // Re-render config panel
        document.getElementById('blueprint-editor-main').innerHTML = renderFieldConfigPanel(field, fieldIndex);
    };

    /**
     * Initialize drag and drop for field reordering.
     */
    function initDragAndDrop() {
        const cards = document.querySelectorAll('.blueprint-field-card');
        cards.forEach(card => {
            card.addEventListener('dragstart', handleDragStart);
            card.addEventListener('dragover', handleDragOver);
            card.addEventListener('dragenter', handleDragEnter);
            card.addEventListener('dragleave', handleDragLeave);
            card.addEventListener('drop', handleDrop);
            card.addEventListener('dragend', handleDragEnd);
        });
    }

    function handleDragStart(e) {
        blueprintState.dragIndex = parseInt(this.dataset.index);
        this.classList.add('dragging');
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', this.dataset.index);
    }

    function handleDragOver(e) {
        e.preventDefault();
        e.dataTransfer.dropEffect = 'move';
    }

    function handleDragEnter(e) {
        e.preventDefault();
        this.classList.add('dragging');
    }

    function handleDragLeave() {
        this.classList.remove('dragging');
    }

    function handleDrop(e) {
        e.preventDefault();
        this.classList.remove('dragging');

        const targetIndex = parseInt(this.dataset.index);
        const dragIndex = blueprintState.dragIndex;

        if (dragIndex === -1 || dragIndex === targetIndex) return;

        // Reorder fields
        const [movedField] = blueprintState.fields.splice(dragIndex, 1);
        blueprintState.fields.splice(targetIndex, 0, movedField);

        // Adjust active index
        if (blueprintState.activeFieldIndex === dragIndex) {
            blueprintState.activeFieldIndex = targetIndex;
        }

        // Re-render
        document.getElementById('blueprint-field-list').innerHTML = renderFieldList();
        if (blueprintState.fields.length > 0) {
            document.getElementById('blueprint-editor-main').innerHTML = renderFieldConfigPanel(
                blueprintState.fields[blueprintState.activeFieldIndex],
                blueprintState.activeFieldIndex
            );
        }

        initDragAndDrop();
    }

    function handleDragEnd() {
        this.classList.remove('dragging');
        document.querySelectorAll('.blueprint-field-card').forEach(c => c.classList.remove('dragging'));
        blueprintState.dragIndex = -1;
    }

    /**
     * Save the blueprint to the server.
     */
    async function saveBlueprint(collectionName) {
        // Build blueprint payload from fields array
        const fields = {};
        for (const field of blueprintState.fields) {
            const fieldData = {
                type: field.type,
                label: field.label,
                required: field.required || null,
                default: field.default,
                placeholder: field.placeholder || null,
                help: field.help || null,
                width: field.width !== '100%' ? field.width : null,
                readonly: field.readonly || null,
                hidden: field.hidden || null,
                pattern: field.pattern || null,
                min: field.min,
                max: field.max,
                maxlength: field.maxlength,
            };

            // Add options for select/multiselect
            if (['select', 'multiselect'].includes(field.type) && field.options && field.options.length > 0) {
                // Convert options to simple key-value for yaml
                const optionsObj = {};
                for (const opt of field.options) {
                    optionsObj[opt.value] = opt.label;
                }
                fieldData.options = optionsObj;
            }

            // Remove null values for cleaner output
            fieldData = Object.fromEntries(Object.entries(fieldData).filter(([_, v]) => v !== null));

            fields[field.name] = fieldData;
        }

        const blueprintPayload = { fields };

        showLoading();
        try {
            const result = await store.updateCollectionBlueprint(collectionName, blueprintPayload);

            if (result?.success) {
                showToast('Blueprint saved successfully.', 'success');
                // Reload collection to get fresh data
                await store.loadCollection(collectionName);
            } else {
                showToast(result?.message || 'Failed to save blueprint.', 'error');
            }
        } finally {
            hideLoading();
        }
    }

    /**
     * Preview the entry form based on current blueprint.
     */
    function previewBlueprintForm(collectionName) {
        // Build a temporary formSchema from the editor fields
        const formSchema = {};
        for (const field of blueprintState.fields) {
            formSchema[field.name] = {
                type: field.type,
                label: field.label,
                name: field.name,
                required: field.required || false,
                placeholder: field.placeholder || '',
                help: field.help || '',
                width: field.width || '100%',
                readonly: false,
                default: field.default,
                options: field.options || [],
            };
        }

        // Render preview in a modal
        const formHtml = renderEntryForm(formSchema, null, collectionName, '');

        contentArea.insertAdjacentHTML('beforeend', `
            <div class="modal-overlay" id="blueprint-preview-modal">
                <div class="modal" style="max-width:700px;">
                    <div class="modal-header">
                        <h3>Form Preview</h3>
                        <button class="modal-close" onclick="closeModal()">&times;</button>
                    </div>
                    <div class="modal-body" style="max-height:70vh;overflow-y:auto;">
                        ${formHtml}
                    </div>
                </div>
            </div>`);
    }

    // ── Entry Actions ────────────────────────────────────────

    // ── Client-Side Validation ─────────────────────────────────

    /**
     * Validate form fields based on schema before submission.
     * @param {HTMLFormElement} form - The form element to validate
     * @param {Object} formSchema - The schema defining field types and validation rules
     * @returns {Object} - Object with field names as keys and error messages as values
     */
    function validateForm(form, formSchema) {
        const errors = {};

        if (!form || !formSchema) return errors;

        // Iterate through schema fields
        for (const [fieldName, fieldSchema] of Object.entries(formSchema)) {
            // Skip section fields (they're not actual input fields)
            if (fieldSchema.type === 'section') continue;

            const field = form.querySelector(`[name="${CSS.escape(fieldName)}"], [name="${CSS.escape(fieldName)}[]"]`);
            if (!field) continue;

            const value = getFieldValue(field, fieldSchema);
            const fieldLabel = fieldSchema.label || fieldName;

            // Check required fields
            if (fieldSchema.required) {
                if (isFieldEmpty(value, fieldSchema.type)) {
                    errors[fieldName] = `${fieldLabel} is required.`;
                    continue; // Don't run other validations on empty required fields
                }
            }

            // Skip further validation if field is empty and not required
            if (isFieldEmpty(value, fieldSchema.type)) continue;

            // Type-specific validation
            switch (fieldSchema.type) {
                case 'email':
                    if (!isValidEmail(value)) {
                        errors[fieldName] = `${fieldLabel} must be a valid email address.`;
                    }
                    break;

                case 'url':
                    if (!isValidUrl(value)) {
                        errors[fieldName] = `${fieldLabel} must be a valid URL.`;
                    }
                    break;

                case 'number':
                    const numValue = parseFloat(value);
                    if (isNaN(numValue)) {
                        errors[fieldName] = `${fieldLabel} must be a valid number.`;
                    } else {
                        if (fieldSchema.min !== null && fieldSchema.min !== undefined && numValue < fieldSchema.min) {
                            errors[fieldName] = `${fieldLabel} must be at least ${fieldSchema.min}.`;
                        }
                        if (fieldSchema.max !== null && fieldSchema.max !== undefined && numValue > fieldSchema.max) {
                            errors[fieldName] = `${fieldLabel} must be at most ${fieldSchema.max}.`;
                        }
                    }
                    break;

                case 'select':
                    if (fieldSchema.required && !value) {
                        errors[fieldName] = `Please select a valid option for ${fieldLabel}.`;
                    }
                    break;

                case 'multiselect':
                    if (fieldSchema.required && (!Array.isArray(value) || value.length === 0)) {
                        errors[fieldName] = `Please select at least one option for ${fieldLabel}.`;
                    }
                    break;

                case 'date':
                    if (!isValidDate(value)) {
                        errors[fieldName] = `${fieldLabel} must be a valid date.`;
                    }
                    break;

                case 'time':
                    if (!isValidTime(value)) {
                        errors[fieldName] = `${fieldLabel} must be a valid time.`;
                    }
                    break;
            }
        }

        return errors;
    }

    /**
     * Get the value of a field based on its type and schema.
     * @param {HTMLElement} field - The field element
     * @param {Object} fieldSchema - The field schema
     * @returns {*} - The field value
     */
    function getFieldValue(field, fieldSchema) {
        if (fieldSchema.type === 'multiselect') {
            return Array.from(field.selectedOptions || []).map(opt => opt.value);
        }
        if (fieldSchema.type === 'checkbox') {
            return field.checked;
        }
        if (fieldSchema.type === 'tags') {
            return field.value;
        }
        return field.value;
    }

    /**
     * Check if a field value is empty based on its type.
     * @param {*} value - The field value
     * @param {string} fieldType - The field type
     * @returns {boolean} - True if the field is empty
     */
    function isFieldEmpty(value, fieldType) {
        if (fieldType === 'checkbox') {
            return !value; // For checkboxes, empty means unchecked
        }
        if (fieldType === 'multiselect') {
            return !Array.isArray(value) || value.length === 0;
        }
        if (typeof value === 'string') {
            return value.trim() === '';
        }
        return value === null || value === undefined || value === '';
    }

    /**
     * Validate email format.
     * @param {string} email - The email to validate
     * @returns {boolean} - True if valid
     */
    function isValidEmail(email) {
        const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        return emailRegex.test(email);
    }

    /**
     * Validate URL format.
     * @param {string} url - The URL to validate
     * @returns {boolean} - True if valid
     */
    function isValidUrl(url) {
        try {
            new URL(url);
            return true;
        } catch {
            return false;
        }
    }

    /**
     * Validate date format (YYYY-MM-DD).
     * @param {string} date - The date to validate
     * @returns {boolean} - True if valid
     */
    function isValidDate(date) {
        const dateRegex = /^\d{4}-\d{2}-\d{2}$/;
        if (!dateRegex.test(date)) return false;
        const d = new Date(date);
        return d instanceof Date && !isNaN(d) && d.toISOString().slice(0, 10) === date;
    }

    /**
     * Validate time format (HH:MM or HH:MM:SS).
     * @param {string} time - The time to validate
     * @returns {boolean} - True if valid
     */
    function isValidTime(time) {
        const timeRegex = /^([01]?[0-9]|2[0-3]):[0-5][0-9](:[0-5][0-9])?$/;
        return timeRegex.test(time);
    }

    /**
     * Display a field-level error message.
     * @param {string} fieldName - The name of the field
     * @param {string} errorMessage - The error message to display
     */
    function showFieldError(fieldName, errorMessage) {
        const field = document.querySelector(`[name="${CSS.escape(fieldName)}"], [name="${CSS.escape(fieldName)}[]"]`);
        if (!field) return;

        const fieldId = field.id;
        const formField = field.closest('.form-field');
        if (!formField) return;

        // Add error class to form-field container
        formField.classList.add('field-error');

        // Set aria-invalid on the input
        field.setAttribute('aria-invalid', 'true');

        // Create or update error message element
        let errorEl = formField.querySelector('.field-error-message');
        if (!errorEl) {
            errorEl = document.createElement('div');
            errorEl.className = 'field-error-message';
            errorEl.setAttribute('role', 'alert');
            errorEl.setAttribute('aria-live', 'polite');
            field.parentNode.appendChild(errorEl);
        }
        errorEl.textContent = errorMessage;
        errorEl.id = `${fieldId}-error`;

        // Update aria-describedby to include error message
        const describedBy = field.getAttribute('aria-describedby');
        if (describedBy) {
            if (!describedBy.includes(errorEl.id)) {
                field.setAttribute('aria-describedby', `${describedBy} ${errorEl.id}`);
            }
        } else {
            field.setAttribute('aria-describedby', errorEl.id);
        }
    }

    /**
     * Clear a field-level error message.
     * @param {string} fieldName - The name of the field
     */
    function clearFieldError(fieldName) {
        const field = document.querySelector(`[name="${CSS.escape(fieldName)}"], [name="${CSS.escape(fieldName)}[]"]`);
        if (!field) return;

        const formField = field.closest('.form-field');
        if (!formField) return;

        // Remove error class
        formField.classList.remove('field-error');

        // Remove aria-invalid
        field.removeAttribute('aria-invalid');

        // Remove error message element
        const errorEl = formField.querySelector('.field-error-message');
        if (errorEl) {
            errorEl.remove();
        }

        // Remove error ID from aria-describedby
        const describedBy = field.getAttribute('aria-describedby');
        if (describedBy) {
            const errorId = `${field.id}-error`;
            const ids = describedBy.split(' ').filter(id => id !== errorId);
            if (ids.length > 0) {
                field.setAttribute('aria-describedby', ids.join(' '));
            } else {
                field.removeAttribute('aria-describedby');
            }
        }
    }

    /**
     * Clear all field errors in a form.
     * @param {HTMLFormElement} form - The form element
     */
    function clearAllFieldErrors(form) {
        if (!form) return;
        const errorFields = form.querySelectorAll('.form-field.field-error');
        errorFields.forEach(formField => {
            const field = formField.querySelector('input, textarea, select');
            if (field) {
                clearFieldError(field.name);
            }
        });
    }

    window.saveEntry = async function (collectionName, entryId) {
        // Debounce: prevent double-submission
        if (_saveInProgress) return;

        // Collect all expanded entry block data before reading FormData
        Object.entries(_blockEditors).forEach(([key, state]) => {
            if (key !== '__page__') _collectFromDom(state);
        });

        const form = document.getElementById('entry-form');
        if (!form) return;

        // Get the form schema from the store for validation
        const formSchema = store.get('collectionFormSchema');

        // Clear previous field errors
        clearAllFieldErrors(form);

        // Run client-side validation if schema is available
        if (formSchema) {
            const validationErrors = validateForm(form, formSchema);

            // If there are validation errors, display them and stop
            if (Object.keys(validationErrors).length > 0) {
                // Display each field error
                for (const [fieldName, errorMessage] of Object.entries(validationErrors)) {
                    showFieldError(fieldName, errorMessage);
                }

                // Show a summary toast
                const errorCount = Object.keys(validationErrors).length;
                showToast(`Please fix ${errorCount} validation error${errorCount > 1 ? 's' : ''} before saving.`, 'error', 5000);

                // Focus the first field with an error
                const firstErrorField = form.querySelector('.form-field.field-error input, .form-field.field-error textarea, .form-field.field-error select');
                if (firstErrorField) {
                    firstErrorField.focus();
                }

                return; // Stop here, don't submit to API
            }
        }

        const formData = new FormData(form);
        const data = {};

        // Process form data - handle multi-select and other special fields
        for (const [key, value] of formData.entries()) {
            if (key.endsWith('[]')) {
                const baseKey = key.slice(0, -2);
                if (!Array.isArray(data[baseKey])) {
                    data[baseKey] = [];
                }
                data[baseKey].push(value);
            } else if (Object.prototype.hasOwnProperty.call(data, key)) {
                // Handle duplicate keys (shouldn't happen with FormData but be safe)
                if (!Array.isArray(data[key])) {
                    data[key] = [data[key]];
                }
                data[key].push(value);
            } else {
                data[key] = value;
            }
        }

        // For blocks fields: also auto-generate content markdown
        for (const [key, state] of Object.entries(_blockEditors)) {
            if (key === '__page__') continue;
            data[key] = JSON.stringify(state.blocks);
            if (key === 'blocks' && state.blocks.length > 0) {
                data.content = blocksToMarkdown(state.blocks);
            }
        }

        setSaveInProgress(true);
        showLoading();
        try {
            let result;
            if (entryId) {
                result = await store.updateEntry(collectionName, entryId, data);
            } else {
                result = await store.createEntry(collectionName, data);
            }

            if (result?.success) {
                markClean();
                showToast(entryId ? 'Entry updated successfully.' : 'Entry created successfully.', 'success');
                router.navigate('#/collections/' + collectionName);
            } else {
                // Display validation errors
                const message = result?.message || 'Operation failed.';
                if (result?.errors) {
                    const errorDetails = Object.entries(result.errors)
                        .map(([field, msgs]) => `${field}: ${Array.isArray(msgs) ? msgs.join('; ') : msgs}`)
                        .join('\n');
                    showToast(message + '\n' + errorDetails, 'error', 8000);
                } else {
                    showToast(message, 'error');
                }
            }
        } finally {
            setSaveInProgress(false);
            hideLoading();
        }
    };

    window.deleteEntry = async function (collectionName, entryId) {
        if (!await showConfirm(`Delete entry "${entryId}"? This cannot be undone.`)) return;

        showLoading();
        try {
            const result = await store.deleteEntry(collectionName, entryId);
            if (result?.success) {
                showToast(`Entry "${entryId}" deleted.`, 'success');
                const targetHash = '#/collections/' + collectionName;
                if (window.location.hash === targetHash) {
                    // Already on the list — navigate won't fire hashchange, force refresh
                    await router.refresh();
                } else {
                    router.navigate(targetHash);
                }
            } else {
                showToast(result?.message || 'Failed to delete entry.', 'error');
            }
        } finally {
            hideLoading();
        }
    };

    window.duplicateEntry = async function (collectionName, entryId) {
        const newTitle = prompt(`Enter a title for the duplicate of "${entryId}":`, `${entryId}-copy`);
        if (!newTitle || newTitle.trim() === '') return;

        showLoading();
        try {
            const result = await store.duplicateEntry(collectionName, entryId, newTitle.trim());
            if (result?.success) {
                showToast(`Entry duplicated as "${result.data?.title || newTitle}".`, 'success');
                router.navigate('#/collections/' + collectionName);
            } else {
                showToast(result?.message || 'Failed to duplicate entry.', 'error');
            }
        } finally {
            hideLoading();
        }
    };

    // ── Revision History ──────────────────────────────────────

    window.openRevisionHistory = async function (collectionName, entryId) {
        showLoading();
        try {
            const revisions = await store.loadRevisions(collectionName, entryId);
            let html = `
                <div class="modal-overlay" id="revision-history-modal" onclick="if(event.target===this)closeRevisionHistory()">
                    <div class="modal" style="max-width:650px;max-height:80vh;overflow-y:auto;">
                        <div class="modal-header">
                            <h3>Revision History</h3>
                            <button class="modal-close" onclick="closeRevisionHistory()">
                                ${icon('x', 18)}
                            </button>
                        </div>
                        <div class="modal-body">`;

            if (revisions.length === 0) {
                html += `
                    <div class="empty-state">
                        ${icon('rotate-ccw', 48)}
                        <h3>No revisions yet</h3>
                        <p>Revisions will be created when you save changes.</p>
                    </div>`;
            } else {
                html += '<div class="revision-timeline">';
                revisions.forEach(rev => {
                    const date = rev.createdAtFormatted || 'unknown';
                    const author = rev.changedBy || 'unknown';
                    const summary = rev.changeSummary || 'no summary';
                    const revId = rev.version || '';
                    html += `
                        <div class="revision-item">
                            <div class="revision-header">
                                <span class="revision-author">${escapeHtml(author)}</span>
                                <span class="revision-date">v${revId} — ${escapeHtml(date)}</span>
                            </div>
                            <div class="revision-summary">${escapeHtml(summary)}</div>
                            <div class="revision-actions">
                                <button class="btn btn-sm btn-outline" onclick="restoreRevision('${escapeHtml(collectionName)}','${escapeHtml(entryId)}',${revId})">Restore</button>
                            </div>
                        </div>`;
                });
                html += '</div>';
            }

            html += `
                        </div>
                    </div>
                </div>`;

            contentArea.insertAdjacentHTML('beforeend', html);
        } catch (err) {
            showToast('Failed to load revision history.', 'error');
        } finally {
            hideLoading();
        }
    };

    window.closeRevisionHistory = function () {
        document.getElementById('revision-history-modal')?.remove();
    };

    window.restoreRevision = async function (collectionName, entryId, revisionId) {
        if (!await showConfirm('Restore this revision? Current changes will be saved as a new revision.')) return;
        showLoading();
        try {
            const result = await store.restoreRevision(collectionName, entryId, revisionId);
            if (result?.success) {
                showToast('Revision restored successfully.', 'success');
                closeRevisionHistory();
                // reload the entry editor
                router.navigate('#/collections/' + collectionName + '/entries/' + entryId);
            } else {
                showToast(result?.message || 'Failed to restore revision.', 'error');
            }
        } catch (err) {
            showToast('Failed to restore revision.', 'error');
        } finally {
            hideLoading();
        }
    };

    window.browseFiles = function (fieldName) {
        // Store the target field so file selection can populate it
        window._fileInputTarget = fieldName;
        openFilePickerModal();
    };

    /**
     * Open a modal file picker for selecting files to populate form fields.
     */
    async function openFilePickerModal() {
        await store.loadFiles();
        const files = store.get('files') || [];

        let gridHtml = '';
        files.forEach(file => {
            const ext = (file.extension || '').toLowerCase();
            const fileType = getFileTypeCategory(ext);
            const thumbUrl = file.thumbnailUrl || null;
            const hasThumb = file.hasThumbnail || false;
            const fileUrl = file.url;

            let thumbnailHtml = '';
            if (thumbUrl && hasThumb) {
                thumbnailHtml = `<img src="${escapeHtml(thumbUrl)}" alt="${escapeHtml(file.filename)}" loading="lazy">`;
            } else if (fileType === 'image') {
                thumbnailHtml = `<img src="${escapeHtml(fileUrl)}" alt="${escapeHtml(file.filename)}" loading="lazy">`;
            } else {
                thumbnailHtml = `<div class="file-icon">${getFileIcon(ext)}</div>`;
            }

            gridHtml += `
                <div class="file-item" onclick="selectFileForField('${escapeHtml(fileUrl)}', '${escapeHtml(file.filename)}')">
                    <div class="file-thumbnail">${thumbnailHtml}</div>
                    <div class="file-info">
                        <div class="file-name" title="${escapeHtml(file.filename)}">${escapeHtml(file.filename)}</div>
                        <div class="file-meta">
                            <span class="file-type-badge ${escapeHtml(fileType)}">${escapeHtml(fileType)}</span>
                            <span>${escapeHtml(file.sizeHuman || '')}</span>
                        </div>
                    </div>
                </div>`;
        });

        contentArea.insertAdjacentHTML('beforeend', `
            <div class="modal-overlay" id="file-picker-modal">
                <div class="modal file-picker-modal">
                    <div class="modal-header">
                        <h3>Select File</h3>
                        <button class="modal-close" onclick="closeFilePicker()">&times;</button>
                    </div>
                    <div class="modal-body">
                        <div class="file-picker-search">
                            <input type="text" id="file-picker-search-input" placeholder="Search files..." oninput="filterFilePicker(this.value)">
                        </div>
                        <div class="file-picker-grid" id="file-picker-grid">
                            ${gridHtml || '<p style="padding:1rem;color:var(--color-text-light);">No files available.</p>'}
                        </div>
                    </div>
                </div>
            </div>`);
    }

    window.closeFilePicker = function () {
        document.getElementById('file-picker-modal')?.remove();
    };

    window.selectFileForField = function (url, filename) {
        // Block image picker takes priority
        if (window._blockImageTarget) {
            const blockId = window._blockImageTarget;
            window._blockImageTarget = null;
            // Find block in any editor state and re-render with new src
            for (const [editorKey, state] of Object.entries(_blockEditors)) {
                const block = state.blocks.find(b => b.id === blockId);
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
            showToast(`"${filename}" ausgewählt`, 'success', 2000);
            return;
        }

        const fieldName = window._fileInputTarget;
        if (!fieldName) {
            closeFilePicker();
            return;
        }
        const input = document.getElementById(`field-${fieldName}`);
        if (input) {
            input.value = url;
        }
        closeFilePicker();
        showToast(`Selected "${filename}"`, 'success', 2000);
    };

    window.filterFilePicker = function (query) {
        const q = query.toLowerCase().trim();
        const items = document.querySelectorAll('#file-picker-grid .file-item');
        items.forEach(item => {
            const name = item.dataset.filename || item.querySelector('.file-name')?.textContent || '';
            item.style.display = name.toLowerCase().includes(q) ? '' : 'none';
        });
    };

    // ── Structure Field Helpers ──────────────────────────────

    function renderStructureBlock(fieldName, structureFields, blockData, index) {
        let fieldsHtml = '';
        structureFields.forEach(field => {
            const val = blockData[field.name] || '';
            let inputHtml = '';
            switch (field.type) {
                case 'textarea':
                case 'markdown':
                    inputHtml = `<textarea name="${escapeHtml(fieldName)}[${index}].${escapeHtml(field.name)}" rows="3" placeholder="${escapeHtml(field.label || field.name)}">${escapeHtml(val)}</textarea>`;
                    break;
                case 'number':
                    inputHtml = `<input type="number" name="${escapeHtml(fieldName)}[${index}].${escapeHtml(field.name)}" value="${escapeHtml(val)}" placeholder="${escapeHtml(field.label || field.name)}">`;
                    break;
                case 'date':
                    inputHtml = `<input type="date" name="${escapeHtml(fieldName)}[${index}].${escapeHtml(field.name)}" value="${escapeHtml(val)}">`;
                    break;
                case 'time':
                    inputHtml = `<input type="time" name="${escapeHtml(fieldName)}[${index}].${escapeHtml(field.name)}" value="${escapeHtml(val)}">`;
                    break;
                case 'url':
                    inputHtml = `<input type="url" name="${escapeHtml(fieldName)}[${index}].${escapeHtml(field.name)}" value="${escapeHtml(val)}" placeholder="${escapeHtml(field.label || field.name)}">`;
                    break;
                case 'email':
                    inputHtml = `<input type="email" name="${escapeHtml(fieldName)}[${index}].${escapeHtml(field.name)}" value="${escapeHtml(val)}" placeholder="${escapeHtml(field.label || field.name)}">`;
                    break;
                default:
                    inputHtml = `<input type="text" name="${escapeHtml(fieldName)}[${index}].${escapeHtml(field.name)}" value="${escapeHtml(val)}" placeholder="${escapeHtml(field.label || field.name)}">`;
            }
            fieldsHtml += `<div class="structure-field-item"><label>${escapeHtml(field.label || field.name)}</label>${inputHtml}</div>`;
        });
        return `<div class="structure-block" data-index="${index}">
            <div class="structure-block-header">
                <span>Block ${index + 1}</span>
                <button type="button" class="structure-remove-btn" onclick="removeStructureBlock('${escapeHtml(fieldName)}', ${index})" title="remove block">×</button>
            </div>
            <div class="structure-block-content">
                ${fieldsHtml}
            </div>
        </div>`;
    }

    window.addStructureBlock = function (fieldName, structureId) {
        const container = document.getElementById(`${structureId}-blocks`);
        if (!container) return;
        const structureField = document.getElementById(structureId);
        const fields = structureField?.dataset?.fieldsConfig || '[]';
        // parse fields from the structure field element
        const blocks = container.querySelectorAll('.structure-block');
        const newIndex = blocks.length;
        // get structure fields from the field definition stored in the container
        const structureFields = JSON.parse(container.dataset.structureFields || '[]');
        const blockHtml = renderStructureBlock(fieldName, structureFields, {}, newIndex);
        container.insertAdjacentHTML('beforeend', blockHtml);
        // scroll to new block
        const newBlock = container.lastElementChild;
        newBlock.scrollIntoView({ behavior: 'smooth', block: 'center' });
    };

    window.removeStructureBlock = function (fieldName, blockIndex) {
        const container = document.querySelector(`[data-field-name="${escapeHtml(fieldName)}"] .structure-blocks`);
        if (!container) return;
        const block = container.querySelector(`.structure-block[data-index="${blockIndex}"]`);
        if (block) {
            block.remove();
            // re-index remaining blocks
            const blocks = container.querySelectorAll('.structure-block');
            blocks.forEach((b, i) => {
                b.dataset.index = i;
                const headerSpan = b.querySelector('.structure-block-header span');
                if (headerSpan) headerSpan.textContent = `Block ${i + 1}`;
                const removeBtn = b.querySelector('.structure-remove-btn');
                if (removeBtn) removeBtn.onclick = () => removeStructureBlock(fieldName, i);
            });
        }
    };

    // ── Utilities ────────────────────────────────────────────

    function escapeHtml(str) {
        const div = document.createElement('div');
        div.textContent = String(str ?? '');
        return div.innerHTML.replace(/"/g, '&quot;');
    }

    function getFileIcon(ext) {
        const map = {
            jpg: '🖼', jpeg: '🖼', png: '🖼', gif: '🖼', svg: '🖼', webp: '🖼',
            pdf: '📄', doc: '📝', docx: '📝', txt: '📝',
            zip: '📦', rar: '📦', '7z': '📦', tar: '📦', gz: '📦',
            mp4: '🎬', mov: '🎬', avi: '🎬', webm: '🎬',
            mp3: '🎵', wav: '🎵', ogg: '🎵', flac: '🎵',
        };
        return map[(ext || '').toLowerCase()] || '📄';
    }

    function getFileTypeCategory(ext) {
        const extLower = (ext || '').toLowerCase();
        const categories = {
            image: ['jpg', 'jpeg', 'png', 'gif', 'svg', 'webp', 'bmp', 'ico', 'avif'],
            document: ['pdf', 'doc', 'docx', 'txt', 'rtf', 'odt', 'xls', 'xlsx', 'csv', 'md', 'html', 'htm', 'xml', 'json', 'yml', 'yaml'],
            video: ['mp4', 'mov', 'avi', 'webm', 'mkv', 'flv'],
            audio: ['mp3', 'wav', 'ogg', 'flac', 'aac', 'wma'],
            archive: ['zip', 'rar', '7z', 'tar', 'gz', 'bz2'],
        };
        for (const [category, extensions] of Object.entries(categories)) {
            if (extensions.includes(extLower)) return category;
        }
        return 'other';
    }

    function setActiveNav(route) {
        navLinks.forEach(l => {
            const isActive = l.dataset.route === route;
            l.classList.toggle('active', isActive);
            if (isActive) {
                l.setAttribute('aria-current', 'page');
            } else {
                l.removeAttribute('aria-current');
            }
        });
    }

    function setBreadcrumbs(crumbs) {
        const el = document.getElementById('breadcrumbs');
        if (!el) return;
        if (!crumbs || crumbs.length === 0) {
            el.innerHTML = '';
            el.hidden = true;
            return;
        }
        el.hidden = false;
        el.innerHTML = crumbs.map((c, i) => {
            const isLast = i === crumbs.length - 1;
            if (isLast) return `<span class="current">${escapeHtml(c.label)}</span>`;
            return `<a href="${escapeHtml(c.href)}">${escapeHtml(c.label)}</a><span class="separator" aria-hidden="true">/</span>`;
        }).join('');
    }

    /**
     * Show a toast notification with icon, type, and auto-dismiss progress bar.
     * @param {string} message - The message text
     * @param {string} [type='info'] - Type: success, error, warning, info
     * @param {number} [duration=4000] - Auto-dismiss duration in ms
     */
    function showToast(message, type, duration) {
        type = type || 'info';
        duration = duration || 4000;

        // Ensure toast container exists
        let container = document.querySelector('.toast-container');
        if (!container) {
            container = document.createElement('div');
            container.className = 'toast-container';
            document.body.appendChild(container);
        }

        const toast = document.createElement('div');
        toast.className = `toast ${type}`;

        const toastIconName = {
            success: 'circle-check',
            error: 'circle-x',
            warning: 'triangle-alert',
            info: 'info',
        };

        const titles = {
            success: 'Success',
            error: 'Error',
            warning: 'Warning',
            info: 'Info',
        };

        toast.innerHTML = `
            ${icon(toastIconName[type] || 'info', 20, { class: 'toast-icon' })}
            <div class="toast-content">
                <div class="toast-title">${escapeHtml(titles[type] || titles.info)}</div>
                <div class="toast-message">${escapeHtml(message)}</div>
            </div>
            <button class="toast-close" onclick="this.closest('.toast').remove()">
                ${icon('x', 18)}
            </button>
            <div class="toast-progress"></div>
        `;

        toast.setAttribute('role', (type === 'error' || type === 'warning') ? 'alert' : 'status');
        toast.setAttribute('aria-live', (type === 'error' || type === 'warning') ? 'assertive' : 'polite');
        container.appendChild(toast);

        // Update ARIA live region for screen readers
        updateToastLiveRegion(message, type);

        // Auto-dismiss with animation
        setTimeout(() => {
            toast.classList.add('removing');
            setTimeout(() => toast.remove(), 300);
        }, duration);
    }

    /**
     * Update the global ARIA live region for toast notifications.
     * This ensures screen readers announce toast messages.
     * @param {string} message - The toast message
     * @param {string} type - The toast type
     */
    function updateToastLiveRegion(message, type) {
        let liveRegion = document.getElementById('toast-live-region');
        if (!liveRegion) {
            liveRegion = document.createElement('div');
            liveRegion.id = 'toast-live-region';
            liveRegion.setAttribute('aria-live', 'polite');
            liveRegion.setAttribute('aria-atomic', 'true');
            liveRegion.className = 'sr-only';
            liveRegion.style.position = 'absolute';
            liveRegion.style.width = '1px';
            liveRegion.style.height = '1px';
            liveRegion.style.margin = '-1px';
            liveRegion.style.padding = '0';
            liveRegion.style.overflow = 'hidden';
            liveRegion.style.clip = 'rect(0, 0, 0, 0)';
            liveRegion.style.whiteSpace = 'nowrap';
            liveRegion.style.border = '0';
            document.body.appendChild(liveRegion);
        }

        // Prefix with type for context
        const prefix = type === 'error' ? 'Error: ' : type === 'warning' ? 'Warning: ' : type === 'success' ? 'Success: ' : '';
        liveRegion.textContent = prefix + message;

        // Clear after announcement (so repeated messages get announced)
        setTimeout(() => {
            liveRegion.textContent = '';
        }, 1000);
    }

    /**
     * Show a full-screen loading overlay.
     */
    let _loadingAbort = null;

    function showLoading(withCancel) {
        let overlay = document.querySelector('.loading-overlay');
        if (!overlay) {
            overlay = document.createElement('div');
            overlay.className = 'loading-overlay';
            overlay.setAttribute('role', 'status');
            overlay.setAttribute('aria-label', 'Loading');

            let cancelButton = '';
            if (withCancel) {
                cancelButton = '<button class="loading-cancel-btn" onclick="cancelLoading()">Cancel</button>';
                _loadingAbort = false;
            }

            overlay.innerHTML = '<div class="spinner" aria-hidden="true"></div>'
                + '<span class="sr-only">Loading…</span>'
                + cancelButton;
            document.body.appendChild(overlay);
        }
    }

    /**
     * Hide the loading overlay.
     */
    function hideLoading() {
        const overlay = document.querySelector('.loading-overlay');
        if (overlay) overlay.remove();
        _loadingAbort = null;
    }

    window.cancelLoading = function () {
        _loadingAbort = true;
        hideLoading();
    };

    /**
     * Copy a URL to clipboard and show visual feedback.
     * @param {string} url - The URL to copy
     * @param {HTMLElement} btn - The button element for feedback
     */
    window.copyUrl = async function(url, btn) {
        try {
            await navigator.clipboard.writeText(url);
            btn.classList.add('copied');
            const originalHtml = btn.innerHTML;
            btn.innerHTML = icon('check', 18);
            showToast('URL copied to clipboard.', 'success', 2000);
            setTimeout(() => {
                btn.classList.remove('copied');
                btn.innerHTML = originalHtml;
            }, 1500);
        } catch (err) {
            // Fallback for older browsers
            const textarea = document.createElement('textarea');
            textarea.value = url;
            document.body.appendChild(textarea);
            textarea.select();
            document.execCommand('copy');
            document.body.removeChild(textarea);
            btn.classList.add('copied');
            showToast('URL copied to clipboard.', 'success', 2000);
            setTimeout(() => btn.classList.remove('copied'), 1500);
        }
    };

    // ── Collection Actions ─────────────────────────────────────

    window.deleteCollection = async function (name) {
        if (!await showConfirm(`Delete collection "${name}" and all its entries? This cannot be undone.`)) return;

        showLoading();
        try {
            const result = await store.deleteCollection(name);
            if (result?.success) {
                showToast(`Collection "${name}" deleted.`, 'success');
                router.navigate('#/collections');
            } else {
                showToast(result?.message || 'Failed to delete collection.', 'error');
            }
        } finally {
            hideLoading();
        }
    };

    window.showCollectionSettings = async function (name) {
        // Load collection data
        await store.loadCollection(name);
        const collection = store.get('currentCollection') || {};
        const config = collection.config || {};

        contentArea.insertAdjacentHTML('beforeend', `
            <div class="modal-overlay" id="collection-settings-modal">
                <div class="modal" style="max-width:500px;">
                    <div class="modal-header">
                        <h3>Collection Settings: ${escapeHtml(name)}</h3>
                        <button class="modal-close" onclick="closeCollectionSettings()">&times;</button>
                    </div>
                    <div class="modal-body">
                        <div class="form-field">
                            <label>Name</label>
                            <input type="text" id="settings-col-name" value="${escapeHtml(name)}" disabled style="background:var(--color-bg);opacity:0.7;">
                            <div class="help-text">Collection name cannot be changed.</div>
                        </div>
                        <div class="form-field">
                            <label>Title</label>
                            <input type="text" id="settings-col-title" value="${escapeHtml(config.name || name)}" placeholder="Collection title">
                        </div>
                        <div class="form-field">
                            <label>Template</label>
                            <input type="text" id="settings-col-template" value="${escapeHtml(config.template || '')}" placeholder="Frontend template name">
                            <div class="help-text">Template used to render collection listing pages.</div>
                        </div>
                        <div class="form-field">
                            <label>Entry Template</label>
                            <input type="text" id="settings-col-entry-template" value="${escapeHtml(config.entryTemplate || '')}" placeholder="Individual entry template">
                            <div class="help-text">Template used to render individual entry pages.</div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-outline" onclick="closeCollectionSettings()">Cancel</button>
                        <button class="btn btn-primary" onclick="saveCollectionSettings('${escapeHtml(name)}')">Save Settings</button>
                    </div>
                </div>
            </div>`);
    };

    window.closeCollectionSettings = function () {
        document.getElementById('collection-settings-modal')?.remove();
    };

    window.saveCollectionSettings = async function (name) {
        const titleEl = document.getElementById('settings-col-title');
        const templateEl = document.getElementById('settings-col-template');
        const entryTemplateEl = document.getElementById('settings-col-entry-template');

        const data = {
            title: titleEl ? titleEl.value.trim() : '',
            template: templateEl ? templateEl.value.trim() : '',
            entryTemplate: entryTemplateEl ? entryTemplateEl.value.trim() : '',
        };

        showLoading();
        try {
            const result = await store.updateCollection(name, data);
            closeCollectionSettings();
            if (result?.success) {
                showToast('Collection settings saved.', 'success');
                router.navigate('#/collections');
            } else {
                showToast(result?.message || 'Failed to save settings.', 'error');
            }
        } finally {
            hideLoading();
        }
    };

    // ── Image Lightbox ─────────────────────────────────────────

    window.openImageLightbox = function (url, filename, size, type, date) {
        contentArea.insertAdjacentHTML('beforeend', `
            <div class="modal-overlay" id="image-lightbox" onclick="if(event.target===this)closeLightbox()">
                <div class="lightbox">
                    <button class="lightbox-close" onclick="closeLightbox()">
                        ${icon('x', 18)}
                    </button>
                    <div class="lightbox-image-container">
                        <img src="${escapeHtml(url)}" alt="${escapeHtml(filename)}" id="lightbox-image">
                    </div>
                    <div class="lightbox-metadata">
                        <div class="lightbox-filename">${escapeHtml(filename)}</div>
                        <div class="lightbox-details">
                            ${size ? `<span>Size: ${escapeHtml(size)}</span>` : ''}
                            ${type ? `<span>Type: ${escapeHtml(type)}</span>` : ''}
                            ${date ? `<span>Date: ${escapeHtml(date)}</span>` : ''}
                        </div>
                        <div class="lightbox-actions">
                            <button class="btn btn-sm btn-outline" onclick="copyUrl('${escapeHtml(url)}', this)">
                                ${icon('copy', 14)}
                                Copy URL
                            </button>
                        </div>
                    </div>
                </div>
            </div>`);
    };

    window.closeLightbox = function () {
        document.getElementById('image-lightbox')?.remove();
    };

    // ── Collection Duplication ─────────────────────────────────

    window.duplicateCollection = async function (name) {
        const newName = prompt(`Enter a name for the duplicate of "${name}":`, `${name}-copy`);
        if (!newName || newName.trim() === '') return;
        const trimmed = newName.trim().toLowerCase().replace(/[^a-z0-9-]/g, '-');
        if (trimmed === name) {
            showToast('New name must be different from original.', 'error');
            return;
        }
        try {
            const result = await store.duplicateCollection(name, trimmed);
            if (result?.success) {
                showToast(`Collection "${trimmed}" created.`, 'success');
                router.navigate('#/collections');
            } else {
                showToast(result?.error || 'Failed to duplicate collection.', 'error');
            }
        } catch (err) {
            showToast('Failed to duplicate collection.', 'error');
        }
    };

    // ── Blueprint Presets ──────────────────────────────────────

    const BLUEPRINT_PRESETS = {
        'blog-post': {
            title: 'Blog Post',
            description: 'Standard blog article with metadata',
            fields: [
                { name: 'title', type: 'text', label: 'Title', required: true },
                { name: 'date', type: 'date', label: 'Date', required: true },
                { name: 'author', type: 'text', label: 'Author' },
                { name: 'excerpt', type: 'textarea', label: 'Excerpt' },
                { name: 'content', type: 'markdown', label: 'Content', required: true },
                { name: 'tags', type: 'tags', label: 'Tags' },
                { name: 'featured_image', type: 'image', label: 'Featured Image' },
            ]
        },
        'portfolio-item': {
            title: 'Portfolio Item',
            description: 'Project showcase with client info',
            fields: [
                { name: 'title', type: 'text', label: 'Title', required: true },
                { name: 'client', type: 'text', label: 'Client' },
                { name: 'description', type: 'textarea', label: 'Description', required: true },
                { name: 'images', type: 'image', label: 'Images' },
                { name: 'technologies', type: 'tags', label: 'Technologies' },
                { name: 'live_url', type: 'url', label: 'Live URL' },
            ]
        },
        'team-member': {
            title: 'Team Member',
            description: 'Staff profile with contact details',
            fields: [
                { name: 'name', type: 'text', label: 'Name', required: true },
                { name: 'role', type: 'text', label: 'Role' },
                { name: 'bio', type: 'textarea', label: 'Bio' },
                { name: 'photo', type: 'image', label: 'Photo' },
                { name: 'email', type: 'email', label: 'Email' },
                { name: 'social_links', type: 'url', label: 'Social Links' },
            ]
        },
        'product': {
            title: 'Product',
            description: 'E-commerce product listing',
            fields: [
                { name: 'name', type: 'text', label: 'Name', required: true },
                { name: 'price', type: 'number', label: 'Price' },
                { name: 'description', type: 'textarea', label: 'Description', required: true },
                { name: 'images', type: 'image', label: 'Images' },
                { name: 'categories', type: 'tags', label: 'Categories' },
                { name: 'sku', type: 'text', label: 'SKU' },
            ]
        },
        'event': {
            title: 'Event',
            description: 'Event with date, time and location',
            fields: [
                { name: 'title', type: 'text', label: 'Title', required: true },
                { name: 'date', type: 'date', label: 'Date', required: true },
                { name: 'time', type: 'time', label: 'Time' },
                { name: 'location', type: 'text', label: 'Location' },
                { name: 'description', type: 'textarea', label: 'Description', required: true },
                { name: 'image', type: 'image', label: 'Image' },
                { name: 'ticket_url', type: 'url', label: 'Ticket URL' },
            ]
        },
    };

    function openPresetModal() {
        const presets = Object.entries(BLUEPRINT_PRESETS);
        let cardsHtml = presets.map(([key, preset]) => `
            <div class="preset-card" onclick="loadPreset('${key}')">
                <h4>${escapeHtml(preset.title)}</h4>
                <p>${escapeHtml(preset.description)}</p>
                <span class="preset-field-count">${preset.fields.length} fields</span>
            </div>
        `).join('');

        document.body.insertAdjacentHTML('beforeend', `
            <div class="modal-overlay preset-modal" id="preset-modal">
                <div class="modal-content" style="max-width:600px;">
                    <div class="modal-header">
                        <h3>Load Blueprint Preset</h3>
                        <button class="modal-close" onclick="closePresetModal()">×</button>
                    </div>
                    <div class="preset-grid">
                        ${cardsHtml}
                    </div>
                </div>
            </div>
        `);
    }

    window.closePresetModal = function () {
        document.getElementById('preset-modal')?.remove();
    };

    window.loadPreset = async function (presetKey) {
        const preset = BLUEPRINT_PRESETS[presetKey];
        if (!preset) return;

        // check for duplicate field names
        const existingNames = blueprintState.fields.map(f => f.name);
        const duplicates = preset.fields.filter(f => existingNames.includes(f.name));

        if (duplicates.length > 0) {
            const dupNames = duplicates.map(d => d.name).join('", "');
            const proceed = await showConfirm(
                `The following fields already exist and will be skipped: "${dupNames}".\n\nContinue loading the preset?`
            );
            if (!proceed) return;
        }

        // merge fields, skipping duplicates
        const newFields = preset.fields.filter(f => !existingNames.includes(f.name));
        blueprintState.fields = [...blueprintState.fields, ...newFields];

        // update UI
        const fieldList = document.getElementById('blueprint-field-list');
        if (fieldList) {
            fieldList.innerHTML = renderFieldList();
            // re-attach drag and drop
            initDragAndDrop();
        }

        // switch to first new field
        if (newFields.length > 0) {
            const newIndex = blueprintState.fields.length - newFields.length;
            blueprintState.activeFieldIndex = newIndex;
            const main = document.getElementById('blueprint-editor-main');
            if (main) {
                main.innerHTML = renderFieldConfigPanel(blueprintState.fields[newIndex], newIndex);
            }
        }

        // update field count in sidebar
        const countEl = document.querySelector('.blueprint-editor-sidebar h4');
        if (countEl) countEl.textContent = `Fields (${blueprintState.fields.length})`;

        closePresetModal();
        showToast(`Loaded "${preset.title}" preset (${newFields.length} new fields).`, 'success');
    };

    // ── Entry Sort ─────────────────────────────────────────────

    window.sortEntries = function (collectionName, sortValue) {
        const entries = store.get('entries') || [];
        const [field, dir] = sortValue.split('-');
        const reverse = dir === 'desc' ? -1 : 1;

        const sorted = [...entries].sort((a, b) => {
            let valA, valB;

            switch (field) {
                case 'date':
                    valA = a.date || '';
                    valB = b.date || '';
                    break;
                case 'title':
                    valA = (a.title || a.slug || '').toLowerCase();
                    valB = (b.title || b.slug || '').toLowerCase();
                    break;
                case 'status':
                    valA = a.status || 'draft';
                    valB = b.status || 'draft';
                    break;
                default:
                    return 0;
            }

            if (valA < valB) return -1 * reverse;
            if (valA > valB) return 1 * reverse;
            return 0;
        });

        // Re-render table with sorted entries
        const tbody = document.getElementById('entries-tbody');
        if (tbody) {
            let html = '';
            if (sorted.length === 0) {
                html = '<tr><td colspan="4" class="text-center">No entries yet. Create your first entry!</td></tr>';
            } else {
                sorted.forEach(entry => {
                    const title = entry.title || entry.slug || 'Untitled';
                    const date = entry.date || '';
                    const status = entry.status || 'draft';
                    const entryId = entry.base_id || entry.slug || entry.id || '';
                    html += `
                        <tr>
                            <td>
                                <a href="#/collections/${escapeHtml(collectionName)}/entries/${escapeHtml(entryId)}" class="page-title-link">${escapeHtml(title)}</a>
                            </td>
                            <td>${escapeHtml(date)}</td>
                            <td><span class="entry-status ${escapeHtml(status)}">${escapeHtml(status)}</span></td>
                            <td>
                                <div class="page-actions">
                                    ${store.can('entry.edit') ? `<a href="#/collections/${escapeHtml(collectionName)}/entries/${escapeHtml(entryId)}" class="btn btn-sm btn-outline">Edit</a>` : ''}
                                    ${store.can('entry.delete') ? `<button class="btn btn-sm btn-danger" onclick="deleteEntry('${escapeHtml(collectionName)}','${escapeHtml(entryId)}')">Delete</button>` : ''}
                                </div>
                            </td>
                        </tr>`;
                });
            }
            tbody.innerHTML = html;
        }
    };

    // ── Keyboard Shortcuts ───────────────────────────────────

    const KEYBOARD_SHORTCUTS = [
        { keys: ['Ctrl', 'S'], action: 'Save entry / blueprint', handler: handleSaveShortcut },
        { keys: ['Escape'], action: 'Close modal / lightbox', handler: handleEscapeShortcut },
        { keys: ['Ctrl', 'Z'], action: 'Go back in history', handler: handleBackShortcut },
        { keys: ['?'], action: 'Show keyboard shortcuts', handler: window.openShortcutsModal },
    ];

    function handleSaveShortcut(e) {
        const saveBtn = document.getElementById('save-entry-btn') || document.getElementById('save-blueprint-btn');
        if (saveBtn) {
            e.preventDefault();
            saveBtn.click();
        }
    }

    function handleEscapeShortcut(e) {
        const modals = document.querySelectorAll('.modal-overlay, .lightbox');
        if (modals.length > 0) {
            e.preventDefault();
            modals[modals.length - 1].remove();
        }
        const bulkBar = document.querySelector('.bulk-action-bar');
        if (bulkBar && bulkBar.classList.contains('active')) {
            e.preventDefault();
            clearBulkSelection();
        }
    }

    function handleBackShortcut(e) {
        if (document.activeElement.tagName === 'INPUT' || document.activeElement.tagName === 'TEXTAREA' || document.activeElement.tagName === 'SELECT') return;
        e.preventDefault();
        window.history.back();
    }

    window.openShortcutsModal = function() {
        const gridHtml = KEYBOARD_SHORTCUTS.map(s => `
            <div class="shortcut-item">
                <span>${s.action}</span>
                <span class="shortcut-key">${s.keys.map(k => `<span class="kbd">${escapeHtml(k)}</span>`).join(' ')}</span>
            </div>
        `).join('');

        contentArea.insertAdjacentHTML('beforeend', `
            <div class="modal-overlay" id="shortcuts-modal">
                <div class="modal" style="max-width:500px;">
                    <div class="modal-header">
                        <h3>Keyboard Shortcuts</h3>
                        <button class="modal-close" onclick="closeModal()">&times;</button>
                    </div>
                    <div class="modal-body">
                        <div class="shortcuts-grid">${gridHtml}</div>
                    </div>
                </div>
            </div>`);
    };

    document.addEventListener('keydown', (e) => {
        // Ctrl+S
        if (e.ctrlKey && e.key === 's') {
            handleSaveShortcut(e);
        }
        // Escape
        else if (e.key === 'Escape') {
            handleEscapeShortcut(e);
        }
        // Ctrl+Z (only when not in input)
        else if (e.ctrlKey && e.key === 'z' && document.activeElement.tagName !== 'INPUT' && document.activeElement.tagName !== 'TEXTAREA') {
            handleBackShortcut(e);
        }
        // ? for shortcuts (only when not in input)
        else if (e.key === '?' && document.activeElement.tagName !== 'INPUT' && document.activeElement.tagName !== 'TEXTAREA') {
            e.preventDefault();
            window.openShortcutsModal();
        }
    });

    // ── Locale Switcher ────────────────────────────────────────

    async function initLocaleSwitcher() {
        const switcher = document.getElementById('locale-switcher');
        if (!switcher) return;

        // Load locale configuration
        const data = await store.loadLocales();
        if (!data || !data.locales || data.locales.length <= 1) {
            // Hide switcher if only one locale or no config
            switcher.style.display = 'none';
            return;
        }

        switcher.style.display = 'inline-block';
        renderLocaleDropdown();

        // Button click handler
        const btn = switcher.querySelector('.locale-switcher-btn');
        if (btn) {
            btn.addEventListener('click', (e) => {
                e.stopPropagation();
                const dropdown = switcher.querySelector('.locale-switcher-dropdown');
                const isOpen = dropdown.style.display !== 'none';
                dropdown.style.display = isOpen ? 'none' : 'block';
                btn.setAttribute('aria-expanded', String(!isOpen));
            });
        }

        // Close dropdown on outside click
        document.addEventListener('click', (e) => {
            if (!switcher.contains(e.target)) {
                const dropdown = switcher.querySelector('.locale-switcher-dropdown');
                if (dropdown) dropdown.style.display = 'none';
                btn.setAttribute('aria-expanded', 'false');
            }
        });
    }

    function renderLocaleDropdown() {
        const switcher = document.getElementById('locale-switcher');
        if (!switcher) return;

        const locales = store.get('availableLocales');
        const currentLocale = store.get('currentLocale');
        const dropdown = switcher.querySelector('.locale-switcher-dropdown');
        const codeEl = switcher.querySelector('.locale-switcher-code');

        // Update button code
        if (codeEl) {
            codeEl.textContent = currentLocale ? currentLocale.toUpperCase() : 'EN';
        }

        // Build dropdown
        dropdown.innerHTML = '';
        locales.forEach(locale => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.setAttribute('role', 'option');
            btn.setAttribute('aria-selected', locale.code === currentLocale ? 'true' : 'false');

            const dot = document.createElement('span');
            dot.className = 'locale-dot';

            const label = document.createElement('span');
            label.textContent = locale.name || locale.code.toUpperCase();

            btn.appendChild(dot);
            btn.appendChild(label);

            btn.addEventListener('click', async (e) => {
                e.preventDefault();
                e.stopPropagation();
                const newLocale = locale.code;
                // Close dropdown immediately for visual feedback
                dropdown.style.display = 'none';
                switcher.querySelector('.locale-switcher-btn').setAttribute('aria-expanded', 'false');
                // Set locale (async - loads translations and refreshes data)
                try {
                    await store.setLocale(newLocale);
                } catch (err) {
                    console.error('Failed to set locale:', err);
                }
                // Update button text after refresh to prevent race condition
                const newCodeEl = document.querySelector('.locale-switcher-code');
                if (newCodeEl) {
                    newCodeEl.textContent = newLocale.toUpperCase();
                }
            });

            dropdown.appendChild(btn);
        });
    }

    // Subscribe to locale changes to re-render the dropdown
    let _localeSubscribing = false;
    store.subscribe(() => {
        if (_localeSubscribing) return;
        _localeSubscribing = true;
        requestAnimationFrame(() => {
            renderLocaleDropdown();
            _localeSubscribing = false;
        });
    });

    // ── Init ─────────────────────────────────────────────────

    async function init() {
        // Auth state is injected by panel/index.php before this script loads
        const isLoggedIn = window.cms_is_logged_in === true;
        const username   = window.cms_username || '';

        // Load locales and translations first (required for both login and app)
        await store.loadLocales();
        await store.loadTranslations(store.get('currentLocale'));

        if (isLoggedIn && username) {
            showApp(username);
            initGlobalSearch();
            initLocaleSwitcher();
            const hash = window.location.hash;
            if (!hash || hash === '#' || hash === '#/') {
                router.navigate('#/dashboard');
            }
            router.start();
        } else {
            showLogin();
            router.start();
        }
    }

    // ── Confirmation Dialog ─────────────────────────────────────

    /**
     * Show a styled confirmation dialog (replaces native confirm()).
     * Returns a Promise<boolean>.
     */
    window.showConfirm = function (message, title = 'Are you sure?') {
        return new Promise((resolve) => {
            const dialog = document.getElementById('confirm-dialog');
            const titleEl = document.getElementById('confirm-title');
            const msgEl = document.getElementById('confirm-message');
            const okBtn = document.getElementById('confirm-ok');
            const cancelBtn = document.getElementById('confirm-cancel');
            if (!dialog) { resolve(false); return; }

            const triggerEl = document.activeElement;

            titleEl.textContent = title;
            msgEl.textContent = message;
            dialog.style.display = 'flex';
            cancelBtn.focus();

            const cleanup = () => {
                dialog.style.display = 'none';
                okBtn.removeEventListener('click', onOk);
                cancelBtn.removeEventListener('click', onCancel);
                triggerEl?.focus();
            };

            const onOk = () => { cleanup(); resolve(true); };
            const onCancel = () => { cleanup(); resolve(false); };

            okBtn.addEventListener('click', onOk);
            cancelBtn.addEventListener('click', onCancel);

            // Close on overlay click
            dialog.addEventListener('click', (e) => {
                if (e.target === dialog) onCancel();
            }, { once: true });
        });
    };

    // ── Global Search ──────────────────────────────────────────

    let searchTimeout = null;
    let searchResultIndex = -1;

    function initGlobalSearch() {
        const searchInput = document.getElementById('global-search');
        const searchResults = document.getElementById('search-results');
        if (!searchInput || !searchResults) return;

        // Ctrl+K shortcut to focus search
        document.addEventListener('keydown', (e) => {
            if ((e.ctrlKey || e.metaKey) && e.key === 'k') {
                e.preventDefault();
                searchInput.focus();
                searchInput.select();
            }
            if (e.key === 'Escape' && document.activeElement === searchInput) {
                searchInput.blur();
                searchResults.style.display = 'none';
            }
            // Navigate results with arrow keys
            if (document.activeElement === searchInput) {
                const items = searchResults.querySelectorAll('.search-result-item');
                if (e.key === 'ArrowDown') {
                    e.preventDefault();
                    searchResultIndex = Math.min(searchResultIndex + 1, items.length - 1);
                    items.forEach((item, i) => item.classList.toggle('active', i === searchResultIndex));
                } else if (e.key === 'ArrowUp') {
                    e.preventDefault();
                    searchResultIndex = Math.max(searchResultIndex - 1, -1);
                    items.forEach((item, i) => item.classList.toggle('active', i === searchResultIndex));
                } else if (e.key === 'Enter' && searchResultIndex >= 0) {
                    e.preventDefault();
                    items[searchResultIndex]?.click();
                }
            }
        });

        searchInput.addEventListener('input', () => {
            const query = searchInput.value.trim();
            searchResultIndex = -1;

            clearTimeout(searchTimeout);
            if (query.length < 2) {
                searchResults.style.display = 'none';
                return;
            }

            // Debounce search
            searchTimeout = setTimeout(async () => {
                try {
                    const res = await api.search(query);
                    if (res.success && res.data?.results) {
                        renderSearchResults(res.data.results, searchResults);
                        searchResults.style.display = 'block';
                    } else {
                        searchResults.style.display = 'none';
                    }
                } catch (err) {
                    searchResults.style.display = 'none';
                }
            }, 300);
        });

        searchInput.addEventListener('blur', () => {
            // Delay hiding to allow click on results
            setTimeout(() => {
                searchResults.style.display = 'none';
                searchResultIndex = -1;
            }, 150);
        });
    }

    function renderSearchResults(results, container) {
        if (!results || results.length === 0) {
            container.innerHTML = '<div class="search-empty">No results found.</div>';
            return;
        }

        container.innerHTML = results.map(r => `
            <div class="search-result-item" data-collection="${escapeHtml(r.collection)}" data-slug="${escapeHtml(r.slug)}">
                <div class="search-result-title">${escapeHtml(r.title || r.slug)}</div>
                <div class="search-result-meta">
                    <span>${escapeHtml(r.collectionName || r.collection)}</span>
                    ${r.date ? `<span>${escapeHtml(r.date)}</span>` : ''}
                </div>
            </div>
        `).join('');

        // Add click handlers
        container.querySelectorAll('.search-result-item').forEach(item => {
            item.addEventListener('click', () => {
                const collection = item.dataset.collection;
                const slug = item.dataset.slug;
                // Navigate to the entry edit view
                router.navigate(`#/collections/${collection}/entries/${slug}`);
                document.getElementById('global-search').value = '';
                container.style.display = 'none';
            });
        });
    }

    // ── Mobile Sidebar Toggle ────────────────────────────────

    window.toggleSidebar = function () {
        const sidebar = document.querySelector('.sidebar');
        const overlay = document.getElementById('sidebar-overlay');
        if (!sidebar) return;

        const isOpen = sidebar.classList.toggle('open');
        if (overlay) {
            overlay.style.display = isOpen ? 'block' : 'none';
        }
        // Trap focus / prevent body scroll when open on mobile
        document.body.style.overflow = isOpen ? 'hidden' : '';
    };

    function closeSidebar() {
        const sidebar = document.querySelector('.sidebar');
        const overlay = document.getElementById('sidebar-overlay');
        if (sidebar && sidebar.classList.contains('open')) {
            sidebar.classList.remove('open');
            if (overlay) overlay.style.display = 'none';
            document.body.style.overflow = '';
        }
    }

    // Close sidebar on route change (mobile/tablet)
    window.addEventListener('hashchange', () => {
        // Small delay so the route handler runs first
        setTimeout(closeSidebar, 50);
    });

    // Close sidebar when overlay is clicked
    document.addEventListener('DOMContentLoaded', () => {
        const overlay = document.getElementById('sidebar-overlay');
        if (overlay) {
            overlay.addEventListener('click', closeSidebar);
        }
    });

    // =====================
    // Plugin Action Functions (global)
    // =====================
    window.activatePlugin = async function(slug) {
        try {
            showLoading();
            await api.post(api.path('api/plugins/activate'), { slug });
            showToast(`Plugin "${slug}" activated`, 'success');
            location.hash = '#/plugins';
        } catch (err) {
            showToast(err.message || 'Failed to activate plugin', 'error');
        } finally {
            hideLoading();
        }
    };

    window.deactivatePlugin = async function(slug) {
        try {
            showLoading();
            await api.post(api.path('api/plugins/deactivate'), { slug });
            showToast(`Plugin "${slug}" deactivated`, 'success');
            location.hash = '#/plugins';
        } catch (err) {
            showToast(err.message || 'Failed to deactivate plugin', 'error');
        } finally {
            hideLoading();
        }
    };

    window.deletePlugin = async function(slug, name) {
        if (!await showConfirm(`Are you sure you want to delete "${name}"? This will remove all plugin files.`)) return;
        try {
            showLoading();
            await api.post(api.path('api/plugins/delete'), { slug });
            showToast(`Plugin "${name}" deleted`, 'success');
            location.hash = '#/plugins';
        } catch (err) {
            showToast(err.message || 'Failed to delete plugin', 'error');
        } finally {
            hideLoading();
        }
    };

    // =====================
    // Update Action Functions (global)
    // =====================
    window.checkForUpdates = async function() {
        const statusEl = document.getElementById('update-status');
        if (!statusEl) return;
        statusEl.innerHTML = '<div class="alert alert-info">Checking for updates...</div>';
        try {
            const res = await api.post(api.path('api/update/check'));
            const data = await res.json();
            if (data.update_available) {
                statusEl.innerHTML = `
                    <div class="alert alert-success">
                        <strong>Update available!</strong> Version ${escapeHtml(data.latest_version)} is available.
                        <br><small>Current: ${escapeHtml(data.current_version)}</small>
                        <br><br>
                        <button class="btn btn-primary" onclick="downloadUpdate('${escapeHtml(data.latest_version)}')">Download Update</button>
                    </div>
                `;
            } else {
                statusEl.innerHTML = '<div class="alert alert-success"><strong>Up to date!</strong> You are running the latest version.</div>';
            }
        } catch (err) {
            statusEl.innerHTML = `<div class="alert alert-error">Failed to check for updates: ${escapeHtml(err.message)}</div>`;
        }
    };

    window.downloadUpdate = async function(version) {
        const statusEl = document.getElementById('update-status');
        if (!statusEl) return;
        statusEl.innerHTML = '<div class="alert alert-info">Downloading update...</div>';
        try {
            const res = await api.postJson(api.path('api/update/download'), { version });
            const data = await res.json();
            if (!data.success) throw new Error(data.message);
            statusEl.innerHTML = `
                <div class="alert alert-info">
                    Update downloaded. Ready to apply.
                    <br><br>
                    <button class="btn btn-primary" onclick="applyUpdate('${escapeHtml(version)}')">Apply Update</button>
                </div>
            `;
        } catch (err) {
            statusEl.innerHTML = `<div class="alert alert-error">Failed to download update: ${escapeHtml(err.message)}</div>`;
        }
    };

    window.applyUpdate = async function(version) {
        if (!await showConfirm(`Apply update v${version}? A backup will be created automatically.`)) return;
        const statusEl = document.getElementById('update-status');
        if (!statusEl) return;
        statusEl.innerHTML = '<div class="alert alert-info">Applying update...</div>';
        try {
            const res = await api.postJson(api.path('api/update/apply'), { version });
            const data = await res.json();
            if (!data.success) throw new Error(data.message);
            statusEl.innerHTML = `
                <div class="alert alert-success">
                    <strong>Update applied successfully!</strong> Version ${escapeHtml(version)} is now installed.
                    <br><br>
                    <button class="btn btn-primary" onclick="location.hash='#/updates'">Refresh Page</button>
                </div>
            `;
        } catch (err) {
            statusEl.innerHTML = `<div class="alert alert-error">Failed to apply update: ${escapeHtml(err.message)}</div>`;
        }
    };

    // =====================
    // Plugins Page
    // =====================
    router.register('#/plugins', async () => {
        setActiveNav('plugins');
        pageTitle.textContent = 'Plugins';
        setBreadcrumbs([]);
        showLoading();

        try {
            const res = await api.get(api.path('api/plugins'));
            const data = await res.json();

            const plugins = data.plugins || [];
            const cmsVersion = data.cms_version || cms_version();

            let html = `
                <div class="page-list-header">
                    <h3>Plugins (${plugins.length})</h3>
                    <span class="text-muted">CMS version ${cmsVersion}</span>
                </div>
            `;

            if (plugins.length === 0) {
                html += `
                    <div class="empty-state">
                        ${icon('layers', 48)}
                        <h4>No plugins installed</h4>
                        <p>Place plugins in the <code>plugins/</code> directory to see them here.</p>
                    </div>
                `;
            } else {
                plugins.forEach(p => {
                    const isActive = p.active;
                    const isCompatible = p.compatible !== false;
                    html += `
                        <div class="plugin-card ${isActive ? 'plugin-active' : ''}">
                            <div class="plugin-header">
                                <div class="plugin-info">
                                    <h4 class="plugin-name">${escapeHtml(p.name)}</h4>
                                    <span class="plugin-version">v${escapeHtml(p.version || '1.0.0')}</span>
                                    ${isActive ? '<span class="badge badge-success">Active</span>' : '<span class="badge badge-muted">Inactive</span>'}
                                    ${!isCompatible ? '<span class="badge badge-warning">Incompatible</span>' : ''}
                                </div>
                                <div class="plugin-actions">
                                    ${isActive ? `
                                        <button class="btn btn-sm btn-outline" onclick="deactivatePlugin('${escapeHtml(p.slug)}')">Deactivate</button>
                                    ` : `
                                        <button class="btn btn-sm btn-primary" onclick="activatePlugin('${escapeHtml(p.slug)}')" ${!isCompatible ? 'disabled' : ''}>Activate</button>
                                    `}
                                    <button class="btn btn-sm btn-danger" onclick="deletePlugin('${escapeHtml(p.slug)}', '${escapeHtml(p.name)}')">Delete</button>
                                </div>
                            </div>
                            ${p.description ? `<p class="plugin-description">${escapeHtml(p.description)}</p>` : ''}
                            ${p.author ? `<div class="plugin-meta">By ${escapeHtml(p.author)}${p.min_cms_version ? ' • Requires CMS v' + escapeHtml(p.min_cms_version) : ''}</div>` : ''}
                        </div>
                    `;
                });
            }

            contentArea.innerHTML = html;
        } catch (err) {
            contentArea.innerHTML = `<div class="alert alert-error">Failed to load plugins: ${escapeHtml(err.message)}</div>`;
        } finally {
            hideLoading();
        }
    });

    // =====================
    // Updates Page
    // =====================
    router.register('#/updates', async () => {
        setActiveNav('updates');
        pageTitle.textContent = 'Updates';
        setBreadcrumbs([]);
        showLoading();

        try {
            const [infoRes, logRes] = await Promise.all([
                api.get(api.path('api/update/info')),
                api.get(api.path('api/update/log'))
            ]);
            const info = await infoRes.json();
            const log = await logRes.json();

            const updateLog = log.log || [];
            const backups = log.backups || [];

            let html = `
                <div class="update-section">
                    <div class="update-header">
                        <div>
                            <h3>CMS Version</h3>
                            <p class="text-muted">Current installation information</p>
                        </div>
                    </div>
                    <div class="version-info">
                        <div class="version-item">
                            <span class="version-label">CMS Version</span>
                            <span class="version-value">${escapeHtml(info.version || 'unknown')}</span>
                        </div>
                        <div class="version-item">
                            <span class="version-label">PHP Version</span>
                            <span class="version-value">${escapeHtml(info.php_version || 'unknown')}</span>
                        </div>
                    </div>
                </div>

                <div class="update-section">
                    <div class="update-header">
                        <div>
                            <h3>Check for Updates</h3>
                            <p class="text-muted">Look for new CMS versions</p>
                        </div>
                        <button class="btn btn-primary" onclick="checkForUpdates()">Check for Updates</button>
                    </div>
                    <div id="update-status"></div>
                </div>
            `;

            if (updateLog.length > 0) {
                html += `
                    <div class="update-section">
                        <h3>Update History</h3>
                        <div class="update-log">
                `;
                updateLog.slice().reverse().forEach(entry => {
                    const statusClass = entry.status === 'success' ? 'badge-success' : 'badge-danger';
                    html += `
                        <div class="log-entry">
                            <span class="log-date">${escapeHtml(entry.date || '')}</span>
                            <span class="log-version">v${escapeHtml(entry.version || '?')}</span>
                            <span class="badge ${statusClass}">${escapeHtml(entry.status || 'unknown')}</span>
                            ${entry.message ? `<span class="log-message">${escapeHtml(entry.message)}</span>` : ''}
                        </div>
                    `;
                });
                html += `</div></div>`;
            }

            if (backups.length > 0) {
                html += `
                    <div class="update-section">
                        <h3>Backups</h3>
                        <div class="backup-list">
                `;
                backups.forEach(backup => {
                    html += `
                        <div class="backup-item">
                            <span class="backup-name">${escapeHtml(backup.name || '')}</span>
                            <span class="backup-date">${escapeHtml(backup.date || '')}</span>
                        </div>
                    `;
                });
                html += `</div></div>`;
            }

            contentArea.innerHTML = html;
        } catch (err) {
            contentArea.innerHTML = `<div class="alert alert-error">Failed to load update info: ${escapeHtml(err.message)}</div>`;
        } finally {
            hideLoading();
        }
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

})();
