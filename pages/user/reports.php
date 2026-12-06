<?php
require_once __DIR__ . '/layout.php';

// ── Period & Frequency Logic (15-Day, Monthly, Yearly) ─────────────────────────
$today   = date('Y-m-d');
$dayNow  = (int)date('j');
$defHalf = $dayNow <= 15 ? '1' : '2';
$defYM   = date('Y-m');
$defYear = date('Y');

$freq       = trim($_GET['freq']    ?? '');
$rawPeriod  = trim($_GET['period']  ?? '');
$cat        = trim($_GET['cat']     ?? '');
$section    = trim($_GET['section'] ?? '');
$status     = trim($_GET['status']  ?? ''); // '' | 'ok' | 'low' | 'out'
$itemId     = (int)($_GET['item_id'] ?? 0);
$reportType = trim($_GET['rtype']   ?? 'inventory'); // inventory | ledger_in | ledger_out | ledger_all

if (!in_array($status, ['', 'ok', 'low', 'out'], true)) $status = '';
if (!in_array($reportType, ['inventory','ledger_in','ledger_out','ledger_all'], true)) {
    $reportType = 'inventory';
}

// Auto-detect frequency if not explicitly passed
if ($freq === '') {
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawPeriod)) {
        $freq = 'day';
    } elseif (preg_match('/^(\d{4}-\d{2})-([12])$/', $rawPeriod)) {
        $freq = '15d';
    } elseif (preg_match('/^\d{4}-\d{2}$/', $rawPeriod)) {
        $freq = 'month';
    } elseif (preg_match('/^\d{4}$/', $rawPeriod)) {
        $freq = 'year';
    } else {
        $freq = '15d';
    }
}
if (!in_array($freq, ['day', '15d', 'month', 'year'], true)) {
    $freq = '15d';
}

$day  = trim($_GET['day']  ?? '');
$ym   = trim($_GET['ym']   ?? '');
$half = trim($_GET['half'] ?? '');
$yr   = trim($_GET['yr']   ?? '');

// Parse from period string if present
if ($rawPeriod !== '') {
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawPeriod)) {
        $day  = $rawPeriod;
    } elseif (preg_match('/^(\d{4}-\d{2})-([12])$/', $rawPeriod, $m)) {
        $ym   = $m[1];
        $half = $m[2];
    } elseif (preg_match('/^(\d{4}-\d{2})$/', $rawPeriod, $m)) {
        $ym   = $m[1];
    } elseif (preg_match('/^(\d{4})$/', $rawPeriod, $m)) {
        $yr   = $m[1];
    }
}

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) $day = $today;
if (!preg_match('/^\d{4}-\d{2}$/', $ym))       $ym  = $defYM;
if ($half !== '1' && $half !== '2')            $half = $defHalf;
if (!preg_match('/^\d{4}$/', $yr))             $yr  = substr($ym, 0, 4);

// Calculate date range, period label, and navigation based on frequency
if ($freq === 'day') {
    $rawPeriod   = $day;
    $dateFrom    = $day;
    $dateTo      = $day;
    $periodLabel = date('d F Y', strtotime($day)) . " (Daily Report)";

    $prevP = date('Y-m-d', strtotime("$day -1 day"));
    $nextP = date('Y-m-d', strtotime("$day +1 day"));
} elseif ($freq === '15d') {
    $rawPeriod = "$ym-$half";
    if ($half === '1') {
        $dateFrom    = "$ym-01";
        $dateTo      = "$ym-15";
        $periodLabel = "1 – 15 " . date('F Y', strtotime("$ym-01"));
    } else {
        $lastDay     = date('t', strtotime("$ym-01"));
        $dateFrom    = "$ym-16";
        $dateTo      = "$ym-$lastDay";
        $periodLabel = "16 – $lastDay " . date('F Y', strtotime("$ym-01"));
    }
    // Previous & Next navigation for 15-day intervals
    if ($half === '2') {
        $prevP = $ym . '-1';
    } else {
        $prevP = date('Y-m', strtotime("$ym-01 -1 month")) . '-2';
    }
    if ($half === '1') {
        $nextP = $ym . '-2';
    } else {
        $nextP = date('Y-m', strtotime("$ym-01 +1 month")) . '-1';
    }
} elseif ($freq === 'month') {
    $rawPeriod   = $ym;
    $lastDay     = date('t', strtotime("$ym-01"));
    $dateFrom    = "$ym-01";
    $dateTo      = "$ym-$lastDay";
    $periodLabel = date('F Y', strtotime("$ym-01")) . " (Monthly)";

    $prevP = date('Y-m', strtotime("$ym-01 -1 month"));
    $nextP = date('Y-m', strtotime("$ym-01 +1 month"));
} else { // 'year'
    $rawPeriod   = $yr;
    $dateFrom    = "$yr-01-01";
    $dateTo      = "$yr-12-31";
    $periodLabel = "Year $yr (Annual Report)";

    $prevP = (string)((int)$yr - 1);
    $nextP = (string)((int)$yr + 1);
}

