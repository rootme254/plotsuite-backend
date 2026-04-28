<?php
// =============================================================
// GET /api/tasks/today.php
// Returns a personalised daily task list for the logged-in user
// Agents see only their own tasks
// Managers/admins see all tasks across the tenant
// =============================================================

require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../middleware/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') json_error('Method not allowed', 405);

$agentFilter      = $USER_ROLE === 'agent' ? 'AND l.assigned_to = ?' : '';
$agentFilterParam = $USER_ROLE === 'agent' ? [$USER_ID] : [];

// ---- 1. OVERDUE FOLLOW-UPS --------------------------------
// Leads that haven't been touched in 3+ days and are not converted/lost
$stale = db()->prepare(
    "SELECT l.id, l.name, l.phone, l.stage, l.updated_at,
            u.name AS agent_name,
            DATEDIFF(NOW(), l.updated_at) AS days_since_contact
     FROM leads l
     LEFT JOIN users u ON u.id = l.assigned_to
     WHERE l.tenant_id = ?
     AND l.stage NOT IN ('converted','lost')
     AND l.updated_at < DATE_SUB(NOW(), INTERVAL 3 DAY)
     $agentFilter
     ORDER BY l.updated_at ASC
     LIMIT 20"
);
$stale->execute(array_merge([$TENANT_ID], $agentFilterParam));
$staleLeads = $stale->fetchAll();

// ---- 2. OVERDUE PAYMENTS -----------------------------------
$overdue = db()->prepare(
    "SELECT ps.id, ps.due_date, ps.amount_due,
            DATEDIFF(NOW(), ps.due_date) AS days_overdue,
            l.name  AS buyer_name,
            l.phone AS buyer_phone,
            pl.plot_number,
            proj.name AS project_name,
            u.name AS agent_name,
            r.id AS reservation_id
     FROM payment_schedules ps
     JOIN reservations r  ON r.id    = ps.reservation_id
     JOIN leads        l  ON l.id    = r.lead_id
     JOIN plots        pl ON pl.id   = r.plot_id
     JOIN projects     proj ON proj.id = pl.project_id
     JOIN users        u  ON u.id    = r.agent_id
     WHERE ps.tenant_id = ?
     AND ps.status = 'overdue'
     $agentFilter
     ORDER BY ps.due_date ASC
     LIMIT 20"
);
// For payment overdue, agent filter is on r.agent_id not l.assigned_to
$overdueFilter      = $USER_ROLE === 'agent' ? 'AND r.agent_id = ?' : '';
$overdueFilterParam = $USER_ROLE === 'agent' ? [$USER_ID] : [];
$overdue = db()->prepare(
    "SELECT ps.id, ps.due_date, ps.amount_due,
            DATEDIFF(NOW(), ps.due_date) AS days_overdue,
            l.name  AS buyer_name,
            l.phone AS buyer_phone,
            pl.plot_number,
            proj.name AS project_name,
            u.name    AS agent_name,
            r.id      AS reservation_id
     FROM payment_schedules ps
     JOIN reservations r   ON r.id    = ps.reservation_id
     JOIN leads        l   ON l.id    = r.lead_id
     JOIN plots        pl  ON pl.id   = r.plot_id
     JOIN projects     proj ON proj.id = pl.project_id
     JOIN users        u   ON u.id    = r.agent_id
     WHERE ps.tenant_id = ?
     AND ps.status = 'overdue'
     $overdueFilter
     ORDER BY ps.due_date ASC
     LIMIT 20"
);
$overdue->execute(array_merge([$TENANT_ID], $overdueFilterParam));
$overduePayments = $overdue->fetchAll();

// ---- 3. TODAY'S SITE VISITS --------------------------------
$visitsFilter      = $USER_ROLE === 'agent' ? 'AND sv.agent_id = ?' : '';
$visitsFilterParam = $USER_ROLE === 'agent' ? [$USER_ID] : [];
$visits = db()->prepare(
    "SELECT sv.id, sv.scheduled_at, sv.outcome,
            l.name  AS lead_name,
            l.phone AS lead_phone,
            proj.name AS project_name,
            u.name    AS agent_name
     FROM site_visits sv
     JOIN leads    l    ON l.id    = sv.lead_id
     JOIN projects proj ON proj.id = sv.project_id
     JOIN users    u    ON u.id    = sv.agent_id
     WHERE sv.tenant_id = ?
     AND DATE(sv.scheduled_at) = CURDATE()
     AND sv.outcome = 'pending'
     $visitsFilter
     ORDER BY sv.scheduled_at ASC"
);
$visits->execute(array_merge([$TENANT_ID], $visitsFilterParam));
$todayVisits = $visits->fetchAll();

// ---- 4. NEW LEADS (uncontacted, assigned to me) -----------
$newLeads = db()->prepare(
    "SELECT l.id, l.name, l.phone, l.source, l.created_at,
            u.name AS agent_name
     FROM leads l
     LEFT JOIN users u ON u.id = l.assigned_to
     WHERE l.tenant_id = ?
     AND l.stage = 'new'
     $agentFilter
     ORDER BY l.created_at DESC
     LIMIT 10"
);
$newLeads->execute(array_merge([$TENANT_ID], $agentFilterParam));
$newUncontacted = $newLeads->fetchAll();

// ---- 5. UPCOMING VISITS (next 7 days) ----------------------
$upcoming = db()->prepare(
    "SELECT sv.id, sv.scheduled_at,
            l.name  AS lead_name,
            l.phone AS lead_phone,
            proj.name AS project_name,
            u.name    AS agent_name
     FROM site_visits sv
     JOIN leads    l    ON l.id    = sv.lead_id
     JOIN projects proj ON proj.id = sv.project_id
     JOIN users    u    ON u.id    = sv.agent_id
     WHERE sv.tenant_id = ?
     AND DATE(sv.scheduled_at) BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)
     AND sv.outcome = 'pending'
     $visitsFilter
     ORDER BY sv.scheduled_at ASC"
);
$upcoming->execute(array_merge([$TENANT_ID], $visitsFilterParam));
$upcomingVisits = $upcoming->fetchAll();

// ---- 6. COMPLETED TODAY ------------------------------------
$doneToday = db()->prepare(
    "SELECT COUNT(*) FROM lead_interactions
     WHERE tenant_id = ?
     AND user_id = ?
     AND DATE(created_at) = CURDATE()
     AND type != 'system'"
);
$doneToday->execute([$TENANT_ID, $USER_ID]);
$completedCount = (int) $doneToday->fetchColumn();

// ---- Assemble response ------------------------------------
json_success([
    'agent_name'       => $AUTH_USER['name'],
    'date'             => date('l, d F Y'),
    'urgent'           => [
        'stale_leads'      => $staleLeads,
        'overdue_payments' => $overduePayments,
    ],
    'today'            => [
        'site_visits'  => $todayVisits,
        'new_leads'    => $newUncontacted,
    ],
    'upcoming_visits'  => $upcomingVisits,
    'completed_today'  => $completedCount,
    'counts' => [
        'stale'    => count($staleLeads),
        'overdue'  => count($overduePayments),
        'visits'   => count($todayVisits),
        'new'      => count($newUncontacted),
    ],
]);
