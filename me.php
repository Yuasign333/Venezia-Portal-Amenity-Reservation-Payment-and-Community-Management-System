<?php
// Who is signed in? Used to keep you logged in after a page refresh.
require __DIR__ . '/bootstrap.php';

if (empty($_SESSION['user_id'])) respond(['user' => null]);

try {
    $q = db()->prepare("SELECT * FROM users WHERE id = ? AND status = 'active'");
    $q->execute([$_SESSION['user_id']]);
    $user = $q->fetch();
} catch (PDOException $e) {
    error_log($e->getMessage());
    respond(['error' => 'Database error'], 500);
}
respond(['user' => $user ? public_user($user) : null]);
