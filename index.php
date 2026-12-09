<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
start_app_session();
require_admin_page();
$admin = admin_user();
$adminName = (string) $admin['username'];
$adminInitials = strtoupper(substr($adminName, 0, 2));
?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#f3f4ef">
  <meta name="csrf-token" content="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
  <title>SMART HELP | Lab assist</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Space+Mono:wght@400;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/styles.css?v=20261210-v23">
  <script src="assets/app.js?v=20261210-v23" defer></script>
</head>
<body>
  <div class="app-shell">
    <aside class="sidebar">
      <a class="brand" href="#overview" aria-label="SMART HELP home">
        <span class="brand-mark" aria-hidden="true">
          <svg viewBox="0 0 500 460" fill="currentColor">
            <path d="M125 24 C180 50 240 80 270 95 C230 85 170 60 125 35 Z" opacity="0.95" />
            <path fill-rule="evenodd" d="M28 48 L128 24 L128 410 L28 380 Z M45 92 H103 A3 3 0 0 1 106 95 V119 A3 3 0 0 1 103 122 H45 A3 3 0 0 1 42 119 V95 A3 3 0 0 1 45 92 Z M72 325 A11 11 0 1 0 72 347 A11 11 0 1 0 72 325 Z" />
            <polygon points="128,24 270,95 270,340 128,410" />
            <path d="M128,410 C160,390 185,370 200,360 C175,380 150,398 128,410 Z" opacity="0.9" />
            <ellipse cx="305" cy="338" rx="58" ry="22" />
            <rect x="293" y="295" width="24" height="35" rx="2" />
            <path fill-rule="evenodd" d="M183 125 H427 A8 8 0 0 1 435 133 V292 A8 8 0 0 1 427 300 H183 A8 8 0 0 1 175 292 V133 A8 8 0 0 1 183 125 Z M190 136 H420 A4 4 0 0 1 424 140 V284 A4 4 0 0 1 420 288 H190 A4 4 0 0 1 186 284 V140 A4 4 0 0 1 190 136 Z" />
            <path d="M192 142 Q230 142 270 142 C200 170 192 230 192 280 Z" opacity="0.35" />
            <polygon points="198,370 415,370 380,446 175,446" />
            <path d="M185,454 L370,454" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" />
          </svg>
        </span>
        <span>SMART HELP<span class="brand-period">.</span></span>
      </a>
      <div class="workspace-label">BSInfoTech Laboratory</div>
      <nav class="primary-nav" aria-label="Main navigation">
        <a class="nav-item is-active" data-view="dashboard" href="#overview"><span class="nav-icon">◫</span>Dashboard</a>
        <a class="nav-item nav-help" data-view="help" href="#help"><span class="nav-icon">⚑</span>Help requests<span class="nav-count" id="navHelpCount">0</span></a>
        <a class="nav-item nav-pending" data-view="pending" href="#pending"><span class="nav-icon">⚒</span>Pending fix<span class="nav-count" id="navPendingCount">0</span></a>
        <a class="nav-item" data-view="stations" href="#stations"><span class="nav-icon">⌘</span>Computer labs</a>
        <a class="nav-item" data-view="resolved" href="#activity"><span class="nav-icon">◷</span>Activity log</a>
      </nav>
      <div class="sidebar-spacer"></div>
      <div class="connection-card">
        <div class="connection-heading"><span class="status-dot"></span>System online</div>
        <p>API connected<br><span id="lastSynced">Waiting for first sync</span></p>
      </div>
      <div class="profile-row">
        <div class="avatar"><?= htmlspecialchars($adminInitials, ENT_QUOTES, 'UTF-8') ?></div>
        <div><strong><?= htmlspecialchars($adminName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></strong><span>Administrator</span></div>
        <form class="logout-form" action="logout.php" method="post">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
          <button class="logout-button" type="submit" title="Log out" aria-label="Log out">↪</button>
        </form>
      </div>
    </aside>

    <main class="main-content" id="overview">
      <header class="topbar">
        <div class="breadcrumb"><strong>Dashboard</strong></div>
        <div class="topbar-actions">
          <div class="live-indicator"><span class="pulse-dot"></span>LIVE</div>
          <button class="test-request-button" id="simulateButton" type="button" aria-label="Simulate help request" title="Simulate student help request">
            <span class="test-icon">⚡</span><span>Simulate request</span>
          </button>
          <button class="test-request-button collision-button" id="collisionButton" type="button" aria-label="Simulate signal collision" title="Test a signal collision: red LED, wait 5 seconds, then resend">
            <span class="test-icon">✕</span><span>Simulate collision</span>
          </button>
          <div class="bell-wrap">
            <button class="icon-button" id="notificationToggle" type="button" aria-label="Notifications" title="Notifications" aria-haspopup="true" aria-expanded="false" aria-controls="notifPanel">
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg>
              <span class="bell-badge" id="bellBadge" hidden>0</span>
            </button>
            <div class="notif-panel" id="notifPanel" role="dialog" aria-label="Notifications" hidden>
              <div class="notif-panel-head"><strong>Notifications</strong><button class="notif-clear" id="notifClear" type="button">Clear all</button></div>
              <div class="notif-list" id="notifList"></div>
              <button class="notif-desktop" id="notifDesktop" type="button" hidden>Enable desktop notifications</button>
            </div>
          </div>
          <button class="icon-button" id="soundToggle" type="button" aria-label="Turn alert sound off" title="Turn alert sound off">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M11 5 6 9H3v6h3l5 4zM15 9a5 5 0 0 1 0 6M18 6a9 9 0 0 1 0 12"/></svg>
          </button>
        </div>
      </header>

      <section class="page-heading">
        <div>
          <h1>Dashboard<span class="heading-period">.</span></h1>
          <p class="page-subtitle">Live overview of your computer labs, help requests and button signals.</p>
        </div>
      </section>

      <section class="metrics" aria-label="Request summary">
        <article class="metric metric-open metric-nav" data-nav-to="help" data-help-filter="open" role="button" tabindex="0" title="Open Help requests: awaiting help" aria-label="WORKSTATION – click to show requests awaiting help"><div class="metric-label">WORKSTATION <span class="metric-marker"></span></div><div class="metric-bottom"><strong id="openCount">0</strong><span>open requests</span></div></article>
        <article class="metric metric-nav" data-nav-to="help" data-help-filter="acknowledged" role="button" tabindex="0" title="Open Help requests: being handled" aria-label="OPEN REQUEST – click to show acknowledged requests being handled"><div class="metric-label">OPEN REQUEST</div><div class="metric-bottom"><strong id="ackCount">0</strong><span>being handled</span></div></article>
        <article class="metric metric-need-help metric-nav" data-nav-to="help" data-help-filter="all" role="button" tabindex="0" title="Open Help requests: all active" aria-label="NEED HELP – click to show all active requests"><div class="metric-label">NEED HELP</div><div class="metric-bottom"><strong id="needHelpCount">0</strong><span>awaiting assistance</span></div></article>
        <article class="metric metric-nav" data-nav-to="stations" role="button" tabindex="0" title="View Computer labs" aria-label="CONNECTED STATIONS – click to view Computer labs"><div class="metric-label">CONNECTED STATIONS</div><div class="metric-bottom"><strong id="stationCount">0<span class="metric-total"> / 5</span></strong><span>online now</span></div></article>
        <article class="metric metric-pending metric-nav" data-nav-to="pending" role="button" tabindex="0" title="Show workstations pending a fix" aria-label="PENDING FIX – click to show unresolved workstations"><div class="metric-label">PENDING FIX</div><div class="metric-bottom"><strong id="pendingFixCount">0</strong><span id="pendingFixDetail">pending repair</span></div></article>
      </section>

      <section class="pending-view" id="pending" aria-labelledby="pendingHeading">
        <div class="help-summary" aria-label="Pending fix summary">
          <div class="help-stat is-repair"><span>Workstations pending</span><strong id="pendingTotalCount">0</strong></div>
          <div class="help-stat is-waiting"><span>From previous days</span><strong id="pendingEarlierCount">0</strong></div>
          <div class="help-stat is-handling"><span>Flagged today</span><strong id="pendingTodayCount">0</strong></div>
          <div class="help-stat"><span>Oldest pending</span><strong id="pendingOldestDays">--</strong></div>
        </div>
        <div class="help-panel">
          <div class="section-heading">
            <div><h2 id="pendingHeading">Unresolved / Pending fix</h2><p>Oldest first · flagged as "Needs fix", or still unresolved at the end of the day</p></div>
          </div>
          <div class="pending-list" id="pendingList" aria-live="polite"></div>
        </div>
      </section>

      <section class="help-view" id="help" aria-labelledby="helpHeading">
        <div class="help-summary" aria-label="Help request summary">
          <div class="help-stat is-waiting"><span>Awaiting help</span><strong id="helpWaitingCount">0</strong></div>
          <div class="help-stat is-handling"><span>Being handled</span><strong id="helpHandlingCount">0</strong></div>
          <div class="help-stat"><span>Longest wait</span><strong id="helpLongestWait">--:--</strong></div>
          <div class="help-stat is-repair"><span>PCs under repair</span><strong id="helpRepairCount">0</strong></div>
        </div>
        <div class="help-panel">
          <div class="section-heading">
            <div><h2 id="helpHeading">Students needing help</h2><p>First come, first served · the oldest request stays at #1 <span class="queue-live-dot"></span></p></div>
            <div class="filters" role="group" aria-label="Filter help requests">
              <button class="filter-button is-selected" data-help-filter="all" type="button">All active <span id="helpAllCount">0</span></button>
              <button class="filter-button" data-help-filter="open" type="button">Awaiting <span id="helpOpenCount">0</span></button>
              <button class="filter-button" data-help-filter="acknowledged" type="button">Being handled <span id="helpAckCount">0</span></button>
            </div>
          </div>
          <div class="help-table" role="table" aria-label="Help requests, oldest first">
            <div class="help-row help-head" role="row">
              <span role="columnheader">#</span><span role="columnheader">Laboratory</span><span role="columnheader">PC</span><span role="columnheader">Issue</span><span role="columnheader">Requested</span><span role="columnheader">Status</span><span role="columnheader">Actions</span>
            </div>
            <div id="helpList" role="rowgroup" aria-live="polite"></div>
          </div>
        </div>
      </section>

      <div class="content-grid">
        <div class="dashboard-main" aria-label="Dashboard overview">
          <section class="dash-card">
            <div class="dash-card-head"><div><h2>Queue right now</h2><p>First come, first served · the first 5 in line</p></div><a href="#help" class="dash-link" data-dash-go="help" id="dashQueueMore">Open Help requests →</a></div>
            <ol class="dash-queue" id="dashQueue"></ol>
          </section>
          <section class="dash-card">
            <div class="dash-card-head"><div><h2>Labs at a glance</h2><p>25 PCs per lab · click a lab to manage it</p></div><a href="#stations" class="dash-link" data-dash-go="stations">Computer labs →</a></div>
            <div class="dash-legend" aria-hidden="true"><span><i class="seg-ok"></i>Available</span><span><i class="seg-help"></i>Needs help</span><span><i class="seg-repair"></i>Under repair</span><span><i class="seg-offline"></i>Offline</span></div>
            <div class="dash-labs" id="dashLabs"></div>
          </section>
          <div class="dash-split">
            <section class="dash-card">
              <div class="dash-card-head"><div><h2>Today</h2><p>Help requests since midnight</p></div></div>
              <div class="dash-kpis">
                <div class="kpi kpi-requests"><span>Requests</span><strong id="dashToday">0</strong><em>help buttons pressed</em></div>
                <div class="kpi kpi-resolved"><span>Resolved</span><strong id="dashResolvedToday">0</strong><em>problems solved</em></div>
                <div class="kpi kpi-response"><span>Avg. response</span><strong id="dashAvgResponse">--</strong><em>press → Start helping</em></div>
                <div class="kpi kpi-fix"><span>Avg. fix time</span><strong id="dashAvgFix">--</strong><em>press → resolved</em></div>
              </div>
              <div class="dash-chart-head"><span>Requests per hour</span><span id="dashChartPeak"></span></div>
              <div class="dash-chart-legend" aria-hidden="true"><span><i class="lg-past"></i>Requests in that hour</span><span><i class="lg-now"></i>Current hour</span></div>
              <div class="dash-chart" id="dashChart" role="img" aria-label="Requests per hour today"></div>
              <div class="dash-chart-axis" aria-hidden="true"><span>12 AM</span><span>6 AM</span><span>12 PM</span><span>6 PM</span><span>11 PM</span></div>
              <details class="dash-table"><summary>Show as table</summary><table><thead><tr><th>Hour</th><th>Requests</th></tr></thead><tbody id="dashChartTable"></tbody></table></details>
            </section>
            <section class="dash-card">
              <div class="dash-card-head"><div><h2>Recent activity</h2><p>Last resolved and fixed requests</p></div><a href="#activity" class="dash-link" data-dash-go="resolved">Activity log →</a></div>
              <ul class="dash-recent" id="dashRecent"></ul>
            </section>
          </div>
        </div>
        <section class="requests-panel" id="activity">
          <div class="section-heading">
            <div><h2 id="requestHeading" tabindex="-1">Incoming requests</h2><p id="requestDescription">Live queue <span class="queue-live-dot"></span></p></div>
            <div class="filters" role="group" aria-label="Filter requests">
              <button class="filter-button is-selected" data-filter="active" type="button">Active <span id="activeFilterCount">0</span></button>
              <button class="filter-button" data-filter="handling" type="button">Handling <span id="handlingFilterCount">0</span></button>
              <button class="filter-button" data-filter="resolved" type="button">Resolved <span id="resolvedFilterCount">0</span></button>
              <button class="filter-button" data-filter="all" type="button">All</button>
            </div>
          </div>
          <div class="request-list" id="requestList" aria-live="polite" aria-busy="true"></div>
          <nav class="request-pagination" id="requestPagination" aria-label="Request pages" hidden>
            <span class="pagination-summary" id="paginationSummary"></span>
            <div class="pagination-controls">
              <button class="pagination-button" data-page-step="-1" type="button">Previous</button>
              <span class="pagination-page" id="paginationPage"></span>
              <button class="pagination-button" data-page-step="1" type="button">Next</button>
            </div>
          </nav>
        </section>

        <aside class="right-rail" id="stations">
          <section class="stations-panel">
            <div class="section-heading compact-heading"><div><h2>Lab stations</h2><p>Device status</p></div><button class="text-button" id="refreshButton" type="button" title="Refresh station status">Refresh <span>↻</span></button></div>
            <div class="station-list" id="stationList"></div>
          </section>
          <section class="station-detail-panel" id="stationDetail" aria-label="Selected lab computers" aria-live="polite" hidden></section>
          <section class="flow-panel">
            <div class="flow-panel-top"><span class="flow-icon">⌁</span><span class="flow-kicker">IOT SIGNAL PATH</span><span class="flow-live" id="flowLive" data-state="ready"><i></i> READY</span></div>
            <div class="flow-track" aria-label="Sensor to microcontroller to actuator to interface">
              <div class="flow-step"><span class="flow-symbol sensor-symbol">●</span><span>Sensor</span></div><span class="flow-arrow">→</span>
              <div class="flow-step"><span class="flow-symbol board-symbol">▦</span><span>ESP32</span></div><span class="flow-arrow">→</span>
              <div class="flow-step"><span class="flow-symbol actuator-symbol">◉</span><span>Alert</span></div><span class="flow-arrow">→</span>
              <div class="flow-step"><span class="flow-symbol interface-symbol">▤</span><span>Desk</span></div>
            </div>
            <div class="led-board" aria-label="Help button LED status" aria-live="polite">
              <div class="led-module led-module-green" id="greenLed">
                <span class="led-bulb" aria-hidden="true"></span>
                <div class="led-module-text"><strong>Green LED</strong><span id="greenLedText">Waiting for a button press</span></div>
                <span class="led-module-timer" id="greenLedTimer">OFF</span>
                <span class="led-progress" aria-hidden="true"><i id="greenLedBar"></i></span>
              </div>
              <div class="led-module led-module-red" id="redLed">
                <span class="led-bulb" aria-hidden="true"></span>
                <div class="led-module-text"><strong>Red LED</strong><span id="redLedText">No collisions</span></div>
                <span class="led-module-timer" id="redLedTimer">OFF</span>
                <span class="led-progress" aria-hidden="true"><i id="redLedBar"></i></span>
              </div>
            </div>
            <p class="flow-caption">Green <span>·</span> relayed &nbsp;&nbsp; Red <span>·</span> collision, retry in 5 s</p>
          </section>
          <div class="endpoint-note"><span class="endpoint-pip"></span><span>DEVICE ENDPOINT</span><code>/api.php</code><button id="copyEndpoint" type="button" title="Copy API URL" aria-label="Copy API URL">⧉</button></div>
        </aside>
      </div>
      <footer class="page-footer"><span>SMART HELP LAB ASSIST</span><span>LOCAL NETWORK <i></i> API POLLING EVERY 2 SEC</span></footer>
    </main>
  </div>
  <div class="toast-region" id="toastRegion" aria-live="polite" aria-atomic="true"></div>
</body>
</html>
