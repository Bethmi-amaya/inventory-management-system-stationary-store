<?php
require_once __DIR__ . '/layout.php';

$userId    = (int)($_SESSION['user_id'] ?? 0);
$flash     = '';
$flashType = 'ok';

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

        if ($fullName === '' || $email === '') {
            $flash = 'Please fill in both name and email.';
            $flashType = 'err';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $flash = 'Please enter a valid email address.';
            $flashType = 'err';
        } else {
            try {
                $chk = q("SELECT id FROM users WHERE email = ? AND id != ?", [$email, $userId])->fetch();
                if ($chk) {
                    $flash = 'Email is already registered to another user.';
                    $flashType = 'err';
                } else {
                    q("UPDATE users SET full_name = ?, email = ? WHERE id = ?", [$fullName, $email, $userId]);
                    $_SESSION['user_name'] = $fullName;
                    $flash = 'Profile updated successfully.';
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
            $flash = 'New password and confirmation do not match.';
            $flashType = 'err';
        } else {
            if (!$currentUser || !password_verify($currentPw, $currentUser['password_hash'])) {
                $flash = 'Current password is incorrect.';
                $flashType = 'err';
            } else {
                $pwError = validate_strong_password($newPw);
                if (is_string($pwError) && $pwError !== '') {
                    $flash = $pwError;
                    $flashType = 'err';
                } else {
                    try {
                        $newHash = password_hash($newPw, PASSWORD_DEFAULT);
                        q("UPDATE users SET password_hash = ? WHERE id = ?", [$newHash, $userId]);
                        $flash = 'Password successfully updated.';
                    } catch (Throwable $e) {
                        $flash = 'Error updating password: ' . $e->getMessage();
                        $flashType = 'err';
                    }
                }
            }
        }
    }
}

top('Stock Keeper Settings', 'settings.php');
?>

<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:16px">
  <div>
    <p style="margin:0;color:#64748B;font-size:14px">Manage your account profile and security credentials.</p>
  </div>
</div>

<?php if ($flash): ?>
  <div class="box pad" style="margin-bottom:16px;background:<?= $flashType==='ok' ? '#ECFDF5' : '#FEF2F2' ?>;border-color:<?= $flashType==='ok' ? '#A7F3D0' : '#FECACA' ?>;color:<?= $flashType==='ok' ? '#065F46' : '#991B1B' ?>">
    <?= htmlspecialchars($flash) ?>
  </div>
<?php endif; ?>

<div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(340px,1fr));gap:20px">

  <!-- Profile Card -->
  <div class="box pad">
    <h3 style="margin:0 0 16px;font-size:17px;font-weight:700;color:#0F766E">My Profile</h3>
    <form method="POST">
      <input type="hidden" name="action" value="update_profile">
      
      <label>
        Username
        <input type="text" value="<?= htmlspecialchars($currentUser['username'] ?? '') ?>" disabled style="background:#F1F5F9;cursor:not-allowed">
      </label>

      <label>
        Full Name *
        <input type="text" name="full_name" value="<?= htmlspecialchars($currentUser['full_name'] ?? '') ?>" required>
      </label>

      <label>
        Email *
        <input type="email" name="email" value="<?= htmlspecialchars($currentUser['email'] ?? '') ?>" required>
      </label>

      <label>
        Assigned Role
        <input type="text" value="Stock Keeper" disabled style="background:#F1F5F9;cursor:not-allowed">
      </label>

      <button type="submit" class="btn" style="background:#0F766E;color:#fff;margin-top:8px">Save Profile</button>
    </form>
  </div>

  <!-- Password Card -->
  <div class="box pad">
    <h3 style="margin:0 0 16px;font-size:17px;font-weight:700;color:#1E3A8A">Security &amp; Password</h3>
    
    <div style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:8px;padding:12px;font-size:12px;color:#475569;margin-bottom:14px;line-height:1.5">
      🔒 <b>Password Rules:</b> Minimum 8 characters with at least 1 uppercase letter, 1 lowercase letter, 1 number, and 1 special symbol.
    </div>

    <form method="POST">
      <input type="hidden" name="action" value="change_password">

      <label>
        Current Password *
        <input type="password" name="current_password" required>
      </label>

      <label>
        New Password *
        <input type="password" name="new_password" required>
      </label>

      <label>
        Confirm Password *
        <input type="password" name="confirm_password" required>
      </label>

      <button type="submit" class="btn" style="background:#1E3A8A;color:#fff;margin-top:8px">Change Password</button>
    </form>
  </div>

</div>

<?php bottom(); ?>
