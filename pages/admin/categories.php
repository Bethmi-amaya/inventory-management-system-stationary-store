<?php
require_once __DIR__ . '/layout.php';

$msg = '';
$err = '';

// ── Handle Actions ────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a   = $_POST['a'] ?? '';
    $id  = (int)($_POST['id'] ?? 0);

    global $pdo;
    if (!$pdo) $pdo = db();

    try {
        if ($a === 'add' || $a === 'edit') {
            $name    = trim($_POST['name'] ?? '');
            $code    = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $_POST['code'] ?? ''));
            $desc    = trim($_POST['description'] ?? '');

            if ($name === '' || $code === '') {
                throw new Exception('Category Name and Category Code are required.');
            }

            // Check duplicate name or code
            $dup = q("SELECT id FROM categories WHERE (name = ? OR code = ?) AND id != ?", [$name, $code, $id])->fetch();
            if ($dup) {
                throw new Exception("Another category with name '$name' or code '$code' already exists.");
            }

            if ($id > 0) {
                q("UPDATE categories SET name=?, code=?, description=? WHERE id=?",
                  [$name, $code, $desc, $id]);
                $msg = "Category '$name' updated successfully.";
            } else {
                throw new Exception('Admins cannot add new categories. Only editing and deleting existing categories is permitted.');
            }
        } elseif ($a === 'del') {
            if ($id <= 0) throw new Exception('Invalid category ID.');
            
            $pdo->beginTransaction();
            // Delete associated stock entries, orders, and items
            q("DELETE se FROM stock_entries se JOIN items i ON i.id = se.item_id WHERE i.category_id = ?", [$id]);
            q("DELETE o  FROM orders o          JOIN items i ON i.id = o.item_id  WHERE i.category_id = ?", [$id]);
            q("DELETE FROM items WHERE category_id = ?", [$id]);
            q("DELETE FROM categories WHERE id = ?", [$id]);
            $pdo->commit();
            $msg = 'Category and all associated inventory records have been deleted.';
        }
    } catch (Exception $e) {
        if (isset($pdo) && $pdo && $pdo->inTransaction()) $pdo->rollBack();
        $err = $e->getMessage();
    }
}

