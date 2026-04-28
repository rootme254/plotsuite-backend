<?php
// =============================================================
// GET /api/payments/index.php — list all payments for tenant
// =============================================================

require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../middleware/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') json_error('Method not allowed', 405);

$paging        = paginate(get_int('page', 1), get_int('per_page', 100));
$reservationId = get_int('reservation_id');
$dateFrom      = get_str('date_from');
$dateTo        = get_str('date_to');

$where  = 'WHERE p.tenant_id = ?';
$params = [$TENANT_ID];

if ($reservationId) {
    $where   .= ' AND p.reservation_id = ?';
    $params[] = $reservationId;
}
if ($dateFrom) {
    $where   .= ' AND p.payment_date >= ?';
    $params[] = $dateFrom;
}
if ($dateTo) {
    $where   .= ' AND p.payment_date <= ?';
    $params[] = $dateTo;
}

// Agents only see payments for their reservations
if ($USER_ROLE === 'agent') {
    $where   .= ' AND r.agent_id = ?';
    $params[] = $USER_ID;
}

$total = db()->prepare(
    "SELECT COUNT(*)
     FROM payments p
     JOIN reservations r ON r.id = p.reservation_id
     $where"
);
$total->execute($params);
$total = (int) $total->fetchColumn();

$stmt = db()->prepare(
    "SELECT p.*,
            l.name        AS buyer_name,
            l.phone       AS buyer_phone,
            pl.plot_number,
            proj.name     AS project_name,
            u.name        AS agent_name,
            u.id          AS agent_id,
            rec.name      AS recorded_by_name
     FROM payments p
     JOIN reservations r   ON r.id    = p.reservation_id
     JOIN leads        l   ON l.id    = r.lead_id
     JOIN plots        pl  ON pl.id   = r.plot_id
     JOIN projects     proj ON proj.id = pl.project_id
     JOIN users        u   ON u.id    = r.agent_id
     LEFT JOIN users   rec ON rec.id  = p.recorded_by
     $where
     ORDER BY p.payment_date DESC, p.id DESC
     LIMIT {$paging['limit']} OFFSET {$paging['offset']}"
);
$stmt->execute($params);
$payments = $stmt->fetchAll();

json_success(paginated_response($payments, $total, $paging));
