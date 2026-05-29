/* ============================================================
   FILE: js/app.js
   PURPOSE: All client-side JavaScript for the Disaster Alert Platform.
   This file handles:
   - Navigation between pages (tab switching)
   - Fetching data from the PHP API via AJAX (fetch API)
   - Rendering alerts, responders, resources, map
   - Real-time polling (checks for new alerts every 15 seconds)
   - Toast notifications
   - Alert detail panel
   - Form submissions
   ============================================================ */

/* ---- API BASE URL ----
   All AJAX requests will be sent to this URL.
   The path is relative to the HTML file's location.
   Change this if you move the api.php file. */
const API_URL = 'php/api.php';

/* ---- APP STATE ----
   A single object to hold the application's current state.
   This makes it easy to track what's loaded and what's selected. */
const AppState = {
    currentPage: 'dashboard',   /* Which page tab is active */
    alerts: [],                 /* Array of all alerts fetched from DB */
    responders: [],             /* Array of all responders */
    resources: [],              /* Array of all resources */
    stats: {},                  /* Dashboard statistics */
    selectedAlertId: null,      /* ID of the currently open alert in detail panel */
    filterStatus: 'all',        /* Current filter on alerts list */
    pollingInterval: null,      /* setInterval reference for auto-refresh */
    isLoading: false            /* Prevents duplicate AJAX calls */
};

/* ============================================================
   INITIALIZATION
   Runs when the browser has fully loaded the HTML page.
   document.addEventListener('DOMContentLoaded') ensures we
   don't run before the HTML elements exist in the DOM.
   ============================================================ */
document.addEventListener('DOMContentLoaded', function() {
    initClock();         /* Start the live clock in the header */
    navigate('dashboard'); /* Load the default page */
    startPolling();      /* Begin auto-refresh for real-time data */
    setupFormHandlers(); /* Attach submit handlers to forms */
    setupFilterTabs();   /* Attach click handlers to filter buttons */
});

/* ============================================================
   CLOCK
   Updates the time display in the header every second.
   ============================================================ */
function initClock() {
    /* Get the element with id="system-time" */
    const clockEl = document.getElementById('system-time');
    if (!clockEl) return; /* Guard: do nothing if element doesn't exist */

    /* updateClock is called once immediately then every 1000ms */
    function updateClock() {
        const now = new Date(); /* Current date/time object */

        /* toISOString() gives "2024-01-15T14:32:05.000Z"
           We split at 'T', take the date part [0] = "2024-01-15"
           Then the time part is sliced to just HH:MM:SS */
        const dateStr = now.toISOString().split('T')[0];
        const timeStr = now.toTimeString().slice(0, 8); /* "14:32:05" */

        clockEl.textContent = dateStr + '  ' + timeStr + ' UTC';
    }

    updateClock(); /* Run immediately so no blank flicker on load */
    setInterval(updateClock, 1000); /* Repeat every 1 second */
}

/* ============================================================
   NAVIGATION (PAGE SWITCHING)
   Shows one page at a time by toggling the 'active' class.
   ============================================================ */
function navigate(page) {
    AppState.currentPage = page; /* Track which page is visible */

    /* Hide all pages: get all elements with class "page"
       and remove the "active" class from each */
    document.querySelectorAll('.page').forEach(p => p.classList.remove('active'));

    /* Hide all sidebar links' active state */
    document.querySelectorAll('.sidebar-link').forEach(link => link.classList.remove('active'));

    /* Show the selected page: find element with id = page name */
    const pageEl = document.getElementById('page-' + page);
    if (pageEl) pageEl.classList.add('active');

    /* Activate the corresponding sidebar link */
    const navEl = document.querySelector(`[data-page="${page}"]`);
    if (navEl) navEl.classList.add('active');

    /* Load data for the page that was navigated to */
    switch(page) {
        case 'dashboard':
            loadDashboard();  /* Load stats + recent alerts */
            break;
        case 'alerts':
            loadAlerts();     /* Load full alerts list */
            break;
        case 'responders':
            loadResponders(); /* Load responders table */
            break;
        case 'resources':
            loadResources();  /* Load resources grid */
            break;
        case 'map':
            loadMap();        /* Render the tactical map */
            break;
        case 'create':
            /* Create page has a static form — no data to load */
            loadAlertsForSelect(); /* Just populate the alert dropdown in deploy form */
            break;
    }
}

