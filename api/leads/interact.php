<?php
// =============================================================
// POST /api/leads/interact.php?lead_id=1
// Log a manual interaction: note, call, WhatsApp message, email
// Body: { "type": "note|call|whatsapp_out|email", "body": "..." }
// =============================================================

require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../middleware/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error('Method not allowed', 405);

$leadId = get_int('lead_id');
if (!$leadId) json_error('lead_id is required', 422);

required_fields(['type', 'body']);
$b = body();

// Verify lead belongs to tenant
$lead = db()->prepare('SELECT id, name, assigned_to FROM leads WHERE id = ? AND tenant_id = ?');
$lead->execute([$leadId, $TENANT_ID]);
$lead = $lead->fetch();

if (!$lead) json_error('Lead not found', 404);

// Agents can only interact with their own leads
if ($USER_ROLE === 'agent' && (int)$lead['assigned_to'] !== $USER_ID) {
    json_error('Access denied', 403);
}

$validTypes = ['note', 'call', 'whatsapp_out', 'sms_out', 'email'];
if (!in_array($b['type'], $validTypes)) {
    json_error('Invalid type. Must be: ' . implode(', ', $validTypes), 422);
}

// Determine direction
$direction = match($b['type']) {
    'note'  => 'internal',
    default => 'outbound',
};

db()->prepare(
    'INSERT INTO lead_interactions (tenant_id, lead_id, user_id, type, direction, body, is_automated)
     VALUES (?, ?, ?, ?, ?, ?, 0)'
)->execute([
    $TENANT_ID, $leadId, $USER_ID,
    $b['type'], $direction, trim($b['body']),
]);

$newId = (int) db()->lastInsertId();

// Update lead updated_at so it rises to the top of the list
db()->prepare('UPDATE leads SET updated_at = NOW() WHERE id = ?')
    ->execute([$leadId]);

log_activity($TENANT_ID, $USER_ID, 'lead.interaction', 'lead', $leadId,
    "{$AUTH_USER['name']} logged a {$b['type']} on lead '{$lead['name']}'");

json_success(['interaction_id' => $newId], 'Interaction logged');
