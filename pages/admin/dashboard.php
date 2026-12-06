<?php
require_once __DIR__ . '/layout.php';

/* ── Handle approve / reject POST ── */
$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['user_action'])) {
    $act    = $_POST['user_action'] ?? '';
    $uid    = (int)($_POST['target_user_id'] ?? 0);
    $role   = $_POST['assign_role'] ?? 'user';
    if (!in_array($role, ['user','stock_keeper','admin'], true)) $role = 'user';

    if ($uid > 0) {
        try {
            if ($act === 'approve') {
                q("UPDATE users SET status='approved', role=? WHERE id=?", [$role, $uid]);
                $msg = "User #$uid approved as " . strtoupper(str_replace('_', ' ', $role)) . ".";
            } elseif ($act === 'reject') {
                q("UPDATE users SET status='rejected' WHERE id=?", [$uid]);
                $msg = "User #$uid registration request rejected.";
            }
        } catch (Throwable $e) {
            $err = $e->getMessage();
        }
    }
}

/* ── Fetch data ── */
$pendingUsers = [];
$statsData    = [];
$catBalances  = [];
$statusRow    = [];

try {
    // Pending user registrations
    $pendingUsers = q("SELECT * FROM users WHERE status='pending' ORDER BY created_at DESC")->fetchAll();

    // Summary stats
    $statsData = [
        'total_items'  => (int)q("SELECT COUNT(*) FROM items")->fetchColumn(),
        'total_cats'   => (int)q("SELECT COUNT(*) FROM categories")->fetchColumn(),
        'low_stock'    => (int)q("SELECT COUNT(*) FROM item_balances WHERE balance <= reorder_level AND reorder_level > 0")->fetchColumn(),
        'pending_users'=> count($pendingUsers),
        'total_users'  => (int)q("SELECT COUNT(*) FROM users WHERE status='approved'")->fetchColumn(),
        'total_stock'  => (int)q("SELECT COALESCE(SUM(balance),0) FROM item_balances")->fetchColumn(),
    ];

    // Category balances for bar chart
    $catBalances = q("SELECT c.name, COALESCE(c.color, '#0F766E') AS color, COALESCE(SUM(b.balance), 0) AS balance
                      FROM categories c
                      LEFT JOIN items i ON i.category_id = c.id
                      LEFT JOIN item_balances b ON b.id = i.id
                      GROUP BY c.id, c.name, c.color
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
} catch (Throwable $e) {
    $err = $err ?: $e->getMessage();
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

/* ── Render ── */
$headerBtns = '
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <a href="reports.php"   class="btn" style="background:#0F766E">📊 Generate Reports</a>
    <a href="inventory.php" class="btn" style="background:#1D4ED8">📋 View All Stock</a>
    <a href="users.php"     class="btn" style="background:#B45309">👥 Manage Users</a>
  </div>';

admin_top('Admin Dashboard', 'dashboard.php', $headerBtns);
?>

<?php if ($msg): ?>
  <div class="alert ok">&#10003; <?= e($msg) ?></div>
<?php endif; ?>
<?php if ($err): ?>
  <div class="alert err">&#10005; <?= e($err) ?></div>
<?php endif; ?>

<!-- ── ADMIN NOTIFICATION ALERT FOR PENDING REGISTRATIONS ── -->
<?php if (!empty($pendingUsers)): ?>
  <div style="background:#FFFBEB;border:1px solid #FCD34D;border-left:5px solid #D97706;border-radius:12px;padding:16px 20px;margin-bottom:18px;display:flex;align-items:center;justify-content:space-between;gap:16px;box-shadow:0 4px 12px rgba(217,119,6,0.09);flex-wrap:wrap">
    <div style="display:flex;align-items:center;gap:14px">
      <div style="width:44px;height:44px;background:#FDE68A;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:24px;flex-shrink:0">
        🔔
      </div>
      <div>
        <div style="font-size:15.5px;font-weight:700;color:#92400E;line-height:1.3">
          Attention Admin: <?= count($pendingUsers) ?> New User Account Registration<?= count($pendingUsers) > 1 ? 's' : '' ?> Awaiting Your Approval!
        </div>
        <div style="font-size:13px;color:#B45309;margin-top:3px">
          <?= count($pendingUsers) > 1 ? count($pendingUsers) . ' new accounts have' : 'A new account has' ?> registered and cannot access the system until approved. Please review and assign roles below.
        </div>
      </div>
    </div>
    <div style="display:flex;gap:8px;flex-shrink:0">
      <a href="#pendingApprovalsSection" class="btn" style="background:#D97706;color:#fff;font-size:13px;font-weight:700;padding:8px 14px;border-radius:8px;text-decoration:none">
        Review Below &darr;
      </a>
      <a href="users.php" class="btn" style="background:#B45309;color:#fff;font-size:13px;font-weight:700;padding:8px 14px;border-radius:8px;text-decoration:none">
        Open User Approvals &rarr;
      </a>
    </div>
  </div>
<?php endif; ?>

<!-- ── STAT CARDS ── -->
<div class="stats">
  <div class="stat" style="--c:#0F766E">
    <small>Total Items</small>
    <div class="num"><?= $statsData['total_items'] ?? 0 ?></div>
  </div>
  <div class="stat" style="--c:#1D4ED8">
    <small>Categories</small>
    <div class="num"><?= $statsData['total_cats'] ?? 0 ?></div>
  </div>
  <div class="stat" style="--c:#B42318">
    <small>Low / Out of Stock</small>
    <div class="num"><?= $statsData['low_stock'] ?? 0 ?></div>
  </div>
  <div class="stat" style="--c:#B45309">
    <small>Pending Approvals</small>
    <div class="num"><?= $statsData['pending_users'] ?? 0 ?></div>
  </div>
  <div class="stat" style="--c:#6B21A8">
    <small>Approved Users</small>
    <div class="num"><?= $statsData['total_users'] ?? 0 ?></div>
  </div>
  <div class="stat" style="--c:#0369A1">
    <small>Total Stock Units</small>
    <div class="num"><?= number_format($statsData['total_stock'] ?? 0) ?></div>
  </div>
</div>

<!-- ── PROMINENT USER APPROVAL REQUESTS (PRIORITY SECTION) ── -->
<div class="box" id="pendingApprovalsSection" style="border-top:4px solid #B45309;margin-bottom:18px">
  <div class="box-head" style="background:#FFFBEB;border-radius:12px 12px 0 0">
    <div>
      <span style="color:#92400E;font-size:16px;font-weight:700">
        🛡️ User Registration Approval Requests
      </span>
      <?php if (count($pendingUsers) > 0): ?>
        <span class="pill" style="background:#B45309;margin-left:8px"><?= count($pendingUsers) ?> Pending Approval</span>
      <?php else: ?>
        <span class="pill" style="background:#0F766E;margin-left:8px">All Cleared</span>
      <?php endif; ?>
      <div style="font-size:13px;color:#B45309;margin-top:4px;font-weight:400">
        Review newly registered user accounts, assign their access level, and grant system access.
      </div>
    </div>
    <a href="users.php" style="font-size:13px;color:#92400E;font-weight:700;text-decoration:none">
      Manage All Users &rarr;
    </a>
  </div>

  <?php if (!empty($pendingUsers)): ?>
    <div style="overflow-x:auto">
      <table>
        <thead>
          <tr>
            <th>Full Name</th>
            <th>Username</th>
            <th>Email</th>
            <th>Section</th>
            <th>Registered At</th>
            <th>Assign Role &amp; Approve</th>
            <th class="r">Decline</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($pendingUsers as $pu): ?>
          <tr>
            <td><b><?= e($pu['full_name']) ?></b></td>
            <td><span class="code"><?= e($pu['username']) ?></span></td>
            <td><?= e($pu['email']) ?></td>
            <td><span class="pill" style="background:#1D4ED8"><?= e($pu['section'] ?? 'General') ?></span></td>
            <td><small style="color:var(--mut)"><?= e($pu['created_at']) ?></small></td>
            <td>
              <form method="POST" style="display:flex;align-items:center;gap:6px;margin:0">
                <input type="hidden" name="user_action"    value="approve">
                <input type="hidden" name="target_user_id" value="<?= (int)$pu['id'] ?>">
                <select name="assign_role" style="font-size:12.5px;padding:4px 8px;min-height:34px;border-radius:6px">
                  <option value="user"        selected>Standard User (Read-Only)</option>
                  <option value="stock_keeper">Stock Keeper</option>
                  <option value="admin">Administrator</option>
                </select>
                <button type="submit" class="btn btn-sm" style="background:#0F766E">&#10003; Approve</button>
              </form>
            </td>
            <td class="r">
              <form method="POST" style="margin:0"
                onsubmit="return confirm('Reject registration for <?= e($pu['username']) ?>?')">
                <input type="hidden" name="user_action"    value="reject">
                <input type="hidden" name="target_user_id" value="<?= (int)$pu['id'] ?>">
                <button type="submit" class="btn btn-sm" style="background:#B42318">&#10005; Reject</button>
              </form>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php else: ?>
    <div style="padding:18px 20px;color:var(--mut);display:flex;align-items:center;gap:8px;font-size:14px">
      <span style="color:#059669;font-size:18px;font-weight:700">&#10003;</span>
      All registration requests reviewed. No pending accounts at this time.
    </div>
  <?php endif; ?>
</div>

<!-- ── INVENTORY CHARTS ── -->
<div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:18px" id="chartsRow">

  <!-- Bar chart: Stock balance per category -->
  <div class="box pad">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:4px">
      <b style="font-size:15px">Stock Balance by Category</b>
      <a href="categories.php" style="font-size:12px;color:#0F766E;text-decoration:none;font-weight:600">View All &rarr;</a>
    </div>
    <div style="margin-top:10px;position:relative;width:100%;height:220px;overflow:hidden">
      <canvas id="chartBar"></canvas>
    </div>
  </div>

  <!-- Doughnut chart: Stock status breakdown -->
  <div class="box pad">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:4px">
      <b style="font-size:15px">Stock Status Overview</b>
      <a href="inventory.php" style="font-size:12px;color:#0F766E;text-decoration:none;font-weight:600">View Inventory &rarr;</a>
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

<!-- Line chart: Stock Movement Trend -->
<div class="box pad" style="margin-bottom:18px">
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
      <a href="ledger.php" style="font-size:12px;color:#0F766E;text-decoration:none;font-weight:600;margin-left:4px">View Ledger &rarr;</a>
    </div>
  </div>
  <div style="margin-top:10px;position:relative;width:100%;height:220px;overflow:hidden">
    <canvas id="chartLine"></canvas>
  </div>
</div>



<!-- ── QUICK LINKS ── -->
<div class="two">
  <div class="box">
    <div class="box-head">📦 Stock Management</div>
    <div style="padding:16px;display:flex;flex-direction:column;gap:10px">
      <a href="inventory.php"     class="btn" style="background:#1D4ED8;justify-content:flex-start">📋 View Full Inventory</a>
      <a href="receive_stock.php" class="btn" style="background:#0F766E;justify-content:flex-start">📥 Receive New Stock</a>
      <a href="ledger.php"        class="btn" style="background:#374151;justify-content:flex-start">📒 Stock Ledger</a>
      <a href="issue_notes.php"   class="btn" style="background:#B45309;justify-content:flex-start">📤 Issue Notes</a>
    </div>
  </div>

  <div class="box">
    <div class="box-head">📊 Reports &amp; Settings</div>
    <div style="padding:16px;display:flex;flex-direction:column;gap:10px">
      <a href="reports.php"    class="btn" style="background:#0F766E;justify-content:flex-start">📊 Generate Inventory Reports</a>
      <a href="categories.php" class="btn" style="background:#374151;justify-content:flex-start">🏷️ Manage Categories</a>
      <a href="users.php"      class="btn" style="background:#6B21A8;justify-content:flex-start">👥 Manage All Users</a>
      <a href="audit_log.php"  class="btn" style="background:#0369A1;justify-content:flex-start">🔍 Audit Log</a>
    </div>
  </div>
</div>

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
          backgroundColor: catColors.map(c => (c || '#0F766E') + 'CC'),
          borderColor: catColors.map(c => c || '#0F766E'),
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

<?php admin_bottom(); ?>