// ── Fetch Categories Data ─────────────────────────────────────────────────────
$cats = q("SELECT c.*, 
                  COUNT(DISTINCT i.id) AS item_count, 
                  COALESCE(SUM(b.balance), 0) AS total_balance,
                  COALESCE((
                    SELECT SUM(sb.remaining_qty * sb.unit_price)
                    FROM stock_batches sb
                    JOIN items i2 ON i2.id = sb.item_id
                    WHERE i2.category_id = c.id AND sb.remaining_qty > 0
                  ), COALESCE(SUM(b.balance * b.rate), 0)) AS total_val
           FROM categories c
           LEFT JOIN items i ON i.category_id = c.id
           LEFT JOIN item_balances b ON b.id = i.id
           GROUP BY c.id, c.name, c.code, c.description, c.unit, c.default_reorder, c.color
           ORDER BY c.name ASC")->fetchAll();

$totalCats  = count($cats);
$totalItems = (int)q("SELECT COUNT(*) FROM items")->fetchColumn();
$grandVal   = array_sum(array_map(fn($c) => (float)$c['total_val'], $cats));

admin_top('Categories Management', 'categories.php');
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
  width: min(540px, 94vw); box-shadow: 0 24px 60px rgba(13,27,42,.22);
  position: relative; max-height: 90vh; overflow-y: auto;
}
.modal-title { font-size: 18px; font-weight: 700; margin: 0 0 18px; color: var(--ink); }
.modal-close {
  position: absolute; top: 16px; right: 18px;
  background: none; border: none; font-size: 20px;
  cursor: pointer; color: #52606D; line-height: 1;
}
.modal-close:hover { color: #B42318; }
.mrow { display: flex; gap: 14px; flex-wrap: wrap; margin-bottom: 12px; }
.mrow label { flex: 1; min-width: 180px; }
.modal-actions { display: flex; gap: 10px; justify-content: flex-end; margin-top: 20px; }
.btn-cancel {
  min-height: 42px; padding: 0 16px; border-radius: 8px;
  border: 1px solid #C3CAD2; background: #fff; color: #52606D;
  font-weight: 600; cursor: pointer; font-size: 14px;
}
.btn-cancel:hover { background: #F4F5F7; }
</style>

<?php if ($msg): ?>
  <div class="alert ok">&#10003; <?= e($msg) ?></div>
<?php endif; ?>
<?php if ($err): ?>
  <div class="alert err">&#10005; <?= e($err) ?></div>
<?php endif; ?>

<!-- ── SUMMARY STATS ── -->
<div class="stats" style="margin-bottom:18px">
  <div class="stat" style="--c:#0F766E">
    <small>Total Categories</small>
    <div class="num"><?= $totalCats ?></div>
  </div>
  <div class="stat" style="--c:#1D4ED8">
    <small>Categorized Items</small>
    <div class="num"><?= $totalItems ?></div>
  </div>
  <div class="stat" style="--c:#B45309">
    <small>Total Inventory Value</small>
    <div class="num" style="font-size:22px">Rs. <?= n($grandVal) ?></div>
  </div>
</div>

<!-- ── SEARCH BAR ── -->
<div class="box pad" style="margin-bottom:14px">
  <div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap">
    <input type="text" id="catSearch" placeholder="🔍 Search categories by code, name, or description..."
           oninput="filterCategories()"
           style="flex:1;min-width:240px;height:40px;padding:0 14px;border:1px solid #CBD5E1;border-radius:8px;font-size:14px">
    <button type="button" class="btn-cancel" onclick="document.getElementById('catSearch').value='';filterCategories();">Reset</button>
  </div>
</div>

<!-- ── CATEGORIES TABLE ── -->
<div class="box">
  <div class="box-head">
    <span>All Categories (<span id="catCount"><?= $totalCats ?></span>)</span>
    <small style="color:var(--mut);font-size:12.5px">Click "View Items" to filter inventory by category</small>
  </div>
  <div style="overflow-x:auto">
    <table id="catTable">
      <thead>
        <tr>
          <th style="width:100px">Code</th>
          <th>Category Name</th>
          <th>Description</th>
          <th>Default Unit</th>
          <th class="r">Items</th>
          <th class="r">Total Stock</th>
          <th class="r">Est. Value (Rs.)</th>
          <th class="r" style="min-width:180px">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($cats as $c): ?>
          <tr data-cat-row data-search="<?= e(strtolower($c['code'] . ' ' . $c['name'] . ' ' . ($c['description'] ?? ''))) ?>">
            <td>
              <span class="code" style="font-weight:800;letter-spacing:.05em"><?= e($c['code']) ?></span>
            </td>
            <td>
              <a href="inventory.php?cat=<?= urlencode($c['name']) ?>" style="color:var(--port);font-weight:700;text-decoration:none">
                <?= e($c['name']) ?>
              </a>
            </td>
            <td>
              <span style="color:var(--mut);font-size:13.5px"><?= e($c['description'] ?: '—') ?></span>
            </td>
            <td>
              <span class="pill" style="background:#E2E8F0;color:#334155"><?= e($c['unit']) ?></span>
            </td>
            <td class="r" style="font-weight:600">
              <?= (int)$c['item_count'] ?>
            </td>
            <td class="r" style="font-weight:700;color:#0F766E">
              <?= qty($c['total_balance']) ?> <small style="color:var(--mut);font-weight:400"><?= e($c['unit']) ?></small>
            </td>
            <td class="r" style="font-weight:700">
              <?= n($c['total_val']) ?>
            </td>
            <td class="r" style="white-space:nowrap">
              <a class="btn btn-sm" style="background:#1D4ED8" href="inventory.php?cat=<?= urlencode($c['name']) ?>" title="View items in this category">
                Items &rarr;
              </a>
              <button class="btn btn-sm" style="background:#0F766E"
                      onclick="openEditCategory(<?= htmlspecialchars(json_encode([
                        'id'              => (int)$c['id'],
                        'name'            => $c['name'],
                        'code'            => $c['code'],
                        'unit'            => $c['unit'],
                        'description'     => $c['description'] ?? '',
                        'default_reorder' => (int)$c['default_reorder'],
                      ]), ENT_QUOTES) ?>)">
                ✏️ Edit
              </button>
              <form method="post" style="display:inline"
                    onsubmit="return confirm('Delete category <?= e(addslashes($c['name'])) ?> and ALL its items and history? This cannot be undone!')">
                <input type="hidden" name="a"  value="del">
                <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                <button class="btn btn-sm" style="background:var(--red)">🗑️ Delete</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (empty($cats)): ?>
          <tr><td colspan="8" style="text-align:center;padding:28px;color:var(--mut)">No categories registered yet.</td></tr>
        <?php else: ?>
          <tr id="noCatMatchRow" style="display:none"><td colspan="8" style="text-align:center;padding:28px;color:var(--mut)">No categories match your search.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ═══════════════════ ADD / EDIT CATEGORY MODAL ═══════════════════ -->
