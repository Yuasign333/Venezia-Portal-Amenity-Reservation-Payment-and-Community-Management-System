<?php
// A resident submits a monthly dues payment or a booking payment, with an optional proof file.
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/payment_rules.php';
require __DIR__ . '/booking_rules.php';
require __DIR__ . '/mailer.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') respond(['error' => 'Invalid request'], 400);
$me = require_user();
if (!in_array($me['role'], ['homeowner', 'tenant'], true)) respond(['error' => 'Only residents can do this'], 403);
ensure_payment_columns();
ensure_dues_start();

function field(string $name): string { return trim((string) ($_POST[$name] ?? '')); }
$method = field('method');
if (!in_array($method, PAY_METHODS, true)) respond(['error' => 'Pick a payment method'], 422);

// Check the proof file before saving anything
$proof = null;
$f = $_FILES['proof'] ?? null;
if ($f && $f['error'] !== UPLOAD_ERR_NO_FILE) {
    if ($f['error'] !== UPLOAD_ERR_OK || $f['size'] > 5 * 1024 * 1024) respond(['error' => 'File is too large. Pick one under 5 MB'], 422);
    $allowed = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $type = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!isset($allowed[$type])) respond(['error' => 'The proof file must be PDF, JPG, PNG or WEBP'], 422);
    $proof = ['tmp' => $f['tmp_name'], 'name' => substr(basename($f['name']), 0, 200), 'type' => $type, 'stored' => bin2hex(random_bytes(16)) . '.' . $allowed[$type]];
}

payment_lock();
expire_unpaid_bookings();
$bookingId = (int) field('bookingId');
$months = [];
if ($bookingId) {
    $q = db()->prepare('SELECT b.*, a.name AS amenity FROM bookings b JOIN amenities a ON a.id = b.amenity_id WHERE b.id = ? AND b.user_id = ?');
    $q->execute([$bookingId, $me['id']]);
    $b = $q->fetch();
    if (!$b) respond(['error' => 'Booking not found'], 404);
    $over = $b['booking_date'] < date('Y-m-d') || ($b['booking_date'] === date('Y-m-d') && substr($b['end_time'], 0, 5) <= date('H:i'));
    if ($b['status'] === 'expired') respond(['error' => 'This booking expired because it was not paid in time. Please book again'], 409);
    if ($b['status'] !== 'approved' || $b['fee'] <= 0 || $over) respond(['error' => 'This booking cannot be paid right now'], 409);
    $q = db()->prepare("SELECT 1 FROM payments WHERE booking_id = ? AND status <> 'voided'");
    $q->execute([$bookingId]);
    if ($q->fetch()) respond(['error' => 'This booking already has a payment'], 409);
    $amount = (float) $b['fee'];
    $for = "{$b['amenity']} booking on " . date('M j, Y', strtotime($b['booking_date']));
    $title = 'New booking payment';
} else {
    if ($me['role'] !== 'homeowner') respond(['error' => 'Only homeowners pay monthly dues'], 403);
    $months = clean_months(json_decode(field('months'), true), (int) $me['id']);
    $amount = count($months) * MONTHLY_DUES;
    $for = 'monthly dues for ' . month_names($months);
    $title = 'New monthly dues payment';
}
$ref = $method === 'Cash' ? '' : clean_reference(field('ref'));     // cash has no reference number
$text = "{$me['name']} ({$me['block_lot']}) paid PHP " . number_format($amount) . " for $for.";

try {
    if ($proof) {
        if (!is_dir(upload_dir()) && !mkdir(upload_dir(), 0750, true)) throw new RuntimeException('Cannot create the upload folder');
        if (!move_uploaded_file($proof['tmp'], upload_dir() . '/' . $proof['stored'])) throw new RuntimeException('Cannot save the proof file');
    }
    db()->beginTransaction();
    add_payment((int) $me['id'], $bookingId ?: null, $months, $amount, $method, $ref, 'pending', $proof);
    alert_admins($title, $text, 'payments');
    db()->commit();
} catch (Exception $e) {
    if (db()->inTransaction()) db()->rollBack();
    if ($proof) @unlink(upload_dir() . '/' . $proof['stored']);
    error_log($e->getMessage());
    respond(['error' => 'Could not save the payment. Please try again'], 500);
}

// The payment is already saved, so a mail problem must not fail it
$mail = send_admin_email("[Venezia] $title",
    "$text\n\nMethod: $method\nReference: " . ($ref === '' ? 'none (cash)' : $ref) . "\nProof attached: " . ($proof ? 'yes' : 'no') . "\n\nOpen the portal and go to Payments to verify it.");
if (!$mail['ok']) error_log('Venezia mail: ' . $mail['error']);
respond(['ok' => true]);
