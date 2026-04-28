<?php
// =============================================================
// GET  /api/plots/index.php            — list plots (filterable)
// POST /api/plots/index.php            — create a plot
//
// GET filters: project_id, status, min_price, max_price,
//              min_size, max_size, search, page, per_page
// =============================================================

require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../middleware/auth.php';

$method = $_SERVER['REQUEST_METHOD'];

// ============================================================
// GET — list plots
// ============================================================
if ($method === 'GET') {

    $paging    = paginate(get_int('page', 1), get_int('per_page', 50));
    $projectId = get_int('project_id');
    $status    = get_str('status');
    $minPrice  = get_int('min_price');
    $maxPrice  = get_int('max_price');
    $minSize   = get_int('min_size');
    $maxSize   = get_int('max_size');
    $search    = get_str('search');

    $where  = 'WHERE pl.tenant_id = ?';
    $params = [$TENANT_ID];

    if ($projectId) {
        $where   .= ' AND pl.project_id = ?';
        $params[] = $projectId;
    }
    if ($status && in_array($status, ['available', 'reserved', 'sold'])) {
        $where   .= ' AND pl.status = ?';
        $params[] = $status;
    }
    if ($minPrice) { $where .= ' AND pl.price >= ?'; $params[] = $minPrice; }
    if ($maxPrice) { $where .= ' AND pl.price <= ?'; $params[] = $maxPrice; }
    if ($minSize)  { $where .= ' AND pl.size_sqm >= ?'; $params[] = $minSize; }
    if ($maxSize)  { $where .= ' AND pl.size_sqm <= ?'; $params[] = $maxSize; }
    if ($search) {
        $where   .= ' AND pl.plot_number LIKE ?';
        $params[] = "%$search%";
    }

    $total = db()->prepare("SELECT COUNT(*) FROM plots pl $where");
    $total->execute($params);
    $total = (int) $total->fetchColumn();

    $stmt = db()->prepare(
        "SELECT pl.*,
                proj.name AS project_name,
                r.id      AS reservation_id,
                l.name    AS buyer_name,
                l.phone   AS buyer_phone
         FROM plots pl
         JOIN projects proj ON proj.id = pl.project_id
         LEFT JOIN reservations r ON r.plot_id = pl.id AND r.status = 'active'
         LEFT JOIN leads l        ON l.id = r.lead_id
         $where
         ORDER BY pl.plot_number ASC
         LIMIT {$paging['limit']} OFFSET {$paging['offset']}"
    );
    $stmt->execute($params);
    $plots = $stmt->fetchAll();

    json_success(paginated_response($plots, $total, $paging));
}

// ============================================================
// POST — create plot (manager/admin only)
// ============================================================
elseif ($method === 'POST') {

    require_role(['admin', 'manager']);
    required_fields(['project_id', 'plot_number', 'size_sqm', 'price']);

    $b = body();

    // Verify project belongs to this tenant
    $proj = db()->prepare('SELECT id FROM projects WHERE id = ? AND tenant_id = ?');
    $proj->execute([(int)$b['project_id'], $TENANT_ID]);
    if (!$proj->fetch()) {
        json_error('Project not found', 404);
    }

    $stmt = db()->prepare(
        'INSERT INTO plots (tenant_id, project_id, plot_number, size_sqm, price, min_deposit, title_deed_no, notes)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $TENANT_ID,
        (int)  $b['project_id'],
        trim(  $b['plot_number']),
        (float)$b['size_sqm'],
        (float)$b['price'],
        isset($b['min_deposit'])   ? (float) $b['min_deposit']   : null,
        trim(  $b['title_deed_no'] ?? ''),
        trim(  $b['notes']         ?? ''),
    ]);

    $newId = (int) db()->lastInsertId();

    log_activity($TENANT_ID, $USER_ID, 'plot.created', 'plot', $newId,
        "Plot '{$b['plot_number']}' added to project {$b['project_id']}", null, $b);

    $plot = db()->prepare('SELECT * FROM plots WHERE id = ?');
    $plot->execute([$newId]);

    json_success($plot->fetch(), 'Plot created');

} else {
    json_error('Method not allowed', 405);
}
