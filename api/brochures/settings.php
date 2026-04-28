<?php
// =============================================================
// GET  /api/brochures/settings.php?project_id=1  — get template settings
// PUT  /api/brochures/settings.php?project_id=1  — update settings
// =============================================================

require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../middleware/auth.php';

$method    = $_SERVER['REQUEST_METHOD'];
$projectId = get_int('project_id');

if (!$projectId) json_error('project_id is required', 422);

// Verify project belongs to tenant
$project = db()->prepare('SELECT id, name FROM projects WHERE id = ? AND tenant_id = ?');
$project->execute([$projectId, $TENANT_ID]);
if (!$project->fetch()) json_error('Project not found', 404);

// Load template
$tmpl = db()->prepare(
    'SELECT * FROM brochure_templates WHERE project_id = ? AND tenant_id = ?'
);
$tmpl->execute([$projectId, $TENANT_ID]);
$template = $tmpl->fetch();

// ============================================================
// GET
// ============================================================
if ($method === 'GET') {
    json_success($template ?: ['message' => 'No template yet — generate a brochure first']);
}

// ============================================================
// PUT — update settings
// Body: { title, tagline, highlights, description, contact_info }
// ============================================================
elseif ($method === 'PUT') {

    require_role(['admin', 'manager']);
    $b = body();

    if (!$template) {
        // Create it
        db()->prepare(
            'INSERT INTO brochure_templates (tenant_id, project_id, title, tagline, highlights, contact_info)
             VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([
            $TENANT_ID, $projectId,
            trim($b['title']        ?? ''),
            trim($b['tagline']      ?? ''),
            isset($b['highlights']) ? json_encode($b['highlights']) : '[]',
            trim($b['contact_info'] ?? ''),
        ]);
    } else {
        $allowed = ['title','tagline','contact_info','hero_image_path','map_image_path'];
        $sets    = [];
        $params  = [];

        foreach ($allowed as $f) {
            if (array_key_exists($f, $b)) {
                $sets[]   = "$f = ?";
                $params[] = trim($b[$f]);
            }
        }
        if (isset($b['highlights'])) {
            $sets[]   = 'highlights = ?';
            $params[] = is_array($b['highlights'])
                ? json_encode($b['highlights'])
                : $b['highlights'];
        }
        if (isset($b['description'])) {
            $sets[]   = 'highlights = highlights'; // handled via project description
        }

        if ($sets) {
            $params[] = $projectId;
            $params[] = $TENANT_ID;
            db()->prepare(
                'UPDATE brochure_templates SET ' . implode(', ', $sets) .
                ' WHERE project_id = ? AND tenant_id = ?'
            )->execute($params);
        }
    }

    log_activity($TENANT_ID, $USER_ID, 'brochure.settings_updated', 'project', $projectId,
        "Brochure settings updated for project");

    $tmpl->execute([$projectId, $TENANT_ID]);
    json_success($tmpl->fetch(), 'Settings saved');

} else {
    json_error('Method not allowed', 405);
}
