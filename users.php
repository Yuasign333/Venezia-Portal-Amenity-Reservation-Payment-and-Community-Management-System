<?php
// Admin only: every resident and guard account, with proof documents.
require __DIR__ . '/bootstrap.php';
require_admin();

$proofs = [];
foreach (db()->query('SELECT * FROM registration_proofs ORDER BY id') as $p) {
    $proofs[$p['user_id']][] = ['name' => $p['file_name'], 'type' => $p['file_type'], 'url' => 'api/proof.php?id=' . $p['id']];
}
$list = [];
foreach (db()->query("SELECT * FROM users WHERE role <> 'admin' ORDER BY id") as $u) {
    $list[] = public_user($u) + ['proof' => $proofs[$u['id']] ?? []];
}
respond(['users' => $list]);
