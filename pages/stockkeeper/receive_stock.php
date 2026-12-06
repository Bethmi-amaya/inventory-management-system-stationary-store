<?php
require_once __DIR__ . '/layout.php';
$pdo = db();


$err = '';
$msg = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    try {
        $itemId = (int)($_POST['item_id'] ?? 0);
        $date = !empty($_POST['date']) ? $_POST['date'] : date('Y-m-d');
        $ref = trim($_POST['ref'] ?? '');
        $src = trim($_POST['src'] ?? '');
        $supplier = trim($_POST['supplier_name'] ?? '');
        $reason = trim($_POST['reason'] ?? '');
        $qtyVal = (float)($_POST['qty'] ?? 0);
        $unitPrice = (float)($_POST['unit_price'] ?? 0);
        $totalPriceRaw = trim((string)($_POST['total_price'] ?? ''));
        $totalPrice = ($totalPriceRaw !== '') ? (float)$totalPriceRaw : ($unitPrice * $qtyVal);

        if ($itemId <= 0) throw new Exception('Please select an item.');
        if ($qtyVal <= 0) throw new Exception('Received quantity must be greater than 0.');
        if ($unitPrice < 0) throw new Exception('Unit Price cannot be negative.');
        if ($totalPrice < 0) throw new Exception('Total Price cannot be negative.');
        if ($ref === '') throw new Exception('Reference (GRN / Invoice) is required.');
        if ($src === '') throw new Exception('Source (Goods come from) is required.');
        if ($src === 'Shopping' && $supplier === '') throw new Exception('Supplier Name is required for Shopping source.');
        if ($src === 'Other' && $reason === '') throw new Exception('Reason/Description is required for Other source.');

        // Prepare insert with optional fields
        $pdo->beginTransaction();
        $stmt = $pdo->prepare("INSERT INTO stock_entries (entry_date, reference, item_id, entry_type, source, supplier_name, reason, quantity, unit_price, total_price) VALUES (?, ?, ?, 'IN', ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$date, $ref, $itemId, $src, $supplier, $reason, $qtyVal, $unitPrice, $totalPrice]);
        $entryId = (int)$pdo->lastInsertId();
        fifo_add_batch($pdo, $itemId, $entryId, $date, $unitPrice, $qtyVal);
        $pdo->commit();

        $msg = 'Stock received and recorded successfully.';
    } catch (Exception $x) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $err = fail($x);
    }
}