/* ============================================================
   AJAX HELPER FUNCTION
   A wrapper around the fetch() API for GET requests.
   Returns a Promise that resolves to the parsed JSON data.

   Parameters:
     action - the API action name (e.g., 'get_alerts')
     params - an object of additional query parameters

   Usage: const data = await apiFetch('get_alerts', { status: 'active' })
   ============================================================ */
async function apiFetch(action, params = {}) {
    /* Build the query string from the params object
       URLSearchParams converts { id: 5, status: 'active' }
       to "id=5&status=active" */
    const queryParams = new URLSearchParams({ action, ...params });
    const url = `${API_URL}?${queryParams}`; /* Full URL with query string */

    try {
        const response = await fetch(url); /* Make the HTTP GET request */
        if (!response.ok) {
            /* HTTP error (e.g., 404, 500) — throw to catch block */
            throw new Error(`HTTP ${response.status}: ${response.statusText}`);
        }
        return await response.json(); /* Parse the JSON response body */
    } catch (err) {
        console.error('API fetch error:', err); /* Log to browser console */
        showToast('Connection Error', 'Could not reach the server.', 'error');
        return null; /* Return null so callers can check for failure */
    }
}

/* ============================================================
   POST HELPER FUNCTION
   A wrapper around fetch() for POST requests (form submissions).
   Sends data as FormData (multipart/form-data).

   Parameters:
     action - the API action name
     data   - an object of POST fields/values
   ============================================================ */
async function apiPost(action, data = {}) {
    const formData = new FormData(); /* FormData builds the POST body */
    for (const [key, value] of Object.entries(data)) {
        formData.append(key, value); /* Add each field to the form data */
    }

    try {
        const response = await fetch(`${API_URL}?action=${action}`, {
            method: 'POST',     /* Use POST method */
            body: formData      /* Attach the form data as the request body */
        });
        if (!response.ok) throw new Error(`HTTP ${response.status}`);
        return await response.json();
    } catch (err) {
        console.error('API post error:', err);
        showToast('Error', 'Failed to submit data. Please try again.', 'error');
        return null;
    }
}

/* ============================================================
   DASHBOARD PAGE
   Loads statistics cards and the recent alerts list.
   ============================================================ */
async function loadDashboard() {
    /* Fetch stats and alerts in parallel using Promise.all
       This is faster than fetching them one-by-one sequentially */
    const [statsData, alertsData] = await Promise.all([
        apiFetch('get_stats'),
        apiFetch('get_alerts')
    ]);

    if (statsData?.success) {
        AppState.stats = statsData;
        renderStats(statsData); /* Update the stat cards */
    }
    if (alertsData?.success) {
        AppState.alerts = alertsData.data;
        renderDashboardAlerts(alertsData.data.slice(0, 5)); /* Show only 5 most recent on dashboard */
    }
}

/* Renders the 4 stats cards on the dashboard */
function renderStats(s) {
    /* Helper: safely set element text content
       el?.textContent: optional chaining — does nothing if element not found */
    const set = (id, val) => {
        const el = document.getElementById(id);
        if (el) el.textContent = val;
    };

    set('stat-active',    s.active_alerts);
    set('stat-critical',  s.critical_alerts);
    set('stat-deployed',  s.deployed_responders);
    set('stat-resources', s.available_resources);
    set('stat-total-resp', `${s.total_responders} total`);
    set('stat-monitoring', `${s.monitoring_alerts} monitoring`);
    set('stat-resolved',   `${s.resolved_alerts} resolved`);
}

