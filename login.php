<?php
require __DIR__ . '/bootstrap.php';

$in = json_input();
$email = trim((string) ($in['email'] ?? ''));
$pass  = (string) ($in['password'] ?? '');

try {
    $q = db()->prepare('SELECT * FROM users WHERE email = ?');
    $q->execute([$email]);
    $user = $q->fetch();
} catch (PDOException $e) {
    error_log($e->getMessage());
    respond(['error' => 'Database error. Check that MySQL is running'], 500);
}

if (!$user || !password_verify($pass, $user['password_hash'])) {
    respond(['error' => 'Wrong email or password'], 401);
}

$blocked = [
    'pending'  => 'Your account is waiting for admin approval',
    'rejected' => 'Your registration was rejected. Please contact the HOA',
    'blocked'  => 'Your account is blocked. Please contact the HOA',
    'inactive' => 'Your account is inactive. Please contact the HOA',
];
if (isset($blocked[$user['status']])) {
    respond(['error' => $blocked[$user['status']]], 403);
}

session_regenerate_id(true);
$_SESSION['user_id'] = (int) $user['id'];
respond(['user' => public_user($user)]);
