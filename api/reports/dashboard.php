<?php
// =============================================================
// GET /api/reports/dashboard.php
// Manager/Admin only — full KPI dashboard
//
// Query params:
//   period = this_month | last_month | this_year  (default: this_month)
//   project_id = filter by specific project
// =============================================================

require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../middleware/auth.php';

require_role(['admin', 'manager']);

if ($_SERVER['REQUEST_METHOD'] !== 'GET') json_error('Method not allowed', 405);

$period    = get_str('period', 'this_month');
$projectId = get_int('project_id');

// ---- Date range from period ----------------------------
$dateFrom = match($period) {
    'last_month' => date('Y-m-01', strtotime('first day of last month')),
    'this_year'  => date('Y-01-01'),
    default      => date('Y-m-01'),  // this_month
};
$dateTo = match($period) {
    'last_month' => date('Y-m-t', strtotime('last day of last month')),
    'this_year'  => date('Y-12-31'),
    default      => date('Y-m-t'),
};

$projectFilter       = $projectId ? 'AND pl.project_id = ?' : '';
$projectFilterParams = $projectId ? [$projectId] : [];

// ============================================================
// 1. PLOT INVENTORY SUMMARY
// ============================================================
$plotSummary = db()->prepare(
    "SELECT
        COUNT(*)                         AS total_plots,
        SUM(pl.status = 'available')     AS available,
        SUM(pl.status = 'reserved')      AS reserved,
        SUM(pl.status = 'sold')          AS sold,
        MIN(CASE WHEN pl.status='available' THEN pl.price END) AS price_from,
        MAX(CASE WHEN pl.status='available' THEN pl.price END) AS price_to
     FROM plots pl
     WHERE pl.tenant_id = ? $projectFilter"
);
$plotSummary->execute(array_merge([$TENANT_ID], $projectFilterParams));
$plotStats = $plotSummary->fetch();

// ============================================================
// 2. LEADS FUNNEL (current period)
// ============================================================
$funnel = db()->prepare(
    "SELECT stage, COUNT(*) AS count
     FROM leads
     WHERE tenant_id = ?
     AND DATE(created_at) BETWEEN ? AND ?
     GROUP BY stage
     ORDER BY FIELD(stage,'new','contacted','interested',
               'visit_scheduled','visited','negotiating','converted','lost')"
);
$funnel->execute([$TENANT_ID, $dateFrom, $dateTo]);
$funnelData = [];
foreach ($funnel->fetchAll() as $row) {
    $funnelData[$row['stage']] = (int)$row['count'];
}

// Total leads this period
$totalLeads = array_sum($funnelData);
$converted  = $funnelData['converted'] ?? 0;
$convRate   = $totalLeads > 0 ? round(($converted / $totalLeads) * 100, 1) : 0;

// ============================================================
// 3. REVENUE (current period)
// ============================================================
$revenue = db()->prepare(
    "SELECT
        COALESCE(SUM(p.amount), 0)  AS total_collected,
        COUNT(DISTINCT p.reservation_id) AS paying_reservations,
        COUNT(p.id)                  AS payment_count
     FROM payments p
     JOIN reservations r ON r.id = p.reservation_id
     JOIN plots pl        ON pl.id = r.plot_id
     WHERE p.tenant_id = ?
     AND p.payment_date BETWEEN ? AND ?
     $projectFilter"
);
$revenue->execute(array_merge([$TENANT_ID, $dateFrom, $dateTo], $projectFilterParams));
$revenueStats = $revenue->fetch();

// Expected vs collected
$expected = db()->prepare(
    "SELECT COALESCE(SUM(ps.amount_due), 0) AS total_expected
     FROM payment_schedules ps
     JOIN reservations r ON r.id = ps.reservation_id
     JOIN plots pl        ON pl.id = r.plot_id
     WHERE ps.tenant_id = ?
     AND ps.due_date BETWEEN ? AND ?
     $projectFilter"
);
$expected->execute(array_merge([$TENANT_ID, $dateFrom, $dateTo], $projectFilterParams));
$expectedAmount = (float) $expected->fetchColumn();

