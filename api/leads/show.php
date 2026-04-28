<?php
// =============================================================
// GET    /api/leads/show.php?id=1  — lead detail + timeline
// PUT    /api/leads/show.php?id=1  — update lead fields
// PATCH  /api/leads/show.php?id=1  — change stage only
// DELETE /api/leads/show.php?id=1  — soft delete (admin only)
// =============================================================

require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../middleware/auth.php';

$method = $_SERVER['REQUEST_METHOD'];
$leadId = get_int('id');

if (!$leadId) json_error('Lead ID required', 422);

// ---- Load & tenant-scope ----------------------------------
$stmt = db()->prepare(
    'SELECT l.*,
            u.name    AS agent_name,
            proj.name AS project_name
     FROM leads l
     LEFT JOIN users    u    ON u.id    = l.assigned_to
     LEFT JOIN projects proj ON proj.id = l.interest_project_id
     WHERE l.id = ? AND l.tenant_id = ?'
);
$stmt->execute([$leadId, $TENANT_ID]);
$lead = $stmt->fetch();

if (!$lead) json_error('Lead not found', 404);

// Agents can only access their own leads
if ($USER_ROLE === 'agent' && (int)$lead['assigned_to'] !== $USER_ID) {
    json_error('Access denied', 403);
}

// ============================================================
// GET — lead detail with full interaction timeline
// ============================================================
if ($method === 'GET') {

    // Interaction timeline
    $interactions = db()->prepare(
        'SELECT li.*, u.name AS user_name
         FROM lead_interactions li
         LEFT JOIN users u ON u.id = li.user_id
         WHERE li.lead_id = ? AND li.tenant_id = ?
         ORDER BY li.created_at ASC'
    );
    $interactions->execute([$leadId, $TENANT_ID]);
    $lead['interactions'] = $interactions->fetchAll();

    // Site visits
    $visits = db()->prepare(
        'SELECT sv.*, u.name AS agent_name, proj.name AS project_name
         FROM site_visits sv
         JOIN users    u    ON u.id    = sv.agent_id
         JOIN projects proj ON proj.id = sv.project_id
         WHERE sv.lead_id = ? AND sv.tenant_id = ?
         ORDER BY sv.scheduled_at DESC'
    );
    $visits->execute([$leadId, $TENANT_ID]);
    $lead['site_visits'] = $visits->fetchAll();

    // Active reservation if any
    $res = db()->prepare(
        'SELECT r.*, pl.plot_number, proj.name AS project_name,
                COALESCE(SUM(p.amount), 0) AS total_paid
         FROM reservations r
         JOIN plots    pl   ON pl.id   = r.plot_id
         JOIN projects proj ON proj.id = pl.project_id
         LEFT JOIN payments p ON p.reservation_id = r.id
         WHERE r.lead_id = ? AND r.tenant_id = ?
         GROUP BY r.id
         ORDER BY r.created_at DESC LIMIT 1'
    );
    $res->execute([$leadId, $TENANT_ID]);
    $lead['reservation'] = $res->fetch() ?: null;

    // Follow-up queue status
    $followups = db()->prepare(
        'SELECT fq.*, fr.name AS rule_name, fr.channel
         FROM follow_up_queue fq
         JOIN follow_up_rules fr ON fr.id = fq.rule_id
         WHERE fq.lead_id = ? AND fq.tenant_id = ?
         ORDER BY fq.scheduled_at ASC'
    );
    $followups->execute([$leadId, $TENANT_ID]);
    $lead['follow_ups'] = $followups->fetchAll();

    json_success($lead);
}