/* Renders a compact list of alerts on the dashboard */
function renderDashboardAlerts(alerts) {
    const container = document.getElementById('dashboard-alerts');
    if (!container) return;

    if (!alerts || alerts.length === 0) {
        /* Empty state: shown when no alerts exist */
        container.innerHTML = `
            <div class="empty-state">
                <div class="empty-state-title">No Active Alerts</div>
                <div class="empty-state-sub">System nominal. No incidents reported.</div>
            </div>`;
        return;
    }

    /* Build HTML string by mapping each alert to a card HTML snippet
       then joining them all together with no separator */
    container.innerHTML = alerts.map(a => buildAlertCard(a)).join('');
}

/* ============================================================
   ALERTS PAGE
   ============================================================ */
async function loadAlerts() {
    const container = document.getElementById('alerts-list-container');
    if (!container) return;

    /* Show loading state while waiting for data */
    container.innerHTML = `<div class="loading-overlay"><div class="spinner"></div> Loading alerts...</div>`;

    const data = await apiFetch('get_alerts');
    if (data?.success) {
        AppState.alerts = data.data;
        renderAlertsList(AppState.alerts);
    }
}

/* Renders the full list, applying the current status filter */
function renderAlertsList(alerts) {
    const container = document.getElementById('alerts-list-container');
    if (!container) return;

    /* Filter alerts based on AppState.filterStatus
       If filter is 'all', show everything; otherwise match the status field */
    const filtered = AppState.filterStatus === 'all'
        ? alerts
        : alerts.filter(a => a.status === AppState.filterStatus);

    if (filtered.length === 0) {
        container.innerHTML = `
            <div class="empty-state">
                <div class="empty-state-title">No Alerts Found</div>
                <div class="empty-state-sub">No alerts match the current filter.</div>
            </div>`;
        return;
    }

    container.innerHTML = filtered.map(a => buildAlertCard(a)).join('');
}

/* Builds the HTML for one alert card
   The onclick calls openAlertDetail() with the alert's ID */
function buildAlertCard(alert) {
    const timeAgo = formatTimeAgo(alert.created_at); /* Human-readable time */
    return `
    <div class="alert-card ${escHtml(alert.severity)}" onclick="openAlertDetail(${parseInt(alert.id)})">
        <div>
            <!-- Alert title -->
            <div class="alert-title">${escHtml(alert.title)}</div>
            <!-- Location shown in monospace -->
            <div class="alert-location">${escHtml(alert.location)}</div>
            <!-- Description truncated to 2 lines via CSS -->
            <div class="alert-desc">${escHtml(alert.description)}</div>
        </div>
        <div class="alert-meta">
            <!-- Severity badge: class matches the severity value -->
            <span class="severity-badge ${escHtml(alert.severity)}">${escHtml(alert.severity)}</span>
            <!-- Status pill: active/monitoring/resolved -->
            <span class="status-pill ${escHtml(alert.status)}">${escHtml(alert.status)}</span>
            <!-- Disaster type -->
            <span class="text-muted text-sm">${escHtml(alert.type)}</span>
            <!-- Human-readable timestamp -->
            <span class="alert-time">${timeAgo}</span>
        </div>
    </div>`;
}

/* ============================================================
   ALERT DETAIL PANEL
   Opens a slide-in panel with full alert information.
   ============================================================ */
async function openAlertDetail(alertId) {
    AppState.selectedAlertId = alertId; /* Remember which alert is open */

    /* Show the panel and overlay */
    document.getElementById('detail-panel').classList.add('open');
    document.getElementById('overlay').classList.add('show');

    /* Show loading state in the panel */
    document.getElementById('panel-content').innerHTML = `
        <div class="loading-overlay"><div class="spinner"></div> Loading details...</div>`;

    /* Fetch full alert detail from API */
    const data = await apiFetch('get_alert_detail', { id: alertId });
    if (!data?.success) {
        document.getElementById('panel-content').innerHTML =
            `<div class="empty-state"><div class="empty-state-title">Error</div><div class="empty-state-sub">Could not load alert details.</div></div>`;
        return;
    }

    const { alert, updates, responders, resources } = data; /* Destructure response */
    renderAlertDetail(alert, updates, responders, resources);
}

