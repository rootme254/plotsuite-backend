<?php
// =============================================================
// GET   /api/reservations/show.php?id=1  — full detail
// PATCH /api/reservations/show.php?id=1  — cancel / complete
// =============================================================

require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../middleware/auth.php';

$method        = $_SERVER['REQUEST_METHOD'];
$reservationId = get_int('id');

if (!$reservationId) json_error('Reservation ID required', 422);

// Load and tenant-scope
$stmt = db()->prepare(
    'SELECT r.*,
            l.name    AS buyer_name, l.phone AS buyer_phone, l.email AS buyer_email,
            pl.plot_number, pl.size_sqm,
            proj.name AS project_name,
            u.name    AS agent_name
     FROM reservations r
     JOIN leads    l    ON l.id    = r.lead_id
     JOIN plots    pl   ON pl.id   = r.plot_id
     JOIN projects proj ON proj.id = pl.project_id
     JOIN users    u    ON u.id    = r.agent_id
     WHERE r.id = ? AND r.tenant_id = ?'
);
$stmt->execute([$reservationId, $TENANT_ID]);
$reservation = $stmt->fetch();
if (!$reservation) json_error('Reservation not found', 404);

// ============================================================
// GET — full detail
// ============================================================
if ($method === 'GET') {

    // Payment schedule
    $schedule = db()->prepare(
        'SELECT * FROM payment_schedules
         WHERE reservation_id = ? ORDER BY installment_no ASC'
    );
    $schedule->execute([$reservationId]);
    $reservation['schedule'] = $schedule->fetchAll();

    // Payments made
    $payments = db()->prepare(
        'SELECT p.*, u.name AS recorded_by_name
         FROM payments p
         LEFT JOIN users u ON u.id = p.recorded_by
         WHERE p.reservation_id = ?
         ORDER BY p.payment_date DESC'
    );
    $payments->execute([$reservationId]);
    $reservation['payments'] = $payments->fetchAll();

    // Totals
    $totals = db()->prepare(
        'SELECT COALESCE(SUM(amount), 0) AS total_paid FROM payments WHERE reservation_id = ?'
    );
    $totals->execute([$reservationId]);
    $t = $totals->fetch();
    $reservation['total_paid']  = (float) $t['total_paid'];
    $reservation['balance_due'] = (float) $reservation['agreed_price'] - $reservation['total_paid'];

    json_success($reservation);
}

// ============================================================
// PATCH — cancel or mark complete
// Body: { "status": "cancelled", "cancellation_reason": "..." }
//    or { "status": "completed" }
// ============================================================
elseif ($method === 'PATCH') {

    require_role(['admin', 'manager']);
    $b         = body();
    $newStatus = trim($b['status'] ?? '');

    if (!in_array($newStatus, ['cancelled', 'completed'])) {
        json_error('Status must be "cancelled" or "completed"', 422);
    }

    if ($reservation['status'] !== 'active') {
        json_error('Only active reservations can be updated', 422);
    }

    // Verify fully paid before completing
    if ($newStatus === 'completed') {
        $paid = db()->prepare(
            'SELECT COALESCE(SUM(amount), 0) AS total FROM payments WHERE reservation_id = ?'
        );
        $paid->execute([$reservationId]);
        $totalPaid = (float) $paid->fetchColumn();
        if ($totalPaid < (float)$reservation['agreed_price']) {
            json_error('Cannot complete — balance of KES ' .
                number_format($reservation['agreed_price'] - $totalPaid) . ' still outstanding', 422);
        }
    }

    db()->beginTransaction();
    try {
        db()->prepare(
            'UPDATE reservations SET status = ?, cancellation_reason = ?,
             completion_date = ?, updated_at = NOW()
             WHERE id = ? AND tenant_id = ?'
        )->execute([
            $newStatus,
            $newStatus === 'cancelled' ? trim($b['cancellation_reason'] ?? '') : null,
            $newStatus === 'completed' ? date('Y-m-d') : null,
            $reservationId, $TENANT_ID,
        ]);

        // Free plot if cancelled; mark sold if completed
        $plotStatus = $newStatus === 'cancelled' ? 'available' : 'sold';
        db()->prepare('UPDATE plots SET status = ?, updated_at = NOW() WHERE id = ?')
            ->execute([$plotStatus, $reservation['plot_id']]);

        // Update lead stage
        $leadStage = $newStatus === 'cancelled' ? 'visited' : 'converted';
        db()->prepare('UPDATE leads SET stage = ?, updated_at = NOW() WHERE id = ?')
            ->execute([$leadStage, $reservation['lead_id']]);

        // Log interaction
        db()->prepare(
            'INSERT INTO lead_interactions (tenant_id, lead_id, user_id, type, direction, body)
             VALUES (?, ?, ?, "note", "internal", ?)'
        )->execute([
            $TENANT_ID, $reservation['lead_id'], $USER_ID,
            "Reservation " . ($newStatus === 'cancelled' ? "cancelled" : "completed — plot sold") .
            ($newStatus === 'cancelled' && !empty($b['cancellation_reason'])
                ? ". Reason: {$b['cancellation_reason']}" : ''),
        ]);

        log_activity($TENANT_ID, $USER_ID, "reservation.$newStatus", 'reservation', $reservationId,
            "Reservation for plot {$reservation['plot_number']} $newStatus",
            ['status' => 'active'], ['status' => $newStatus]);

        db()->commit();
    } catch (Throwable $e) {
        db()->rollBack();
        json_error('Update failed: ' . $e->getMessage(), 500);
    }

    json_success(null, 'Reservation ' . $newStatus);

} else {
    json_error('Method not allowed', 405);
}
