<?php
require_once __DIR__ . '/layout.php';

$userRole = $_SESSION['role'] ?? 'user';
$isAdmin  = ($userRole === 'admin');
$isSK     = ($userRole === 'stock_keeper');

$id = (int)($_GET['id'] ?? 0);
$it = q("SELECT i.*, c.name AS cat, c.code AS cat_code 
         FROM items i 
         JOIN categories c ON c.id = i.category_id 
         WHERE i.id = ?", [$id])->fetch();

if (!$it) {
    go('categories.php');
}

$err = '';
$msg = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $a = $_POST['a'] ?? '';
    // Permission guards
    if ($a === 'entry' && !$isSK && !$isAdmin) {
        $err = 'Only the Stock Keeper can record stock movements.';
    } elseif (in_array($a, ['delentry', 'edit', 'delitem']) && !$isAdmin) {
        $err = 'Only the Admin can edit or delete stock records.';
    } else {
    global $pdo;
    if ($pdo === null) {
        $pdo = db();
    }

    try {
        $pdo->beginTransaction();

        if ($a === 'entry') {
            $eid = (int)($_POST['eid'] ?? 0);
            $qn = (float)($_POST['qty'] ?? 0);
            $date = !empty($_POST['date']) ? $_POST['date'] : date('Y-m-d');
            $ref = trim($_POST['ref'] ?? '');
            $type = ($_POST['type'] ?? '') === 'OUT' ? 'OUT' : 'IN';
            $src = trim($_POST['src'] ?? '');

            if ($qn <= 0) throw new Exception('Quantity must be greater than zero.');
            if ($ref === '') throw new Exception('Reference is required.');
            if ($src === '') throw new Exception('Source or Section is required.');

            if ($eid) {
                $stmt = $pdo->prepare("UPDATE stock_entries SET entry_date = ?, reference = ?, entry_type = ?, source = ?, quantity = ? WHERE id = ? AND item_id = ?");
                $stmt->execute([$date, $ref, $type, $src, $qn, $eid, $id]);
            } elseif ($type === 'OUT') {
                fifo_issue_stock($pdo, $id, $date, $ref, $src, $qn);
            } else {
                $uPrice = (float)($_POST['unit_price'] ?? $it['rate'] ?? 0);
                $tPrice = round($qn * $uPrice, 2);
                $stmt = $pdo->prepare("INSERT INTO stock_entries (entry_date, reference, entry_type, source, quantity, unit_price, total_price, item_id) VALUES (?, ?, 'IN', ?, ?, ?, ?, ?)");
                $stmt->execute([$date, $ref, $src, $qn, $uPrice, $tPrice, $id]);
                $newEntryId = (int)$pdo->lastInsertId();
                fifo_add_batch($pdo, $id, $newEntryId, $date, $uPrice, $qn);
            }

            if (bal($id) < 0) {
                throw new Exception('Stock balance cannot be negative. Please check the quantity.');
            }
            $msg = $eid ? 'Entry updated successfully.' : 'Stock movement recorded successfully.';
        } elseif ($a === 'delentry') {
            $eid = (int)($_POST['eid'] ?? 0);
            $oldEntry = q("SELECT entry_type, quantity, batch_id FROM stock_entries WHERE id = ? AND item_id = ?", [$eid, $id])->fetch();
            if ($oldEntry) {
                if ($oldEntry['entry_type'] === 'OUT' && !empty($oldEntry['batch_id'])) {
                    $pdo->prepare("UPDATE stock_batches SET remaining_qty = LEAST(initial_qty, remaining_qty + ?) WHERE id = ?")
                        ->execute([(float)$oldEntry['quantity'], (int)$oldEntry['batch_id']]);
                } elseif ($oldEntry['entry_type'] === 'IN') {
                    $pdo->prepare("DELETE FROM stock_batches WHERE stock_entry_id = ?")->execute([$eid]);
                }
            }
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
            $min = (float)($_POST['min'] ?? 10);

            if ($name === '' || $code === '') throw new Exception('Product ID and Product Name cannot be empty.');

            $stmt = $pdo->prepare("UPDATE items SET code = ?, name = ?, unit = ?, rack_no = ?, rate = ?, reorder_level = ? WHERE id = ?");
            $stmt->execute([$code, $name, $unit, $rack, $rate, $min, $id]);
            $msg = 'Item details updated.';
        } elseif ($a === 'delitem') {
            $stmt = $pdo->prepare("DELETE FROM stock_entries WHERE item_id = ?");
            $stmt->execute([$id]);
            $stmt2 = $pdo->prepare("DELETE FROM items WHERE id = ?");
            $stmt2->execute([$id]);
            $pdo->commit();
            go('inventory.php');
        }

        $pdo->commit();
        // Refresh item data after commit
        $it = q("SELECT i.*, c.name AS cat, c.code AS cat_code FROM items i JOIN categories c ON c.id = i.category_id WHERE i.id = ?", [$id])->fetch();
    } catch (Exception $x) {
        if ($pdo && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $err = fail($x);
    }
    } // end else (permission ok)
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

$extraHdr = '<a class="btn o" href="inventory.php?cat=' . urlencode($it['cat']) . '">&larr; Back to ' . e($it['cat']) . '</a>';

top($it['name'], 'categories.php', $extraHdr);

if ($err) echo '<div class="err">' . e($err) . '</div>';
if ($msg) echo '<div class="success">' . e($msg) . '</div>';
?>

<!-- Item Overview Header -->
<div style="margin-top:-6px;display:flex;align-items:center;gap:10px;flex-wrap:wrap">
  <span class="code" style="font-size:15px;padding:4px 10px"><?= e($it['code']) ?></span>
  <span style="color:var(--mut)">Category:</span>
  <a href="inventory.php?cat=<?= urlencode($it['cat']) ?>" style="color:var(--blue);font-weight:600"><b><?= e($it['cat']) ?></b></a>
  <span style="color:var(--mut)">&middot; Unit: <b><?= e($it['unit']) ?></b></span>
  <span style="color:var(--mut)">&middot; Rack: <b><?= e($it['rack_no'] ?? '-') ?></b></span>
  <span style="color:var(--mut)">&middot; Rate: <b>Rs. <?= n($it['rate'] ?? 0.00) ?></b></span>
</div>

<!-- Stock summary cards -->
<div class="stats" style="margin-top:6px">
  <div class="stat" style="--c:#17202A">
    <small>Stock Balance Now</small>
    <div><?= qty($currentBalance) ?> <span style="font-size:16px;font-weight:400;color:var(--mut)"><?= e($it['unit']) ?></span></div>
  </div>
  <div class="stat" style="--c:#0F766E">
    <small>Total Received (IN)</small>
    <div><?= qty($totalIn) ?></div>
  </div>
  <div class="stat" style="--c:#1D4ED8">
    <small>Total Issued (OUT)</small>
    <div><?= qty($totalOut) ?></div>
  </div>
  <div class="stat" style="--c:#6B7785">
    <small>Reorder Level</small>
    <div><?= qty($it['reorder_level']) ?></div>
  </div>
</div>

<!-- Add or Edit Transaction Entry -->
<div class="box pad">
  <h2 style="padding:0 0 14px 0;margin:0;border-bottom:0"><?= $editEntry ? 'Update Transaction Entry' : '+ Add Stock Movement' ?></h2>
  <form method="post" id="entryForm">
    <input type="hidden" name="a" value="entry">
    <input type="hidden" name="eid" value="<?= (int)($editEntry['id'] ?? 0) ?>">
    <div class="row">
      <label style="width:130px">
        Type
        <select name="type" id="typeSelect" onchange="filterHistoryByType(this.value)">
          <option value="IN" <?= ($editEntry['entry_type'] ?? '') === 'IN' ? 'selected' : '' ?>>Received (IN)</option>
          <option value="OUT" <?= ($editEntry['entry_type'] ?? '') === 'OUT' ? 'selected' : '' ?>>Issued (OUT)</option>
        </select>
      </label>
      <label style="width:160px">
        Date
        <input name="date" type="date" required value="<?= e($editEntry['entry_date'] ?? date('Y-m-d')) ?>">
      </label>
      <label style="flex:1;min-width:180px">
        Reference
        <input name="ref" required placeholder="GRN / Bill / Req #" value="<?= e($editEntry['reference'] ?? '') ?>">
      </label>

      <!-- Source / Section dropdown -->
      <label style="width:200px">
        Source / Section
        <select id="srcSelect" onchange="toggleSupplier(this)">
          <?php
            $srcVal = $editEntry['source'] ?? '';
            // Detect if stored value starts with "Shop"
            $isShop = str_starts_with($srcVal, 'Shop');
            $sources = ['Colombo Port', 'Shop', 'Plumbing', 'Electrical', 'Engineering', 'Admin', 'Other'];
          ?>
          <?php foreach ($sources as $s): ?>
            <option value="<?= e($s) ?>" <?= ($isShop && $s === 'Shop') || (!$isShop && $srcVal === $s) ? 'selected' : '' ?>>
              <?= e($s) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>

      <!-- Supplier Name — only shown when Source = Shop -->
      <label id="supplierLabel" style="flex:1;min-width:180px;<?= $isShop ? '' : 'display:none' ?>">
        Supplier Name
        <input id="supplierInput" name="supplier_name" placeholder="e.g. Nimal Traders"
               <?= $isShop ? '' : 'disabled' ?>
               value="<?= $isShop ? e(trim(str_replace('Shop —', '', $srcVal))) : '' ?>">
      </label>

      <!-- Hidden field that carries the final combined src value -->
      <input type="hidden" name="src" id="srcHidden" value="<?= e($srcVal ?: 'Colombo Port') ?>">

      <label style="width:140px">
        Quantity
        <input name="qty" type="number" step="any" min="0.01" required value="<?= e($editEntry ? qty($editEntry['quantity']) : '') ?>">
      </label>
      <div style="align-self:flex-end">
        <button class="btn g"><?= $editEntry ? 'Update Entry' : '+ Save Entry' ?></button>
        <?php if ($editEntry): ?>
          <a class="btn o" href="item.php?id=<?= $id ?>">Cancel</a>
        <?php endif; ?>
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

// Keep hidden field in sync as supplier name is typed
document.getElementById('supplierInput').addEventListener('input', buildSrc);

// On submit ensure hidden is built
document.getElementById('entryForm').addEventListener('submit', function() {
  buildSrc();
  // Remove the name attribute from supplier input so it doesn't submit separately
  document.getElementById('supplierInput').removeAttribute('name');
});

// Init on page load
buildSrc();

function filterHistoryByType(typeVal) {
  const rows = document.querySelectorAll('#historyTable tbody tr[data-entry-type]');
  let visible = 0;
  rows.forEach(tr => {
    const show = tr.getAttribute('data-entry-type') === typeVal;
    tr.style.display = show ? '' : 'none';
    if (show) visible++;
  });
  const emptyRow = document.getElementById('historyEmptyRow');
  if (emptyRow) emptyRow.style.display = visible === 0 ? '' : 'none';
}

filterHistoryByType(document.getElementById('typeSelect').value);
</script>

<!-- Stock In / Out Ledger Table -->
<div class="box">
  <h2>Stock In / Out History</h2>
  <table id="historyTable">
    <thead>
      <tr>
        <th>Date</th>
        <th>Reference</th>
        <th>Source / Section</th>
        <th class="r">Received</th>
        <th class="r">Issued</th>
        <th class="r">Balance</th>
        <th class="r">Action</th>
      </tr>
    </thead>
    <tbody>
      <tr>
        <td style="color:var(--mut)">-</td>
        <td><i>Opening balance</i></td>
        <td style="color:var(--mut)">-</td>
        <td class="r">-</td>
        <td class="r">-</td>
        <td class="r"><b>0</b></td>
        <td></td>
      </tr>
      <?php
      $runningBal = 0;
      foreach ($entries as $x):
          $isRecv = ($x['entry_type'] === 'IN');
          $runningBal += $isRecv ? (float)$x['quantity'] : -(float)$x['quantity'];
          $pillBg = $isRecv ? '#0F766E' : '#1D4ED8';
      ?>
        <tr data-entry-type="<?= $isRecv ? 'IN' : 'OUT' ?>">
          <td><?= e($x['entry_date']) ?></td>
          <td><b><?= e($x['reference']) ?></b></td>
          <td><span class="pill" style="background:<?= $pillBg ?>"><?= e($x['source']) ?></span></td>
          <td class="r" style="color:#0F766E;font-weight:700"><?= $isRecv ? qty($x['quantity']) : '' ?></td>
          <td class="r" style="color:#1D4ED8;font-weight:700"><?= !$isRecv ? qty($x['quantity']) : '' ?></td>
          <td class="r"><b><?= qty($runningBal) ?></b></td>
          <td class="r" style="white-space:nowrap">
            <?php if ($isAdmin): ?>
              <a class="btn s o" href="?id=<?= $id ?>&edit=<?= $x['id'] ?>">Edit</a>
              <form method="post" style="display:inline" onsubmit="return confirm('Delete this transaction entry?')">
                <input type="hidden" name="a" value="delentry">
                <input type="hidden" name="eid" value="<?= $x['id'] ?>">
                <button class="btn s d">Delete</button>
              </form>
            <?php else: ?>
              <span style="color:var(--mut);font-size:12px">View only</span>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <tr id="historyEmptyRow" style="<?= empty($entries) ? '' : 'display:none' ?>"><td colspan="7" style="text-align:center;padding:20px;color:var(--mut)">No stock movements recorded for this type yet.</td></tr>
    </tbody>
  </table>
</div>

<?php if ($isAdmin): ?>
<!-- Edit Item Accordion — Admin only -->
<details class="box">
  <summary class="pad" style="cursor:pointer;font-weight:700;font-size:15px;background:#FAFBFC;border-bottom:1px solid #E8EBEF">
    ✏️ Edit Product Details <span style="font-size:12px;color:var(--mut);font-weight:400">(Admin only)</span>
  </summary>
  <form method="post" class="pad">
    <input type="hidden" name="a" value="edit">
    <div class="grid">
      <label>
        Product ID
        <input name="code" required value="<?= e($it['code']) ?>">
      </label>
      <label>
        Product Name
        <input name="name" required value="<?= e($it['name']) ?>">
      </label>
      <label>
        Unit
        <select name="unit" required>
          <?php $unitOptions = ['pcs','kg','g','L','ml','meter','dozen']; ?>
          <?php foreach ($unitOptions as $opt): ?>
            <option value="<?= e($opt) ?>"<?= $it['unit'] === $opt ? ' selected' : '' ?>><?= e($opt) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>
        Rack No
        <input name="rack" value="<?= e($it['rack_no'] ?? '') ?>">
      </label>
      <label>
        Rate / Price (Rs.)
        <input name="rate" type="number" step="0.01" min="0" value="<?= e($it['rate'] ?? 0.00) ?>">
      </label>
      <label>
        Reorder Level
        <input name="min" type="number" step="any" min="0" value="<?= e($it['reorder_level']) ?>">
      </label>
    </div>
    <div style="margin-top:16px;display:flex;gap:12px;align-items:center">
      <button class="btn">Save Changes</button>
    </div>
  </form>
  <div class="pad" style="border-top:1px solid #E8EBEF;background:#FFF5F5">
    <form method="post" onsubmit="return confirm('Permanently delete this product and ALL its stock history? This cannot be undone!')">
      <input type="hidden" name="a" value="delitem">
      <button class="btn d">Delete Product</button>
      <span style="color:var(--mut);font-size:13px;margin-left:10px">Permanently remove this item and all transaction history.</span>
    </form>
  </div>
</details>
<?php endif; ?>

<?php
bottom();