/* Renders the full content of the detail panel */
function renderAlertDetail(alert, updates, responders, resources) {
    /* Build the status change buttons based on current status */
    const statusActions = buildStatusButtons(alert);

    /* Build the timeline HTML */
    const timelineHtml = updates.length > 0
        ? updates.map(u => `
            <div class="timeline-item">
                <div class="timeline-message">${escHtml(u.message)}</div>
                <div class="timeline-meta">
                    <span>${escHtml(u.author)}</span>
                    <span>${formatTimeAgo(u.created_at)}</span>
                </div>
            </div>`).join('')
        : '<div class="text-muted text-sm">No updates posted yet.</div>';

    /* Build responders list */
    const respondersHtml = responders.length > 0
        ? responders.map(r => `
            <div class="flex items-center justify-between gap-md" style="padding:8px 0; border-bottom:1px solid var(--border)">
                <div>
                    <div class="text-sm" style="color:var(--text-primary)">${escHtml(r.name)}</div>
                    <div class="text-mono" style="font-size:0.65rem">${escHtml(r.type)} &bull; ${escHtml(r.contact || 'N/A')}</div>
                </div>
                <span class="type-badge">${escHtml(r.status)}</span>
            </div>`).join('')
        : '<div class="text-muted text-sm">No responders assigned.</div>';

    /* Build resources list */
    const resourcesHtml = resources.length > 0
        ? resources.map(r => `
            <div class="flex items-center justify-between gap-md" style="padding:6px 0; border-bottom:1px solid var(--border)">
                <div class="text-sm" style="color:var(--text-primary)">${escHtml(r.name)}</div>
                <span class="text-mono">${r.quantity} units</span>
            </div>`).join('')
        : '<div class="text-muted text-sm">No resources assigned.</div>';

    /* Inject all HTML into the panel content div */
    document.getElementById('panel-content').innerHTML = `
        <!-- Alert header with title and badges -->
        <div style="margin-top: 12px;">
            <div style="display:flex; gap:8px; align-items:center; margin-bottom:12px; flex-wrap:wrap;">
                <span class="severity-badge ${escHtml(alert.severity)}">${escHtml(alert.severity)}</span>
                <span class="status-pill ${escHtml(alert.status)}">${escHtml(alert.status)}</span>
                <span class="type-badge">${escHtml(alert.type)}</span>
            </div>
            <h2 style="font-family:var(--font-heading); font-size:1.4rem; font-weight:700; color:var(--text-primary); margin-bottom:8px; line-height:1.3">
                ${escHtml(alert.title)}
            </h2>
            <div class="text-mono" style="margin-bottom:12px;">${escHtml(alert.location)}</div>
            <p style="font-size:0.9rem; color:var(--text-secondary); line-height:1.6">${escHtml(alert.description)}</p>
        </div>

        <!-- Status change action buttons -->
        <div class="panel-section-title">Change Status</div>
        <div class="flex gap-sm" style="flex-wrap:wrap;">${statusActions}</div>

        <!-- Post a new update form -->
        <div class="panel-section-title">Post Update</div>
        <div class="flex gap-sm">
            <input type="text" id="update-message" class="form-input"
                   placeholder="Type situation update..." style="flex:1">
            <button class="btn btn-cyan btn-sm" onclick="postUpdate()">Post</button>
        </div>

        <!-- Timeline of updates -->
        <div class="panel-section-title">Situation Timeline</div>
        <div class="timeline">${timelineHtml}</div>

        <!-- Assigned responders -->
        <div class="panel-section-title">Assigned Responders (${responders.length})</div>
        <div>${respondersHtml}</div>

        <!-- Assigned resources -->
        <div class="panel-section-title">Assigned Resources</div>
        <div>${resourcesHtml}</div>

        <!-- Meta info -->
        <div class="panel-section-title">Metadata</div>
        <div class="text-mono" style="font-size:0.7rem; line-height:2">
            ID: #${parseInt(alert.id)}<br>
            Created By: ${escHtml(alert.created_by)}<br>
            Created: ${formatDate(alert.created_at)}<br>
            Last Updated: ${formatDate(alert.updated_at)}
        </div>`;
}

