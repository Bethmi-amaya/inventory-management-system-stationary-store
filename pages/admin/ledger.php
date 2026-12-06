<?php
require_once __DIR__ . '/layout.php';

$msg = '';
$err = '';

// ── Handle Action (Delete entry) ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['a'] ?? '') === 'del_entry') {
    $eid = (int)($_POST['eid'] ?? 0);
    try {
        if ($eid <= 0) throw new Exception('Invalid entry ID.');
        
        $entry = q("SELECT item_id, quantity, entry_type, reference, batch_id FROM stock_entries WHERE id = ?", [$eid])->fetch();
        if (!$entry) throw new Exception('Ledger entry not found.');

        global $pdo;
        if ($pdo === null) $pdo = db();

        $pdo->beginTransaction();
        if ($entry['entry_type'] === 'OUT' && !empty($entry['batch_id'])) {
            $pdo->prepare("UPDATE stock_batches SET remaining_qty = LEAST(initial_qty, remaining_qty + ?) WHERE id = ?")
                ->execute([(float)$entry['quantity'], (int)$entry['batch_id']]);
        } elseif ($entry['entry_type'] === 'IN') {
            $pdo->prepare("DELETE FROM stock_batches WHERE stock_entry_id = ?")->execute([$eid]);
        }
        $pdo->prepare("DELETE FROM stock_entries WHERE id = ?")->execute([$eid]);

        // If deleting an IN entry, check balance doesn't drop below zero
        if ($entry['entry_type'] === 'IN' && bal($entry['item_id']) < 0) {
            throw new Exception('Cannot delete this IN entry because remaining stock balance would become negative.');
        }

        $pdo->commit();
        $msg = 'Ledger entry deleted successfully.';
    } catch (Exception $e) {
        if (isset($pdo) && $pdo && $pdo->inTransaction()) $pdo->rollBack();
        $err = $e->getMessage();
    }
}

// ── Filters ───────────────────────────────────────────────────────────────────
$itemId  = (int)($_GET['item_id'] ?? 0);
$q       = trim($_GET['q']        ?? '');
$cat     = trim($_GET['cat']      ?? '');
$m       = trim($_GET['m']        ?? '');
$t       = trim($_GET['t']        ?? 'IN');
if ($t !== 'IN' && $t !== 'OUT') $t = 'IN';
$sec     = trim($_GET['sec']      ?? '');

