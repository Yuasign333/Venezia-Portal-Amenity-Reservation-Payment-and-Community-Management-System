<?php
// GET: my notifications. POST {id} or {all:true}: mark as read.
require __DIR__ . '/bootstrap.php';
if (empty($_SESSION['user_id'])) respond(['error' => 'Please log in again'], 401);
$me = (int) $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $in = json_input();
    if (!empty($in['all'])) db()->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ?')->execute([$me]);
    else db()->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND id = ?')->execute([$me, (int) ($in['id'] ?? 0)]);
    respond(['ok' => true]);
}
$q = db()->prepare('SELECT id, title, body, page, page_filter, is_read, UNIX_TIMESTAMP(created_at) AS ts FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 30');
$q->execute([$me]);
respond(['notifications' => array_map(function ($n) {
    return ['id' => (int) $n['id'], 'title' => $n['title'], 'text' => $n['body'], 'page' => $n['page'], 'filter' => $n['page_filter'], 'read' => (bool) $n['is_read'], 'ts' => $n['ts'] * 1000];
}, $q->fetchAll())]);