/* Builds the status change buttons, hiding the current status */
function buildStatusButtons(alert) {
    const statuses = [
        { value: 'active',     label: 'Set Active',    cls: 'btn-primary' },
        { value: 'monitoring', label: 'Monitoring',     cls: 'btn-cyan' },
        { value: 'resolved',   label: 'Mark Resolved',  cls: 'btn-green' }
    ];
    /* Filter out the current status so you can't "change" to the same value */
    return statuses
        .filter(s => s.value !== alert.status)
        .map(s => `<button class="btn ${s.cls} btn-sm" onclick="changeAlertStatus('${s.value}')">${s.label}</button>`)
        .join('');
}

/* Closes the detail panel */
function closeDetailPanel() {
    document.getElementById('detail-panel').classList.remove('open');
    document.getElementById('overlay').classList.remove('show');
    AppState.selectedAlertId = null;
}

/* ============================================================
   CHANGE ALERT STATUS
   Called from the status buttons in the detail panel.
   ============================================================ */
async function changeAlertStatus(newStatus) {
    if (!AppState.selectedAlertId) return; /* Guard: no alert selected */

    const data = await apiPost('update_alert_status', {
        id:     AppState.selectedAlertId,
        status: newStatus,
        author: 'Coordinator' /* In a real app, use the logged-in user's name */
    });

    if (data?.success) {
        showToast('Status Updated', `Alert status changed to ${newStatus.toUpperCase()}`, 'success');
        openAlertDetail(AppState.selectedAlertId); /* Reload the panel content */
        loadDashboard(); /* Refresh stats on dashboard */
    } else {
        showToast('Error', 'Could not update status.', 'error');
    }
}

/* ============================================================
   POST TIMELINE UPDATE
   ============================================================ */
async function postUpdate() {
    if (!AppState.selectedAlertId) return;

    const input = document.getElementById('update-message');
    const message = input?.value?.trim(); /* .trim() removes leading/trailing spaces */
    if (!message) {
        showToast('Validation Error', 'Update message cannot be empty.', 'warning');
        return;
    }

    const data = await apiPost('add_update', {
        alert_id: AppState.selectedAlertId,
        message:  message,
        author:   'Coordinator'
    });

    if (data?.success) {
        input.value = ''; /* Clear the input field */
        showToast('Update Posted', 'Situation update added to timeline.', 'success');
        openAlertDetail(AppState.selectedAlertId); /* Reload panel to show new update */
    }
}

/* ============================================================
   RESPONDERS PAGE
   ============================================================ */
async function loadResponders() {
    const container = document.getElementById('responders-table-body');
    if (!container) return;

    container.innerHTML = `<tr><td colspan="6" class="loading-overlay"><div class="spinner"></div> Loading...</td></tr>`;

    const data = await apiFetch('get_responders');
    if (!data?.success) return;

    AppState.responders = data.data;

    if (data.data.length === 0) {
        container.innerHTML = `<tr><td colspan="6"><div class="empty-state"><div class="empty-state-title">No Responders</div></div></td></tr>`;
        return;
    }

    /* Build table rows for each responder */
    container.innerHTML = data.data.map(r => `
        <tr>
            <td style="color:var(--text-primary); font-weight:500">${escHtml(r.name)}</td>
            <td><span class="type-badge">${escHtml(r.type)}</span></td>
            <td class="text-mono" style="font-size:0.75rem">${escHtml(r.location)}</td>
            <td>
                <!-- Status with colored dot -->
                <div class="resp-status ${escHtml(r.status)}">
                    <div class="resp-status-dot"></div>
                    ${escHtml(r.status)}
                </div>
            </td>
            <td class="text-mono" style="font-size:0.75rem; color:var(--text-secondary)">
                ${r.alert_title ? escHtml(r.alert_title) : '<span class="text-muted">—</span>'}
            </td>
            <td class="text-mono" style="font-size:0.75rem">${escHtml(r.contact || '—')}</td>
        </tr>`).join('');
}

