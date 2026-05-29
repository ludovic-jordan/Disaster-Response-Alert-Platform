<!DOCTYPE html>
<!-- ============================================================
     FILE: index.php (or index.html)
     PURPOSE: Main HTML shell of the Disaster Alert Platform.
     This file defines the page structure:
       - Fixed header with clock and status
       - Sidebar navigation
       - Main content area with all "page" tabs
       - Alert detail slide-in panel
       - Toast notification container

     All data is loaded dynamically by JavaScript (app.js).
     PHP is only included for the meta setup — the actual PHP
     logic lives in php/api.php and includes/db.php.
     ============================================================ -->
<html lang="en">
<head>
    <!-- charset: tells browser to use UTF-8 for displaying text (supports all characters) -->
    <meta charset="UTF-8">

    <!-- viewport: makes the page responsive on mobile devices
         width=device-width: use the device's actual width
         initial-scale=1.0: don't zoom in by default -->
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <!-- Page title shown in browser tab -->
    <title> Disaster Response & Alert Platform</title>

    <!-- Link to our main CSS stylesheet -->
    <link rel="stylesheet" href="style.css">

    <!-- Import Google Fonts for Rajdhani, Share Tech Mono, and Barlow
         These must be loaded BEFORE the stylesheet uses them -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Rajdhani:wght@400;500;600;700&family=Share+Tech+Mono&family=Barlow:wght@300;400;500;600&display=swap" rel="stylesheet">
</head>
<body>
    // In PHP, always hash passwords with password_hash() — NEVER store plain text
$hash = password_hash('YourPassword123', PASSWORD_BCRYPT);

