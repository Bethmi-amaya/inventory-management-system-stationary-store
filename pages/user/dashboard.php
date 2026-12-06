<?php
require_once __DIR__ . '/layout.php';

/* ── Fetch Dashboard Data ── */
$statsData   = [];
$catBalances = [];
$statusRow   = [];
$redOrders   = [];
$blueOrders  = [];

try {
    // Summary stats
    $statsData = [
        'total_items'  => (int)q("SELECT COUNT(*) FROM items")->fetchColumn(),
        'total_cats'   => (int)q("SELECT COUNT(*) FROM categories")->fetchColumn(),
        'low_stock'    => (int)q("SELECT COUNT(*) FROM item_balances WHERE balance <= reorder_level AND reorder_level > 0")->fetchColumn(),
        'out_stock'    => (int)q("SELECT COUNT(*) FROM item_balances WHERE balance <= 0")->fetchColumn(),
        'total_stock'  => (int)q("SELECT COALESCE(SUM(balance),0) FROM item_balances")->fetchColumn(),
        'today_recv'   => (int)q("SELECT COALESCE(SUM(quantity),0) FROM stock_entries WHERE entry_type='IN' AND entry_date=CURDATE()")->fetchColumn(),
    ];

    // Category balances for bar chart & table
    $catBalances = q("SELECT c.id, c.name, c.code, COALESCE(c.color, '#0F766E') AS color, 
                             COUNT(i.id) AS items_count, COALESCE(SUM(b.balance), 0) AS balance
                      FROM categories c
                      LEFT JOIN items i ON i.category_id = c.id
                      LEFT JOIN item_balances b ON b.id = i.id
                      GROUP BY c.id, c.name, c.code, c.color
                      ORDER BY c.name ASC")->fetchAll();

    // Stock status counts for doughnut chart
    $statusRow = q("SELECT 
                      COALESCE(SUM(CASE WHEN balance > reorder_level THEN 1 ELSE 0 END), 0) AS ok_cnt,
                      COALESCE(SUM(CASE WHEN balance > 0 AND balance <= reorder_level THEN 1 ELSE 0 END), 0) AS low_cnt,
                      COALESCE(SUM(CASE WHEN balance <= 0 THEN 1 ELSE 0 END), 0) AS out_cnt
                    FROM item_balances")->fetch();

    // Stock movement trend for line chart (Last 30 Days)
    $trendFrom = date('Y-m-d', strtotime('-29 days'));
    $trendTo   = date('Y-m-d');
    $trendTx   = q("SELECT entry_date, entry_type, SUM(quantity) AS qty
                    FROM stock_entries
                    WHERE entry_date BETWEEN ? AND ?
                    GROUP BY entry_date, entry_type
                    ORDER BY entry_date ASC", [$trendFrom, $trendTo])->fetchAll();

    // Recent Red Orders (Buy Outside)
    $redOrders = q("SELECT o.*, i.name AS item_name, i.code AS item_code 
                    FROM orders o 
                    JOIN items i ON i.id = o.item_id 
                    WHERE o.type='red' 
                    ORDER BY o.order_date DESC, o.id DESC LIMIT 8")->fetchAll();

    // Recent Blue Orders (Issued from stock)
    $blueOrders = q("SELECT o.*, i.name AS item_name, i.code AS item_code 
                     FROM orders o 
                     JOIN items i ON i.id = o.item_id 
                     WHERE o.type='blue' 
                     ORDER BY o.order_date DESC, o.id DESC LIMIT 8")->fetchAll();

} catch (Throwable $e) {
    $err = $e->getMessage();
}

$chartCatNames  = array_column($catBalances, 'name');
$chartCatBals   = array_map('floatval', array_column($catBalances, 'balance'));
$chartCatColors = array_column($catBalances, 'color');
$okCnt  = (int)($statusRow['ok_cnt'] ?? 0);
$lowCnt = (int)($statusRow['low_cnt'] ?? 0);
$outCnt = (int)($statusRow['out_cnt'] ?? 0);

$trendLabels = [];
$trendIn     = [];
$trendOut    = [];
$trendInMap  = [];
$trendOutMap = [];

foreach ($trendTx ?? [] as $t) {
    $d = $t['entry_date'];
    $type = strtoupper($t['entry_type']);
    if ($type === 'IN') {
        $trendInMap[$d] = (float)$t['qty'];
    } elseif ($type === 'OUT') {
        $trendOutMap[$d] = (float)$t['qty'];
    }
}

for ($i = 29; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $trendLabels[] = date('M j', strtotime($d));
    $trendIn[]     = $trendInMap[$d] ?? 0;
    $trendOut[]    = $trendOutMap[$d] ?? 0;
}

$headerBtns = '
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <a href="reports.php"   class="btn" style="background:#0F766E">📊 View &amp; Print Reports</a>
    <a href="inventory.php" class="btn" style="background:#0284C7">📋 View Inventory</a>
    <a href="ledger.php"    class="btn" style="background:#374151">📒 Stock Ledger</a>
  </div>';

user_top('Dashboard Overview', 'dashboard.php', $headerBtns);
?>

<?php if (!empty($err)): ?>
  <div class="alert err">&#10005; <?= e($err) ?></div>
<?php endif; ?>

<!-- ── STAT CARDS ── -->
<div class="stats">
  <div class="stat" style="--c:#0F766E">
    <small>Total Catalog Items</small>
    <div class="num"><?= $statsData['total_items'] ?? 0 ?></div>
  </div>
  <div class="stat" style="--c:#0284C7">
    <small>Categories</small>
    <div class="num"><?= $statsData['total_cats'] ?? 0 ?></div>
  </div>
  <div class="stat" style="--c:#B42318">
    <small>Low / Out of Stock</small>
    <div class="num"><?= $statsData['low_stock'] ?? 0 ?></div>
  </div>
  <div class="stat" style="--c:#1D4ED8">
    <small>Total Stock Units</small>
    <div class="num"><?= number_format($statsData['total_stock'] ?? 0) ?></div>
  </div>
  <div class="stat" style="--c:#B45309">
    <small>Pending Outside Orders</small>
    <div class="num"><?= count($redOrders) ?></div>
  </div>
  <div class="stat" style="--c:#059669">
    <small>Received Today</small>
    <div class="num"><?= number_format($statsData['today_recv'] ?? 0) ?></div>
  </div>
</div>

<!-- ── CHARTS ROW 1: DISTRIBUTION CHARTS ── -->
<div style="display:grid;grid-template-columns:1fr 1fr;gap:16px" id="chartsRow">

  <!-- Bar chart: Stock balance per category -->
  <div class="box pad">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:4px">
      <b style="font-size:15px">Stock Balance by Category</b>
      <a href="categories.php" style="font-size:12px;color:#0284C7;text-decoration:none;font-weight:600">View All &rarr;</a>
    </div>
    <div style="margin-top:10px;position:relative;width:100%;height:220px;overflow:hidden">
      <canvas id="chartBar"></canvas>
    </div>
  </div>

  <!-- Doughnut chart: Stock status breakdown -->
  <div class="box pad">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:4px">
      <b style="font-size:15px">Stock Status Overview</b>
      <a href="inventory.php" style="font-size:12px;color:#0284C7;text-decoration:none;font-weight:600">View Inventory &rarr;</a>
    </div>
    <div style="margin-top:16px;display:flex;align-items:center;justify-content:center;gap:24px;flex-wrap:wrap">
      <div style="position:relative;width:150px;height:150px;flex-shrink:0">
        <canvas id="chartDoughnut" width="150" height="150"></canvas>
      </div>
      <div id="chartDoughnutLegend" style="font-size:13px;display:flex;flex-direction:column;gap:10px;flex:1;min-width:140px;max-width:200px"></div>
    </div>
  </div>

</div>
<style>
  @media(max-width:760px){#chartsRow{grid-template-columns:1fr}}
</style>

<!-- ── CHARTS ROW 2: LINE CHART ── -->
<div class="box pad">
  <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;flex-wrap:wrap;gap:8px">
    <div>
      <b style="font-size:15px">Stock Movement Trend (Last 30 Days)</b>
      <div style="font-size:12px;color:var(--mut);margin-top:2px">Daily received (Stock IN) vs issued (Stock OUT) quantities</div>
    </div>
    <div style="display:flex;align-items:center;gap:16px;font-size:12.5px">
      <span style="display:inline-flex;align-items:center;gap:6px">
        <span style="display:inline-block;width:12px;height:3px;background:#0F766E;border-radius:2px"></span>
        <b style="color:#0F766E">Stock IN</b>
      </span>
      <span style="display:inline-flex;align-items:center;gap:6px">
        <span style="display:inline-block;width:12px;height:3px;background:#1D4ED8;border-radius:2px"></span>
        <b style="color:#1D4ED8">Stock OUT</b>
      </span>
      <a href="ledger.php" style="font-size:12px;color:#0284C7;text-decoration:none;font-weight:600;margin-left:4px">View Ledger &rarr;</a>
    </div>
  </div>
  <div style="margin-top:10px;position:relative;width:100%;height:220px;overflow:hidden">
    <canvas id="chartLine"></canvas>
  </div>
</div>

<!-- ── TWO COLUMNS: ORDERS OVERVIEW (READ-ONLY) ── -->
<div class="two">
  <!-- Red Orders -->
  <div class="box">
    <div class="box-head" style="color:#B42318;background:#FEF2F2">
      <span>🛒 Red Orders (Not in Stock &bull; External Procurement)</span>
      <a href="orders.php" style="font-size:12px;font-weight:600;color:#B42318">All Orders &rarr;</a>
    </div>
    <div style="overflow-x:auto">
      <table>
        <thead>
          <tr>
            <th>Date</th>
            <th>Item</th>
            <th>Section</th>
            <th class="r">Qty</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($redOrders)): ?>
            <tr><td colspan="5" style="text-align:center;padding:24px;color:var(--mut)">No pending red orders.</td></tr>
          <?php else: ?>
            <?php foreach ($redOrders as $ro): ?>
              <tr>
                <td style="color:var(--mut);font-size:12.5px"><?= e($ro['order_date']) ?></td>
                <td><b><?= e($ro['item_name']) ?></b></td>
                <td><span class="pill" style="background:#1D4ED8"><?= e($ro['section_name']) ?></span></td>
                <td class="r" style="font-weight:700"><?= (int)$ro['qty'] ?></td>
                <td><span class="tag low"><?= e($ro['status']) ?></span></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Blue Orders -->
  <div class="box">
    <div class="box-head" style="color:#1D4ED8;background:#EFF6FF">
      <span>📦 Blue Orders (Internal Stock Requests)</span>
      <a href="orders.php" style="font-size:12px;font-weight:600;color:#1D4ED8">All Orders &rarr;</a>
    </div>
    <div style="overflow-x:auto">
      <table>
        <thead>
          <tr>
            <th>Date</th>
            <th>Item</th>
            <th>Section</th>
            <th class="r">Qty</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($blueOrders)): ?>
            <tr><td colspan="5" style="text-align:center;padding:24px;color:var(--mut)">No internal stock requests.</td></tr>
          <?php else: ?>
            <?php foreach ($blueOrders as $bo): ?>
              <tr>
                <td style="color:var(--mut);font-size:12.5px"><?= e($bo['order_date']) ?></td>
                <td><b><?= e($bo['item_name']) ?></b></td>
                <td><span class="pill" style="background:#0F766E"><?= e($bo['section_name']) ?></span></td>
                <td class="r" style="font-weight:700"><?= (int)$bo['qty'] ?></td>
                <td><span class="tag ok"><?= e($bo['status']) ?></span></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- ── CATEGORY STOCK BREAKDOWN ── -->
<div class="box">
  <div class="box-head">
    <span>🏷️ Category Stock Balances</span>
    <a href="categories.php" style="font-size:12px;font-weight:600;color:#0284C7">Browse Categories &rarr;</a>
  </div>
  <div style="overflow-x:auto">
    <table>
      <thead>
        <tr>
          <th>Category Code</th>
          <th>Category Name</th>
          <th class="r">Items Listed</th>
          <th class="r">Live Stock Balance</th>
          <th class="r">Action</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($catBalances as $cb): ?>
          <tr>
            <td><span class="code"><?= e($cb['code']) ?></span></td>
            <td>
              <span style="display:inline-block;width:10px;height:10px;border-radius:2px;background:<?= e($cb['color']) ?>;margin-right:6px"></span>
              <b><?= e($cb['name']) ?></b>
            </td>
            <td class="r"><?= (int)$cb['items_count'] ?> items</td>
            <td class="r" style="font-weight:700;color:#0F766E"><?= number_format((float)$cb['balance']) ?> units</td>
            <td class="r">
              <a href="inventory.php?cat=<?= urlencode($cb['name']) ?>" class="btn btn-sm o">View Items &rarr;</a>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ── Chart.js Scripts ── -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
(function() {
  if (!window.Chart) return;

  const catNames  = <?= json_encode($chartCatNames, JSON_UNESCAPED_UNICODE) ?>;
  const catBals   = <?= json_encode($chartCatBals) ?>;
  const catColors = <?= json_encode($chartCatColors) ?>;

  const okCnt  = <?= (int)$okCnt ?>;
  const lowCnt = <?= (int)$lowCnt ?>;
  const outCnt = <?= (int)$outCnt ?>;

  const trendLabels = <?= json_encode($trendLabels, JSON_UNESCAPED_UNICODE) ?>;
  const trendIn     = <?= json_encode($trendIn) ?>;
  const trendOut    = <?= json_encode($trendOut) ?>;

  // ── Bar chart: Stock balance per category ──
  const barCtx = document.getElementById('chartBar');
  if (barCtx) {
    new Chart(barCtx, {
      type: 'bar',
      data: {
        labels: catNames,
        datasets: [{
          label: 'Stock Balance',
          data: catBals,
          backgroundColor: catColors.map(c => (c || '#0284C7') + 'CC'),
          borderColor: catColors.map(c => c || '#0284C7'),
          borderWidth: 2,
          borderRadius: 6,
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { display: false },
          tooltip: {
            callbacks: {
              label: ctx => ' ' + ctx.parsed.y.toLocaleString() + ' units'
            }
          }
        },
        scales: {
          x: { grid: { display: false }, ticks: { font: { size: 11 } } },
          y: { beginAtZero: true, ticks: { font: { size: 11 } } }
        }
      }
    });
  }

  // ── Doughnut chart: Stock status breakdown ──
  const dCtx = document.getElementById('chartDoughnut');
  if (dCtx) {
    new Chart(dCtx, {
      type: 'doughnut',
      data: {
        labels: ['In Stock', 'Low Stock', 'Out of Stock'],
        datasets: [{
          data: [okCnt, lowCnt, outCnt],
          backgroundColor: ['#0F766E', '#B45309', '#B42318'],
          borderWidth: 2,
          borderColor: '#fff',
          hoverOffset: 8
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '68%',
        plugins: {
          legend: { display: false },
          tooltip: {
            callbacks: {
              label: ctx => ' ' + ctx.label + ': ' + ctx.parsed + ' items'
            }
          }
        }
      }
    });
  }

  // ── Custom doughnut legend ──
  const leg = document.getElementById('chartDoughnutLegend');
  if (leg) {
    const total = okCnt + lowCnt + outCnt || 1;
    leg.innerHTML = [
      { label: 'In Stock',     count: okCnt,  color: '#0F766E' },
      { label: 'Low Stock',    count: lowCnt, color: '#B45309' },
      { label: 'Out of Stock', count: outCnt, color: '#B42318' },
    ].map(d => `
      <div style="display:flex;align-items:center;gap:8px;white-space:nowrap">
        <span style="display:inline-block;width:12px;height:12px;border-radius:3px;background:${d.color};flex-shrink:0"></span>
        <span style="color:var(--mut)">${d.label}</span>
        <b style="margin-left:auto;padding-left:12px">${d.count}</b>
        <span style="color:var(--mut);font-size:11px">(${Math.round(d.count/total*100)}%)</span>
      </div>`).join('');
  }

  // ── Line chart: Stock movement trend (Last 30 Days) ──
  const lineCtx = document.getElementById('chartLine');
  if (lineCtx) {
    new Chart(lineCtx, {
      type: 'line',
      data: {
        labels: trendLabels,
        datasets: [
          {
            label: 'Stock IN (Received)',
            data: trendIn,
            borderColor: '#0F766E',
            backgroundColor: 'rgba(15, 118, 110, 0.12)',
            fill: true,
            tension: 0.35,
            borderWidth: 2.5,
            pointRadius: 3,
            pointHoverRadius: 6,
            pointBackgroundColor: '#0F766E',
          },
          {
            label: 'Stock OUT (Issued)',
            data: trendOut,
            borderColor: '#1D4ED8',
            backgroundColor: 'rgba(29, 78, 216, 0.08)',
            fill: true,
            tension: 0.35,
            borderWidth: 2.5,
            pointRadius: 3,
            pointHoverRadius: 6,
            pointBackgroundColor: '#1D4ED8',
          }
        ]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        interaction: {
          mode: 'index',
          intersect: false,
        },
        plugins: {
          legend: { display: false },
          tooltip: {
            callbacks: {
              label: ctx => ' ' + ctx.dataset.label + ': ' + ctx.parsed.y.toLocaleString() + ' units'
            }
          }
        },
        scales: {
          x: {
            grid: { display: false },
            ticks: { font: { size: 11 }, maxRotation: 0, autoSkip: true, maxTicksLimit: 12 }
          },
          y: {
            beginAtZero: true,
            grid: { color: '#E5E7EB' },
            ticks: { font: { size: 11 }, precision: 0 }
          }
        }
      }
    });
  }
})();
</script>

<?php user_bottom(); ?>
