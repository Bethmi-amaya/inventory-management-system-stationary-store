<?php
require_once __DIR__ . '/layout.php';

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    header('Location: inventory.php');
    exit;
}

$it = q("SELECT i.*, c.name AS cat, c.color AS cat_color, COALESCE(b.balance, 0) AS balance
         FROM items i
         JOIN categories c ON c.id = i.category_id
         LEFT JOIN item_balances b ON b.id = i.id
         WHERE i.id = ?", [$id])->fetch();

if (!$it) {
    header('Location: inventory.php');
    exit;
}

// Fetch transaction history
$entries = q("SELECT * FROM stock_entries WHERE item_id = ? ORDER BY entry_date ASC, id ASC", [$id])->fetchAll();

$totIn  = 0;
$totOut = 0;
$running = 0;
$history = [];

foreach ($entries as $eRow) {
    $q = (float)$eRow['quantity'];
    if ($eRow['entry_type'] === 'IN') {
        $totIn += $q;
        $running += $q;
    } else {
        $totOut += $q;
        $running -= $q;
    }
    $history[] = array_merge($eRow, ['running_balance' => $running]);
}

// Reverse for recent first view
$historyDesc = array_reverse($history);

$extraHeader = '<a href="inventory.php" class="btn o">&larr; Back to Inventory</a>';
user_top(e($it['name']) . ' (Stock Card)', 'inventory.php', $extraHeader);
?>

<!-- ── PRODUCT SUMMARY CARD ── -->
<div class="box pad" style="margin-bottom:16px">
  <div style="display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:16px">
    <div>
      <div style="display:flex;align-items:center;gap:10px;margin-bottom:6px">
        <span class="code" style="font-size:14px;font-weight:700"><?= e($it['code']) ?></span>
        <span class="pill" style="background:<?= e($it['cat_color'] ?: '#0F766E') ?>"><?= e($it['cat']) ?></span>
        <?= st($it['balance'], $it['reorder_level']) ?>
      </div>
      <h2 style="margin:0 0 4px;font-size:20px"><?= e($it['name']) ?></h2>
      <div style="color:var(--mut);font-size:13px">
        Rack Location: <b><?= e($it['rack_no'] ?: 'Not assigned') ?></b> &bull; Unit: <b><?= e($it['unit']) ?></b>
      </div>
    </div>

    <!-- Quick stats grid -->
    <div style="display:flex;gap:18px;flex-wrap:wrap">
      <div style="text-align:right">
        <small style="color:var(--mut);display:block">Unit Price</small>
        <b style="font-size:18px">Rs. <?= number_format((float)$it['rate'], 2) ?></b>
      </div>
      <div style="text-align:right">
        <small style="color:var(--mut);display:block">Reorder Level</small>
        <b style="font-size:18px;color:#B45309"><?= qty($it['reorder_level']) ?> <?= e($it['unit']) ?></b>
      </div>
      <div style="text-align:right">
        <small style="color:var(--mut);display:block">Current Balance</small>
        <b style="font-size:22px;color:#0F766E"><?= qty($it['balance']) ?> <?= e($it['unit']) ?></b>
      </div>
      <div style="text-align:right">
        <small style="color:var(--mut);display:block">Total Valuation</small>
        <b style="font-size:18px;color:#1D4ED8">Rs. <?= number_format((float)$it['balance'] * (float)$it['rate'], 2) ?></b>
      </div>
    </div>
  </div>
</div>

<!-- ── STOCK MOVEMENTS LEDGER ── -->
<div class="box">
  <div class="box-head">
    <div>
      <span>📋 Stock Movement History (<?= count($entries) ?> transactions recorded)</span>
      <div style="font-size:12px;color:var(--mut);font-weight:400;margin-top:2px">
        Total Received: <b style="color:#0F766E"><?= qty($totIn) ?></b> &bull; Total Issued: <b style="color:#1D4ED8"><?= qty($totOut) ?></b>
      </div>
    </div>
    <span class="pill" style="background:#0284C7;font-size:11px">READ ONLY</span>
  </div>

  <div style="overflow-x:auto">
    <table>
      <thead>
        <tr>
          <th>Date</th>
          <th>Reference #</th>
          <th>Movement Type</th>
          <th>Source / Destination Section</th>
          <th class="r">Received (IN)</th>
          <th class="r">Issued (OUT)</th>
          <th class="r">Balance After</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($historyDesc)): ?>
          <tr>
            <td colspan="7" style="text-align:center;padding:32px;color:var(--mut)">
              No stock transaction entries found for this product.
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($historyDesc as $h): ?>
            <?php $isRecv = ($h['entry_type'] === 'IN'); ?>
            <tr>
              <td style="color:var(--mut);font-size:13px"><?= e($h['entry_date']) ?></td>
              <td><b><?= e($h['reference']) ?></b></td>
              <td>
                <span class="pill" style="background:<?= $isRecv ? '#0F766E' : '#1D4ED8' ?>">
                  <?= $isRecv ? '📥 Stock IN' : '📤 Stock OUT' ?>
                </span>
              </td>
              <td><?= e($h['source']) ?></td>
              <td class="r" style="color:#0F766E;font-weight:700">
                <?= $isRecv ? qty($h['quantity']) : '—' ?>
              </td>
              <td class="r" style="color:#1D4ED8;font-weight:700">
                <?= !$isRecv ? qty($h['quantity']) : '—' ?>
              </td>
              <td class="r" style="font-weight:700">
                <?= qty($h['running_balance']) ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php user_bottom(); ?>
