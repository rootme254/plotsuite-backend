<?php
// =============================================================
// GET /api/reports/revenue.php
// Detailed revenue report — exportable as CSV
// Params: date_from, date_to, project_id, format=json|csv
// =============================================================

require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../middleware/auth.php';

require_role(['admin', 'manager']);

if ($_SERVER['REQUEST_METHOD'] !== 'GET') json_error('Method not allowed', 405);

$dateFrom  = get_str('date_from', date('Y-m-01'));
$dateTo    = get_str('date_to',   date('Y-m-t'));
$projectId = get_int('project_id');
$format    = get_str('format', 'json');

$where  = 'WHERE p.tenant_id = ? AND p.payment_date BETWEEN ? AND ?';
$params = [$TENANT_ID, $dateFrom, $dateTo];

if ($projectId) {
    $where   .= ' AND pl.project_id = ?';
    $params[] = $projectId;
}

$stmt = db()->prepare(
    "SELECT
        p.payment_date,
        p.amount,
        p.method,
        p.mpesa_receipt,
        l.name        AS buyer_name,
        l.phone       AS buyer_phone,
        pl.plot_number,
        proj.name     AS project_name,
        u.name        AS agent_name,
        p.verified,
        ps.installment_no
     FROM payments p
     JOIN reservations r  ON r.id    = p.reservation_id
     JOIN leads        l  ON l.id    = r.lead_id
     JOIN plots        pl ON pl.id   = r.plot_id
     JOIN projects     proj ON proj.id = pl.project_id
     JOIN users        u  ON u.id    = r.agent_id
     LEFT JOIN payment_schedules ps ON ps.id = p.schedule_id
     $where
     ORDER BY p.payment_date DESC"
);
$stmt->execute($params);
$payments = $stmt->fetchAll();

$total = array_sum(array_column($payments, 'amount'));

if ($format === 'csv') {
    $filename = 'revenue_' . $dateFrom . '_to_' . $dateTo . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header("Content-Disposition: attachment; filename=\"$filename\"");
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Date','Buyer','Phone','Plot','Project','Agent',
                   'Amount (KES)','Method','M-Pesa Receipt','Installment #','Verified']);
    foreach ($payments as $p) {
        fputcsv($out, [
            $p['payment_date'], $p['buyer_name'], $p['buyer_phone'],
            $p['plot_number'],  $p['project_name'], $p['agent_name'],
            $p['amount'],       $p['method'],       $p['mpesa_receipt'],
            $p['installment_no'], $p['verified'] ? 'Yes' : 'No',
        ]);
    }
    fputcsv($out, ['','','','','','TOTAL', number_format($total),'','','','']);
    fclose($out);
    exit;
}

json_success([
    'period'   => ['from' => $dateFrom, 'to' => $dateTo],
    'total'    => $total,
    'count'    => count($payments),
    'payments' => $payments,
]);
