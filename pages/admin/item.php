<?php
require_once __DIR__ . '/layout.php';

$id = (int)($_GET['id'] ?? 0);
$it = q("SELECT i.*, c.name AS cat, c.code AS cat_code 
         FROM items i 
         JOIN categories c ON c.id = i.category_id 
         WHERE i.id = ?", [$id])->fetch();

if (!$it) {
    go('inventory.php');
}

$err = '';
$msg = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $a = $_POST['a'] ?? '';

    global $pdo;
    if ($pdo === null) $pdo = db();

    try {
        $pdo->beginTransaction();

        if ($a === 'entry') {
            $eid  = (int)($_POST['eid'] ?? 0);
            $qn   = (float)($_POST['qty'] ?? 0);
            $date = !empty($_POST['date']) ? $_POST['date'] : date('Y-m-d');
            $ref  = trim($_POST['ref'] ?? '');
            $type = ($_POST['type'] ?? '') === 'OUT' ? 'OUT' : 'IN';
            $src  = trim($_POST['src'] ?? '');

            if ($qn <= 0)  throw new Exception('Quantity must be greater than zero.');
            if ($ref === '') throw new Exception('Reference is required.');
            if ($src === '') throw new Exception('Source or Section is required.');

            if ($eid > 0) {
                $stmt = $pdo->prepare("UPDATE stock_entries SET entry_date = ?, reference = ?, entry_type = ?, source = ?, quantity = ? WHERE id = ? AND item_id = ?");
                $stmt->execute([$date, $ref, $type, $src, $qn, $eid, $id]);
            } else {
                throw new Exception('Admins cannot add new stock movements. Only editing and deleting existing entries is permitted.');
            }

            if (bal($id) < 0) {
                throw new Exception('Stock balance cannot be negative. Please verify quantity.');
            }
            $msg = $eid ? 'Entry updated successfully.' : 'Stock movement recorded successfully.';

        } elseif ($a === 'delentry') {
            $eid = (int)($_POST['eid'] ?? 0);
            $stmt = $pdo->prepare("DELETE FROM stock_entries WHERE id = ? AND item_id = ?");
            $stmt->execute([$eid, $id]);
            if (bal($id) < 0) {
                throw new Exception('Cannot delete this entry because stock balance would become negative.');
            }
            $msg = 'Entry deleted.';

        } elseif ($a === 'edit') {
            $name = trim($_POST['name'] ?? '');
            $code = strtoupper(trim($_POST['code'] ?? ''));
            $unit = trim($_POST['unit'] ?? 'pcs') ?: 'pcs';
            $rack = trim($_POST['rack'] ?? '');
            $rate = (float)($_POST['rate'] ?? 0);
            $min  = (float)($_POST['min']  ?? 10);

            if ($name === '' || $code === '') throw new Exception('Product ID and Name cannot be empty.');

            // Check duplicate code
            $dup = q("SELECT id FROM items WHERE code = ? AND id != ?", [$code, $id])->fetch();
            if ($dup) throw new Exception("Product code '$code' is already in use by another item.");

            $stmt = $pdo->prepare("UPDATE items SET code = ?, name = ?, unit = ?, rack_no = ?, rate = ?, reorder_level = ? WHERE id = ?");
            $stmt->execute([$code, $name, $unit, $rack, $rate, $min, $id]);
            $msg = 'Product details updated successfully.';

        } elseif ($a === 'delitem') {
            $stmt = $pdo->prepare("DELETE FROM stock_entries WHERE item_id = ?");
            $stmt->execute([$id]);
            $stmt2 = $pdo->prepare("DELETE FROM orders WHERE item_id = ?");
            $stmt2->execute([$id]);
            $stmt3 = $pdo->prepare("DELETE FROM items WHERE id = ?");
            $stmt3->execute([$id]);
            $pdo->commit();
            go('inventory.php');
        }

        $pdo->commit();
        $it = q("SELECT i.*, c.name AS cat, c.code AS cat_code FROM items i JOIN categories c ON c.id = i.category_id WHERE i.id = ?", [$id])->fetch();
    } catch (Exception $x) {
        if ($pdo && $pdo->inTransaction()) $pdo->rollBack();
        $err = $x->getMessage();
    }
}

