<?php
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/booking_rules.php';
require __DIR__ . '/mailer.php';

$in = json_input();
$me = require_user();
expire_unpaid_bookings();     // release overdue slots before checking availability
$action = (string) ($in['action'] ?? '');
$isAdmin = $me['role'] === 'admin';
$isResident = in_array($me['role'], ['homeowner', 'tenant'], true);
$id = (int) ($in['id'] ?? 0);
$str = function (string $k) use ($in): string { return trim((string) ($in[$k] ?? '')); };
$fail = function (string $msg, int $code = 422) { respond(['error' => $msg], $code); };
$today = date('Y-m-d');
$mail = null;

if (in_array($action, ['approve', 'decline', 'approveMove', 'declineMove', 'reschedule'], true) && !$isAdmin) $fail('Admins only', 403);
if (in_array($action, ['create', 'edit', 'requestMove', 'withdrawMove'], true) && !$isResident) $fail('Only residents can do this', 403);

// One change at a time, so two people cannot grab the same slot
if (!db()->query("SELECT GET_LOCK('venezia_booking', 10)")->fetchColumn()) $fail('The system is busy. Please try again', 503);

$booking = null;
if ($action !== 'create') {
    $q = db()->prepare('SELECT * FROM bookings WHERE id = ?');
    $q->execute([$id]);
    $booking = $q->fetch();
    if (!$booking || ($isResident && (int) $booking['user_id'] !== (int) $me['id'])) $fail('Booking not found', 404);
    $amenity = find_amenity($booking['amenity_id']);
    $bStart = substr($booking['start_time'], 0, 5); $bEnd = substr($booking['end_time'], 0, 5);
    $q = db()->prepare("SELECT * FROM reschedule_requests WHERE booking_id = ? AND status = 'pending' ORDER BY id DESC LIMIT 1");
    $q->execute([$id]);
    $move = $q->fetch();
}
$who = $me['name'] . ' (' . $me['block_lot'] . ')';