// ── Filter data ───────────────────────────────────────────────────────────────
$cats     = q("SELECT id, name FROM categories ORDER BY name ASC")->fetchAll();
$allItems = q("SELECT i.id, i.code, i.name, c.name AS cat FROM items i JOIN categories c ON c.id = i.category_id ORDER BY i.code ASC")->fetchAll();
$selectedItemLabel = '';
if ($itemId > 0) {
    foreach ($allItems as $ai) {
        if ((int)$ai['id'] === $itemId) {
            $selectedItemLabel = $ai['code'] . ' - ' . $ai['name'];
            break;
        }
    }
}
$sections = ['Admin', 'Navigation', 'Engineering', 'Finance', 'Operations'];

// ── Report A: Inventory Statement ─────────────────────────────────────────────
$reportRows = [];
$totRecv = $totIss = $totVal = 0;

if ($reportType === 'inventory') {
    $invW = [];
    $invP = [];
    if ($cat !== '') { $invW[] = "c.name = ?"; $invP[] = $cat; }
    if ($itemId > 0) { $invW[] = "i.id = ?";   $invP[] = $itemId; }
    $itemsSql = "SELECT i.id, i.code, i.name, c.name AS cat, i.unit, i.rate, i.reorder_level
                 FROM items i JOIN categories c ON c.id = i.category_id"
                . ($invW ? " WHERE " . implode(' AND ', $invW) : "")
                . " ORDER BY c.name ASC, i.code ASC";
    $items = q($itemsSql, $invP)->fetchAll();

    $tx = q("SELECT item_id, entry_type, SUM(quantity) AS qty
             FROM stock_entries
             WHERE entry_date BETWEEN ? AND ?
             GROUP BY item_id, entry_type",
            [$dateFrom, $dateTo])->fetchAll();

    $txMap = [];
    foreach ($tx as $t) $txMap[$t['item_id']][$t['entry_type']] = (float)$t['qty'];

    $balRows = q("SELECT id, balance FROM item_balances")->fetchAll();
    $balMap  = [];
    foreach ($balRows as $b) $balMap[$b['id']] = (float)$b['balance'];
    $fifoValues = fifo_stock_values();

    foreach ($items as $it) {
        $iid  = (int)$it['id'];
        $rin  = $txMap[$iid]['IN']  ?? 0;
        $rout = $txMap[$iid]['OUT'] ?? 0;
        $bal  = $balMap[$iid] ?? 0;
        if (!empty($fifoValues[$iid]) && $fifoValues[$iid]['qty'] > 0) {
            $effRate = $fifoValues[$iid]['rate'];
            $val     = $fifoValues[$iid]['val'];
        } else {
            $effRate = (float)$it['rate'];
            $val     = $bal * $effRate;
        }
        $totRecv += $rin;
        $totIss  += $rout;
        $totVal  += $val;
        $reportRows[] = [
            'iid'  => $iid,
            'code' => $it['code'],
            'name' => $it['name'],
            'cat'  => $it['cat']  ?? ($it['category'] ?? ''),
            'unit' => $it['unit'],
            'rate' => $effRate,
            'min'  => (float)$it['reorder_level'],
            'rin'  => $rin,
            'rout' => $rout,
            'bal'  => $bal,
            'val'  => $val,
        ];
    }

    // ── Apply stock-status filter ──────────────────────────────────────────────
    if ($status !== '') {
        $reportRows = array_values(array_filter($reportRows, function($r) use ($status) {
            $bal = $r['bal']; $min = $r['min'];
            if ($status === 'out') return $bal <= 0;
            if ($status === 'low') return $bal > 0 && $min > 0 && $bal <= $min;
            if ($status === 'ok')  return $bal > ($min > 0 ? $min : 0);
            return true;
        }));
        // Recalculate totals for filtered rows
        $totRecv = $totIss = $totVal = 0;
        foreach ($reportRows as $r) { $totRecv += $r['rin']; $totIss += $r['rout']; $totVal += $r['val']; }
    }

    // ── Apply section filter for inventory (items with movements from that section) ──
    if ($section !== '') {
        $sectIds = q("SELECT DISTINCT item_id FROM stock_entries 
                      WHERE source = ? AND entry_date BETWEEN ? AND ?",
                     [$section, $dateFrom, $dateTo])->fetchAll(PDO::FETCH_COLUMN);
        $sectMap = array_flip($sectIds);
        $reportRows = array_values(array_filter($reportRows, fn($r) => isset($sectMap[$r['iid']])));
        $totRecv = $totIss = $totVal = 0;
        foreach ($reportRows as $r) { $totRecv += $r['rin']; $totIss += $r['rout']; $totVal += $r['val']; }
    }
}

