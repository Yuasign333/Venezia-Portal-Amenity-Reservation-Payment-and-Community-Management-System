<?php
// Admin only: approve, reject, block, deactivate or reactivate an account.
// An applicant is emailed when their registration is approved.
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/mailer.php';

// DEMO ONLY: true sends the approval email to the admin's inbox ('to' in mail_config.php).
// Change to false to send it to the applicant's own email address.
const APPROVAL_EMAIL_DEMO = true;
$in = json_input();
require_admin();

$id = (int) ($in['id'] ?? 0);
$status = (string) ($in['status'] ?? '');
if (!in_array($status, ['active', 'rejected', 'blocked', 'inactive'], true)) respond(['error' => 'Unknown status'], 422);

$q = db()->prepare("SELECT * FROM users WHERE id = ? AND role <> 'admin'");
$q->execute([$id]);
$u = $q->fetch();
if (!$u) respond(['error' => 'This account is not in the database yet'], 404);
if ($status === 'rejected' && $u['status'] !== 'pending') respond(['error' => 'Only pending registrations can be rejected'], 409);

$approving = $u['status'] === 'pending' && $status === 'active';
if ($approving) {
    // only one approval can win, so the applicant is never emailed twice
    $q = db()->prepare("UPDATE users SET status = 'active' WHERE id = ? AND status = 'pending'");
    $q->execute([$id]);
    if (!$q->rowCount()) respond(['error' => 'This registration was already handled'], 409);
} else {
    db()->prepare('UPDATE users SET status = ? WHERE id = ?')->execute([$status, $id]);
}
if (!$approving) respond(['ok' => true]);

if ($u['role'] === 'homeowner') {
    db()->prepare("INSERT IGNORE INTO dues_ledger (user_id, dues_year, dues_month, status) VALUES (?, ?, ?, 'unpaid')")
        ->execute([$id, date('Y'), date('n')]);
}
session_write_close();     // sending can take a few seconds; other requests should not wait for it

// The account is already approved, so a mail problem must not undo it
$mail = send_email(APPROVAL_EMAIL_DEMO ? null : $u['email'], '[Venezia] Your registration has been approved',
    "Hello {$u['name']},\n\n"
    . "Your registration as a {$u['role']} ({$u['block_lot']}) has been approved by the HOA.\n\n"
    . "You can now log in to the Venezia Portal with this email address ({$u['email']}) and the password you chose when you registered.\n\n"
    . "Venezia Subdivision HOA"
    . (APPROVAL_EMAIL_DEMO ? "\n\n(Demo: sent to the admin inbox instead of {$u['email']}.)" : ''));
if (!$mail['ok']) error_log('Venezia mail: ' . $mail['error']);
respond(['ok' => true, 'mail' => ['sent' => $mail['ok'], 'to' => APPROVAL_EMAIL_DEMO ? ($mail['to'] ?? '') : $u['email'], 'demo' => APPROVAL_EMAIL_DEMO, 'error' => $mail['error']]]);
