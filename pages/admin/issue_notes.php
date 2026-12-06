<?php
require_once __DIR__ . '/layout.php';

$err = '';
$msg = '';

// ── Handle POST ───────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = $_POST['a'] ?? '';

    global $pdo;
    if ($pdo === null) $pdo = db();

    try {
        if ($a === 'issue' || $a === 'edit_issue') {
            $eid    = (int)($_POST['eid'] ?? 0);
            $itemId = (int)($_POST['item_id'] ?? 0);
            $date   = !empty($_POST['date']) ? $_POST['date'] : date('Y-m-d');
            $ref    = trim($_POST['ref'] ?? '');
            $sec           = trim($_POST['sec'] ?? '');
            $qtyVal        = (float)($_POST['qty'] ?? 0);
            $unitPrice     = (float)($_POST['unit_price'] ?? 0);
            $totalPriceRaw = trim((string)($_POST['total_price'] ?? ''));
            $totalPrice    = ($totalPriceRaw !== '') ? (float)$totalPriceRaw : ($unitPrice * $qtyVal);

            if ($itemId <= 0) throw new Exception('Please select an item.');
            if ($qtyVal <= 0) throw new Exception('Issued quantity must be greater than 0.');
            if ($unitPrice < 0) throw new Exception('Unit Price cannot be negative.');
            if ($totalPrice < 0) throw new Exception('Total Price cannot be negative.');
            if ($ref === '')  throw new Exception('Issue Note / Requisition reference is required.');
            if ($sec === '')  throw new Exception('Section or Department is required.');

            $pdo->beginTransaction();

            if ($eid > 0) {
                // When editing, calculate balance if this record were removed
                $oldEntry = q("SELECT quantity, item_id FROM stock_entries WHERE id = ? AND entry_type = 'OUT'", [$eid])->fetch();
                if (!$oldEntry) throw new Exception('Existing issue note not found.');

                // Temporarily update to check balance
                $stmt = $pdo->prepare("UPDATE stock_entries SET entry_date = ?, reference = ?, source = ?, quantity = ?, unit_price = ?, total_price = ?, item_id = ? WHERE id = ? AND entry_type = 'OUT'");
                $stmt->execute([$date, $ref, $sec, $qtyVal, $unitPrice, $totalPrice, $itemId, $eid]);
                $msg = "Issue Note #$ref updated successfully.";
            } else {
                if (($_SESSION['role'] ?? '') === 'admin') {
                    throw new Exception('Admins cannot add issue notes here. Only editing and deleting existing entries is permitted.');
                }
                $currentBal = bal($itemId);
                if ($qtyVal > $currentBal) {
                    throw new Exception("Insufficient stock! Available balance is only " . qty($currentBal) . ".");
                }

                $stmt = $pdo->prepare("INSERT INTO stock_entries (entry_date, reference, item_id, entry_type, source, quantity, unit_price, total_price) VALUES (?, ?, ?, 'OUT', ?, ?, ?, ?)");
                $stmt->execute([$date, $ref, $itemId, $sec, $qtyVal, $unitPrice, $totalPrice]);
                $msg = "Stock successfully issued on note #$ref.";
            }

            if (bal($itemId) < 0) {
                throw new Exception('Stock balance would become negative with this quantity. Please adjust.');
            }

            $pdo->commit();

        } elseif ($a === 'del_issue') {
            $eid = (int)($_POST['eid'] ?? 0);
            if ($eid <= 0) throw new Exception('Invalid entry ID.');

            $entry = q("SELECT item_id, quantity, reference, batch_id FROM stock_entries WHERE id = ? AND entry_type = 'OUT'", [$eid])->fetch();
            if (!$entry) throw new Exception('Issue record not found.');

            $pdo->beginTransaction();
            if (!empty($entry['batch_id'])) {
                $pdo->prepare("UPDATE stock_batches SET remaining_qty = LEAST(initial_qty, remaining_qty + ?) WHERE id = ?")
                    ->execute([(float)$entry['quantity'], (int)$entry['batch_id']]);
            }
            $pdo->prepare("DELETE FROM stock_entries WHERE id = ?")->execute([$eid]);
            $pdo->commit();

            $msg = "Issue note record #" . e($entry['reference']) . " deleted (stock returned to inventory).";
        }
    } catch (Exception $x) {
        if ($pdo && $pdo->inTransaction()) $pdo->rollBack();
        $err = $x->getMessage();
    }
}

