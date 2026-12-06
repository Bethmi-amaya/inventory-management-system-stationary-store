<?php
require_once __DIR__ . '/../../includes/helpers.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Redirect to login page if not authenticated
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: ../../index.php');
    exit;
}

// Redirect standard users to dedicated read-only portal
if (($_SESSION['role'] ?? '') === 'user') {
    header('Location: ../user/dashboard.php');
    exit;
}

if (!function_exists('top')) {
function top($title, $active = '', $extraHeader = '') {
    $userName = $_SESSION['user_name'] ?? 'Admin';
    $userRole = $_SESSION['role'] ?? 'user';
    $catBadge = 0;
    $ordBadge = 0;
    $pendingUsers = 0;
    $isAdmin = ($userRole === 'admin');
    $isStockKeeper = ($userRole === 'stock_keeper');

    try {
        $catBadge = (int)q("SELECT COUNT(*) FROM categories")->fetchColumn();
        $ordBadge = (int)q("SELECT COUNT(*) FROM orders WHERE type='red' AND status='To buy'")->fetchColumn();
        if ($isAdmin) {
            $pendingUsers = (int)q("SELECT COUNT(*) FROM users WHERE status = 'pending'")->fetchColumn();
        }
    } catch (Throwable $e) {}

    // Stock Keeper only sees stock-related nav — no user approvals
    $navMain = [
        'dashboard.php'  => ['label' => 'Dashboard',   'icon' => '<svg viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="8" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="15" width="7" height="6" rx="1"/></svg>'],
        'categories.php' => ['label' => 'Categories',  'badge' => $catBadge, 'badge_color' => '#B45309', 'icon' => '<svg viewBox="0 0 24 24"><path d="M20.6 13.4l-7.2 7.2a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/><circle cx="7.5" cy="7.5" r="1.2"/></svg>'],
    ];

    $navStock = [
        'inventory.php'     => ['label' => 'Inventory',     'icon' => '<svg viewBox="0 0 24 24"><path d="M5 8h14M5 8a2 2 0 1 1-4 0 2 2 0 0 1 4 0zM19 8a2 2 0 1 1 4 0 2 2 0 0 1-4 0z"/><path d="M5 8v10a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8"/><path d="M10 12h4"/></svg>'],
        'receive_stock.php' => ['label' => 'Receive Stock', 'icon' => '<svg viewBox="0 0 24 24"><path d="M12 3v12"/><path d="M7 10l5 5 5-5"/><path d="M4 20h16"/></svg>'],
        'ledger.php' => ['label' => 'Stock Ledger', 'icon' => '<svg viewBox="0 0 24 24"><path d="M6 3h12a1 1 0 0 1 1 1v16a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1z"/><path d="M9 8h6M9 12h6M9 16h4"/></svg>'],
        'issue_notes.php' => ['label' => 'Issue Notes', 'icon' => '<svg viewBox="0 0 24 24"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h6"/></svg>'],
        'reports.php' => ['label' => 'Reports', 'icon' => '<svg viewBox="0 0 24 24"><path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/></svg>'],
        'settings.php' => ['label' => 'Settings', 'icon' => '<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>']
    ];
    ?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title) ?> - Stock Book</title>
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
    .logo {
      width: 40px; height: 40px;
      border-radius: 10px;
      flex-shrink: 0;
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
    .user {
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
    h2 { margin:0; font-size:18px; padding:14px 18px; border-bottom:1px solid var(--line); }

    /* ── Buttons ── */
    .btn {
      min-height: 40px;
      padding: 0 16px;
      border-radius: 8px;
      border: 0;
      background: var(--port);
      color: #fff;
      font-weight: 700;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 7px;
      text-decoration: none;
      transition: transform .14s, opacity .14s;
      font-size: 13.5px;
    }
    .btn:hover { transform:translateY(-1px); opacity:.92; }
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

    /* ── Stat cards ── */
    .stat {
      background:#fff;
      border:1px solid var(--line);
      border-radius:12px;
      box-shadow: var(--shadow);
      padding:16px 18px;
      border-top:5px solid var(--c,#0F766E);
    }
    .stat small { color:var(--mut); font-size:13.5px; }
    .stat div   { font-size:30px; font-weight:700; color:var(--c,#0F766E); margin-top:4px; }

    /* ── Stats grid ── */
    .stats { display:grid; grid-template-columns:repeat(auto-fit,minmax(190px,1fr)); gap:14px; }

    /* ── Table ── */
    table { width:100%; border-collapse:collapse; font-size:14px; }
    th { text-align:left; color:var(--mut); font-size:12.5px; padding:10px 16px; background:#FAFBFC; border-bottom:1px solid var(--line); }
    td { padding:12px 16px; border-top:1px solid #ECEEF2; vertical-align:middle; }
    tr:hover td { background:#F7F9FB; }
    .r { text-align:right; }

    /* ── Forms ── */
    label { display:flex; flex-direction:column; gap:4px; font-size:13px; color:var(--mut); }
    input, select {
      min-height:40px; padding:0 11px;
      border:1px solid #C3CAD2; border-radius:8px;
      background:#fff; color:var(--ink);
    }
    input:focus, select:focus { outline:3px solid #F2B705; border-color:#F2B705; }

    /* ── Row & Grid layouts ── */
    .row { display:flex; flex-wrap:wrap; gap:12px; align-items:flex-start; }
    .grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(200px,1fr)); gap:14px; }

    /* ── Alerts ── */
    .err     { padding:12px 16px; border-radius:10px; font-size:14px; font-weight:600; background:#FEE2E2; border:1px solid #FCA5A5; color:#991B1B; }
    .success { padding:12px 16px; border-radius:10px; font-size:14px; font-weight:600; background:#DEF7EC; border:1px solid #86EFAC; color:#03543F; }

    /* ── Status tags ── */
    .tag { display:inline-block; padding:2px 10px; border-radius:999px; font-size:12px; font-weight:700; }
    .tag.ok  { background:#D1FAE5; color:#065F46; }
    .tag.low { background:#FEF3C7; color:#92400E; }
    .tag.out { background:#FEE2E2; color:#991B1B; }

    /* ── Code chip ── */
    .code {
      font-family:ui-monospace,Consolas,monospace;
      font-size:12.5px; font-weight:700;
      background:#E8EBEF; border-radius:6px;
      padding:2px 7px; white-space:nowrap;
    }

    /* ── Details/accordion ── */
    details.box > summary { list-style:none; }
    details.box > summary::-webkit-details-marker { display:none; }

    /* ── Print ── */
    @media print {
      nav, .noprint { display:none !important; }
      body { background:#fff; }
      main { padding:0; max-width:none; }
    }

    /* ── Mobile ── */
    @media (max-width:760px) {
      .app { flex-direction:column; }
      nav { width:100%; height:auto; position:static; flex-direction:row; overflow-x:auto; padding:10px 12px; gap:4px; align-items:center; }
      .brand, .sec, .user { display:none; }
      nav a { white-space:nowrap; padding:10px 12px; }
      nav a.on::before { display:none; }
      main { padding:18px 16px; }
    }
  </style>
</head>
<body>
<div class="app">
  <nav aria-label="Main Navigation">
    <div class="brand">
      <div class="logo" style="background:#FFFFFF;padding:4px;overflow:hidden;border:1px solid rgba(255,255,255,0.22);display:flex;align-items:center;justify-content:center;border-radius:10px;width:44px;height:44px;flex-shrink:0">
        <img src="../../images/inventory_logo.png" alt="Inventory Management Logo" style="width:100%;height:100%;object-fit:contain">
      </div>
      <div>
        <b style="font-size:15px">Inventory Management</b>
        <small style="font-size:11px;color:#A0AEC0">Stationery &amp; Store</small>
      </div>
    </div>

    <div class="sec">MAIN</div>
    <?php foreach ($navMain as $url => $item): ?>
      <a href="<?= $url ?>" class="<?= $url === $active ? 'on' : '' ?>">
        <?= $item['icon'] ?>
        <span class="lbl"><?= $item['label'] ?></span>
        <?php if (!empty($item['badge'])): ?>
          <span class="badge" style="background:<?= $item['badge_color'] ?? '#0F766E' ?>"><?= $item['badge'] ?></span>
        <?php endif; ?>
      </a>
    <?php endforeach; ?>

    <div class="sec">STOCK</div>
    <?php foreach ($navStock as $url => $item): ?>
      <a href="<?= $url ?>" class="<?= $url === $active ? 'on' : '' ?>">
        <?= $item['icon'] ?>
        <span class="lbl"><?= $item['label'] ?></span>
        <?php if (!empty($item['badge'])): ?>
          <span class="badge" style="background:<?= $item['badge_color'] ?? '#0F766E' ?>"><?= $item['badge'] ?></span>
        <?php endif; ?>
      </a>
    <?php endforeach; ?>

    <div class="user">
      <div class="av"><?= strtoupper(substr($userName, 0, 2)) ?></div>
      <div style="flex:1;min-width:0;overflow:hidden">
        <b style="font-size:13.5px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;display:block"><?= e($userName) ?></b>
        <span class="pill" style="font-size:10px;padding:2px 7px;background:<?= $isAdmin ? '#0F766E' : ($isStockKeeper ? '#B45309' : '#4B5563') ?>">
          <?= strtoupper(str_replace('_', ' ', $userRole)) ?>
        </span>
      </div>
      <a class="logout-btn" href="../../logout.php" title="Sign out">Logout</a>
    </div>
  </nav>

  <main>
    <div class="top">
      <h1><?= e($title) ?></h1>
      <?= $extraHeader ?>
    </div>
<?php
}
}

if (!function_exists('bottom')) {
function bottom() {
    echo "\n  </main>\n</div>\n</body>\n</html>";
}
}
