<?php
require_once __DIR__ . '/includes/helpers.php';
$pdo = db();
$sql = "ALTER TABLE stock_entries ADD COLUMN IF NOT EXISTS supplier_name VARCHAR(150) NULL, ADD COLUMN IF NOT EXISTS reason TEXT NULL";
$pdo->exec($sql);
echo "Columns added or already exist\n";
?>