<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Redirect to dashboard if already logged in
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

$errType        = $_GET['error'] ?? '';
$isRegistered   = (isset($_GET['registered']) && $_GET['registered'] === '1') || !empty($_SESSION['reg_success']);
$regSuccessName = $_SESSION['reg_user_name'] ?? '';
unset($_SESSION['reg_success'], $_SESSION['reg_user_name']);

// Repopulate register form fields if coming back from a register error
$fullName = $_SESSION['reg_fullname'] ?? '';
$username = $_SESSION['reg_username'] ?? '';
$email    = $_SESSION['reg_email']    ?? '';
$section  = $_SESSION['reg_section']  ?? '';
unset($_SESSION['reg_fullname'], $_SESSION['reg_username'], $_SESSION['reg_email'], $_SESSION['reg_section']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Login - Sri Lanka Ports Authority | Stock Book</title>
  <style>
    :root {
      --primary: #1C6B7D;
      --primary-dark: #14505E;
      --primary-hover: #0F404B;
      --teal-bg: #1B5D6E;
      --ink: #1E293B;
      --muted: #64748B;
      --line: #E2E8F0;
      --card-bg: #FFFFFF;
      --shadow-lg: 0 24px 48px -12px rgba(15, 23, 42, 0.25);
    }

    * {
      box-sizing: border-box;
      margin: 0;
      padding: 0;
    }

    body {
      font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
      min-height: 100vh;
      display: flex;
      color: var(--ink);
      background: #174E5D;
      overflow-x: hidden;
    }

    .login-container {
      display: flex;
      width: 100vw;
      min-height: 100vh;
    }

    /* LEFT SIDE: SCENIC INSTITUTIONAL PORTAL */
    .scenic-side {
      flex: 1.15;
      position: relative;
      background-color: #174E5D;
      background-image: 
        linear-gradient(to bottom, rgba(15, 65, 80, 0.18) 0%, rgba(12, 30, 40, 0.35) 55%, rgba(10, 22, 30, 0.72) 100%),
        url('images/warehouse_bg.jpg?v=2');
      background-size: cover;
      background-position: center center;
      background-repeat: no-repeat;
      image-rendering: auto;
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      padding: 40px 48px;
    }

    /* Institution Top Header (Emblem + Tri-lingual title) */
    .inst-header {
      display: flex;
      align-items: center;
      gap: 18px;
      background: rgba(255, 255, 255, 0.88);
      backdrop-filter: blur(10px);
      padding: 14px 20px;
      border-radius: 16px;
      border: 1px solid rgba(255, 255, 255, 0.9);
      box-shadow: 0 10px 30px rgba(0, 0, 0, 0.08);
      max-width: 580px;
    }

    .inst-crest {
      width: 64px;
      height: 64px;
      flex-shrink: 0;
      background: #FFFFFF;
      border-radius: 12px;
      padding: 4px;
      display: flex;
      align-items: center;
      justify-content: center;
      box-shadow: 0 4px 12px rgba(0,0,0,0.1);
      border: 1px solid #E2E8F0;
    }

    .inst-crest img {
      width: 100%;
      height: 100%;
      object-fit: contain;
    }

    .inst-text h3 {
      font-size: 17px;
      font-weight: 700;
      color: #0F172A;
      line-height: 1.25;
      font-family: system-ui, sans-serif;
    }

    .inst-text .ta {
      font-size: 14.5px;
      color: #1E293B;
      font-weight: 600;
      line-height: 1.25;
    }

    .inst-text .en {
      font-size: 16px;
      color: var(--primary-dark);
      font-weight: 800;
      letter-spacing: 0.02em;
      text-transform: uppercase;
      margin-top: 2px;
    }

    .inst-text .motto {
      font-size: 12px;
      font-style: italic;
      color: #64748B;
      margin-top: 4px;
    }

    /* Bottom Feature Badges Bar (from photo) */
    .feature-strip {
      display: flex;
      align-items: center;
      justify-content: space-around;
      background: rgba(17, 36, 49, 0.88);
      backdrop-filter: blur(12px);
      border: 1px solid rgba(255, 255, 255, 0.15);
      border-radius: 999px;
      padding: 12px 24px;
      color: #FFFFFF;
      box-shadow: 0 14px 34px rgba(0, 0, 0, 0.25);
      max-width: 680px;
    }

    .feature-item {
      display: flex;
      align-items: center;
      gap: 10px;
      font-size: 12.5px;
      font-weight: 600;
      letter-spacing: 0.01em;
      color: #E2E8F0;
    }

    .feature-item svg {
      width: 18px;
      height: 18px;
      fill: none;
      stroke: #38BDF8;
      stroke-width: 2;
      stroke-linecap: round;
      stroke-linejoin: round;
    }

    /* RIGHT SIDE: CLEAN TEAL MODERN LOGIN CARD */
    .card-side {
      flex: 0.95;
      background: linear-gradient(135deg, #1C6B7D 0%, #175463 60%, #103E49 100%);
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      padding: 36px 28px;
      position: relative;
    }

    .login-card {
      width: 100%;
      max-width: 440px;
      background: var(--card-bg);
      border-radius: 24px;
      padding: 36px 34px;
      box-shadow: var(--shadow-lg), 0 0 0 1px rgba(255, 255, 255, 0.2);
      display: flex;
      flex-direction: column;
      position: relative;
      z-index: 2;
    }

    /* Card Top Avatar Icon */
    .card-icon {
      width: 64px;
      height: 64px;
      background: #155564;
      border-radius: 50%;
      margin: 0 auto 14px;
      display: flex;
      align-items: center;
      justify-content: center;
      color: #FFFFFF;
      box-shadow: 0 8px 16px rgba(21, 85, 100, 0.28);
    }

    .card-icon svg {
      width: 32px;
      height: 32px;
      fill: none;
      stroke: currentColor;
      stroke-width: 2;
      stroke-linecap: round;
      stroke-linejoin: round;
    }

    .card-icon img {
      width: 100%;
      height: 100%;
      object-fit: contain;
    }

    .card-header {
      text-align: center;
      margin-bottom: 22px;
    }

    .card-header h2 {
      font-size: 23px;
      font-weight: 700;
      color: #0F172A;
      letter-spacing: -0.01em;
    }

    .card-header p {
      font-size: 13px;
      color: var(--muted);
      margin-top: 4px;
    }

    /* Alerts */
    .alert {
      padding: 10px 14px;
      border-radius: 10px;
      font-size: 13px;
      line-height: 1.4;
      margin-bottom: 16px;
    }
    .alert-error {
      background: #FEF2F2;
      color: #991B1B;
      border: 1px solid #FCA5A5;
    }
    .alert-warning {
      background: #FFFBEB;
      color: #92400E;
      border: 1px solid #FDE68A;
    }
    .alert-success {
      background: #F0FDF4;
      color: #166534;
      border: 1px solid #86EFAC;
    }

    /* User Type Segmented Control */
    .role-selection {
      margin-bottom: 18px;
    }

    .role-label {
      font-size: 12.5px;
      font-weight: 700;
      color: #475569;
      display: flex;
      align-items: center;
      gap: 6px;
      margin-bottom: 8px;
    }

    .role-tabs {
      display: grid;
      grid-template-columns: repeat(3, 1fr);
      background: #F1F5F9;
      padding: 4px;
      border-radius: 12px;
      gap: 4px;
      border: 1px solid #E2E8F0;
    }

    .role-tab {
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 6px;
      padding: 9px 4px;
      font-size: 13px;
      font-weight: 600;
      color: #64748B;
      background: transparent;
      border: none;
      border-radius: 8px;
      cursor: pointer;
      transition: all 0.15s ease;
    }

    .role-tab.active {
      background: #155564;
      color: #FFFFFF;
      box-shadow: 0 4px 10px rgba(21, 85, 100, 0.25);
    }

    /* Input Fields with Icons */
    .form-group {
      margin-bottom: 15px;
    }

    .input-wrapper {
      position: relative;
      display: flex;
      align-items: center;
    }

    .input-icon {
      position: absolute;
      left: 14px;
      width: 18px;
      height: 18px;
      color: #94A3B8;
      pointer-events: none;
      display: flex;
      align-items: center;
      justify-content: center;
    }

    .input-wrapper input {
      width: 100%;
      height: 46px;
      padding: 0 44px 0 42px;
      border: 1px solid #CBD5E1;
      border-radius: 10px;
      font-size: 14px;
      color: #0F172A;
      background: #FAFAFA;
      transition: all 0.15s ease;
    }

    .input-wrapper input:focus {
      outline: none;
      border-color: #1C6B7D;
      background: #FFFFFF;
      box-shadow: 0 0 0 3px rgba(28, 107, 125, 0.14);
    }

    .input-wrapper input::placeholder {
      color: #94A3B8;
    }

    .toggle-pass {
      position: absolute;
      right: 12px;
      background: none;
      border: none;
      color: #94A3B8;
      cursor: pointer;
      padding: 4px;
      display: flex;
      align-items: center;
      justify-content: center;
    }

    .toggle-pass:hover {
      color: #1C6B7D;
    }

    /* Meta Row: Remember & Forgot */
    .meta-row {
      display: flex;
      align-items: center;
      justify-content: space-between;
      margin: 12px 0 20px;
      font-size: 13px;
    }

    .remember-me {
      display: flex;
      align-items: center;
      gap: 7px;
      color: #475569;
      cursor: pointer;
    }

    .remember-me input {
      accent-color: #155564;
      width: 15px;
      height: 15px;
      cursor: pointer;
    }

    .forgot-link {
      color: #155564;
      font-weight: 600;
      text-decoration: none;
    }

    .forgot-link:hover {
      text-decoration: underline;
    }

    /* Main Submit Button (➔ Login) */
    .btn-login {
      width: 100%;
      height: 48px;
      background: #155564;
      color: #FFFFFF;
      border: none;
      border-radius: 10px;
      font-size: 15px;
      font-weight: 700;
      letter-spacing: 0.02em;
      cursor: pointer;
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      box-shadow: 0 8px 18px rgba(21, 85, 100, 0.28);
      transition: all 0.15s ease;
    }

    .btn-login:hover {
      background: #0F404B;
      transform: translateY(-1px);
      box-shadow: 0 10px 22px rgba(21, 85, 100, 0.35);
    }

    .btn-login:active {
      transform: translateY(0);
    }

    /* Divider & Secondary Register Action */
    .register-section {
      margin-top: 22px;
      text-align: center;
      border-top: 1px solid #E2E8F0;
      padding-top: 18px;
    }

    .register-section small {
      font-size: 12.5px;
      color: #64748B;
      display: block;
      margin-bottom: 10px;
    }

    .btn-register {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      width: 100%;
      height: 42px;
      border: 1px solid #CBD5E1;
      border-radius: 10px;
      background: #FFFFFF;
      color: #334155;
      font-size: 13.5px;
      font-weight: 600;
      text-decoration: none;
      transition: all 0.15s ease;
    }

    .btn-register:hover {
      background: #F8FAFC;
      border-color: #94A3B8;
      color: #0F172A;
    }

    /* Right Bottom Footer */
    .card-footer {
      margin-top: 24px;
      font-size: 12px;
      color: rgba(255, 255, 255, 0.7);
      text-align: center;
      letter-spacing: 0.02em;
    }

    @media (max-width: 960px) {
      .login-container {
        flex-direction: column;
      }
      .scenic-side {
        flex: none;
        padding: 32px 24px;
        min-height: 280px;
      }
      .feature-strip {
        display: none;
      }
      .card-side {
        flex: 1;
        padding: 24px 16px 40px;
      }
    }
  </style>
</head>
<body>

<div class="login-container">
  
  <!-- LEFT SIDE: SCENIC INSTITUTIONAL PORTAL (From user photo) -->
  <div class="scenic-side">
    <div class="inst-header">
      <div class="inst-crest">
        <img src="logo.png" alt="Sri Lanka Ports Authority Emblem" onerror="this.style.display='none'">
      </div>
      <div class="inst-text">
        <h3>ශ්‍රී ලංකා වරාය අධිකාරිය</h3>
        
        <div class="en">Sri Lanka Ports Authority- GALLE</div>
        <div class="motto">"Efficient Administration for a Better Tomorrow"</div>
      </div>
    </div>

    <!-- Feature strip at bottom left (from user photo) -->
    <div class="feature-strip">
      <div class="feature-item">
        <svg viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
        <span>Secure Access</span>
      </div>
      <div class="feature-item">
        <svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
        <span>Stock Management</span>
      </div>
      <div class="feature-item">
        <svg viewBox="0 0 24 24"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg>
        <span>Organized Records</span>
      </div>
      <div class="feature-item">
        <svg viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
        <span>For a Better Service</span>
      </div>
    </div>
  </div>

  <!-- RIGHT SIDE: MODERN LOGIN CARD (From user photo) -->
  <div class="card-side">
    <div class="login-card">
      
      <!-- Top logo -->
      <div class="card-icon" style="background:#FFFFFF;border:1px solid #E2E8F0;padding:8px;width:76px;height:76px;border-radius:16px">
        <img src="images/inventory_logo.png" alt="Inventory Management Logo">
      </div>

      <div class="card-header">
        <h2>Login to Stock Inventory System</h2>
        <p>Ports Authority Stationery & Store Management</p>
      </div>

      <!-- Notification Alerts -->
      <?php if ($isRegistered): ?>
        <div class="alert alert-success" style="border-left:4px solid #10B981;padding:13px 15px;margin-bottom:18px;background:#ECFDF5;border-radius:10px;color:#065F46">
          <div style="display:flex;align-items:flex-start;gap:10px">
            <span style="font-size:20px;line-height:1">✅</span>
            <div>
              <strong style="font-size:14px;color:#065F46;display:block">Registration Submitted Successfully!</strong>
              <div style="font-size:13px;color:#047857;margin-top:4px;line-height:1.45">
                <?= $regSuccessName ? 'Welcome, <b>' . htmlspecialchars($regSuccessName) . '</b>! ' : '' ?>Your account is created and currently <b>Pending Admin Approval</b>.<br>
                The <b>Administrator has been notified</b> to review and approve your registration. Once approved, you will be able to log in.
              </div>
            </div>
          </div>
        </div>
      <?php elseif ($errType === 'pending'): ?>
        <div class="alert alert-warning" style="border-left:4px solid #F59E0B;padding:13px 15px;margin-bottom:18px;background:#FFFBEB;border-radius:10px;color:#92400E">
          <div style="display:flex;align-items:flex-start;gap:10px">
            <span style="font-size:20px;line-height:1">⏳</span>
            <div>
              <strong style="font-size:14px;color:#92400E;display:block">Account Awaiting Administrator Approval</strong>
              <div style="font-size:13px;color:#B45309;margin-top:4px;line-height:1.45">
                Your account is pending review. The Administrator has received notification of your request. Please allow time for approval before signing in.
              </div>
            </div>
          </div>
        </div>
      <?php elseif ($errType === 'rejected'): ?>
        <div class="alert alert-error">
          <strong>Registration Rejected</strong><br>
          Your account request was declined. Please contact your department administrator.
        </div>
      <?php elseif ($errType === 'not_admin'): ?>
        <div class="alert alert-error">
          <strong>Admin Privileges Required</strong><br>
          Your account does not have Administrator rights. Please select the correct login type.
        </div>
      <?php elseif ($errType === 'not_stockkeeper'): ?>
        <div class="alert alert-error">
          <strong>Access Denied — Not Authorized</strong><br>
          These credentials belong to an <b>Administrator</b> or another role. Only a designated <b>Stock Keeper</b> account can log in here. Please select the correct login type or contact your administrator.
        </div>
      <?php elseif ($errType === 'wrong_tab'): ?>
        <div class="alert alert-error">
          <strong>Wrong Login Type Selected</strong><br>
          Your account is an <b>Admin</b> or <b>Stock Keeper</b> — please select the correct login type above before signing in.
        </div>
      <?php elseif ($errType === 'invalid'): ?>
        <div class="alert alert-error">
          <strong>Invalid Username or Password</strong><br>
          Please check your credentials and try again.
        </div>
      <?php endif; ?>

      <!-- Login Form -->
      <form id="fLogin" method="POST" action="login.php">
        <input type="hidden" name="login_type" id="loginType" value="user">

        <!-- User Type Tabs (User / Stock Keeper / Admin) -->
        <div class="role-selection">
          <div class="role-label">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
            <span>User Type:</span>
          </div>
          <div class="role-tabs">
            <button type="button" class="role-tab active" data-type="user">
              👤 User
            </button>
            <button type="button" class="role-tab" data-type="stock_keeper">
              📦 Stock Keeper
            </button>
            <button type="button" class="role-tab" data-type="admin">
              🛡️ Admin
            </button>
          </div>
        </div>

        <!-- Username Input with User Icon -->
        <div class="form-group">
          <div class="input-wrapper">
            <div class="input-icon">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
            </div>
            <input 
              type="text" 
              name="username" 
              id="username" 
              placeholder="Enter your username or email" 
              required 
              autocomplete="username"
            />
          </div>
        </div>

        <!-- Password Input with Lock Icon & Toggle -->
        <div class="form-group">
          <div class="input-wrapper">
            <div class="input-icon">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
            </div>
            <input 
              type="password" 
              name="password" 
              id="password" 
              placeholder="Enter your password" 
              required 
              autocomplete="current-password"
            />
            <button type="button" class="toggle-pass" id="btnTogglePass" title="Show/Hide Password" aria-label="Toggle password visibility">
              <svg id="eyeIcon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
            </button>
          </div>
        </div>

        <!-- Remember Me & Forgot Password -->
        <div class="meta-row">
          <label class="remember-me">
            <input type="checkbox" name="remember" value="1">
            <span>Remember me</span>
          </label>
          <a href="javascript:void(0)" onclick="alert('Please contact your System Administrator to reset your password.')" class="forgot-link">Forgot Password?</a>
        </div>

        <!-- Action Button (➔ Login) -->
        <button type="submit" class="btn-login" id="btnLogin">
          <span>&rarr;</span> Login
        </button>

      </form>

      <!-- Secondary Option: Register -->
      <div class="register-section">
        <small>Don't have an account?</small>
        <button type="button" class="btn-register" id="btnShowRegister">
          <span>👤+</span> Register New Account
        </button>
      </div>

    </div><!-- /.login-card  (login panel) -->

    <!-- ═══════════════════════════════════════════════
         REGISTRATION PANEL  (hidden by default)
    ═══════════════════════════════════════════════ -->
    <div class="login-card" id="regPanel" style="display:none">

      <!-- Header -->
      <div class="card-icon" style="background:linear-gradient(135deg,#0F766E,#0D6460)">
        <svg viewBox="0 0 24 24"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/><line x1="19" y1="8" x2="19" y2="14"/><line x1="22" y1="11" x2="16" y2="11"/></svg>
      </div>

      <div class="card-header">
        <h2>Create New Account</h2>
        <p>Register for the Stationery &amp; Store System</p>
      </div>

      <!-- Approval notice -->
      <div style="background:#EFF6FF;border:1px solid #BFDBFE;border-left:4px solid #3B82F6;border-radius:10px;padding:11px 14px;font-size:12.5px;color:#1E3A8A;line-height:1.5;margin-bottom:16px;display:flex;gap:8px;align-items:flex-start">
        <span style="font-size:15px;flex-shrink:0">🔒</span>
        <span><strong>Approval Required:</strong> Your account will be <b>pending</b> until an Admin approves it.</span>
      </div>

      <!-- Error carried from register.php redirect -->
      <?php if (($errType ?? '') === 'reg_error' && !empty($_SESSION['reg_err'])): ?>
        <div style="background:#FEF2F2;border:1px solid #FECACA;border-left:4px solid #EF4444;border-radius:10px;padding:11px 14px;font-size:13px;color:#991B1B;margin-bottom:14px;display:flex;gap:8px">
          <span>⚠️</span><span><?= htmlspecialchars($_SESSION['reg_err']) ?></span>
        </div>
        <?php unset($_SESSION['reg_err']); ?>
      <?php endif; ?>

      <!-- Registration form — posts to register.php for processing -->
      <form method="POST" action="register.php" id="fRegister" novalidate>

        <!-- Full Name -->
        <div class="form-group">
          <div class="input-wrapper">
            <div class="input-icon">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
            </div>
            <input type="text" name="full_name" placeholder="Full Name *"
              value="<?= htmlspecialchars($fullName ?? '') ?>" autocomplete="name" required>
          </div>
        </div>

        <!-- Username + Section row -->
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
          <div class="form-group" style="margin-bottom:0">
            <div class="input-wrapper">
              <div class="input-icon" style="font-size:13px;font-weight:800;color:#9CA3AF">@</div>
              <input type="text" name="username" placeholder="Username *"
                value="<?= htmlspecialchars($username ?? '') ?>" autocomplete="username" required>
            </div>
          </div>
          <div class="form-group" style="margin-bottom:0">
            <div class="input-wrapper">
              <div class="input-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 7V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2"/></svg>
              </div>
              <select name="section" style="padding-left:38px;height:48px;border:1px solid #E2E8F0;border-radius:10px;width:100%;font:inherit;font-size:14px;color:#374151;background:#F9FAFB;outline:none;appearance:none">
                <option value="Engineering" <?= (($section??'') === 'Engineering') ? 'selected' : '' ?>>Engineering</option>
                <option value="Finance"     <?= (($section??'') === 'Finance')     ? 'selected' : '' ?>>Finance</option>
                <option value="Operations"  <?= (($section??'') === 'Operations')  ? 'selected' : '' ?>>Operations</option>
                <option value="Admin"       <?= (($section??'') === 'Admin')       ? 'selected' : '' ?>>Admin</option>
              </select>
            </div>
          </div>
        </div>

        <!-- Email -->
        <div class="form-group">
          <div class="input-wrapper">
            <div class="input-icon">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
            </div>
            <input type="email" name="email" placeholder="Email Address *"
              value="<?= htmlspecialchars($email ?? '') ?>" autocomplete="email" required>
          </div>
        </div>

        <!-- Password row -->
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
          <div class="form-group" style="margin-bottom:0">
            <div class="input-wrapper">
              <div class="input-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
              </div>
              <input type="password" name="password" id="regPw" placeholder="Password *" autocomplete="new-password" required>
              <button type="button" class="toggle-pass" onclick="togglePw('regPw',this)" aria-label="Show password">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
              </button>
            </div>
          </div>
          <div class="form-group" style="margin-bottom:0">
            <div class="input-wrapper">
              <div class="input-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
              </div>
              <input type="password" name="confirm_password" id="regPw2" placeholder="Confirm Password *" autocomplete="new-password" required>
              <button type="button" class="toggle-pass" onclick="togglePw('regPw2',this)" aria-label="Show password">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
              </button>
            </div>
          </div>
        </div>

        <div style="font-size:11.5px;color:#475569;margin-top:9px;margin-bottom:2px;background:#F1F5F9;border:1px solid #CBD5E1;padding:8px 11px;border-radius:8px;line-height:1.4">
          🔒 <b>Strong Password:</b> Min 8 characters with A-Z, a-z, 0-9, and a special symbol.
        </div>

        <!-- Submit -->
        <button type="submit" class="btn-login" style="margin-top:18px;background:linear-gradient(135deg,#0F766E,#0D6460);box-shadow:0 8px 20px rgba(15,118,110,0.35)">
          <span>✓</span> Submit Registration
        </button>

      </form>

      <!-- Back to login -->
      <div class="register-section">
        <small>Already have an account?</small>
        <button type="button" class="btn-register" id="btnBackLogin">
          ← Back to Login
        </button>
      </div>

    </div><!-- /#regPanel -->

    <!-- Bottom Footer (From photo) -->
    <div class="card-footer">
     &bull; Sri Lanka Ports Authority &bull; Archive Management System
    </div>
  </div>

</div>

<script>
  // Role selector buttons
  const tabs = document.querySelectorAll('.role-tab');
  const typeInput = document.getElementById('loginType');
  const userField = document.getElementById('username');

  tabs.forEach(tab => {
    tab.addEventListener('click', () => {
      tabs.forEach(t => t.classList.remove('active'));
      tab.classList.add('active');
      const role = tab.dataset.type;
      typeInput.value = role;

      if (role === 'admin' && !userField.value) {
        userField.placeholder = "Enter admin username (e.g. admin)";
      } else if (role === 'stock_keeper' && !userField.value) {
        userField.placeholder = "Enter stock keeper username (e.g. stockkeeper)";
      } else if (!userField.value) {
        userField.placeholder = "Enter your username or email";
      }
    });
  });

  // Show / Hide Password toggle (login)
  const passField = document.getElementById('password');
  const btnToggle = document.getElementById('btnTogglePass');
  const eyeIcon  = document.getElementById('eyeIcon');

  btnToggle.addEventListener('click', () => {
    const isPass = passField.type === 'password';
    passField.type = isPass ? 'text' : 'password';
    eyeIcon.innerHTML = isPass
      ? '<path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/>'
      : '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>';
  });

  // ── Register / Login panel toggle ──
  const loginCard  = document.querySelector('.login-card');
  const regPanel   = document.getElementById('regPanel');
  const btnShowReg = document.getElementById('btnShowRegister');
  const btnBack    = document.getElementById('btnBackLogin');
  const cardIcon   = document.querySelector('.card-icon');

  function showRegister() {
    loginCard.style.display = 'none';
    regPanel.style.display  = 'block';
    // scroll card into view smoothly
    regPanel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }

  function showLogin() {
    regPanel.style.display  = 'none';
    loginCard.style.display = 'block';
  }

  if (btnShowReg) btnShowReg.addEventListener('click', showRegister);
  if (btnBack)    btnBack.addEventListener('click', showLogin);

  // Password toggle helper for register panel
  function togglePw(id, btn) {
    const inp = document.getElementById(id);
    if (!inp) return;
    const show = inp.type === 'password';
    inp.type = show ? 'text' : 'password';
    btn.querySelector('svg').innerHTML = show
      ? '<path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/>'
      : '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>';
  }
</script>

</body>
</html>
