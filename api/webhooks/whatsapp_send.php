<?php
// =============================================================
// POST /api/webhooks/whatsapp_send.php
// Send a WhatsApp message to a lead from the agent inbox
// Body: { "lead_id": 1, "message": "Hello..." }
// =============================================================

require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../middleware/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error('Method not allowed', 405);

required_fields(['lead_id', 'message']);
$b = body();

$leadId  = (int) $b['lead_id'];
$message = trim($b['message']);

// Load lead and verify tenant
$lead = db()->prepare(
    'SELECT l.*, t.whatsapp_token
     FROM leads l
     JOIN tenants t ON t.id = l.tenant_id
     WHERE l.id = ? AND l.tenant_id = ?'
);
$lead->execute([$leadId, $TENANT_ID]);
$lead = $lead->fetch();

if (!$lead)              json_error('Lead not found', 404);
if (!$lead['whatsapp_id']) json_error('This lead has no WhatsApp ID', 422);
if (!$lead['whatsapp_token']) json_error('WhatsApp not configured for this tenant', 422);

// ---- Send via Meta Cloud API ------------------------------
$phoneNumberId = WA_PHONE_NUMBER_ID;
$token         = $lead['whatsapp_token'];

$payload = [
    'messaging_product' => 'whatsapp',
    'to'                => $lead['whatsapp_id'],
    'type'              => 'text',
    'text'              => ['body' => $message],
];

$ch = curl_init("https://graph.facebook.com/v18.0/{$phoneNumberId}/messages");
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => json_encode($payload),
    CURLOPT_HTTPHEADER     => [
        'Authorization: Bearer ' . $token,
        'Content-Type: application/json',
    ],
]);

$response   = curl_exec($ch);
$httpStatus = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

$result = json_decode($response, true);

if ($httpStatus !== 200) {
    json_error('WhatsApp API error: ' . ($result['error']['message'] ?? $response), 502);
}

// ---- Log as outbound interaction --------------------------
db()->prepare(
    'INSERT INTO lead_interactions (tenant_id, lead_id, user_id, type, direction, body, is_automated, meta)
     VALUES (?, ?, ?, "whatsapp_out", "outbound", ?, 0, ?)'
)->execute([
    $TENANT_ID, $leadId, $USER_ID, $message,
    json_encode(['wa_response' => $result]),
]);

db()->prepare('UPDATE leads SET updated_at = NOW() WHERE id = ?')
    ->execute([$leadId]);

log_activity($TENANT_ID, $USER_ID, 'lead.whatsapp_sent', 'lead', $leadId,
    "{$AUTH_USER['name']} sent WhatsApp to {$lead['name']}");

json_success(['message_sent' => $message], 'Message sent');
