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
        $sectIds = q(
            "SELECT DISTINCT item_id FROM stock_entries WHERE source = ? AND entry_date BETWEEN ? AND ?",
            [$section, $dateFrom, $dateTo]
        )->fetchAll(PDO::FETCH_COLUMN);
        $sectSet = array_flip($sectIds);
        $reportRows = array_values(array_filter($reportRows, fn($r) => isset($sectSet[$r['iid']])));
        $totRecv = $totIss = $totVal = 0;
        foreach ($reportRows as $r) { $totRecv += $r['rin']; $totIss += $r['rout']; $totVal += $r['val']; }
    }
}

// ── Report B: Stock Ledger (IN / OUT / ALL) ────────────────────────────────────
$ledgerRows = [];
$ledTotIn = $ledTotOut = $ledTotVal = 0;

if (in_array($reportType, ['ledger_in','ledger_out','ledger_all'], true)) {
    $lParams = [$dateFrom, $dateTo];
    $lWhere  = "se.entry_date BETWEEN ? AND ?";

    if ($reportType === 'ledger_in')  { $lWhere .= " AND se.entry_type = 'IN'";  }
    if ($reportType === 'ledger_out') { $lWhere .= " AND se.entry_type = 'OUT'"; }
    if ($section !== '') { $lWhere .= " AND se.source = ?"; $lParams[] = $section; }
    if ($cat     !== '') { $lWhere .= " AND c.name = ?";    $lParams[] = $cat;     }
    if ($itemId   > 0)   { $lWhere .= " AND se.item_id = ?"; $lParams[] = $itemId; }

    $ledgerRows = q("
        SELECT se.id, se.entry_date, se.reference, se.entry_type, se.source,
               se.quantity, se.unit_price, se.total_price, i.code AS item_code, i.name AS item_name,
               i.unit, i.rate, c.name AS category
        FROM stock_entries se
        JOIN items i ON i.id = se.item_id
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

admin_top('Reports', 'reports.php', $extraHdr);
?>

<style>
  .period-nav { display:flex; align-items:center; gap:10px; flex-wrap:wrap; }
  .period-nav a, .period-nav span {
    padding:7px 14px; border-radius:8px; font-weight:600; font-size:14px;
    text-decoration:none; border:1px solid var(--line); background:#fff; color:var(--ink);
    transition:background .14s;
  }
  .period-nav a:hover { background:#E8EBEF; }
  .period-nav .cur { background:var(--port); color:#fff; border-color:var(--port); }

  /* Report type tabs */
  .rtype-tabs { display:flex; gap:6px; flex-wrap:wrap; }
  .rtype-tabs a {
    padding:8px 16px; border-radius:8px; border:1px solid var(--line);
    font-weight:600; font-size:13.5px; text-decoration:none;
    background:#fff; color:var(--mut); transition:all .14s;
  }
  .rtype-tabs a:hover { background:#E8EBEF; color:var(--ink); }
  .rtype-tabs a.active { background:var(--ink); color:#fff; border-color:var(--ink); }

  /* Print */
  .print-header { display:none; }
  @media print {
    .noprint { display:none !important; }
    .print-header { display:block; text-align:center; margin-bottom:20px; }
    .print-header h2 { margin:4px 0; font-size:18px; }
    .print-header p  { margin:2px 0; font-size:13px; color:#555; }
    body { background:#fff; }
    main { padding:0; max-width:none; }
  }
</style>

<!-- Print-only header -->
<div class="print-header">
  <div style="display:flex;align-items:center;justify-content:center;gap:14px;margin-bottom:6px">
    <img src="../../images/logo.png" alt="Sri Lanka Ports Authority Logo" style="width:58px;height:58px;object-fit:contain">
    <div style="text-align:left">
      <h2 style="margin:0;font-size:18px">Sri Lanka Ports Authority — Galle</h2>
      <h2 style="margin:2px 0 0;font-size:15px;font-weight:600"><?= e($pageTitle) ?></h2>
    </div>
  </div>
  <p>Period: <?= e($periodLabel) ?> &nbsp;|&nbsp; Frequency: <?= $freq === 'day' ? 'Daily' : ($freq === '15d' ? '15-Day (Bi-Monthly)' : ($freq === 'month' ? 'Monthly' : 'Yearly (Annual)')) ?> &nbsp;|&nbsp; Generated: <?= date('d M Y H:i') ?></p>
  <?php if ($cat     !== ''): ?><p>Category: <?= e($cat) ?></p><?php endif; ?>
  <?php if ($selectedItemLabel !== ''): ?><p>Item: <?= e($selectedItemLabel) ?></p><?php endif; ?>
  <?php if ($section !== ''): ?><p>Section: <?= e($section) ?></p><?php endif; ?>
  <?php if ($status  !== ''): ?>
    <?php $stLbl = ['ok'=>'In Stock','low'=>'Low Stock','out'=>'Out of Stock']; ?>
    <p>Stock Status: <?= e($stLbl[$status] ?? $status) ?></p>
  <?php endif; ?>
</div>

<!-- Report Type Tabs -->
<div class="box pad noprint" style="margin-bottom:14px">
  <div style="font-size:12px;color:var(--mut);margin-bottom:8px;font-weight:600;text-transform:uppercase;letter-spacing:.06em">Report Type</div>
  <div class="rtype-tabs">
    <?php foreach ($typeLabels as $key => $label): ?>
      <?php
        $href = 'reports.php?' . http_build_query([
            'rtype'   => $key,
            'freq'    => $freq,
            'period'  => $rawPeriod,
            'cat'     => $cat,
            'item_id' => $itemId,
            'section' => $section,
            'status'  => $status,
        ]);
      ?>
      <a href="<?= e($href) ?>" class="<?= $reportType === $key ? 'active' : '' ?>">
        <?= e($label) ?>
      </a>
    <?php endforeach; ?>
  </div>
</div>

<!-- Filter bar -->
<div class="box pad noprint" style="margin-bottom:14px">
  <form class="row" method="get" id="filterForm" style="gap:12px;align-items:flex-end">
    <input type="hidden" name="rtype"  value="<?= e($reportType) ?>">
    <input type="hidden" name="period" id="periodHidden" value="<?= e($rawPeriod) ?>">

    <!-- Frequency Selection -->
    <label style="min-width:170px">
      Report Frequency
      <select name="freq" id="freqPicker" onchange="onFreqChange()"
              style="min-height:40px;padding:0 11px;border:1px solid #C3CAD2;border-radius:8px;font-weight:600">
        <option value="day"   <?= $freq === 'day'   ? 'selected' : '' ?>>📆 Daily (Single Day)</option>
        <option value="15d"   <?= $freq === '15d'   ? 'selected' : '' ?>>⏱️ 15 Days (Bi-monthly)</option>
        <option value="month" <?= $freq === 'month' ? 'selected' : '' ?>>📅 Monthly (Full Month)</option>
        <option value="year"  <?= $freq === 'year'  ? 'selected' : '' ?>>📆 Yearly (Annual)</option>
      </select>
    </label>

    <!-- Day Picker (for daily only) -->
    <label id="dayWrap" style="width:170px;<?= $freq !== 'day' ? 'display:none' : '' ?>">
      Date
      <input type="date" name="_day" id="dayPicker"
             value="<?= e($day) ?>"
             onchange="rebuildPeriod()"
             style="min-height:40px;padding:0 11px;border:1px solid #C3CAD2;border-radius:8px">
    </label>

    <!-- Month Picker (for 15-day and monthly) -->
    <label id="ymWrap" style="width:180px;<?= ($freq === 'year' || $freq === 'day') ? 'display:none' : '' ?>">
      Month
      <input type="month" name="_ym" id="ymPicker"
             value="<?= e($ym) ?>"
             onchange="rebuildPeriod()"
             style="min-height:40px;padding:0 11px;border:1px solid #C3CAD2;border-radius:8px">
    </label>

    <!-- Half Picker (for 15-day only) -->
    <label id="halfWrap" style="width:160px;<?= $freq !== '15d' ? 'display:none' : '' ?>">
      Half Interval
      <select name="_half" id="halfPicker" onchange="rebuildPeriod()"
              style="min-height:40px;padding:0 11px;border:1px solid #C3CAD2;border-radius:8px">
        <option value="1" <?= $half === '1' ? 'selected' : '' ?>>1st half (1–15)</option>
        <option value="2" <?= $half === '2' ? 'selected' : '' ?>>2nd half (16–end)</option>
      </select>
    </label>

    <!-- Year Picker (for yearly only) -->
    <label id="yrWrap" style="width:150px;<?= $freq !== 'year' ? 'display:none' : '' ?>">
      Year
      <select name="_yr" id="yrPicker" onchange="rebuildPeriod()"
              style="min-height:40px;padding:0 11px;border:1px solid #C3CAD2;border-radius:8px">
        <?php for ($y = (int)date('Y') + 1; $y >= 2020; $y--): ?>
          <option value="<?= $y ?>" <?= (int)$yr === $y ? 'selected' : '' ?>><?= $y ?></option>
        <?php endfor; ?>
      </select>
    </label>

    <!-- Category -->
    <label style="min-width:180px">
      Category
      <select name="cat" onchange="this.form.submit()"
              style="min-height:40px;padding:0 11px;border:1px solid #C3CAD2;border-radius:8px">
        <option value="">All Categories</option>
        <?php foreach ($cats as $c): ?>
          <option value="<?= e($c['name']) ?>" <?= $cat===$c['name']?'selected':'' ?>><?= e($c['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>

    <!-- Item Selection -->
    <label style="min-width:220px">
      Item
      <select name="item_id" onchange="this.form.submit()"
              style="min-height:40px;padding:0 11px;border:1px solid #C3CAD2;border-radius:8px;max-width:280px">
        <option value="0">All Items</option>
        <?php foreach ($allItems as $ai): ?>
          <option value="<?= (int)$ai['id'] ?>" <?= $itemId===(int)$ai['id']?'selected':'' ?>><?= e($ai['code']) ?> - <?= e($ai['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>

    <!-- Section / Source -->
    <label style="min-width:190px">
      Section / Source
      <select name="section" onchange="this.form.submit()"
              style="min-height:40px;padding:0 11px;border:1px solid #C3CAD2;border-radius:8px">
        <option value="">All Sections</option>
        <?php foreach ($sections as $s): ?>
          <option value="<?= e($s) ?>" <?= $section===$s?'selected':'' ?>><?= e($s) ?></option>
        <?php endforeach; ?>
      </select>
    </label>

    <!-- Stock Status (Inventory Statement only) -->
    <?php if ($reportType === 'inventory'): ?>
    <label style="min-width:170px">
      Stock Status
      <select name="status" onchange="this.form.submit()"
              style="min-height:40px;padding:0 11px;border:1px solid #C3CAD2;border-radius:8px">
        <option value=""    <?= $status===''   ?'selected':'' ?>>All Statuses</option>
        <option value="ok"  <?= $status==='ok' ?'selected':'' ?>>✅ In Stock</option>
        <option value="low" <?= $status==='low'?'selected':'' ?>>⚠️ Low Stock</option>
        <option value="out" <?= $status==='out'?'selected':'' ?>>🔴 Out of Stock</option>
      </select>
    </label>
    <?php endif; ?>

    <div style="display:flex;gap:8px">
      <button class="btn" style="background:var(--port)">View</button>
      <?php if ($cat !== '' || $section !== '' || $status !== '' || $itemId > 0): ?>
        <a class="btn o" href="reports.php?rtype=<?= e($reportType) ?>&freq=<?= e($freq) ?>&period=<?= e($rawPeriod) ?>">Reset</a>
      <?php endif; ?>
    </div>
  </form>
</div>

<!-- Period navigation -->
<div class="box pad noprint" style="margin-bottom:14px">
  <div class="period-nav">
    <?php
      $baseQ = ['rtype' => $reportType, 'freq' => $freq, 'cat' => $cat, 'item_id' => $itemId, 'section' => $section, 'status' => $status];
    ?>
    <a href="reports.php?<?= http_build_query($baseQ + ['period' => $prevP]) ?>">&larr; Previous</a>
    <span class="cur">📅 <?= e($periodLabel) ?></span>
    <a href="reports.php?<?= http_build_query($baseQ + ['period' => $nextP]) ?>">Next &rarr;</a>
  </div>
</div>

<!-- ══════════════════════════════════════════════════════════
     INVENTORY STATEMENT
══════════════════════════════════════════════════════════ -->
<?php if ($reportType === 'inventory'): ?>

<div class="stats" style="margin-bottom:16px">
  <div class="stat" style="--c:#17202A">
    <small>Report Period</small>
    <div style="font-size:18px;font-weight:700"><?= e($periodLabel) ?></div>
  </div>
  <div class="stat" style="--c:#0F766E">
    <small>Total Received (IN)</small>
    <div><?= qty($totRecv) ?></div>
  </div>
  <div class="stat" style="--c:#1D4ED8">
    <small>Total Issued (OUT)</small>
    <div><?= qty($totIss) ?></div>
  </div>
  <div class="stat" style="--c:#B45309">
    <small>Total Stock Value</small>
    <div style="font-size:22px">Rs. <?= n($totVal) ?></div>
  </div>
</div>

<div class="box">
  <h2 style="padding:14px 18px;margin:0;border-bottom:1px solid var(--line)">
    Inventory Statement — <?= e($periodLabel) ?>
    <?php if ($cat !== ''): ?><small style="font-weight:400;color:var(--mut)"> · <?= e($cat) ?></small><?php endif; ?>
  </h2>
  <table>
    <thead>
      <tr>
        <th>Product ID</th>
        <th>Product Name</th>
        <th>Category</th>
        <th>Unit</th>
        <th class="r">Received (IN)</th>
        <th class="r">Issued (OUT)</th>
        <th class="r">Current Balance</th>
        <th class="r">Rate (Rs.)</th>
        <th class="r">Stock Value (Rs.)</th>
        <th>Status</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($reportRows as $r): ?>
        <tr>
          <td><span class="code"><?= e($r['code']) ?></span></td>
          <td><b><?= e($r['name']) ?></b></td>
          <td><?= e($r['cat']) ?></td>
          <td><?= e($r['unit']) ?></td>
          <td class="r" style="color:#0F766E;font-weight:600"><?= $r['rin']  > 0 ? qty($r['rin'])  : '-' ?></td>
          <td class="r" style="color:#1D4ED8;font-weight:600"><?= $r['rout'] > 0 ? qty($r['rout']) : '-' ?></td>
          <td class="r"><b><?= qty($r['bal']) ?></b></td>
          <td class="r"><?= n($r['rate']) ?></td>
          <td class="r" style="font-weight:700"><?= n($r['val']) ?></td>
          <td><?= st($r['bal'], $r['min']) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($reportRows)): ?>
        <tr><td colspan="10" style="text-align:center;padding:24px;color:var(--mut)">No items found for this report.</td></tr>
      <?php else: ?>
        <tr style="font-weight:700;background:#FAFBFC;border-top:2px solid #C3CAD2">
          <td colspan="4">Total</td>
          <td class="r" style="color:#0F766E;font-size:15px"><?= qty($totRecv) ?></td>
          <td class="r" style="color:#1D4ED8;font-size:15px"><?= qty($totIss) ?></td>
          <td class="r">—</td>
          <td class="r">—</td>
          <td class="r" style="font-size:15px">Rs. <?= n($totVal) ?></td>
          <td></td>
        </tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>

<?php endif; ?>

<!-- ══════════════════════════════════════════════════════════
     STOCK LEDGER (IN / OUT / ALL)
══════════════════════════════════════════════════════════ -->
<?php if (in_array($reportType, ['ledger_in','ledger_out','ledger_all'], true)): ?>

<?php
  $ledLabel = match($reportType) {
    'ledger_in'  => 'Stock IN Ledger',
    'ledger_out' => 'Stock OUT Ledger',
    default      => 'Full Stock Ledger (IN + OUT)',
  };
?>

<div class="stats" style="margin-bottom:16px">
  <div class="stat" style="--c:#17202A">
    <small>Report Period</small>
    <div style="font-size:18px;font-weight:700"><?= e($periodLabel) ?></div>
  </div>
  <?php if ($reportType !== 'ledger_out'): ?>
  <div class="stat" style="--c:#0F766E">
    <small>Total Received (IN)</small>
    <div><?= qty($ledTotIn) ?></div>
  </div>
  <?php endif; ?>
  <?php if ($reportType !== 'ledger_in'): ?>
  <div class="stat" style="--c:#1D4ED8">
    <small>Total Issued (OUT)</small>
    <div><?= qty($ledTotOut) ?></div>
  </div>
  <?php endif; ?>
  <?php if ($reportType !== 'ledger_out'): ?>
  <div class="stat" style="--c:#B45309">
    <small>Total IN Value (Rs.)</small>
    <div style="font-size:22px">Rs. <?= n($ledTotVal) ?></div>
  </div>
  <?php endif; ?>
  <div class="stat" style="--c:#6B7785">
    <small>Entries</small>
    <div><?= count($ledgerRows) ?></div>
  </div>
</div>

<div class="box">
  <h2 style="padding:14px 18px;margin:0;border-bottom:1px solid var(--line)">
    <?= e($ledLabel) ?> — <?= e($periodLabel) ?>
    <?php if ($cat     !== ''): ?><small style="font-weight:400;color:var(--mut)"> · <?= e($cat) ?></small><?php endif; ?>
    <?php if ($section !== ''): ?><small style="font-weight:400;color:var(--mut)"> · <?= e($section) ?></small><?php endif; ?>
  </h2>
  <table>
    <thead>
      <tr>
        <th>Date</th>
        <th>Reference</th>
        <?php if ($reportType === 'ledger_all'): ?><th>Type</th><?php endif; ?>
        <th>Source / Section</th>
        <th>Product ID</th>
        <th>Product Name</th>
        <th>Category</th>
        <th class="r">Quantity</th>
        <th>Unit</th>
        <th class="r">Unit Price (Rs.)</th>
        <th class="r">Total Value (Rs.)</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($ledgerRows as $r):
        $isIn    = $r['entry_type'] === 'IN';
        $uPrice  = $r['unit_price'] !== null ? (float)$r['unit_price'] : (float)$r['rate'];
        $rowVal  = $r['total_price'] !== null ? (float)$r['total_price'] : ((float)$r['quantity'] * $uPrice);
        $typeCol = $isIn ? '#0F766E' : '#1D4ED8';
        $typeLbl = $isIn ? 'IN' : 'OUT';
      ?>
        <tr>
          <td><?= e($r['entry_date']) ?></td>
          <td><b><?= e($r['reference']) ?></b></td>
          <?php if ($reportType === 'ledger_all'): ?>
            <td>
              <span class="pill" style="background:<?= $typeCol ?>;font-size:11px;padding:2px 9px">
                <?= $typeLbl ?>
              </span>
            </td>
          <?php endif; ?>
          <td><span style="color:var(--mut)"><?= e($r['source']) ?></span></td>
          <td><span class="code"><?= e($r['item_code']) ?></span></td>
          <td><?= e($r['item_name']) ?></td>
          <td><?= e($r['category']) ?></td>
          <td class="r" style="color:<?= $typeCol ?>;font-weight:700"><?= qty($r['quantity']) ?></td>
          <td><?= e($r['unit']) ?></td>
          <td class="r"><?= n($uPrice) ?></td>
          <td class="r" style="font-weight:600"><?= n($rowVal) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($ledgerRows)): ?>
        <tr><td colspan="11" style="text-align:center;padding:24px;color:var(--mut)">No ledger entries found for this period.</td></tr>
      <?php else: ?>
        <tr style="font-weight:700;background:#FAFBFC;border-top:2px solid #C3CAD2">
          <td colspan="<?= $reportType === 'ledger_all' ? 7 : 6 ?>">Total</td>
          <td class="r" style="color:#0F766E;font-size:15px">
            <?= $reportType !== 'ledger_out' ? qty($ledTotIn) : '' ?>
            <?= $reportType === 'ledger_all' ? ' / ' : '' ?>
            <?= $reportType !== 'ledger_in'  ? '<span style="color:#1D4ED8">' . qty($ledTotOut) . '</span>' : '' ?>
          </td>
          <td colspan="2"></td>
          <td class="r" style="font-size:15px">Rs. <?= n($ledTotVal) ?></td>
        </tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>

<?php endif; ?>

<script>
function onFreqChange() {
  var freq = document.getElementById('freqPicker').value;
  var dayWrap  = document.getElementById('dayWrap');
  var ymWrap   = document.getElementById('ymWrap');
  var halfWrap = document.getElementById('halfWrap');
  var yrWrap   = document.getElementById('yrWrap');

  if (freq === 'day') {
    dayWrap.style.display  = '';
    ymWrap.style.display   = 'none';
    halfWrap.style.display = 'none';
    yrWrap.style.display   = 'none';
  } else if (freq === '15d') {
    dayWrap.style.display  = 'none';
    ymWrap.style.display   = '';
    halfWrap.style.display = '';
    yrWrap.style.display   = 'none';
  } else if (freq === 'month') {
    dayWrap.style.display  = 'none';
    ymWrap.style.display   = '';
    halfWrap.style.display = 'none';
    yrWrap.style.display   = 'none';
  } else if (freq === 'year') {
    dayWrap.style.display  = 'none';
    ymWrap.style.display   = 'none';
    halfWrap.style.display = 'none';
    yrWrap.style.display   = '';
  }
  rebuildPeriod();
}

function rebuildPeriod() {
  var freq = document.getElementById('freqPicker').value;
  var day  = document.getElementById('dayPicker').value;
  var ym   = document.getElementById('ymPicker').value;
  var half = document.getElementById('halfPicker').value;
  var yr   = document.getElementById('yrPicker').value;
  var hidden = document.getElementById('periodHidden');

  if (freq === 'day') {
    if (day) {
      hidden.value = day;
      document.getElementById('filterForm').submit();
    }
  } else if (freq === '15d') {
    if (ym && half) {
      hidden.value = ym + '-' + half;
      document.getElementById('filterForm').submit();
    }
  } else if (freq === 'month') {
    if (ym) {
      hidden.value = ym;
      document.getElementById('filterForm').submit();
    }
  } else if (freq === 'year') {
    if (yr) {
      hidden.value = yr;
      document.getElementById('filterForm').submit();
    }
  }
}
</script>

<?php admin_bottom(); ?>
