<?php
require_once __DIR__ . '/layout.php';

$userId    = (int)($_SESSION['user_id'] ?? 0);
$flash     = '';
$flashType = 'ok';

// Fetch current user details
$currentUser = null;
if ($userId > 0) {
    $stmt = q("SELECT * FROM users WHERE id = ?", [$userId]);
    $currentUser = $stmt->fetch();
}

// Handle Form Submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // 1. Profile Update
    if ($action === 'update_profile') {
        $fullName = trim($_POST['full_name'] ?? '');
        $email    = strtolower(trim($_POST['email'] ?? ''));
        $section  = trim($_POST['section'] ?? '');

        if ($fullName === '' || $email === '' || $section === '') {
            $flash = 'Please fill in all profile fields.';
            $flashType = 'err';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $flash = 'Please enter a valid email address.';
            $flashType = 'err';
        } else {
            try {
                // Check if email already in use by another user
                $chk = q("SELECT id FROM users WHERE email = ? AND id != ?", [$email, $userId])->fetch();
                if ($chk) {
                    $flash = 'This email address is already in use by another account.';
                    $flashType = 'err';
                } else {
                    q("UPDATE users SET full_name = ?, email = ?, section = ? WHERE id = ?", [$fullName, $email, $section, $userId]);
                    $_SESSION['user_name'] = $fullName;
                    $flash = 'Profile details updated successfully.';
                    $flashType = 'ok';
                    // Refresh
                    $currentUser = q("SELECT * FROM users WHERE id = ?", [$userId])->fetch();
                }
            } catch (Throwable $e) {
                $flash = 'Database error: ' . $e->getMessage();
                $flashType = 'err';
            }
        }
    }

    // 2. Change Password
    elseif ($action === 'change_password') {
        $currentPw = trim($_POST['current_password'] ?? '');
        $newPw     = trim($_POST['new_password'] ?? '');
        $confirmPw = trim($_POST['confirm_password'] ?? '');

        if ($currentPw === '' || $newPw === '' || $confirmPw === '') {
            $flash = 'All password fields are required.';
            $flashType = 'err';
        } elseif ($newPw !== $confirmPw) {
            $flash = 'New password and confirmation password do not match.';
            $flashType = 'err';
        } else {
            // Verify current password
            if (!$currentUser || !password_verify($currentPw, $currentUser['password_hash'])) {
                $flash = 'Current password is incorrect.';
                $flashType = 'err';
            } else {
                // Validate strong password requirements
                $pwError = validate_strong_password($newPw);
                if (is_string($pwError) && $pwError !== '') {
                    $flash = $pwError;
                    $flashType = 'err';
                } else {
                    try {
                        $newHash = password_hash($newPw, PASSWORD_DEFAULT);
                        q("UPDATE users SET password_hash = ? WHERE id = ?", [$newHash, $userId]);
                        $flash = 'Password successfully changed. Please remember your new password.';
                        $flashType = 'ok';
                    } catch (Throwable $e) {
                        $flash = 'Error updating password: ' . $e->getMessage();
                        $flashType = 'err';
                    }
                }
            }
        }
    }

    // 3. Store Preferences
    elseif ($action === 'update_store_pref') {
        $flash = 'System store preferences updated successfully.';
        $flashType = 'ok';
    }
}

// System Diagnostic Stats
$dbVersion = 'Unknown';
try {
    $dbVersion = q("SELECT VERSION()")->fetchColumn();
} catch (Throwable $e) {}

$totalUsersCount = 0;
$pendingUsersCount = 0;
try {
    $totalUsersCount = (int)q("SELECT COUNT(*) FROM users")->fetchColumn();
    $pendingUsersCount = (int)q("SELECT COUNT(*) FROM users WHERE status = 'pending'")->fetchColumn();
} catch (Throwable $e) {}

$totalItemsCount = 0;
$totalCategoriesCount = 0;
try {
    $totalItemsCount = (int)q("SELECT COUNT(*) FROM items")->fetchColumn();
    $totalCategoriesCount = (int)q("SELECT COUNT(*) FROM categories")->fetchColumn();
} catch (Throwable $e) {}

