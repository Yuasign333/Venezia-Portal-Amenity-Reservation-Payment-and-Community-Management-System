<?php
// Residents report a concern; admins mark it resolved.
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/payment_rules.php';
require __DIR__ . '/mailer.php';
$in = json_input();
$me = require_user();
$action = (string) ($in['action'] ?? '');

if ($action === 'create') {
    if (!in_array($me['role'], ['homeowner', 'tenant'], true)) respond(['error' => 'Only residents can do this'], 403);
    $labels = ['noise' => 'Noise complaint', 'maintenance' => 'Maintenance', 'security' => 'Security', 'billing' => 'Billing'];
    $cat = (string) ($in['category'] ?? '');
    $subject = trim((string) ($in['subject'] ?? ''));
    $desc = trim((string) ($in['description'] ?? ''));
    if (!isset($labels[$cat]) || $subject === '' || $desc === '') respond(['error' => 'Please fill in the category, subject and description'], 422);
    if (strlen($subject) > 160) respond(['error' => 'Please shorten the subject'], 422);
    if (strlen($desc) > 3000) respond(['error' => 'Please shorten the description'], 422);
    db()->beginTransaction();
    db()->prepare('INSERT INTO concerns (user_id, category, subject, description, reported_on) VALUES (?,?,?,?,?)')
        ->execute([$me['id'], $cat, $subject, $desc, date('Y-m-d')]);
    alert_admins('New concern reported', "{$me['name']}: $subject", 'reports');
    db()->commit();
    $mail = send_admin_email('[Venezia] New concern reported',
        "{$me['name']} ({$me['block_lot']}) reported a concern.\n\nCategory: {$labels[$cat]}\nSubject: $subject\n\n$desc\n\nOpen the portal and go to the Report Log.");
    if (!$mail['ok']) error_log('Venezia mail: ' . $mail['error']);
    respond(['ok' => true]);
}
if ($action === 'resolve') {
    if ($me['role'] !== 'admin') respond(['error' => 'Admins only'], 403);
    $q = db()->prepare("SELECT * FROM concerns WHERE id = ? AND status = 'open'");
    $q->execute([(int) ($in['id'] ?? 0)]);
    $c = $q->fetch();
    if (!$c) respond(['error' => 'This report is already resolved'], 409);
    db()->prepare("UPDATE concerns SET status = 'resolved' WHERE id = ?")->execute([$c['id']]);
    db()->prepare("INSERT INTO notifications (user_id, title, body, page) VALUES (?, 'Report resolved', ?, 'concern')")
        ->execute([$c['user_id'], "The HOA marked your report \"{$c['subject']}\" as resolved."]);
    respond(['ok' => true]);
}
respond(['error' => 'Unknown action'], 422);
