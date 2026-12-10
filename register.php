<?php
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/mailer.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') respond(['error' => 'Invalid request'], 400);

function field(string $name): string { return trim((string) ($_POST[$name] ?? '')); }
function norm_lot(string $t): string { return preg_replace('/[^a-z0-9]/', '', strtolower($t)); }

$name = field('name'); $email = field('email'); $lot = field('lot'); $role = field('role');
$owner = field('ownerName'); $pass = (string) ($_POST['password'] ?? '');
$needed = ['homeowner' => 2, 'tenant' => 3];

if (!isset($needed[$role])) respond(['error' => 'Please fill in all fields'], 422);
if ($name === '' || $email === '' || $pass === '' || $lot === '') respond(['error' => 'Please fill in all fields'], 422);
if (strlen($name) > 120 || strlen($lot) > 60 || strlen($owner) > 120 || strlen($email) > 190) respond(['error' => 'One of the fields is too long'], 422);
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) respond(['error' => 'Please enter a valid email address'], 422);
if (strlen($pass) < 8) respond(['error' => 'Password must be at least 8 characters'], 422);
if ($role === 'tenant' && $owner === '') respond(['error' => "Please enter the owner's name"], 422);

// Check every proof file before saving anything
$allowed = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
$files = [];
for ($i = 0; $i < $needed[$role]; $i++) {
    $f = $_FILES["proof$i"] ?? null;
    if (!$f || $f['error'] !== UPLOAD_ERR_OK) respond(['error' => 'Please attach every proof document (under 5 MB each)'], 422);
    if ($f['size'] > 5 * 1024 * 1024) respond(['error' => 'File is too large. Pick one under 5 MB'], 422);
    $type = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!isset($allowed[$type])) respond(['error' => 'Proof files must be PDF, JPG, PNG or WEBP'], 422);
    $files[] = ['tmp' => $f['tmp_name'], 'name' => substr(basename($f['name']), 0, 200), 'type' => $type, 'stored' => bin2hex(random_bytes(16)) . '.' . $allowed[$type]];
}

$saved = [];
try {
    $pdo = db();
    $q = $pdo->prepare('SELECT 1 FROM users WHERE email = ?');
    $q->execute([$email]);
    if ($q->fetch()) respond(['error' => 'That email is already registered'], 409);

    $owners = $pdo->query("SELECT name, block_lot, status FROM users WHERE role = 'homeowner' AND status IN ('active','pending')")->fetchAll();
    $sameLot = array_filter($owners, function ($o) use ($lot) { return norm_lot($o['block_lot']) === norm_lot($lot); });
    if ($role === 'homeowner' && $sameLot) respond(['error' => 'A homeowner is already registered for that Block and lot. Please contact the HOA'], 409);
    if ($role === 'tenant') {
        $match = array_filter($sameLot, function ($o) use ($owner) { return $o['status'] === 'active' && strcasecmp(trim($o['name']), $owner) === 0; });
        if (!$match) respond(['error' => "We could not find that owner at this Block and lot. Check the owner's full name and the lot"], 422);
    }

    if (!is_dir(upload_dir()) && !mkdir(upload_dir(), 0750, true)) throw new RuntimeException('Cannot create the upload folder');

    $pdo->beginTransaction();
    $pdo->prepare("INSERT INTO users (name, email, password_hash, role, block_lot, status, owner_name) VALUES (?, ?, ?, ?, ?, 'pending', ?)")
        ->execute([$name, $email, password_hash($pass, PASSWORD_DEFAULT), $role, $lot, $role === 'tenant' ? $owner : null]);
    $userId = (int) $pdo->lastInsertId();

    $add = $pdo->prepare('INSERT INTO registration_proofs (user_id, file_name, file_path, file_type) VALUES (?, ?, ?, ?)');
    foreach ($files as $f) {
        $path = upload_dir() . '/' . $f['stored'];
        if (!move_uploaded_file($f['tmp'], $path)) throw new RuntimeException('Cannot save a proof file');
        $saved[] = $path;
        $add->execute([$userId, $f['name'], $f['stored'], $f['type']]);
    }

    $text = "$name ($role, $lot) is waiting for approval.";
    $pdo->prepare("INSERT INTO notifications (user_id, title, body, page) SELECT id, 'New registration', ?, 'registrations' FROM users WHERE role = 'admin' AND status = 'active'")
        ->execute([$text]);
    $pdo->commit();
} catch (Exception $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    foreach ($saved as $path) @unlink($path);
    error_log($e->getMessage());
    respond(['error' => 'Could not save the registration. Check that MySQL is running'], 500);
}

// The registration is already saved, so a mail problem must not fail it
$mail = send_admin_email('[Venezia] New registration waiting for approval',
    "$text\n\nSubmitted: " . date('M j, Y g:i A') . "\n\nOpen the portal and go to Registrations to review the proof documents.");
if (!$mail['ok']) error_log('Venezia mail: ' . $mail['error']);

respond(['ok' => true]);