<div class="modal-overlay" id="catModal">
  <div class="modal-box">
    <button class="modal-close" onclick="closeCatModal()">&times;</button>
    <p class="modal-title" id="modalTitle">+ Add New Category</p>
    <form method="post" id="catForm">
      <input type="hidden" name="a"  id="form_action" value="add">
      <input type="hidden" name="id" id="form_id"     value="0">

      <div class="mrow">
        <label>
          Category Name *
          <input type="text" name="name" id="cat_name" required placeholder="e.g. Stationery, Hardware" maxlength="100">
        </label>
        <label style="width:140px;flex:none">
          Code Prefix *
          <input type="text" name="code" id="cat_code" required placeholder="e.g. STA" maxlength="10"
                 oninput="this.value=this.value.replace(/[^A-Za-z0-9]/g,'').toUpperCase()"
                 style="font-family:ui-monospace,monospace;font-weight:700;letter-spacing:.05em">
        </label>
      </div>

      <div class="mrow">
        <label style="flex:1">
          Description (Optional)
          <input type="text" name="description" id="cat_desc" placeholder="Brief description of supplies in this category">
        </label>
      </div>

      <div class="modal-actions">
        <button type="button" class="btn-cancel" onclick="closeCatModal()">Cancel</button>
        <button type="submit" class="btn" style="background:#0F766E;min-width:140px" id="saveBtn">Save Category</button>
      </div>
    </form>
  </div>
</div>

<script>
function openAddForm() {
  document.getElementById('modalTitle').textContent = '+ Add New Category';
  document.getElementById('form_action').value = 'add';
  document.getElementById('form_id').value = '0';
  document.getElementById('cat_name').value = '';
  document.getElementById('cat_code').value = '';
  document.getElementById('cat_code').readOnly = false;
  document.getElementById('cat_desc').value = '';
  document.getElementById('saveBtn').textContent = 'Add Category';
  document.getElementById('catModal').classList.add('open');
  document.body.style.overflow = 'hidden';
}

function openEditCategory(c) {
  document.getElementById('modalTitle').textContent = '✏️ Edit Category: ' + c.name;
  document.getElementById('form_action').value = 'edit';
  document.getElementById('form_id').value = c.id;
  document.getElementById('cat_name').value = c.name;
  document.getElementById('cat_code').value = c.code;
  document.getElementById('cat_desc').value = c.description;
  document.getElementById('saveBtn').textContent = 'Save Changes';
  document.getElementById('catModal').classList.add('open');
  document.body.style.overflow = 'hidden';
}

function closeCatModal() {
  document.getElementById('catModal').classList.remove('open');
  document.body.style.overflow = '';
}

document.getElementById('catModal').addEventListener('click', function(e) {
  if (e.target === this) closeCatModal();
});
document.addEventListener('keydown', function(e) {
  if (e.key === 'Escape') closeCatModal();
});

function filterCategories() {
  const q = (document.getElementById('catSearch').value || '').trim().toLowerCase();
  const rows = document.querySelectorAll('#catTable tbody tr[data-cat-row]');
  let visible = 0;
  rows.forEach(tr => {
    const text = tr.getAttribute('data-search') || '';
    const match = !q || text.includes(q);
    tr.style.display = match ? '' : 'none';
    if (match) visible++;
  });
  document.getElementById('catCount').textContent = visible;
  const noMatchRow = document.getElementById('noCatMatchRow');
  if (noMatchRow) noMatchRow.style.display = (rows.length > 0 && visible === 0) ? '' : 'none';
}
</script>

<?php admin_bottom(); ?>