// ── Filters ───────────────────────────────────────────────────────────────────
$catFilter = trim($_GET['cat'] ?? '');
$mFilter   = trim($_GET['m']   ?? date('Y-m'));
$secFilter = trim($_GET['sec'] ?? '');

$w = ["s.entry_type = 'OUT'"];
$p = [];

if ($catFilter !== '') {
    $w[] = "c.name = ?";
    $p[] = $catFilter;
}
if ($mFilter !== '') {
    $w[] = "s.entry_date LIKE ?";
    $p[] = $mFilter . '%';
}
if ($secFilter !== '') {
    $w[] = "s.source = ?";
    $p[] = $secFilter;
}

$whereSql = "WHERE " . implode(' AND ', $w);

// ── Data lists ────────────────────────────────────────────────────────────────
$items = q("SELECT i.id, i.code, i.name, c.name AS cat, COALESCE(b.balance, 0) AS balance, i.unit, i.rate
            FROM items i 
            JOIN categories c ON c.id = i.category_id 
            LEFT JOIN item_balances b ON b.id = i.id 
            ORDER BY c.name ASC, i.name ASC")->fetchAll();

$itemsInStock = array_filter($items, fn($it) => (float)$it['balance'] > 0);

$cats     = q("SELECT id, name FROM categories ORDER BY name ASC")->fetchAll();
$sections = ['Admin', 'Navigation', 'Engineering', 'Finance', 'Operations'];

$issues = q("SELECT s.*, i.code, i.name AS item_name, i.unit, i.rate, c.name AS cat_name 
             FROM stock_entries s 
             JOIN items i ON i.id = s.item_id 
             JOIN categories c ON c.id = i.category_id 
             $whereSql 
             ORDER BY s.entry_date DESC, s.id DESC", $p)->fetchAll();

// Stats calculation
$totalQtyIssued = 0;
$totalValIssued = 0;
foreach ($issues as $r) {
    $qty = (float)$r['quantity'];
    $uPrice = $r['unit_price'] !== null ? (float)$r['unit_price'] : (float)$r['rate'];
    $tPrice = $r['total_price'] !== null ? (float)$r['total_price'] : ($qty * $uPrice);
    $totalQtyIssued += $qty;
    $totalValIssued += $tPrice;
}

$extraHdr = '<div style="display:flex;gap:8px">
  <a class="btn" style="background:#1D4ED8" href="ledger.php?t=OUT">📒 View Out Ledger</a>
</div>';

admin_top('Issue Notes (Goods Out)', 'issue_notes.php', $extraHdr);
?>

<style>
.modal-overlay {
  display: none; position: fixed; inset: 0;
  background: rgba(13,27,42,.55); z-index: 999;
  align-items: center; justify-content: center;
}
.modal-overlay.open { display: flex; }
.modal-box {
  background: #fff; border-radius: 14px; padding: 28px;
  width: min(580px, 94vw); box-shadow: 0 24px 60px rgba(13,27,42,.22);
  position: relative; max-height: 90vh; overflow-y: auto;
}
.modal-title { font-size: 18px; font-weight: 700; margin: 0 0 18px; }
.modal-close {
  position: absolute; top: 16px; right: 18px;
  background: none; border: none; font-size: 20px;
  cursor: pointer; color: #52606D; line-height: 1;
}
.modal-close:hover { color: #B42318; }
.mrow { display: flex; gap: 14px; flex-wrap: wrap; margin-bottom: 12px; }
.mrow label { flex: 1; min-width: 170px; }
.modal-actions { display: flex; gap: 10px; justify-content: flex-end; margin-top: 20px; }
.btn-cancel {
  min-height: 42px; padding: 0 16px; border-radius: 8px;
  border: 1px solid #C3CAD2; background: #fff; color: #52606D;
  font-weight: 600; cursor: pointer; font-size: 14px;
}
.btn-cancel:hover { background: #F4F5F7; }
</style>

<?php if ($msg): ?><div class="alert ok">&#10003; <?= e($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert err">&#10005; <?= e($err) ?></div><?php endif; ?>

<!-- ── SUMMARY STATS ── -->
<div class="stats" style="margin-bottom:18px">
  <div class="stat" style="--c:#1D4ED8">
    <small>Issue Notes in Selection</small>
    <div class="num"><?= count($issues) ?></div>
  </div>
  <div class="stat" style="--c:#0F766E">
    <small>Total Units Issued</small>
    <div class="num"><?= qty($totalQtyIssued) ?></div>
  </div>
  <div class="stat" style="--c:#B45309">
    <small>Total Value Issued</small>
    <div class="num" style="font-size:22px">Rs. <?= n($totalValIssued) ?></div>
  </div>
</div>

<!-- ── FILTER BAR ── -->
<div class="box noprint" style="margin-bottom:16px">
  <div class="box-head">Filter Issue Notes History</div>
  <div style="padding:14px 18px">
    <form class="row" method="get" style="display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end">
      <label style="width:170px">
        Month
        <input type="month" name="m" value="<?= e($mFilter) ?>" onchange="this.form.submit()">
      </label>
      <label style="min-width:180px">
        Category
        <select name="cat" onchange="this.form.submit()">
          <option value="">All Categories</option>
          <?php foreach ($cats as $c): ?>
            <option value="<?= e($c['name']) ?>" <?= $catFilter === $c['name'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label style="min-width:180px">
        Section / Department
        <select name="sec" onchange="this.form.submit()">
          <option value="">All Sections</option>
          <?php foreach ($sections as $s): ?>
            <option value="<?= e($s) ?>" <?= $secFilter === $s ? 'selected' : '' ?>><?= e($s) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <div style="display:flex;gap:8px">
        <button class="btn" style="background:#0F766E">Filter</button>
        <?php if ($catFilter !== '' || $mFilter !== '' || $secFilter !== ''): ?>
          <a class="btn" style="background:#6B7280" href="issue_notes.php">Reset</a>
        <?php endif; ?>
      </div>
    </form>
  </div>
</div>

<!-- ── ISSUE NOTES TABLE ── -->
<div class="box">
  <div class="box-head">
    <span>Stock Issued History (<?= count($issues) ?> records)</span>
  </div>
  <div style="overflow-x:auto">
    <table>
      <thead>
        <tr>
          <th>Date</th>
          <th>Reference</th>
          <th>Product ID</th>
          <th>Product Name</th>
          <th>Category</th>
          <th>Section / Dept</th>
          <th class="r">Quantity</th>
          <th class="r">Unit Rate (Rs.)</th>
          <th class="r">Total Value (Rs.)</th>
          <th class="r" style="min-width:160px">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($issues as $r):
          $uPrice = $r['unit_price'] !== null ? (float)$r['unit_price'] : (float)$r['rate'];
          $val    = $r['total_price'] !== null ? (float)$r['total_price'] : ((float)$r['quantity'] * $uPrice);
        ?>
          <tr>
            <td><?= e($r['entry_date']) ?></td>
            <td><b><?= e($r['reference']) ?></b></td>
            <td><span class="code"><?= e($r['code']) ?></span></td>
            <td>
              <a href="item.php?id=<?= $r['item_id'] ?>" style="color:var(--blue);font-weight:700;text-decoration:none">
                <?= e($r['item_name']) ?>
              </a>
            </td>
            <td><?= e($r['cat_name']) ?></td>
            <td><span class="pill" style="background:#1D4ED8"><?= e($r['source']) ?></span></td>
            <td class="r" style="color:#1D4ED8;font-weight:700"><?= qty($r['quantity']) ?> <small style="color:var(--mut)"><?= e($r['unit']) ?></small></td>
            <td class="r"><?= n($uPrice) ?></td>
            <td class="r" style="font-weight:700"><?= n($val) ?></td>
            <td class="r" style="white-space:nowrap">
              <button class="btn btn-sm" style="background:#0F766E"
                      onclick="openEditIssueModal(<?= htmlspecialchars(json_encode([
                        'id'          => (int)$r['id'],
                        'item_id'     => (int)$r['item_id'],
                        'entry_date'  => $r['entry_date'],
                        'reference'   => $r['reference'],
                        'source'      => $r['source'],
                        'quantity'    => (float)$r['quantity'],
                        'unit_price'  => $uPrice,
                        'total_price' => $val,
                      ]), ENT_QUOTES) ?>)">
                ✏️ Edit
              </button>
              <form method="post" style="display:inline" onsubmit="return confirm('Delete issue note #<?= e(addslashes($r['reference'])) ?>? The quantity will be restored to inventory.')">
                <input type="hidden" name="a"   value="del_issue">
                <input type="hidden" name="eid" value="<?= (int)$r['id'] ?>">
                <button class="btn btn-sm" style="background:var(--red)">🗑️ Delete</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (empty($issues)): ?>
          <tr><td colspan="10" style="text-align:center;padding:28px;color:var(--mut)">No stock issue records found for this filter.</td></tr>
        <?php else: ?>
          <tr style="background:#EFF6FF;border-top:2px solid #1D4ED8">
            <td colspan="6" style="font-weight:700;color:#1E3A8A;padding:12px 16px">Total in Selection</td>
            <td class="r" style="font-weight:700;color:#1D4ED8;font-size:15px"><?= qty($totalQtyIssued) ?></td>
            <td></td>
            <td class="r" style="font-weight:700;color:#1E3A8A;font-size:15px">Rs. <?= n($totalValIssued) ?></td>
            <td></td>
          </tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ═══════════════════ EDIT ISSUE NOTE MODAL ═══════════════════ -->
<div class="modal-overlay" id="editIssueModal">
  <div class="modal-box">
    <button class="modal-close" onclick="closeEditIssueModal()">&times;</button>
    <p class="modal-title">✏️ Edit Issue Note Entry</p>
    <form method="post">
      <input type="hidden" name="a"   value="edit_issue">
      <input type="hidden" name="eid" id="modal_eid">

      <div class="mrow">
        <label>
          Product *
          <select name="item_id" id="modal_item_id" required>
            <?php foreach ($items as $it): ?>
              <option value="<?= $it['id'] ?>">
                <?= e($it['code']) ?> – <?= e($it['name']) ?> (<?= e($it['cat']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </label>
        <label style="width:160px;flex:none">
          Date *
          <input name="date" id="modal_date" type="date" required>
        </label>
      </div>

      <div class="mrow">
        <label>
          Reference (Note / Req #) *
          <input name="ref" id="modal_ref" required>
        </label>
        <label>
          Section / Department *
          <select name="sec" id="modal_sec" required>
            <?php foreach ($sections as $s): ?>
              <option value="<?= e($s) ?>"><?= e($s) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
      </div>

      <div class="mrow">
        <label>
          Quantity *
          <input name="qty" id="modal_qty" type="number" step="any" min="0.01" required oninput="calcModalIssueTotal()">
        </label>
        <label>
          Unit Price (Rs.)
          <input name="unit_price" id="modal_unit_price" type="number" step="0.01" min="0" oninput="calcModalIssueTotal()">
        </label>
        <label>
          Total Price (Rs.)
          <input name="total_price" id="modal_total_price" type="number" step="0.01" min="0">
        </label>
      </div>

      <div class="modal-actions">
        <button type="button" class="btn-cancel" onclick="closeEditIssueModal()">Cancel</button>
        <button type="submit" class="btn" style="background:#0F766E;min-width:140px">Save Changes</button>
      </div>
    </form>
  </div>
</div>

<script>
function openEditIssueModal(r) {
  document.getElementById('modal_eid').value         = r.id;
  document.getElementById('modal_item_id').value     = r.item_id;
  document.getElementById('modal_date').value        = r.entry_date;
  document.getElementById('modal_ref').value         = r.reference;
  document.getElementById('modal_sec').value         = r.source;
  document.getElementById('modal_qty').value         = r.quantity;
  document.getElementById('modal_unit_price').value  = (r.unit_price ?? 0).toFixed(2);
  document.getElementById('modal_total_price').value = (r.total_price ?? 0).toFixed(2);
  document.getElementById('editIssueModal').classList.add('open');
  document.body.style.overflow = 'hidden';
}
function calcModalIssueTotal() {
  const q = parseFloat(document.getElementById('modal_qty').value) || 0;
  const u = parseFloat(document.getElementById('modal_unit_price').value) || 0;
  document.getElementById('modal_total_price').value = (q * u).toFixed(2);
}
function closeEditIssueModal() {
  document.getElementById('editIssueModal').classList.remove('open');
  document.body.style.overflow = '';
}
document.getElementById('editIssueModal').addEventListener('click', function(e) {
  if (e.target === this) closeEditIssueModal();
});
document.addEventListener('keydown', function(e) {
  if (e.key === 'Escape') closeEditIssueModal();
});
</script>

<?php admin_bottom(); ?>