// ============================================================
// 4. OVERDUE SUMMARY
// ============================================================
$overdue = db()->prepare(
    "SELECT
        COUNT(*)                       AS overdue_count,
        COALESCE(SUM(ps.amount_due), 0) AS overdue_amount
     FROM payment_schedules ps
     JOIN reservations r ON r.id = ps.reservation_id
     JOIN plots pl        ON pl.id = r.plot_id
     WHERE ps.tenant_id = ? AND ps.status = 'overdue'
     $projectFilter"
);
$overdue->execute(array_merge([$TENANT_ID], $projectFilterParams));
$overdueStats = $overdue->fetch();

// ============================================================
// 5. AGENT LEADERBOARD (current period)
// ============================================================
$leaderboard = db()->prepare(
    "SELECT
        u.id, u.name,
        COUNT(DISTINCT l.id)                              AS leads_assigned,
        SUM(l.stage = 'converted')                        AS conversions,
        COUNT(DISTINCT r.id)                              AS reservations,
        COALESCE(SUM(p.amount), 0)                        AS revenue_collected
     FROM users u
     LEFT JOIN leads l        ON l.assigned_to = u.id
                              AND l.tenant_id = u.tenant_id
                              AND DATE(l.created_at) BETWEEN ? AND ?
     LEFT JOIN reservations r ON r.agent_id = u.id
                              AND r.tenant_id = u.tenant_id
                              AND DATE(r.created_at) BETWEEN ? AND ?
     LEFT JOIN payments p     ON p.reservation_id = r.id
                              AND p.payment_date BETWEEN ? AND ?
     WHERE u.tenant_id = ? AND u.role = 'agent' AND u.is_active = 1
     GROUP BY u.id
     ORDER BY revenue_collected DESC"
);
$leaderboard->execute([
    $dateFrom, $dateTo,
    $dateFrom, $dateTo,
    $dateFrom, $dateTo,
    $TENANT_ID,
]);
$agents = $leaderboard->fetchAll();

// ============================================================
// 6. MONTHLY REVENUE TREND (last 6 months)
// ============================================================
$trend = db()->prepare(
    "SELECT
        DATE_FORMAT(p.payment_date, '%Y-%m') AS month,
        COALESCE(SUM(p.amount), 0)           AS collected
     FROM payments p
     WHERE p.tenant_id = ?
     AND p.payment_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
     GROUP BY month
     ORDER BY month ASC"
);
$trend->execute([$TENANT_ID]);
$revenueTrend = $trend->fetchAll();

// ============================================================
// 7. RECENT ACTIVITY (last 10 entries)
// ============================================================
$activity = db()->prepare(
    "SELECT al.action, al.description, al.entity_type,
            al.created_at, u.name AS user_name
     FROM activity_logs al
     LEFT JOIN users u ON u.id = al.user_id
     WHERE al.tenant_id = ?
     ORDER BY al.created_at DESC
     LIMIT 10"
);
$activity->execute([$TENANT_ID]);

// ============================================================
// ASSEMBLE RESPONSE
// ============================================================
json_success([
    'period'     => ['from' => $dateFrom, 'to' => $dateTo, 'label' => $period],
    'plots'      => [
        'total'     => (int)$plotStats['total_plots'],
        'available' => (int)$plotStats['available'],
        'reserved'  => (int)$plotStats['reserved'],
        'sold'      => (int)$plotStats['sold'],
        'price_range' => [
            'from' => (float)($plotStats['price_from'] ?? 0),
            'to'   => (float)($plotStats['price_to']   ?? 0),
        ],
    ],
    'leads'      => [
        'total'           => $totalLeads,
        'funnel'          => $funnelData,
        'converted'       => $converted,
        'conversion_rate' => $convRate,
    ],
    'revenue'    => [
        'collected'          => (float)$revenueStats['total_collected'],
        'expected'           => $expectedAmount,
        'collection_rate'    => $expectedAmount > 0
            ? round(($revenueStats['total_collected'] / $expectedAmount) * 100, 1)
            : 0,
        'payment_count'      => (int)$revenueStats['payment_count'],
        'trend'              => $revenueTrend,
    ],
    'overdue'    => [
        'count'  => (int)$overdueStats['overdue_count'],
        'amount' => (float)$overdueStats['overdue_amount'],
    ],
    'agents'     => $agents,
    'activity'   => $activity->fetchAll(),
]);
