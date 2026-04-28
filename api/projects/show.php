<?php
// =============================================================
// GET    /api/projects/show.php?id=1  — project detail
// PUT    /api/projects/show.php?id=1  — update project
// DELETE /api/projects/show.php?id=1  — soft-delete (deactivate)
// =============================================================

require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../middleware/auth.php';

$method    = $_SERVER['REQUEST_METHOD'];
$projectId = get_int('id');

if (!$projectId) {
    json_error('Project ID required', 422);
}

// ---- Load and tenant-scope the project --------------------
$stmt = db()->prepare(
    'SELECT p.*, u.name AS created_by_name
     FROM projects p
     LEFT JOIN users u ON u.id = p.created_by
     WHERE p.id = ? AND p.tenant_id = ?'
);
$stmt->execute([$projectId, $TENANT_ID]);
$project = $stmt->fetch();

if (!$project) {
    json_error('Project not found', 404);
}

// ============================================================
// GET — project detail with plot counts
// ============================================================
if ($method === 'GET') {

    $plotStats = db()->prepare(
        "SELECT
            COUNT(*)                     AS total_plots,
            SUM(status = 'available')    AS available,
            SUM(status = 'reserved')     AS reserved,
            SUM(status = 'sold')         AS sold,
            MIN(price)                   AS price_from,
            MAX(price)                   AS price_to
         FROM plots WHERE project_id = ? AND tenant_id = ?"
    );
    $plotStats->execute([$projectId, $TENANT_ID]);
    $project['plot_stats'] = $plotStats->fetch();

    json_success($project);
}

// ============================================================
// PUT — update project (manager/admin only)
// ============================================================
elseif ($method === 'PUT') {

    require_role(['admin', 'manager']);
    $b   = body();
    $old = $project;

    $fields = ['name', 'location', 'county', 'description', 'amenities', 'map_image_path', 'is_active'];
    $sets   = [];
    $params = [];

    foreach ($fields as $f) {
        if (array_key_exists($f, $b)) {
            $sets[]   = "$f = ?";
            $params[] = ($f === 'amenities' && is_array($b[$f]))
                ? json_encode($b[$f])
                : $b[$f];
        }
    }

    if (empty($sets)) {
        json_error('No fields to update', 422);
    }

    $params[] = $projectId;
    $params[] = $TENANT_ID;

    db()->prepare('UPDATE projects SET ' . implode(', ', $sets) . ' WHERE id = ? AND tenant_id = ?')
        ->execute($params);

    log_activity($TENANT_ID, $USER_ID, 'project.updated', 'project', $projectId,
        "Project '{$project['name']}' updated", $old, $b);

    $updated = db()->prepare('SELECT * FROM projects WHERE id = ?');
    $updated->execute([$projectId]);
    json_success($updated->fetch(), 'Project updated');
}

// ============================================================
// DELETE — soft delete (admin only)
// ============================================================
elseif ($method === 'DELETE') {

    require_role('admin');

    db()->prepare('UPDATE projects SET is_active = 0 WHERE id = ? AND tenant_id = ?')
        ->execute([$projectId, $TENANT_ID]);

    log_activity($TENANT_ID, $USER_ID, 'project.deactivated', 'project', $projectId,
        "Project '{$project['name']}' deactivated");

    json_success(null, 'Project deactivated');

} else {
    json_error('Method not allowed', 405);
}
