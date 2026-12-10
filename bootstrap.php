<?php
// Shared setup for every API file.
require __DIR__ . '/../db.php';
date_default_timezone_set('Asia/Manila');

session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(array $data, int $code = 200) {
    http_response_code($code);
    echo json_encode($data);
    exit;
}

// Only accept JSON sent by POST, and return it as an array.
function json_input(): array {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) {
        respond(['error' => 'Invalid request'], 400);
    }
    $data = json_decode(file_get_contents('php://input'), true);
    return is_array($data) ? $data : [];
}

// The user fields that are safe to send to the browser (never the password hash).
function public_user(array $u): array {
    return [
        'id' => (int) $u['id'], 'name' => $u['name'], 'email' => $u['email'], 'role' => $u['role'],
        'status' => $u['status'], 'blockLot' => $u['block_lot'],
        'ownerName' => $u['owner_name'], 'phone' => $u['phone'], 'note' => $u['note'] ?? null,
    ];
}

// Stops the request unless an active admin is signed in.
function require_admin(): int {
    if (empty($_SESSION['user_id'])) respond(['error' => 'Please log in again'], 401);
    $q = db()->prepare("SELECT id FROM users WHERE id = ? AND role = 'admin' AND status = 'active'");
    $q->execute([$_SESSION['user_id']]);
    if (!$q->fetch()) respond(['error' => 'Admins only'], 403);
    return (int) $_SESSION['user_id'];
}

// Proof documents are stored outside htdocs (C:\xampp\venezia_uploads) so nobody can browse to them.
function upload_dir(): string {
    return dirname(__DIR__, 3) . '/venezia_uploads';
}

// Stops the request unless an active user is signed in, and returns that user.
function require_user(): array {
    if (empty($_SESSION['user_id'])) respond(['error' => 'Please log in again'], 401);
    $q = db()->prepare("SELECT * FROM users WHERE id = ? AND status = 'active'");
    $q->execute([$_SESSION['user_id']]);
    $u = $q->fetch();
    if (!$u) respond(['error' => 'Please log in again'], 401);
    return $u;
}
