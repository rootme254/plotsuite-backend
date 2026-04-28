<?php
// =============================================================
// POST /api/mpesa/callback.php
// PUBLIC endpoint — Safaricom calls this after payment
// No auth middleware — secured by checking the payload structure
//
// Set MPESA_CALLBACK_URL in constants.php to:
//   https://YOUR-NGROK-URL.ngrok.io/plotsuite/api/mpesa/callback.php
// =============================================================

require_once __DIR__ . '/../../config/constants.php';

// Always respond 200 immediately — Safaricom retries if it doesn't get one
http_response_code(200);
header('Content-Type: application/json');
echo json_encode(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);

if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();

// ---- Parse callback payload -------------------------------
$raw     = file_get_contents('php://input');
$payload = json_decode($raw, true);

$body           = $payload['Body']['stkCallback'] ?? null;
if (!$body) exit;

$merchantReqId  = $body['MerchantRequestID']  ?? '';
$checkoutReqId  = $body['CheckoutRequestID']  ?? '';
$resultCode     = (int) ($body['ResultCode']  ?? 1);
$resultDesc     = $body['ResultDesc']         ?? '';

// ---- Find the pending callback record ---------------------
$pending = db()->prepare(
    'SELECT * FROM mpesa_callbacks WHERE checkout_request_id = ? LIMIT 1'
);
$pending->execute([$checkoutReqId]);
$pending = $pending->fetch();

if (!$pending) exit; // Unknown checkout — ignore

$tenantId = (int) $pending['tenant_id'];

// ---- Update callback record with result -------------------
db()->prepare(
    'UPDATE mpesa_callbacks
     SET result_code = ?, result_desc = ?, raw_payload = ?
     WHERE checkout_request_id = ?'
)->execute([$resultCode, $resultDesc, $raw, $checkoutReqId]);

// ---- Only process successful payments ---------------------
if ($resultCode !== 0) {
    log_activity($tenantId, 0, 'mpesa.callback_failed', 'mpesa_callback', (int)$pending['id'],
        "M-Pesa payment failed: $resultDesc (code $resultCode)");
    exit;
}

// ---- Extract items from callback metadata -----------------
$items       = $body['CallbackMetadata']['Item'] ?? [];
$metaMap     = [];
foreach ($items as $item) {
    $metaMap[$item['Name']] = $item['Value'] ?? null;
}

$amount        = (float) ($metaMap['Amount']              ?? 0);
$receiptNumber = (string)($metaMap['MpesaReceiptNumber']  ?? '');
$phone         = (string)($metaMap['PhoneNumber']         ?? '');

// Update callback record with transaction details
db()->prepare(
    'UPDATE mpesa_callbacks SET amount = ?, receipt_number = ?, phone = ?
     WHERE checkout_request_id = ?'
)->execute([$amount, $receiptNumber, $phone, $checkoutReqId]);

// ---- Find the reservation from AccountReference -----------
// AccountReference was set as "Plot-{plot_number}" in stk_push.php
// We match via the phone+amount+tenant to find the active reservation
$res = db()->prepare(
    'SELECT r.*, l.id AS lead_id, pl.plot_number
     FROM reservations r
     JOIN leads l  ON l.id  = r.lead_id
     JOIN plots pl ON pl.id = r.plot_id
     WHERE r.tenant_id = ? AND r.status = "active"
     AND (l.phone = ? OR l.whatsapp_id = ?)
     ORDER BY r.created_at DESC LIMIT 1'
);
$phone_clean = ltrim($phone, '254');
$res->execute([$tenantId, $phone_clean, $phone]);
$reservation = $res->fetch();

if (!$reservation) {
    log_activity($tenantId, 0, 'mpesa.unmatched', 'mpesa_callback', (int)$pending['id'],
        "M-Pesa payment KES $amount receipt $receiptNumber — could not match to a reservation");
    exit;
}

$reservationId = (int) $reservation['id'];

// ---- Find earliest unpaid schedule ------------------------
$schedule = db()->prepare(
    "SELECT * FROM payment_schedules
     WHERE reservation_id = ? AND status IN ('pending','overdue')
     ORDER BY installment_no ASC LIMIT 1"
);
$schedule->execute([$reservationId]);
$scheduleRow = $schedule->fetch();

// ---- Record the payment -----------------------------------
db()->beginTransaction();
try {
    db()->prepare(
        'INSERT INTO payments
         (tenant_id, reservation_id, schedule_id, recorded_by, amount, method,
          mpesa_receipt, mpesa_phone, payment_date)
         VALUES (?, ?, ?, 0, ?, "mpesa", ?, ?, CURDATE())'
    )->execute([
        $tenantId,
        $reservationId,
        $scheduleRow ? $scheduleRow['id'] : null,
        $amount,
        $receiptNumber,
        $phone,
    ]);
    $paymentId = (int) db()->lastInsertId();

    // Link callback to payment
    db()->prepare('UPDATE mpesa_callbacks SET payment_id = ? WHERE checkout_request_id = ?')
        ->execute([$paymentId, $checkoutReqId]);

    // Mark schedule as paid
    if ($scheduleRow) {
        db()->prepare("UPDATE payment_schedules SET status = 'paid', paid_at = NOW() WHERE id = ?")
            ->execute([$scheduleRow['id']]);
    }

    // Check if fully paid
    $totalPaid = db()->prepare(
        'SELECT COALESCE(SUM(amount), 0) FROM payments WHERE reservation_id = ?'
    );
    $totalPaid->execute([$reservationId]);
    $totalPaid = (float) $totalPaid->fetchColumn();

    if ($totalPaid >= (float)$reservation['agreed_price']) {
        db()->prepare(
            "UPDATE reservations SET status = 'completed', completion_date = CURDATE() WHERE id = ?"
        )->execute([$reservationId]);
        db()->prepare("UPDATE plots SET status = 'sold' WHERE id = ?")
            ->execute([$reservation['plot_id']]);
    }

    // Log interaction on lead
    db()->prepare(
        'INSERT INTO lead_interactions (tenant_id, lead_id, user_id, type, direction, body, is_automated)
         VALUES (?, ?, NULL, "note", "internal", ?, 1)'
    )->execute([
        $tenantId, $reservation['lead_id'],
        "M-Pesa payment received: KES " . number_format($amount) .
        " | Receipt: $receiptNumber | Phone: $phone",
    ]);

    log_activity($tenantId, 0, 'mpesa.payment_received', 'payment', $paymentId,
        "M-Pesa KES $amount received for plot {$reservation['plot_number']} — receipt $receiptNumber");

    db()->commit();
} catch (Throwable $e) {
    db()->rollBack();
    error_log('[PlotSuite M-Pesa] Callback processing failed: ' . $e->getMessage());
}
