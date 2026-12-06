<?php
require_once __DIR__ . '/layout.php';

/* ── Filters ── */
$q   = trim($_GET['q']   ?? '');
$cat = trim($_GET['cat'] ?? '');
$stt = trim($_GET['stt'] ?? '');

$w = [];
$p = [];

if ($q !== '') {
    $w[] = "(i.code LIKE ? OR i.name LIKE ? OR i.rack_no LIKE ?)";
    $like = "%$q%";
    $p[] = $like; $p[] = $like; $p[] = $like;
}
if ($cat !== '') {
    $w[] = "c.name = ?";
    $p[] = $cat;
}
if ($stt === 'out') {
    $w[] = "b.balance <= 0";
} elseif ($stt === 'low') {
    $w[] = "b.balance > 0 AND b.balance <= i.reorder_level";
} elseif ($stt === 'ok') {
    $w[] = "b.balance > i.reorder_level";
}

$whereSql = $w ? "WHERE " . implode(' AND ', $w) : "";

$sql = "SELECT i.*, c.name AS category_name, c.color AS category_color,
               COALESCE(b.balance, 0) AS balance
        FROM items i
        JOIN categories c ON c.id = i.category_id
        LEFT JOIN item_balances b ON b.id = i.id
        $whereSql
        ORDER BY c.name ASC, i.name ASC";

$items = q($sql, $p)->fetchAll();

// Categories for filter dropdown
$categories = q("SELECT name FROM categories ORDER BY name ASC")->fetchAll();

user_top('Full Inventory Catalog', 'inventory.php');
?>

<div class="box pad" style="margin-bottom:14px">
  <form method="get" style="display:flex;gap:12px;flex-wrap:wrap;align-items:center">
    <!-- Search keyword -->
    <div style="flex:1;min-width:200px">
      <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search product code, name, or rack..." 
             style="width:100%;padding:8px 12px;border:1px solid var(--line);border-radius:8px">
    </div>

    <!-- Category Filter -->
    <div style="min-width:180px">
      <select name="cat" onchange="this.form.submit()" style="width:100%;padding:8px 12px;border:1px solid var(--line);border-radius:8px">
        <option value="">All Categories</option>
        <?php foreach ($categories as $c): ?>
          <option value="<?= e($c['name']) ?>" <?= $cat === $c['name'] ? 'selected' : '' ?>>
            <?= e($c['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <!-- Status Filter -->
    <div style="display:flex;gap:4px">
      <a href="inventory.php?<?= http_build_query(array_merge($_GET, ['stt' => ''])) ?>" 
         class="btn btn-sm <?= $stt === '' ? '' : 'o' ?>" style="<?= $stt === '' ? 'background:#1E293B' : '' ?>">All</a>
      <a href="inventory.php?<?= http_build_query(array_merge($_GET, ['stt' => 'ok'])) ?>" 
         class="btn btn-sm <?= $stt === 'ok' ? '' : 'o' ?>" style="<?= $stt === 'ok' ? 'background:#0F766E' : '' ?>">In Stock</a>
      <a href="inventory.php?<?= http_build_query(array_merge($_GET, ['stt' => 'low'])) ?>" 
         class="btn btn-sm <?= $stt === 'low' ? '' : 'o' ?>" style="<?= $stt === 'low' ? 'background:#B45309' : '' ?>">Low Stock</a>
      <a href="inventory.php?<?= http_build_query(array_merge($_GET, ['stt' => 'out'])) ?>" 
         class="btn btn-sm <?= $stt === 'out' ? '' : 'o' ?>" style="<?= $stt === 'out' ? 'background:#B42318' : '' ?>">Out of Stock</a>
    </div>

    <?php if ($q !== '' || $cat !== '' || $stt !== ''): ?>
      <a href="inventory.php" class="btn btn-sm o" style="color:var(--mut)">Reset Filters</a>
    <?php endif; ?>
  </form>
</div>

<div class="box">
  <div class="box-head">
    <span>📦 Inventory Items (<?= count($items) ?> items found)</span>
    <span style="font-size:12px;color:var(--mut)">Read-only inventory ledger view</span>
  </div>

  <div style="overflow-x:auto">
    <table>
      <thead>
        <tr>
          <th>Code</th>
          <th>Item Name</th>
          <th>Category</th>
          <th>Unit</th>
          <th>Rack No</th>
          <th class="r">Price (Rs.)</th>
          <th class="r">Min Level</th>
          <th class="r">Stock Balance</th>
          <th>Status</th>
          <th class="r">Details</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($items)): ?>
          <tr>
            <td colspan="10" style="text-align:center;padding:32px;color:var(--mut)">
              No inventory items matched your filter criteria.
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($items as $it): ?>
            <tr>
              <td><span class="code"><?= e($it['code']) ?></span></td>
              <td><b><?= e($it['name']) ?></b></td>
              <td>
                <span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:<?= e($it['category_color'] ?: '#0F766E') ?>;margin-right:4px"></span>
                <?= e($it['category_name']) ?>
              </td>
              <td><small style="color:var(--mut)"><?= e($it['unit']) ?></small></td>
              <td><?= e($it['rack_no'] ?: '—') ?></td>
              <td class="r"><?= number_format((float)$it['rate'], 2) ?></td>
              <td class="r" style="color:var(--mut)"><?= qty($it['reorder_level']) ?></td>
              <td class="r" style="font-weight:700;font-size:14.5px">
                <?= qty($it['balance']) ?>
              </td>
              <td><?= st($it['balance'], $it['reorder_level']) ?></td>
              <td class="r">
                <a href="item.php?id=<?= (int)$it['id'] ?>" class="btn btn-sm o">
                  View Card &rarr;
                </a>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php user_bottom(); ?>
