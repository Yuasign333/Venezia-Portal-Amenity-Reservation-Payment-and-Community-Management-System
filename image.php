<?php
// Shows an amenity photo or announcement poster. These are public, like the pages they appear on.
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/content_rules.php';

$name = (string) ($_GET['f'] ?? '');
if (!preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $name, $m) || !is_file(image_dir() . '/' . $name)) respond(['error' => 'File not found'], 404);
header('Content-Type: ' . ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][$m[1]]);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=86400');
header('Content-Length: ' . filesize(image_dir() . '/' . $name));
readfile(image_dir() . '/' . $name);