/* ============================================================
   RESOURCES PAGE
   ============================================================ */
async function loadResources() {
    const container = document.getElementById('resources-grid-container');
    if (!container) return;

    container.innerHTML = `<div class="loading-overlay"><div class="spinner"></div> Loading resources...</div>`;

    const data = await apiFetch('get_resources');
    if (!data?.success) return;

    AppState.resources = data.data;

    if (data.data.length === 0) {
        container.innerHTML = `<div class="empty-state"><div class="empty-state-title">No Resources</div></div>`;
        return;
    }

    /* Build the grid of resource cards */
    container.innerHTML = `<div class="resources-grid">` +
        data.data.map(r => `
            <div class="resource-card">
                <div class="resource-name">${escHtml(r.name)}</div>
                <div class="resource-category">${escHtml(r.category)}</div>
                <div class="resource-quantity">${parseInt(r.quantity)}</div>
                <div class="resource-unit">units available</div>
                <div class="resource-location">${escHtml(r.location)}</div>
                <div style="margin-top:8px">
                    <span class="status-pill ${escHtml(r.status)}">${escHtml(r.status)}</span>
                </div>
            </div>`).join('') +
        `</div>`;
}

/* ============================================================
   TACTICAL MAP PAGE
   Renders a grid-based tactical map with alert position pins.
   ============================================================ */
async function loadMap() {
    const data = await apiFetch('get_alerts');
    if (!data?.success) return;

    const mapBody = document.getElementById('map-body');
    if (!mapBody) return;

    /* Remove existing pins (if reloading) */
    mapBody.querySelectorAll('.map-pin').forEach(p => p.remove());

    const mapW = mapBody.offsetWidth  || 800; /* Map width in px */
    const mapH = mapBody.offsetHeight || 400; /* Map height in px */

    /* For each alert, place a pin on the map.
       Since we use relative coordinates (not real GPS rendering),
       we use a hash of the ID + title to distribute pins across the map.
       In a real app, you'd use a mapping library like Leaflet.js. */
    data.data.forEach((alert, index) => {
        const pin = document.createElement('div');
        pin.className = `map-pin ${escHtml(alert.severity)}`;

        /* Distribute pins across the map area using a pseudo-random offset
           based on the alert's index to avoid overlapping */
        const x = 80 + ((index * 137 + parseInt(alert.id) * 53) % (mapW - 160));
        const y = 60 + ((index * 89  + parseInt(alert.id) * 71) % (mapH - 120));

        pin.style.left = x + 'px';
        pin.style.top  = y + 'px';

        /* Build the pin HTML with ring, dot, and label */
        pin.innerHTML = `
            <div class="map-pin-ring">
                <div class="map-pin-dot"></div>
            </div>
            <div class="map-pin-label">${escHtml(alert.title.slice(0, 30))}...</div>`;

        /* Clicking a pin opens the alert detail */
        pin.addEventListener('click', () => openAlertDetail(parseInt(alert.id)));

        mapBody.appendChild(pin); /* Add pin to the map */
    });
}

/* ============================================================
   CREATE ALERT FORM
   ============================================================ */
