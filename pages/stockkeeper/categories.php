<?php
require_once __DIR__ . '/layout.php';

$err = $_SESSION['flash_err'] ?? '';
$msg = $_SESSION['flash_msg'] ?? '';
unset($_SESSION['flash_err'], $_SESSION['flash_msg']);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $id  = (int)($_POST['id'] ?? 0);
    $a   = $_POST['a'] ?? '';

    global $pdo;
    if (!$pdo) $pdo = db();

    try {
        if ($a === 'del') {
            if ($id <= 0) throw new Exception('Invalid category.');
            $pdo->beginTransaction();
            q("DELETE se FROM stock_entries se JOIN items i ON i.id = se.item_id WHERE i.category_id = ?", [$id]);
            q("DELETE o  FROM orders o          JOIN items i ON i.id = o.item_id  WHERE i.category_id = ?", [$id]);
            q("DELETE FROM items      WHERE category_id = ?", [$id]);
            q("DELETE FROM categories WHERE id = ?",          [$id]);
            $pdo->commit();
            $_SESSION['flash_msg'] = 'Category and all associated items were deleted successfully.';
            go('categories.php');

        } elseif ($a === 'add' || $a === 'edit') {
            $name    = trim($_POST['name']          ?? '');
            $code    = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $_POST['code'] ?? ''));
            $desc    = trim($_POST['description']   ?? '');
            $unit    = trim($_POST['unit']          ?? 'pcs');

            if ($name === '' || $code === '') {
                throw new Exception('Category Name and Category Code are required.');
            }

            $dup = q("SELECT id FROM categories WHERE (name = ? OR code = ?) AND id != ?", [$name, $code, $id])->fetch();
            if ($dup) {
                throw new Exception("Another category with name '$name' or code '$code' already exists.");
            }

            if ($id > 0) {
                q("UPDATE categories SET name=?, code=?, description=?, unit=? WHERE id=?",
                  [$name, $code, $desc, $unit, $id]);
                $_SESSION['flash_msg'] = "Category '$name' updated successfully.";
            } else {
                q("INSERT INTO categories (name, code, description, unit) VALUES (?,?,?,?)",
                  [$name, $code, $desc, $unit]);
                $_SESSION['flash_msg'] = "Category '$name' added successfully.";
            }
            go('categories.php');
        }
    } catch (Exception $x) {
        if ($pdo && $pdo->inTransaction()) $pdo->rollBack();
        $err = $x->getMessage();
    }
}

$rows = q("SELECT c.*, COUNT(b.id) AS items, COALESCE(SUM(b.balance), 0) AS bal
           FROM categories c
           LEFT JOIN item_balances b ON b.category = c.name
           GROUP BY c.id, c.name, c.code, c.description, c.unit, c.default_reorder, c.color
           ORDER BY c.name ASC")->fetchAll();

$addBtn = '<button class="btn" id="showAddForm" onclick="document.getElementById(\'addFormBox\').style.display=\'block\';this.style.display=\'none\'">+ Add Category</button>';
top('Categories', 'categories.php', $addBtn);

if ($err) echo '<div class="err">'     . e($err) . '</div>';
if ($msg) echo '<div class="success">' . e($msg) . '</div>';
?>

<!-- ── Add Category Form (hidden by default) ── -->
<div class="box" id="addFormBox" style="display:none;border-top:4px solid #0F766E">
  <h2 style="color:#0F766E">Add New Category</h2>
  <form method="POST" style="padding:18px 20px 24px">
    <input type="hidden" name="a"  value="add">
    <input type="hidden" name="id" value="0">

    <div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px;margin-bottom:16px">

      <label>
        Category Name <span style="color:#B42318">*</span>
        <input type="text" name="name" placeholder="e.g. Stationery" maxlength="100" required
               value="<?= e($_POST['name'] ?? '') ?>">
      </label>

      <label>
        Category Code <span style="color:#B42318">*</span>
        <input type="text" name="code" placeholder="e.g. STA" maxlength="10" required
               value="<?= e($_POST['code'] ?? '') ?>"
               oninput="this.value=this.value.replace(/[^A-Za-z0-9]/g,'').toUpperCase()"
               style="font-family:ui-monospace,monospace;text-transform:uppercase;letter-spacing:.06em">
      </label>

      <input type="hidden" name="unit" value="pcs">

      <label style="grid-column:1/-1">
        Description
        <input type="text" name="description" placeholder="Short description (optional)" maxlength="255"
               value="<?= e($_POST['description'] ?? '') ?>">
      </label>

    </div>

    <div style="display:flex;gap:10px;flex-wrap:wrap">
      <button type="submit" class="btn" style="background:#0F766E">&#10003; Save Category</button>
      <button type="button" class="btn" style="background:#6B7785"
              onclick="document.getElementById('addFormBox').style.display='none';
                       document.getElementById('showAddForm').style.display='inline-flex'">
        Cancel
      </button>
    </div>
  </form>
</div>

<!-- ── Categories Table ── -->
<div class="box">
  <h2>All Categories (<?= count($rows) ?>)</h2>
  <table>
    <thead>
      <tr>
        <th>Code</th>
        <th>Category Name</th>
        <th>Unit</th>
        <th>Description</th>
        <th class="r">Items</th>
        <th class="r">Stock Balance</th>
        <th class="r">Actions</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><span class="code"><?= e($r['code']) ?></span></td>
          <td>
            <a href="inventory.php?cat=<?= urlencode($r['name']) ?>" style="color:var(--blue);font-weight:700;text-decoration:none">
              <?= e($r['name']) ?> &rarr;
            </a>
          </td>
          <td style="color:var(--mut)"><?= e($r['unit'] ?? 'pcs') ?></td>
          <td style="color:var(--mut)"><?= e($r['description'] ?: '-') ?></td>
          <td class="r"><?= (int)$r['items'] ?></td>
          <td class="r"><b><?= qty($r['bal']) ?></b> <?= e($r['unit'] ?? 'pcs') ?></td>
          <td class="r" style="white-space:nowrap">
            <a class="btn s o" href="inventory.php?cat=<?= urlencode($r['name']) ?>">View Items &rarr;</a>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($rows)): ?>
        <tr><td colspan="9" style="text-align:center;padding:28px;color:var(--mut)">
          No categories yet. Click <strong>+ Add Category</strong> above to get started.
        </td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>

<?php
/* Re-open the form if there was a validation error on add */
if ($err):
?>
<script>
  document.getElementById('addFormBox').style.display = 'block';
  document.getElementById('showAddForm').style.display = 'none';
</script>
<?php endif; ?>

<?php
bottom();
