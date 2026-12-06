<?php
require_once __DIR__ . '/layout.php';

$sec = trim($_GET['sec'] ?? '');
$typ = trim($_GET['typ'] ?? ''); // '' | 'red' | 'blue'

$w = [];
$p = [];

if ($sec !== '') {
    $w[] = "o.section_name = ?";
    $p[] = $sec;
}
if ($typ === 'red' || $typ === 'blue') {
    $w[] = "o.type = ?";
    $p[] = $typ;
}

$whereSql = $w ? "WHERE " . implode(' AND ', $w) : "";

$orders = q("SELECT o.*, i.name AS item_name, i.code AS item_code, i.unit, c.name AS cat_name
             FROM orders o
             JOIN items i ON i.id = o.item_id
             JOIN categories c ON c.id = i.category_id
             $whereSql
             ORDER BY o.order_date DESC, o.id DESC", $p)->fetchAll();

$sections = ['Admin', 'Navigation', 'Engineering', 'Finance', 'Operations'];

$redCount  = (int)q("SELECT COUNT(*) FROM orders WHERE type='red'")->fetchColumn();
$blueCount = (int)q("SELECT COUNT(*) FROM orders WHERE type='blue'")->fetchColumn();

user_top('Material & Stationery Orders', 'orders.php');
?>

<!-- ── SUMMARY STATS ── -->
<div class="stats" style="margin-bottom:14px">
  <div class="stat" style="--c:#B42318">
    <small>Red Orders (To Buy Outside)</small>
    <div class="num"><?= $redCount ?></div>
  </div>
  <div class="stat" style="--c:#1D4ED8">
    <small>Blue Orders (Internal Stock Requests)</small>
    <div class="num"><?= $blueCount ?></div>
  </div>
  <div class="stat" style="--c:#0284C7">
    <small>Total Orders In View</small>
    <div class="num"><?= count($orders) ?></div>
  </div>
</div>

<!-- ── FILTERS ── -->
<div class="box pad" style="margin-bottom:14px">
  <form method="get" style="display:flex;gap:12px;flex-wrap:wrap;align-items:center">
    <!-- Type Filter Pills -->
    <div style="display:flex;gap:4px">
      <a href="orders.php?<?= http_build_query(array_merge($_GET, ['typ' => ''])) ?>" 
         class="btn btn-sm <?= $typ === '' ? '' : 'o' ?>" style="<?= $typ === '' ? 'background:#1E293B' : '' ?>">All Orders</a>
      <a href="orders.php?<?= http_build_query(array_merge($_GET, ['typ' => 'red'])) ?>" 
         class="btn btn-sm <?= $typ === 'red' ? '' : 'o' ?>" style="<?= $typ === 'red' ? 'background:#B42318' : '' ?>">🛒 Red Only</a>
      <a href="orders.php?<?= http_build_query(array_merge($_GET, ['typ' => 'blue'])) ?>" 
         class="btn btn-sm <?= $typ === 'blue' ? '' : 'o' ?>" style="<?= $typ === 'blue' ? 'background:#1D4ED8' : '' ?>">📦 Blue Only</a>
    </div>

    <!-- Section Filter -->
    <div style="min-width:180px">
      <select name="sec" onchange="this.form.submit()" style="width:100%;padding:8px 12px;border:1px solid var(--line);border-radius:8px">
        <option value="">All Port Sections</option>
        <?php foreach ($sections as $s): ?>
          <option value="<?= e($s) ?>" <?= $sec === $s ? 'selected' : '' ?>>
            <?= e($s) ?> Section
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <?php if ($sec !== '' || $typ !== ''): ?>
      <a href="orders.php" class="btn btn-sm o" style="color:var(--mut)">Reset Filters</a>
    <?php endif; ?>
  </form>
</div>

<!-- ── ORDERS TABLE ── -->
<div class="box">
  <div class="box-head">
    <span>📋 Requisition &amp; Issue Orders List (<?= count($orders) ?> records)</span>
    <span class="pill" style="background:#0284C7;font-size:10.5px">READ ONLY</span>
  </div>

  <div style="overflow-x:auto">
    <table>
      <thead>
        <tr>
          <th>Order Date</th>
          <th>Type</th>
          <th>Product Code</th>
          <th>Product Name</th>
          <th>Category</th>
          <th>Requesting Section</th>
          <th class="r">Quantity</th>
          <th>Status</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($orders)): ?>
          <tr>
            <td colspan="8" style="text-align:center;padding:32px;color:var(--mut)">
              No orders found matching your filter criteria.
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($orders as $o): ?>
            <?php $isRed = ($o['type'] === 'red'); ?>
            <tr>
              <td style="color:var(--mut);font-size:13px"><?= e($o['order_date']) ?></td>
              <td>
                <span class="pill" style="background:<?= $isRed ? '#B42318' : '#1D4ED8' ?>">
                  <?= $isRed ? '🛒 Red Order' : '📦 Blue Order' ?>
                </span>
              </td>
              <td><span class="code"><?= e($o['item_code']) ?></span></td>
              <td>
                <a href="item.php?id=<?= (int)$o['item_id'] ?>" style="font-weight:600">
                  <?= e($o['item_name']) ?>
                </a>
              </td>
              <td><small style="color:var(--mut)"><?= e($o['cat_name']) ?></small></td>
              <td><span class="pill" style="background:#374151"><?= e($o['section_name']) ?></span></td>
              <td class="r" style="font-weight:700;font-size:14px"><?= (int)$o['qty'] ?> <?= e($o['unit']) ?></td>
              <td>
                <span class="tag <?= $isRed ? 'low' : 'ok' ?>">
                  <?= e($o['status']) ?>
                </span>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php user_bottom(); ?>
