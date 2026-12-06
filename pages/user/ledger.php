<?php
require_once __DIR__ . '/layout.php';

$itemId = (int)($_GET['item_id'] ?? 0);
$q = trim($_GET['q'] ?? '');
$m = trim($_GET['m'] ?? '');
$t = trim($_GET['t'] ?? '');

$items = q("SELECT i.id, i.code, i.name, c.name AS cat, i.unit, i.reorder_level
            FROM items i 
            JOIN categories c ON c.id = i.category_id 
            ORDER BY c.name ASC, i.name ASC")->fetchAll();

$selectedItem = null;
if ($itemId > 0) {
    $selectedItem = q("SELECT i.*, c.name AS cat FROM items i JOIN categories c ON c.id = i.category_id WHERE i.id = ?", [$itemId])->fetch();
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
if ($m !== '') {
    $w[] = "s.entry_date LIKE ?";
    $p[] = $m . '%';
}
if ($t === 'IN' || $t === 'OUT') {
    $w[] = "s.entry_type = ?";
    $p[] = $t;
}

$whereSql = $w ? "WHERE " . implode(' AND ', $w) : "";

$rows = q("SELECT s.*, i.code, i.name AS item_name, i.unit, c.name AS cat_name 
           FROM stock_entries s 
           JOIN items i ON i.id = s.item_id 
           JOIN categories c ON c.id = i.category_id 
           $whereSql 
           ORDER BY s.entry_date ASC, s.id ASC", $p)->fetchAll();

$totalIn = 0;
$totalOut = 0;
$runningBal = 0;

foreach ($rows as $r) {
    if ($r['entry_type'] === 'IN') {
        $totalIn += (float)$r['quantity'];
    } else {
        $totalOut += (float)$r['quantity'];
    }
}

user_top('Stock In / Out Ledger', 'ledger.php');
?>

<!-- ── FILTERS ── -->
<style>
.combo-wrap { position: relative; width: 100%; }
.combo-wrap input { width: 100%; padding: 8px 30px 8px 12px; border: 1px solid var(--line); border-radius: 8px; box-sizing: border-box; background: #fff; }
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
<div class="box pad" style="margin-bottom:14px">
  <form method="get" id="ledgerFilterForm" style="display:flex;gap:12px;flex-wrap:wrap;align-items:center">
    <!-- Item Filter -->
    <div style="flex:2;min-width:300px">
      <div class="combo-wrap">
        <input type="text" name="q" id="ledgerItemSearch" autocomplete="off"
               value="<?= $selectedItem ? e('[' . $selectedItem['code'] . '] ' . $selectedItem['name'] . ' (' . $selectedItem['cat'] . ')') : e($q) ?>"
               placeholder="All Items (Full Movement Log) — Type or select...">
        <span class="combo-arrow">&#9662;</span>
        <input type="hidden" name="item_id" id="ledgerItemId" value="<?= (int)$itemId ?>">
        <div class="combo-list" id="ledgerItemList"></div>
      </div>
    </div>

    <!-- Month Filter -->
    <div style="min-width:160px">
      <input type="month" name="m" value="<?= e($m) ?>" onchange="this.form.submit()"
             style="width:100%;padding:8px 12px;border:1px solid var(--line);border-radius:8px">
    </div>

    <!-- Type Pills -->
    <div style="display:flex;gap:4px">
      <a href="ledger.php?<?= http_build_query(array_merge($_GET, ['t' => ''])) ?>" 
         class="btn btn-sm <?= $t === '' ? '' : 'o' ?>" style="<?= $t === '' ? 'background:#1E293B' : '' ?>">All Types</a>
      <a href="ledger.php?<?= http_build_query(array_merge($_GET, ['t' => 'IN'])) ?>" 
         class="btn btn-sm <?= $t === 'IN' ? '' : 'o' ?>" style="<?= $t === 'IN' ? 'background:#0F766E' : '' ?>">IN Only</a>
      <a href="ledger.php?<?= http_build_query(array_merge($_GET, ['t' => 'OUT'])) ?>" 
         class="btn btn-sm <?= $t === 'OUT' ? '' : 'o' ?>" style="<?= $t === 'OUT' ? 'background:#1D4ED8' : '' ?>">OUT Only</a>
    </div>

    <?php if ($itemId > 0 || $q !== '' || $m !== '' || $t !== ''): ?>
      <a href="ledger.php" class="btn btn-sm o" style="color:var(--mut)">Reset</a>
    <?php endif; ?>
  </form>
</div>

<?php if ($selectedItem): ?>
  <div class="box pad" style="margin-bottom:14px;background:#F0FDFA;border-color:#99F6E4">
    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px">
      <div>
        <span class="code" style="font-weight:700"><?= e($selectedItem['code']) ?></span>
        <b style="font-size:16px;margin-left:8px"><?= e($selectedItem['name']) ?></b>
        <span style="color:var(--mut);margin-left:8px">Category: <b><?= e($selectedItem['cat']) ?></b></span>
      </div>
      <div style="display:flex;gap:16px;font-size:13.5px">
        <span>Reorder Level: <b><?= qty($selectedItem['reorder_level']) ?></b></span>
        <span>Unit: <b><?= e($selectedItem['unit']) ?></b></span>
      </div>
    </div>
  </div>
<?php endif; ?>

<!-- ── LEDGER TABLE ── -->
<div class="box">
  <div class="box-head">
    <div>
      <span>📒 Transaction Ledger Entries (<?= count($rows) ?> records)</span>
      <div style="font-size:12px;color:var(--mut);font-weight:400;margin-top:2px">
        Total Received: <b style="color:#0F766E"><?= qty($totalIn) ?></b> &bull; Total Issued: <b style="color:#1D4ED8"><?= qty($totalOut) ?></b>
      </div>
    </div>
    <span class="pill" style="background:#0284C7;font-size:10.5px">READ ONLY</span>
  </div>

  <div style="overflow-x:auto">
    <table>
      <thead>
        <tr>
          <th>Entry Date</th>
          <th>Reference #</th>
          <?php if ($itemId === 0): ?>
            <th>Product</th>
          <?php endif; ?>
          <th>Source / Destination</th>
          <th class="r">Received (IN)</th>
          <th class="r">Issued (OUT)</th>
          <th class="r">Running Balance</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($rows)): ?>
          <tr>
            <td colspan="<?= $itemId === 0 ? '7' : '6' ?>" style="text-align:center;padding:32px;color:var(--mut)">
              No ledger transactions found matching the selected criteria.
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($rows as $r): ?>
            <?php 
              $isRecv = ($r['entry_type'] === 'IN');
              if ($isRecv) {
                  $runningBal += (float)$r['quantity'];
              } else {
                  $runningBal -= (float)$r['quantity'];
              }
            ?>
            <tr>
              <td style="color:var(--mut);font-size:13px"><?= e($r['entry_date']) ?></td>
              <td><b><?= e($r['reference']) ?></b></td>
              <?php if ($itemId === 0): ?>
                <td>
                  <span class="code"><?= e($r['code']) ?></span>
                  <a href="ledger.php?item_id=<?= (int)$r['item_id'] ?>" style="font-weight:600;margin-left:4px">
                    <?= e($r['item_name']) ?>
                  </a>
                </td>
              <?php endif; ?>
              <td>
                <span class="pill" style="background:<?= $isRecv ? '#0F766E' : '#1D4ED8' ?>">
                  <?= e($r['source']) ?>
                </span>
              </td>
              <td class="r" style="color:#0F766E;font-weight:700">
                <?= $isRecv ? qty($r['quantity']) : '' ?>
              </td>
              <td class="r" style="color:#1D4ED8;font-weight:700">
                <?= !$isRecv ? qty($r['quantity']) : '' ?>
              </td>
              <td class="r" style="font-weight:700">
                <?= $itemId > 0 ? qty($runningBal) : '—' ?>
              </td>
            </tr>
          <?php endforeach; ?>
          <tr style="font-weight:700;background:#FAFBFC;border-top:2px solid #CBD5E1">
            <td colspan="<?= $itemId === 0 ? '4' : '3' ?>">Total Movements</td>
            <td class="r" style="color:#0F766E;font-size:15px"><?= qty($totalIn) ?></td>
            <td class="r" style="color:#1D4ED8;font-size:15px"><?= qty($totalOut) ?></td>
            <td class="r" style="font-size:15px"><?= $itemId > 0 ? qty($runningBal) : '' ?></td>
          </tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
(function() {
  const options = <?= json_encode(array_merge(
    [['id' => 0, 'label' => 'All Items (Full Movement Log)']],
    array_map(fn($it) => [
      'id'    => (int)$it['id'],
      'label' => '[' . $it['code'] . '] ' . $it['name'] . ' (' . $it['cat'] . ')'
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
    if (!e.target.closest('.combo-wrap')) listEl.classList.remove('open');
  });
})();
</script>

<?php user_bottom(); ?>
