<?php
// Open http://localhost/venezia/test.php to check the connection.
require __DIR__ . '/db.php';
header('Content-Type: text/plain; charset=utf-8');

try {
    $users     = db()->query('SELECT COUNT(*) FROM users')->fetchColumn();
    $amenities = db()->query('SELECT COUNT(*) FROM amenities')->fetchColumn();
    echo "Connected to the venezia database.\n";
    echo "Users: $users\n";
    echo "Amenities: $amenities\n";
} catch (PDOException $e) {
    http_response_code(500);
    echo "Could not connect: " . $e->getMessage() . "\n";
}