$items = q("SELECT i.id, i.code, i.name, c.name AS cat, COALESCE(b.balance, 0) AS balance, i.unit 
            FROM items i 
            JOIN categories c ON c.id = i.category_id 
            LEFT JOIN item_balances b ON b.id = i.id 
            ORDER BY i.name ASC")->fetchAll();

$recent = q("SELECT s.*, i.code, i.name AS item_name, i.unit, c.name AS cat_name 
             FROM stock_entries s 
             JOIN items i ON i.id = s.item_id 
             JOIN categories c ON c.id = i.category_id 
             WHERE s.entry_type = 'IN' 
             ORDER BY s.entry_date DESC, s.id DESC 
             LIMIT 50")->fetchAll();

top('Receive Stock', 'receive_stock.php');

if ($err) echo '<div class="err">' . e($err) . '</div>';
if ($msg) echo '<div class="success">' . e($msg) . '</div>';
?>

<!-- Receive Stock Form -->
<style>
.combo-wrap { position: relative; width: 100%; }
.combo-wrap input { width: 100%; padding-right: 30px; box-sizing: border-box; }
.combo-arrow {
  position: absolute; right: 10px; top: 50%; transform: translateY(-50%);
  pointer-events: none; color: #64748B; font-size: 12px;
}
.combo-list {
  display: none; position: absolute; top: calc(100% + 4px); left: 0; right: 0;
  max-height: 260px; overflow-y: auto; background: #fff;
  border: 1px solid #CBD5E1; border-radius: 8px;
  box-shadow: 0 12px 28px rgba(15,23,42,.14); z-index: 200;
}
.combo-list.open { display: block; }
.combo-opt {
  padding: 9px 12px; cursor: pointer; font-size: 13.5px;
  border-bottom: 1px solid #F1F5F9; color: var(--ink);
}
.combo-opt:last-child { border-bottom: none; }
.combo-opt:hover, .combo-opt.active { background: #F0FDFA; color: #0F766E; font-weight: 600; }
.combo-empty { padding: 10px 12px; color: var(--mut); font-size: 13px; text-align: center; }
</style>
<div class="box pad">
  <h2 style="padding:0 0 14px 0;margin:0;border-bottom:0">+ Record Goods Receipt (Stock IN)</h2>
  <form method="post" id="recvForm">
    <div class="row">
      <label style="flex:3;min-width:360px">
        Select Item *
        <div class="combo-wrap">
          <input type="text" id="itemSearchInput" autocomplete="off" required
                 placeholder="Type or select item from inventory...">
          <span class="combo-arrow">&#9662;</span>
          <input type="hidden" name="item_id" id="itemIdInput" value="">
          <div class="combo-list" id="itemComboList"></div>
        </div>
      </label>
      <label style="width:160px">
        Receipt Date *
        <input name="date" type="date" required value="<?= date('Y-m-d') ?>">
      </label>
      <label style="width:180px">
        Reference (GRN / Bill) *
        <input name="ref" required placeholder="e.g. GRN-0412">
      </label>
      <label style="flex:1;min-width:180px">
        Source (Goods from) *
        <select name="src" id="srcSelect" required onchange="toggleSourceFields(this)">
          <option value="">-- Select Source --</option>
          <option value="Colombo Port">Colombo Port</option>
          <option value="Shopping">Shopping</option>
          <option value="Other">Other</option>
        </select>
      </label>
      <label id="supplierLabel" style="flex:1;min-width:180px;display:none;">
        Supplier Name
        <input name="supplier_name" id="supplierInput" placeholder="e.g. Galle Hardware" />
      </label>
      <label id="reasonLabel" style="flex:1;min-width:180px;display:none;">
        Reason/Description
        <input name="reason" id="reasonInput" placeholder="Enter reason" />
      </label>
      <label style="width:140px">
        Quantity *
        <input name="qty" id="qtyInput" type="number" step="any" min="0.01" required placeholder="0" oninput="calcRecvTotal()">
      </label>
      <label style="width:150px">
        Unit Price (Rs.)
        <input name="unit_price" id="unitPriceInput" type="number" step="0.01" min="0" placeholder="0.00" oninput="calcRecvTotal()">
      </label>
      <label style="width:150px">
        Total Price (Rs.)
        <input name="total_price" id="totalPriceInput" type="number" step="0.01" min="0" placeholder="0.00">
      </label>
      <div style="align-self:flex-end">
        <button class="btn g" style="min-width:140px">+ Add to Stock</button>
      </div>
    </div>
  </form>
  <script>
function toggleSourceFields(sel) {
  const supplierLabel = document.getElementById('supplierLabel');
  const reasonLabel = document.getElementById('reasonLabel');
  const supplierInput = document.getElementById('supplierInput');
  const reasonInput = document.getElementById('reasonInput');
  // Hide both initially
  supplierLabel.style.display = 'none';
  supplierInput.disabled = true;
  reasonLabel.style.display = 'none';
  reasonInput.disabled = true;

  if (sel.value === 'Shopping') {
    supplierLabel.style.display = '';
    supplierInput.disabled = false;
  } else if (sel.value === 'Other') {
    reasonLabel.style.display = '';
    reasonInput.disabled = false;
  }
}

function calcRecvTotal() {
  const q = parseFloat(document.getElementById('qtyInput').value) || 0;
  const u = parseFloat(document.getElementById('unitPriceInput').value) || 0;
  document.getElementById('totalPriceInput').value = (q * u).toFixed(2);
}

(function() {
  const options = <?= json_encode(array_map(fn($it) => [
    'id'    => (int)$it['id'],
    'label' => $it['code'] . ' - ' . $it['name'] . ' (' . $it['cat'] . ' | Current Bal: ' . qty($it['balance']) . ' ' . $it['unit'] . ')'
  ], $items), JSON_UNESCAPED_UNICODE) ?>;

  const searchInp = document.getElementById('itemSearchInput');
  const hiddenInp = document.getElementById('itemIdInput');
  const listEl    = document.getElementById('itemComboList');
  let activeIdx   = -1;
  let currentMatches = [];

  function renderList(filterText) {
    const q = (filterText || '').trim().toLowerCase();
    currentMatches = q
      ? options.filter(o => o.label.toLowerCase().includes(q))
      : options;
    activeIdx = -1;
    listEl.innerHTML = '';

    if (currentMatches.length === 0) {
      const empty = document.createElement('div');
      empty.className = 'combo-empty';
      empty.textContent = 'No matching items found.';
      listEl.appendChild(empty);
    } else {
      currentMatches.forEach((opt) => {
        const div = document.createElement('div');
        div.className = 'combo-opt';
        div.textContent = opt.label;
        div.addEventListener('mousedown', function(e) {
          e.preventDefault();
          selectOption(opt);
        });
        listEl.appendChild(div);
      });
    }
    listEl.classList.add('open');
  }

  function selectOption(opt) {
    hiddenInp.value = opt.id;
    searchInp.value = opt.label;
    searchInp.setCustomValidity('');
    listEl.classList.remove('open');
  }

  searchInp.addEventListener('focus', function() {
    const selected = options.find(o => String(o.id) === String(hiddenInp.value));
    renderList(selected && searchInp.value === selected.label ? '' : searchInp.value);
  });

  searchInp.addEventListener('click', function() {
    if (!listEl.classList.contains('open')) {
      const selected = options.find(o => String(o.id) === String(hiddenInp.value));
      renderList(selected && searchInp.value === selected.label ? '' : searchInp.value);
    }
  });

  searchInp.addEventListener('input', function() {
    hiddenInp.value = '';
    searchInp.setCustomValidity('Please select a valid item from the list.');
    renderList(searchInp.value);
  });

  searchInp.addEventListener('keydown', function(e) {
    const items = listEl.querySelectorAll('.combo-opt');
    if (e.key === 'ArrowDown') {
      e.preventDefault();
      if (!listEl.classList.contains('open')) renderList('');
      activeIdx = Math.min(activeIdx + 1, items.length - 1);
    } else if (e.key === 'ArrowUp') {
      e.preventDefault();
      activeIdx = Math.max(activeIdx - 1, 0);
    } else if (e.key === 'Enter' && listEl.classList.contains('open')) {
      if (activeIdx >= 0 && currentMatches[activeIdx]) {
        e.preventDefault();
        selectOption(currentMatches[activeIdx]);
      } else if (currentMatches.length === 1) {
        e.preventDefault();
        selectOption(currentMatches[0]);
      }
      return;
    } else if (e.key === 'Escape') {
      listEl.classList.remove('open');
      return;
    } else {
      return;
    }
    items.forEach((el, i) => {
      el.classList.toggle('active', i === activeIdx);
      if (i === activeIdx) el.scrollIntoView({ block: 'nearest' });
    });
  });

  document.addEventListener('click', function(e) {
    if (!e.target.closest('.combo-wrap')) {
      listEl.classList.remove('open');
    }
  });

  document.getElementById('recvForm').addEventListener('submit', function(e) {
    if (!hiddenInp.value) {
      e.preventDefault();
      searchInp.setCustomValidity('Please select a valid item from the list.');
      searchInp.reportValidity();
      searchInp.focus();
    }
  });
})();
</script>
</div>

<!-- Recent Stock Receipts -->
<div class="box">
  <h2>Recent Stock Receipts (Stock IN)</h2>
  <table>
    <thead>
      <tr>
        <th>Date</th>
        <th>GRN / Reference</th>
        <th>Product ID</th>
        <th>Product Name</th>
        <th>Category</th>
        <th>Source</th>
        <th class="r">Quantity Received</th>
        <th class="r">Unit Price (Rs.)</th>
        <th class="r">Total Price (Rs.)</th>
        <th class="r">Action</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($recent as $r): ?>
        <tr>
          <td><?= e($r['entry_date']) ?></td>
          <td><b><?= e($r['reference']) ?></b></td>
          <td><span class="code"><?= e($r['code']) ?></span></td>
          <td><a href="item.php?id=<?= $r['item_id'] ?>" style="color:var(--blue);font-weight:700"><?= e($r['item_name']) ?></a></td>
          <td><?= e($r['cat_name']) ?></td>
          <td><span class="pill" style="background:#0F766E"><?= e($r['source']) ?></span></td>
          <td class="r" style="color:#0F766E;font-weight:700;font-size:15px">+<?= qty($r['quantity']) ?></td>
          <td class="r"><?= n((float)($r['unit_price'] ?? 0)) ?></td>
          <td class="r" style="font-weight:700"><?= n((float)($r['total_price'] ?? 0)) ?></td>
          <td class="r">
            <a class="btn s o" href="item.php?id=<?= $r['item_id'] ?>">View Ledger &rarr;</a>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($recent)): ?>
        <tr><td colspan="10" style="text-align:center;padding:24px;color:var(--mut)">No stock receipts recorded yet.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>

<?php
bottom();