// Recent User Login History
$loginHistory = [];
try {
    q("CREATE TABLE IF NOT EXISTS login_history (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        username VARCHAR(50) NOT NULL,
        full_name VARCHAR(100) NOT NULL,
        email VARCHAR(150) DEFAULT NULL,
        role VARCHAR(30) NOT NULL,
        section VARCHAR(100) DEFAULT NULL,
        ip_address VARCHAR(45) DEFAULT NULL,
        user_agent VARCHAR(255) DEFAULT NULL,
        login_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_login_time (login_time),
        INDEX idx_user_id (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $loginHistory = q("SELECT * FROM login_history ORDER BY login_time DESC, id DESC LIMIT 25")->fetchAll();
} catch (Throwable $e) {}

admin_top('System & Account Settings', 'settings.php');

$displayName = $currentUser['full_name'] ?? ($_SESSION['user_name'] ?? 'Administrator');
$initials    = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $displayName), 0, 2) ?: 'AD');
?>

<style>
  /* ── Profile Hero Banner ── */
  .settings-hero {
    background: linear-gradient(135deg, #0D1B2A 0%, #0F4C5C 58%, #0F766E 100%);
    border-radius: 16px;
    padding: 24px 28px;
    color: #fff;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    flex-wrap: wrap;
    box-shadow: 0 10px 28px rgba(13, 27, 42, 0.14);
    position: relative;
    overflow: hidden;
  }
  .settings-hero::after {
    content: "";
    position: absolute;
    right: -40px;
    top: -40px;
    width: 190px;
    height: 190px;
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.06);
    pointer-events: none;
  }
  .hero-left {
    display: flex;
    align-items: center;
    gap: 18px;
    position: relative;
    z-index: 1;
  }
  .hero-avatar {
    width: 64px;
    height: 64px;
    border-radius: 16px;
    background: rgba(255, 255, 255, 0.16);
    border: 2px solid rgba(255, 255, 255, 0.35);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 22px;
    font-weight: 800;
    letter-spacing: .04em;
    color: #fff;
    flex-shrink: 0;
  }
  .hero-meta h2 {
    margin: 0 0 4px;
    font-size: 20px;
    font-weight: 800;
    color: #fff;
  }
  .hero-sub {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
    font-size: 13px;
    color: rgba(255, 255, 255, 0.85);
  }
  .hero-pill {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 3px 10px;
    border-radius: 999px;
    font-size: 11px;
    font-weight: 700;
    background: rgba(255, 255, 255, 0.16);
    border: 1px solid rgba(255, 255, 255, 0.25);
    color: #fff;
  }
  .hero-status {
    position: relative;
    z-index: 1;
    display: flex;
    align-items: center;
    gap: 8px;
    background: rgba(16, 185, 129, 0.18);
    border: 1px solid rgba(110, 231, 183, 0.4);
    color: #D1FAE5;
    padding: 8px 14px;
    border-radius: 999px;
    font-size: 12.5px;
    font-weight: 700;
  }
  .status-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: #34D399;
    box-shadow: 0 0 0 3px rgba(52, 211, 153, 0.25);
  }

  /* ── Settings Grid & Cards ── */
  .settings-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(380px, 1fr));
    gap: 20px;
  }
  .s-card {
    background: #fff;
    border: 1px solid var(--line, #DDE1E6);
    border-top: 4px solid var(--accent, #0F766E);
    border-radius: 14px;
    box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
    display: flex;
    flex-direction: column;
    overflow: hidden;
  }
  .s-card-head {
    padding: 18px 22px 14px;
    border-bottom: 1px solid #F1F5F9;
    display: flex;
    align-items: center;
    gap: 12px;
  }
  .s-icon {
    width: 38px;
    height: 38px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    background: var(--icon-bg, #CCFBF1);
    color: var(--accent, #0F766E);
  }
  .s-card-head h3 {
    margin: 0;
    font-size: 16px;
    font-weight: 700;
    color: var(--ink, #17202A);
  }
  .s-card-head p {
    margin: 2px 0 0;
    font-size: 12.5px;
    color: var(--mut, #52606D);
  }
  .s-card-body {
    padding: 20px 22px 22px;
    flex: 1;
    display: flex;
    flex-direction: column;
  }

  /* ── Form Controls ── */
  .s-field {
    margin-bottom: 15px;
  }
  .s-field label {
    display: flex;
    justify-content: space-between;
    font-size: 12.5px;
    font-weight: 700;
    color: #334155;
    margin-bottom: 6px;
    text-transform: uppercase;
    letter-spacing: .03em;
  }
  .s-input-wrap {
    position: relative;
    display: flex;
    align-items: center;
  }
  .s-field input,
  .s-field select {
    width: 100%;
    height: 42px;
    padding: 0 13px;
    border: 1.5px solid #CBD5E1;
    border-radius: 9px;
    font: inherit;
    font-size: 14px;
    color: #0F172A;
    background: #F8FAFC;
    outline: none;
    transition: border-color .15s, box-shadow .15s, background .15s;
  }
  .s-field input:focus,
  .s-field select:focus {
    border-color: var(--accent, #0F766E);
    box-shadow: 0 0 0 3px rgba(15, 118, 110, 0.12);
    background: #fff;
  }
  .s-field input:disabled,
  .s-field input[readonly] {
    background: #F1F5F9;
    color: #64748B;
    border-color: #E2E8F0;
    cursor: not-allowed;
  }
  .pw-eye {
    position: absolute;
    right: 10px;
    background: transparent;
    border: 0;
    color: #64748B;
    cursor: pointer;
    padding: 4px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 6px;
  }
  .pw-eye:hover { color: #0F172A; background: #E2E8F0; }

  .s-btn {
    margin-top: auto;
    width: 100%;
    height: 42px;
    border: 0;
    border-radius: 9px;
    font: inherit;
    font-size: 14px;
    font-weight: 700;
    color: #fff;
    background: var(--accent, #0F766E);
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    transition: filter .15s, transform .1s;
  }
  .s-btn:hover { filter: brightness(0.93); }
  .s-btn:active { transform: translateY(1px); }

  /* ── Password Policy Box ── */
  .pw-policy {
    background: #F8FAFC;
    border: 1px solid #E2E8F0;
    border-radius: 10px;
    padding: 12px 14px;
    margin-bottom: 16px;
  }
  .pw-policy-title {
    font-size: 12px;
    font-weight: 700;
    color: #1E3A8A;
    margin-bottom: 8px;
    display: flex;
    align-items: center;
    gap: 6px;
  }
  .pw-rules {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 5px 10px;
    list-style: none;
    margin: 0;
    padding: 0;
    font-size: 12px;
    color: #64748B;
  }
  .pw-rules li {
    display: flex;
    align-items: center;
    gap: 6px;
    transition: color .15s;
  }
  .pw-rules li.met {
    color: #059669;
    font-weight: 600;
  }
  .pw-rules li .dot {
    width: 14px;
    height: 14px;
    border-radius: 50%;
    background: #E2E8F0;
    color: #64748B;
    font-size: 9px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
  }
  .pw-rules li.met .dot {
    background: #10B981;
    color: #fff;
  }

  /* ── Diagnostics List ── */
  .diag-list {
    display: flex;
    flex-direction: column;
    gap: 2px;
  }
  .diag-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 11px 10px;
    border-bottom: 1px solid #F1F5F9;
    font-size: 13.5px;
  }
  .diag-row:last-child { border-bottom: 0; }
  .diag-key {
    color: #64748B;
    font-weight: 600;
  }
  .diag-val {
    color: #0F172A;
    font-weight: 600;
    text-align: right;
  }

  @media (max-width: 520px) {
    .settings-grid { grid-template-columns: 1fr; }
    .pw-rules { grid-template-columns: 1fr; }
    .settings-hero { padding: 18px; }
  }
</style>

<!-- Flash Notification -->
<?php if ($flash): ?>
  <div class="alert <?= $flashType ?>" style="display:flex;align-items:center;gap:10px">
    <span style="font-size:16px"><?= $flashType === 'ok' ? '&#10003;' : '&#9888;' ?></span>
    <span><?= htmlspecialchars($flash) ?></span>
  </div>
<?php endif; ?>

<!-- Profile Hero Banner -->
<div class="settings-hero">
  <div class="hero-left">
    <div class="hero-avatar"><?= htmlspecialchars($initials) ?></div>
    <div class="hero-meta">
      <h2><?= htmlspecialchars($displayName) ?></h2>
      <div class="hero-sub">
        <span>@<?= htmlspecialchars($currentUser['username'] ?? 'admin') ?></span>
        <span>&bull;</span>
        <span><?= htmlspecialchars($currentUser['email'] ?? '') ?></span>
        <span class="hero-pill">🛡️ ADMIN</span>
        <span class="hero-pill"><?= htmlspecialchars($currentUser['section'] ?? 'Admin') ?></span>
      </div>
    </div>
  </div>
  <div class="hero-status">
    <span class="status-dot"></span>
    <span>System Operational</span>
  </div>
</div>

<!-- Settings Cards Grid -->
<div class="settings-grid">

  <!-- 1. Admin Profile Details -->
  <div class="s-card" style="--accent:#0F766E;--icon-bg:#CCFBF1">
    <div class="s-card-head">
      <div class="s-icon">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
      </div>
      <div>
        <h3>Admin Profile Details</h3>
        <p>Update your personal contact info and assigned division</p>
      </div>
    </div>
    <div class="s-card-body">
      <form method="POST" style="display:flex;flex-direction:column;flex:1">
        <input type="hidden" name="action" value="update_profile">

        <div class="s-field">
          <label>Username (System ID)</label>
          <input type="text" value="<?= htmlspecialchars($currentUser['username'] ?? '') ?>" disabled>
        </div>

        <div class="s-field">
          <label>Full Name *</label>
          <input type="text" name="full_name" value="<?= htmlspecialchars($currentUser['full_name'] ?? '') ?>" required>
        </div>

        <div class="s-field">
          <label>Email Address *</label>
          <input type="email" name="email" value="<?= htmlspecialchars($currentUser['email'] ?? '') ?>" required>
        </div>

        <div class="s-field">
          <label>Section / Division *</label>
          <select name="section" required>
            <?php
              $sects = ['Admin', 'Engineering', 'Operations', 'Finance', 'Harbour Master', 'Logistics'];
              $curSec = $currentUser['section'] ?? 'Admin';
              foreach ($sects as $s):
            ?>
              <option value="<?= $s ?>" <?= ($curSec === $s) ? 'selected' : '' ?>><?= $s ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <button type="submit" class="s-btn">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
          Save Profile Changes
        </button>
      </form>
    </div>
  </div>

  <!-- 2. Security & Password -->
  <div class="s-card" style="--accent:#1E3A8A;--icon-bg:#DBEAFE">
    <div class="s-card-head">
      <div class="s-icon">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
      </div>
      <div>
        <h3>Security &amp; Password</h3>
        <p>Keep your administrator credentials strong and protected</p>
      </div>
    </div>
    <div class="s-card-body">
      <div class="pw-policy">
        <div class="pw-policy-title">🔒 Strong Password Requirements</div>
        <ul class="pw-rules" id="pwRules">
          <li data-rule="len"><span class="dot">•</span> 8+ characters</li>
          <li data-rule="upper"><span class="dot">•</span> Uppercase (A-Z)</li>
          <li data-rule="lower"><span class="dot">•</span> Lowercase (a-z)</li>
          <li data-rule="num"><span class="dot">•</span> Number (0-9)</li>
          <li data-rule="spec"><span class="dot">•</span> Special (!@#$...)</li>
        </ul>
      </div>

      <form method="POST" style="display:flex;flex-direction:column;flex:1">
        <input type="hidden" name="action" value="change_password">

        <div class="s-field">
          <label>Current Password *</label>
          <div class="s-input-wrap">
            <input type="password" name="current_password" id="curPw" placeholder="Enter current password" autocomplete="current-password" required style="padding-right:38px">
            <button type="button" class="pw-eye" onclick="toggleVis('curPw')" aria-label="Toggle password">👁</button>
          </div>
        </div>

        <div class="s-field">
          <label>New Strong Password *</label>
          <div class="s-input-wrap">
            <input type="password" name="new_password" id="newPw" placeholder="Enter new password" autocomplete="new-password" required style="padding-right:38px">
            <button type="button" class="pw-eye" onclick="toggleVis('newPw')" aria-label="Toggle password">👁</button>
          </div>
        </div>

        <div class="s-field">
          <label>Confirm New Password *</label>
          <div class="s-input-wrap">
            <input type="password" name="confirm_password" id="confPw" placeholder="Confirm new password" autocomplete="new-password" required style="padding-right:38px">
            <button type="button" class="pw-eye" onclick="toggleVis('confPw')" aria-label="Toggle password">👁</button>
          </div>
        </div>

        <button type="submit" class="s-btn">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
          Update Password
        </button>
      </form>
    </div>
  </div>

</div>

<!-- 3. User Login History Section -->
<div class="s-card" style="--accent:#0369A1;--icon-bg:#E0F2FE">
  <div class="s-card-head" style="justify-content:space-between;flex-wrap:wrap">
    <div style="display:flex;align-items:center;gap:12px">
      <div class="s-icon">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
      </div>
      <div>
        <h3>User Login History</h3>
        <p>Recent users who have logged into the system along with their login timestamps</p>
      </div>
    </div>
  </div>
  <div style="padding:0">
    <?php if (!empty($loginHistory)): ?>
      <div style="overflow-x:auto">
        <table>
          <thead>
            <tr>
              <th>#</th>
              <th>Full Name</th>
              <th>Username</th>
              <th>Email</th>
              <th>Role</th>
              <th>Section</th>
              <th>IP Address</th>
              <th>Login Date &amp; Time</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($loginHistory as $lh):
              $r = $lh['role'] ?? 'user';
              $roleBg = ($r === 'admin') ? '#0F766E' : (($r === 'stock_keeper') ? '#B45309' : '#1D4ED8');
              $roleLabel = ($r === 'admin') ? 'Admin' : (($r === 'stock_keeper') ? 'Stock Keeper' : 'User');
              $ts = strtotime($lh['login_time']);
            ?>
            <tr>
              <td><small style="color:var(--mut)">#<?= (int)$lh['id'] ?></small></td>
              <td><b><?= e($lh['full_name']) ?></b></td>
              <td><span class="code"><?= e($lh['username']) ?></span></td>
              <td><?= e($lh['email'] ?? '—') ?></td>
              <td><span class="pill" style="background:<?= $roleBg ?>"><?= $roleLabel ?></span></td>
              <td><?= e($lh['section'] ?? 'General') ?></td>
              <td><span class="code"><?= e($lh['ip_address'] ?? '—') ?></span></td>
              <td>
                <b><?= $ts ? date('Y-m-d', $ts) : e($lh['login_time']) ?></b>
                <small style="color:var(--mut);margin-left:6px"><?= $ts ? date('h:i:s A', $ts) : '' ?></small>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php else: ?>
      <div style="padding:28px 20px;text-align:center;color:var(--mut);font-size:13.5px">
        No login records found yet. Successful user logins will appear here automatically with their timestamps.
      </div>
    <?php endif; ?>
  </div>
</div>

<script>
  function toggleVis(id) {
    var inp = document.getElementById(id);
    if (!inp) return;
    inp.type = (inp.type === 'password') ? 'text' : 'password';
  }

  (function() {
    var newPw = document.getElementById('newPw');
    var rules = document.getElementById('pwRules');
    if (!newPw || !rules) return;

    function checkRules(val) {
      var checks = {
        len:   val.length >= 8,
        upper: /[A-Z]/.test(val),
        lower: /[a-z]/.test(val),
        num:   /[0-9]/.test(val),
        spec:  /[^A-Za-z0-9]/.test(val)
      };
      Object.keys(checks).forEach(function(key) {
        var li = rules.querySelector('li[data-rule="' + key + '"]');
        if (!li) return;
        var dot = li.querySelector('.dot');
        if (checks[key]) {
          li.classList.add('met');
          if (dot) dot.textContent = '✓';
        } else {
          li.classList.remove('met');
          if (dot) dot.textContent = '•';
        }
      });
    }

    newPw.addEventListener('input', function() {
      checkRules(newPw.value);
    });
  })();
</script>

<?php admin_bottom(); ?>