// ── Reports B, C, D: Transaction Ledgers ─────────────────────────────────────
$ledgerRows = [];
$ledTotIn = $ledTotOut = $ledTotVal = 0;

if ($reportType !== 'inventory') {
    $whereParts = ["se.entry_date BETWEEN ? AND ?"];
    $lParams    = [$dateFrom, $dateTo];

    if ($reportType === 'ledger_in') {
        $whereParts[] = "se.entry_type = 'IN'";
    } elseif ($reportType === 'ledger_out') {
        $whereParts[] = "se.entry_type = 'OUT'";
    }

    if ($cat !== '') {
        $whereParts[] = "c.name = ?";
        $lParams[]    = $cat;
    }

    if ($itemId > 0) {
        $whereParts[] = "se.item_id = ?";
        $lParams[]    = $itemId;
    }

    if ($section !== '') {
        $whereParts[] = "se.source = ?";
        $lParams[]    = $section;
    }

    if ($status !== '') {
        if ($status === 'out') {
            $whereParts[] = "COALESCE(b.balance, 0) <= 0";
        } elseif ($status === 'low') {
            $whereParts[] = "COALESCE(b.balance, 0) > 0 AND COALESCE(b.balance, 0) <= i.reorder_level AND i.reorder_level > 0";
        } elseif ($status === 'ok') {
            $whereParts[] = "COALESCE(b.balance, 0) > i.reorder_level";
        }
    }

    $lWhere = implode(' AND ', $whereParts);
    $ledgerRows = q(
        "SELECT se.*, i.code AS item_code, i.name AS item_name, i.unit, i.rate, c.name AS cat_name
        FROM stock_entries se
        JOIN items i ON i.id = se.item_id
        LEFT JOIN item_balances b ON b.id = i.id
        JOIN categories c ON c.id = i.category_id
        WHERE $lWhere
        ORDER BY se.entry_date ASC, se.id ASC",
        $lParams)->fetchAll();

    foreach ($ledgerRows as $r) {
        $uPrice = $r['unit_price'] !== null ? (float)$r['unit_price'] : (float)$r['rate'];
        $tPrice = $r['total_price'] !== null ? (float)$r['total_price'] : ((float)$r['quantity'] * $uPrice);
        if ($r['entry_type'] === 'IN')  { $ledTotIn  += (float)$r['quantity']; }
        if ($r['entry_type'] === 'OUT') { $ledTotOut += (float)$r['quantity']; }
        $ledTotVal += $tPrice;
    }
}

// ── Report type labels ─────────────────────────────────────────────────────────
$typeLabels = [
    'inventory'  => '📋 Inventory Statement',
    'ledger_in'  => '📥 Stock IN Ledger',
    'ledger_out' => '📤 Stock OUT Ledger',
    'ledger_all' => '📒 Full Stock Ledger',
];
$pageTitle = $typeLabels[$reportType];

