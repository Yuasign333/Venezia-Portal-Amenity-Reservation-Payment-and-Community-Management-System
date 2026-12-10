<?php
// Amenities and announcements (public ones for visitors), plus the visitor log for staff.
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/content_rules.php';
ensure_content();

$me = null;
if (!empty($_SESSION['user_id'])) {
    $q = db()->prepare("SELECT * FROM users WHERE id = ? AND status = 'active'");
    $q->execute([$_SESSION['user_id']]);
    $me = $q->fetch() ?: null;
}
$role = $me['role'] ?? '';

$amenities = array_map(function ($a) {
    return [
        'id' => $a['id'], 'name' => $a['name'], 'blurb' => $a['blurb'], 'photo' => $a['photo'], 'feeType' => $a['fee_type'],
        'memberRate' => (float) $a['member_rate'], 'guestRate' => (float) $a['guest_rate'], 'rentalFee' => (float) $a['rental_fee'],
        'approval' => (bool) $a['needs_approval'], 'residentsOnly' => (bool) $a['residents_only'], 'capacity' => (int) $a['capacity'],
        'maxHours' => $a['max_hours'] === null ? null : (int) $a['max_hours'], 'status' => $a['status'],
    ];
}, db()->query("SELECT * FROM amenities ORDER BY FIELD(id, 'court', 'pool', 'tennis', 'events') = 0, FIELD(id, 'court', 'pool', 'tennis', 'events'), name")->fetchAll());

$audiences = ['homeowner' => ['all', 'homeowners'], 'tenant' => ['all', 'tenants']][$role] ?? ['all'];
$announcements = [];
foreach (db()->query('SELECT * FROM announcements ORDER BY id') as $a) {
    if ($role !== 'admin' && ($a['archived'] || !in_array($a['audience'], $audiences, true))) continue;
    $announcements[] = ['id' => (int) $a['id'], 'title' => $a['title'], 'category' => $a['category'], 'audience' => $a['audience'],
        'start' => $a['start_date'], 'end' => $a['end_date'], 'body' => $a['body'], 'poster' => (string) $a['poster'], 'archived' => (bool) $a['archived']];
}

$visitors = []; $residents = [];
if ($role === 'admin' || $role === 'guard') {
    foreach (db()->query('SELECT * FROM visitors ORDER BY id DESC LIMIT 500') as $v) {
        $visitors[] = ['id' => (int) $v['id'], 'guardId' => (int) $v['guard_id'], 'hostId' => (int) $v['host_id'], 'name' => $v['name'],
            'purpose' => (string) $v['purpose'], 'plate' => (string) $v['plate'], 'date' => $v['visit_date'],
            'timeIn' => substr($v['time_in'], 0, 5), 'timeOut' => $v['time_out'] ? substr($v['time_out'], 0, 5) : '', 'archived' => (bool) $v['archived']];
    }
    // the guard needs the resident list to pick who is being visited
    foreach (db()->query("SELECT id, name, role, block_lot, status FROM users WHERE role IN ('homeowner','tenant')") as $u) {
        $residents[] = ['id' => (int) $u['id'], 'name' => $u['name'], 'role' => $u['role'], 'blockLot' => $u['block_lot'], 'status' => $u['status']];
    }
}
respond(['amenities' => $amenities, 'announcements' => $announcements, 'visitors' => $visitors, 'residents' => $residents]);
