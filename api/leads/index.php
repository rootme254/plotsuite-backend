<?php
// =============================================================
// GET  /api/leads/index.php   — list leads (filterable)
// POST /api/leads/index.php   — create a lead manually
//
// GET filters: stage, source, assigned_to, project_id,
//              search, date_from, date_to, page, per_page
// =============================================================

require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../middleware/auth.php';

$method = $_SERVER['REQUEST_METHOD'];

// ============================================================
// GET — list leads
// ============================================================
if ($method === 'GET') {

    $paging    = paginate(get_int('page', 1), get_int('per_page', 30));
    $stage     = get_str('stage');
    $source    = get_str('source');
    $projectId = get_int('project_id');
    $search    = get_str('search');
    $dateFrom  = get_str('date_from');
    $dateTo    = get_str('date_to');

    // Agents only see their own leads
    $assignedTo = ($USER_ROLE === 'agent') ? $USER_ID : get_int('assigned_to');

    $where  = 'WHERE l.tenant_id = ?';
    $params = [$TENANT_ID];

    if ($stage)      { $where .= ' AND l.stage = ?';              $params[] = $stage; }
    if ($source)     { $where .= ' AND l.source = ?';             $params[] = $source; }
    if ($projectId)  { $where .= ' AND l.interest_project_id = ?'; $params[] = $projectId; }
    if ($assignedTo) { $where .= ' AND l.assigned_to = ?';        $params[] = $assignedTo; }
    if ($dateFrom)   { $where .= ' AND DATE(l.created_at) >= ?';  $params[] = $dateFrom; }
    if ($dateTo)     { $where .= ' AND DATE(l.created_at) <= ?';  $params[] = $dateTo; }

    if ($search) {
        $where   .= ' AND (l.name LIKE ? OR l.phone LIKE ? OR l.email LIKE ?)';
        $params[] = "%$search%";
        $params[] = "%$search%";
        $params[] = "%$search%";
    }

    $total = db()->prepare("SELECT COUNT(*) FROM leads l $where");
    $total->execute($params);
    $total = (int) $total->fetchColumn();

    $stmt = db()->prepare(
        "SELECT l.*,
                u.name    AS agent_name,
                proj.name AS project_name,
                (SELECT COUNT(*) FROM lead_interactions li WHERE li.lead_id = l.id) AS interaction_count,
                (SELECT MAX(li2.created_at) FROM lead_interactions li2 WHERE li2.lead_id = l.id) AS last_interaction
         FROM leads l
         LEFT JOIN users    u    ON u.id    = l.assigned_to
         LEFT JOIN projects proj ON proj.id = l.interest_project_id
         $where
         ORDER BY l.updated_at DESC
         LIMIT {$paging['limit']} OFFSET {$paging['offset']}"
    );
    $stmt->execute($params);
    $leads = $stmt->fetchAll();

    json_success(paginated_response($leads, $total, $paging));
}

// ============================================================
// POST — create lead manually (walk-in, phone call, etc.)
// ============================================================
elseif ($method === 'POST') {

    required_fields(['name', 'phone']);
    $b = body();

    // Check for duplicate phone under this tenant
    $dup = db()->prepare('SELECT id FROM leads WHERE phone = ? AND tenant_id = ? LIMIT 1');
    $dup->execute([trim($b['phone']), $TENANT_ID]);
    if ($dup->fetch()) {
        json_error('A lead with this phone number already exists', 409);
    }

    $assignedTo = isset($b['assigned_to']) ? (int)$b['assigned_to'] : $USER_ID;

    $stmt = db()->prepare(
        'INSERT INTO leads
         (tenant_id, assigned_to, name, phone, email, source, interest_project_id,
          budget_min, budget_max, stage, notes)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $TENANT_ID,
        $assignedTo,
        trim($b['name']),
        trim($b['phone']),
        trim($b['email']       ?? ''),
        trim($b['source']      ?? 'other'),
        isset($b['interest_project_id']) ? (int)$b['interest_project_id'] : null,
        isset($b['budget_min']) ? (float)$b['budget_min'] : null,
        isset($b['budget_max']) ? (float)$b['budget_max'] : null,
        trim($b['stage']       ?? 'new'),
        trim($b['notes']       ?? ''),
    ]);

    $newId = (int) db()->lastInsertId();

    // Log first interaction as a note
    db()->prepare(
        'INSERT INTO lead_interactions (tenant_id, lead_id, user_id, type, direction, body)
         VALUES (?, ?, ?, ?, ?, ?)'
    )->execute([
        $TENANT_ID, $newId, $USER_ID, 'note', 'internal',
        'Lead created manually by ' . $AUTH_USER['name'],
    ]);

    log_activity($TENANT_ID, $USER_ID, 'lead.created', 'lead', $newId,
        "New lead '{$b['name']}' added via " . ($b['source'] ?? 'manual'), null, $b);

    $lead = db()->prepare('SELECT * FROM leads WHERE id = ?');
    $lead->execute([$newId]);
    json_success($lead->fetch(), 'Lead created');

} else {
    json_error('Method not allowed', 405);
}
