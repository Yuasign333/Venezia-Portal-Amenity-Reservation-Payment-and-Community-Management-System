<?php
// Admin only: add or edit an amenity, or change its status (which also posts an announcement).
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/content_rules.php';
$in = json_input();
require_admin();
ensure_content();
$action = (string) ($in['action'] ?? '');
$id = (string) ($in['id'] ?? '');

$old = null;
if ($id !== '') {
    $q = db()->prepare('SELECT * FROM amenities WHERE id = ?');
    $q->execute([$id]);
    $old = $q->fetch();
    if (!$old) respond(['error' => 'Amenity not found'], 404);
}

if ($action === 'status') {
    $status = (string) ($in['status'] ?? '');
    $texts = ['open' => 'is open again', 'maintenance' => 'is under maintenance', 'inactive' => 'is no longer available'];
    if (!$old || !isset($texts[$status])) respond(['error' => 'Unknown status'], 422);
    if ($old['status'] !== $status) {
        db()->beginTransaction();
        db()->prepare('UPDATE amenities SET status = ? WHERE id = ?')->execute([$status, $id]);
        $text = "{$old['name']} {$texts[$status]}";
        add_announcement($text, 'Maintenance', 'all', date('Y-m-d'), date('Y-m-d', strtotime('+7 days')), "Status update: the $text.", '');
        db()->commit();
    }
    respond(['ok' => true]);
}

if ($action !== 'save') respond(['error' => 'Unknown action'], 422);
$name = text_field($in, 'name', 100, 'amenity name');
$blurb = text_field($in, 'blurb', 255, 'short description', false) ?: 'Available for booking';
if (preg_match('/[<>]/', $name . $blurb)) respond(['error' => 'Please do not use < or > in the name or description'], 422);
$feeType = (string) ($in['feeType'] ?? '');
if (!in_array($feeType, ['per_hour', 'per_guest', 'free'], true)) respond(['error' => 'Pick a fee type'], 422);
$money = [];
foreach (['memberRate', 'guestRate', 'rentalFee'] as $k) {
    $v = $in[$k] ?? 0;
    if (!is_numeric($v) || $v < 0 || $v > 1000000) respond(['error' => 'Rates cannot be negative or too large'], 422);
    $money[$k] = (float) $v;
}
if ($feeType === 'free') $money['memberRate'] = $money['guestRate'] = 0;
$capacity = filter_var($in['capacity'] ?? null, FILTER_VALIDATE_INT);
if ($capacity === false || $capacity < 1 || $capacity > 10000) respond(['error' => 'Capacity must be a whole number of at least 1'], 422);
$approval = !empty($in['approval']) ? 1 : 0;
// null means "keep the built-in photo"
$photo = array_key_exists('photo', $in) && $in['photo'] !== null ? store_image((string) $in['photo']) : ($old['photo'] ?? null);

if ($old) {
    db()->prepare('UPDATE amenities SET name=?, blurb=?, photo=?, fee_type=?, member_rate=?, guest_rate=?, rental_fee=?, needs_approval=?, capacity=? WHERE id=?')
        ->execute([$name, $blurb, $photo, $feeType, $money['memberRate'], $money['guestRate'], $money['rentalFee'], $approval, $capacity, $id]);
} else {
    db()->prepare("INSERT INTO amenities (id, name, blurb, photo, fee_type, member_rate, guest_rate, rental_fee, needs_approval, residents_only, capacity, status) VALUES (?,?,?,?,?,?,?,?,?,0,?,'open')")
        ->execute(['a' . bin2hex(random_bytes(6)), $name, $blurb, $photo, $feeType, $money['memberRate'], $money['guestRate'], $money['rentalFee'], $approval, $capacity]);
}
respond(['ok' => true]);
