<?php
// =============================================================
// GET /api/plots/export.php?project_id=1&format=csv
// Exports all plots for a project as CSV (default) or JSON
// =============================================================

require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../middleware/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_error('Method not allowed', 405);
}

$projectId = get_int('project_id');
$format    = get_str('format', 'csv');

if (!$projectId) {
    json_error('project_id is required', 422);
}

// Verify project belongs to tenant
$proj = db()->prepare('SELECT name FROM projects WHERE id = ? AND tenant_id = ?');
$proj->execute([$projectId, $TENANT_ID]);
$project = $proj->fetch();
if (!$project) {
    json_error('Project not found', 404);
}

// Fetch all plots with buyer info if reserved/sold
$stmt = db()->prepare(
    "SELECT
        pl.plot_number,
        pl.size_sqm,
        pl.price,
        pl.min_deposit,
        pl.status,
        pl.title_deed_no,
        pl.notes,
        l.name    AS buyer_name,
        l.phone   AS buyer_phone,
        COALESCE(SUM(pay.amount), 0)                    AS total_paid,
        r.agreed_price - COALESCE(SUM(pay.amount), 0)   AS balance_due
     FROM plots pl
     LEFT JOIN reservations r  ON r.plot_id = pl.id AND r.status IN ('active','completed')
     LEFT JOIN leads l         ON l.id = r.lead_id
     LEFT JOIN payments pay    ON pay.reservation_id = r.id
     WHERE pl.project_id = ? AND pl.tenant_id = ?
     GROUP BY pl.id
     ORDER BY pl.plot_number ASC"
);
$stmt->execute([$projectId, $TENANT_ID]);
$plots = $stmt->fetchAll();

log_activity($TENANT_ID, $USER_ID, 'plot.exported', 'project', $projectId,
    "Exported " . count($plots) . " plots for project '{$project['name']}'");

// ---- CSV output -------------------------------------------
if ($format === 'csv') {
    $filename = 'plots_' . preg_replace('/[^a-z0-9]/i', '_', $project['name']) . '_' . date('Ymd') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header("Content-Disposition: attachment; filename=\"$filename\"");

    $out = fopen('php://output', 'w');
    fputcsv($out, ['Plot No', 'Size (sqm)', 'Price (KES)', 'Min Deposit', 'Status',
                   'Title Deed', 'Buyer Name', 'Buyer Phone', 'Total Paid', 'Balance Due', 'Notes']);

    foreach ($plots as $p) {
        fputcsv($out, [
            $p['plot_number'], $p['size_sqm'], $p['price'], $p['min_deposit'],
            $p['status'], $p['title_deed_no'], $p['buyer_name'], $p['buyer_phone'],
            $p['total_paid'], $p['balance_due'], $p['notes'],
        ]);
    }
    fclose($out);
    exit;
}

// ---- JSON fallback ----------------------------------------
json_success([
    'project' => $project['name'],
    'plots'   => $plots,
    'total'   => count($plots),
]);
