<?php
require __DIR__ . '/bootstrap.php';

json_input();
$_SESSION = [];
$c = session_get_cookie_params();
setcookie(session_name(), '', time() - 3600, $c['path']);
session_destroy();
respond(['ok' => true]);
