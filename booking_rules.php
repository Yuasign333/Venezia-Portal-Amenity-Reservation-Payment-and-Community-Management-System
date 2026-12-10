<?php
// Booking rules, matching the ones in the portal. The server checks them again before saving.
const DAY_START_MIN = 480;      // 8 AM
const DAY_END_MIN = 1200;       // 8 PM
const MAX_DAYS_AHEAD = 60;
const MAX_ACTIVE_BOOKINGS = 3;
const PAY_WINDOW_HOURS = 24;    // a confirmed booking with a fee is released if not paid in this time

// Adds newer columns the first time, so there is nothing to import by hand.
function ensure_booking_columns() {
    if (!db()->query("SHOW COLUMNS FROM bookings LIKE 'pay_due_at'")->fetch()) {
        db()->exec("ALTER TABLE bookings ADD COLUMN pay_due_at DATETIME NULL, MODIFY COLUMN status ENUM('pending','approved','declined','expired') NOT NULL DEFAULT 'pending'");
    }
    if (!db()->query("SHOW COLUMNS FROM bookings LIKE 'moved_from_date'")->fetch()) {
        db()->exec('ALTER TABLE bookings ADD COLUMN moved_from_date DATE NULL, ADD COLUMN moved_from_start TIME NULL, ADD COLUMN moved_from_end TIME NULL');
    }
}

