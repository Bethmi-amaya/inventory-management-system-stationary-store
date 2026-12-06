<?php
require_once __DIR__ . '/layout.php';

// ── POST handler ─────────────────────────────────────────────────────────────
$flash = '';
$flashType = 'ok';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a  = $_POST['a']  ?? '';
    $id = (int)($_POST['id'] ?? 0);

    if ($id > 0) {
        try {
            if ($a === 'approve') {
                $role = $_POST['role'] ?? 'user';
                if (!in_array($role, ['user', 'stock_keeper', 'admin'], true)) $role = 'user';
                q("UPDATE users SET status='approved', role=? WHERE id=? AND role != 'admin'", [$role, $id]);
                $roleLbl = ($role === 'user') ? 'Standard User (Read-Only)' : (($role === 'stock_keeper') ? 'Stock Keeper' : 'Administrator');
                $flash = "✅ User approved and assigned as $roleLbl.";
            } elseif ($a === 'change_role') {
                $role = $_POST['role'] ?? 'user';
                if (!in_array($role, ['user', 'stock_keeper', 'admin'], true)) $role = 'user';
                q("UPDATE users SET role=? WHERE id=? AND role != 'admin'", [$role, $id]);
                $flash = "✅ User role updated.";
            } elseif ($a === 'reject') {
                q("UPDATE users SET status='rejected' WHERE id=? AND role != 'admin'", [$id]);
                $flash = '⛔ User has been rejected.';
            } elseif ($a === 'delete') {
                q("DELETE FROM users WHERE id=? AND role != 'admin'", [$id]);
                $flash = '🗑️ User deleted successfully.';
            } elseif ($a === 'reset_pending') {
                q("UPDATE users SET status='pending' WHERE id=? AND role != 'admin'", [$id]);
                $flash = '🔄 User status reset to pending.';
            } else {
                $flash = 'Unknown action.';
                $flashType = 'err';
            }
        } catch (Throwable $e) {
            $flash = 'DB error: ' . $e->getMessage();
            $flashType = 'err';
        }
    } else {
        $flash = 'Invalid user ID.';
        $flashType = 'err';
    }
}

// ── Fetch all users ───────────────────────────────────────────────────────────
$pending  = q("SELECT * FROM users WHERE status='pending'  ORDER BY created_at DESC")->fetchAll();
$approved = q("SELECT * FROM users WHERE status='approved' ORDER BY created_at DESC")->fetchAll();
$rejected = q("SELECT * FROM users WHERE status='rejected' ORDER BY created_at DESC")->fetchAll();
$total    = count($pending) + count($approved) + count($rejected);

// ── Render ────────────────────────────────────────────────────────────────────
admin_top('User Approvals', 'users.php');
?>

