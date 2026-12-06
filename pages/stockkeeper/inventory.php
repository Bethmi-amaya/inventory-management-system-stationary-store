<?php
require_once __DIR__ . '/layout.php';

$err = '';
$msg = '';

$userRole = $_SESSION['role'] ?? 'user';
$isAdmin  = ($userRole === 'admin');
$isSK     = ($userRole === 'stock_keeper');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    // Only stock_keeper or admin can add new items
    if (!$isSK && !$isAdmin) {
        $err = 'You do not have permission to perform this action.';
    } else
    try {
        $name    = trim($_POST['name'] ?? '');
        $catId   = (int)($_POST['cat_id'] ?? 0);
        $rate    = (float)($_POST['rate'] ?? 0);
        $qty     = (float)($_POST['qty'] ?? 0);
        $reorder = max(0, (int)($_POST['reorder_level'] ?? 0));
        $unit    = trim($_POST['unit'] ?? 'pcs') ?: 'pcs';
        $refNo   = trim($_POST['ref_no'] ?? '') ?: 'OPENING';

        if ($name === '') throw new Exception('Item Name is required.');
        if ($catId <= 0)  throw new Exception('Please select a category.');
        if ($qty < 0)     throw new Exception('Quantity cannot be negative.');

        // Load the selected category to get its code prefix
        $selCat = q("SELECT id, code FROM categories WHERE id = ?", [$catId])->fetch();
        if (!$selCat) throw new Exception('Selected category not found.');

        global $pdo;
        if ($pdo === null) $pdo = db();
        $pdo->beginTransaction();

        // Auto-generate Item ID: CAT_CODE-NNN (next sequential number for that category)
        $lastCode = q(
            "SELECT code FROM items WHERE category_id = ? ORDER BY id DESC LIMIT 1",
            [$catId]
        )->fetchColumn();
        $nextNum = 1;
        if ($lastCode && preg_match('/-(\d+)$/', $lastCode, $m)) {
            $nextNum = (int)$m[1] + 1;
        } else {
            // Count all items in this category and add 1
            $cnt = (int)q("SELECT COUNT(*) FROM items WHERE category_id = ?", [$catId])->fetchColumn();
            $nextNum = $cnt + 1;
        }
        $code = strtoupper($selCat['code']) . '-' . str_pad($nextNum, 3, '0', STR_PAD_LEFT);

        // Ensure uniqueness (handle edge cases where code already exists)
        while (q("SELECT id FROM items WHERE code = ?", [$code])->fetch()) {
            $nextNum++;
            $code = strtoupper($selCat['code']) . '-' . str_pad($nextNum, 3, '0', STR_PAD_LEFT);
        }

        $stmt = $pdo->prepare("INSERT INTO items (code, name, category_id, unit, rack_no, rate, reorder_level) VALUES (?, ?, ?, ?, '', ?, ?)");
        $stmt->execute([$code, $name, $catId, $unit, $rate, $reorder]);
        $id = (int)$pdo->lastInsertId();

        if ($qty > 0) {
            $stmtIn = $pdo->prepare("INSERT INTO stock_entries (entry_date, reference, item_id, entry_type, source, quantity) VALUES (?, ?, ?, 'IN', 'Opening Balance', ?)");
            $stmtIn->execute([date('Y-m-d'), $refNo, $id, $qty]);
        }

        $pdo->commit();
        go("item.php?id=$id");
    } catch (Exception $x) {
        if (isset($pdo) && $pdo && $pdo->inTransaction()) $pdo->rollBack();
        $err = fail($x);
    }
}

$cat = trim($_GET['cat'] ?? '');
$stt = trim($_GET['st'] ?? '');

$w = [];
$p = [];

if ($cat !== '') {
    $w[] = "category = ?";
    $p[] = $cat;
}
if ($stt === 'low') $w[] = "balance > 0 AND balance <= reorder_level";
if ($stt === 'out') $w[] = "balance <= 0";
if ($stt === 'ok') $w[] = "balance > reorder_level";

$sql = "SELECT * FROM item_balances" . ($w ? " WHERE " . implode(' AND ', $w) : "") . " ORDER BY code ASC";
$rows = q($sql, $p)->fetchAll();
$fifoValues = fifo_stock_values();

