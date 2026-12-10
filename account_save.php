<?php
// Admin only: edit a resident or guard account, or add a guard.
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/content_rules.php';
$in = json_input();
require_admin();

$id = (int) ($in['id'] ?? 0);
$name = text_field($in, 'name', 120, 'name');
$email = text_field($in, 'email', 190, 'email');
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) respond(['error' => 'Please enter a valid email address'], 422);

$old = null;
if ($id) {
    $q = db()->prepare("SELECT * FROM users WHERE id = ? AND role <> 'admin'");
    $q->execute([$id]);
    $old = $q->fetch();
    if (!$old) respond(['error' => 'Account not found'], 404);
}
$q = db()->prepare('SELECT 1 FROM users WHERE email = ? AND id <> ?');
$q->execute([$email, $id]);
if ($q->fetch()) respond(['error' => 'That email is already used'], 409);

if (!$old) {
    $pass = (string) ($in['password'] ?? '');
    if (strlen($pass) < 8) respond(['error' => 'The temporary password must be at least 8 characters'], 422);
    db()->prepare("INSERT INTO users (name, email, password_hash, role, status, note) VALUES (?, ?, ?, 'guard', 'active', 'Contractual guard')")
        ->execute([$name, $email, password_hash($pass, PASSWORD_DEFAULT)]);
    respond(['ok' => true]);
}

$lot = $old['block_lot'];
if ($old['role'] !== 'guard') {
    $lot = text_field($in, 'blockLot', 60, 'Block and lot');
    $norm = function ($t) { return preg_replace('/[^a-z0-9]/', '', strtolower($t)); };
    if ($old['role'] === 'homeowner' && $norm($lot) !== $norm($old['block_lot'])) {
        $q = db()->prepare("SELECT block_lot FROM users WHERE role = 'homeowner' AND status IN ('active','pending') AND id <> ?");
        $q->execute([$id]);
        foreach ($q as $o) if ($norm($o['block_lot']) === $norm($lot)) respond(['error' => 'A homeowner is already registered for that Block and lot'], 409);
    }
}
db()->beginTransaction();
db()->prepare('UPDATE users SET name = ?, email = ?, block_lot = ? WHERE id = ?')->execute([$name, $email, $lot, $id]);
// tenants keep pointing at their owner after a rename
if ($old['role'] === 'homeowner' && $name !== $old['name']) {
    db()->prepare("UPDATE users SET owner_name = ? WHERE role = 'tenant' AND owner_name = ?")->execute([$name, $old['name']]);
}
db()->commit();
respond(['ok' => true]);
