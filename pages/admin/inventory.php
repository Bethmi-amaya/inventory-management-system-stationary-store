<?php
require_once __DIR__ . '/layout.php';

$err = '';
$msg = '';

// ── POST: Delete item ─────────────────────────────────────────────────────────
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $a = $_POST['a'] ?? '';
    try {
        global $pdo;
        if ($pdo === null) $pdo = db();

        if ($a === 'delitem') {
            $delId = (int)($_POST['item_id'] ?? 0);
            if ($delId > 0) {
                $pdo->beginTransaction();
                $pdo->prepare("DELETE FROM stock_entries WHERE item_id = ?")->execute([$delId]);
                $pdo->prepare("DELETE FROM items WHERE id = ?")->execute([$delId]);
                $pdo->commit();
                $msg = 'Item and all its stock history have been deleted.';
            }
        } elseif ($a === 'edititem') {
            $eid   = (int)($_POST['item_id'] ?? 0);
            $name  = trim($_POST['name'] ?? '');
            $code  = strtoupper(trim($_POST['code'] ?? ''));
            $unit  = trim($_POST['unit'] ?? 'pcs') ?: 'pcs';
            $rack  = trim($_POST['rack'] ?? '');
            $rate  = (float)($_POST['rate'] ?? 0);
            $reord = (float)($_POST['min']  ?? 0);

            if ($name === '' || $code === '') throw new Exception('Product ID and Name are required.');

            $pdo->prepare("UPDATE items SET code=?, name=?, unit=?, rack_no=?, rate=?, reorder_level=? WHERE id=?")
                ->execute([$code, $name, $unit, $rack, $rate, $reord, $eid]);
            $msg = 'Item updated successfully.';
        }
    } catch (Exception $x) {
        if (isset($pdo) && $pdo && $pdo->inTransaction()) $pdo->rollBack();
        $err = $x->getMessage();
    }
}

// ── Block adding new item for admin ───────────────────────────────────────────
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['a'] ?? '') === 'additem') {
    $err = 'Admins cannot add new items. Only editing and deleting existing items is permitted.';
}

// ── Filters ───────────────────────────────────────────────────────────────────
$cat = trim($_GET['cat'] ?? '');
$stt = trim($_GET['st']  ?? '');

$w = []; $p = [];
if ($cat !== '') { $w[] = "category = ?"; $p[] = $cat; }
if ($stt === 'low') $w[] = "balance > 0 AND balance <= reorder_level";
if ($stt === 'out') $w[] = "balance <= 0";
if ($stt === 'ok')  $w[] = "balance > reorder_level";

$sql  = "SELECT * FROM item_balances" . ($w ? " WHERE " . implode(' AND ', $w) : "") . " ORDER BY code ASC";
$rows = q($sql, $p)->fetchAll();
$fifoValues = fifo_stock_values();