$cats = q("SELECT c.id, c.name, c.code, c.unit, c.default_reorder, (SELECT COUNT(*) FROM items WHERE category_id = c.id) AS cnt 
           FROM categories c ORDER BY c.name ASC")->fetchAll();

$title = $cat ? "Category: " . $cat : "Inventory Items";

$currentCat = $cat !== '' ? q("SELECT * FROM categories WHERE name = ?", [$cat])->fetch() : null;
$extraHeader = '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">';
if ($isSK) {
    $extraHeader .= '<a class="btn g" href="#addForm" onclick="document.getElementById(\'addForm\').open=true;">+ Add Item</a>';
}
$extraHeader .= '</div>';

top($title, 'inventory.php', $extraHeader);

if ($err) echo '<div class="err">' . e($err) . '</div>';
if ($msg) echo '<div class="success">' . e($msg) . '</div>';
?>

<!-- Filter Bar (No search bar) -->
<div class="box pad" style="margin-bottom:14px">
  <form class="row" method="get">
    <label style="min-width:200px">
      Filter by Category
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
        <option value="ok" <?= $stt === 'ok' ? 'selected' : '' ?>>In Stock</option>
        <option value="low" <?= $stt === 'low' ? 'selected' : '' ?>>Low Stock</option>
        <option value="out" <?= $stt === 'out' ? 'selected' : '' ?>>Out of Stock</option>
      </select>
    </label>
    <?php if ($cat !== '' || $stt !== ''): ?>
      <div style="align-self:flex-end">
        <a class="btn o" href="inventory.php">Reset Filters</a>
      </div>
    <?php endif; ?>
  </form>
</div>

<?php if ($isSK): ?>
<!-- Add New Item — Stock Keeper only -->
<details class="box" id="addForm" style="margin-bottom:14px">
  <summary class="pad" style="cursor:pointer;font-weight:700;font-size:16px;background:#FAFBFC;border-bottom:1px solid #E8EBEF">
    + Add New Item
  </summary>
  <form method="post" class="pad">
    <div class="row" style="gap:16px;align-items:flex-end;flex-wrap:wrap">

      <label style="flex:1;min-width:180px">
        Category *
        <select name="cat_id" id="catSelect" required onchange="previewCode(this)">
          <option value="">— select category —</option>
          <?php foreach ($cats as $c): ?>
            <option value="<?= (int)$c['id'] ?>"
                    data-code="<?= e($c['code']) ?>"
                    data-cnt="<?= (int)$c['cnt'] ?>">
              <?= e($c['name']) ?> (<?= e($c['code']) ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </label>

      <label style="width:140px">
        Item ID <span style="color:var(--mut);font-size:11px">(auto)</span>
        <input id="codePreview" readonly tabindex="-1"
               value="—"
               style="background:#F4F5F7;color:var(--mut);font-family:ui-monospace,monospace;
                      font-weight:700;letter-spacing:.05em;cursor:default">
      </label>

      <label style="flex:2;min-width:200px">
        Item Name *
        <input name="name" required placeholder="e.g. Canvas Gloves, A4 Paper Ream">
      </label>

      <label style="width:150px">
        Default Unit *
        <select name="unit" required>
          <?php foreach (['pcs','kg','g','L','ml','m','box','roll','set','pair','sheet','tin','bottle'] as $u): ?>
            <option value="<?= e($u) ?>"><?= e($u) ?></option>
          <?php endforeach; ?>
        </select>
      </label>

      <label style="width:140px">
        Reorder Level
        <input name="reorder_level" type="number" min="0" value="0" placeholder="0">
      </label>

      <div style="padding-bottom:1px">
        <button class="btn g" style="font-size:15px;padding:0 24px">Save Item</button>
      </div>

    </div>
  </form>
</details>

<script>
// Build a lookup: cat_id -> { code, cnt }
const catMeta = {};
document.querySelectorAll('#catSelect option[data-code]').forEach(o => {
  catMeta[o.value] = { code: o.dataset.code, cnt: parseInt(o.dataset.cnt || 0) };
});

function previewCode(sel) {
  const preview = document.getElementById('codePreview');
  const m = catMeta[sel.value];
  if (!m) { preview.value = '—'; return; }
  const next = m.cnt + 1;
  preview.value = m.code.toUpperCase() + '-' + String(next).padStart(3, '0');
}

function calcTotal() {
  const qty  = parseFloat(document.getElementById('fQty').value)  || 0;
  const rate = parseFloat(document.getElementById('fRate').value) || 0;
  document.getElementById('fTotal').value = (qty * rate).toFixed(2);
}
</script>
<?php endif; ?>

<div class="box">
  <h2>Goods & Items (<?= count($rows) ?>)</h2>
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
        <th class="r">Total Balance (Rs.)</th>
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
            <a class="btn s o" href="item.php?id=<?= $r['id'] ?>">View Ledger &rarr;</a>
            <?php if ($isAdmin): ?>
              <a class="btn s" href="item.php?id=<?= $r['id'] ?>">Edit</a>
              <form method="post" action="item.php?id=<?= (int)$r['id'] ?>" style="display:inline" onsubmit="return confirm('Delete this product and all its stock history? This cannot be undone!')">
                <input type="hidden" name="a" value="delitem">
                <button class="btn s d" type="submit">Delete</button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($rows)): ?>
        <tr><td colspan="11" style="text-align:center;padding:24px;color:var(--mut)">No items found in this selection.</td></tr>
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

<?php
bottom();
