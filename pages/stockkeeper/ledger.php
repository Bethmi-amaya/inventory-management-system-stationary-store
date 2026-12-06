<?php
require_once __DIR__ . '/layout.php';

$itemId = (int)($_GET['item_id'] ?? 0);
$q = trim($_GET['q'] ?? '');
$m = trim($_GET['m'] ?? '');
$t = trim($_GET['t'] ?? 'IN');
if ($t !== 'IN' && $t !== 'OUT') $t = 'IN';

$items = q("SELECT i.id, i.code, i.name, c.name AS cat, i.unit 
            FROM items i 
            JOIN categories c ON c.id = i.category_id 
            ORDER BY c.name ASC, i.name ASC")->fetchAll();

if ($itemId === 0 && !empty($items)) {
    // Default to the first item if none chosen, or keep 0 for all
    $selectedItem = null;
} else {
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
foreach ($rows as $r) {
    if ($r['entry_type'] === 'IN') {
        $totalIn += (float)$r['quantity'];
    } else {
        $totalOut += (float)$r['quantity'];
    }
}

$extraHdr = '';
top('Stock In / Out Ledger', 'ledger.php', $extraHdr);
?>

<div style="color:var(--mut);font-size:14px;margin-top:-10px;margin-bottom:12px">
  Track individual item stock movement and full transaction ledger
</div>

<!-- Controls bar (No search bar) -->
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
<div class="box pad" style="margin-bottom:14px">
  <form class="row" method="get" id="ledgerFilterForm">
    <label style="flex:3;min-width:320px">
      Select Item:
      <div class="combo-wrap">
        <input type="text" name="q" id="ledgerItemSearch" autocomplete="off"
               value="<?= $selectedItem ? e($selectedItem['code'] . ' - ' . $selectedItem['name'] . ' (' . $selectedItem['cat'] . ')') : e($q) ?>"
               placeholder="-- All Items (Combined Ledger) -- Type or select...">
        <span class="combo-arrow">&#9662;</span>
        <input type="hidden" name="item_id" id="ledgerItemId" value="<?= (int)$itemId ?>">
        <div class="combo-list" id="ledgerItemList"></div>
      </div>
    </label>
    <label style="width:160px">
      Month:
      <input type="month" name="m" value="<?= e($m) ?>" onchange="this.form.submit()">
    </label>
    <label style="width:150px">
      Movement Type:
      <select name="t" onchange="this.form.submit()">
        <option value="IN" <?= $t === 'IN' ? 'selected' : '' ?>>Received (IN)</option>
        <option value="OUT" <?= $t === 'OUT' ? 'selected' : '' ?>>Issued (OUT)</option>
      </select>
    </label>
    <?php if ($itemId > 0 || $q !== '' || $m !== '' || $t !== ''): ?>
      <div style="align-self:flex-end">
        <a class="btn o" href="ledger.php">Reset</a>
      </div>
    <?php endif; ?>
  </form>
</div>

<?php if ($selectedItem): ?>
  <!-- Item detail header banner when specific item is selected -->
  <div style="background:#fff;border:1px solid var(--line);border-radius:12px;padding:14px 18px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px">
    <div>
      <span class="code" style="font-size:15px"><?= e($selectedItem['code']) ?></span>
      <b style="font-size:18px;margin-left:8px"><?= e($selectedItem['name']) ?></b>
      <span style="color:var(--mut);margin-left:8px">(<?= e($selectedItem['cat']) ?>)</span>
    </div>
    <div style="display:flex;gap:12px;align-items:center">
      <span style="font-size:14px;color:var(--mut)">Current Balance:</span>
      <b style="font-size:20px;color:var(--ink)"><?= qty(bal($selectedItem['id'])) ?> <?= e($selectedItem['unit']) ?></b>
      <a class="btn s g" href="item.php?id=<?= $selectedItem['id'] ?>">Manage Item &rarr;</a>
    </div>
  </div>
<?php endif; ?>

<!-- Ledger Table -->
<div class="box">
  <table>
    <thead>
      <tr>
        <th>Date</th>
        <th>Reference</th>
        <?php if ($itemId === 0): ?>
          <th>Item</th>
        <?php endif; ?>
        <th>Source / Section</th>
        <th class="r">Received</th>
        <th class="r">Issued</th>
        <th class="r">Balance</th>
      </tr>
    </thead>
    <tbody>
      <?php if ($itemId > 0): ?>
        <tr>
          <td style="color:var(--mut)">-</td>
          <td><i>Opening balance</i></td>
          <td style="color:var(--mut)">-</td>
          <td class="r">-</td>
          <td class="r">-</td>
          <td class="r"><b>0</b></td>
        </tr>
      <?php endif; ?>

      <?php
      $runningBal = 0;
      foreach ($rows as $r):
          $isRecv = ($r['entry_type'] === 'IN');
          $runningBal += $isRecv ? (float)$r['quantity'] : -(float)$r['quantity'];
          $pillBg = $isRecv ? '#0F766E' : '#1D4ED8';
      ?>
        <tr>
          <td><?= e($r['entry_date']) ?></td>
          <td><b><?= e($r['reference']) ?></b></td>
          <?php if ($itemId === 0): ?>
            <td>
              <span class="code"><?= e($r['code']) ?></span>
              <a href="ledger.php?item_id=<?= $r['item_id'] ?>" style="color:var(--blue);font-weight:600;margin-left:4px">
                <?= e($r['item_name']) ?>
              </a>
            </td>
          <?php endif; ?>
          <td>
            <span class="pill" style="background:<?= $pillBg ?>"><?= e($r['source']) ?></span>
          </td>
          <td class="r" style="color:#0F766E;font-weight:700">
            <?= $isRecv ? qty($r['quantity']) : '' ?>
          </td>
          <td class="r" style="color:#1D4ED8;font-weight:700">
            <?= !$isRecv ? qty($r['quantity']) : '' ?>
          </td>
          <td class="r">
            <b><?= $itemId > 0 ? qty($runningBal) : '-' ?></b>
          </td>
        </tr>
      <?php endforeach; ?>

      <?php if (empty($rows)): ?>
        <tr>
          <td colspan="<?= $itemId === 0 ? '7' : '6' ?>" style="text-align:center;padding:24px;color:var(--mut)">
            No ledger entries found for the selected criteria.
          </td>
        </tr>
      <?php else: ?>
        <tr style="font-weight:700;background:#FAFBFC;border-top:2px solid #C3CAD2">
          <td colspan="<?= $itemId === 0 ? '4' : '3' ?>">Total Movements</td>
          <td class="r" style="color:#0F766E;font-size:15px"><?= qty($totalIn) ?></td>
          <td class="r" style="color:#1D4ED8;font-size:15px"><?= qty($totalOut) ?></td>
          <td class="r" style="font-size:15px"><?= $itemId > 0 ? qty($runningBal) : '' ?></td>
        </tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>

<script>
(function() {
  const options = <?= json_encode(array_merge(
    [['id' => 0, 'label' => '-- All Items (Combined Ledger) --']],
    array_map(fn($it) => [
      'id'    => (int)$it['id'],
      'label' => $it['code'] . ' - ' . $it['name'] . ' (' . $it['cat'] . ')'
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

<?php
bottom();
