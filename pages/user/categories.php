<?php
require_once __DIR__ . '/layout.php';

// Fetch all categories with item counts and total balances
$sql = "SELECT c.*, 
               COUNT(i.id) AS item_count, 
               COALESCE(SUM(b.balance), 0) AS total_balance
        FROM categories c
        LEFT JOIN items i ON i.category_id = c.id
        LEFT JOIN item_balances b ON b.id = i.id
        GROUP BY c.id, c.name, c.code, c.description, c.unit, c.default_reorder, c.color
        ORDER BY c.name ASC";

$cats = q($sql)->fetchAll();

user_top('Categories Catalog', 'categories.php');
?>

<div class="box pad" style="margin-bottom:16px;background:#F8FAFC">
  <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
    <div>
      <b style="font-size:16px">Product Categories (<?= count($cats) ?> listed)</b>
      <div style="color:var(--mut);font-size:13px;margin-top:2px">
        Browse categories to view items and stock balances stored in each classification.
      </div>
    </div>
    <a href="inventory.php" class="btn" style="background:#0284C7">📋 View All Inventory</a>
  </div>
</div>

<!-- ── CATEGORY GRID CARDS ── -->
<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:16px;margin-bottom:20px">
  <?php foreach ($cats as $c): ?>
    <div class="box pad" style="border-top:4px solid <?= e($c['color'] ?: '#0284C7') ?>;display:flex;flex-direction:column;justify-content:space-between">
      <div>
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px">
          <span class="code" style="font-weight:700"><?= e($c['code']) ?></span>
          <span class="pill" style="background:<?= e($c['color'] ?: '#0284C7') ?>">
            <?= (int)$c['item_count'] ?> Products
          </span>
        </div>
        <h3 style="margin:0 0 6px;font-size:17px"><?= e($c['name']) ?></h3>
        <p style="color:var(--mut);font-size:12.5px;margin:0 0 14px;min-height:36px">
          <?= e($c['description'] ?: 'No description provided.') ?>
        </p>
      </div>

      <div style="border-top:1px solid #EEF2F6;padding-top:12px;display:flex;align-items:center;justify-content:space-between">
        <div>
          <small style="color:var(--mut);display:block">Current Stock</small>
          <b style="font-size:16px;color:#0F766E"><?= number_format((float)$c['total_balance']) ?> units</b>
        </div>
        <a href="inventory.php?cat=<?= urlencode($c['name']) ?>" class="btn btn-sm o">
          Browse &rarr;
        </a>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<!-- ── TABLE SUMMARY ── -->
<div class="box">
  <div class="box-head">
    <span>📊 Detailed Category Summary</span>
    <span class="pill" style="background:#0284C7;font-size:10.5px">READ ONLY</span>
  </div>
  <div style="overflow-x:auto">
    <table>
      <thead>
        <tr>
          <th>Category Code</th>
          <th>Category Name</th>
          <th>Description</th>
          <th>Default Unit</th>
          <th class="r">Products Count</th>
          <th class="r">Total Stock Balance</th>
          <th class="r">Action</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($cats as $c): ?>
          <tr>
            <td><span class="code"><?= e($c['code']) ?></span></td>
            <td>
              <span style="display:inline-block;width:9px;height:9px;border-radius:2px;background:<?= e($c['color'] ?: '#0284C7') ?>;margin-right:6px"></span>
              <b><?= e($c['name']) ?></b>
            </td>
            <td style="color:var(--mut);max-width:260px;font-size:12.5px"><?= e($c['description'] ?: '—') ?></td>
            <td><?= e($c['unit'] ?: 'pcs') ?></td>
            <td class="r"><?= (int)$c['item_count'] ?></td>
            <td class="r" style="font-weight:700;color:#0F766E"><?= number_format((float)$c['total_balance']) ?></td>
            <td class="r">
              <a href="inventory.php?cat=<?= urlencode($c['name']) ?>" class="btn btn-sm o">View Items &rarr;</a>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php user_bottom(); ?>