function setupFormHandlers() {
    /* Attach submit handler to the create alert form */
    const createForm = document.getElementById('create-alert-form');
    if (createForm) {
        createForm.addEventListener('submit', async function(e) {
            e.preventDefault(); /* Stop the browser from doing a full page reload */

            /* Collect all form field values */
            const formData = {
                title:       document.getElementById('f-title').value.trim(),
                description: document.getElementById('f-desc').value.trim(),
                type:        document.getElementById('f-type').value,
                severity:    document.getElementById('f-severity').value,
                location:    document.getElementById('f-location').value.trim(),
                latitude:    document.getElementById('f-lat').value.trim(),
                longitude:   document.getElementById('f-lon').value.trim(),
                created_by:  'Coordinator' /* Hardcoded — use session-based user in production */
            };

            /* Basic client-side validation */
            if (!formData.title || !formData.description || !formData.type || !formData.severity || !formData.location) {
                showToast('Validation Error', 'Please fill in all required fields.', 'warning');
                return;
            }

            /* Disable submit button to prevent double-submission */
            const submitBtn = document.getElementById('create-submit-btn');
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.textContent = 'BROADCASTING...';
            }

            const data = await apiPost('create_alert', formData);

            /* Re-enable the button regardless of result */
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.textContent = 'BROADCAST ALERT';
            }

            if (data?.success) {
                showToast('Alert Broadcast!', 'Emergency alert has been sent to all channels.', 'success');
                createForm.reset(); /* Clear all form fields */
                /* Navigate to alerts list after a short delay */
                setTimeout(() => navigate('alerts'), 1500);
            } else {
                showToast('Error', data?.error || 'Could not create alert.', 'error');
            }
        });
    }

    /* Attach submit handler to the deploy responder form */
    const deployForm = document.getElementById('deploy-form');
    if (deployForm) {
        deployForm.addEventListener('submit', async function(e) {
            e.preventDefault();
            const responder_id = document.getElementById('d-responder').value;
            const alert_id     = document.getElementById('d-alert').value;

            if (!responder_id || !alert_id) {
                showToast('Validation Error', 'Select both a responder and an alert.', 'warning');
                return;
            }

            const data = await apiPost('deploy_responder', { responder_id, alert_id });
            if (data?.success) {
                showToast('Deployed!', 'Responder has been deployed to the incident.', 'success');
                loadAlertsForSelect(); /* Refresh dropdowns */
                loadResponders();      /* Refresh responders table if on that page */
            }
        });
    }
}

/* Populates the alert select dropdown in the deploy form */
async function loadAlertsForSelect() {
    const alertSel = document.getElementById('d-alert');
    const respSel  = document.getElementById('d-responder');
    if (!alertSel || !respSel) return;

    /* Load active alerts */
    const alertData = await apiFetch('get_alerts');
    if (alertData?.success) {
        alertSel.innerHTML = '<option value="">-- Select Alert --</option>' +
            alertData.data
                .filter(a => a.status !== 'resolved') /* Only show non-resolved alerts */
                .map(a => `<option value="${parseInt(a.id)}">${escHtml(a.title)}</option>`)
                .join('');
    }

    /* Load available responders */
    const respData = await apiFetch('get_responders');
    if (respData?.success) {
        respSel.innerHTML = '<option value="">-- Select Responder --</option>' +
            respData.data
                .filter(r => r.status === 'available' || r.status === 'standby') /* Only deployable */
                .map(r => `<option value="${parseInt(r.id)}">${escHtml(r.name)} (${r.type})</option>`)
                .join('');
    }
}

/* ============================================================
   FILTER TABS ON ALERTS PAGE
   ============================================================ */
function setupFilterTabs() {
    /* Attach click handlers to all filter tab buttons */
    document.querySelectorAll('.filter-tab').forEach(tab => {
        tab.addEventListener('click', function() {
            /* Remove active class from all tabs */
            document.querySelectorAll('.filter-tab').forEach(t => t.classList.remove('active'));
            this.classList.add('active'); /* Add active to clicked tab */

            AppState.filterStatus = this.dataset.filter; /* Update state */
            renderAlertsList(AppState.alerts); /* Re-render with new filter */
        });
    });
}

