<?php
// =============================================================
// GET  /api/templates/index.php         — list templates
// POST /api/templates/index.php         — create template
// PUT  /api/templates/index.php?id=1    — update template
// DELETE /api/templates/index.php?id=1  — delete template
// =============================================================

require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../middleware/auth.php';

$method     = $_SERVER['REQUEST_METHOD'];
$templateId = get_int('id');

// ============================================================
// GET — list all templates for this tenant
// ============================================================
if ($method === 'GET') {

    $stmt = db()->prepare(
        "SELECT * FROM message_templates
         WHERE tenant_id = ?
         ORDER BY category, name ASC"
    );
    $stmt->execute([$TENANT_ID]);
    json_success($stmt->fetchAll());
}

// ============================================================
// POST — create template (manager/admin only)
// ============================================================
elseif ($method === 'POST') {

    require_role(['admin', 'manager']);
    required_fields(['name', 'body', 'category']);

    $b = body();

    $validCategories = ['greeting','brochure','visit_reminder','follow_up','payment_reminder','closing'];
    if (!in_array($b['category'], $validCategories)) {
        json_error('Invalid category', 422);
    }

    db()->prepare(
        'INSERT INTO message_templates (tenant_id, name, category, body, channel)
         VALUES (?, ?, ?, ?, ?)'
    )->execute([
        $TENANT_ID,
        trim($b['name']),
        $b['category'],
        trim($b['body']),
        $b['channel'] ?? 'whatsapp',
    ]);

    $newId = (int) db()->lastInsertId();

    log_activity($TENANT_ID, $USER_ID, 'template.created', 'template', $newId,
        "Message template '{$b['name']}' created");

    $tmpl = db()->prepare('SELECT * FROM message_templates WHERE id = ?');
    $tmpl->execute([$newId]);
    json_success($tmpl->fetch(), 'Template created');
}

// ============================================================
// PUT — update template
// ============================================================
elseif ($method === 'PUT' && $templateId) {

    require_role(['admin', 'manager']);
    $b = body();

    $allowed = ['name', 'category', 'body', 'channel', 'is_active'];
    $sets    = [];
    $params  = [];

    foreach ($allowed as $f) {
        if (array_key_exists($f, $b)) {
            $sets[]   = "$f = ?";
            $params[] = $b[$f];
        }
    }

    if (empty($sets)) json_error('No fields to update', 422);

    $params[] = $templateId;
    $params[] = $TENANT_ID;

    db()->prepare(
        'UPDATE message_templates SET ' . implode(', ', $sets) .
        ' WHERE id = ? AND tenant_id = ?'
    )->execute($params);

    json_success(null, 'Template updated');
}

// ============================================================
// DELETE — remove template
// ============================================================
elseif ($method === 'DELETE' && $templateId) {

    require_role(['admin', 'manager']);

    db()->prepare('DELETE FROM message_templates WHERE id = ? AND tenant_id = ?')
        ->execute([$templateId, $TENANT_ID]);

    json_success(null, 'Template deleted');

} else {
    json_error('Method not allowed', 405);
}