<!-- $pdo->prepare("
    INSERT INTO users (username, email, password_hash, role, full_name)
    VALUES ('admin', 'admin@drapr.local', ?, 'admin', 'System Admin')
")
// Verify a login attempt
$stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
$stmt->execute([$inputUsername]);
$user = $stmt->fetch();

if ($user && password_verify($inputPassword, $user['password_hash'])) {
    session_start();
    $_SESSION['user_id']   = $user['id'];
    $_SESSION['user_role'] = $user['role'];
    // redirect to dashboard
} -->
<!-- ============================================================
     TOAST NOTIFICATION CONTAINER
     JavaScript appends toast <div> elements here.
     Position: fixed top-right corner (via CSS).
     ============================================================ -->
<div class="toast-container" id="toast-container"></div>

<!-- ============================================================
     OVERLAY
     Dark semi-transparent backdrop behind the detail panel.
     Clicking it closes the panel (JS handles this).
     ============================================================ -->
<div class="overlay" id="overlay" onclick="closeDetailPanel()"></div>

<!-- ============================================================
     ALERT DETAIL PANEL
     Slides in from the right when an alert is clicked.
     All content inside #panel-content is injected by JavaScript.
     ============================================================ -->
<div class="detail-panel" id="detail-panel">
    <!-- Close button in the top-right of the panel -->
    <button class="panel-close" onclick="closeDetailPanel()" title="Close panel">&#x2715;</button>
    <!-- This div is populated by renderAlertDetail() in app.js -->
    <div id="panel-content"></div>
</div>

<!-- ============================================================
     MAIN APPLICATION HEADER
     Fixed at the top of the viewport.
     Contains: system branding, live dot, clock, status.
     ============================================================ -->
<header class="header">

    <!-- LEFT: Brand / logo area -->
    <div class="header-brand">
        <!-- Pulsing red dot to indicate "live system" -->
        <div class="header-live-dot"></div>
        <div>
            <!-- Platform name in bold, spaced uppercase -->
            <div class="header-title">DRAPR</div>
            <!-- Subtitle: full platform name in mono font -->
            <div class="header-subtitle">DISASTER RESPONSE &amp; ALERT PLATFORM — REAL-TIME</div>
        </div>
    </div>

    <!-- RIGHT: Status info and clock -->
    <div class="header-status">
        <!-- Live system time; updated every second by initClock() in app.js -->
        <div class="system-time" id="system-time">--:--:-- UTC</div>
        <!-- System online indicator badge -->
        <div class="status-badge online">SYSTEM ONLINE</div>
    </div>
</header>

<!-- ============================================================
     APP LAYOUT: Sidebar + Main content side by side
     ============================================================ -->
<div class="app-layout">

    <!-- ========================================================
         SIDEBAR NAVIGATION
         Links use onclick="navigate('pageName')" to switch pages.
         data-page attribute is used by JavaScript to set active state.
         ======================================================== -->
    <nav class="sidebar">

        <!-- Main section -->
        <div class="sidebar-group-label">Main</div>

        <!-- Dashboard link -->
        <div class="sidebar-link active" data-page="dashboard" onclick="navigate('dashboard')">
            <div class="sidebar-dot"></div>
            <span>Dashboard</span>
        </div>

        <!-- Alerts list link -->
        <div class="sidebar-link" data-page="alerts" onclick="navigate('alerts')">
            <div class="sidebar-dot"></div>
            <span>Live Alerts</span>
        </div>

        <!-- Create Alert link -->
        <div class="sidebar-link" data-page="create" onclick="navigate('create')">
            <div class="sidebar-dot"></div>
            <span>Broadcast Alert</span>
        </div>

        <!-- Separator label for coordination section -->
        <div class="sidebar-group-label" style="margin-top:16px">Coordination</div>

        <!-- Responders link -->
        <div class="sidebar-link" data-page="responders" onclick="navigate('responders')">
            <div class="sidebar-dot"></div>
            <span>Responders</span>
        </div>

        <!-- Resources link -->
        <div class="sidebar-link" data-page="resources" onclick="navigate('resources')">
            <div class="sidebar-dot"></div>
            <span>Resources</span>
        </div>

        <!-- Tactical Map link -->
        <div class="sidebar-link" data-page="map" onclick="navigate('map')">
            <div class="sidebar-dot"></div>
            <span>Tactical Map</span>
        </div>

    </nav><!-- end .sidebar -->

    <!-- ========================================================
         MAIN CONTENT AREA
         Each "page" is a div.page with a unique id.
         Only one page is shown at a time (.active class via JS).
         ======================================================== -->
    <main class="main-content">

        <!-- ====================================================
             PAGE: DASHBOARD
             Shows stats cards and recent alerts.
             ==================================================== -->
        <div class="page active" id="page-dashboard">

            <!-- Page header with title and reload button -->
            <div class="page-header">
                <div>
                    <div class="page-title">Command Dashboard</div>
                    <!-- Current UTC date displayed in mono font -->
                    <div class="page-subtitle" id="dashboard-date">Operational Status Overview</div>
                </div>
                <!-- Manual refresh button: calls loadDashboard() directly -->
                <button class="btn btn-secondary btn-sm" onclick="loadDashboard()">Refresh</button>
            </div>

            <!-- Stats grid: 4 cards showing key numbers -->
            <div class="stats-grid">

                <!-- Active alerts card -->
                <div class="stat-card red">
                    <div class="stat-value" id="stat-active">--</div>
                    <div class="stat-label">Active Alerts</div>
                    <div class="stat-sub" id="stat-monitoring">-- monitoring</div>
                </div>

                <!-- Critical alerts card -->
                <div class="stat-card orange">
                    <div class="stat-value" id="stat-critical">--</div>
                    <div class="stat-label">Critical Level</div>
                    <div class="stat-sub" id="stat-resolved">-- resolved</div>
                </div>

                <!-- Deployed responders card -->
                <div class="stat-card cyan">
                    <div class="stat-value" id="stat-deployed">--</div>
                    <div class="stat-label">Deployed Units</div>
                    <div class="stat-sub" id="stat-total-resp">-- total</div>
                </div>

                <!-- Available resources card -->
                <div class="stat-card green">
                    <div class="stat-value" id="stat-resources">--</div>
                    <div class="stat-label">Resources Available</div>
                    <div class="stat-sub">Supply inventory</div>
                </div>
            </div><!-- end .stats-grid -->

            <!-- Recent alerts section -->
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
                <div style="font-family:var(--font-heading); font-size:0.8rem; letter-spacing:2px; text-transform:uppercase; color:var(--text-muted);">
                    Recent Incidents
                </div>
                <!-- Link to full alerts page -->
                <button class="btn btn-secondary btn-sm" onclick="navigate('alerts')">View All</button>
            </div>

            <!-- Populated by renderDashboardAlerts() in app.js -->
            <div class="alerts-list" id="dashboard-alerts">
                <div class="loading-overlay"><div class="spinner"></div> Loading alerts...</div>
            </div>

        </div><!-- end #page-dashboard -->


        <!-- ====================================================
             PAGE: LIVE ALERTS LIST
             Full list of all alerts with filter tabs.
             ==================================================== -->
        <div class="page" id="page-alerts">

            <div class="page-header">
                <div>
                    <div class="page-title">Live Alerts</div>
                    <div class="page-subtitle">Click any alert to view details and manage response</div>
                </div>
                <!-- Quick-create button: navigates to the broadcast page -->
                <button class="btn btn-primary btn-sm" onclick="navigate('create')">New Alert</button>
            </div>

            <!-- Filter tabs: clicking a tab filters the alerts list below -->
            <div class="filter-tabs">
                <!-- data-filter value must match alert.status values in the DB -->
                <button class="filter-tab active" data-filter="all">All</button>
                <button class="filter-tab" data-filter="active">Active</button>
                <button class="filter-tab" data-filter="monitoring">Monitoring</button>
                <button class="filter-tab" data-filter="resolved">Resolved</button>
            </div>

            <!-- Populated by renderAlertsList() in app.js -->
            <div class="alerts-list" id="alerts-list-container">
                <div class="loading-overlay"><div class="spinner"></div> Loading alerts...</div>
            </div>

        </div><!-- end #page-alerts -->


        <!-- ====================================================
             PAGE: BROADCAST ALERT (Create)
             Form to create a new emergency alert.
             ==================================================== -->
        <div class="page" id="page-create">

            <div class="page-header">
                <div>
                    <div class="page-title">Broadcast Alert</div>
                    <div class="page-subtitle">Issue a new emergency alert to all response channels</div>
                </div>
            </div>

            <!-- Two columns: Create alert form on left, Deploy responder on right -->
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:24px; align-items:start;">

                <!-- Left: Create Alert Form -->
                <div class="form-section">
                    <h3 style="font-family:var(--font-heading); font-size:1.1rem; letter-spacing:2px; text-transform:uppercase; color:var(--text-secondary); margin-bottom:20px; padding-bottom:12px; border-bottom:1px solid var(--border);">
                        New Incident Alert
                    </h3>

                    <!-- Form: submit handled by setupFormHandlers() in app.js -->
                    <form id="create-alert-form">

                        <div class="form-grid">

                            <!-- Alert Title -->
                            <div class="form-group full-width">
                                <label class="form-label" for="f-title">Alert Title *</label>
                                <!-- * = required field -->
                                <input type="text" id="f-title" class="form-input"
                                       placeholder="e.g. Severe Flooding — Riverside District"
                                       maxlength="255" required>
                                <!-- maxlength matches the VARCHAR(255) in the DB -->
                            </div>

                            <!-- Disaster Type select -->
                            <div class="form-group">
                                <label class="form-label" for="f-type">Disaster Type *</label>
                                <select id="f-type" class="form-select" required>
                                    <option value="">Select type...</option>
                                    <!-- Values match the ENUM in the DB -->
                                    <option value="earthquake">Earthquake</option>
                                    <option value="flood">Flood</option>
                                    <option value="fire">Fire / Wildfire</option>
                                    <option value="hurricane">Hurricane</option>
                                    <option value="tsunami">Tsunami</option>
                                    <option value="landslide">Landslide</option>
                                    <option value="chemical">Chemical Hazard</option>
                                    <option value="other">Other</option>
                                </select>
                            </div>

                            <!-- Severity level select -->
                            <div class="form-group">
                                <label class="form-label" for="f-severity">Severity Level *</label>
                                <select id="f-severity" class="form-select" required>
                                    <option value="">Select severity...</option>
                                    <!-- Values match the ENUM in the DB -->
                                    <option value="low">Low — Minimal Impact</option>
                                    <option value="medium">Medium — Moderate Threat</option>
                                    <option value="high">High — Serious Danger</option>
                                    <option value="critical">Critical — Maximum Emergency</option>
                                </select>
                            </div>

                            <!-- Location name -->
                            <div class="form-group full-width">
                                <label class="form-label" for="f-location">Location / Area *</label>
                                <input type="text" id="f-location" class="form-input"
                                       placeholder="e.g. Downtown Central, Riverside District" required>
                            </div>

                            <!-- GPS Latitude (optional) -->
                            <div class="form-group">
                                <label class="form-label" for="f-lat">Latitude (optional)</label>
                                <!-- step="any" allows decimal values like 40.7128 -->
                                <input type="number" id="f-lat" class="form-input"
                                       placeholder="e.g. 40.7128" step="any" min="-90" max="90">
                            </div>

                            <!-- GPS Longitude (optional) -->
                            <div class="form-group">
                                <label class="form-label" for="f-lon">Longitude (optional)</label>
                                <input type="number" id="f-lon" class="form-input"
                                       placeholder="e.g. -74.0060" step="any" min="-180" max="180">
                            </div>

                            <!-- Full description textarea -->
                            <div class="form-group full-width">
                                <label class="form-label" for="f-desc">Full Situation Report *</label>
                                <textarea id="f-desc" class="form-textarea"
                                          placeholder="Describe the situation, affected areas, current actions, evacuation status..."
                                          required></textarea>
                            </div>

                        </div><!-- end .form-grid -->

                        <!-- Submit button: id used by JS to disable during submission -->
                        <button type="submit" id="create-submit-btn" class="btn btn-primary btn-full" style="margin-top:20px; font-size:1rem; padding:14px;">
                            BROADCAST ALERT
                        </button>

                    </form><!-- end form -->
                </div><!-- end left column -->

                <!-- Right: Deploy Responder Form -->
                <div class="form-section">
                    <h3 style="font-family:var(--font-heading); font-size:1.1rem; letter-spacing:2px; text-transform:uppercase; color:var(--text-secondary); margin-bottom:20px; padding-bottom:12px; border-bottom:1px solid var(--border);">
                        Deploy Responder
                    </h3>

                    <!-- Form: submit handled by setupFormHandlers() in app.js -->
                    <form id="deploy-form">

                        <!-- Select responder to deploy -->
                        <div class="form-group" style="margin-bottom:16px;">
                            <label class="form-label" for="d-responder">Responder Unit</label>
                            <!-- Populated by loadAlertsForSelect() in app.js -->
                            <select id="d-responder" class="form-select">
                                <option value="">-- Select Responder --</option>
                            </select>
                        </div>

                        <!-- Select target alert -->
                        <div class="form-group" style="margin-bottom:16px;">
                            <label class="form-label" for="d-alert">Target Incident</label>
                            <!-- Populated by loadAlertsForSelect() in app.js -->
                            <select id="d-alert" class="form-select">
                                <option value="">-- Select Alert --</option>
                            </select>
                        </div>

                        <button type="submit" class="btn btn-cyan btn-full" style="margin-top:20px">
                            DEPLOY UNIT
                        </button>

                    </form>

                    <!-- Informational note below the form -->
                    <hr class="divider">
                    <div style="font-size:0.8rem; color:var(--text-muted); line-height:1.7; font-family:var(--font-mono);">
                        <strong style="color:var(--text-secondary); display:block; margin-bottom:8px;">BROADCAST CHANNELS:</strong>
                        SMS Alert Network — Active<br>
                        Emergency Radio Freq — Active<br>
                        Field Commander App — Active<br>
                        Public Alert System — Active<br>
                        NGO Partner Feed — Active
                    </div>
                </div><!-- end right column -->

            </div><!-- end two-column grid -->
        </div><!-- end #page-create -->


        <!-- ====================================================
             PAGE: RESPONDERS
             Table of all emergency responders and their status.
             ==================================================== -->
        <div class="page" id="page-responders">

            <div class="page-header">
                <div>
                    <div class="page-title">Responder Units</div>
                    <div class="page-subtitle">All registered emergency response personnel and teams</div>
                </div>
                <!-- Reload button -->
                <button class="btn btn-secondary btn-sm" onclick="loadResponders()">Refresh</button>
            </div>

            <!-- Table wrapper with overflow scroll for narrow screens -->
            <div class="form-section" style="padding:0; overflow:auto;">
                <table class="data-table">
                    <thead>
                        <tr>
                            <!-- Table column headers -->
                            <th>Name / Unit</th>
                            <th>Type</th>
                            <th>Base Location</th>
                            <th>Status</th>
                            <th>Assigned Incident</th>
                            <th>Contact</th>
                        </tr>
                    </thead>
                    <!-- Populated by loadResponders() in app.js -->
                    <tbody id="responders-table-body">
                        <tr>
                            <td colspan="6">
                                <div class="loading-overlay"><div class="spinner"></div> Loading...</div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

        </div><!-- end #page-responders -->


        <!-- ====================================================
             PAGE: RESOURCES
             Grid of available emergency resources and supplies.
             ==================================================== -->
        <div class="page" id="page-resources">

            <div class="page-header">
                <div>
                    <div class="page-title">Resource Inventory</div>
                    <div class="page-subtitle">Emergency supplies, equipment, and logistics inventory</div>
                </div>
                <button class="btn btn-secondary btn-sm" onclick="loadResources()">Refresh</button>
            </div>

            <!-- Populated by loadResources() in app.js -->
            <div id="resources-grid-container">
                <div class="loading-overlay"><div class="spinner"></div> Loading resources...</div>
            </div>

        </div><!-- end #page-resources -->


        <!-- ====================================================
             PAGE: TACTICAL MAP
             Visual map showing alert pin locations.
             ==================================================== -->
        <div class="page" id="page-map">

            <div class="page-header">
                <div>
                    <div class="page-title">Tactical Map</div>
                    <div class="page-subtitle">Real-time incident locations and deployment visualization</div>
                </div>
                <!-- Reload map pins -->
                <button class="btn btn-secondary btn-sm" onclick="loadMap()">Refresh Pins</button>
            </div>

            <!-- Map container -->
            <div class="map-container">

                <!-- Map top bar with title and coordinate readout -->
                <div class="map-header">
                    <div style="font-family:var(--font-heading); font-size:0.8rem; letter-spacing:2px; text-transform:uppercase; color:var(--text-secondary);">
                        Incident Locations
                    </div>
                    <!-- Right side info -->
                    <div style="font-family:var(--font-mono); font-size:0.65rem; color:var(--text-muted);">
                        Grid Reference System &bull; Click pins for details
                    </div>
                </div>

                <!-- Map body: JS adds .map-pin elements here for each alert -->
                <div class="map-body" id="map-body">

                    <!-- Map legend: explains pin colors -->
                    <div class="map-legend">
                        <div class="legend-item">
                            <div class="legend-dot" style="background:var(--critical)"></div>
                            Critical
                        </div>
                        <div class="legend-item">
                            <div class="legend-dot" style="background:var(--high)"></div>
                            High
                        </div>
                        <div class="legend-item">
                            <div class="legend-dot" style="background:var(--medium)"></div>
                            Medium
                        </div>
                        <div class="legend-item">
                            <div class="legend-dot" style="background:var(--low)"></div>
                            Low
                        </div>
                    </div>

                </div><!-- end .map-body -->
            </div><!-- end .map-container -->

        </div><!-- end #page-map -->

    </main><!-- end .main-content -->
</div><!-- end .app-layout -->

<!-- ============================================================
     JAVASCRIPT
     Load app.js at the bottom of <body> so that all HTML
     elements exist in the DOM before the script runs.
     The "defer" attribute would also work at the top of <head>.
     ============================================================ -->
<script src="app.js"></script>

</body>
</html>
