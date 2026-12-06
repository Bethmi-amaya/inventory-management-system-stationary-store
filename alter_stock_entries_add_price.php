<?php
require_once __DIR__.'/includes/helpers.php';
$pdo = db();
$sql = "ALTER TABLE stock_entries ADD COLUMN IF NOT EXISTS unit_price DECIMAL(10,2) NULL, ADD COLUMN IF NOT EXISTS total_price DECIMAL(10,2) NULL";
$pdo->exec($sql);
echo "Price columns added\n";
?>