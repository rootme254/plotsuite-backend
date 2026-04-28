<?php
// =============================================================
// GET  /api/reservations/index.php      — list reservations
// POST /api/reservations/index.php      — create reservation
// GET  /api/reservations/show.php?id=1  — detail + schedule + payments
// PATCH /api/reservations/show.php?id=1 — update status
// =============================================================

require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../middleware/auth.php';

$method = $_SERVER['REQUEST_METHOD'];

// ============================================================
// GET — list reservations
// ============================================================
if ($method === 'GET') {

    $paging  = paginate(get_int('page', 1), get_int('per_page', 30));
    $status  = get_str('status');
    $agentId = ($USER_ROLE === 'agent') ? $USER_ID : get_int('agent_id');

    $where  = 'WHERE r.tenant_id = ?';
    $params = [$TENANT_ID];

    if ($status)  { $where .= ' AND r.status = ?';   $params[] = $status; }
    if ($agentId) { $where .= ' AND r.agent_id = ?'; $params[] = $agentId; }

    $total = db()->prepare("SELECT COUNT(*) FROM reservations r $where");
    $total->execute($params);
    $total = (int) $total->fetchColumn();

    $stmt = db()->prepare(
        "SELECT r.*,
                l.name          AS buyer_name,
                l.phone         AS buyer_phone,
                pl.plot_number,
                proj.name       AS project_name,
                u.name          AS agent_name,
                COALESCE(SUM(p.amount), 0)                   AS total_paid,
                r.agreed_price - COALESCE(SUM(p.amount), 0)  AS balance_due,
                (SELECT COUNT(*) FROM payment_schedules ps
                 WHERE ps.reservation_id = r.id
                 AND ps.status = 'overdue')                  AS overdue_count
         FROM reservations r
         JOIN leads    l    ON l.id    = r.lead_id
         JOIN plots    pl   ON pl.id   = r.plot_id
         JOIN projects proj ON proj.id = pl.project_id
         JOIN users    u    ON u.id    = r.agent_id
         LEFT JOIN payments p ON p.reservation_id = r.id
         $where
         GROUP BY r.id
         ORDER BY r.created_at DESC
         LIMIT {$paging['limit']} OFFSET {$paging['offset']}"
    );
    $stmt->execute($params);

    json_success(paginated_response($stmt->fetchAll(), $total, $paging));

} elseif ($method === 'POST') {

    // ============================================================
    // POST — create reservation
    // Body: { lead_id, plot_id, agreed_price, deposit_amount,
    //          installment_count, installment_day }
    // ============================================================
    require_role(['admin', 'manager']);
    required_fields(['lead_id', 'plot_id', 'agreed_price', 'deposit_amount']);

    $b = body();

    // ---- Verify lead belongs to tenant --------------------
    $lead = db()->prepare('SELECT * FROM leads WHERE id = ? AND tenant_id = ?');
    $lead->execute([(int)$b['lead_id'], $TENANT_ID]);
    $lead = $lead->fetch();
    if (!$lead) json_error('Lead not found', 404);

    // ---- Verify plot is available -------------------------
    $plot = db()->prepare(
        'SELECT pl.*, proj.name AS project_name
         FROM plots pl
         JOIN projects proj ON proj.id = pl.project_id
         WHERE pl.id = ? AND pl.tenant_id = ?'
    );
    $plot->execute([(int)$b['plot_id'], $TENANT_ID]);
    $plot = $plot->fetch();
    if (!$plot)                        json_error('Plot not found', 404);
    if ($plot['status'] !== 'available') json_error('Plot is not available — current status: ' . $plot['status'], 422);

    $installmentCount = (int) ($b['installment_count'] ?? 1);
    $installmentDay   = (int) ($b['installment_day']   ?? 5);
    $agreedPrice      = (float) $b['agreed_price'];
    $depositAmount    = (float) $b['deposit_amount'];

    // ---- Start transaction --------------------------------
    db()->beginTransaction();
    try {

        // Create reservation
        db()->prepare(
            'INSERT INTO reservations
             (tenant_id, lead_id, plot_id, agent_id, agreed_price, deposit_amount,
              installment_count, installment_day, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, "active")'
        )->execute([
            $TENANT_ID,
            (int)$b['lead_id'],
            (int)$b['plot_id'],
            $USER_ID,
            $agreedPrice,
            $depositAmount,
            $installmentCount,
            $installmentDay,
        ]);
        $reservationId = (int) db()->lastInsertId();

        // ---- Lock the plot --------------------------------
        db()->prepare("UPDATE plots SET status = 'reserved', updated_at = NOW() WHERE id = ?")
            ->execute([(int)$b['plot_id']]);

        // ---- Advance lead stage ---------------------------
        db()->prepare("UPDATE leads SET stage = 'converted', updated_at = NOW() WHERE id = ?")
            ->execute([(int)$b['lead_id']]);

        // ---- Generate installment schedule ----------------
        $remaining     = $agreedPrice - $depositAmount;
        $perInstallment = $installmentCount > 1
            ? round($remaining / ($installmentCount - 1), 2)
            : 0;

        // First installment = deposit (due today)
        db()->prepare(
            'INSERT INTO payment_schedules (tenant_id, reservation_id, installment_no, due_date, amount_due, status)
             VALUES (?, ?, 1, CURDATE(), ?, "pending")'
        )->execute([$TENANT_ID, $reservationId, $depositAmount]);

        // Remaining installments
        for ($i = 2; $i <= $installmentCount; $i++) {
            $monthsAhead = $i - 1;
            $dueDate     = date('Y-m-d', mktime(0, 0, 0,
                date('n') + $monthsAhead,
                $installmentDay,
                date('Y')
            ));
            // Last installment absorbs rounding difference
            $amount = ($i === $installmentCount)
                ? $remaining - ($perInstallment * ($installmentCount - 2))
                : $perInstallment;

            db()->prepare(
                'INSERT INTO payment_schedules (tenant_id, reservation_id, installment_no, due_date, amount_due)
                 VALUES (?, ?, ?, ?, ?)'
            )->execute([$TENANT_ID, $reservationId, $i, $dueDate, $amount]);
        }

        // ---- Log interaction on lead ----------------------
        db()->prepare(
            'INSERT INTO lead_interactions (tenant_id, lead_id, user_id, type, direction, body)
             VALUES (?, ?, ?, "note", "internal", ?)'
        )->execute([
            $TENANT_ID, (int)$b['lead_id'], $USER_ID,
            "Reservation created for plot {$plot['plot_number']} ({$plot['project_name']}) — KES " .
            number_format($agreedPrice) . " agreed, KES " . number_format($depositAmount) . " deposit. " .
            "$installmentCount installment(s) scheduled.",
        ]);

        log_activity($TENANT_ID, $USER_ID, 'reservation.created', 'reservation', $reservationId,
            "Reservation for plot {$plot['plot_number']} by {$lead['name']}",
            null, $b);

        db()->commit();

    } catch (Throwable $e) {
        db()->rollBack();
        json_error('Failed to create reservation: ' . $e->getMessage(), 500);
    }

    $reservation = db()->prepare('SELECT * FROM reservations WHERE id = ?');
    $reservation->execute([$reservationId]);
    json_success($reservation->fetch(), 'Reservation created and installment schedule generated');

} else {
    json_error('Method not allowed', 405);
}