// Build extra header
$extraHdr  = '<div style="display:flex;gap:8px;flex-wrap:wrap">';
$extraHdr .= '<button class="btn o noprint" onclick="window.print()">🖨️ Print Report</button>';
$extraHdr .= '</div>';

user_top('Reports & Print View', 'reports.php', $extraHdr);
?>

<style>
  .period-nav { display:flex; align-items:center; gap:10px; flex-wrap:wrap; }
  .period-nav a, .period-nav span {
    padding:7px 14px; border-radius:8px; font-weight:600; font-size:14px;
    text-decoration:none; border:1px solid var(--line); background:#fff; color:var(--ink);
    transition:background .14s;
  }
  .period-nav a:hover { background:#E8EBEF; }
  .period-nav .cur { background:#0284C7; color:#fff; border-color:#0284C7; }

  /* Report type tabs */
  .rtype-tabs { display:flex; gap:6px; flex-wrap:wrap; }
  .rtype-tabs a {
    padding:7px 14px; border-radius:8px; font-weight:600; font-size:13px;
    text-decoration:none; border:1px solid var(--line); background:#fff; color:var(--ink);
    transition:all .14s;
  }
  .rtype-tabs a:hover { background:#E8EBEF; }
  .rtype-tabs a.on { background:#0284C7; color:#fff; border-color:#0284C7; }

  /* Frequency tabs */
  .freq-tabs { display:flex; gap:4px; }
  .freq-tabs a {
    padding:5px 12px; border-radius:6px; font-weight:600; font-size:12.5px;
    text-decoration:none; border:1px solid var(--line); background:#fff; color:var(--mut);
    transition:all .14s;
  }
  .freq-tabs a:hover { background:#E8EBEF; }
  .freq-tabs a.on { background:#1E293B; color:#fff; border-color:#1E293B; }

  /* Stock status pills */
  .st-pills { display:flex; gap:4px; align-items:center; }
  .st-pills a {
    padding:4px 10px; border-radius:999px; font-weight:600; font-size:12px;
    text-decoration:none; border:1px solid var(--line); background:#fff; color:var(--mut);
    transition:all .14s;
  }
  .st-pills a:hover { background:#E8EBEF; }
  .st-pills a.on-all { background:#1E293B; color:#fff; border-color:#1E293B; }
  .st-pills a.on-ok  { background:#0F766E; color:#fff; border-color:#0F766E; }
  .st-pills a.on-low { background:#B45309; color:#fff; border-color:#B45309; }
  .st-pills a.on-out { background:#B42318; color:#fff; border-color:#B42318; }

  /* Formal Print Styles */
  @media print {
    body { background:#fff !important; color:#000 !important; font-size:11pt; }
    nav, .noprint, .top, .filter-card, .user-footer, .readonly-banner { display:none !important; }
    main { padding:0 !important; max-width:100% !important; margin:0 !important; }
    .box { border:none !important; box-shadow:none !important; }
    .print-header { display:block !important; margin-bottom:14pt; border-bottom:2pt solid #000; padding-bottom:8pt; }
    .print-signatures { display:flex !important; justify-content:space-between; margin-top:35pt; page-break-inside:avoid; }
    table { width:100% !important; border-collapse:collapse !important; font-size:10pt; }
    th, td { border:1px solid #999 !important; padding:4pt 6pt !important; color:#000 !important; }
    th { background:#eee !important; font-weight:bold !important; }
    .stat { border:1px solid #ccc !important; box-shadow:none !important; }
    .pill, .tag { border:1px solid #999 !important; color:#000 !important; background:transparent !important; font-weight:normal !important; }
  }
  .print-header, .print-signatures { display:none; }
</style>

<!-- ── PRINT HEADER (Visible on print only) ── -->
<div class="print-header">
  <div style="display:flex;align-items:center;gap:14px">
    <img src="../../images/logo.png" alt="Sri Lanka Ports Authority Logo" style="width:58px;height:58px;object-fit:contain">
    <div>
      <h2 style="margin:0;font-size:16pt">SRI LANKA PORTS AUTHORITY &mdash; GALLE</h2>
      <div style="font-size:11pt;font-weight:600">Stationery &amp; Store Management System</div>
      <div style="font-size:10pt;color:#444">
        Official Report: <b><?= e($pageTitle) ?></b> &bull; Period: <b><?= e($periodLabel) ?></b>
        <?php if ($section !== ''): ?> &bull; Section: <b><?= e($section) ?></b><?php endif; ?>
        <?php if ($cat !== ''): ?> &bull; Category: <b><?= e($cat) ?></b><?php endif; ?>
        <?php if ($selectedItemLabel !== ''): ?> &bull; Item: <b><?= e($selectedItemLabel) ?></b><?php endif; ?>
        <?php if ($status !== ''): ?> &bull; Status: <b><?= strtoupper($status) ?></b><?php endif; ?>
      </div>
      <div style="font-size:8.5pt;color:#666">Generated on <?= date('d M Y, H:i') ?> &bull; Read-Only User Statement</div>
    </div>
  </div>
</div>

<!-- ── REPORT TYPE SELECTOR ── -->
<div class="box pad noprint" style="margin-bottom:12px">
  <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap">
    <div>
      <small style="color:var(--mut);font-weight:700;display:block;margin-bottom:6px">REPORT TYPE</small>
      <div class="rtype-tabs">
        <?php foreach ($typeLabels as $rtKey => $rtLabel): ?>
          <a href="reports.php?<?= http_build_query(array_merge($_GET, ['rtype' => $rtKey])) ?>"
             class="<?= $reportType === $rtKey ? 'on' : '' ?>">
            <?= $rtLabel ?>
          </a>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Frequency interval selector -->
    <div>
      <small style="color:var(--mut);font-weight:700;display:block;margin-bottom:6px">REPORTING FREQUENCY</small>
      <div class="freq-tabs">
        <a href="reports.php?<?= http_build_query(array_merge($_GET, ['freq' => 'day', 'period' => $today])) ?>"
           class="<?= $freq === 'day' ? 'on' : '' ?>">📆 Daily</a>
        <a href="reports.php?<?= http_build_query(array_merge($_GET, ['freq' => '15d', 'period' => $defYM.'-'.$defHalf])) ?>"
           class="<?= $freq === '15d' ? 'on' : '' ?>">📅 15-Day Intervals</a>
        <a href="reports.php?<?= http_build_query(array_merge($_GET, ['freq' => 'month', 'period' => $defYM])) ?>"
           class="<?= $freq === 'month' ? 'on' : '' ?>">📆 Monthly</a>
        <a href="reports.php?<?= http_build_query(array_merge($_GET, ['freq' => 'year', 'period' => $defYear])) ?>"
           class="<?= $freq === 'year' ? 'on' : '' ?>">🗓️ Annual</a>
      </div>
    </div>
  </div>
</div>

<!-- ── PERIOD NAVIGATION & FILTERS ── -->
<div class="box pad filter-card noprint" style="margin-bottom:16px">
  <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:14px">
    
    <!-- Previous / Current / Next Nav -->
    <div class="period-nav">
      <a href="reports.php?<?= http_build_query(array_merge($_GET, ['period' => $prevP, 'freq' => $freq])) ?>" title="Previous period">
        &larr; Previous
      </a>
      <span class="cur">
        📅 <?= e($periodLabel) ?>
      </span>
      <a href="reports.php?<?= http_build_query(array_merge($_GET, ['period' => $nextP, 'freq' => $freq])) ?>" title="Next period">
        Next &rarr;
      </a>
      <span style="font-size:12px;color:var(--mut);padding:0 4px;border:none;background:none">
        Date Range: <b><?= e($dateFrom) ?></b> to <b><?= e($dateTo) ?></b>
      </span>
    </div>

    <!-- Quick Jump Form -->
    <form method="get" style="display:flex;align-items:center;gap:6px">
      <input type="hidden" name="rtype"   value="<?= e($reportType) ?>">
      <input type="hidden" name="freq"    value="<?= e($freq) ?>">
      <input type="hidden" name="cat"     value="<?= e($cat) ?>">
      <input type="hidden" name="section" value="<?= e($section) ?>">
      <input type="hidden" name="status"  value="<?= e($status) ?>">

      <?php if ($freq === 'day'): ?>
        <input type="date" name="day" value="<?= e($day) ?>" style="padding:5px 8px;border:1px solid var(--line);border-radius:6px;font-size:13px">
      <?php elseif ($freq === '15d'): ?>
        <input type="month" name="ym" value="<?= e($ym) ?>" style="padding:5px 8px;border:1px solid var(--line);border-radius:6px;font-size:13px">
        <select name="half" style="padding:5px 8px;border:1px solid var(--line);border-radius:6px;font-size:13px">
          <option value="1" <?= $half === '1' ? 'selected' : '' ?>>1st Half (1–15)</option>
          <option value="2" <?= $half === '2' ? 'selected' : '' ?>>2nd Half (16–End)</option>
        </select>
      <?php elseif ($freq === 'month'): ?>
        <input type="month" name="ym" value="<?= e($ym) ?>" style="padding:5px 8px;border:1px solid var(--line);border-radius:6px;font-size:13px">
      <?php else: ?>
        <input type="number" name="yr" min="2000" max="2099" value="<?= e($yr) ?>" style="padding:5px 8px;border:1px solid var(--line);border-radius:6px;font-size:13px;width:90px">
      <?php endif; ?>

      <button type="submit" class="btn btn-sm" style="background:#0284C7">Go</button>
    </form>
  </div>

  <!-- Filters row -->
  <form method="get" style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;border-top:1px solid var(--line);padding-top:12px">
    <input type="hidden" name="rtype"  value="<?= e($reportType) ?>">
    <input type="hidden" name="freq"   value="<?= e($freq) ?>">
    <input type="hidden" name="period" value="<?= e($rawPeriod) ?>">

    <!-- Section Filter Dropdown -->
    <div style="display:flex;align-items:center;gap:6px">
      <span style="font-size:12.5px;font-weight:700;color:var(--mut)">Section:</span>
      <select name="section" onchange="this.form.submit()" style="font-size:12.5px;padding:5px 10px;border-radius:6px;border:1px solid var(--line)">
        <option value="">All Port Sections</option>
        <?php foreach ($sections as $secName): ?>
          <option value="<?= e($secName) ?>" <?= $section === $secName ? 'selected' : '' ?>>
            <?= e($secName) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <!-- Category Filter -->
    <div style="display:flex;align-items:center;gap:6px">
      <span style="font-size:12.5px;font-weight:700;color:var(--mut)">Category:</span>
      <select name="cat" onchange="this.form.submit()" style="font-size:12.5px;padding:5px 10px;border-radius:6px;border:1px solid var(--line)">
        <option value="">All Categories</option>
        <?php foreach ($cats as $c): ?>
          <option value="<?= e($c['name']) ?>" <?= $cat === $c['name'] ? 'selected' : '' ?>>
            <?= e($c['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <!-- Item Filter -->
    <div style="display:flex;align-items:center;gap:6px">
      <span style="font-size:12.5px;font-weight:700;color:var(--mut)">Item:</span>
      <select name="item_id" onchange="this.form.submit()" style="font-size:12.5px;padding:5px 10px;border-radius:6px;border:1px solid var(--line);max-width:260px">
        <option value="0">All Items</option>
        <?php foreach ($allItems as $ai): ?>
          <option value="<?= (int)$ai['id'] ?>" <?= $itemId === (int)$ai['id'] ? 'selected' : '' ?>>
            <?= e($ai['code']) ?> - <?= e($ai['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <!-- Stock Status Filter -->
    <div style="display:flex;align-items:center;gap:6px">
      <span style="font-size:12.5px;font-weight:700;color:var(--mut)">Status:</span>
      <div class="st-pills">
        <a href="reports.php?<?= http_build_query(array_merge($_GET, ['status' => ''])) ?>"
           class="<?= $status === '' ? 'on-all' : '' ?>">All</a>
        <a href="reports.php?<?= http_build_query(array_merge($_GET, ['status' => 'ok'])) ?>"
           class="<?= $status === 'ok' ? 'on-ok' : '' ?>">In Stock</a>
        <a href="reports.php?<?= http_build_query(array_merge($_GET, ['status' => 'low'])) ?>"
           class="<?= $status === 'low' ? 'on-low' : '' ?>">Low Stock</a>
        <a href="reports.php?<?= http_build_query(array_merge($_GET, ['status' => 'out'])) ?>"
           class="<?= $status === 'out' ? 'on-out' : '' ?>">Out of Stock</a>
      </div>
    </div>

    <?php if ($cat !== '' || $section !== '' || $status !== '' || $itemId > 0): ?>
      <a href="reports.php?rtype=<?= urlencode($reportType) ?>&freq=<?= urlencode($freq) ?>&period=<?= urlencode($rawPeriod) ?>"
         class="btn btn-sm o" style="color:var(--mut);margin-left:auto">Reset Filters</a>
    <?php endif; ?>
  </form>
</div>

<!-- ── SUMMARY KPI STATS ── -->
<div class="stats" style="margin-bottom:16px">
  <?php if ($reportType === 'inventory'): ?>
    <div class="stat" style="--c:#0F766E">
      <small>Total Received in Period</small>
      <div class="num"><?= qty($totRecv) ?></div>
    </div>
    <div class="stat" style="--c:#1D4ED8">
      <small>Total Issued in Period</small>
      <div class="num"><?= qty($totIss) ?></div>
    </div>
    <div class="stat" style="--c:#B45309">
      <small>Current Inventory Value</small>
      <div class="num" style="font-size:22px">Rs. <?= number_format($totVal, 2) ?></div>
    </div>
    <div class="stat" style="--c:#0284C7">
      <small>Products In Report</small>
      <div class="num"><?= count($reportRows) ?></div>
    </div>
  <?php else: ?>
    <div class="stat" style="--c:#0F766E">
      <small>Total Units Received</small>
      <div class="num"><?= qty($ledTotIn) ?></div>
    </div>
    <div class="stat" style="--c:#1D4ED8">
      <small>Total Units Issued</small>
      <div class="num"><?= qty($ledTotOut) ?></div>
    </div>
    <div class="stat" style="--c:#B45309">
      <small>Received Value (Rs.)</small>
      <div class="num" style="font-size:22px">Rs. <?= number_format($ledTotVal, 2) ?></div>
    </div>
    <div class="stat" style="--c:#0284C7">
      <small>Movement Records</small>
      <div class="num"><?= count($ledgerRows) ?></div>
    </div>
  <?php endif; ?>
</div>

<!-- ── REPORT DATA TABLE ── -->
<div class="box">
  <div class="box-head">
    <div>
      <span style="font-size:15px">📊 <?= e($pageTitle) ?></span>
      <span style="font-weight:400;color:var(--mut);font-size:13px;margin-left:8px">
        (<?= e($periodLabel) ?>)
      </span>
    </div>
    <div style="font-size:12.5px;color:var(--mut)">
      Period: <b><?= e($dateFrom) ?></b> to <b><?= e($dateTo) ?></b>
    </div>
  </div>

  <div style="overflow-x:auto">
    <?php if ($reportType === 'inventory'): ?>
      <!-- ── Inventory Statement Table ── -->
      <table>
        <thead>
          <tr>
            <th>Item Code</th>
            <th>Item Name</th>
            <th>Category</th>
            <th>Unit</th>
            <th class="r">Rate (Rs.)</th>
            <th class="r">Min Level</th>
            <th class="r">Recv (In)</th>
            <th class="r">Issued (Out)</th>
            <th class="r">Balance</th>
            <th class="r">Value (Rs.)</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($reportRows)): ?>
            <tr><td colspan="11" style="text-align:center;padding:36px;color:var(--mut)">No items found for the selected filters.</td></tr>
          <?php else: ?>
            <?php foreach ($reportRows as $r): ?>
              <tr>
                <td><span class="code"><?= e($r['code']) ?></span></td>
                <td><b><?= e($r['name']) ?></b></td>
                <td><small style="color:var(--mut)"><?= e($r['cat']) ?></small></td>
                <td><small style="color:var(--mut)"><?= e($r['unit']) ?></small></td>
                <td class="r"><?= number_format($r['rate'], 2) ?></td>
                <td class="r" style="color:var(--mut)"><?= qty($r['min']) ?></td>
                <td class="r" style="color:#0F766E;font-weight:700"><?= $r['rin'] > 0 ? qty($r['rin']) : '-' ?></td>
                <td class="r" style="color:#1D4ED8;font-weight:700"><?= $r['rout'] > 0 ? qty($r['rout']) : '-' ?></td>
                <td class="r" style="font-weight:700"><?= qty($r['bal']) ?></td>
                <td class="r" style="font-weight:600"><?= number_format($r['val'], 2) ?></td>
                <td><?= st($r['bal'], $r['min']) ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>

    <?php else: ?>
      <!-- ── Transaction Ledger Table ── -->
      <table>
        <thead>
          <tr>
            <th>Date</th>
            <th>Reference #</th>
            <th>Item</th>
            <th>Category</th>
            <th>Type</th>
            <th>Section / Source</th>
            <th class="r">Quantity</th>
            <th class="r">Unit Rate (Rs.)</th>
            <th class="r">Total (Rs.)</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($ledgerRows)): ?>
            <tr><td colspan="9" style="text-align:center;padding:36px;color:var(--mut)">No ledger transactions found for this period.</td></tr>
          <?php else: ?>
            <?php foreach ($ledgerRows as $r):
              $isRecv = ($r['entry_type'] === 'IN');
              $uPrice = $r['unit_price'] !== null ? (float)$r['unit_price'] : (float)$r['rate'];
              $tPrice = $r['total_price'] !== null ? (float)$r['total_price'] : ((float)$r['quantity'] * $uPrice);
            ?>
              <tr>
                <td style="color:var(--mut);font-size:13px"><?= e($r['entry_date']) ?></td>
                <td><b><?= e($r['reference']) ?></b></td>
                <td>
                  <span class="code"><?= e($r['item_code']) ?></span>
                  <b style="margin-left:4px"><?= e($r['item_name']) ?></b>
                </td>
                <td><small style="color:var(--mut)"><?= e($r['cat_name']) ?></small></td>
                <td>
                  <span class="pill" style="background:<?= $isRecv ? '#0F766E' : '#1D4ED8' ?>">
                    <?= $isRecv ? 'IN' : 'OUT' ?>
                  </span>
                </td>
                <td><?= e($r['source']) ?></td>
                <td class="r" style="color:<?= $isRecv ? '#0F766E' : '#1D4ED8' ?>;font-weight:700">
                  <?= ($isRecv ? '+' : '-') . qty($r['quantity']) ?> <?= e($r['unit']) ?>
                </td>
                <td class="r"><?= number_format($uPrice, 2) ?></td>
                <td class="r" style="font-weight:600">
                  <?= number_format($tPrice, 2) ?>
                </td>
              </tr>
            <?php endforeach; ?>
            <tr style="font-weight:700;background:#FAFBFC;border-top:2px solid #CBD5E1">
              <td colspan="6">Period Movement Totals</td>
              <td class="r" style="font-size:14px">
                <span style="color:#0F766E">+<?= qty($ledTotIn) ?></span> /
                <span style="color:#1D4ED8">-<?= qty($ledTotOut) ?></span>
              </td>
              <td></td>
              <td class="r" style="font-size:14px">Rs. <?= number_format($ledTotVal, 2) ?></td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>

<!-- ── PRINT SIGNATURES BLOCK (Visible on print only) ── -->
<div class="print-signatures">
  <div style="text-align:center;width:200px">
    <div style="border-top:1px solid #000;margin-top:40pt;padding-top:4pt;font-size:10pt">
      <b>Prepared By</b><br>
      <small><?= e($_SESSION['user_name'] ?? 'Authorized User') ?></small>
    </div>
  </div>
  <div style="text-align:center;width:200px">
    <div style="border-top:1px solid #000;margin-top:40pt;padding-top:4pt;font-size:10pt">
      <b>Stock Keeper</b><br>
      <small>Stationery &amp; Hardware Stores</small>
    </div>
  </div>
  <div style="text-align:center;width:200px">
    <div style="border-top:1px solid #000;margin-top:40pt;padding-top:4pt;font-size:10pt">
      <b>Authorized By</b><br>
      <small>Head of Department / Galle Port</small>
    </div>
  </div>
</div>

<?php user_bottom(); ?>
