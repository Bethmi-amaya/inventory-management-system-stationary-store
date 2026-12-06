<?php
require_once __DIR__ . '/layout.php';

$sec = trim($_GET['sec'] ?? '');
$m   = trim($_GET['m']   ?? '');
$q   = trim($_GET['q']   ?? '');

$w = ["s.entry_type = 'OUT'"];
$p = [];

if ($sec !== '') {
    $w[] = "s.source = ?";
    $p[] = $sec;
}
if ($m !== '') {
    $w[] = "s.entry_date LIKE ?";
    $p[] = $m . '%';
}
if ($q !== '') {
    $w[] = "(s.reference LIKE ? OR s.source LIKE ? OR i.code LIKE ? OR i.name LIKE ?)";
    $like = "%$q%";
    $p[] = $like; $p[] = $like; $p[] = $like; $p[] = $like;
}

$whereSql = "WHERE " . implode(' AND ', $w);

$sql = "SELECT s.*, i.code AS item_code, i.name AS item_name, i.unit, c.name AS cat_name
        FROM stock_entries s
        JOIN items i ON i.id = s.item_id
        JOIN categories c ON c.id = i.category_id
        $whereSql
        ORDER BY s.entry_date DESC, s.id DESC";

$rows = q($sql, $p)->fetchAll();

$totIssuedQty = 0;
foreach ($rows as $r) {
    $totIssuedQty += (float)$r['quantity'];
}

$sections = ['Admin', 'Navigation', 'Engineering', 'Finance', 'Operations'];

user_top('Goods Issue Notes (GIN)', 'issue_notes.php');
?>

<!-- ── SUMMARY STATS ── -->
<div class="stats" style="margin-bottom:14px">
  <div class="stat" style="--c:#1D4ED8">
    <small>Total Issue Notes Recorded</small>
    <div class="num"><?= count($rows) ?></div>
  </div>
  <div class="stat" style="--c:#B45309">
    <small>Total Units Issued</small>
    <div class="num"><?= number_format($totIssuedQty) ?></div>
  </div>
</div>

<!-- ── FILTERS ── -->
<div class="box pad" style="margin-bottom:14px">
  <form method="get" style="display:flex;gap:12px;flex-wrap:wrap;align-items:center">
    <div style="flex:1;min-width:200px">
      <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search GIN reference, item code or name..."
             style="width:100%;padding:8px 12px;border:1px solid var(--line);border-radius:8px">
    </div>

    <!-- Section Filter -->
    <div style="min-width:170px">
      <select name="sec" onchange="this.form.submit()" style="width:100%;padding:8px 12px;border:1px solid var(--line);border-radius:8px">
        <option value="">All Port Sections</option>
        <?php foreach ($sections as $s): ?>
          <option value="<?= e($s) ?>" <?= $sec === $s ? 'selected' : '' ?>>
            <?= e($s) ?> Section
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <!-- Month Filter -->
    <div style="min-width:160px">
      <input type="month" name="m" value="<?= e($m) ?>"
             style="width:100%;padding:8px 12px;border:1px solid var(--line);border-radius:8px">
    </div>

    <button type="submit" class="btn" style="background:#1D4ED8">🔍 Filter</button>
    <?php if ($sec !== '' || $m !== '' || $q !== ''): ?>
      <a href="issue_notes.php" class="btn o" style="color:var(--mut)">Reset</a>
    <?php endif; ?>
  </form>
</div>

<!-- ── ISSUE NOTES TABLE ── -->
<div class="box">
  <div class="box-head">
    <span>📤 Goods Issued Notes History (<?= count($rows) ?> records)</span>
    <span class="pill" style="background:#0284C7;font-size:10.5px">READ ONLY</span>
  </div>

  <div style="overflow-x:auto">
    <table>
      <thead>
        <tr>
          <th>Issue Date</th>
          <th>GIN Reference</th>
          <th>Product Code</th>
          <th>Product Name</th>
          <th>Category</th>
          <th>Requesting Section</th>
          <th class="r">Quantity Issued</th>
          <th class="r">Unit Price (Rs.)</th>
          <th class="r">Total Price (Rs.)</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($rows)): ?>
          <tr>
            <td colspan="9" style="text-align:center;padding:32px;color:var(--mut)">
              No goods issue note entries found matching your filter criteria.
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td style="color:var(--mut);font-size:13px"><?= e($r['entry_date']) ?></td>
              <td><b><?= e($r['reference']) ?></b></td>
              <td><span class="code"><?= e($r['item_code']) ?></span></td>
              <td>
                <a href="item.php?id=<?= (int)$r['item_id'] ?>" style="font-weight:600">
                  <?= e($r['item_name']) ?>
                </a>
              </td>
              <td><small style="color:var(--mut)"><?= e($r['cat_name']) ?></small></td>
              <td><span class="pill" style="background:#1D4ED8"><?= e($r['source']) ?></span></td>
              <td class="r" style="color:#1D4ED8;font-weight:700;font-size:14.5px">
                -<?= qty($r['quantity']) ?> <?= e($r['unit']) ?>
              </td>
              <td class="r"><?= n((float)($r['unit_price'] ?? 0)) ?></td>
              <td class="r" style="font-weight:700"><?= n((float)($r['total_price'] ?? 0)) ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php user_bottom(); ?>
