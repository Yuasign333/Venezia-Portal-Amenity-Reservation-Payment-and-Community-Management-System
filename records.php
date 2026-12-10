<?php
// Payments, dues ledger and concerns. Admins see everything, residents see only their own.
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/payment_rules.php';
$me = require_user();
ensure_payment_columns();
ensure_dues_start();
$admin = $me['role'] === 'admin';
$resident = in_array($me['role'], ['homeowner', 'tenant'], true);
if (!$admin && !$resident) respond(['payments' => [], 'ledger' => new stdClass(), 'concerns' => [], 'bankRecords' => []]);

$mine = function (string $sql) use ($admin, $me): array {
    $q = db()->prepare(sprintf($sql, $admin ? '1 = 1' : 'user_id = ?'));
    $q->execute($admin ? [] : [$me['id']]);
    return $q->fetchAll();
};

$months = [];
foreach (db()->query('SELECT * FROM payment_months ORDER BY dues_year, dues_month') as $m) {
    $months[$m['payment_id']][] = month_key((int) $m['dues_year'], (int) $m['dues_month']);
}
$payments = array_map(function ($p) use ($months) {
    $row = [
        'id' => (int) $p['id'], 'userId' => (int) $p['user_id'], 'months' => $months[$p['id']] ?? [], 'amount' => (float) $p['amount'],
        'method' => $p['method'], 'ref' => $p['reference_no'], 'status' => $p['status'], 'date' => $p['paid_on'],
        'manual' => (bool) $p['manual_ack'], 'voidReason' => (string) $p['void_reason'],
    ];
    if ($p['booking_id']) $row['bookingId'] = (int) $p['booking_id'];
    if ($p['proof_path']) $row['proof'] = ['name' => $p['proof_name'], 'type' => $p['proof_type'], 'url' => 'api/payment_proof.php?id=' . $p['id']];
    return $row;
}, $mine('SELECT * FROM payments WHERE %s ORDER BY id'));

$dues = function (int $id): array { $d = dues_info($id); $d['covered'] = (object) $d['covered']; return $d; };
$ledger = [];
if ($admin) {
    foreach (db()->query("SELECT id FROM users WHERE role = 'homeowner' AND status = 'active'") as $u) $ledger[$u['id']] = $dues((int) $u['id']);
} elseif ($me['role'] === 'homeowner') {
    $ledger[$me['id']] = $dues((int) $me['id']);
}

$concerns = array_map(function ($c) {
    return ['id' => (int) $c['id'], 'userId' => (int) $c['user_id'], 'category' => $c['category'], 'subject' => $c['subject'],
        'description' => $c['description'], 'status' => $c['status'], 'date' => $c['reported_on']];
}, $mine('SELECT * FROM concerns WHERE %s ORDER BY id'));

$bank = array_map(function ($b) { return ['ref' => $b['reference_no'], 'amount' => (float) $b['amount']]; }, db()->query('SELECT * FROM bank_records')->fetchAll());
respond(['payments' => $payments, 'ledger' => (object) $ledger, 'concerns' => $concerns, 'bankRecords' => $bank,
    'duesNow' => current_month_key(), 'duesLast' => last_month_key()]);
