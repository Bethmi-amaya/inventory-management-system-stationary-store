<?php
require_once __DIR__ . '/layout.php';

$flash = '';
$flashType = 'ok';

$sections = ['Admin', 'Navigation', 'Engineering', 'Finance', 'Operations'];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $a = $_POST['a'] ?? '';
    try {
        if ($a === 'del') {
            $oid = (int)($_POST['id'] ?? 0);
            q("DELETE FROM orders WHERE id = ?", [$oid]);
            $flash = 'Order deleted successfully.';

        } elseif ($a === 'status') {
            $oid   = (int)($_POST['id'] ?? 0);
            $newSt = trim($_POST['status'] ?? '');
            q("UPDATE orders SET status = ? WHERE id = ?", [$newSt, $oid]);
            $flash = 'Order status updated.';

        } elseif ($a === 'add') {
            throw new Exception('Admins cannot create new orders. Only editing and deleting existing orders is permitted.');

        } elseif ($a === 'edit') {
            $oid       = (int)($_POST['id'] ?? 0);
            $itemId    = (int)($_POST['item_id'] ?? 0);
            $sec       = trim($_POST['section_name'] ?? '');
            $qtyVal    = (int)($_POST['qty'] ?? 0);
            $type      = ($_POST['type'] ?? '') === 'blue' ? 'blue' : 'red';
            $status    = trim($_POST['status'] ?? 'To buy');
            $orderDate = !empty($_POST['date']) ? $_POST['date'] : date('Y-m-d');

            if ($oid   <= 0) throw new Exception('Invalid order ID.');
            if ($itemId <= 0) throw new Exception('Please select an item.');
            if ($qtyVal <= 0) throw new Exception('Quantity must be greater than zero.');
            if ($sec === '') throw new Exception('Section name is required.');

            q("UPDATE orders SET item_id=?, section_name=?, qty=?, type=?, status=?, order_date=? WHERE id=?",
                [$itemId, $sec, $qtyVal, $type, $status, $orderDate, $oid]);
            $flash = 'Order updated successfully.';
        }
    } catch (Exception $x) {
        $flash = $x->getMessage();
        $flashType = 'err';
    }
}

