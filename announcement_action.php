<?php
// Admin only: post, edit, archive, restore or delete an announcement.
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/content_rules.php';
$in = json_input();
require_admin();
ensure_content();
$action = (string) ($in['action'] ?? '');
$id = (int) ($in['id'] ?? 0);

if ($action !== 'save' || $id) {
    $q = db()->prepare('SELECT 1 FROM announcements WHERE id = ?');
    $q->execute([$id]);
    if (!$q->fetch()) respond(['error' => 'Announcement not found'], 404);
}
if ($action === 'save') {
    $title = text_field($in, 'title', 160, 'title');
    $body = text_field($in, 'body', 5000, 'body');
    $category = (string) ($in['category'] ?? '');
    $audience = (string) ($in['audience'] ?? '');
    $start = (string) ($in['start'] ?? ''); $end = (string) ($in['end'] ?? '');
    if (!in_array($category, ['General', 'Maintenance', 'Event'], true) || !in_array($audience, ['all', 'homeowners', 'tenants'], true)) respond(['error' => 'Pick a category and audience'], 422);
    if (!valid_day($start) || !valid_day($end)) respond(['error' => 'Please fill in the dates'], 422);
    if ($end < $start) respond(['error' => 'The end date cannot be before the start date'], 422);
    $poster = store_image((string) ($in['poster'] ?? ''));
    if ($id) {
        db()->prepare('UPDATE announcements SET title=?, category=?, audience=?, start_date=?, end_date=?, body=?, poster=? WHERE id=?')
            ->execute([$title, $category, $audience, $start, $end, $body, $poster, $id]);
    } else {
        add_announcement($title, $category, $audience, $start, $end, $body, $poster);
    }
} elseif ($action === 'archive' || $action === 'restore') {
    db()->prepare('UPDATE announcements SET archived = ? WHERE id = ?')->execute([$action === 'archive' ? 1 : 0, $id]);
} elseif ($action === 'delete') {
    db()->prepare('DELETE FROM announcements WHERE id = ?')->execute([$id]);
} else {
    respond(['error' => 'Unknown action'], 422);
}
respond(['ok' => true]);