$editEntry = isset($_GET['edit']) ? q("SELECT * FROM stock_entries WHERE id = ? AND item_id = ?", [(int)$_GET['edit'], $id])->fetch() : null;
$entries = q("SELECT * FROM stock_entries WHERE item_id = ? ORDER BY entry_date ASC, id ASC", [$id])->fetchAll();

$totalIn = 0;
$totalOut = 0;
foreach ($entries as $x) {
    if ($x['entry_type'] === 'IN') {
        $totalIn += (float)$x['quantity'];
    } else {
        $totalOut += (float)$x['quantity'];
    }
}
$currentBalance = $totalIn - $totalOut;
$totalStockValue = $currentBalance * (float)$it['rate'];

$extraHdr = '<div style="display:flex;gap:8px">
  <a class="btn" style="background:#6B7280" href="inventory.php">&larr; Back to Inventory</a>
</div>';

admin_top($it['name'], 'inventory.php', $extraHdr);
?>

<?php if ($err): ?><div class="alert err">&#10005; <?= e($err) ?></div><?php endif; ?>
<?php if ($msg): ?><div class="alert ok">&#10003; <?= e($msg) ?></div><?php endif; ?>

<!-- ── ITEM SUMMARY HEADER ── -->
<div style="margin-top:-6px;display:flex;align-items:center;gap:12px;flex-wrap:wrap">
  <span class="code" style="font-size:16px;padding:4px 12px"><?= e($it['code']) ?></span>
  <span style="color:var(--mut)">Category:</span>
  <a href="inventory.php?cat=<?= urlencode($it['cat']) ?>" style="color:var(--blue);font-weight:700"><b><?= e($it['cat']) ?></b></a>
  <span style="color:var(--mut)">&middot; Unit: <b><?= e($it['unit']) ?></b></span>
  <span style="color:var(--mut)">&middot; Rack: <b><?= e($it['rack_no'] ?: '—') ?></b></span>
  <span style="color:var(--mut)">&middot; Rate: <b>Rs. <?= n($it['rate']) ?></b></span>
  <span style="color:var(--mut)">&middot; Status: <?= st($currentBalance, $it['reorder_level']) ?></span>
</div>

<!-- ── STATS CARDS ── -->
<div class="stats" style="margin-top:14px;margin-bottom:18px">
  <div class="stat" style="--c:#17202A">
    <small>Current Balance</small>
    <div class="num"><?= qty($currentBalance) ?> <span style="font-size:16px;font-weight:400;color:var(--mut)"><?= e($it['unit']) ?></span></div>
  </div>
  <div class="stat" style="--c:#0F766E">
    <small>Total Received (IN)</small>
    <div class="num"><?= qty($totalIn) ?></div>
  </div>
  <div class="stat" style="--c:#1D4ED8">
    <small>Total Issued (OUT)</small>
    <div class="num"><?= qty($totalOut) ?></div>
  </div>
  <div class="stat" style="--c:#B45309">
    <small>Total Stock Value</small>
    <div class="num" style="font-size:22px">Rs. <?= n($totalStockValue) ?></div>
  </div>
</div>

