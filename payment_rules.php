<?php
// Shared rules for payments, the dues ledger and concerns.
const MONTHLY_DUES = 1000;
const DUES_YEARS_AHEAD = 5;     // how many years in advance dues can be paid
const PAY_METHODS = ['GCash', 'Bank transfer', 'Check', 'Cash'];

// Adds the proof file name and type the first time, so there is nothing to import by hand.
function ensure_payment_columns() {
    if (!db()->query("SHOW COLUMNS FROM payments LIKE 'proof_name'")->fetch()) {
        db()->exec('ALTER TABLE payments ADD COLUMN proof_name VARCHAR(255) NULL, ADD COLUMN proof_type VARCHAR(100) NULL');
    }
}

// Every active homeowner gets a "dues start here" row, so unpaid months stay unpaid as time passes.
function ensure_dues_start() {
    db()->prepare("INSERT IGNORE INTO dues_ledger (user_id, dues_year, dues_month, status)
        SELECT u.id, ?, ?, 'unpaid' FROM users u WHERE u.role = 'homeowner' AND u.status = 'active'
        AND NOT EXISTS (SELECT 1 FROM dues_ledger d WHERE d.user_id = u.id)")
        ->execute([(int) date('Y'), (int) date('n')]);
}

// A month is handled as one number, so months of different years can be compared: year * 12 + (month - 1)
function month_key(int $year, int $month): int { return $year * 12 + $month - 1; }
function current_month_key(): int { return month_key((int) date('Y'), (int) date('n')); }
function last_month_key(): int { return month_key((int) date('Y') + DUES_YEARS_AHEAD, 12); }
function month_label(int $k): string { return date('M', mktime(0, 0, 0, $k % 12 + 1, 1)) . ' ' . intdiv($k, 12); }

// When a homeowner's dues started, and every month (of any year) covered by a payment that is not voided
function dues_info(int $userId): array {
    $q = db()->prepare('SELECT MIN(dues_year * 12 + dues_month - 1) FROM dues_ledger WHERE user_id = ?');
    $q->execute([$userId]);
    $start = (int) ($q->fetchColumn() ?: current_month_key());
    $q = db()->prepare("SELECT m.dues_year, m.dues_month, p.status FROM payment_months m JOIN payments p ON p.id = m.payment_id
        WHERE p.user_id = ? AND p.status <> 'voided'");
    $q->execute([$userId]);
    $covered = [];
    foreach ($q as $r) $covered[month_key((int) $r['dues_year'], (int) $r['dues_month'])] = $r['status'] === 'acknowledged' ? 'paid' : 'pending';
    return ['start' => $start, 'covered' => $covered];
}

// The months that can still be paid, oldest first
function open_months(array $info): array {
    $open = [];
    for ($k = $info['start']; $k <= last_month_key(); $k++) if (!isset($info['covered'][$k])) $open[] = $k;
    return $open;
}

// Checks the ticked months. They must be the oldest open months with none skipped:
// past dues come first, and anything after them is paying in advance.
function clean_months($raw, int $userId): array {
    if (!is_array($raw) || !$raw) respond(['error' => 'Tick at least one month'], 422);
    $info = dues_info($userId);
    $picked = [];
    foreach ($raw as $k) {
        $k = filter_var($k, FILTER_VALIDATE_INT);
        if ($k === false || $k < $info['start'] || $k > last_month_key()) respond(['error' => 'That month cannot be paid'], 422);
        if (isset($info['covered'][$k])) respond(['error' => 'One of those months is already paid or pending'], 409);
        $picked[$k] = $k;
    }
    sort($picked);
    $open = open_months($info);
    if ($picked !== array_slice($open, 0, count($picked))) {
        respond(['error' => 'Months cannot be skipped. Start with the oldest unpaid month, ' . month_label($open[0])], 409);
    }
    return $picked;
}

function clean_reference(string $ref): string {
    $ref = trim($ref);
    if ($ref === '') respond(['error' => 'Enter the reference, receipt or check number'], 422);
    if (strlen($ref) > 80) respond(['error' => 'That reference number is too long'], 422);
    $q = db()->prepare("SELECT 1 FROM payments WHERE LOWER(reference_no) = LOWER(?) AND status <> 'voided'");
    $q->execute([$ref]);
    if ($q->fetch()) respond(['error' => 'Duplicate reference number. This reference was already used'], 409);
    return $ref;
}

function add_payment(int $userId, ?int $bookingId, array $months, float $amount, string $method, string $ref, string $status, ?array $proof): int {
    db()->prepare('INSERT INTO payments (user_id, booking_id, amount, method, reference_no, status, paid_on, proof_path, proof_name, proof_type) VALUES (?,?,?,?,?,?,?,?,?,?)')
        ->execute([$userId, $bookingId, $amount, $method, $ref, $status, date('Y-m-d'), $proof['stored'] ?? null, $proof['name'] ?? null, $proof['type'] ?? null]);
    $id = (int) db()->lastInsertId();
    $add = db()->prepare('INSERT INTO payment_months (payment_id, dues_year, dues_month) VALUES (?, ?, ?)');
    foreach ($months as $k) $add->execute([$id, intdiv($k, 12), $k % 12 + 1]);
    return $id;
}

function month_names(array $months): string {
    $n = count($months);
    if ($n > 6 && $months[$n - 1] - $months[0] === $n - 1) return month_label($months[0]) . ' to ' . month_label($months[$n - 1]) . " ($n months)";
    return implode(', ', array_map('month_label', $months));
}

function alert_admins(string $title, string $text, string $page) {
    db()->prepare("INSERT INTO notifications (user_id, title, body, page) SELECT id, ?, ?, ? FROM users WHERE role = 'admin' AND status = 'active'")
        ->execute([$title, $text, $page]);
}

// One change at a time, so a month or a reference number cannot be used twice
function payment_lock() {
    if (!db()->query("SELECT GET_LOCK('venezia_payment', 10)")->fetchColumn()) respond(['error' => 'The system is busy. Please try again'], 503);
}
