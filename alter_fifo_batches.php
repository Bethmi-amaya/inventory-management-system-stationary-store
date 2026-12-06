<?php
require_once __DIR__ . '/includes/helpers.php';
$pdo = db();

foreach ($pdo->query("DESCRIBE stock_batches") as $r) {
    echo $r['Field'] . ' ' . $r['Type'] . "\n";
}
