<?php
// =============================================================
// GET  /api/leads/visits.php              — list visits
// POST /api/leads/visits.php              — schedule a visit
// PATCH /api/leads/visits.php?id=1        — record outcome
//
// GET filters: agent_id, date, outcome, lead_id
// =============================================================

require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../middleware/auth.php';

$method  = $_SERVER['REQUEST_METHOD'];
$visitId = get_int('id');

// ============================================================
// GET — list visits
// ============================================================
if ($method === 'GET') {

    $paging  = paginate(get_int('page', 1), get_int('per_page', 30));
    $agentId = ($USER_ROLE === 'agent') ? $USER_ID : get_int('agent_id');
    $date    = get_str('date');       // YYYY-MM-DD
    $outcome = get_str('outcome');
    $leadId  = get_int('lead_id');

    $where  = 'WHERE sv.tenant_id = ?';
    $params = [$TENANT_ID];

    if ($agentId) { $where .= ' AND sv.agent_id = ?';              $params[] = $agentId; }
    if ($date)    { $where .= ' AND DATE(sv.scheduled_at) = ?';    $params[] = $date; }
    if ($outcome) { $where .= ' AND sv.outcome = ?';               $params[] = $outcome; }
    if ($leadId)  { $where .= ' AND sv.lead_id = ?';               $params[] = $leadId; }

    $total = db()->prepare("SELECT COUNT(*) FROM site_visits sv $where");
    $total->execute($params);
    $total = (int) $total->fetchColumn();

    $stmt = db()->prepare(
        "SELECT sv.*,
                l.name    AS lead_name,
                l.phone   AS lead_phone,
                u.name    AS agent_name,
                proj.name AS project_name,
                pl.plot_number
         FROM site_visits sv
         JOIN leads    l    ON l.id    = sv.lead_id
         JOIN users    u    ON u.id    = sv.agent_id
         JOIN projects proj ON proj.id = sv.project_id
         LEFT JOIN plots pl ON pl.id   = sv.plot_id
         $where
         ORDER BY sv.scheduled_at ASC
         LIMIT {$paging['limit']} OFFSET {$paging['offset']}"
    );
    $stmt->execute($params);

    json_success(paginated_response($stmt->fetchAll(), $total, $paging));
}

// ============================================================
// POST — schedule a site visit
// Body: { "lead_id", "project_id", "scheduled_at", "agent_id", "plot_id" }
// ============================================================
elseif ($method === 'POST') {

    required_fields(['lead_id', 'project_id', 'scheduled_at']);
    $b = body();

    $agentId   = isset($b['agent_id']) ? (int)$b['agent_id'] : $USER_ID;
    $leadId    = (int) $b['lead_id'];
    $projectId = (int) $b['project_id'];

    // Verify lead belongs to tenant
    $lead = db()->prepare('SELECT id, name FROM leads WHERE id = ? AND tenant_id = ?');
    $lead->execute([$leadId, $TENANT_ID]);
    $lead = $lead->fetch();
    if (!$lead) json_error('Lead not found', 404);

    db()->prepare(
        'INSERT INTO site_visits (tenant_id, lead_id, agent_id, project_id, plot_id, scheduled_at, notes)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        $TENANT_ID, $leadId, $agentId, $projectId,
        isset($b['plot_id']) ? (int)$b['plot_id'] : null,
        $b['scheduled_at'],
        trim($b['notes'] ?? ''),
    ]);

    $newId = (int) db()->lastInsertId();

    // Advance lead stage to visit_scheduled
    db()->prepare("UPDATE leads SET stage = 'visit_scheduled', updated_at = NOW() WHERE id = ?")
        ->execute([$leadId]);

    // Log interaction
    db()->prepare(
        'INSERT INTO lead_interactions (tenant_id, lead_id, user_id, type, direction, body)
         VALUES (?, ?, ?, "visit", "internal", ?)'
    )->execute([
        $TENANT_ID, $leadId, $USER_ID,
        "Site visit scheduled for " . $b['scheduled_at'],
    ]);

    log_activity($TENANT_ID, $USER_ID, 'visit.scheduled', 'site_visit', $newId,
        "Visit scheduled for lead '{$lead['name']}' on {$b['scheduled_at']}");

    json_success(['visit_id' => $newId], 'Visit scheduled');
}

// ============================================================
// PATCH — record visit outcome
// Body: { "outcome": "showed_up|no_show|interested|not_interested|converted",
//          "notes": "...", "actual_at": "2025-01-15 10:30:00" }
// ============================================================
elseif ($method === 'PATCH' && $visitId) {

    $b = body();
    $outcome = trim($b['outcome'] ?? '');

    $valid = ['showed_up','no_show','interested','not_interested','converted'];
    if (!in_array($outcome, $valid)) {
        json_error('Invalid outcome. Must be: ' . implode(', ', $valid), 422);
    }

    // Load visit
    $visit = db()->prepare('SELECT * FROM site_visits WHERE id = ? AND tenant_id = ?');
    $visit->execute([$visitId, $TENANT_ID]);
    $visit = $visit->fetch();
    if (!$visit) json_error('Visit not found', 404);

    $actualAt = trim($b['actual_at'] ?? date('Y-m-d H:i:s'));
    $notes    = trim($b['notes']    ?? '');

    db()->prepare(
        'UPDATE site_visits SET outcome = ?, actual_at = ?, notes = ?, updated_at = NOW()
         WHERE id = ? AND tenant_id = ?'
    )->execute([$outcome, $actualAt, $notes, $visitId, $TENANT_ID]);

    // Advance lead stage based on outcome
    $newLeadStage = match($outcome) {
        'showed_up', 'interested' => 'visited',
        'converted'               => 'negotiating',
        default                   => null,
    };

    if ($newLeadStage) {
        db()->prepare('UPDATE leads SET stage = ?, updated_at = NOW() WHERE id = ?')
            ->execute([$newLeadStage, $visit['lead_id']]);
    }

    // Log interaction
    db()->prepare(
        'INSERT INTO lead_interactions (tenant_id, lead_id, user_id, type, direction, body)
         VALUES (?, ?, ?, "visit", "internal", ?)'
    )->execute([
        $TENANT_ID, $visit['lead_id'], $USER_ID,
        "Visit outcome recorded: $outcome" . ($notes ? " — $notes" : ''),
    ]);

    log_activity($TENANT_ID, $USER_ID, 'visit.outcome_recorded', 'site_visit', $visitId,
        "Visit outcome: $outcome");

    json_success(['visit_id' => $visitId, 'outcome' => $outcome], 'Outcome recorded');

} else {
    json_error('Method not allowed', 405);
}
