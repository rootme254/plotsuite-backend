<?php
// =============================================================
// POST /api/payments/record.php
// Record a manual payment (cash, bank, cheque, mpesa)
// =============================================================

require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../middleware/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error('Method not allowed', 405);

required_fields(['reservation_id', 'amount', 'method', 'payment_date']);
$b = body();

$reservationId = (int)   $b['reservation_id'];
$amount        = (float) $b['amount'];
$paymentMethod = trim(   $b['method']);

if (!in_array($paymentMethod, ['mpesa','bank_transfer','cash','cheque'])) {
    json_error('Invalid method. Use: mpesa, bank_transfer, cash, cheque', 422);
}

// Verify reservation belongs to tenant
$res = db()->prepare(
    'SELECT r.*, pl.plot_number, pl.id AS plot_id,
            l.name AS buyer_name, l.id AS lead_id
     FROM reservations r
     JOIN plots pl ON pl.id = r.plot_id
     JOIN leads l  ON l.id  = r.lead_id
     WHERE r.id = ? AND r.tenant_id = ?'
);
$res->execute([$reservationId, $TENANT_ID]);
$reservation = $res->fetch();

if (!$reservation)                       json_error('Reservation not found', 404);
if ($reservation['status'] !== 'active') json_error('Reservation is not active', 422);
if ($amount <= 0)                        json_error('Amount must be greater than zero', 422);

// Find earliest unpaid schedule
$schedule = db()->prepare(
    "SELECT * FROM payment_schedules
     WHERE reservation_id = ? AND status IN ('pending','overdue')
     ORDER BY installment_no ASC LIMIT 1"
);
$schedule->execute([$reservationId]);
$scheduleRow = $schedule->fetch();

db()->beginTransaction();
try {
    db()->prepare(
        'INSERT INTO payments
         (tenant_id, reservation_id, schedule_id, recorded_by, amount, method,
          mpesa_receipt, mpesa_phone, bank_reference, payment_date, notes)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        $TENANT_ID,
        $reservationId,
        $scheduleRow ? $scheduleRow['id'] : null,
        $USER_ID,
        $amount,
        $paymentMethod,
        trim($b['mpesa_receipt']  ?? ''),
        trim($b['mpesa_phone']    ?? ''),
        trim($b['bank_reference'] ?? ''),
        $b['payment_date'],
        trim($b['notes']          ?? ''),
    ]);
    $paymentId = (int) db()->lastInsertId();

    // Mark schedule as paid
    if ($scheduleRow) {
        db()->prepare(
            "UPDATE payment_schedules SET status = 'paid', paid_at = NOW() WHERE id = ?"
        )->execute([$scheduleRow['id']]);
    }

    // Check total paid
    $totalPaid = db()->prepare(
        'SELECT COALESCE(SUM(amount), 0) FROM payments WHERE reservation_id = ?'
    );
    $totalPaid->execute([$reservationId]);
    $totalPaid = (float) $totalPaid->fetchColumn();

    // Auto-complete if fully paid
    if ($totalPaid >= (float) $reservation['agreed_price']) {
        db()->prepare(
            "UPDATE reservations SET status = 'completed', completion_date = CURDATE() WHERE id = ?"
        )->execute([$reservationId]);
        db()->prepare("UPDATE plots SET status = 'sold' WHERE id = ?")
            ->execute([$reservation['plot_id']]);
    }

    // Log interaction on lead
    db()->prepare(
        'INSERT INTO lead_interactions (tenant_id, lead_id, user_id, type, direction, body)
         VALUES (?, ?, ?, "note", "internal", ?)'
    )->execute([
        $TENANT_ID, $reservation['lead_id'], $USER_ID,
        'Payment of KES ' . number_format($amount) . ' recorded via ' . $paymentMethod .
        (!empty($b['mpesa_receipt']) ? ' — Receipt: ' . $b['mpesa_receipt'] : '') .
        (!empty($b['bank_reference']) ? ' — Ref: ' . $b['bank_reference'] : ''),
    ]);

    log_activity($TENANT_ID, $USER_ID, 'payment.recorded', 'payment', $paymentId,
        'KES ' . number_format($amount) . ' recorded for plot ' . $reservation['plot_number']);

    db()->commit();
} catch (Throwable $e) {
    db()->rollBack();
    json_error('Failed to record payment: ' . $e->getMessage(), 500);
}

json_success([
    'payment_id'  => $paymentId,
    'total_paid'  => $totalPaid,
    'balance_due' => max(0, (float) $reservation['agreed_price'] - $totalPaid),
    'fully_paid'  => $totalPaid >= (float) $reservation['agreed_price'],
], 'Payment recorded successfully');
