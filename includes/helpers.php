<?php
if (file_exists(__DIR__ . '/../config/config.php')) {
    require_once __DIR__ . '/../config/config.php';
} elseif (file_exists(__DIR__ . '/config.php')) {
    require_once __DIR__ . '/config.php';
} elseif (file_exists(__DIR__ . '/../config.php')) {
    require_once __DIR__ . '/../config.php';
}

function db() {
    static $pdo = null;

    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }

    return $pdo;
}

// Global PDO instance
try {
    $pdo = db();
} catch (Throwable $e) {
    $pdo = null;
}

function q($sql, $params = []) {
    global $pdo;
    if ($pdo === null) {
        $pdo = db();
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

function go($url) {
    header('Location: ' . $url);
    exit;
}

function e($value) {
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function fail($error) {
    if ($error instanceof Exception) {
        return $error->getMessage();
    }
    return 'An unexpected error occurred.';
}

function n($value) {
    return number_format((float) $value, 2);
}

function qty($value) {
    $num = (float) $value;
    if (floor($num) == $num) {
        return number_format($num, 0);
    }
    return number_format($num, 2);
}

function st($balance, $reorder) {
    $balance = (float) $balance;
    $reorder = (float) $reorder;

    if ($balance <= 0) {
        return '<span class="tag out">Out of stock</span>';
    }
    if ($balance <= $reorder) {
        return '<span class="tag low">Low</span>';
    }
    return '<span class="tag ok">OK</span>';
}

function bal($itemId) {
    $row = q("SELECT COALESCE(SUM(CASE WHEN entry_type = 'IN' THEN quantity ELSE -quantity END), 0) AS bal FROM stock_entries WHERE item_id = ?", [(int) $itemId])->fetch();
    return (float) ($row['bal'] ?? 0);
}

function validate_strong_password($password) {
    if (strlen($password) < 8) {
        return 'Password must be at least 8 characters long.';
    }
    if (!preg_match('/[A-Z]/', $password)) {
        return 'Password must contain at least one uppercase letter (A-Z).';
    }
    if (!preg_match('/[a-z]/', $password)) {
        return 'Password must contain at least one lowercase letter (a-z).';
    }
    if (!preg_match('/[0-9]/', $password)) {
        return 'Password must contain at least one number (0-9).';
    }
    if (!preg_match('/[^A-Za-z0-9]/', $password)) {
        return 'Password must contain at least one special character (e.g. !@#$%^&*).';
    }
    return null; // Valid password (no error)
}

/**
 * Record a new FIFO stock batch when goods are received.
 */
function fifo_add_batch(PDO $pdo, int $itemId, int $entryId, string $receivedDate, float $unitPrice, float $qty): int {
    $stmt = $pdo->prepare(
        "INSERT INTO stock_batches (item_id, stock_entry_id, received_date, unit_price, initial_qty, remaining_qty)
         VALUES (?, ?, ?, ?, ?, ?)"
    );
    $stmt->execute([$itemId, $entryId, $receivedDate, $unitPrice, $qty, $qty]);
    return (int)$pdo->lastInsertId();
}

/**
 * Get all available FIFO batches (remaining_qty > 0) grouped by item_id.
 */
function fifo_batches_by_item(): array {
    $rows = q(
        "SELECT id, item_id, received_date, unit_price, remaining_qty
         FROM stock_batches
         WHERE remaining_qty > 0
         ORDER BY received_date ASC, id ASC"
    )->fetchAll(PDO::FETCH_ASSOC);

    $grouped = [];
    foreach ($rows as $r) {
        $iid = (int)$r['item_id'];
        $grouped[$iid][] = [
            'id'            => (int)$r['id'],
            'received_date' => $r['received_date'],
            'unit_price'    => (float)$r['unit_price'],
            'remaining_qty' => (float)$r['remaining_qty'],
        ];
    }
    return $grouped;
}

/**
 * Issue stock using FIFO (oldest batch first), updating batch remaining_qty
 * and inserting one stock_entries OUT row per batch consumed.
 */
function fifo_issue_stock(PDO $pdo, int $itemId, string $date, string $ref, string $sec, float $qtyVal): array {
    $currentBal = bal($itemId);
    if ($qtyVal > $currentBal) {
        throw new Exception("Insufficient stock! Available balance is only " . qty($currentBal) . ".");
    }

    $selBatches = $pdo->prepare(
        "SELECT id, unit_price, remaining_qty
         FROM stock_batches
         WHERE item_id = ? AND remaining_qty > 0
         ORDER BY received_date ASC, id ASC
         FOR UPDATE"
    );
    $selBatches->execute([$itemId]);
    $batches = $selBatches->fetchAll(PDO::FETCH_ASSOC);

    $updBatch = $pdo->prepare("UPDATE stock_batches SET remaining_qty = ? WHERE id = ?");
    $insOut   = $pdo->prepare(
        "INSERT INTO stock_entries (entry_date, reference, item_id, entry_type, source, quantity, unit_price, total_price, batch_id)
         VALUES (?, ?, ?, 'OUT', ?, ?, ?, ?, ?)"
    );

    $need = $qtyVal;
    $issuedBatches = [];

    foreach ($batches as $b) {
        if ($need <= 0.00001) break;
        $rem  = (float)$b['remaining_qty'];
        $take = min($need, $rem);
        $uPrice = (float)$b['unit_price'];
        $tPrice = round($take * $uPrice, 2);

        $updBatch->execute([round($rem - $take, 2), (int)$b['id']]);
        $insOut->execute([$date, $ref, $itemId, $sec, $take, $uPrice, $tPrice, (int)$b['id']]);

        $issuedBatches[] = [
            'batch_id'    => (int)$b['id'],
            'qty'         => $take,
            'unit_price'  => $uPrice,
            'total_price' => $tPrice,
        ];
        $need = round($need - $take, 4);
    }

    // Fallback for any legacy unbatched stock balance
    if ($need > 0.00001) {
        $itemRate = (float)($pdo->query("SELECT rate FROM items WHERE id = " . (int)$itemId)->fetchColumn() ?: 0);
        $tPrice   = round($need * $itemRate, 2);
        $insOut->execute([$date, $ref, $itemId, $sec, $need, $itemRate, $tPrice, null]);
        $issuedBatches[] = [
            'batch_id'    => null,
            'qty'         => $need,
            'unit_price'  => $itemRate,
            'total_price' => $tPrice,
        ];
    }

    return $issuedBatches;
}

/**
 * Get remaining FIFO batch quantity, total value, and effective unit rate per item_id.
 */
function fifo_stock_values(): array {
    $rows = q(
        "SELECT item_id,
                SUM(remaining_qty) AS batch_qty,
                SUM(remaining_qty * unit_price) AS batch_val
         FROM stock_batches
         WHERE remaining_qty > 0
         GROUP BY item_id"
    )->fetchAll(PDO::FETCH_ASSOC);

    $map = [];
    foreach ($rows as $r) {
        $qty = (float)$r['batch_qty'];
        $val = (float)$r['batch_val'];
        $map[(int)$r['item_id']] = [
            'qty'  => $qty,
            'val'  => $val,
            'rate' => $qty > 0 ? ($val / $qty) : 0.0,
        ];
    }
    return $map;
}