try {
    db()->beginTransaction();
    switch ($action) {
        case 'create':
        case 'edit':
            $a = find_amenity($str('amenityId'));
            $date = $str('date'); $start = $str('start'); $end = $str('end');
            $residents = filter_var($in['residents'] ?? null, FILTER_VALIDATE_INT);
            $guests = $a['residents_only'] ? 0 : filter_var($in['guests'] ?? 0, FILTER_VALIDATE_INT);
            $mode = $a['rental_fee'] > 0 ? ($str('mode') === 'rental' ? 'rental' : 'open') : null;
            if ($a['status'] !== 'open') $fail('This amenity is not open for booking');
            if (!valid_date($date) || $date < $today) $fail('Please pick today or a future date');
            if (!valid_time($start) || !valid_time($end) || to_min($end) <= to_min($start)) $fail('End time must be after the start time');
            if ($date === $today && to_min($start) < now_min()) $fail('That start time has already passed. Pick a later time');
            if ($e = window_error($a, $date, $start, $end)) $fail($e);
            if ($residents === false || $residents < 1) $fail('Residents must be a whole number of at least 1');
            if ($guests === false || $guests < 0) $fail('Outside guests cannot be negative or a decimal');
            if ($residents + $guests > $a['capacity']) $fail("Capacity is {$a['capacity']} people");
            if ($e = conflict_error($a, $date, $start, $end, $mode, $residents + $guests, $action === 'edit' ? $id : 0)) $fail($e, 409);
            $fee = calc_fee($a, (to_min($end) - to_min($start)) / 60, $residents, $guests, $mode);
            $status = $a['needs_approval'] ? 'pending' : 'approved';
            $notes = substr($str('notes'), 0, 1000);
            if ($action === 'edit') {
                if ($booking['status'] !== 'pending') $fail('Only pending bookings can be edited', 409);
                db()->prepare('UPDATE bookings SET amenity_id=?, booking_date=?, start_time=?, end_time=?, mode=?, residents=?, guests=?, notes=?, fee=?, status=? WHERE id=?')
                    ->execute([$a['id'], $date, $start, $end, $mode, $residents, $guests, $notes, $fee, $status, $id]);
                break;
            }
            $q = db()->prepare("SELECT COUNT(*) FROM bookings WHERE user_id = ? AND status IN ('pending','approved') AND booking_date >= ?");
            $q->execute([$me['id'], $today]);
            if ($q->fetchColumn() >= MAX_ACTIVE_BOOKINGS) $fail('You already have ' . MAX_ACTIVE_BOOKINGS . ' active bookings. Wait until one is done, or ask the HOA to reschedule one', 409);
            db()->prepare('INSERT INTO bookings (user_id, amenity_id, booking_date, start_time, end_time, mode, residents, guests, notes, fee, status) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([$me['id'], $a['id'], $date, $start, $end, $mode, $residents, $guests, $notes, $fee, $status]);
            if ($status === 'pending') {
                $text = "$who requested the {$a['name']} on " . nice_slot($date, $start, $end) . '.';
                notify_admins('New booking request', $text, 'pending');
                $mail = ['New booking request', "$text\nPeople: $residents resident(s), $guests guest(s)\nEstimated fee: PHP " . number_format($fee, 2)];
            }
            break;

        case 'approve':
        case 'decline':
            if ($booking['status'] !== 'pending') $fail('This booking is no longer pending', 409);
            $new = $action === 'approve' ? 'approved' : 'declined';
            db()->prepare('UPDATE bookings SET status = ? WHERE id = ?')->execute([$new, $id]);
            notify_user((int) $booking['user_id'], "Booking $new", "Your {$amenity['name']} booking on " . nice_slot($booking['booking_date'], $bStart, $bEnd) . ($new === 'approved' ? ' is confirmed.' . ($booking['fee'] > 0 ? ' Pay within ' . PAY_WINDOW_HOURS . ' hours or the slot is released.' : '') : ' was declined.'));
            break;

        case 'requestMove':
            $date = $str('date'); $start = $str('start'); $reason = substr($str('reason'), 0, 500);
            $upcoming = $booking['booking_date'] > $today || ($booking['booking_date'] === $today && to_min($bStart) > now_min());
            if ($booking['status'] !== 'approved' || $move || !$upcoming) $fail('This booking cannot be moved right now', 409);
            if (!valid_date($date) || !valid_time($start)) $fail('Pick a new date and start time');
            if ($date < $today) $fail('Pick today or a future date');
            if ($date === $today && to_min($start) <= now_min()) $fail('That start time has already passed. Pick a later time');
            $len = to_min($bEnd) - to_min($bStart);
            if (to_min($start) + $len >= 1440) $fail('That start time runs past midnight');
            $end = to_time(to_min($start) + $len);
            if ($date === $booking['booking_date'] && $start === $bStart) $fail('Pick a slot that is different from your current one');
            if ($amenity['status'] !== 'open') $fail('This amenity is not open for booking right now');
            if ($e = window_error($amenity, $date, $start, $end)) $fail($e);
            if ($e = conflict_error($amenity, $date, $start, $end, $booking['mode'], $booking['residents'] + $booking['guests'], $id)) $fail($e, 409);
            if ($reason === '') $fail('Please give a short reason');
            db()->prepare('INSERT INTO reschedule_requests (booking_id, new_date, new_start, new_end, reason) VALUES (?,?,?,?,?)')->execute([$id, $date, $start, $end, $reason]);
            $text = "$who asked to move the {$amenity['name']} booking from " . nice_slot($booking['booking_date'], $bStart, $bEnd) . ' to ' . nice_slot($date, $start, $end) . '.';
            notify_admins('Reschedule request', $text, 'reschedule');
            $mail = ['Reschedule request', "$text\nReason: $reason"];
            break;

        case 'withdrawMove':
            if (!$move) $fail('There is no pending request to withdraw', 409);
            db()->prepare("UPDATE reschedule_requests SET status = 'withdrawn' WHERE id = ?")->execute([$move['id']]);
            $text = "$who withdrew the reschedule request for the {$amenity['name']} booking on " . nice_slot($booking['booking_date'], $bStart, $bEnd) . '.';
            notify_admins('Reschedule request withdrawn', $text, null);
            $mail = ['Reschedule request withdrawn', $text];
            break;

        case 'approveMove':
        case 'reschedule':
            if ($action === 'approveMove') {
                if (!$move) $fail('There is no pending request', 409);
                $date = $move['new_date']; $start = substr($move['new_start'], 0, 5); $end = substr($move['new_end'], 0, 5);
            } else {
                $date = $str('date'); $start = $str('start'); $end = $str('end');
                if (!valid_date($date) || $date < $today || !valid_time($start) || !valid_time($end) || to_min($end) <= to_min($start)) $fail('Please enter a valid date and time range');
            }
            if ($booking['status'] === 'declined') $fail('A declined booking cannot be moved', 409);
            if ($e = window_error($amenity, $date, $start, $end)) $fail($e);
            if ($e = conflict_error($amenity, $date, $start, $end, $booking['mode'], $booking['residents'] + $booking['guests'], $id)) $fail($e, 409);
            db()->prepare('UPDATE bookings SET moved_from_date=booking_date, moved_from_start=start_time, moved_from_end=end_time WHERE id=?')->execute([$id]);
            db()->prepare('UPDATE bookings SET booking_date=?, start_time=?, end_time=? WHERE id=?')->execute([$date, $start, $end, $id]);
            if ($action === 'approveMove') {
                db()->prepare("UPDATE reschedule_requests SET status = 'approved' WHERE id = ?")->execute([$move['id']]);
                notify_user((int) $booking['user_id'], 'Reschedule approved', "Your {$amenity['name']} booking now runs on " . nice_slot($date, $start, $end) . '.');
            } else {
                db()->prepare("UPDATE reschedule_requests SET status = 'withdrawn' WHERE booking_id = ? AND status IN ('pending','declined')")->execute([$id]);
                $why = substr($str('reason'), 0, 500);
                notify_user((int) $booking['user_id'], 'Booking rescheduled', "The HOA moved your {$amenity['name']} booking to " . nice_slot($date, $start, $end) . '.' . ($why !== '' ? " Reason: $why" : ''));
            }
            break;

        case 'declineMove':
            if (!$move) $fail('There is no pending request', 409);
            $note = substr($str('note'), 0, 500);
            db()->prepare("UPDATE reschedule_requests SET status = 'declined', admin_note = ? WHERE id = ?")->execute([$note, $move['id']]);
            notify_user((int) $booking['user_id'], 'Reschedule declined', "Your request to move the {$amenity['name']} booking was declined." . ($note !== '' ? " Reason: $note" : ''));
            break;

        default:
            $fail('Unknown action');
    }
    db()->commit();
} catch (PDOException $e) {
    if (db()->inTransaction()) db()->rollBack();
    error_log($e->getMessage());
    $fail('Could not save. Check that MySQL is running', 500);
}
expire_unpaid_bookings();     // starts the timer for a booking that was just confirmed
db()->query("SELECT RELEASE_LOCK('venezia_booking')");
session_write_close();

// The change is already saved, so a mail problem must not fail it
if ($mail) {
    $r = send_admin_email('[Venezia] ' . $mail[0], $mail[1] . "\n\nOpen the portal and go to Bookings.");
    if (!$r['ok']) error_log('Venezia mail: ' . $r['error']);
}
respond(['ok' => true]);