/* ============================================================
   REAL-TIME POLLING
   Checks for new alerts every 15 seconds.
   This simulates "real-time" without WebSockets.
   In production, use WebSockets or Server-Sent Events for true real-time.
   ============================================================ */
function startPolling() {
    /* Poll every 15,000 milliseconds = 15 seconds */
    AppState.pollingInterval = setInterval(async () => {
        /* Only refresh if we're on a data page */
        if (['dashboard','alerts'].includes(AppState.currentPage)) {
            const prevCount = AppState.alerts.length;
            const data = await apiFetch('get_alerts');
            if (data?.success) {
                const newCount = data.data.length;
                /* Show notification if a new alert appeared */
                if (newCount > prevCount && prevCount > 0) {
                    showToast('New Alert!', 'A new alert has been broadcast.', 'warning');
                }
                AppState.alerts = data.data;
                if (AppState.currentPage === 'dashboard') loadDashboard();
                if (AppState.currentPage === 'alerts')    renderAlertsList(AppState.alerts);
            }
        }
    }, 15000); /* 15 seconds */
}

/* ============================================================
   TOAST NOTIFICATIONS
   Shows a temporary popup message in the top-right corner.

   Parameters:
     title   - bold title text
     message - body text
     type    - 'success' | 'error' | 'warning' | 'info'
   ============================================================ */
function showToast(title, message, type = 'info') {
    const container = document.getElementById('toast-container');
    if (!container) return;

    /* Create a new div element for this toast */
    const toast = document.createElement('div');
    toast.className = `toast ${type}`;
    toast.innerHTML = `
        <div class="toast-title">${escHtml(title)}</div>
        <div class="toast-message">${escHtml(message)}</div>`;

    container.appendChild(toast); /* Add toast to the container */

    /* Auto-remove after 4 seconds */
    setTimeout(() => {
        toast.style.opacity = '0';
        toast.style.transform = 'translateX(100%)';
        toast.style.transition = 'all 0.3s ease';
        /* Remove from DOM after fade-out animation completes */
        setTimeout(() => toast.remove(), 300);
    }, 4000);
}

/* ============================================================
   UTILITY FUNCTIONS
   ============================================================ */

/* escHtml: SECURITY FUNCTION — prevents XSS attacks
   Converts characters like < > & " ' into safe HTML entities
   before inserting user-controlled data into the DOM.
   ALWAYS use this when inserting data from the database or API. */
function escHtml(str) {
    if (str == null) return ''; /* Handle null/undefined */
    return String(str)
        .replace(/&/g, '&amp;')   /* & → &amp; */
        .replace(/</g, '&lt;')    /* < → &lt; */
        .replace(/>/g, '&gt;')    /* > → &gt; */
        .replace(/"/g, '&quot;')  /* " → &quot; */
        .replace(/'/g, '&#39;');  /* ' → &#39; */
}

/* formatTimeAgo: Converts a datetime string to "X minutes ago" format
   Makes timestamps more human-readable in the alerts list */
function formatTimeAgo(dateStr) {
    if (!dateStr) return 'Unknown';
    const date = new Date(dateStr.replace(' ', 'T')); /* Convert MySQL datetime to JS Date */
    const now  = new Date();
    const diff = Math.floor((now - date) / 1000); /* Difference in seconds */

    if (diff < 60)   return 'Just now';
    if (diff < 3600) return Math.floor(diff / 60) + 'm ago';   /* Minutes */
    if (diff < 86400)return Math.floor(diff / 3600) + 'h ago'; /* Hours */
    return Math.floor(diff / 86400) + 'd ago';                  /* Days */
}

/* formatDate: Formats a datetime string to a readable format */
function formatDate(dateStr) {
    if (!dateStr) return 'N/A';
    return new Date(dateStr.replace(' ', 'T')).toLocaleString(); /* Locale-aware format */
}
