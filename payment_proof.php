<?php
// Shows a payment proof to an admin, or to the resident who sent it.
require __DIR__ . '/bootstrap.php';
$me = require_user();

$q = db()->prepare('SELECT * FROM payments WHERE id = ?');
$q->execute([(int) ($_GET['id'] ?? 0)]);
$p = $q->fetch();
$allowed = $p && ($me['role'] === 'admin' || (int) $p['user_id'] === (int) $me['id']);
$path = $allowed && $p['proof_path'] ? upload_dir() . '/' . basename($p['proof_path']) : '';
if (!$path || !is_file($path)) respond(['error' => 'File not found'], 404);

header('Content-Type: ' . $p['proof_type']);
header('X-Content-Type-Options: nosniff');
header("Content-Disposition: inline; filename*=UTF-8''" . rawurlencode($p['proof_name']));
header('Content-Length: ' . filesize($path));
readfile($path);
