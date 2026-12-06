<?php
if (file_exists(__DIR__ . '/../config/config.php')) {
    require_once __DIR__ . '/../config/config.php';
} elseif (file_exists(__DIR__ . '/config.php')) {
    require_once __DIR__ . '/config.php';
} elseif (file_exists(__DIR__ . '/../config.php')) {
    require_once __DIR__ . '/../config.php';
}

// Set error reporting to catch mysqli exceptions
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    // 1. Connect to MySQL server
    $mysqli = new mysqli(DB_HOST, DB_USER, DB_PASS);

    // 2. Create database if it does not exist
    $mysqli->query('CREATE DATABASE IF NOT EXISTS ' . DB_NAME . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $mysqli->select_db(DB_NAME);

    // 3. Read setup_db.sql
    $sqlFile = __DIR__ . '/setup_db.sql';
    if (!file_exists($sqlFile)) {
        throw new Exception('File setup_db.sql not found at ' . $sqlFile);
    }

    $sql = file_get_contents($sqlFile);
    if ($sql === false || trim($sql) === '') {
        throw new Exception('setup_db.sql is empty or could not be read.');
    }

    // 4. Execute all queries
    if ($mysqli->multi_query($sql)) {
        do {
            if ($result = $mysqli->store_result()) {
                $result->free();
            }
        } while ($mysqli->more_results() && $mysqli->next_result());
    }

    // 4b. Optional one-click approve System Admin from setup screen
    $adminApprovedMsg = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'approve_admin') {
        $targetUser = trim($_POST['target_user'] ?? '');
        if ($targetUser !== '') {
            $stmt = $mysqli->prepare("UPDATE users SET status = 'approved', role = 'admin' WHERE username = ? OR email = ?");
            $stmt->bind_param('ss', $targetUser, $targetUser);
            $stmt->execute();
            if ($stmt->affected_rows > 0) {
                $adminApprovedMsg = "Success: Account '<strong>" . htmlspecialchars($targetUser) . "</strong>' is now approved as System Admin! You can now log in under the Admin tab.";
            } else {
                $adminApprovedMsg = "Notice: No changes made. Make sure the username '<strong>" . htmlspecialchars($targetUser) . "</strong>' exists in the users table.";
            }
            $stmt->close();
        }
    }

    // Fetch pending accounts list for quick approval
    $pendingRes = $mysqli->query("SELECT id, username, full_name, email, role, status, created_at FROM users WHERE status = 'pending' ORDER BY created_at DESC");
    $pendingList = $pendingRes ? $pendingRes->fetch_all(MYSQLI_ASSOC) : [];

    $mysqli->close();

    // 5. Output confirmation HTML
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
      <meta charset="UTF-8">
      <title>Database Setup Successful</title>
      <link rel="stylesheet" href="styles.css">
      <style>
        .setup-box {
          max-width: 520px;
          margin: 60px auto;
          background: #ffffff;
          padding: 32px;
          border-radius: 12px;
          box-shadow: 0 10px 30px rgba(0,0,0,0.08);
          font-family: system-ui, sans-serif;
          color: #17202A;
        }
        .setup-box h2 { color: #0F766E; margin-top: 0; }
        .cred-card {
          background: #F4F5F7;
          border-left: 4px solid #0F766E;
          padding: 14px 16px;
          border-radius: 6px;
          margin: 20px 0;
          font-size: 14px;
        }
        .cred-card p { margin: 6px 0; }
        .go-btn {
          display: inline-block;
          background: #0F766E;
          color: #fff;
          padding: 12px 24px;
          border-radius: 8px;
          text-decoration: none;
          font-weight: 600;
        }
        .go-btn:hover { background: #115E59; }
      </style>
    </head>
    <body style="background: #F4F5F7;">
      <div class="setup-box">
        <h2>Database Setup Successful!</h2>
        <p>Database <strong><?= htmlspecialchars(DB_NAME) ?></strong> and all required tables have been created and initialized.</p>
        <div class="cred-card">
          <strong>Default Seed Admin Account:</strong>
          <p><strong>Username:</strong> admin &bull; <strong>Password:</strong> admin123</p>
        </div>

        <?php if (!empty($adminApprovedMsg)): ?>
          <div style="background:#D1FAE5;color:#065F46;padding:12px;border-radius:6px;margin:16px 0;font-size:13.5px">
            <?= $adminApprovedMsg ?>
          </div>
        <?php endif; ?>

        <!-- Quick System Admin Approval Tool -->
        <div style="background:#FFFBEB;border:1px solid #FDE68A;border-radius:8px;padding:16px;margin:20px 0">
          <strong style="color:#92400E;display:block;margin-bottom:6px">🛡️ System Admin Account Approval Tool:</strong>
          <p style="font-size:13px;color:#78350F;margin:0 0 12px">
            Approve any newly registered account as <strong>System Admin</strong> directly without logging in as an Admin:
          </p>

          <?php if (!empty($pendingList)): ?>
            <div style="margin-bottom:14px">
              <span style="font-size:12px;font-weight:700;color:#92400E">Pending Registrations:</span>
              <?php foreach ($pendingList as $pu): ?>
                <form method="POST" style="display:flex;align-items:center;justify-content:space-between;gap:8px;padding:8px 0;border-bottom:1px solid #FEF3C7">
                  <input type="hidden" name="action" value="approve_admin">
                  <input type="hidden" name="target_user" value="<?= htmlspecialchars($pu['username']) ?>">
                  <div>
                    <b><?= htmlspecialchars($pu['full_name']) ?></b> (<code>@<?= htmlspecialchars($pu['username']) ?></code>)
                    <small style="color:#B45309;display:block"><?= htmlspecialchars($pu['email']) ?></small>
                  </div>
                  <button type="submit" style="background:#0F766E;color:#fff;border:none;padding:6px 12px;border-radius:6px;font-weight:600;font-size:12px;cursor:pointer">
                    Approve as Admin &rarr;
                  </button>
                </form>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

          <form method="POST" style="display:flex;gap:8px;align-items:center">
            <input type="hidden" name="action" value="approve_admin">
            <input type="text" name="target_user" placeholder="Enter username or email" required
                   style="flex:1;padding:8px 10px;border:1px solid #D1D5DB;border-radius:6px;font-size:13px">
            <button type="submit" style="background:#B45309;color:#fff;border:none;padding:8px 14px;border-radius:6px;font-weight:600;font-size:13px;cursor:pointer">
              Approve as Admin
            </button>
          </form>
        </div>

        <a href="../index.php" class="go-btn">Go to Login Page &rarr;</a>
      </div>
    </body>
    </html>
    <?php
} catch (mysqli_sql_exception $e) {
    http_response_code(500);
    echo '<div style="font-family:sans-serif; padding:24px; color:#B42318; background:#FEE2E2; border-radius:8px; max-width:600px; margin:40px auto;">';
    echo '<h3>Database Setup Error</h3>';
    echo '<p>' . htmlspecialchars($e->getMessage()) . '</p>';
    echo '<p><small>Tip: Ensure MySQL is running in your XAMPP Control Panel and credentials in <code>config.php</code> are correct.</small></p>';
    echo '</div>';
} catch (Exception $e) {
    http_response_code(500);
    echo '<div style="font-family:sans-serif; padding:24px; color:#B42318; background:#FEE2E2; border-radius:8px; max-width:600px; margin:40px auto;">';
    echo '<h3>Setup Error</h3>';
    echo '<p>' . htmlspecialchars($e->getMessage()) . '</p>';
    echo '</div>';
}