<style>
  /* ── Extra styles for this page ── */
  .user-tabs { display:flex; gap:4px; flex-wrap:wrap; }
  .tab-btn {
    padding:8px 18px; border-radius:8px; border:1px solid var(--line);
    background:#fff; font-weight:600; font-size:13.5px; cursor:pointer;
    color:var(--mut); transition:all .14s;
  }
  .tab-btn:hover { background:var(--bg); }
  .tab-btn.active { background:var(--port); color:#fff; border-color:var(--port); }
  .tab-pane { display:none; }
  .tab-pane.show { display:block; }

  /* Role badge */
  .rbadge {
    display:inline-block; padding:2px 9px; border-radius:999px;
    font-size:11.5px; font-weight:700;
  }
  .rbadge.admin    { background:#EDE9FE; color:#5B21B6; }
  .rbadge.sk       { background:#D1FAE5; color:#065F46; }
  .rbadge.user     { background:#E0F2FE; color:#0369A1; }

  /* Status badge */
  .sbadge {
    display:inline-block; padding:2px 10px; border-radius:999px;
    font-size:11.5px; font-weight:700;
  }
  .sbadge.pending  { background:#FEF3C7; color:#92400E; }
  .sbadge.approved { background:#D1FAE5; color:#065F46; }
  .sbadge.rejected { background:#FEE2E2; color:#991B1B; }

  /* Action row */
  .act-row { display:flex; gap:6px; flex-wrap:wrap; }

  /* Approve / Reject inline forms */
  .form-inline { display:inline; }

  /* Empty state */
  .empty-row td { text-align:center; color:var(--mut); padding:28px !important; }

  /* Stat summary cards */
  .user-stats { display:grid; grid-template-columns:repeat(auto-fit,minmax(150px,1fr)); gap:12px; margin-bottom:4px; }
  .ustat { background:#fff; border:1px solid var(--line); border-radius:12px; padding:14px 16px; border-top:4px solid var(--c,#0F766E); }
  .ustat small { color:var(--mut); font-size:12.5px; }
  .ustat .num  { font-size:28px; font-weight:700; color:var(--c,#0F766E); }
</style>

<?php if ($flash): ?>
  <div class="alert <?= $flashType ?>">
    <?= htmlspecialchars($flash) ?>
  </div>
<?php endif; ?>

<!-- ── Summary stats ── -->
<div class="user-stats">
  <div class="ustat" style="--c:#B45309">
    <small>Pending</small>
    <div class="num"><?= count($pending) ?></div>
  </div>
  <div class="ustat" style="--c:#0F766E">
    <small>Approved</small>
    <div class="num"><?= count($approved) ?></div>
  </div>
  <div class="ustat" style="--c:#B42318">
    <small>Rejected</small>
    <div class="num"><?= count($rejected) ?></div>
  </div>
  <div class="ustat" style="--c:#1D4ED8">
    <small>Total Users</small>
    <div class="num"><?= $total ?></div>
  </div>
</div>

<!-- ── Tab buttons ── -->
<div class="box">
  <div class="box-head">
    <div class="user-tabs">
      <button class="tab-btn active" onclick="switchTab('pending',this)">
        ⏳ Pending
        <?php if (count($pending) > 0): ?>
          <span style="background:#B45309;color:#fff;border-radius:999px;padding:1px 7px;font-size:11px;margin-left:4px"><?= count($pending) ?></span>
        <?php endif; ?>
      </button>
      <button class="tab-btn" onclick="switchTab('approved',this)">✅ Approved (<?= count($approved) ?>)</button>
      <button class="tab-btn" onclick="switchTab('rejected',this)">⛔ Rejected (<?= count($rejected) ?>)</button>
    </div>
  </div>

  <!-- ── PENDING tab ── -->
  <div id="tab-pending" class="tab-pane show">
    <table>
      <thead>
        <tr>
          <th>#</th>
          <th>Full Name</th>
          <th>Username</th>
          <th>Email</th>
          <th>Section</th>
          <th>Registered</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($pending)): ?>
          <tr class="empty-row"><td colspan="7">🎉 No pending users — all caught up!</td></tr>
        <?php else: ?>
          <?php foreach ($pending as $i => $u): ?>
          <tr>
            <td><?= $i + 1 ?></td>
            <td><b><?= htmlspecialchars($u['full_name']) ?></b></td>
            <td><span class="code"><?= htmlspecialchars($u['username']) ?></span></td>
            <td><?= htmlspecialchars($u['email']) ?></td>
            <td><?= htmlspecialchars($u['section'] ?? '—') ?></td>
            <td style="color:var(--mut);font-size:13px"><?= date('d M Y', strtotime($u['created_at'])) ?></td>
            <td>
              <div class="act-row" style="align-items:center">
                <form class="form-inline" method="post" style="display:inline-flex;align-items:center;gap:4px">
                  <input type="hidden" name="a" value="approve">
                  <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                  <select name="role" style="font-size:12px;padding:3px 6px;height:30px;border-radius:6px;border:1px solid var(--line)">
                    <option value="user" selected>User (Read-only)</option>
                    <option value="stock_keeper">Stock Keeper</option>
                    <option value="admin">Administrator</option>
                  </select>
                  <button class="btn btn-sm" style="background:#0F766E" title="Approve with selected role">
                    ✅ Approve
                  </button>
                </form>
                <form class="form-inline" method="post">
                  <input type="hidden" name="a" value="reject">
                  <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                  <button class="btn btn-sm" style="background:#B42318" title="Reject this user"
                    onclick="return confirm('Reject <?= htmlspecialchars($u['full_name'], ENT_QUOTES) ?>?')">
                    ⛔ Reject
                  </button>
                </form>
                <form class="form-inline" method="post">
                  <input type="hidden" name="a" value="delete">
                  <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                  <button class="btn btn-sm" style="background:#6B7280" title="Delete permanently"
                    onclick="return confirm('Permanently delete <?= htmlspecialchars($u['full_name'], ENT_QUOTES) ?>?')">
                    🗑️
                  </button>
                </form>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <!-- ── APPROVED tab ── -->
  <div id="tab-approved" class="tab-pane">
    <table>
      <thead>
        <tr>
          <th>#</th>
          <th>Full Name</th>
          <th>Username</th>
          <th>Email</th>
          <th>Section</th>
          <th>Role</th>
          <th>Registered</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($approved)): ?>
          <tr class="empty-row"><td colspan="8">No approved users yet.</td></tr>
        <?php else: ?>
          <?php foreach ($approved as $i => $u): ?>
          <tr>
            <td><?= $i + 1 ?></td>
            <td><b><?= htmlspecialchars($u['full_name']) ?></b></td>
            <td><span class="code"><?= htmlspecialchars($u['username']) ?></span></td>
            <td><?= htmlspecialchars($u['email']) ?></td>
            <td><?= htmlspecialchars($u['section'] ?? '—') ?></td>
            <td>
              <?php if ($u['role'] === 'admin'): ?>
                <span class="rbadge admin">Admin</span>
              <?php else: ?>
                <form class="form-inline" method="post" style="display:inline-flex;align-items:center;gap:4px">
                  <input type="hidden" name="a" value="change_role">
                  <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                  <select name="role" onchange="this.form.submit()" style="font-size:11.5px;padding:2px 6px;height:26px;border-radius:6px;border:1px solid var(--line);font-weight:600">
                    <option value="user" <?= $u['role']==='user'?'selected':'' ?>>User (Read-only)</option>
                    <option value="stock_keeper" <?= $u['role']==='stock_keeper'?'selected':'' ?>>Stock Keeper</option>
                  </select>
                </form>
              <?php endif; ?>
            </td>
            <td style="color:var(--mut);font-size:13px"><?= date('d M Y', strtotime($u['created_at'])) ?></td>
            <td>
              <?php if ($u['role'] !== 'admin'): ?>
              <div class="act-row">
                <form class="form-inline" method="post">
                  <input type="hidden" name="a" value="reject">
                  <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                  <button class="btn btn-sm" style="background:#B45309" title="Revoke approval"
                    onclick="return confirm('Revoke approval for <?= htmlspecialchars($u['full_name'], ENT_QUOTES) ?>?')">
                    ↩ Revoke
                  </button>
                </form>
                <form class="form-inline" method="post">
                  <input type="hidden" name="a" value="delete">
                  <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                  <button class="btn btn-sm" style="background:#6B7280"
                    onclick="return confirm('Permanently delete <?= htmlspecialchars($u['full_name'], ENT_QUOTES) ?>?')">
                    🗑️
                  </button>
                </form>
              </div>
              <?php else: ?>
                <span style="color:var(--mut);font-size:12px">— protected —</span>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <!-- ── REJECTED tab ── -->
  <div id="tab-rejected" class="tab-pane">
    <table>
      <thead>
        <tr>
          <th>#</th>
          <th>Full Name</th>
          <th>Username</th>
          <th>Email</th>
          <th>Section</th>
          <th>Registered</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($rejected)): ?>
          <tr class="empty-row"><td colspan="7">No rejected users.</td></tr>
        <?php else: ?>
          <?php foreach ($rejected as $i => $u): ?>
          <tr>
            <td><?= $i + 1 ?></td>
            <td><b><?= htmlspecialchars($u['full_name']) ?></b></td>
            <td><span class="code"><?= htmlspecialchars($u['username']) ?></span></td>
            <td><?= htmlspecialchars($u['email']) ?></td>
            <td><?= htmlspecialchars($u['section'] ?? '—') ?></td>
            <td style="color:var(--mut);font-size:13px"><?= date('d M Y', strtotime($u['created_at'])) ?></td>
            <td>
              <div class="act-row" style="align-items:center">
                <form class="form-inline" method="post" style="display:inline-flex;align-items:center;gap:4px">
                  <input type="hidden" name="a" value="approve">
                  <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                  <select name="role" style="font-size:12px;padding:3px 6px;height:30px;border-radius:6px;border:1px solid var(--line)">
                    <option value="user" selected>User (Read-only)</option>
                    <option value="stock_keeper">Stock Keeper</option>
                  </select>
                  <button class="btn btn-sm" style="background:#0F766E">
                    ✅ Approve
                  </button>
                </form>
                <form class="form-inline" method="post">
                  <input type="hidden" name="a" value="reset_pending">
                  <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                  <button class="btn btn-sm" style="background:#1D4ED8"
                    onclick="return confirm('Reset <?= htmlspecialchars($u['full_name'], ENT_QUOTES) ?> back to pending?')">
                    🔄 Reconsider
                  </button>
                </form>
                <form class="form-inline" method="post">
                  <input type="hidden" name="a" value="delete">
                  <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                  <button class="btn btn-sm" style="background:#6B7280"
                    onclick="return confirm('Permanently delete <?= htmlspecialchars($u['full_name'], ENT_QUOTES) ?>?')">
                    🗑️
                  </button>
                </form>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

</div><!-- .box -->

<script>
function switchTab(name, btn) {
  // Hide all panes
  document.querySelectorAll('.tab-pane').forEach(function(p){ p.classList.remove('show'); });
  // Deactivate all buttons
  document.querySelectorAll('.tab-btn').forEach(function(b){ b.classList.remove('active'); });
  // Show target
  document.getElementById('tab-' + name).classList.add('show');
  btn.classList.add('active');
}

// Auto-open pending tab if there are pending users
window.addEventListener('DOMContentLoaded', function(){
  var pending = <?= count($pending) ?>;
  if (pending === 0) {
    // Default to approved tab if no pending
    var appBtn = document.querySelectorAll('.tab-btn')[1];
    if(appBtn) switchTab('approved', appBtn);
  }
});
</script>

<?php admin_bottom(); ?>
