<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Auth guard — admin only
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: ../../index.php');
    exit;
}
if ($_SESSION['role'] !== 'admin') {
    header('Location: ../../index.php?error=not_admin');
    exit;
}

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/helpers.php';

if (!function_exists('admin_top')) {
function admin_top(string $title, string $active = '', string $extraHeader = '') {
    $userName    = $_SESSION['user_name'] ?? 'Admin';
    $userRole    = $_SESSION['role']      ?? 'admin';

    // Live badge counts
    $pendingUsers = 0;
    $lowStock     = 0;
    $totalItems   = 0;
    try {
        $pendingUsers = (int) q("SELECT COUNT(*) FROM users WHERE status = 'pending'")->fetchColumn();
        $totalItems   = (int) q("SELECT COUNT(*) FROM items")->fetchColumn();
        $lowStock     = (int) q("SELECT COUNT(*) FROM item_balances WHERE balance <= reorder_level AND reorder_level > 0")->fetchColumn();
    } catch (Throwable $e) {}

    $navMain = [
        'dashboard.php'  => [
            'label' => 'Dashboard',
            'icon'  => '<svg viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="8" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="15" width="7" height="6" rx="1"/></svg>',
        ],
        'users.php'      => [
            'label'       => 'User Approvals',
            'badge'       => $pendingUsers,
            'badge_color' => '#B45309',
            'icon'        => '<svg viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
        ],
        'categories.php' => [
            'label' => 'Categories',
            'icon'  => '<svg viewBox="0 0 24 24"><path d="M20.6 13.4l-7.2 7.2a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/><circle cx="7.5" cy="7.5" r="1.2"/></svg>',
        ],
    ];

    $navStock = [
        'inventory.php'     => [
            'label' => 'Inventory',
            'badge'       => $lowStock > 0 ? $lowStock : 0,
            'badge_color' => '#B42318',
            'icon'  => '<svg viewBox="0 0 24 24"><path d="M5 8h14M5 8a2 2 0 1 1-4 0 2 2 0 0 1 4 0zM19 8a2 2 0 1 1 4 0 2 2 0 0 1-4 0z"/><path d="M5 8v10a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8"/><path d="M10 12h4"/></svg>',
        ],
        'receive_stock.php' => [
            'label' => 'Receive Stock',
            'icon'  => '<svg viewBox="0 0 24 24"><path d="M12 3v12"/><path d="M7 10l5 5 5-5"/><path d="M4 20h16"/></svg>',
        ],
        'ledger.php'        => [
            'label' => 'Stock Ledger',
            'icon'  => '<svg viewBox="0 0 24 24"><path d="M6 3h12a1 1 0 0 1 1 1v16a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1z"/><path d="M9 8h6M9 12h6M9 16h4"/></svg>',
        ],
        'issue_notes.php'   => [
            'label' => 'Issue Notes',
            'icon'  => '<svg viewBox="0 0 24 24"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h6"/></svg>',
        ],
    ];

    $navReports = [
        'reports.php'   => [
            'label' => 'Reports',
            'icon'  => '<svg viewBox="0 0 24 24"><path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/></svg>',
        ],
        'audit_log.php' => [
            'label' => 'Audit Log',
            'icon'  => '<svg viewBox="0 0 24 24"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>',
        ],
        'settings.php'  => [
            'label' => 'Settings',
            'icon'  => '<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>',
        ],
    ];
    ?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title) ?> — Admin Panel</title>
  <style>
    /* ── Reset & tokens ── */
    :root {
      --ink:    #17202A;
      --mut:    #52606D;
      --bg:     #F4F5F7;
      --line:   #DDE1E6;
      --red:    #B42318;
      --blue:   #1D4ED8;
      --port:   #0F766E;
      --amber:  #B45309;
      --panel:  #ffffff;
      --shadow: 0 18px 42px rgba(23,32,42,.08);
      --nav-w:  248px;
      --nav-bg: #0D1B2A;
    }
    *, *::before, *::after { box-sizing: border-box; }
    body { margin:0; font-family: system-ui,-apple-system,Segoe UI,sans-serif; color:var(--ink); background:var(--bg); }
    button, input, select, a { font:inherit; }

    /* ── App shell ── */
    .app { display:flex; min-height:100vh; }

    /* ── Sidebar nav ── */
    nav {
      width: var(--nav-w);
      flex-shrink: 0;
      background: var(--nav-bg);
      color: #fff;
      padding: 0 12px 16px;
      display: flex;
      flex-direction: column;
      gap: 2px;
      position: sticky;
      top: 0;
      height: 100vh;
      overflow-y: auto;
      overflow-x: hidden;
      transition: width .22s cubic-bezier(.4,0,.2,1);
      z-index: 100;
    }

    /* ── Brand header ── */
    .brand {
      display: flex;
      align-items: center;
      gap: 10px;
      padding: 18px 10px 14px;
      border-bottom: 1px solid rgba(255,255,255,.08);
      margin-bottom: 8px;
    }
    .logo-wrap {
      width: 40px;
      height: 40px;
      border-radius: 10px;
      background: #fff;
      border: 1px solid rgba(255,255,255,.18);
      display: grid;
      place-items: center;
      flex-shrink: 0;
      overflow: hidden;
      padding: 2px;
    }
    .logo-wrap img { width:100%; height:100%; object-fit:contain; border-radius:8px; }
    .brand-text b   { font-size:15px; display:block; line-height:1.3; }
    .brand-text small { font-size:11px; color:#8FA8C0; }

    /* Admin badge in brand */
    .admin-badge {
      display: inline-block;
      background: var(--port);
      color: #fff;
      font-size: 9px;
      font-weight: 800;
      letter-spacing: .06em;
      padding: 2px 6px;
      border-radius: 999px;
      margin-top: 2px;
    }

    /* ── Section dividers ── */
    .sec {
      font-size: 10.5px;
      letter-spacing: .1em;
      color: #5B7A99;
      padding: 14px 10px 5px;
      font-weight: 800;
      text-transform: uppercase;
    }

    /* ── Nav links ── */
    nav a {
      display: flex;
      align-items: center;
      gap: 11px;
      padding: 10px 12px;
      color: #A8BFCF;
      text-decoration: none;
      border-radius: 10px;
      position: relative;
      min-height: 44px;
      transition: background .14s, color .14s;
      white-space: nowrap;
    }
    nav a:hover { background: rgba(255,255,255,.08); color:#fff; }
    nav a:focus-visible { outline: 3px solid #F2B705; outline-offset:2px; }
    nav a.on {
      background: #fff;
      color: var(--ink);
      font-weight: 700;
    }
    nav a.on::before {
      content: "";
      position: absolute;
      left: -12px;
      top: 10px; bottom: 10px;
      width: 4px;
      border-radius: 0 4px 4px 0;
      background: #F2B705;
    }
    nav svg {
      width: 20px; height: 20px;
      flex-shrink: 0;
      fill: none;
      stroke: currentColor;
      stroke-width: 1.8;
      stroke-linecap: round;
      stroke-linejoin: round;
    }
    .lbl { flex: 1; }

    /* ── Badges ── */
    .badge {
      margin-left: auto;
      min-width: 22px;
      padding: 2px 7px;
      border-radius: 999px;
      font-size: 11px;
      font-weight: 700;
      text-align: center;
      color: #fff;
    }
    .badge:empty { display:none; }

    /* ── User footer ── */
    .user-footer {
      margin-top: auto;
      display: flex;
      align-items: center;
      gap: 10px;
      padding: 12px 8px 8px;
      border-top: 1px solid rgba(255,255,255,.1);
    }
    .av {
      width: 36px; height: 36px;
      border-radius: 50%;
      background: var(--port);
      display: grid;
      place-items: center;
      font-weight: 700;
      font-size: 13px;
      flex-shrink: 0;
      color: #fff;
    }
    .user-info { flex:1; min-width:0; overflow:hidden; }
    .user-info b  { font-size:13px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; display:block; }
    .user-info small { font-size:11px; color:#8FA8C0; }
    .pill {
      display: inline-flex; align-items:center; justify-content:center;
      color:#fff; border-radius:999px; padding:2px 8px;
      font-size:10px; font-weight:700; border:0;
    }
    .logout-btn {
      color:#ff9b9b;
      text-decoration:none;
      font-size:12px;
      padding:4px 8px;
      border-radius:6px;
      background:rgba(255,255,255,.06);
      white-space:nowrap;
    }
    .logout-btn:hover { background:rgba(220,38,38,.22); color:#fff; }

    /* ── Collapse toggle ── */
    .collapse-btn {
      background: none;
      border: 1px solid rgba(255,255,255,.15);
      color: #8FA8C0;
      border-radius: 8px;
      min-height: 38px;
      cursor: pointer;
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      margin-top: 8px;
      transition: background .14s;
    }
    .collapse-btn:hover { background:rgba(255,255,255,.08); color:#fff; }
    .collapse-btn:focus-visible { outline:3px solid #F2B705; outline-offset:2px; }

    /* ── Collapsed state ── */
    .mini nav { width: 72px; }
    .mini .lbl,
    .mini .brand-text,
    .mini .sec,
    .mini .user-info,
    .mini .badge,
    .mini .logout-btn { display:none; }
    .mini nav a { justify-content:center; padding:11px; }
    .mini .brand { justify-content:center; padding:14px 0; }
    .mini .user-footer { justify-content:center; }
    .mini .collapse-btn svg { transform:rotate(180deg); }
    .mini nav a.on::before { display:none; }

    /* ── Main content ── */
    main {
      flex: 1;
      padding: 28px 32px;
      display: flex;
      flex-direction: column;
      gap: 20px;
      max-width: 1240px;
    }

    /* ── Top bar ── */
    .top {
      display: flex;
      justify-content: space-between;
      align-items: center;
      flex-wrap: wrap;
      gap: 12px;
    }
    h1 { margin:0; font-size:26px; }

    /* ── Buttons ── */
    .btn {
      min-height: 44px;
      padding: 0 18px;
      border-radius: 8px;
      border: 0;
      color: #fff;
      font-weight: 700;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 7px;
      text-decoration: none;
      transition: transform .14s, opacity .14s;
      font-size: 14px;
    }
    .btn:hover { transform:translateY(-1px); opacity:.92; }
    .btn:active { transform:translateY(0); }
    .btn:focus-visible { outline:3px solid #F2B705; outline-offset:2px; }
    .btn-sm { min-height:34px; padding:0 12px; font-size:13px; border-radius:7px; }
    .btn.o { background:#6B7785; }
    .btn.g { background:#0F766E; }
    .btn.b { background:#1D4ED8; }
    .btn.d { background:#B42318; }
    .btn.s { min-height:32px; padding:0 10px; font-size:12.5px; border-radius:6px; }

    /* ── Cards / boxes ── */
    .box {
      background:#fff;
      border:1px solid var(--line);
      border-radius:12px;
      box-shadow: var(--shadow);
    }
    .pad { padding: 18px 20px; }
    .stat {
      background:#fff;
      border:1px solid var(--line);
      border-radius:12px;
      box-shadow: var(--shadow);
      padding:16px 18px;
      border-top:5px solid var(--c,#0F766E);
    }
    .stat small { color:var(--mut); font-size:13.5px; }
    .stat .num  { font-size:32px; font-weight:700; color:var(--c,#0F766E); }
    .stat div   { font-size:30px; font-weight:700; color:var(--c,#0F766E); margin-top:4px; }
    .row { display:flex; flex-wrap:wrap; gap:12px; align-items:flex-start; }
    .grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(200px,1fr)); gap:14px; }

    /* ── Stats grid ── */
    .stats { display:grid; grid-template-columns:repeat(auto-fit,minmax(190px,1fr)); gap:14px; }

    /* ── Two-col layout ── */
    .two { display:grid; grid-template-columns:repeat(auto-fit,minmax(340px,1fr)); gap:16px; }

    /* ── Box headings ── */
    .box-head {
      padding:14px 18px;
      font-weight:700;
      font-size:15px;
      border-bottom:1px solid var(--line);
      display:flex;
      justify-content:space-between;
      align-items:center;
      flex-wrap:wrap;
      gap:8px;
    }

    /* ── Table ── */
    table { width:100%; border-collapse:collapse; font-size:14.5px; }
    th { text-align:left; color:var(--mut); font-size:12.5px; padding:10px 16px; background:#FAFBFC; }
    td { padding:12px 16px; border-top:1px solid #ECEEF2; vertical-align:middle; }
    tr:hover td { background:#F7F9FB; }
    .r { text-align:right; }

    /* ── Forms ── */
    label { display:flex; flex-direction:column; gap:4px; font-size:13.5px; color:var(--mut); margin-bottom:12px; }
    input, select {
      min-height:44px; padding:0 12px;
      border:1px solid #C3CAD2; border-radius:9px;
      background:#fff; color:var(--ink);
    }
    input:focus, select:focus { outline:3px solid #F2B705; border-color:#F2B705; }

    /* ── Dialog ── */
    dialog {
      border:0; border-radius:14px; padding:24px;
      width:min(400px,94vw);
      box-shadow: 0 24px 60px rgba(23,32,42,.18);
    }
    dialog::backdrop { background:rgba(13,27,42,.5); }
    .dlg-title { font-size:17px; font-weight:700; margin:0 0 16px; }
    .acts { display:flex; gap:10px; justify-content:flex-end; margin-top:16px; }

    /* ── Status tags ── */
    .tag {
      display:inline-block; padding:2px 10px;
      border-radius:999px; font-size:12px; font-weight:700;
    }
    .tag.ok  { background:#D1FAE5; color:#065F46; }
    .tag.low { background:#FEF3C7; color:#92400E; }
    .tag.out { background:#FEE2E2; color:#991B1B; }

    /* ── Alerts ── */
    .alert { padding:12px 16px; border-radius:10px; font-size:14px; font-weight:600; margin-bottom:4px; }
    .alert.ok  { background:#DEF7EC; border:1px solid #86EFAC; color:#03543F; }
    .alert.err { background:#FEE2E2; border:1px solid #FCA5A5; color:#991B1B; }

    @keyframes pulse-gold {
      0%, 100% { transform: scale(1); }
      50% { transform: scale(1.04); }
    }

    /* ── Code chip ── */
    .code {
      font-family:ui-monospace,Consolas,monospace;
      font-size:12.5px; font-weight:700;
      background:#E8EBEF; border-radius:6px;
      padding:2px 7px; white-space:nowrap;
    }

    /* ── Print ── */
    @media print {
      nav, .noprint { display:none !important; }
      body { background:#fff; }
      main { padding:0; max-width:none; }
    }

    /* ── Mobile ── */
    @media (max-width:760px) {
      .app, .mini .app { flex-direction:column; }
      nav, .mini nav {
        width:100%; height:auto; position:static;
        flex-direction:row; overflow-x:auto;
        padding:10px 12px; gap:4px; align-items:center;
      }
      .brand, .sec, .user-footer, .collapse-btn { display:none; }
      nav a, .mini nav a {
        white-space:nowrap; justify-content:flex-start; padding:10px 12px;
      }
      .mini .lbl { display:inline; }
      nav a.on::before { display:none; }
      main { padding:18px 16px; }
    }
  </style>
</head>
<body>
<div class="app" id="appShell">

  <!-- ════════════════ SIDEBAR ════════════════ -->
  <nav id="adminNav" aria-label="Admin Navigation">

    <!-- Brand -->
    <div class="brand">
      <div class="logo-wrap" style="display:flex;align-items:center;justify-content:center;background:#FFFFFF;border:1px solid rgba(255,255,255,0.22);border-radius:10px;padding:4px;width:44px;height:44px;flex-shrink:0">
        <img src="../../images/inventory_logo.png" alt="Inventory Management Logo" style="width:100%;height:100%;object-fit:contain">
      </div>
      <div class="brand-text">
        <b>Inventory Management</b>
        <small>Stationery &amp; Store</small>
        <span class="admin-badge">ADMIN</span>
      </div>
    </div>

    <!-- MAIN section -->
    <div class="sec">Main</div>
    <?php foreach ($navMain as $url => $item): ?>
      <a href="<?= $url ?>" class="<?= basename($url) === $active ? 'on' : '' ?>" title="<?= e($item['label']) ?>">
        <?= $item['icon'] ?>
        <span class="lbl"><?= e($item['label']) ?></span>
        <?php if (!empty($item['badge'])): ?>
          <span class="badge" style="background:<?= $item['badge_color'] ?? '#B45309' ?>"><?= (int)$item['badge'] ?></span>
        <?php endif; ?>
      </a>
    <?php endforeach; ?>

    <!-- STOCK section -->
    <div class="sec">Stock</div>
    <?php foreach ($navStock as $url => $item): ?>
      <a href="<?= $url ?>" class="<?= basename($url) === $active ? 'on' : '' ?>" title="<?= e($item['label']) ?>">
        <?= $item['icon'] ?>
        <span class="lbl"><?= e($item['label']) ?></span>
        <?php if (!empty($item['badge'])): ?>
          <span class="badge" style="background:<?= $item['badge_color'] ?? '#B42318' ?>"><?= (int)$item['badge'] ?></span>
        <?php endif; ?>
      </a>
    <?php endforeach; ?>

    <!-- REPORTS section -->
    <div class="sec">Reports</div>
    <?php foreach ($navReports as $url => $item): ?>
      <a href="<?= $url ?>" class="<?= basename($url) === $active ? 'on' : '' ?>" title="<?= e($item['label']) ?>">
        <?= $item['icon'] ?>
        <span class="lbl"><?= e($item['label']) ?></span>
      </a>
    <?php endforeach; ?>

    <!-- User footer -->
    <div class="user-footer">
      <div class="av"><?= strtoupper(substr($userName, 0, 2)) ?></div>
      <div class="user-info">
        <b><?= e($userName) ?></b>
        <span class="pill" style="background:#0F766E;font-size:10px">ADMIN</span>
      </div>
      <a class="logout-btn" href="../../logout.php" title="Sign out">Logout</a>
    </div>

    <!-- Collapse button -->
    <button class="collapse-btn" id="bCollapse" aria-label="Collapse sidebar">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg>
      <span class="lbl">Collapse</span>
    </button>

  </nav>
  <!-- ════════════════ END SIDEBAR ════════════════ -->

  <main>
    <div class="top">
      <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap">
        <h1><?= e($title) ?></h1>
        <?php if ($pendingUsers > 0): ?>
          <a href="users.php" title="View pending registration approvals" style="display:inline-flex;align-items:center;gap:6px;background:#FEF3C7;color:#92400E;border:1px solid #FCD34D;padding:4px 12px;border-radius:999px;font-size:12.5px;font-weight:700;text-decoration:none;box-shadow:0 1px 3px rgba(180,83,9,0.1);animation:pulse-gold 2.5s infinite">
            <span style="font-size:14px">🔔</span>
            <span><?= $pendingUsers ?> Pending Approval<?= $pendingUsers > 1 ? 's' : '' ?></span>
          </a>
        <?php endif; ?>
      </div>
      <?= $extraHeader ?>
    </div>

<?php
}
}

if (!function_exists('admin_bottom')) {
function admin_bottom() {
    echo '
  </main>
</div><!-- .app -->

<script>
  /* Sidebar collapse toggle */
  (function(){
    var shell = document.getElementById("appShell");
    var btn   = document.getElementById("bCollapse");
    var key   = "admin_nav_collapsed";
    if(!btn || !shell) return;
    if(localStorage.getItem(key) === "1") shell.classList.add("mini");
    btn.addEventListener("click", function(){
      shell.classList.toggle("mini");
      localStorage.setItem(key, shell.classList.contains("mini") ? "1" : "0");
    });
  })();
</script>
</body>
</html>';
}
}

