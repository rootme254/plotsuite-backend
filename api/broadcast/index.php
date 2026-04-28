<?php
// =============================================================
// GET  /api/broadcast/index.php          — preview recipients
// POST /api/broadcast/index.php          — send broadcast
//
// Body: {
//   "message":    "Hello {{name}}...",
//   "filters": {
//     "stage":      "interested",     // optional
//     "project_id": 1,                // optional
//     "source":     "whatsapp",       // optional
//     "has_whatsapp": true            // only leads with WA ID
//   }
// }
// =============================================================

require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../middleware/auth.php';

require_role(['admin', 'manager']);

$method = $_SERVER['REQUEST_METHOD'];

// ---- Build filtered lead query ----------------------------
function get_broadcast_leads(array $filters, int $tenantId): array
{
    $where  = 'WHERE l.tenant_id = ? AND l.stage NOT IN ("converted","lost")';
    $params = [$tenantId];

    if (!empty($filters['stage'])) {
        $where   .= ' AND l.stage = ?';
        $params[] = $filters['stage'];
    }
    if (!empty($filters['project_id'])) {
        $where   .= ' AND l.interest_project_id = ?';
        $params[] = (int) $filters['project_id'];
    }
    if (!empty($filters['source'])) {
        $where   .= ' AND l.source = ?';
        $params[] = $filters['source'];
    }
    if (!empty($filters['has_whatsapp'])) {
        $where .= ' AND l.whatsapp_id IS NOT NULL AND l.whatsapp_id != ""';
    }

    $stmt = db()->prepare(
        "SELECT l.id, l.name, l.phone, l.whatsapp_id, l.stage,
                u.name AS agent_name,
                proj.name AS project_name
         FROM leads l
         LEFT JOIN users    u    ON u.id    = l.assigned_to
         LEFT JOIN projects proj ON proj.id = l.interest_project_id
         $where
         ORDER BY l.name ASC
         LIMIT 500"
    );
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function render_message(string $template, array $lead): string
{
    return strtr($template, [
        '{{name}}'    => $lead['name']         ?? '',
        '{{phone}}'   => $lead['phone']        ?? '',
        '{{project}}' => $lead['project_name'] ?? '',
        '{{agent}}'   => $lead['agent_name']   ?? '',
    ]);
}

// ============================================================
// GET — preview who will receive the broadcast
// ============================================================
if ($method === 'GET') {
    $filters = [
        'stage'        => get_str('stage'),
        'project_id'   => get_int('project_id'),
        'source'       => get_str('source'),
        'has_whatsapp' => (bool) get_int('has_whatsapp'),
    ];

    $leads = get_broadcast_leads($filters, $TENANT_ID);

    json_success([
        'count'  => count($leads),
        'leads'  => array_slice($leads, 0, 10), // preview first 10
        'has_more' => count($leads) > 10,
    ]);
}

// ============================================================
// POST — send the broadcast
// ============================================================
elseif ($method === 'POST') {

    $b       = body();
    $message = trim($b['message'] ?? '');
    $filters = $b['filters'] ?? [];

    if (!$message) json_error('Message is required', 422);
    if (strlen($message) < 5) json_error('Message is too short', 422);

    $leads = get_broadcast_leads($filters, $TENANT_ID);

    if (empty($leads)) {
        json_error('No leads match your filters', 422);
    }

    // Load tenant WhatsApp token
    $tenant = db()->prepare('SELECT whatsapp_token FROM tenants WHERE id = ?');
    $tenant->execute([$TENANT_ID]);
    $waToken = $tenant->fetchColumn();

    $results = [
        'total'     => count($leads),
        'sent'      => 0,
        'failed'    => 0,
        'no_wa'     => 0,
        'errors'    => [],
    ];

    foreach ($leads as $lead) {
        $rendered = render_message($message, $lead);

        // Log the broadcast message as an interaction regardless
        db()->prepare(
            'INSERT INTO lead_interactions
             (tenant_id, lead_id, user_id, type, direction, body, is_automated)
             VALUES (?, ?, ?, "whatsapp_out", "outbound", ?, 0)'
        )->execute([
            $TENANT_ID, $lead['id'], $USER_ID,
            "[BROADCAST] $rendered",
        ]);

        // Send via WhatsApp API if configured and lead has WA ID
        if ($waToken && !empty($lead['whatsapp_id'])) {
            $payload = [
                'messaging_product' => 'whatsapp',
                'to'                => $lead['whatsapp_id'],
                'type'              => 'text',
                'text'              => ['body' => $rendered],
            ];

            $ch = curl_init('https://graph.facebook.com/v18.0/' . WA_PHONE_NUMBER_ID . '/messages');
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => json_encode($payload),
                CURLOPT_HTTPHEADER     => [
                    'Authorization: Bearer ' . $waToken,
                    'Content-Type: application/json',
                ],
                CURLOPT_TIMEOUT => 8,
            ]);
            $resp   = curl_exec($ch);
            $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($status === 200) {
                $results['sent']++;
            } else {
                $results['failed']++;
                $results['errors'][] = "Failed for {$lead['name']}: " . $resp;
            }
        } else {
            // No WA configured — just log, count as sent (manual follow up)
            $results['no_wa']++;
        }
    }

    log_activity($TENANT_ID, $USER_ID, 'broadcast.sent', 'broadcast', 0,
        "{$AUTH_USER['name']} sent broadcast to {$results['total']} leads");

    $sentMsg = $waToken
        ? "{$results['sent']} sent via WhatsApp, {$results['failed']} failed, {$results['no_wa']} logged (no WA)"
        : "Logged for {$results['total']} leads (WhatsApp not configured — messages saved to timelines)";

    json_success($results, $sentMsg);

} else {
    json_error('Method not allowed', 405);
}
