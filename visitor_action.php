<?php
// Security guard only: log visitors in and out, archive, export and delete their records.
// Times are taken from the server clock.
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/content_rules.php';
$in = json_input();
$me = require_user();
if ($me['role'] !== 'guard') respond(['error' => 'Only the security guard can do this'], 403);
$action = (string) ($in['action'] ?? '');

if ($action === 'checkin') {
    $name = text_field($in, 'name', 120, 'visitor name');
    $plate = text_field($in, 'plate', 30, 'plate number', false);
    $purpose = (string) ($in['purpose'] ?? '');
    if (!in_array($purpose, ['Visitor', 'Delivery', 'Maintenance', 'Worker'], true)) respond(['error' => 'Pick a purpose'], 422);
    $q = db()->prepare("SELECT id FROM users WHERE id = ? AND role IN ('homeowner','tenant') AND status = 'active'");
    $q->execute([(int) ($in['hostId'] ?? 0)]);
    $host = $q->fetchColumn();
    if (!$host) respond(['error' => 'Pick the person to visit from the list'], 422);
    db()->prepare('INSERT INTO visitors (guard_id, host_id, name, purpose, plate, visit_date, time_in) VALUES (?,?,?,?,?,?,?)')
        ->execute([$me['id'], $host, $name, $purpose, $plate, date('Y-m-d'), date('H:i:s')]);
    respond(['ok' => true]);
}
if ($action === 'checkout') {
    $q = db()->prepare('UPDATE visitors SET time_out = ? WHERE id = ? AND time_out IS NULL');
    $q->execute([date('H:i:s'), (int) ($in['id'] ?? 0)]);
    if (!$q->rowCount()) respond(['error' => 'This visitor is already checked out'], 409);
    respond(['ok' => true]);
}
// Turns the ids sent by the page into a clean list
function id_list(array $in): array {
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($in['ids'] ?? [])), fn($i) => $i > 0)));
    if (!$ids) respond(['error' => 'No records were selected'], 422);
    return $ids;
}

if ($action === 'archive') {
    $ids = id_list($in);
    $marks = implode(',', array_fill(0, count($ids), '?'));
    // only visitors who have already checked out can be archived
    db()->prepare("UPDATE visitors SET archived = ? WHERE id IN ($marks) AND time_out IS NOT NULL")
        ->execute(array_merge([empty($in['archived']) ? 0 : 1], $ids));
    respond(['ok' => true]);
}
if ($action === 'export') {
    $rows = db()->query('SELECT v.id, v.visit_date, v.name, v.purpose, v.plate, v.time_in, v.time_out,
            h.name AS host_name, h.block_lot, g.name AS guard_name
        FROM visitors v JOIN users h ON h.id = v.host_id JOIN users g ON g.id = v.guard_id
        WHERE v.archived = 1 AND v.time_out IS NOT NULL ORDER BY v.visit_date, v.time_in, v.id')->fetchAll();
    $records = [];
    foreach ($rows as $v) {
        $records[] = ['id' => (int) $v['id'], 'date' => $v['visit_date'], 'name' => $v['name'], 'purpose' => (string) $v['purpose'],
            'plate' => (string) $v['plate'], 'host' => $v['host_name'], 'blockLot' => (string) $v['block_lot'],
            'timeIn' => substr($v['time_in'], 0, 5), 'timeOut' => substr($v['time_out'], 0, 5), 'guard' => $v['guard_name']];
    }
    respond(['records' => $records]);
}
if ($action === 'delete') {
    $ids = id_list($in);
    $marks = implode(',', array_fill(0, count($ids), '?'));
    // only archived records can be deleted; one restored in the meantime is left alone
    $q = db()->prepare("DELETE FROM visitors WHERE id IN ($marks) AND archived = 1 AND time_out IS NOT NULL");
    $q->execute($ids);
    respond(['ok' => true, 'deleted' => $q->rowCount()]);
}
respond(['error' => 'Unknown action'], 422);
