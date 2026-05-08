/**
 * CFC Customer Portal — portal.js  (Step 2 — full advanced dashboard)
 *
 * CFCP object (from wp_localize_script):
 *   CFCP.restUrl  — e.g. https://feedl.nl/wp-json/cfc/v1
 *   CFCP.nonce    — WP REST nonce
 *   CFCP.userId   — current WP user ID
 */
(function ($) {
    'use strict';

    // ── State ─────────────────────────────────────────────────────────────────
    let allProjects    = [];
    let activeProject  = null;   // full project object when feedback panel open
    let allFeedback    = [];     // raw feedback for active project
    let activeFeedback = null;   // item selected in detail pane
    let feedbackFilters = { status: '', priority: '', search: '' };

    // ── Init ──────────────────────────────────────────────────────────────────
    $(function () {
        expandElementorContainers();
        initNav();
        initModal();
        initMobileMenu();
        loadProjects();
    });

    // ── Escape Elementor container width limits ───────────────────────────────
    // Elementor wraps the shortcode in nested containers that cap the width.
    // We walk up the DOM from our wrapper and force each ancestor to 100% width.
    function expandElementorContainers() {
        var $wrap = $('#cfcp-app, .cfcp-app-wrap');
        if (!$wrap.length) return;

        $wrap.parents().each(function () {
            var el = $(this);
            var tag = this.tagName.toLowerCase();

            // Stop at body/html
            if (tag === 'body' || tag === 'html') return false;

            // Only touch Elementor containers and the shortcode widget
            var cls = el.attr('class') || '';
            if (
                cls.indexOf('e-con') !== -1 ||
                cls.indexOf('e-con-inner') !== -1 ||
                cls.indexOf('e-con-box') !== -1 ||
                cls.indexOf('elementor-element') !== -1 ||
                cls.indexOf('elementor-shortcode') !== -1 ||
                cls.indexOf('elementor-widget') !== -1 ||
                cls.indexOf('elementor-section') !== -1 ||
                cls.indexOf('elementor-container') !== -1
            ) {
                el.css({
                    'width':         '100%',
                    'max-width':     'none',
                    'padding-left':  '0',
                    'padding-right': '0',
                    'padding':       '0',
                });
            }
        });
    }

    // ── API helpers ───────────────────────────────────────────────────────────
    function api(method, endpoint, data) {
        return $.ajax({
            url: CFCP.restUrl + endpoint,
            method: method,
            contentType: 'application/json',
            data: data ? JSON.stringify(data) : undefined,
            beforeSend: function (xhr) {
                xhr.setRequestHeader('X-WP-Nonce', CFCP.nonce);
            }
        });

        // Also widen common WP theme content wrappers that may constrain width
        var themeWrappers = [
            '.site-content', '.entry-content', '.wp-block-post-content',
            '.elementor-section-wrap', 'article.page', '.page-content',
            '.content-area', '#content', '#page', 'main.site-main',
        ];
        themeWrappers.forEach(function(sel) {
            var $el = $(sel);
            if ($el.length && $el.find('.cfcp-app-wrap').length) {
                $el.css({ 'max-width': 'none', 'width': '100%', 'padding': '0' });
            }
        });
    }

    // ── Sidebar navigation ────────────────────────────────────────────────────
    function initNav() {
        $(document).on('click', '.cfcp-nav__item', function (e) {
            e.preventDefault();
            const view = $(this).data('view');
            switchView(view);
        });
    }

    function switchView(view) {
        $('.cfcp-nav__item').removeClass('cfcp-nav__item--active');
        $(`.cfcp-nav__item[data-view="${view}"]`).addClass('cfcp-nav__item--active');
        $('.cfcp-view').removeClass('cfcp-view--active');
        $(`#view-${view}`).addClass('cfcp-view--active');

        const titles = { projects: 'Projects', orders: 'Orders', account: 'Account' };
        $('#cfcp-page-title').text(titles[view] || '');

        // Close sidebar on mobile
        $('#cfcp-sidebar').removeClass('cfcp-sidebar--open');
    }

    // ── Mobile menu ───────────────────────────────────────────────────────────
    function initMobileMenu() {
        $('#cfcp-menu-toggle').on('click', function () {
            $('#cfcp-sidebar').toggleClass('cfcp-sidebar--open');
        });
        // Close sidebar when clicking outside
        $(document).on('click', function (e) {
            if ( !$(e.target).closest('#cfcp-sidebar, #cfcp-menu-toggle').length ) {
                $('#cfcp-sidebar').removeClass('cfcp-sidebar--open');
            }
        });
    }

    // ── Load & render projects ────────────────────────────────────────────────
    function loadProjects() {
        $('#cfcp-loading').show();
        $('#cfcp-projects-grid, #cfcp-empty').hide();

        api('GET', '/projects').done(function (res) {
            allProjects = Array.isArray(res) ? res : (res.data || []);
            renderProjects();
        }).fail(function (xhr) {
            $('#cfcp-loading').hide();
            showError('#cfcp-projects-section', xhr.responseJSON?.message || 'Could not load projects.');
        }).always(function () {
            $('#cfcp-loading').hide();
        });
    }

    function renderProjects() {
        const $grid = $('#cfcp-projects-grid');
        $grid.empty();

        if (!allProjects.length) {
            $('#cfcp-empty').show();
            $grid.hide();
            return;
        }

        allProjects.forEach(function (p) {
            const color    = esc(p.color || '#6366f1');
            const stats    = p.stats || {};
            const total    = stats.total    || 0;
            const open     = stats.open     || 0;
            const resolved = stats.resolved || 0;

            const card = `
            <div class="cfcp-card" data-id="${esc(String(p.id))}">
                <div class="cfcp-card__color-bar" style="background:${color}"></div>
                <div class="cfcp-card__head">
                    <h3 class="cfcp-card__name">${esc(p.name)}</h3>
                    ${p.site_url ? `<a class="cfcp-card__url" href="${esc(p.site_url)}" target="_blank" rel="noopener">${esc(p.site_url)}</a>` : ''}
                </div>
                <div class="cfcp-card__stats">
                    <div class="cfcp-stat"><span class="cfcp-stat__num">${total}</span><span class="cfcp-stat__label">Total</span></div>
                    <div class="cfcp-stat"><span class="cfcp-stat__num">${open}</span><span class="cfcp-stat__label">Open</span></div>
                    <div class="cfcp-stat"><span class="cfcp-stat__num">${resolved}</span><span class="cfcp-stat__label">Resolved</span></div>
                </div>
                <div class="cfcp-card__actions">
                    <button class="cfcp-btn cfcp-btn--primary cfcp-btn--sm cfcp-view-feedback-btn" data-id="${esc(String(p.id))}">View Feedback</button>
                    <button class="cfcp-btn cfcp-btn--ghost cfcp-btn--sm cfcp-setup-btn" data-id="${esc(String(p.id))}" title="Setup / Token">⚙</button>
                </div>
            </div>`;

            $grid.append(card);
        });

        $grid.show();
        $('#cfcp-empty').hide();

        // Bind card buttons
        $grid.find('.cfcp-view-feedback-btn').on('click', function () {
            openFeedbackPanel($(this).data('id'));
        });
        $grid.find('.cfcp-setup-btn').on('click', function () {
            openSetupPanel($(this).data('id'));
        });
    }

    // ── Feedback panel ────────────────────────────────────────────────────────
    function openFeedbackPanel(projectId) {
        activeProject  = allProjects.find(p => String(p.id) === String(projectId));
        activeFeedback = null;
        if (!activeProject) return;

        feedbackFilters = { status: '', priority: '', search: '' };

        // Show panel, hide grid
        $('#cfcp-projects-section').hide();
        $('#cfcp-setup-panel').hide();
        $('#cfcp-feedback-panel').show();
        $('#cfcp-panel-project-name').text(activeProject.name);

        // Reset filters UI
        $('.cfcp-filter-tab').removeClass('cfcp-filter-tab--active');
        $('.cfcp-filter-tab[data-status=""]').addClass('cfcp-filter-tab--active');
        $('#cfcp-priority-filter').val('');
        $('#cfcp-search-input').val('');

        // Reset detail pane
        showDetailPlaceholder();

        loadFeedback();
    }

    function loadFeedback() {
        $('#cfcp-feedback-loading').show();
        $('#cfcp-feedback-list').find('.cfcp-feedback-item').remove();

        const params = { per_page: 100, project_id: activeProject.id };
        if (feedbackFilters.status)   params.status   = feedbackFilters.status;
        if (feedbackFilters.priority) params.priority  = feedbackFilters.priority;

        const qs = $.param(params);
        api('GET', `/feedback?${qs}`).done(function (res) {
            allFeedback = Array.isArray(res) ? res : (res.data || res.feedback || []);

            // Client-side search filter
            const filtered = filterFeedback(allFeedback);
            renderFeedbackList(filtered);
        }).fail(function (xhr) {
            $('#cfcp-feedback-loading').hide();
            $('#cfcp-feedback-list').append(`<div class="cfcp-notice cfcp-notice--error" style="margin:16px">${esc(xhr.responseJSON?.message || 'Could not load feedback.')}</div>`);
        }).always(function () {
            $('#cfcp-feedback-loading').hide();
        });
    }

    function filterFeedback(items) {
        const q = feedbackFilters.search.toLowerCase();
        if (!q) return items;
        return items.filter(function (f) {
            return (f.description || '').toLowerCase().includes(q)
                || (f.page_url   || '').toLowerCase().includes(q)
                || (f.reporter_name || '').toLowerCase().includes(q);
        });
    }

    function renderFeedbackList(items) {
        const $list = $('#cfcp-feedback-list');
        $list.find('.cfcp-feedback-item, .cfcp-feedback-empty').remove();

        if (!items.length) {
            $list.append('<div class="cfcp-feedback-empty">No feedback matches your filters.</div>');
            return;
        }

        items.forEach(function (f) {
            const statusClass = 'cfcp-status-dot--' + (f.status || 'open');
            const priorityLabel = f.priority ? priorityBadge(f.priority) : '';
            const date = f.created_at ? formatDate(f.created_at) : '';
            // title is the short summary; description is the full text; page_title is the page name
            const title = f.title || f.description || f.page_title || '(No title)';
            const desc  = title.length > 90 ? title.substring(0, 90) + '…' : title;
            const page  = f.page_url ? `<span class="cfcp-feedback-item__page">${esc(shortUrl(f.page_url))}</span>` : (f.page_title ? `<span class="cfcp-feedback-item__page">${esc(f.page_title)}</span>` : '');

            const item = `
            <div class="cfcp-feedback-item" data-id="${esc(String(f.id))}">
                <div class="cfcp-feedback-item__top">
                    <span class="cfcp-status-dot ${statusClass}"></span>
                    <span class="cfcp-feedback-item__desc">${esc(desc)}</span>
                </div>
                <div class="cfcp-feedback-item__meta">
                    ${priorityLabel}
                    ${page}
                    <span class="cfcp-feedback-item__date">${date}</span>
                </div>
            </div>`;

            $list.append(item);
        });

        $list.find('.cfcp-feedback-item').on('click', function () {
            $list.find('.cfcp-feedback-item').removeClass('cfcp-feedback-item--active');
            $(this).addClass('cfcp-feedback-item--active');
            const id = $(this).data('id');
            const item = allFeedback.find(f => String(f.id) === String(id));
            if (item) renderFeedbackDetail(item);
        });
    }

    function renderFeedbackDetail(f) {
        activeFeedback = f;
        const $detail = $('#cfcp-feedback-detail');

        const screenshot = f.screenshot_url
            ? `<div class="cfcp-detail-screenshot">
                  <img src="${esc(f.screenshot_url)}" alt="Screenshot" loading="lazy">
               </div>`
            : '';

        const statusOptions = ['open','in_progress','review','resolved']
            .map(s => `<option value="${s}" ${f.status === s ? 'selected' : ''}>${statusLabel(s)}</option>`)
            .join('');

        const priorityOptions = ['','low','medium','high','critical']
            .map(p => `<option value="${p}" ${(f.priority||'') === p ? 'selected' : ''}>${p ? ucfirst(p) : 'No priority'}</option>`)
            .join('');

        $detail.html(`
        <div class="cfcp-detail-inner">
            <div class="cfcp-detail-header">
                <h4 class="cfcp-detail-title">#${esc(String(f.id))} — Feedback</h4>
                <span class="cfcp-detail-date">${formatDate(f.created_at)}</span>
            </div>

            ${screenshot}

            ${f.title ? `
            <div class="cfcp-detail-section">
                <div class="cfcp-detail-label">Title</div>
                <div class="cfcp-detail-value" style="font-weight:600">${esc(f.title)}</div>
            </div>` : ''}

            <div class="cfcp-detail-section">
                <div class="cfcp-detail-label">Description</div>
                <div class="cfcp-detail-value">${esc(f.description || f.title || '(None)')}</div>
            </div>

            ${f.page_title ? `
            <div class="cfcp-detail-section">
                <div class="cfcp-detail-label">Page</div>
                <div class="cfcp-detail-value">${esc(f.page_title)}</div>
            </div>` : ''}

            <div class="cfcp-detail-row">
                <div class="cfcp-detail-section">
                    <div class="cfcp-detail-label">Status</div>
                    <select class="cfcp-select cfcp-select--sm" id="cfcp-detail-status">
                        ${statusOptions}
                    </select>
                </div>
                <div class="cfcp-detail-section">
                    <div class="cfcp-detail-label">Priority</div>
                    <select class="cfcp-select cfcp-select--sm" id="cfcp-detail-priority">
                        ${priorityOptions}
                    </select>
                </div>
            </div>

            <div class="cfcp-detail-section">
                <div class="cfcp-detail-label">Page URL</div>
                <div class="cfcp-detail-value">
                    ${f.page_url ? `<a href="${esc(f.page_url)}" target="_blank" rel="noopener">${esc(f.page_url)}</a>` : '—'}
                </div>
            </div>

            ${f.reporter_name || f.reporter_email ? `
            <div class="cfcp-detail-section">
                <div class="cfcp-detail-label">Reporter</div>
                <div class="cfcp-detail-value">${esc(f.reporter_name || '')} ${f.reporter_email ? `&lt;${esc(f.reporter_email)}&gt;` : ''}</div>
            </div>` : ''}

            ${f.browser_info ? `
            <div class="cfcp-detail-section">
                <div class="cfcp-detail-label">Browser</div>
                <div class="cfcp-detail-value cfcp-detail-value--small">${esc(f.browser_info)}</div>
            </div>` : ''}

            <div class="cfcp-detail-actions">
                <button class="cfcp-btn cfcp-btn--primary cfcp-btn--sm" id="cfcp-save-feedback-btn">Save changes</button>
                <span id="cfcp-save-result" style="font-size:13px;margin-left:10px"></span>
            </div>
        </div>`);

        // Save handler
        $('#cfcp-save-feedback-btn').on('click', function () {
            saveFeedback(f.id);
        });
    }

    function showDetailPlaceholder() {
        $('#cfcp-feedback-detail').html(`
        <div class="cfcp-feedback-detail__placeholder">
            <svg width="40" height="40" fill="none" stroke="#cbd5e1" stroke-width="1.5" viewBox="0 0 24 24">
                <path d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 0 1-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/>
            </svg>
            <p>Select an item to view details</p>
        </div>`);
    }

    function saveFeedback(feedbackId) {
        const status   = $('#cfcp-detail-status').val();
        const priority = $('#cfcp-detail-priority').val();
        const $result  = $('#cfcp-save-result');

        $result.text('Saving…').css('color','#94a3b8');

        api('PUT', `/feedback/${feedbackId}`, { status, priority })
            .done(function () {
                $result.text('✓ Saved').css('color','#16a34a');
                // Update local state
                const idx = allFeedback.findIndex(f => String(f.id) === String(feedbackId));
                if (idx !== -1) { allFeedback[idx].status = status; allFeedback[idx].priority = priority; }
                renderFeedbackList(filterFeedback(allFeedback));
                setTimeout(() => $result.text(''), 2500);
            })
            .fail(function (xhr) {
                $result.text(xhr.responseJSON?.message || 'Save failed').css('color','#ef4444');
            });
    }

    // ── Filters ───────────────────────────────────────────────────────────────

    $(document).on('click', '.cfcp-filter-tab', function () {
        $('.cfcp-filter-tab').removeClass('cfcp-filter-tab--active');
        $(this).addClass('cfcp-filter-tab--active');
        feedbackFilters.status = $(this).data('status');
        loadFeedback();
    });

    $(document).on('change', '#cfcp-priority-filter', function () {
        feedbackFilters.priority = $(this).val();
        loadFeedback();
    });

    let searchTimer;
    $(document).on('input', '#cfcp-search-input', function () {
        clearTimeout(searchTimer);
        const q = $(this).val();
        searchTimer = setTimeout(function () {
            feedbackFilters.search = q;
            renderFeedbackList(filterFeedback(allFeedback));
        }, 300);
    });

    // ── Back button ───────────────────────────────────────────────────────────

    $(document).on('click', '#cfcp-back-btn', function () {
        activeProject  = null;
        activeFeedback = null;
        $('#cfcp-feedback-panel').hide();
        $('#cfcp-setup-panel').hide();
        $('#cfcp-projects-section').show();
    });

    // ── Setup panel ───────────────────────────────────────────────────────────

    function openSetupPanel(projectId) {
        activeProject = allProjects.find(p => String(p.id) === String(projectId));
        if (!activeProject) return;

        $('#cfcp-projects-section').hide();
        $('#cfcp-feedback-panel').hide();
        $('#cfcp-setup-panel').show();

        $('#cfcp-setup-project-name, #cfcp-setup-project-name2').text(activeProject.name);
        $('#cfcp-setup-token').text(activeProject.feedback_token || 'N/A');
        $('#cfcp-copy-token-btn').data('copy', activeProject.feedback_token || '');
        $('#cfcp-test-result').text('');
    }

    $(document).on('click', '#cfcp-show-setup-btn', function () {
        if (activeProject) openSetupPanel(activeProject.id);
    });

    $(document).on('click', '#cfcp-setup-back-btn', function () {
        $('#cfcp-setup-panel').hide();
        if (activeProject) {
            $('#cfcp-feedback-panel').show();
        } else {
            $('#cfcp-projects-section').show();
        }
    });

    // Test connection
    $(document).on('click', '#cfcp-test-connection-btn', function () {
        if (!activeProject) return;
        const $result = $('#cfcp-test-result');
        $result.text('Testing…').css('color','#94a3b8');

        $.get(CFCP.restUrl + '/init-token?token=' + encodeURIComponent(activeProject.feedback_token || ''))
            .done(function () {
                $result.text('✓ Connected!').css('color','#16a34a');
            })
            .fail(function () {
                $result.text('✗ Not connected yet — check connector settings').css('color','#ef4444');
            });
    });

    // ── Copy buttons ──────────────────────────────────────────────────────────

    $(document).on('click', '.cfcp-copy-btn', function () {
        const text = $(this).data('copy') || $('#cfcp-setup-token').text();
        navigator.clipboard.writeText(text).then(() => {
            const $btn = $(this);
            const orig = $btn.text();
            $btn.text('Copied!');
            setTimeout(() => $btn.text(orig), 1500);
        });
    });

    // ── Add project modal ─────────────────────────────────────────────────────
    function initModal() {
        $('#cfcp-add-project-btn').on('click', openModal);
        $('#cfcp-modal-backdrop, #cfcp-modal-close, #cfcp-modal-cancel').on('click', closeModal);
        $('#cfcp-modal-submit').on('click', submitProject);
        $('#cfcp-project-name, #cfcp-project-url').on('keypress', function (e) {
            if (e.which === 13) submitProject();
        });
        $(document).on('keydown', function (e) {
            if (e.key === 'Escape') closeModal();
        });
    }

    function openModal() {
        $('#cfcp-project-name, #cfcp-project-url, #cfcp-project-desc').val('');
        $('#cfcp-add-error').hide().text('');
        $('#cfcp-modal-submit').prop('disabled', false).text('Create Project');
        $('#cfcp-add-modal').show();
        setTimeout(() => $('#cfcp-project-name').focus(), 50);
    }

    function closeModal() {
        $('#cfcp-add-modal').hide();
    }

    function submitProject() {
        const name = $.trim($('#cfcp-project-name').val());
        const url  = $.trim($('#cfcp-project-url').val());
        const desc = $.trim($('#cfcp-project-desc').val());

        if (!name) { showModalError('Project name is required.'); return; }
        if (!url)  { showModalError('Site URL is required.'); return; }

        $('#cfcp-modal-submit').prop('disabled', true).text('Creating…');
        $('#cfcp-add-error').hide();

        api('POST', '/projects', { name, site_url: url, description: desc })
            .done(function () {
                closeModal();
                loadProjects();
            })
            .fail(function (xhr) {
                showModalError(xhr.responseJSON?.message || 'Failed to create project.');
                $('#cfcp-modal-submit').prop('disabled', false).text('Create Project');
            });
    }

    function showModalError(msg) {
        $('#cfcp-add-error').text(msg).show();
    }

    // ── Utilities ─────────────────────────────────────────────────────────────

    function esc(str) { return $('<div>').text(String(str)).html(); }

    function ucfirst(str) { return str.charAt(0).toUpperCase() + str.slice(1); }

    function shortUrl(url) {
        try { return new URL(url).hostname + new URL(url).pathname.replace(/\/$/, ''); }
        catch(e) { return url; }
    }

    function formatDate(dateStr) {
        if (!dateStr) return '';
        const d = new Date(dateStr);
        return d.toLocaleDateString('en-GB', { day:'numeric', month:'short', year:'numeric' });
    }

    function statusLabel(s) {
        return { open:'Open', in_progress:'In Progress', review:'Review', resolved:'Resolved' }[s] || ucfirst(s);
    }

    function priorityBadge(p) {
        const colors = { critical:'#ef4444', high:'#f97316', medium:'#f59e0b', low:'#22c55e' };
        const color = colors[p] || '#94a3b8';
        return `<span class="cfcp-priority-badge" style="color:${color}">● ${ucfirst(p)}</span>`;
    }

    function showError(selector, msg) {
        $(selector).prepend(`<div class="cfcp-notice cfcp-notice--error">${esc(msg)}</div>`);
    }

}(jQuery));
