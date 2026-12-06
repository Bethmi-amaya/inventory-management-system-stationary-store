<?php
require_once __DIR__ . '/layout.php';

$filterType = trim($_GET['type'] ?? '');
$filterDate = trim($_GET['date'] ?? '');
$search     = trim($_GET['q']    ?? '');

// ── Combine system events into a unified audit trail ──
$events = [];

try {
    // 1. Stock Transactions (IN & OUT)
    $stSql = "SELECT s.id, s.entry_date AS event_date, s.created_at, s.reference, s.entry_type, 
                     s.source, s.quantity, i.code AS item_code, i.name AS item_name, c.name AS cat_name
              FROM stock_entries s
              JOIN items i ON i.id = s.item_id
              JOIN categories c ON c.id = i.category_id";
    $stRows = q($stSql)->fetchAll();
    foreach ($stRows as $r) {
        $isIN = ($r['entry_type'] === 'IN');
        $events[] = [
            'type'        => $isIN ? 'STOCK_IN' : 'STOCK_OUT',
            'type_label'  => $isIN ? '📥 Stock Received (GRN)' : '📤 Stock Issued (GIN)',
            'pill_color'  => $isIN ? '#0F766E' : '#1D4ED8',
            'date'        => $r['event_date'],
            'created_at'  => $r['created_at'] ?? $r['event_date'],
            'reference'   => $r['reference'],
            'item'        => "[{$r['item_code']}] {$r['item_name']}",
            'category'    => $r['cat_name'],
            'actor'       => $r['source'],
            'qty'         => ($isIN ? '+' : '-') . qty($r['quantity']),
            'status'      => 'Completed',
            'status_tag'  => 'ok',
        ];
    }

    // 2. Orders / Requisitions
    $ordSql = "SELECT o.id, o.order_date AS event_date, o.created_at, o.section_name, o.qty, 
                      o.type, o.status, i.code AS item_code, i.name AS item_name, c.name AS cat_name
               FROM orders o
               JOIN items i ON i.id = o.item_id
               JOIN categories c ON c.id = i.category_id";
    $ordRows = q($ordSql)->fetchAll();
    foreach ($ordRows as $r) {
        $isRed = ($r['type'] === 'red');
        $events[] = [
            'type'        => 'ORDER',
            'type_label'  => $isRed ? '🛒 Red Order (Procurement)' : '📦 Blue Order (Store Issue)',
            'pill_color'  => $isRed ? '#B42318' : '#3B82F6',
            'date'        => $r['event_date'],
            'created_at'  => $r['created_at'] ?? $r['event_date'],
            'reference'   => "ORD-#{$r['id']}",
            'item'        => "[{$r['item_code']}] {$r['item_name']}",
            'category'    => $r['cat_name'],
            'actor'       => "{$r['section_name']} Section",
            'qty'         => (string)(int)$r['qty'],
            'status'      => $r['status'],
            'status_tag'  => ($r['status'] === 'Issued' || $r['status'] === 'Approved') ? 'ok' : 'low',
        ];
    }

    // 3. User Account Registrations & Statuses
    $uSql = "SELECT id, full_name, username, email, section, role, status, created_at FROM users";
    $uRows = q($uSql)->fetchAll();
    foreach ($uRows as $r) {
        $dateStr = substr($r['created_at'], 0, 10);
        $roleName = strtoupper(str_replace('_', ' ', $r['role']));
        $events[] = [
            'type'        => 'USER',
            'type_label'  => '👤 User Account Registered',
            'pill_color'  => '#6B21A8',
            'date'        => $dateStr,
            'created_at'  => $r['created_at'],
            'reference'   => "@{$r['username']}",
            'item'        => "{$r['full_name']} ({$r['email']})",
            'category'    => $roleName,
            'actor'       => ($r['section'] ?: 'General') . ' Section',
            'qty'         => '—',
            'status'      => ucfirst($r['status']),
            'status_tag'  => ($r['status'] === 'approved') ? 'ok' : (($r['status'] === 'pending') ? 'low' : 'out'),
        ];
    }

} catch (Throwable $e) {
    $err = $e->getMessage();
}

// Sort all events descending by created_at / date
usort($events, function($a, $b) {
    return strcmp($b['created_at'], $a['created_at']);
});

// Apply filters
if ($filterType !== '') {
    $events = array_values(array_filter($events, fn($e) => $e['type'] === $filterType));
}
if ($filterDate !== '') {
    $events = array_values(array_filter($events, fn($e) => substr($e['date'], 0, strlen($filterDate)) === $filterDate));
}
if ($search !== '') {
    $qLower = strtolower($search);
    $events = array_values(array_filter($events, function($e) use ($qLower) {
        return (strpos(strtolower($e['reference']), $qLower) !== false) ||
               (strpos(strtolower($e['item']), $qLower) !== false) ||
               (strpos(strtolower($e['actor']), $qLower) !== false) ||
               (strpos(strtolower($e['type_label']), $qLower) !== false);
    }));
}

// Count statistics
$cntIn     = count(array_filter($events, fn($e) => $e['type'] === 'STOCK_IN'));
$cntOut    = count(array_filter($events, fn($e) => $e['type'] === 'STOCK_OUT'));
$cntOrders = count(array_filter($events, fn($e) => $e['type'] === 'ORDER'));
$cntUsers  = count(array_filter($events, fn($e) => $e['type'] === 'USER'));

