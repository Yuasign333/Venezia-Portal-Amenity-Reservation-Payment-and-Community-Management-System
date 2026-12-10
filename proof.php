<?php
// Admin only: shows one proof document.
require __DIR__ . '/bootstrap.php';
require_admin();

$q = db()->prepare('SELECT * FROM registration_proofs WHERE id = ?');
$q->execute([(int) ($_GET['id'] ?? 0)]);
$p = $q->fetch();
$path = $p ? upload_dir() . '/' . basename($p['file_path']) : '';
if (!$p || !is_file($path)) respond(['error' => 'File not found'], 404);

header('Content-Type: ' . $p['file_type']);
header('X-Content-Type-Options: nosniff');
header("Content-Disposition: inline; filename*=UTF-8''" . rawurlencode($p['file_name']));
header('Content-Length: ' . filesize($path));
readfile($path);
