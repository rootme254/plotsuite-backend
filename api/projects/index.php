<?php
// =============================================================
// GET  /api/projects/index.php        — list tenant's projects
// POST /api/projects/index.php        — create a new project
// =============================================================

require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../middleware/auth.php';

$method = $_SERVER['REQUEST_METHOD'];

// ============================================================
// GET — list projects
// ============================================================
if ($method === 'GET') {

    $paging = paginate(get_int('page', 1), get_int('per_page', 20));
    $search = get_str('search');

    $where  = 'WHERE p.tenant_id = ?';
    $params = [$TENANT_ID];

    if ($search) {
        $where   .= ' AND (p.name LIKE ? OR p.location LIKE ?)';
        $params[] = "%$search%";
        $params[] = "%$search%";
    }

    // Active-only unless manager/admin requests all
    if ($USER_ROLE === 'agent') {
        $where   .= ' AND p.is_active = 1';
    }

    $total = db()->prepare("SELECT COUNT(*) FROM projects p $where");
    $total->execute($params);
    $total = (int) $total->fetchColumn();

    $stmt = db()->prepare(
        "SELECT p.*,
                u.name AS created_by_name,
                COUNT(pl.id)                                          AS total_plots,
                SUM(pl.status = 'available')                          AS available_plots,
                SUM(pl.status = 'reserved')                           AS reserved_plots,
                SUM(pl.status = 'sold')                               AS sold_plots
         FROM projects p
         LEFT JOIN users u  ON u.id = p.created_by
         LEFT JOIN plots pl ON pl.project_id = p.id
         $where
         GROUP BY p.id
         ORDER BY p.created_at DESC
         LIMIT {$paging['limit']} OFFSET {$paging['offset']}"
    );
    $stmt->execute($params);
    $projects = $stmt->fetchAll();

    json_success(paginated_response($projects, $total, $paging));
}

// ============================================================
// POST — create project (manager/admin only)
// ============================================================
elseif ($method === 'POST') {

    require_role(['admin', 'manager']);
    required_fields(['name', 'location']);

    $b = body();

    $stmt = db()->prepare(
        'INSERT INTO projects (tenant_id, name, location, county, description, amenities, map_image_path, is_active, created_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $TENANT_ID,
        trim($b['name']),
        trim($b['location']),
        trim($b['county']          ?? ''),
        trim($b['description']     ?? ''),
        isset($b['amenities']) ? json_encode($b['amenities']) : null,
        trim($b['map_image_path']  ?? ''),
        isset($b['is_active']) ? (int)$b['is_active'] : 1,
        $USER_ID,
    ]);

    $newId = (int) db()->lastInsertId();

    log_activity($TENANT_ID, $USER_ID, 'project.created', 'project', $newId,
        "Project '{$b['name']}' created", null, $b);

    $project = db()->prepare('SELECT * FROM projects WHERE id = ?');
    $project->execute([$newId]);

    json_success($project->fetch(), 'Project created', );

} else {
    json_error('Method not allowed', 405);
}