// Starts, stops and enforces the payment timer. It runs whenever bookings are read or changed.
// A payment that was submitted (even if not yet verified) stops the timer.
function expire_unpaid_bookings() {
    ensure_booking_columns();
    // uses the same lock as payments, so a booking cannot expire while its payment is being saved
    if (!db()->query("SELECT GET_LOCK('venezia_payment', 10)")->fetchColumn()) return;
    $now = date('Y-m-d H:i:s'); $today = date('Y-m-d'); $time = date('H:i:s');
    $paid = "EXISTS (SELECT 1 FROM payments p WHERE p.booking_id = b.id AND p.status <> 'voided')";
    try {
        db()->beginTransaction();
        db()->exec("UPDATE bookings b SET b.pay_due_at = NULL WHERE b.pay_due_at IS NOT NULL AND $paid");
        db()->prepare("UPDATE bookings b SET b.pay_due_at = ? WHERE b.status = 'approved' AND b.fee > 0 AND b.pay_due_at IS NULL
                AND (b.booking_date > ? OR (b.booking_date = ? AND b.end_time > ?)) AND NOT $paid")
            ->execute([date('Y-m-d H:i:s', time() + PAY_WINDOW_HOURS * 3600), $today, $today, $time]);
        $q = db()->prepare("SELECT b.*, a.name AS amenity, u.name AS who, u.block_lot FROM bookings b
            JOIN amenities a ON a.id = b.amenity_id JOIN users u ON u.id = b.user_id
            WHERE b.status = 'approved' AND b.fee > 0 AND b.pay_due_at <= ? AND NOT $paid");
        $q->execute([$now]);
        foreach ($q->fetchAll() as $b) {
            $u = db()->prepare("UPDATE bookings SET status = 'expired' WHERE id = ? AND status = 'approved'");
            $u->execute([$b['id']]);
            if (!$u->rowCount()) continue;
            db()->prepare("UPDATE reschedule_requests SET status = 'declined', admin_note = 'The booking expired unpaid' WHERE booking_id = ? AND status = 'pending'")->execute([$b['id']]);
            $slot = nice_slot($b['booking_date'], substr($b['start_time'], 0, 5), substr($b['end_time'], 0, 5));
            notify_user((int) $b['user_id'], 'Booking expired', "Your {$b['amenity']} booking on $slot was released because it was not paid within " . PAY_WINDOW_HOURS . ' hours.');
            notify_admins('Unpaid booking released', "{$b['who']} ({$b['block_lot']}) did not pay for the {$b['amenity']} on $slot in time.", 'expired');
        }
        db()->commit();
    } catch (PDOException $e) {
        if (db()->inTransaction()) db()->rollBack();
        error_log('Venezia expiry: ' . $e->getMessage());
    }
    db()->query("SELECT RELEASE_LOCK('venezia_payment')");
}

function to_min(string $t): int { return (int) substr($t, 0, 2) * 60 + (int) substr($t, 3, 2); }
function to_time(int $m): string { return sprintf('%02d:%02d', intdiv($m, 60), $m % 60); }
function now_min(): int { return to_min(date('H:i')); }
function valid_date(string $d): bool { $x = DateTime::createFromFormat('!Y-m-d', $d); return $x && $x->format('Y-m-d') === $d; }
function valid_time(string $t): bool { return (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t); }
function nice_slot(string $date, string $start, string $end): string {
    return date('M j, Y', strtotime($date)) . ', ' . date('g:i A', strtotime($start)) . ' to ' . date('g:i A', strtotime($end));
}

function find_amenity(string $id): array {
    $q = db()->prepare('SELECT * FROM amenities WHERE id = ?');
    $q->execute([$id]);
    $a = $q->fetch();
    if (!$a) respond(['error' => 'This amenity is not in the database'], 422);
    return $a;
}

function window_error(array $a, string $date, string $start, string $end): string {
    if (to_min($start) < DAY_START_MIN || to_min($end) > DAY_END_MIN) return 'Bookings run from 8:00 AM to 8:00 PM';
    $max = $a['max_hours'] ?: 4;
    if ((to_min($end) - to_min($start)) / 60 > $max) return "The longest booking for this amenity is $max hours";
    if ($date > date('Y-m-d', strtotime('+' . MAX_DAYS_AHEAD . ' days'))) return 'You can only book up to ' . MAX_DAYS_AHEAD . ' days ahead';
    return '';
}

function calc_fee(array $a, float $hours, int $residents, int $guests, ?string $mode): float {
    if ($a['rental_fee'] > 0 && $mode === 'rental') return (float) $a['rental_fee'];
    if ($a['fee_type'] === 'free') return 0;
    if ($a['fee_type'] === 'per_guest') return $a['member_rate'] * $residents + $a['guest_rate'] * $guests;
    return ($guests > 0 ? $a['guest_rate'] : $a['member_rate']) * $hours;
}

function conflict_error(array $a, string $date, string $start, string $end, ?string $mode, int $people, int $ignoreId): string {
    $q = db()->prepare("SELECT * FROM bookings WHERE id <> ? AND amenity_id = ? AND booking_date = ? AND status IN ('pending','approved') AND start_time < ? AND end_time > ?");
    $q->execute([$ignoreId, $a['id'], $date, $end, $start]);
    $ov = $q->fetchAll();
    if (!$ov) return '';
    $name = strtolower($a['name']);
    if (!($a['rental_fee'] > 0)) return 'That slot is already pending or booked. Please pick another slot';
    if ($mode === 'rental') return "Other groups are already booked at that time, so the whole $name cannot be rented. Pick another time";
    foreach ($ov as $b) if ($b['mode'] === 'rental') return "The $name is reserved for a private rental at that time";
    $points = [to_min($start)];
    foreach ($ov as $b) { $s = to_min($b['start_time']); if ($s > to_min($start) && $s < to_min($end)) $points[] = $s; }
    foreach ($points as $t) {
        $count = 0;
        foreach ($ov as $b) if (to_min($b['start_time']) <= $t && to_min($b['end_time']) > $t) $count += $b['residents'] + $b['guests'];
        if ($count + $people > $a['capacity']) return "Not enough room. The $name holds {$a['capacity']} people at once";
    }
    return '';
}

function notify_admins(string $title, string $text, ?string $filter) {
    db()->prepare("INSERT INTO notifications (user_id, title, body, page, page_filter) SELECT id, ?, ?, 'bookings', ? FROM users WHERE role = 'admin' AND status = 'active'")
        ->execute([$title, $text, $filter]);
}
function notify_user(int $userId, string $title, string $text) {
    db()->prepare("INSERT INTO notifications (user_id, title, body, page) VALUES (?, ?, ?, 'bookings')")->execute([$userId, $title, $text]);
}
