<?php
// Open http://localhost/venezia/mail_test.php to send yourself a test email.
if (!in_array($_SERVER['REMOTE_ADDR'], ['127.0.0.1', '::1'], true)) { http_response_code(403); exit('Only from this computer'); }
require __DIR__ . '/api/mailer.php';
header('Content-Type: text/plain; charset=utf-8');
$r = send_admin_email('[Venezia] Test email', 'If you can read this, email alerts are working.');
echo $r['ok'] ? "Test email sent. Check your inbox.\n" : "Not sent: {$r['error']}\n";
