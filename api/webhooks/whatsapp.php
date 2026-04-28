<?php
// =============================================================
// WhatsApp Cloud API Webhook
// GET  /api/webhooks/whatsapp.php  — Meta verification handshake
// POST /api/webhooks/whatsapp.php  — Incoming messages
//
// This endpoint is PUBLIC (no auth middleware) because Meta
// calls it directly. Security is via the verify_token check.
//
// Setup:
//   1. Run ngrok: ngrok http 80
//   2. Set webhook URL in Meta dashboard:
//      https://YOUR-NGROK-URL.ngrok.io/plotsuite/api/webhooks/whatsapp.php
//   3. Set verify token to match WA_VERIFY_TOKEN in constants.php
// =============================================================

require_once __DIR__ . '/../../config/constants.php';

// ============================================================
// GET — Meta verification handshake
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'GET') {

    $mode      = $_GET['hub_mode']         ?? '';
    $token     = $_GET['hub_verify_token'] ?? '';
    $challenge = $_GET['hub_challenge']    ?? '';

    if ($mode === 'subscribe' && $token === WA_VERIFY_TOKEN) {
        http_response_code(200);
        echo $challenge;
    } else {
        http_response_code(403);
        echo 'Verification failed';
    }
    exit;
}

// ============================================================
// POST — Incoming message from Meta
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $raw     = file_get_contents('php://input');
    $payload = json_decode($raw, true);

    // Acknowledge immediately — Meta requires 200 within 5 seconds
    http_response_code(200);
    echo json_encode(['status' => 'received']);
    // Flush so Meta gets the 200 right away
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    }

    // ---- Parse the payload ---------------------------------
    $entry   = $payload['entry'][0]          ?? null;
    $changes = $entry['changes'][0]          ?? null;
    $value   = $changes['value']             ?? null;
    $message = $value['messages'][0]         ?? null;
    $contact = $value['contacts'][0]         ?? null;

    if (!$message || !$contact) exit;

    $waId      = $message['from'];                    // phone number e.g. "254712345678"
    $waName    = $contact['profile']['name'] ?? '';
    $msgBody   = $message['text']['body']    ?? '[non-text message]';
    $msgType   = $message['type']            ?? 'text';
    $msgId     = $message['id']              ?? '';
    $phoneId   = $value['metadata']['phone_number_id'] ?? '';

    // ---- Find which tenant owns this phone number ----------
    // Match by whatsapp_token phone_number_id stored on tenant
    $tenant = db()->prepare(
        'SELECT id, name FROM tenants WHERE whatsapp_token IS NOT NULL AND is_active = 1 LIMIT 1'
    );
    $tenant->execute();
    $tenant = $tenant->fetch();

    if (!$tenant) exit; // No tenant configured — ignore

    $tenantId = (int) $tenant['id'];

    // ---- Find or create lead by WhatsApp ID ----------------
    $lead = db()->prepare(
        'SELECT * FROM leads WHERE whatsapp_id = ? AND tenant_id = ? LIMIT 1'
    );
    $lead->execute([$waId, $tenantId]);
    $lead = $lead->fetch();

    if (!$lead) {
        // New contact — auto-create lead
        db()->prepare(
            'INSERT INTO leads (tenant_id, name, phone, whatsapp_id, source, stage)
             VALUES (?, ?, ?, ?, "whatsapp", "new")'
        )->execute([
            $tenantId,
            $waName ?: "WA: $waId",
            $waId,
            $waId,
        ]);
        $leadId = (int) db()->lastInsertId();

        // Log auto-creation
        log_activity($tenantId, 0, 'lead.auto_created', 'lead', $leadId,
            "New lead auto-created from WhatsApp: $waName ($waId)");

        // Schedule follow-up rules for 'new' stage
        $rules = db()->prepare(
            'SELECT * FROM follow_up_rules
             WHERE tenant_id = ? AND trigger_stage = "new" AND is_active = 1'
        );
        $rules->execute([$tenantId]);
        foreach ($rules->fetchAll() as $rule) {
            $scheduledAt = date('Y-m-d H:i:s', time() + ($rule['delay_hours'] * 3600));
            db()->prepare(
                'INSERT IGNORE INTO follow_up_queue
                 (tenant_id, lead_id, rule_id, scheduled_at, status)
                 VALUES (?, ?, ?, ?, "pending")'
            )->execute([$tenantId, $leadId, $rule['id'], $scheduledAt]);
        }

    } else {
        $leadId = (int) $lead['id'];

        // Update name if WhatsApp provided one and we only have a default
        if ($waName && str_starts_with($lead['name'], 'WA: ')) {
            db()->prepare('UPDATE leads SET name = ? WHERE id = ?')
                ->execute([$waName, $leadId]);
        }
    }

    // ---- Log the inbound message as an interaction ---------
    db()->prepare(
        'INSERT INTO lead_interactions
         (tenant_id, lead_id, user_id, type, direction, body, is_automated, meta)
         VALUES (?, ?, NULL, "whatsapp_in", "inbound", ?, 0, ?)'
    )->execute([
        $tenantId,
        $leadId,
        $msgBody,
        json_encode(['wa_message_id' => $msgId, 'type' => $msgType, 'raw' => $payload]),
    ]);

    // Update lead touched timestamp
    db()->prepare('UPDATE leads SET updated_at = NOW() WHERE id = ?')
        ->execute([$leadId]);

    exit;
}

http_response_code(405);
echo 'Method not allowed';
