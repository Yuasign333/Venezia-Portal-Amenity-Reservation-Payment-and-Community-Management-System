<?php
// Shared helpers for amenities, announcements and their pictures.

// Adds the starter announcements the first time only (deleting them later does not bring them back).
function ensure_content() {
    db()->exec('CREATE TABLE IF NOT EXISTS app_flags (name VARCHAR(50) PRIMARY KEY) ENGINE=InnoDB');
    db()->beginTransaction();
    $q = db()->prepare("INSERT IGNORE INTO app_flags (name) VALUES ('announcements_seeded')");
    $q->execute();
    if ($q->rowCount() === 1) {
        $add = db()->prepare('INSERT INTO announcements (title, category, audience, start_date, end_date, body, poster) VALUES (?,?,?,?,?,?,?)');
        // oldest first, so newer posts get higher numbers
        foreach (array_reverse(require __DIR__ . '/seed_announcements.php') as $a) $add->execute($a);
    }
    db()->commit();
}

function image_dir(): string { return upload_dir() . '/images'; }

// Turns a picture from the form into what is stored in the database.
// A new upload is saved as a file; a picture that did not change is kept as it is.
function store_image(string $value): string {
    if ($value === '') return '';
    if (preg_match('#^api/image\.php\?f=[a-f0-9]{32}\.(jpg|png|webp)$#', $value)) return $value;
    if (preg_match('#^https://[^\s"\'<>]{1,500}$#', $value)) return $value;
    if (!preg_match('#^data:image/(jpeg|png|webp);base64,#', $value)) respond(['error' => 'That image could not be used. Pick a JPG or PNG'], 422);
    $data = base64_decode(substr($value, strpos($value, ',') + 1), true);
    if ($data === false || strlen($data) > 5 * 1024 * 1024) respond(['error' => 'Image is too large. Pick one under 5 MB'], 422);
    $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $type = (new finfo(FILEINFO_MIME_TYPE))->buffer($data);
    if (!isset($types[$type])) respond(['error' => 'That image could not be used. Pick a JPG or PNG'], 422);
    if (!is_dir(image_dir()) && !mkdir(image_dir(), 0750, true)) respond(['error' => 'Cannot create the upload folder'], 500);
    $name = substr(hash('sha256', $data), 0, 32) . '.' . $types[$type];
    if (file_put_contents(image_dir() . '/' . $name, $data) === false) respond(['error' => 'Cannot save the image'], 500);
    return 'api/image.php?f=' . $name;
}

function text_field(array $in, string $key, int $max, string $label, bool $required = true): string {
    $v = trim((string) ($in[$key] ?? ''));
    if ($required && $v === '') respond(['error' => "Please enter the $label"], 422);
    if (strlen($v) > $max) respond(['error' => "Please shorten the $label"], 422);
    return $v;
}

function valid_day(string $d): bool { $x = DateTime::createFromFormat('!Y-m-d', $d); return $x && $x->format('Y-m-d') === $d; }

function add_announcement(string $title, string $category, string $audience, string $start, string $end, string $body, string $poster) {
    db()->prepare('INSERT INTO announcements (title, category, audience, start_date, end_date, body, poster) VALUES (?,?,?,?,?,?,?)')
        ->execute([$title, $category, $audience, $start, $end, $body, $poster]);
}
