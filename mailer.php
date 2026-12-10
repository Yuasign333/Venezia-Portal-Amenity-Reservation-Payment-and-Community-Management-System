<?php
// Sends email through the Gmail account set in ../mail_config.php
date_default_timezone_set('Asia/Manila');
// An alert to the admin (the 'to' address in mail_config.php)
function send_admin_email(string $subject, string $body): array {
    return send_email(null, $subject, $body);
}

// $to = null means the admin
function send_email(?string $to, string $subject, string $body): array {
    $file = __DIR__ . '/../mail_config.php';
    if (!is_file($file)) return ['ok' => false, 'error' => 'mail_config.php is missing'];
    $c = require $file;
    if (empty($c['enabled'])) return ['ok' => false, 'error' => 'Email is switched off in mail_config.php'];
    if (!filter_var($c['username'], FILTER_VALIDATE_EMAIL) || ($to === null && !filter_var($c['to'], FILTER_VALIDATE_EMAIL))) {
        return ['ok' => false, 'error' => 'Enter your Gmail address for username and to in mail_config.php'];
    }
    $to = $to ?? $c['to'];
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return ['ok' => false, 'error' => 'That email address is not valid'];
    $pass = str_replace(' ', '', $c['app_password'] ?? '');
    if ($pass === '') return ['ok' => false, 'error' => 'No app password entered in mail_config.php'];
    if (!function_exists('curl_init')) return ['ok' => false, 'error' => 'The PHP curl extension is not enabled in php.ini'];

    $message = 'Date: ' . date('r') . "\r\n"
        . 'From: Venezia Portal <' . $c['username'] . ">\r\n"
        . 'To: <' . $to . ">\r\n"
        . 'Subject: =?UTF-8?B?' . base64_encode($subject) . "?=\r\n"
        . "MIME-Version: 1.0\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($body));

    $local = strpos($c['smtp_url'], '//127.0.0.1') !== false;   // only for testing with a local mail server
    $sent = 0;
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => $c['smtp_url'],
        CURLOPT_USE_SSL        => $local ? CURLUSESSL_NONE : CURLUSESSL_ALL,
        CURLOPT_MAIL_FROM      => '<' . $c['username'] . '>',
        CURLOPT_MAIL_RCPT      => ['<' . $to . '>'],
        CURLOPT_UPLOAD         => true,
        CURLOPT_READFUNCTION   => function ($ch, $fp, $length) use ($message, &$sent) {
            $chunk = (string) substr($message, $sent, $length);
            $sent += strlen($chunk);
            return $chunk;
        },
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT        => 15,
    ]);
    if (!$local) {
        curl_setopt($ch, CURLOPT_USERNAME, $c['username']);
        curl_setopt($ch, CURLOPT_PASSWORD, $pass);
    }
    $ok = curl_exec($ch) !== false;
    $error = $ok ? '' : curl_error($ch);
    curl_close($ch);
    return ['ok' => $ok, 'error' => $error, 'to' => $to];
}