<?php if ($editEntry): ?>
<!-- ── EDIT STOCK MOVEMENT ── -->
<div class="box pad" style="margin-bottom:18px">
  <div class="box-head" style="margin:-18px -18px 16px -18px;border-radius:12px 12px 0 0">
    <span><?= $editEntry ? '✏️ Edit Stock Entry' : '+ Record Stock Movement (IN / OUT)' ?></span>
    <?php if ($editEntry): ?>
      <a href="item.php?id=<?= $id ?>" class="btn btn-sm" style="background:#6B7280">Cancel Edit</a>
    <?php endif; ?>
  </div>

  <form method="post" id="entryForm">
    <input type="hidden" name="a" value="entry">
    <input type="hidden" name="eid" value="<?= (int)($editEntry['id'] ?? 0) ?>">
    
    <div style="display:flex;gap:14px;flex-wrap:wrap;align-items:flex-end">
      <label style="width:140px">
        Type *
        <select name="type">
          <option value="IN"  <?= ($editEntry['entry_type'] ?? '') === 'IN'  ? 'selected' : '' ?>>Received (IN)</option>
          <option value="OUT" <?= ($editEntry['entry_type'] ?? '') === 'OUT' ? 'selected' : '' ?>>Issued (OUT)</option>
        </select>
      </label>

      <label style="width:160px">
        Date *
        <input name="date" type="date" required value="<?= e($editEntry['entry_date'] ?? date('Y-m-d')) ?>">
      </label>

      <label style="flex:1;min-width:180px">
        Reference (GRN / Bill / Req #) *
        <input name="ref" required placeholder="e.g. GRN-0412, REQ-889" value="<?= e($editEntry['reference'] ?? '') ?>">
      </label>

      <?php
        $srcVal = $editEntry['source'] ?? '';
        $isShop = str_starts_with($srcVal, 'Shop');
        $sources = ['Colombo Port', 'Shop', 'Engineering', 'Finance', 'Operations', 'Admin', 'Navigation', 'Other'];
      ?>
      <label style="width:200px">
        Source / Section *
        <select id="srcSelect" onchange="toggleSupplier(this)">
          <?php foreach ($sources as $s): ?>
            <option value="<?= e($s) ?>" <?= ($isShop && $s === 'Shop') || (!$isShop && $srcVal === $s) ? 'selected' : '' ?>>
              <?= e($s) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>

      <label id="supplierLabel" style="flex:1;min-width:180px;<?= $isShop ? '' : 'display:none' ?>">
        Supplier Name
        <input id="supplierInput" name="supplier_name" placeholder="e.g. Galle Hardware"
               <?= $isShop ? '' : 'disabled' ?>
               value="<?= $isShop ? e(trim(str_replace('Shop —', '', $srcVal))) : '' ?>">
      </label>

      <input type="hidden" name="src" id="srcHidden" value="<?= e($srcVal ?: 'Colombo Port') ?>">

      <label style="width:140px">
        Quantity *
        <input name="qty" type="number" step="any" min="0.01" required value="<?= e($editEntry ? qty($editEntry['quantity']) : '') ?>">
      </label>

      <div style="padding-bottom:1px">
        <button class="btn" style="background:#0F766E">
          <?= $editEntry ? '💾 Update Entry' : '+ Save Entry' ?>
        </button>
      </div>
    </div>
  </form>
</div>

<script>
function toggleSupplier(sel) {
  const isShop = sel.value === 'Shop';
  const lbl = document.getElementById('supplierLabel');
  const inp = document.getElementById('supplierInput');
  lbl.style.display = isShop ? '' : 'none';
  inp.disabled = !isShop;
  if (!isShop) inp.value = '';
  buildSrc();
}

function buildSrc() {
  const sel = document.getElementById('srcSelect');
  const inp = document.getElementById('supplierInput');
  const hidden = document.getElementById('srcHidden');
  if (sel.value === 'Shop') {
    const name = inp.value.trim();
    hidden.value = name ? 'Shop — ' + name : 'Shop';
  } else {
    hidden.value = sel.value;
  }
}

document.getElementById('supplierInput').addEventListener('input', buildSrc);
document.getElementById('entryForm').addEventListener('submit', function() {
  buildSrc();
  document.getElementById('supplierInput').removeAttribute('name');
});
buildSrc();
</script>
<?php endif; ?>

<!-- ── STOCK IN / OUT HISTORY TABLE ── -->
<div class="box" style="margin-bottom:18px">
  <div class="box-head">
    <span>Stock In / Out History</span>
    <small style="color:var(--mut);font-size:12.5px"><?= count($entries) ?> movements recorded</small>
  </div>
  <div style="overflow-x:auto">
    <table>
      <thead>
        <tr>
          <th>Date</th>
          <th>Reference</th>
          <th>Movement Type</th>
          <th>Source / Section</th>
          <th class="r">Received (IN)</th>
          <th class="r">Issued (OUT)</th>
          <th class="r">Running Balance</th>
          <th class="r">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php
        $runningBal = 0;
        foreach ($entries as $x):
            $isRecv = ($x['entry_type'] === 'IN');
            $runningBal += $isRecv ? (float)$x['quantity'] : -(float)$x['quantity'];
        ?>
          <tr>
            <td><?= e($x['entry_date']) ?></td>
            <td><b><?= e($x['reference']) ?></b></td>
            <td>
              <span class="pill" style="background:<?= $isRecv ? '#0F766E' : '#1D4ED8' ?>">
                <?= $isRecv ? 'IN' : 'OUT' ?>
              </span>
            </td>
            <td><span style="color:var(--mut)"><?= e($x['source']) ?></span></td>
            <td class="r" style="color:#0F766E;font-weight:700"><?= $isRecv ? qty($x['quantity']) : '—' ?></td>
            <td class="r" style="color:#1D4ED8;font-weight:700"><?= !$isRecv ? qty($x['quantity']) : '—' ?></td>
            <td class="r"><b><?= qty($runningBal) ?></b></td>
            <td class="r" style="white-space:nowrap">
              <a class="btn btn-sm" style="background:#0F766E" href="item.php?id=<?= $id ?>&edit=<?= $x['id'] ?>">✏️ Edit</a>
              <form method="post" style="display:inline" onsubmit="return confirm('Delete this stock movement entry?')">
                <input type="hidden" name="a"   value="delentry">
                <input type="hidden" name="eid" value="<?= $x['id'] ?>">
                <button class="btn btn-sm" style="background:var(--red)">🗑️ Delete</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (empty($entries)): ?>
          <tr><td colspan="8" style="text-align:center;padding:28px;color:var(--mut)">No stock movements recorded yet for this item.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ── EDIT PRODUCT DETAILS ACCORDION ── -->
<details class="box" style="margin-bottom:18px">
  <summary style="padding:14px 18px;cursor:pointer;font-weight:700;font-size:15px;background:#FAFBFC;border-bottom:1px solid var(--line);border-radius:12px 12px 0 0">
    ✏️ Edit Product Specifications &amp; Reorder Level
  </summary>
  <form method="post" style="padding:18px">
    <input type="hidden" name="a" value="edit">
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:14px;margin-bottom:16px">
      <label>
        Product Code *
        <input name="code" required value="<?= e($it['code']) ?>"
               style="font-family:ui-monospace,monospace;font-weight:700;text-transform:uppercase">
      </label>
      <label>
        Product Name *
        <input name="name" required value="<?= e($it['name']) ?>">
      </label>
      <label>
        Unit *
        <input name="unit" required value="<?= e($it['unit']) ?>">
      </label>
      <label>
        Rack No
        <input name="rack" value="<?= e($it['rack_no'] ?? '') ?>">
      </label>
      <label>
        Rate / Price (Rs.) *
        <input name="rate" type="number" step="0.01" min="0" value="<?= e($it['rate']) ?>">
      </label>
      <label>
        Reorder Threshold Level
        <input name="min" type="number" step="any" min="0" value="<?= e($it['reorder_level']) ?>">
      </label>
    </div>
    <div style="display:flex;gap:10px">
      <button class="btn" style="background:#0F766E">💾 Save Changes</button>
    </div>
  </form>

  <div style="padding:14px 18px;border-top:1px solid var(--line);background:#FFF5F5;border-radius:0 0 12px 12px">
    <form method="post" onsubmit="return confirm('PERMANENTLY DELETE <?= e(addslashes($it['name'])) ?> and all its stock history? This cannot be undone!')">
      <input type="hidden" name="a" value="delitem">
      <button class="btn" style="background:var(--red)">🗑️ Delete This Item Entirely</button>
      <span style="color:var(--mut);font-size:13px;margin-left:12px">Warning: This will remove this product and all associated transaction records permanently.</span>
    </form>
  </div>
</details>

<?php admin_bottom(); ?>
