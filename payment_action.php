<?php
// Admin only: match, acknowledge, void, or record a cash or check payment.
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/payment_rules.php';
require __DIR__ . '/booking_rules.php';
$in = json_input();
require_admin();
ensure_payment_columns();
ensure_dues_start();
payment_lock();
$action = (string) ($in['action'] ?? '');

if ($action === 'record') {
    $q = db()->prepare("SELECT id FROM users WHERE id = ? AND role = 'homeowner' AND status = 'active'");
    $q->execute([(int) ($in['userId'] ?? 0)]);
    $userId = (int) $q->fetchColumn();
    if (!$userId) respond(['error' => 'Pick an active homeowner'], 422);
    $method = (string) ($in['method'] ?? '');
    if (!in_array($method, ['Cash', 'Check'], true)) respond(['error' => 'Pick Cash or Check'], 422);
    $months = clean_months($in['months'] ?? null, $userId);
    $ref = $method === 'Cash' ? '' : clean_reference((string) ($in['ref'] ?? ''));
    db()->beginTransaction();
    add_payment($userId, null, $months, count($months) * MONTHLY_DUES, $method, $ref, 'acknowledged', null);
    db()->commit();
    respond(['ok' => true]);
}

$q = db()->prepare('SELECT * FROM payments WHERE id = ?');
$q->execute([(int) ($in['id'] ?? 0)]);
$p = $q->fetch();
if (!$p) respond(['error' => 'Payment not found'], 404);

if ($action === 'match') {
    if ($p['status'] !== 'pending') respond(['error' => 'This payment is no longer pending'], 409);
    $q = db()->prepare('SELECT amount FROM bank_records WHERE LOWER(reference_no) = LOWER(?)');
    $q->execute([$p['reference_no']]);
    $bank = $q->fetchColumn();
    if ($bank === false) respond(['ok' => true, 'matched' => false, 'bankAmount' => null]);
    if ((float) $bank !== (float) $p['amount']) respond(['ok' => true, 'matched' => false, 'bankAmount' => (float) $bank]);
    db()->prepare("UPDATE payments SET status = 'matched' WHERE id = ?")->execute([$p['id']]);
    respond(['ok' => true, 'matched' => true]);
}
if ($action === 'acknowledge') {
    $manual = !empty($in['manual']);
    // cash has no reference to match, so it can be acknowledged straight away
    if (!($p['status'] === 'matched' || ($p['status'] === 'pending' && ($manual || $p['method'] === 'Cash')))) respond(['error' => 'Match this payment first'], 409);
    db()->prepare("UPDATE payments SET status = 'acknowledged', manual_ack = ? WHERE id = ?")->execute([$manual ? 1 : 0, $p['id']]);
    respond(['ok' => true]);
}
if ($action === 'void') {
    $reason = substr(trim((string) ($in['reason'] ?? '')), 0, 500);
    if ($reason === '') respond(['error' => 'Please enter a reason'], 422);
    if ($p['status'] === 'voided') respond(['error' => 'This payment is already voided'], 409);
    db()->prepare("UPDATE payments SET status = 'voided', void_reason = ? WHERE id = ?")->execute([$reason, $p['id']]);
    if ($p['booking_id']) expire_unpaid_bookings();     // a voided booking payment gets a fresh timer
    respond(['ok' => true]);
}
respond(['error' => 'Unknown action'], 422);
