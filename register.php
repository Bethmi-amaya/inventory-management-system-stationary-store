<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/includes/helpers.php';

// If already logged in, redirect directly to dashboard
if (isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true) {
    $role = $_SESSION['role'] ?? 'user';
    if ($role === 'admin') {
        header('Location: pages/admin/dashboard.php');
    } elseif ($role === 'stock_keeper') {
        header('Location: pages/stockkeeper/dashboard.php');
    } else {
        header('Location: pages/user/dashboard.php');
    }
    exit;
}

$err = '';
$fullName = '';
$username = '';
$email = '';
$section = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $fullName = trim($_POST['full_name'] ?? '');
    $username = strtolower(trim($_POST['username'] ?? ''));
    $email = strtolower(trim($_POST['email'] ?? ''));
    $section = trim($_POST['section'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $confirmPassword = trim($_POST['confirm_password'] ?? '');

    try {
        if ($fullName === '' || $username === '' || $email === '' || $password === '' || $section === '') {
            throw new Exception('Please fill in all required fields including Section.');
        }

        // Validate username format (letters, numbers, underscore, 3-30 chars)
        if (!preg_match('/^[a-z0-9_]{3,30}$/', $username)) {
            throw new Exception('Username must be 3-30 characters long and can only contain letters, numbers, and underscores.');
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new Exception('Please enter a valid email address.');
        }

        $pwError = validate_strong_password($password);
        if (is_string($pwError) && $pwError !== '') {
            throw new Exception($pwError);
        }

        if ($password !== $confirmPassword) {
            throw new Exception('Passwords do not match. Please verify your password.');
        }

        // Check if username already exists
        $userCheck = q("SELECT id FROM users WHERE username = ? LIMIT 1", [$username])->fetch();
        if ($userCheck) {
            throw new Exception("The username '$username' is already taken. Please choose another username.");
        }

        // Check if email already exists
        $emailCheck = q("SELECT id FROM users WHERE email = ? LIMIT 1", [$email])->fetch();
        if ($emailCheck) {
            throw new Exception("An account with the email '$email' already exists. Please log in or use another email.");
        }

        $pwHash = password_hash($password, PASSWORD_DEFAULT);

        // Insert new user with status = 'pending' and role = 'user'
        q("INSERT INTO users (full_name, username, email, section, role, status, password_hash) VALUES (?, ?, ?, ?, 'user', 'pending', ?)",
            [$fullName, $username, $email, $section, $pwHash]);

        $_SESSION['reg_success'] = true;
        $_SESSION['reg_user_name'] = $fullName;
        $_SESSION['reg_username_pending'] = $username;

        // Redirect to login page with registered flag
        header('Location: index.php?registered=1');
        exit;
    } catch (Exception $e) {
        $err = $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Ports Authority | Account Registration</title>
  <style>
    /* ── Base reset ── */
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

    body {
      font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 24px 16px;
      background: linear-gradient(135deg, #0D1B2A 0%, #0F4C5C 50%, #0D2B45 100%);
      position: relative;
      overflow-x: hidden;
    }

    /* Subtle animated background blobs */
    body::before, body::after {
      content: '';
      position: fixed;
      border-radius: 50%;
      filter: blur(80px);
      opacity: 0.18;
      pointer-events: none;
      animation: drift 12s ease-in-out infinite alternate;
    }
    body::before {
      width: 500px; height: 500px;
      background: #0F766E;
      top: -120px; left: -100px;
    }
    body::after {
      width: 420px; height: 420px;
      background: #1D4ED8;
      bottom: -120px; right: -80px;
      animation-delay: -6s;
    }
    @keyframes drift {
      from { transform: translate(0, 0) scale(1); }
      to   { transform: translate(30px, 20px) scale(1.08); }
    }

    /* ── Card shell ── */
    .reg-shell {
      width: 100%;
      max-width: 560px;
      position: relative;
      z-index: 1;
    }

    /* ── Top banner ── */
    .reg-banner {
      background: linear-gradient(135deg, #0F766E, #0e5c56);
      border-radius: 20px 20px 0 0;
      padding: 24px 32px 20px;
      display: flex;
      align-items: center;
      gap: 18px;
    }
    .reg-logo-wrap {
      width: 64px; height: 64px;
      border-radius: 14px;
      background: #fff;
      flex-shrink: 0;
      display: grid;
      place-items: center;
      box-shadow: 0 8px 20px rgba(0,0,0,0.25);
      padding: 6px;
    }
    .reg-logo-wrap img {
      width: 100%; height: 100%;
      object-fit: contain;
      border-radius: 8px;
    }
    .reg-banner-text { color: #fff; }
    .reg-banner-text .org {
      font-size: 10px;
      font-weight: 700;
      letter-spacing: 0.18em;
      text-transform: uppercase;
      color: rgba(255,255,255,0.65);
      margin-bottom: 3px;
    }
    .reg-banner-text h1 {
      font-size: 20px;
      font-weight: 800;
      line-height: 1.2;
      color: #fff;
    }
    .reg-banner-text p {
      font-size: 12.5px;
      color: rgba(255,255,255,0.72);
      margin-top: 3px;
    }

    /* ── Main card body ── */
    .reg-body {
      background: #fff;
      border-radius: 0 0 20px 20px;
      padding: 28px 32px 32px;
      box-shadow: 0 32px 64px rgba(0,0,0,0.3);
    }

    /* ── Approval notice ── */
    .notice-bar {
      display: flex;
      align-items: flex-start;
      gap: 10px;
      background: #EFF6FF;
      border: 1px solid #BFDBFE;
      border-left: 4px solid #3B82F6;
      border-radius: 10px;
      padding: 12px 14px;
      font-size: 13px;
      color: #1E3A8A;
      line-height: 1.5;
      margin-bottom: 22px;
    }
    .notice-icon {
      font-size: 16px;
      flex-shrink: 0;
      margin-top: 1px;
    }

    /* ── Error alert ── */
    .alert-error {
      display: flex;
      align-items: flex-start;
      gap: 10px;
      background: #FEF2F2;
      border: 1px solid #FECACA;
      border-left: 4px solid #EF4444;
      border-radius: 10px;
      padding: 12px 14px;
      font-size: 13.5px;
      color: #991B1B;
      margin-bottom: 20px;
      line-height: 1.4;
    }

    /* ── Section divider ── */
    .form-section-label {
      font-size: 11px;
      font-weight: 800;
      letter-spacing: 0.1em;
      text-transform: uppercase;
      color: #94A3B8;
      margin: 20px 0 12px;
      padding-bottom: 6px;
      border-bottom: 1px solid #F1F5F9;
    }
    .form-section-label:first-of-type { margin-top: 0; }

    /* ── Field grid ── */
    .form-grid {
      display: grid;
      gap: 14px;
    }
    .form-grid.cols-2 { grid-template-columns: 1fr 1fr; }

    /* ── Labels & inputs ── */
    .field {
      display: flex;
      flex-direction: column;
      gap: 5px;
    }
    .field-label {
      font-size: 12.5px;
      font-weight: 700;
      color: #374151;
      display: flex;
      align-items: center;
      gap: 4px;
    }
    .field-label .req { color: #EF4444; font-size: 13px; }

    .field-input {
      position: relative;
    }
    .field-input .icon {
      position: absolute;
      left: 13px;
      top: 50%;
      transform: translateY(-50%);
      color: #9CA3AF;
      font-size: 15px;
      pointer-events: none;
      line-height: 1;
    }
    .field-input input,
    .field-input select {
      width: 100%;
      height: 44px;
      padding: 0 14px 0 38px;
      border: 1.5px solid #E5E7EB;
      border-radius: 10px;
      font: inherit;
      font-size: 14px;
      color: #111827;
      background: #F9FAFB;
      transition: border-color .18s, box-shadow .18s, background .18s;
      outline: none;
      appearance: none;
    }
    .field-input input::placeholder { color: #CBD5E1; }
    .field-input input:focus,
    .field-input select:focus {
      border-color: #0F766E;
      background: #fff;
      box-shadow: 0 0 0 3px rgba(15, 118, 110, 0.12);
    }
    .field-input input.error-field {
      border-color: #EF4444;
      background: #FFF5F5;
    }

    /* Password toggle */
    .field-input .toggle-pw {
      position: absolute;
      right: 10px;
      top: 50%;
      transform: translateY(-50%);
      border: none;
      background: none;
      cursor: pointer;
      color: #9CA3AF;
      font-size: 15px;
      padding: 4px;
      border-radius: 6px;
      line-height: 1;
      transition: color .15s, background .15s;
    }
    .field-input .toggle-pw:hover { color: #0F766E; background: rgba(15,118,110,0.08); }
    .field-input input[type="password"],
    .field-input input[type="text"].has-toggle {
      padding-right: 40px;
    }

    /* Select arrow */
    .field-input .select-arrow {
      position: absolute;
      right: 12px;
      top: 50%;
      transform: translateY(-50%);
      pointer-events: none;
      color: #6B7280;
      font-size: 11px;
    }

    /* ── Submit button ── */
    .reg-submit {
      width: 100%;
      height: 48px;
      margin-top: 24px;
      border: none;
      border-radius: 12px;
      background: linear-gradient(135deg, #0F766E, #0D6460);
      color: #fff;
      font: inherit;
      font-size: 15px;
      font-weight: 700;
      cursor: pointer;
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      box-shadow: 0 8px 20px rgba(15, 118, 110, 0.35);
      transition: transform .15s, box-shadow .15s, opacity .15s;
      letter-spacing: 0.01em;
    }
    .reg-submit:hover  { transform: translateY(-2px); box-shadow: 0 12px 28px rgba(15,118,110,0.4); }
    .reg-submit:active { transform: translateY(0); opacity: .92; }

    /* ── Footer link ── */
    .reg-footer {
      text-align: center;
      margin-top: 20px;
      padding-top: 18px;
      border-top: 1px solid #F1F5F9;
      font-size: 13.5px;
      color: #6B7280;
    }
    .reg-footer a {
      color: #0F766E;
      font-weight: 700;
      text-decoration: none;
    }
    .reg-footer a:hover { text-decoration: underline; }

    /* ── Responsive ── */
    @media (max-width: 540px) {
      .reg-banner { padding: 20px; border-radius: 16px 16px 0 0; }
      .reg-body   { padding: 22px 20px 28px; border-radius: 0 0 16px 16px; }
      .form-grid.cols-2 { grid-template-columns: 1fr; }
    }
  </style>
</head>
<body>

<div class="reg-shell">

  <!-- ── Banner ── -->
  <div class="reg-banner">
    <div class="reg-logo-wrap">
      <img src="assets/images/logo.png" alt="Ports Authority Logo">
    </div>
    <div class="reg-banner-text">
      <div class="org">Sri Lanka Ports Authority</div>
      <h1>Create Account</h1>
      <p>Register for the Stationery &amp; Store System</p>
    </div>
  </div>

  <!-- ── Card body ── -->
  <div class="reg-body">

    <!-- Approval notice -->
    <div class="notice-bar">
      <span class="notice-icon">🔒</span>
      <span><strong>Approval Required:</strong> Your account will be <b>pending</b> until an Admin reviews and approves it. You may log in once approved.</span>
    </div>

    <!-- Error -->
    <?php if ($err): ?>
    <div class="alert-error">
      <span>⚠️</span>
      <span><?= htmlspecialchars($err) ?></span>
    </div>
    <?php endif; ?>

    <!-- Form -->
    <form method="POST" action="register.php" novalidate>

      <div class="form-section-label">Personal Information</div>

      <!-- Full Name -->
      <div class="form-grid" style="margin-bottom:14px">
        <div class="field" style="grid-column:1/-1">
          <span class="field-label">Full Name <span class="req">*</span></span>
          <div class="field-input">
            <span class="icon">👤</span>
            <input type="text" name="full_name"
              placeholder="e.g. Sunil Perera"
              value="<?= htmlspecialchars($fullName) ?>"
              autocomplete="name" required>
          </div>
        </div>
      </div>

      <!-- Username + Section -->
      <div class="form-grid cols-2" style="margin-bottom:14px">
        <div class="field">
          <span class="field-label">Username <span class="req">*</span></span>
          <div class="field-input">
            <span class="icon">@</span>
            <input type="text" name="username"
              placeholder="e.g. sunil_p"
              value="<?= htmlspecialchars($username) ?>"
              autocomplete="username" required>
          </div>
        </div>
        <div class="field">
          <span class="field-label">Section / Department <span class="req">*</span></span>
          <div class="field-input">
            <span class="icon">🏢</span>
            <select name="section" required>
              <option value="" disabled <?= $section === '' ? 'selected' : '' ?>>— Select Section —</option>
              <option value="Engineering"   <?= $section === 'Engineering'   ? 'selected' : '' ?>>Engineering</option>
              <option value="Administrator" <?= $section === 'Administrator' ? 'selected' : '' ?>>Administrator</option>
              <option value="Operations"    <?= $section === 'Operations'    ? 'selected' : '' ?>>Operations</option>
              <option value="Finance"       <?= $section === 'Finance'       ? 'selected' : '' ?>>Finance</option>
            </select>
            <span class="select-arrow">▼</span>
          </div>
        </div>
      </div>

      <!-- Email -->
      <div class="form-grid" style="margin-bottom:0">
        <div class="field">
          <span class="field-label">Email Address <span class="req">*</span></span>
          <div class="field-input">
            <span class="icon">✉️</span>
            <input type="email" name="email"
              placeholder="e.g. sunil@slpa.lk"
              value="<?= htmlspecialchars($email) ?>"
              autocomplete="email" required>
          </div>
        </div>
      </div>

      <div class="form-section-label">Set Password</div>

      <!-- Password + Confirm -->
      <div class="form-grid cols-2">
        <div class="field">
          <span class="field-label">Password <span class="req">*</span></span>
          <div class="field-input">
            <span class="icon">🔑</span>
            <input type="password" name="password" id="password"
              placeholder="Min. 8 chars (A-Z, a-z, 0-9, special)"
              autocomplete="new-password" required>
            <button type="button" class="toggle-pw" data-target="password" aria-label="Show password">👁</button>
          </div>
        </div>
        <div class="field">
          <span class="field-label">Confirm Password <span class="req">*</span></span>
          <div class="field-input">
            <span class="icon">🔑</span>
            <input type="password" name="confirm_password" id="confirm_password"
              placeholder="Re-enter password"
              autocomplete="new-password" required>
            <button type="button" class="toggle-pw" data-target="confirm_password" aria-label="Show password">👁</button>
          </div>
        </div>
      </div>
      <div style="font-size:12px;color:#64748B;line-height:1.4;margin-top:-6px;margin-bottom:14px;background:#F8FAFC;border:1px solid #E2E8F0;padding:8px 12px;border-radius:8px">
        🔒 <b>Strong Password Required:</b> At least 8 characters, with uppercase (A-Z), lowercase (a-z), a number (0-9), and a special character (e.g. !@#$%^&*).
      </div>

      <!-- Submit -->
      <button type="submit" class="reg-submit">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
        Submit Registration
      </button>

    </form>

    <!-- Footer -->
    <div class="reg-footer">
      Already have an account? <a href="index.php">Back to Login &rarr;</a>
    </div>

  </div><!-- /.reg-body -->
</div><!-- /.reg-shell -->

<script>
  // Password show/hide toggle
  document.querySelectorAll('.toggle-pw').forEach(btn => {
    btn.addEventListener('click', () => {
      const input = document.getElementById(btn.dataset.target);
      if (!input) return;
      const hidden = input.type === 'password';
      input.type = hidden ? 'text' : 'password';
      btn.textContent = hidden ? '🙈' : '👁';
      btn.setAttribute('aria-label', hidden ? 'Hide password' : 'Show password');
    });
  });
</script>
</body>
</html>