$items = q("SELECT i.id, i.code, i.name, c.name AS cat, i.unit
            FROM items i JOIN categories c ON c.id = i.category_id
            ORDER BY i.name ASC")->fetchAll();

$orders = q("SELECT o.*, i.code, i.name AS item_name, i.unit, c.name AS cat_name
             FROM orders o
             JOIN items i ON i.id = o.item_id
             JOIN categories c ON c.id = i.category_id
             ORDER BY o.order_date DESC, o.id DESC")->fetchAll();

$redCount  = count(array_filter($orders, fn($o) => $o['type'] === 'red'));
$blueCount = count(array_filter($orders, fn($o) => $o['type'] === 'blue'));

$extraHdr = '<button class="btn" style="background:#0F766E" onclick="document.getElementById(\'addOrderBox\').open = true; document.getElementById(\'addOrderBox\').scrollIntoView({behavior:\'smooth\'})">+ Create New Order</button>';
admin_top('Orders &amp; Requisitions', 'orders.php', $extraHdr);
?>

<style>
.modal-overlay {
  display: none; position: fixed; inset: 0;
  background: rgba(13,27,42,.55); z-index: 999;
  align-items: center; justify-content: center;
}
.modal-overlay.open { display: flex; }
.modal-box {
  background: #fff; border-radius: 14px; padding: 28px 28px 24px;
  width: min(560px, 96vw); box-shadow: 0 24px 60px rgba(13,27,42,.22);
  position: relative; max-height: 90vh; overflow-y: auto;
}
.modal-title { font-size: 17px; font-weight: 700; margin: 0 0 20px; }
.modal-close {
  position: absolute; top: 16px; right: 18px;
  background: none; border: none; font-size: 20px;
  cursor: pointer; color: #52606D; line-height: 1;
}
.modal-close:hover { color: #B42318; }
.mrow { display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 4px; }
.mrow label { flex: 1; min-width: 160px; }
.modal-actions { display: flex; gap: 10px; justify-content: flex-end; margin-top: 18px; }
.btn-cancel {
  min-height: 40px; padding: 0 16px; border-radius: 8px;
  border: 1px solid #C3CAD2; background: #fff; color: #52606D;
  font-weight: 600; cursor: pointer; font-size: 14px;
}
.btn-cancel:hover { background: #F4F5F7; }
</style>

<?php if ($flash): ?>
  <div class="alert <?= $flashType ?>">
    <?= htmlspecialchars($flash) ?>
  </div>
<?php endif; ?>

<!-- ── SUMMARY STATS ── -->
<div class="stats" style="margin-bottom:18px">
  <div class="stat" style="--c:#17202A">
    <small>Total Orders</small>
    <div class="num"><?= count($orders) ?></div>
  </div>
  <div class="stat" style="--c:#B42318">
    <small>Red Orders (To Buy Outside)</small>
    <div class="num"><?= $redCount ?></div>
  </div>
  <div class="stat" style="--c:#1D4ED8">
    <small>Blue Orders (Issued from Stock)</small>
    <div class="num"><?= $blueCount ?></div>
  </div>
</div>

<!-- Orders Table -->
<div class="box">
  <div class="box-head">
    <span>All Orders &amp; Requisitions (<?= count($orders) ?>)</span>
  </div>
  <div style="overflow-x:auto">
    <table>
      <thead>
        <tr>
          <th>Date</th>
          <th>Section</th>
          <th>Product ID</th>
          <th>Product Name</th>
          <th class="r">Qty</th>
          <th>Type</th>
          <th>Status</th>
          <th class="r">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($orders as $o):
          $isRed  = ($o['type'] === 'red');
        ?>
          <tr>
            <td><?= e($o['order_date']) ?></td>
            <td><b><?= e($o['section_name'] ?: 'General') ?></b></td>
            <td><span class="code"><?= e($o['code']) ?></span></td>
            <td><b><?= e($o['item_name']) ?></b></td>
            <td class="r" style="font-weight:700"><?= (int)$o['qty'] ?> <small style="color:var(--mut)"><?= e($o['unit']) ?></small></td>
            <td>
              <span class="tag" style="background:<?= $isRed ? '#FEE2E2' : '#DBEAFE' ?>;color:<?= $isRed ? '#991B1B' : '#1D4ED8' ?>">
                <?= $isRed ? 'To Buy' : 'Issued' ?>
              </span>
            </td>
            <td>
              <form method="post" style="display:inline">
                <input type="hidden" name="a" value="status">
                <input type="hidden" name="id" value="<?= $o['id'] ?>">
                <select name="status" onchange="this.form.submit()" style="min-height:34px;padding:2px 10px;font-size:13px;border-radius:7px;border:1px solid #C3CAD2">
                  <?php foreach ($sections as $st): ?>
                  <?php endforeach; ?>
                  <?php foreach (['To buy', 'Ordered', 'Received', 'Issued'] as $st): ?>
                    <option value="<?= $st ?>" <?= $o['status'] === $st ? 'selected' : '' ?>><?= $st ?></option>
                  <?php endforeach; ?>
                </select>
              </form>
            </td>
            <td class="r">
              <div style="display:flex;gap:6px;justify-content:flex-end;flex-wrap:wrap">
                <button class="btn btn-sm" style="background:#0F766E"
                  onclick="openEditModal(<?= htmlspecialchars(json_encode([
                    'id'           => (int)$o['id'],
                    'item_id'      => (int)$o['item_id'],
                    'section_name' => $o['section_name'],
                    'qty'          => (int)$o['qty'],
                    'type'         => $o['type'],
                    'status'       => $o['status'],
                    'order_date'   => $o['order_date'],
                  ]), ENT_QUOTES) ?>)">
                  ✏️ Edit
                </button>
                <form method="post" style="display:inline" onsubmit="return confirm('Delete this order?')">
                  <input type="hidden" name="a" value="del">
                  <input type="hidden" name="id" value="<?= $o['id'] ?>">
                  <button class="btn btn-sm" style="background:#B42318">🗑️ Delete</button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (empty($orders)): ?>
          <tr><td colspan="8" style="text-align:center;padding:28px;color:var(--mut)">No orders found.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ═══════════════════ EDIT MODAL ═══════════════════ -->
