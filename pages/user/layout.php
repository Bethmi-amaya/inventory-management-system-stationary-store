<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Redirect to login page if not authenticated
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: ../../index.php');
    exit;
}

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/helpers.php';

if (!function_exists('user_top')) {
function user_top(string $title, string $active = '', string $extraHeader = '') {
    $userName = $_SESSION['user_name'] ?? 'User';
    $userRole = $_SESSION['role']      ?? 'user';
    $userSect = $_SESSION['section']   ?? 'General';

    // Live badge counts
    $catCount = 0;
    $lowStock = 0;
    $totalItems = 0;
    try {
        $catCount   = (int) q("SELECT COUNT(*) FROM categories")->fetchColumn();
        $totalItems = (int) q("SELECT COUNT(*) FROM items")->fetchColumn();
        $lowStock   = (int) q("SELECT COUNT(*) FROM item_balances WHERE balance <= reorder_level AND reorder_level > 0")->fetchColumn();
    } catch (Throwable $e) {}

    $navMain = [
        'dashboard.php'  => [
            'label' => 'Dashboard',
            'icon'  => '<svg viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="8" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="15" width="7" height="6" rx="1"/></svg>',
        ],
        'categories.php' => [
            'label'       => 'Categories',
            'badge'       => $catCount,
            'badge_color' => '#0284C7',
            'icon'        => '<svg viewBox="0 0 24 24"><path d="M20.6 13.4l-7.2 7.2a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/><circle cx="7.5" cy="7.5" r="1.2"/></svg>',
        ],
    ];

    $navStock = [
        'inventory.php' => [
            'label'       => 'Inventory',
            'badge'       => $totalItems,
            'badge_color' => '#0F766E',
            'icon'        => '<svg viewBox="0 0 24 24"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>',
        ],
        'receive_stock.php' => [
            'label' => 'Received Stock (GRN)',
            'icon'  => '<svg viewBox="0 0 24 24"><path d="M12 3v12"/><path d="m8 11 4 4 4-4"/><path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/></svg>',
        ],
        'issue_notes.php' => [
            'label' => 'Issue Notes (GIN)',
            'icon'  => '<svg viewBox="0 0 24 24"><path d="M12 15V3"/><path d="m8 7 4-4 4 4"/><path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/></svg>',
        ],
        'ledger.php' => [
            'label' => 'Stock Ledger',
            'icon'  => '<svg viewBox="0 0 24 24"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>',
        ],
        'reports.php' => [
            'label' => 'Reports & Print',
            'icon'  => '<svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>',
        ],
        'settings.php' => [
            'label' => 'Settings',
            'icon'  => '<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>',
        ],
    ];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($title) ?> &mdash; Ports Authority Stationery Store (User View)</title>
  <style>
    :root {
      --ink: #17202A;
      --mut: #52606D;
      --bg: #F4F6F9;
      --line: #DDE1E6;
      --port: #0F766E;
      --user-blue: #0284C7;
      --shop: #B45309;
      --red: #B42318;
      --nav-bg: #0F172A;
      --nav-ink: #E2E8F0;
      --panel: #ffffff;
      --shadow: 0 4px 16px rgba(15,23,42,.06);
    }
    * { box-sizing: border-box; }
    body {
      margin: 0;
      font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
      color: var(--ink);
      background: var(--bg);
      font-size: 14px;
      line-height: 1.5;
    }
    a { color: var(--user-blue); text-decoration: none; }
    button, input, select { font: inherit; }

    .app { display: flex; min-height: 100vh; }

    /* ── Sidebar ── */
    nav {
      width: 248px;
      flex-shrink: 0;
      background: var(--nav-bg);
      color: var(--nav-ink);
      padding: 16px 12px;
      display: flex;
      flex-direction: column;
      gap: 3px;
      position: sticky;
      top: 0;
      height: 100vh;
      box-sizing: border-box;
      transition: width .2s;
    }

    /* Brand header */
    .brand {
      display: flex;
      align-items: center;
      gap: 10px;
      padding: 14px 8px 14px;
      border-bottom: 1px solid rgba(255,255,255,.08);
      margin-bottom: 6px;
    }
    .logo-wrap {
      width: 40px;
      height: 40px;
      border-radius: 10px;
      background: #fff;
      display: grid;
      place-items: center;
      flex-shrink: 0;
      overflow: hidden;
      padding: 2px;
    }
    .logo-wrap img { width: 100%; height: 100%; object-fit: contain; border-radius: 8px; }
    .brand-text b { font-size: 15px; display: block; line-height: 1.2; color: #fff; }
    .brand-text small { font-size: 11px; color: #94A3B8; }
    .user-badge {
      display: inline-block;
      background: #0284C7;
      color: #fff;
      font-size: 9px;
      font-weight: 800;
      letter-spacing: .06em;
      padding: 2px 7px;
      border-radius: 999px;
      margin-top: 3px;
    }

    .sec {
      font-size: 10px;
      letter-spacing: .1em;
      color: #64748B;
      padding: 12px 10px 4px;
      font-weight: 700;
      text-transform: uppercase;
    }

    nav a {
      display: flex;
      align-items: center;
      gap: 11px;
      padding: 10px 12px;
      color: #CBD5E1;
      text-decoration: none;
      border-radius: 8px;
      position: relative;
      min-height: 40px;
      transition: background .12s ease, color .12s ease;
    }
    nav a:hover { background: rgba(255,255,255,.07); color: #fff; }
    nav a.on {
      background: #0284C7;
      color: #fff;
      font-weight: 600;
    }
    nav svg {
      width: 19px;
      height: 19px;
      flex-shrink: 0;
      fill: none;
      stroke: currentColor;
      stroke-width: 1.9;
      stroke-linecap: round;
      stroke-linejoin: round;
    }

    .badge {
      margin-left: auto;
      min-width: 20px;
      padding: 1px 7px;
      border-radius: 999px;
      font-size: 11.5px;
      font-weight: 700;
      text-align: center;
      color: #fff;
    }
    .badge:empty { display: none; }

    /* User footer */
    .user-footer {
      margin-top: auto;
      display: flex;
      align-items: center;
      gap: 10px;
      padding: 12px 10px 4px;
      border-top: 1px solid rgba(255,255,255,.08);
      font-size: 13px;
    }
    .av {
      width: 34px;
      height: 34px;
      border-radius: 50%;
      background: #0284C7;
      color: #fff;
      display: grid;
      place-items: center;
      font-weight: 700;
      font-size: 13px;
      flex-shrink: 0;
    }
    .user-info { min-width: 0; flex: 1; overflow: hidden; }
    .user-info b { display: block; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; color: #fff; }
    .user-info small { color: #94A3B8; font-size: 11px; display: block; }
    .logout-btn {
      color: #F87171;
      padding: 4px 8px;
      border-radius: 6px;
      text-decoration: none;
      font-size: 11.5px;
      font-weight: 600;
      transition: background .12s;
    }
    .logout-btn:hover { background: rgba(239,68,68,.18); color: #fff; }

    /* ── Main content area ── */
    main {
      flex: 1;
      padding: 24px 30px;
      display: flex;
      flex-direction: column;
      gap: 18px;
      max-width: 1240px;
      overflow-x: hidden;
    }

    .top {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 16px;
      flex-wrap: wrap;
    }
    .top h1 { margin: 0; font-size: 23px; font-weight: 700; }

    .readonly-banner {
      background: #E0F2FE;
      border: 1px solid #BAE6FD;
      color: #0369A1;
      border-radius: 8px;
      padding: 9px 14px;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      font-size: 13px;
    }

    /* Common UI components */
    .box {
      background: var(--panel);
      border-radius: 12px;
      border: 1px solid var(--line);
      box-shadow: var(--shadow);
      overflow: hidden;
    }
    .box-head {
      padding: 13px 18px;
      border-bottom: 1px solid var(--line);
      display: flex;
      align-items: center;
      justify-content: space-between;
      background: #FAFBFC;
      font-weight: 700;
      font-size: 14px;
    }
    .pad { padding: 18px; }

    /* Tables */
    table { width: 100%; border-collapse: collapse; font-size: 13.5px; }
    th {
      text-align: left;
      padding: 10px 14px;
      font-size: 12px;
      text-transform: uppercase;
      letter-spacing: .04em;
      color: var(--mut);
      background: #F8FAFC;
      border-bottom: 1px solid var(--line);
    }
    td {
      padding: 11px 14px;
      border-bottom: 1px solid #EEF2F6;
      vertical-align: middle;
    }
    tr:last-child td { border-bottom: none; }
    tbody tr:hover td { background: #F8FAFC; }
    td.r, th.r { text-align: right; }

    /* Pills & Tags */
    .pill {
      display: inline-block;
      padding: 2px 9px;
      border-radius: 999px;
      font-size: 11.5px;
      font-weight: 700;
      color: #fff;
    }
    .tag {
      display: inline-block;
      padding: 2px 8px;
      border-radius: 5px;
      font-size: 11.5px;
      font-weight: 700;
    }
    .tag.ok { background: #D1FAE5; color: #065F46; }
    .tag.low { background: #FEF3C7; color: #92400E; }
    .tag.out { background: #FEE2E2; color: #991B1B; }

    /* Code snippet */
    .code {
      font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
      font-size: 12px;
      background: #F1F5F9;
      padding: 2px 6px;
      border-radius: 4px;
      color: #334155;
    }

    /* Buttons */
    .btn {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 8px 14px;
      border-radius: 7px;
      font-weight: 600;
      font-size: 13px;
      cursor: pointer;
      border: none;
      text-decoration: none;
      color: #fff;
      background: #0284C7;
      transition: opacity .15s;
    }
    .btn:hover { opacity: .9; }
    .btn.o { background: transparent; border: 1px solid var(--line); color: var(--ink); }
    .btn.o:hover { background: #F1F5F9; }
    .btn.g { background: #0F766E; }
    .btn.b { background: #1D4ED8; }
    .btn-sm { padding: 4px 10px; font-size: 12px; border-radius: 5px; }

    /* Stats Grid */
    .stats {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
      gap: 14px;
    }
    .stat {
      background: #fff;
      border-radius: 12px;
      padding: 16px 18px;
      border: 1px solid var(--line);
      border-top: 4px solid var(--c, #0284C7);
      box-shadow: var(--shadow);
    }
    .stat small { font-size: 12.5px; color: var(--mut); display: block; margin-bottom: 4px; }
    .stat .num  { font-size: 26px; font-weight: 700; color: var(--c, #0284C7); }

    /* Alerts */
    .alert { padding: 12px 16px; border-radius: 8px; font-size: 13.5px; }
    .alert.ok { background: #D1FAE5; color: #065F46; border: 1px solid #A7F3D0; }
    .alert.err { background: #FEE2E2; color: #991B1B; border: 1px solid #FECACA; }

    .two { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
    @media(max-width: 820px) {
      .app { flex-direction: column; }
      nav { width: 100%; height: auto; position: static; }
      .two { grid-template-columns: 1fr; }
      main { padding: 16px; }
    }
  </style>
</head>
<body>
<div class="app">

  <nav aria-label="User Navigation">
    <!-- Brand -->
    <div class="brand">
      <div class="logo-wrap" style="display:flex;align-items:center;justify-content:center;background:#FFFFFF;border:1px solid rgba(255,255,255,0.22);border-radius:10px;padding:4px;width:44px;height:44px;flex-shrink:0">
        <img src="../../images/inventory_logo.png" alt="Inventory Management Logo" style="width:100%;height:100%;object-fit:contain">
      </div>
      <div class="brand-text">
        <b>Inventory Management</b>
        <small>Stationery &amp; Store</small>
        <span class="user-badge">USER &bull; READ ONLY</span>
      </div>
    </div>

    <!-- MAIN section -->
    <div class="sec">Main</div>
    <?php foreach ($navMain as $url => $item): ?>
      <a href="<?= $url ?>" class="<?= basename($url) === $active ? 'on' : '' ?>">
        <?= $item['icon'] ?>
        <span class="lbl"><?= e($item['label']) ?></span>
        <?php if (!empty($item['badge'])): ?>
          <span class="badge" style="background:<?= $item['badge_color'] ?? '#0284C7' ?>"><?= $item['badge'] ?></span>
        <?php endif; ?>
      </a>
    <?php endforeach; ?>

    <!-- STOCK section -->
    <div class="sec">Stock (Read-Only)</div>
    <?php foreach ($navStock as $url => $item): ?>
      <a href="<?= $url ?>" class="<?= basename($url) === $active ? 'on' : '' ?>">
        <?= $item['icon'] ?>
        <span class="lbl"><?= e($item['label']) ?></span>
        <?php if (!empty($item['badge'])): ?>
          <span class="badge" style="background:<?= $item['badge_color'] ?? '#0284C7' ?>"><?= $item['badge'] ?></span>
        <?php endif; ?>
      </a>
    <?php endforeach; ?>

    <!-- User footer -->
    <div class="user-footer">
      <div class="av"><?= strtoupper(substr($userName, 0, 2)) ?></div>
      <div class="user-info">
        <b><?= e($userName) ?></b>
        <small><?= e($userSect) ?> Section</small>
      </div>
      <a class="logout-btn" href="../../logout.php" title="Sign out">Logout</a>
    </div>
  </nav>

  <main>
    <div class="readonly-banner">
      <div style="display:flex;align-items:center;gap:8px">
        <span style="font-size:16px">ℹ️</span>
        <span><b>Read-Only Mode:</b> You are signed in as a Standard User. You can view all stock records and view/print reports, but data modification is restricted.</span>
      </div>
      <span class="pill" style="background:#0284C7;font-size:10.5px">READ ONLY</span>
    </div>

    <div class="top">
      <div>
        <h1><?= e($title) ?></h1>
      </div>
      <?= $extraHeader ?>
    </div>
<?php
}
}

if (!function_exists('user_bottom')) {
function user_bottom() {
    echo '
  </main>
</div><!-- .app -->
</body>
</html>';
}
}
