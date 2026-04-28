<?php
// =============================================================
// GET  /api/followups/rules.php      — list rules for tenant
// POST /api/followups/rules.php      — create a rule
// PUT  /api/followups/rules.php?id=1 — update a rule
// DELETE /api/followups/rules.php?id=1 — delete a rule
//
// A rule says:
//   "When a lead enters stage X, wait Y hours,
//    then send message Z via channel W"
//
// Placeholders in message_template:
//   {{name}}     — lead's name
//   {{agent}}    — assigned agent name
//   {{project}}  — project name
//   {{phone}}    — lead's phone
// =============================================================

require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../middleware/auth.php';

require_role(['admin', 'manager']);

$method = $_SERVER['REQUEST_METHOD'];
$ruleId = get_int('id');

// ============================================================
// GET — list all rules for this tenant
// ============================================================
if ($method === 'GET') {

    $stmt = db()->prepare(
        'SELECT r.*,
                COUNT(fq.id)                            AS total_queued,
                SUM(fq.status = "sent")                 AS total_sent,
                SUM(fq.status = "failed")               AS total_failed
         FROM follow_up_rules r
         LEFT JOIN follow_up_queue fq ON fq.rule_id = r.id
         WHERE r.tenant_id = ?
         GROUP BY r.id
         ORDER BY r.trigger_stage, r.delay_hours ASC'
    );
    $stmt->execute([$TENANT_ID]);
    json_success($stmt->fetchAll());
}

// ============================================================
// POST — create a new rule
// ============================================================
elseif ($method === 'POST') {

    required_fields(['name', 'trigger_stage', 'delay_hours', 'channel', 'message_template']);
    $b = body();

    $validStages   = ['new','contacted','interested','visit_scheduled','visited','negotiating'];
    $validChannels = ['whatsapp','sms','email'];

    if (!in_array($b['trigger_stage'], $validStages)) {
        json_error('Invalid trigger_stage', 422);
    }
    if (!in_array($b['channel'], $validChannels)) {
        json_error('Invalid channel. Must be: whatsapp, sms, email', 422);
    }

    db()->prepare(
        'INSERT INTO follow_up_rules (tenant_id, name, trigger_stage, delay_hours, channel, message_template, is_active)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        $TENANT_ID,
        trim($b['name']),
        $b['trigger_stage'],
        (int) $b['delay_hours'],
        $b['channel'],
        trim($b['message_template']),
        isset($b['is_active']) ? (int)$b['is_active'] : 1,
    ]);

    $newId = (int) db()->lastInsertId();

    log_activity($TENANT_ID, $USER_ID, 'rule.created', 'follow_up_rule', $newId,
        "Follow-up rule '{$b['name']}' created");

    $rule = db()->prepare('SELECT * FROM follow_up_rules WHERE id = ?');
    $rule->execute([$newId]);
    json_success($rule->fetch(), 'Rule created');
}

// ============================================================
// PUT — update a rule
// ============================================================
elseif ($method === 'PUT' && $ruleId) {

    $rule = db()->prepare('SELECT * FROM follow_up_rules WHERE id = ? AND tenant_id = ?');
    $rule->execute([$ruleId, $TENANT_ID]);
    if (!$rule->fetch()) json_error('Rule not found', 404);

    $b       = body();
    $allowed = ['name','trigger_stage','delay_hours','channel','message_template','is_active'];
    $sets    = [];
    $params  = [];

    foreach ($allowed as $f) {
        if (array_key_exists($f, $b)) {
            $sets[]   = "$f = ?";
            $params[] = $b[$f];
        }
    }

    if (empty($sets)) json_error('No fields to update', 422);

    $params[] = $ruleId;
    $params[] = $TENANT_ID;

    db()->prepare('UPDATE follow_up_rules SET ' . implode(', ', $sets) . ' WHERE id = ? AND tenant_id = ?')
        ->execute($params);

    log_activity($TENANT_ID, $USER_ID, 'rule.updated', 'follow_up_rule', $ruleId,
        "Follow-up rule updated");

    $updated = db()->prepare('SELECT * FROM follow_up_rules WHERE id = ?');
    $updated->execute([$ruleId]);
    json_success($updated->fetch(), 'Rule updated');
}

// ============================================================
// DELETE — remove a rule
// ============================================================
elseif ($method === 'DELETE' && $ruleId) {

    $rule = db()->prepare('SELECT * FROM follow_up_rules WHERE id = ? AND tenant_id = ?');
    $rule->execute([$ruleId, $TENANT_ID]);
    $rule = $rule->fetch();
    if (!$rule) json_error('Rule not found', 404);

    // Cancel any pending queue items for this rule
    db()->prepare("UPDATE follow_up_queue SET status = 'cancelled' WHERE rule_id = ? AND status = 'pending'")
        ->execute([$ruleId]);

    db()->prepare('DELETE FROM follow_up_rules WHERE id = ? AND tenant_id = ?')
        ->execute([$ruleId, $TENANT_ID]);

    log_activity($TENANT_ID, $USER_ID, 'rule.deleted', 'follow_up_rule', $ruleId,
        "Follow-up rule '{$rule['name']}' deleted");

    json_success(null, 'Rule deleted');

} else {
    json_error('Method not allowed', 405);
}
