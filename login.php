<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/includes/helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$inputUser  = trim($_POST['username']   ?? '');
$password   = trim($_POST['password']   ?? '');
$remember   = !empty($_POST['remember']);
$loginType  = trim($_POST['login_type'] ?? 'user');

if ($inputUser === '' || $password === '') {
    header('Location: index.php?error=invalid');
    exit;
}

// Find user by username or email using PDO helper
$user = q(
    'SELECT id, full_name, username, email, section, role, status, password_hash
       FROM users
      WHERE username = ? OR email = ?
      LIMIT 1',
    [$inputUser, $inputUser]
)->fetch(PDO::FETCH_ASSOC);

if (!$user || !password_verify($password, $user['password_hash'])) {
    header('Location: index.php?error=invalid');
    exit;
}

// Check account approval status
if ($user['status'] === 'pending') {
    header('Location: index.php?error=pending');
    exit;
}

if ($user['status'] === 'rejected') {
    header('Location: index.php?error=rejected');
    exit;
}

// Strict role-based login enforcement
if ($loginType === 'admin' && $user['role'] !== 'admin') {
    header('Location: index.php?error=not_admin');
    exit;
}
if ($loginType === 'stock_keeper' && $user['role'] !== 'stock_keeper') {
    header('Location: index.php?error=not_stockkeeper');
    exit;
}
if ($loginType === 'user' && in_array($user['role'], ['admin', 'stock_keeper'], true)) {
    header('Location: index.php?error=wrong_tab');
    exit;
}

// User is approved — log in
$_SESSION['logged_in']  = true;
$_SESSION['user_id']    = (int) $user['id'];
$_SESSION['user_name']  = $user['full_name'];
$_SESSION['username']   = $user['username'];
$_SESSION['email']      = $user['email'];
$_SESSION['role']       = $user['role'];
$_SESSION['section']    = $user['section'] ?? 'General';

// Record login history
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

    $ipAddr = $_SERVER['REMOTE_ADDR'] ?? null;
    $ua     = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255);
    q("INSERT INTO login_history (user_id, username, full_name, email, role, section, ip_address, user_agent)
       VALUES (?, ?, ?, ?, ?, ?, ?, ?)", [
        (int) $user['id'],
        $user['username'],
        $user['full_name'],
        $user['email'] ?? null,
        $user['role'],
        $user['section'] ?? 'General',
        $ipAddr,
        $ua,
    ]);
} catch (Throwable $e) {
    // Do not block login if history logging fails
}

// Role-based redirect
if ($user['role'] === 'admin') {
    header('Location: pages/admin/dashboard.php');
} elseif ($user['role'] === 'stock_keeper') {
    header('Location: pages/stockkeeper/dashboard.php');
} else {
    header('Location: pages/user/dashboard.php');
}
exit;
