<?php
// Bookings for the signed-in user. Residents only see the time slots of other people's bookings.
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/booking_rules.php';
$me = require_user();
expire_unpaid_bookings();
$staff = in_array($me['role'], ['admin', 'guard'], true);

$moves = [];
foreach (db()->query('SELECT *, UNIX_TIMESTAMP(requested_at) AS ts FROM reschedule_requests ORDER BY id') as $r) $moves[$r['booking_id']] = $r;   // latest wins

$list = []; $people = [];
foreach (db()->query('SELECT b.*, u.name, u.role, u.block_lot FROM bookings b JOIN users u ON u.id = b.user_id ORDER BY b.id') as $b) {
    $mine = (int) $b['user_id'] === (int) $me['id'];
    $row = [
        'id' => (int) $b['id'], 'userId' => (int) $b['user_id'], 'amenityId' => $b['amenity_id'], 'date' => $b['booking_date'],
        'start' => substr($b['start_time'], 0, 5), 'end' => substr($b['end_time'], 0, 5), 'status' => $b['status'],
        'residents' => (int) $b['residents'], 'guests' => (int) $b['guests'], 'fee' => 0, 'notes' => '',
    ];
    if ($b['mode']) $row['mode'] = $b['mode'];
    if ($staff || $mine) {
        $row['fee'] = (float) $b['fee'];
        $row['notes'] = (string) $b['notes'];
        if ($b['status'] === 'approved' && $b['pay_due_at']) $row['payDue'] = strtotime($b['pay_due_at']) * 1000;
        if ($b['moved_from_date']) $row['movedFrom'] = ['date' => $b['moved_from_date'], 'start' => substr($b['moved_from_start'], 0, 5), 'end' => substr($b['moved_from_end'], 0, 5)];
        $m = $moves[$b['id']] ?? null;
        if ($m && in_array($m['status'], ['pending', 'declined'], true)) {
            $row['reschedule'] = ['date' => $m['new_date'], 'start' => substr($m['new_start'], 0, 5), 'end' => substr($m['new_end'], 0, 5),
                'reason' => (string) $m['reason'], 'status' => $m['status'], 'adminNote' => (string) $m['admin_note'], 'requestedAt' => $m['ts'] * 1000];
        }
    }
    if ($staff) $people[$b['user_id']] = ['id' => (int) $b['user_id'], 'name' => $b['name'], 'role' => $b['role'], 'blockLot' => $b['block_lot']];
    $list[] = $row;
}
respond(['bookings' => $list, 'people' => array_values($people), 'now' => time() * 1000]);