admin_top('System Audit Log', 'audit_log.php');
?>

<!-- ── SUMMARY METRICS ── -->
<div class="stats" style="margin-bottom:16px">
  <div class="stat" style="--c:#0F766E">
    <small>Stock Receipts (GRN)</small>
    <div class="num"><?= $cntIn ?></div>
  </div>
  <div class="stat" style="--c:#1D4ED8">
    <small>Stock Issues (GIN)</small>
    <div class="num"><?= $cntOut ?></div>
  </div>
  <div class="stat" style="--c:#B42318">
    <small>Requisition Orders</small>
    <div class="num"><?= $cntOrders ?></div>
  </div>
  <div class="stat" style="--c:#6B21A8">
    <small>User Accounts</small>
    <div class="num"><?= $cntUsers ?></div>
  </div>
  <div class="stat" style="--c:#0284C7">
    <small>Total Events Logged</small>
    <div class="num"><?= count($events) ?></div>
  </div>
</div>

<!-- ── FILTERS ── -->
<div class="box pad" style="margin-bottom:16px">
  <form method="get" style="display:flex;gap:12px;flex-wrap:wrap;align-items:center">
    <!-- Type Filter Pills -->
    <div style="display:flex;gap:4px">
      <a href="audit_log.php?<?= http_build_query(array_merge($_GET, ['type' => ''])) ?>" 
         class="btn btn-sm <?= $filterType === '' ? '' : 'o' ?>" style="<?= $filterType === '' ? 'background:#1E293B' : '' ?>">All Activity</a>
      <a href="audit_log.php?<?= http_build_query(array_merge($_GET, ['type' => 'STOCK_IN'])) ?>" 
         class="btn btn-sm <?= $filterType === 'STOCK_IN' ? '' : 'o' ?>" style="<?= $filterType === 'STOCK_IN' ? 'background:#0F766E' : '' ?>">📥 Stock IN</a>
      <a href="audit_log.php?<?= http_build_query(array_merge($_GET, ['type' => 'STOCK_OUT'])) ?>" 
         class="btn btn-sm <?= $filterType === 'STOCK_OUT' ? '' : 'o' ?>" style="<?= $filterType === 'STOCK_OUT' ? 'background:#1D4ED8' : '' ?>">📤 Stock OUT</a>
      <a href="audit_log.php?<?= http_build_query(array_merge($_GET, ['type' => 'USER'])) ?>" 
         class="btn btn-sm <?= $filterType === 'USER' ? '' : 'o' ?>" style="<?= $filterType === 'USER' ? 'background:#6B21A8' : '' ?>">👤 Users</a>
    </div>

    <!-- Keyword search -->
    <div style="flex:1;min-width:200px">
      <input type="text" name="q" value="<?= e($search) ?>" placeholder="Search reference, item name, section or actor..."
             style="width:100%;padding:7px 12px;border:1px solid var(--line);border-radius:6px;font-size:13px">
    </div>

    <!-- Month / Date filter -->
    <div style="min-width:140px">
      <input type="date" name="date" value="<?= e($filterDate) ?>"
             style="width:100%;padding:7px 10px;border:1px solid var(--line);border-radius:6px;font-size:13px">
    </div>

    <button type="submit" class="btn btn-sm" style="background:#0F766E">🔍 Filter</button>
    <?php if ($filterType !== '' || $filterDate !== '' || $search !== ''): ?>
      <a href="audit_log.php" class="btn btn-sm o" style="color:var(--mut)">Reset</a>
    <?php endif; ?>
  </form>
</div>

<!-- ── AUDIT LOG TABLE ── -->
<div class="box">
  <div class="box-head">
    <div>
      <span>🔍 System Audit &amp; Activity Trail (<?= count($events) ?> records)</span>
      <span style="font-weight:400;color:var(--mut);font-size:12.5px;margin-left:8px">Chronological log of transactions, orders, and user management events</span>
    </div>
  </div>

  <div style="overflow-x:auto">
    <table>
      <thead>
        <tr>
          <th>Timestamp / Date</th>
          <th>Event Type</th>
          <th>Reference ID</th>
          <th>Item / Subject Description</th>
          <th>Classification / Role</th>
          <th>Department / Actor</th>
          <th class="r">Quantity / Units</th>
          <th>Status</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($events)): ?>
          <tr>
            <td colspan="8" style="text-align:center;padding:36px;color:var(--mut)">
              No audit log entries found matching your filter criteria.
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($events as $ev): ?>
            <tr>
              <td style="color:var(--mut);font-size:12.5px;white-space:nowrap">
                <?= e($ev['created_at']) ?>
              </td>
              <td>
                <span class="pill" style="background:<?= e($ev['pill_color']) ?>">
                  <?= e($ev['type_label']) ?>
                </span>
              </td>
              <td><b><?= e($ev['reference']) ?></b></td>
              <td><?= e($ev['item']) ?></td>
              <td><small style="color:var(--mut)"><?= e($ev['category']) ?></small></td>
              <td><?= e($ev['actor']) ?></td>
              <td class="r" style="font-weight:700">
                <?= e($ev['qty']) ?>
              </td>
              <td>
                <span class="tag <?= e($ev['status_tag']) ?>">
                  <?= e($ev['status']) ?>
                </span>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php admin_bottom(); ?>