$cats = q("SELECT c.id, c.name, c.code, c.unit, c.default_reorder,
           (SELECT COUNT(*) FROM items WHERE category_id = c.id) AS cnt
           FROM categories c ORDER BY c.name ASC")->fetchAll();

// Edit modal pre-fill
$editItem = null;
if (isset($_GET['edititem'])) {
    $editItem = q("SELECT i.*, c.name AS cat FROM items i JOIN categories c ON c.id = i.category_id WHERE i.id = ?", [(int)$_GET['edititem']])->fetch();
}

admin_top('Inventory Management', 'inventory.php');

if ($err) echo '<div class="alert err">' . e($err) . '</div>';
if ($msg) echo '<div class="alert ok">' . e($msg) . '</div>';
?>

<!-- Filter Bar -->
<div class="box noprint" style="margin-bottom:14px">
  <div class="box-head">Filters</div>
  <div style="padding:14px 18px">
    <form class="row" method="get" style="gap:12px;align-items:flex-end;flex-wrap:wrap">
      <label style="min-width:200px">
        Category
        <select name="cat" onchange="this.form.submit()">
          <option value="">All Categories</option>
          <?php foreach ($cats as $c): ?>
            <option value="<?= e($c['name']) ?>" <?= $cat === $c['name'] ? 'selected' : '' ?>><?= e($c['name']) ?> (<?= e($c['code']) ?>)</option>
          <?php endforeach; ?>
        </select>
      </label>
      <label style="width:160px">
        Stock Status
        <select name="st" onchange="this.form.submit()">
          <option value="">All Statuses</option>
          <option value="ok"  <?= $stt==='ok'  ? 'selected' : '' ?>>In Stock</option>
          <option value="low" <?= $stt==='low' ? 'selected' : '' ?>>Low Stock</option>
          <option value="out" <?= $stt==='out' ? 'selected' : '' ?>>Out of Stock</option>
        </select>
      </label>
      <?php if ($cat !== '' || $stt !== ''): ?>
        <div style="align-self:flex-end">
          <a class="btn" style="background:#6B7280" href="inventory.php">Reset Filters</a>
        </div>
      <?php endif; ?>
    </form>
  </div>
</div>

<!-- Add New Item disabled for Admin -->

<script>
const catMeta = {};
document.querySelectorAll('#catSelect option[data-code]').forEach(o => {
  catMeta[o.value] = { code: o.dataset.code, cnt: parseInt(o.dataset.cnt || 0) };
});
function previewCode(sel) {
  const preview = document.getElementById('codePreview');
  const m = catMeta[sel.value];
  if (!m) { preview.value = '—'; return; }
  preview.value = m.code.toUpperCase() + '-' + String(m.cnt + 1).padStart(3, '0');
}
function calcTotal() {
  const qty  = parseFloat(document.getElementById('fQty').value)  || 0;
  const rate = parseFloat(document.getElementById('fRate').value) || 0;
  document.getElementById('fTotal').value = (qty * rate).toFixed(2);
}
</script>

<!-- Inventory Table -->
<div class="box">
  <div class="box-head">
    <span>Goods &amp; Items (<?= count($rows) ?>)</span>
  </div>
  <div style="overflow-x:auto">
    <table>
      <thead>
        <tr>
          <th>Product ID</th>
          <th>Product Name</th>
          <th>Category</th>
          <th>Rack</th>
          <th class="r">Received</th>
          <th class="r">Issued</th>
          <th class="r">Stock Balance</th>
          <th class="r">Rate (Rs.)</th>
          <th class="r">Total Value (Rs.)</th>
          <th>Status</th>
          <th class="r">Action</th>
        </tr>
      </thead>
      <tbody>
        <?php
        $grandTotal = 0.0;
        foreach ($rows as $r):
            $iid = (int)$r['id'];
            if (!empty($fifoValues[$iid]) && $fifoValues[$iid]['qty'] > 0) {
                $effRate  = $fifoValues[$iid]['rate'];
                $totalVal = $fifoValues[$iid]['val'];
            } else {
                $effRate  = (float)$r['rate'];
                $totalVal = (float)$r['balance'] * $effRate;
            }
            $grandTotal += $totalVal;
        ?>
          <tr>
            <td><span class="code"><?= e($r['code']) ?></span></td>
            <td>
              <a href="item.php?id=<?= $r['id'] ?>" style="color:var(--blue);font-weight:700;text-decoration:none">
                <?= e($r['name']) ?>
              </a>
            </td>
            <td><?= e($r['category']) ?></td>
            <td><?= e($r['rack_no'] ?: '-') ?></td>
            <td class="r"><?= qty($r['total_received']) ?></td>
            <td class="r"><?= qty($r['total_issued']) ?></td>
            <td class="r"><b><?= qty($r['balance']) ?></b> <small><?= e($r['unit']) ?></small></td>
            <td class="r"><?= n($effRate) ?></td>
            <td class="r"><b><?= n($totalVal) ?></b></td>
            <td><?= st($r['balance'], $r['reorder_level']) ?></td>
            <td class="r" style="white-space:nowrap">
              <a class="btn btn-sm" style="background:#1D4ED8" href="item.php?id=<?= $r['id'] ?>">View / Edit →</a>
              <form method="post" style="display:inline"
                    onsubmit="return confirm('Delete <?= e(addslashes($r['name'])) ?> and all its stock history? This cannot be undone!')">
                <input type="hidden" name="a"       value="delitem">
                <input type="hidden" name="item_id" value="<?= (int)$r['id'] ?>">
                <button class="btn btn-sm" style="background:var(--red)">Delete</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (empty($rows)): ?>
          <tr><td colspan="11" style="text-align:center;padding:28px;color:var(--mut)">No items found in this selection.</td></tr>
        <?php else: ?>
          <tr style="background:#F0FDF4;border-top:2px solid #0F766E">
            <td colspan="8" style="font-weight:700;color:#065F46;padding:12px 16px">Grand Total Stock Value</td>
            <td class="r" style="font-weight:700;font-size:15px;color:#065F46"><?= n($grandTotal) ?></td>
            <td colspan="2"></td>
          </tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php admin_bottom(); ?>