$items = q("SELECT i.id, i.code, i.name, c.name AS cat, i.unit, i.rate
            FROM items i 
            JOIN categories c ON c.id = i.category_id 
            ORDER BY c.name ASC, i.name ASC")->fetchAll();

$cats = q("SELECT id, name FROM categories ORDER BY name ASC")->fetchAll();
$sections = ['Admin', 'Navigation', 'Engineering', 'Finance', 'Operations'];

$selectedItem = null;
if ($itemId > 0) {
    $selectedItem = q("SELECT i.*, c.name AS cat, COALESCE(b.balance, 0) AS balance
                       FROM items i 
                       JOIN categories c ON c.id = i.category_id 
                       LEFT JOIN item_balances b ON b.id = i.id 
                       WHERE i.id = ?", [$itemId])->fetch();
}

$w = [];
$p = [];

if ($itemId > 0) {
    $w[] = "s.item_id = ?";
    $p[] = $itemId;
} elseif ($q !== '') {
    $w[] = "(i.code LIKE ? OR i.name LIKE ? OR c.name LIKE ?)";
    $like = '%' . $q . '%';
    $p[] = $like; $p[] = $like; $p[] = $like;
}
if ($cat !== '') {
    $w[] = "c.name = ?";
    $p[] = $cat;
}
if ($m !== '') {
    $w[] = "s.entry_date LIKE ?";
    $p[] = $m . '%';
}
if ($t === 'IN' || $t === 'OUT') {
    $w[] = "s.entry_type = ?";
    $p[] = $t;
}
if ($sec !== '') {
    $w[] = "s.source LIKE ?";
    $p[] = '%' . $sec . '%';
}

$whereSql = $w ? "WHERE " . implode(' AND ', $w) : "";

$rows = q("SELECT s.*, i.code, i.name AS item_name, i.unit, i.rate, c.name AS cat_name 
           FROM stock_entries s 
           JOIN items i ON i.id = s.item_id 
           JOIN categories c ON c.id = i.category_id 
           $whereSql 
           ORDER BY s.entry_date DESC, s.id DESC", $p)->fetchAll();

$totalIn  = 0;
$totalOut = 0;
$totalInVal = 0;
foreach ($rows as $r) {
    $uPrice = $r['unit_price'] !== null ? (float)$r['unit_price'] : (float)$r['rate'];
    $tPrice = $r['total_price'] !== null ? (float)$r['total_price'] : ((float)$r['quantity'] * $uPrice);
    if ($r['entry_type'] === 'IN') {
        $totalIn += (float)$r['quantity'];
    } else {
        $totalOut += (float)$r['quantity'];
    }
    $totalInVal += $tPrice;
}
$netDiff = $totalIn - $totalOut;

$extraHdr = '<div style="display:flex;gap:8px">
  <button class="btn noprint" style="background:#0F766E" onclick="window.print()">🖨️ Print Ledger</button>
</div>';

admin_top('Stock In / Out Ledger', 'ledger.php', $extraHdr);
?>

<?php if ($msg): ?><div class="alert ok">&#10003; <?= e($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert err">&#10005; <?= e($err) ?></div><?php endif; ?>

<!-- ── SELECTED ITEM OVERVIEW BANNER (IF FILTERED BY ITEM) ── -->
<?php if ($selectedItem): ?>
  <div class="box pad" style="margin-bottom:18px;border-left:5px solid #0F766E">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:14px">
      <div>
        <div style="display:flex;align-items:center;gap:10px;margin-bottom:4px">
          <span class="code" style="font-size:15px"><?= e($selectedItem['code']) ?></span>
          <b style="font-size:18px"><?= e($selectedItem['name']) ?></b>
          <span class="pill" style="background:#1D4ED8"><?= e($selectedItem['cat']) ?></span>
        </div>
        <div style="font-size:13.5px;color:var(--mut)">
          Unit: <b><?= e($selectedItem['unit']) ?></b> &middot;
          Rack: <b><?= e($selectedItem['rack_no'] ?: '—') ?></b> &middot;
          Rate: <b>Rs. <?= n($selectedItem['rate']) ?></b> &middot;
          Reorder Level: <b><?= qty($selectedItem['reorder_level']) ?></b>
        </div>
      </div>
      <div style="text-align:right">
        <small style="color:var(--mut)">Current Balance</small>
        <div style="font-size:24px;font-weight:700;color:#0F766E"><?= qty($selectedItem['balance']) ?> <?= e($selectedItem['unit']) ?></div>
      </div>
    </div>
  </div>
<?php endif; ?>

<!-- ── SUMMARY STATS ── -->
<div class="stats" style="margin-bottom:18px">
  <div class="stat" style="--c:#0F766E">
    <small>Total Received (IN)</small>
    <div class="num"><?= qty($totalIn) ?></div>
  </div>
  <div class="stat" style="--c:#1D4ED8">
    <small>Total Issued (OUT)</small>
    <div class="num"><?= qty($totalOut) ?></div>
  </div>
  <div class="stat" style="--c:#6B7280">
    <small>Net Flow Balance</small>
    <div class="num"><?= qty($netDiff) ?></div>
  </div>
  <div class="stat" style="--c:#B45309">
    <small>Total Received Value (IN)</small>
    <div class="num" style="font-size:22px">Rs. <?= n($totalInVal) ?></div>
  </div>
</div>

<!-- ── FILTERS BAR ── -->
<style>
.combo-wrap { position: relative; width: 100%; }
.combo-wrap input { width: 100%; padding-right: 30px; box-sizing: border-box; }
.combo-arrow {
  position: absolute; right: 10px; top: 50%; transform: translateY(-50%);
  pointer-events: none; color: #64748B; font-size: 12px;
}
.combo-list {
  display: none; position: absolute; top: calc(100% + 4px); left: 0; right: 0;
  max-height: 280px; overflow-y: auto; background: #fff;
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
<div class="box noprint" style="margin-bottom:16px">
  <div class="box-head">Ledger Filters</div>
  <div style="padding:14px 18px">
    <form class="row" method="get" id="ledgerFilterForm" style="display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end">
      
      <label style="flex:3;min-width:320px">
        Product
        <div class="combo-wrap">
          <input type="text" name="q" id="ledgerItemSearch" autocomplete="off"
                 value="<?= $selectedItem ? e($selectedItem['code'] . ' – ' . $selectedItem['name'] . ' (' . $selectedItem['cat'] . ')') : e($q) ?>"
                 placeholder="— All Products (Combined Ledger) — Type or select...">
          <span class="combo-arrow">&#9662;</span>
          <input type="hidden" name="item_id" id="ledgerItemId" value="<?= (int)$itemId ?>">
          <div class="combo-list" id="ledgerItemList"></div>
        </div>
      </label>

      <label style="min-width:170px">
        Category
        <select name="cat" onchange="this.form.submit()">
          <option value="">All Categories</option>
          <?php foreach ($cats as $c): ?>
            <option value="<?= e($c['name']) ?>" <?= $cat === $c['name'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>

      <label style="width:150px">
        Movement Type
        <select name="t" onchange="this.form.submit()">
          <option value="IN"  <?= $t === 'IN'  ? 'selected' : '' ?>>Received (IN)</option>
          <option value="OUT" <?= $t === 'OUT' ? 'selected' : '' ?>>Issued (OUT)</option>
        </select>
      </label>

      <label style="width:160px">
        Month
        <input type="month" name="m" value="<?= e($m) ?>" onchange="this.form.submit()">
      </label>

      <label style="min-width:170px">
        Section / Source
        <select name="sec" onchange="this.form.submit()">
          <option value="">All Sections</option>
          <?php foreach ($sections as $s): ?>
            <option value="<?= e($s) ?>" <?= $sec === $s ? 'selected' : '' ?>><?= e($s) ?></option>
          <?php endforeach; ?>
        </select>
      </label>

      <div style="display:flex;gap:8px">
        <button class="btn" style="background:#0F766E">Apply</button>
        <?php if ($itemId > 0 || $q !== '' || $cat !== '' || $m !== '' || $t !== '' || $sec !== ''): ?>
          <a class="btn" style="background:#6B7280" href="ledger.php">Reset</a>
        <?php endif; ?>
      </div>
    </form>
  </div>
</div>

<!-- ── LEDGER TABLE ── -->
<div class="box">
  <div class="box-head">
    <span>Stock Movements Ledger (<?= count($rows) ?> entries)</span>
  </div>
  <div style="overflow-x:auto">
    <table>
      <thead>
        <tr>
          <th>Date</th>
          <th>Reference</th>
          <th>Type</th>
          <th>Product ID</th>
          <th>Product Name</th>
          <th>Category</th>
          <th>Source / Section</th>
          <th class="r">Quantity</th>
          <th>Unit</th>
          <th class="r">Rate (Rs.)</th>
          <th class="r">Value (Rs.)</th>
          <th class="r" style="min-width:160px">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $r):
          $isIn    = ($r['entry_type'] === 'IN');
          $typeCol = $isIn ? '#0F766E' : '#1D4ED8';
          $uPrice  = $r['unit_price'] !== null ? (float)$r['unit_price'] : (float)$r['rate'];
          $val     = $r['total_price'] !== null ? (float)$r['total_price'] : ((float)$r['quantity'] * $uPrice);
        ?>
          <tr>
            <td><?= e($r['entry_date']) ?></td>
            <td><b><?= e($r['reference']) ?></b></td>
            <td>
              <span class="pill" style="background:<?= $typeCol ?>">
                <?= $isIn ? 'IN' : 'OUT' ?>
              </span>
            </td>
            <td><span class="code"><?= e($r['code']) ?></span></td>
            <td>
              <a href="item.php?id=<?= $r['item_id'] ?>" style="color:var(--blue);font-weight:700;text-decoration:none">
                <?= e($r['item_name']) ?>
              </a>
            </td>
            <td><?= e($r['cat_name']) ?></td>
            <td><span style="color:var(--mut)"><?= e($r['source']) ?></span></td>
            <td class="r" style="color:<?= $typeCol ?>;font-weight:700"><?= qty($r['quantity']) ?></td>
            <td><?= e($r['unit']) ?></td>
            <td class="r"><?= n($uPrice) ?></td>
            <td class="r" style="font-weight:600"><?= n($val) ?></td>
            <td class="r" style="white-space:nowrap">
              <a class="btn btn-sm" style="background:#0F766E" href="item.php?id=<?= $r['item_id'] ?>&edit=<?= $r['id'] ?>" title="Edit entry">
                ✏️ Edit
              </a>
              <form method="post" style="display:inline" onsubmit="return confirm('Delete this ledger record #<?= e(addslashes($r['reference'])) ?>?')">
                <input type="hidden" name="a"   value="del_entry">
                <input type="hidden" name="eid" value="<?= (int)$r['id'] ?>">
                <button class="btn btn-sm" style="background:var(--red)">🗑️ Delete</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (empty($rows)): ?>
          <tr><td colspan="12" style="text-align:center;padding:28px;color:var(--mut)">No ledger movements match the current filter.</td></tr>
        <?php else: ?>
          <tr style="background:#FAFBFC;border-top:2px solid var(--line);font-weight:700">
            <td colspan="7">Total in Selection</td>
            <td class="r" style="font-size:15px">
              <span style="color:#0F766E"><?= qty($totalIn) ?></span>
              /
              <span style="color:#1D4ED8"><?= qty($totalOut) ?></span>
            </td>
            <td colspan="2"></td>
            <td class="r" style="color:#0F766E;font-size:15px">Rs. <?= n($totalInVal) ?></td>
            <td></td>
          </tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
(function() {
  const options = <?= json_encode(array_merge(
    [['id' => 0, 'label' => '— All Products (Combined Ledger) —']],
    array_map(fn($it) => [
      'id'    => (int)$it['id'],
      'label' => $it['code'] . ' – ' . $it['name'] . ' (' . $it['cat'] . ')'
    ], $items)
  ), JSON_UNESCAPED_UNICODE) ?>;

  const searchInp = document.getElementById('ledgerItemSearch');
  const hiddenInp = document.getElementById('ledgerItemId');
  const listEl    = document.getElementById('ledgerItemList');
  const formEl    = document.getElementById('ledgerFilterForm');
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
      empty.textContent = 'No matching products found.';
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
    searchInp.value = opt.id === 0 ? '' : opt.label;
    listEl.classList.remove('open');
    formEl.submit();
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
    hiddenInp.value = '0';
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
    } else if (e.key === 'Enter') {
      if (listEl.classList.contains('open') && activeIdx >= 0 && currentMatches[activeIdx]) {
        e.preventDefault();
        selectOption(currentMatches[activeIdx]);
      } else {
        listEl.classList.remove('open');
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
})();
</script>

<?php admin_bottom(); ?>
