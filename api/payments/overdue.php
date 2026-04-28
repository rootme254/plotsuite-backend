<?php
// =============================================================
// GET /api/payments/overdue.php
// Lists overdue payment schedule installments
// Auto-marks past-due schedules as overdue
// =============================================================

require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../middleware/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') json_error('Method not allowed', 405);

// Auto-mark pending schedules past their due date as overdue
db()->prepare(
    "UPDATE payment_schedules
     SET status = 'overdue'
     WHERE status = 'pending'
     AND due_date < CURDATE()
     AND reservation_id IN (
         SELECT id FROM reservations
         WHERE tenant_id = ? AND status = 'active'
     )"
)->execute([$TENANT_ID]);

$paging = paginate(get_int('page', 1), get_int('per_page', 50));

$agentFilter  = $USER_ROLE === 'agent' ? 'AND r.agent_id = ?' : '';
$agentParams  = $USER_ROLE === 'agent' ? [$USER_ID]           : [];

$total = db()->prepare(
    "SELECT COUNT(*)
     FROM payment_schedules ps
     JOIN reservations r ON r.id = ps.reservation_id
     WHERE r.tenant_id = ? AND ps.status = 'overdue'
     $agentFilter"
);
$total->execute(array_merge([$TENANT_ID], $agentParams));
$total = (int) $total->fetchColumn();

$stmt = db()->prepare(
    "SELECT ps.*,
            r.agreed_price, r.agent_id,
            l.name        AS buyer_name,
            l.phone       AS buyer_phone,
            pl.plot_number,
            proj.name     AS project_name,
            u.name        AS agent_name,
            DATEDIFF(CURDATE(), ps.due_date) AS days_overdue,
            r.id          AS reservation_id
     FROM payment_schedules ps
     JOIN reservations r   ON r.id    = ps.reservation_id
     JOIN leads        l   ON l.id    = r.lead_id
     JOIN plots        pl  ON pl.id   = r.plot_id
     JOIN projects     proj ON proj.id = pl.project_id
     JOIN users        u   ON u.id    = r.agent_id
     WHERE r.tenant_id = ? AND ps.status = 'overdue'
     $agentFilter
     ORDER BY ps.due_date ASC
     LIMIT {$paging['limit']} OFFSET {$paging['offset']}"
);
$stmt->execute(array_merge([$TENANT_ID], $agentParams));

json_success(paginated_response($stmt->fetchAll(), $total, $paging));