<div class="modal-overlay" id="editOverlay">
  <div class="modal-box">
    <button class="modal-close" onclick="closeEditModal()">&times;</button>
    <p class="modal-title">✏️ Edit Order</p>
    <form method="post" id="editForm">
      <input type="hidden" name="a" value="edit">
      <input type="hidden" name="id" id="edit_id">

      <div class="mrow">
        <label style="flex:2;min-width:220px">
          Item *
          <select name="item_id" id="edit_item_id" required>
            <option value="">-- Choose Item --</option>
            <?php foreach ($items as $it): ?>
              <option value="<?= $it['id'] ?>">
                <?= e($it['code']) ?> – <?= e($it['name']) ?> (<?= e($it['cat']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </label>
        <label style="flex:1;min-width:150px">
          Section *
          <select name="section_name" id="edit_section" required>
            <?php foreach ($sections as $s): ?>
              <option value="<?= e($s) ?>"><?= e($s) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
      </div>

      <div class="mrow">
        <label style="width:120px">
          Quantity *
          <input name="qty" id="edit_qty" type="number" min="1" required>
        </label>
        <label style="flex:1;min-width:140px">
          Order Type *
          <select name="type" id="edit_type">
            <option value="red">Red (To Buy)</option>
            <option value="blue">Blue (Issued)</option>
          </select>
        </label>
        <label style="flex:1;min-width:140px">
          Status *
          <select name="status" id="edit_status">
            <option value="To buy">To buy</option>
            <option value="Ordered">Ordered</option>
            <option value="Received">Received</option>
            <option value="Issued">Issued</option>
          </select>
        </label>
        <label style="width:160px">
          Date *
          <input name="date" id="edit_date" type="date" required>
        </label>
      </div>

      <div class="modal-actions">
        <button type="button" class="btn-cancel" onclick="closeEditModal()">Cancel</button>
        <button type="submit" class="btn" style="background:#0F766E;min-width:140px">💾 Save Changes</button>
      </div>
    </form>
  </div>
</div>

<script>
function openEditModal(order) {
  document.getElementById('edit_id').value      = order.id;
  document.getElementById('edit_item_id').value = order.item_id;
  document.getElementById('edit_qty').value     = order.qty;
  document.getElementById('edit_type').value    = order.type;
  document.getElementById('edit_status').value  = order.status;
  document.getElementById('edit_date').value    = order.order_date;

  var sel = document.getElementById('edit_section');
  var found = false;
  for (var i = 0; i < sel.options.length; i++) {
    if (sel.options[i].value === order.section_name) {
      sel.selectedIndex = i; found = true; break;
    }
  }
  if (!found) sel.add(new Option(order.section_name, order.section_name, true, true));

  document.getElementById('editOverlay').classList.add('open');
  document.body.style.overflow = 'hidden';
}
function closeEditModal() {
  document.getElementById('editOverlay').classList.remove('open');
  document.body.style.overflow = '';
}
document.getElementById('editOverlay').addEventListener('click', function(e) {
  if (e.target === this) closeEditModal();
});
document.addEventListener('keydown', function(e) {
  if (e.key === 'Escape') closeEditModal();
});
</script>

<?php admin_bottom(); ?>