// ============================================================
// PUT — update lead fields
// ============================================================
elseif ($method === 'PUT') {

    $b   = body();
    $old = $lead;

    $allowed = ['name','phone','email','assigned_to','source',
                'interest_project_id','budget_min','budget_max','notes'];
    $sets    = [];
    $params  = [];

    foreach ($allowed as $f) {
        if (array_key_exists($f, $b)) {
            $sets[]   = "$f = ?";
            $params[] = $b[$f];
        }
    }

    if (empty($sets)) json_error('No fields to update', 422);

    $params[] = $leadId;
    $params[] = $TENANT_ID;

    db()->prepare('UPDATE leads SET ' . implode(', ', $sets) . ' WHERE id = ? AND tenant_id = ?')
        ->execute($params);

    log_activity($TENANT_ID, $USER_ID, 'lead.updated', 'lead', $leadId,
        "Lead '{$lead['name']}' updated", $old, $b);

    $updated = db()->prepare('SELECT * FROM leads WHERE id = ?');
    $updated->execute([$leadId]);
    json_success($updated->fetch(), 'Lead updated');
}

// ============================================================
// PATCH — stage change with auto follow-up scheduling
// Body: { "stage": "contacted", "note": "Called, interested" }
// ============================================================
elseif ($method === 'PATCH') {

    $b        = body();
    $newStage = trim($b['stage'] ?? '');
    $note     = trim($b['note']  ?? '');

    $validStages = ['new','contacted','interested','visit_scheduled',
                    'visited','negotiating','converted','lost'];

    if (!in_array($newStage, $validStages)) {
        json_error('Invalid stage', 422);
    }

    $oldStage = $lead['stage'];

    // Update stage
    db()->prepare('UPDATE leads SET stage = ?, updated_at = NOW() WHERE id = ? AND tenant_id = ?')
        ->execute([$newStage, $leadId, $TENANT_ID]);

    // Log stage change as interaction
    db()->prepare(
        'INSERT INTO lead_interactions (tenant_id, lead_id, user_id, type, direction, body)
         VALUES (?, ?, ?, ?, ?, ?)'
    )->execute([
        $TENANT_ID, $leadId, $USER_ID, 'system', 'internal',
        "Stage changed: $oldStage → $newStage" . ($note ? " | Note: $note" : ''),
    ]);

    // If a note was provided log it separately too
    if ($note) {
        db()->prepare(
            'INSERT INTO lead_interactions (tenant_id, lead_id, user_id, type, direction, body)
             VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([$TENANT_ID, $leadId, $USER_ID, 'note', 'internal', $note]);
    }

    // Schedule follow-up rules triggered by the new stage
    $rules = db()->prepare(
        'SELECT * FROM follow_up_rules
         WHERE tenant_id = ? AND trigger_stage = ? AND is_active = 1'
    );
    $rules->execute([$TENANT_ID, $newStage]);

    foreach ($rules->fetchAll() as $rule) {
        $scheduledAt = date('Y-m-d H:i:s', time() + ($rule['delay_hours'] * 3600));
        // Insert only if not already queued for this lead+rule
        db()->prepare(
            'INSERT IGNORE INTO follow_up_queue
             (tenant_id, lead_id, rule_id, scheduled_at, status)
             VALUES (?, ?, ?, ?, "pending")'
        )->execute([$TENANT_ID, $leadId, $rule['id'], $scheduledAt]);
    }

    log_activity($TENANT_ID, $USER_ID, 'lead.stage_changed', 'lead', $leadId,
        "Lead '{$lead['name']}' stage: $oldStage → $newStage",
        ['stage' => $oldStage], ['stage' => $newStage]);

    json_success(['id' => $leadId, 'stage' => $newStage], 'Stage updated');
}

// ============================================================
// DELETE — admin only
// ============================================================
elseif ($method === 'DELETE') {

    require_role('admin');

    // Can't delete a lead with an active reservation
    $hasRes = db()->prepare(
        'SELECT id FROM reservations WHERE lead_id = ? AND status = "active" LIMIT 1'
    );
    $hasRes->execute([$leadId]);
    if ($hasRes->fetch()) {
        json_error('Cannot delete a lead with an active reservation', 422);
    }

    db()->prepare('DELETE FROM leads WHERE id = ? AND tenant_id = ?')
        ->execute([$leadId, $TENANT_ID]);

    log_activity($TENANT_ID, $USER_ID, 'lead.deleted', 'lead', $leadId,
        "Lead '{$lead['name']}' deleted", $lead);

    json_success(null, 'Lead deleted');

} else {
    json_error('Method not allowed', 405);
}
