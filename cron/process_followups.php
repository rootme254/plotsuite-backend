<?php
// =============================================================
// PLOTSUITE — Follow-up Processor
// cron/process_followups.php
//
// Run automatically via Windows Task Scheduler every 15 minutes:
//   "C:\xampp\php\php.exe" "C:\xampp\htdocs\plotsuite\cron\process_followups.php"
//
// Or trigger manually via the queue endpoint:
//   POST /api/followups/queue.php?fire=1
//
// Can be called two ways:
//   1. Direct CLI: php process_followups.php
//   2. Included:   require_once + process_followups($tenantId)
// =============================================================

// Bootstrap — works both from CLI and when included
$root = dirname(__DIR__);
require_once $root . '/config/constants.php';

// ---- Template renderer ------------------------------------
function render_template(string $template, array $lead, array $agent): string
{
    return strtr($template, [
        '{{name}}'    => $lead['name']    ?? '',
        '{{phone}}'   => $lead['phone']   ?? '',
        '{{project}}' => $lead['project_name'] ?? '',
        '{{agent}}'   => $agent['name']   ?? '',
    ]);
}

// ---- WhatsApp sender --------------------------------------
function send_whatsapp(string $to, string $message, string $token): bool
{
    if (!WA_PHONE_NUMBER_ID || !$token) return false;

    $payload = [
        'messaging_product' => 'whatsapp',
        'to'                => $to,
        'type'              => 'text',
        'text'              => ['body' => $message],
    ];

    $ch = curl_init('https://graph.facebook.com/v18.0/' . WA_PHONE_NUMBER_ID . '/messages');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload),
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json',
        ],
        CURLOPT_TIMEOUT => 10,
    ]);
    $response = curl_exec($ch);
    $status   = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return $status === 200;
}

// ---- SMS sender (Africa's Talking) ------------------------
// Swap this out for any SMS provider: Twilio, Infobip, etc.
function send_sms(string $to, string $message): bool
{
    // TODO: plug in your SMS provider credentials here
    // For now just log and return true during development
    error_log("[PlotSuite SMS] To: $to | Msg: $message");
    return true;
}

// ---- Main processor ---------------------------------------
function process_followups(?int $filterTenantId = null): array
{
    $now     = date('Y-m-d H:i:s');
    $results = ['processed' => 0, 'sent' => 0, 'failed' => 0, 'errors' => []];

    // Fetch all due pending items
    $where  = "WHERE fq.status = 'pending' AND fq.scheduled_at <= ?";
    $params = [$now];

    if ($filterTenantId) {
        $where   .= ' AND fq.tenant_id = ?';
        $params[] = $filterTenantId;
    }

    $items = db()->prepare(
        "SELECT fq.*,
                fr.message_template,
                fr.channel,
                fr.name          AS rule_name,
                l.name           AS lead_name,
                l.phone          AS lead_phone,
                l.whatsapp_id    AS lead_wa_id,
                l.email          AS lead_email,
                l.stage          AS lead_stage,
                l.assigned_to    AS agent_id,
                proj.name        AS project_name,
                u.name           AS agent_name,
                t.whatsapp_token AS tenant_wa_token
         FROM follow_up_queue fq
         JOIN follow_up_rules fr ON fr.id  = fq.rule_id
         JOIN leads           l  ON l.id   = fq.lead_id
         JOIN tenants         t  ON t.id   = fq.tenant_id
         LEFT JOIN projects   proj ON proj.id = l.interest_project_id
         LEFT JOIN users      u  ON u.id   = l.assigned_to
         $where
         ORDER BY fq.scheduled_at ASC
         LIMIT 100"
    );
    $items->execute($params);
    $due = $items->fetchAll();

    foreach ($due as $item) {
        $results['processed']++;

        // Render the message template with lead data
        $message = render_template(
            $item['message_template'],
            ['name' => $item['lead_name'], 'phone' => $item['lead_phone'],
             'project_name' => $item['project_name']],
            ['name' => $item['agent_name']]
        );

        $sent  = false;
        $error = null;

        // ---- Send based on channel ------------------------
        try {
            switch ($item['channel']) {

                case 'whatsapp':
                    if (!$item['lead_wa_id']) {
                        throw new RuntimeException('Lead has no WhatsApp ID');
                    }
                    $sent = send_whatsapp(
                        $item['lead_wa_id'],
                        $message,
                        $item['tenant_wa_token']
                    );
                    break;

                case 'sms':
                    $sent = send_sms($item['lead_phone'], $message);
                    break;

                case 'email':
                    // Email via PHP mail() — swap for PHPMailer/SMTP in production
                    if ($item['lead_email']) {
                        $sent = mail(
                            $item['lead_email'],
                            'Update from ' . ($item['project_name'] ?? 'us'),
                            $message
                        );
                    } else {
                        throw new RuntimeException('Lead has no email address');
                    }
                    break;

                default:
                    throw new RuntimeException('Unknown channel: ' . $item['channel']);
            }
        } catch (Throwable $e) {
            $sent  = false;
            $error = $e->getMessage();
        }

        // ---- Update queue item status ---------------------
        $newStatus = $sent ? 'sent' : 'failed';
        db()->prepare(
            'UPDATE follow_up_queue SET status = ?, sent_at = ?, error_message = ?
             WHERE id = ?'
        )->execute([
            $newStatus,
            $sent ? $now : null,
            $error,
            $item['id'],
        ]);

        // ---- Log as lead interaction ----------------------
        if ($sent) {
            db()->prepare(
                'INSERT INTO lead_interactions
                 (tenant_id, lead_id, user_id, type, direction, body, is_automated)
                 VALUES (?, ?, NULL, ?, "outbound", ?, 1)'
            )->execute([
                $item['tenant_id'],
                $item['lead_id'],
                $item['channel'] === 'whatsapp' ? 'whatsapp_out' : $item['channel'] . '_out',
                "[AUTO] {$item['rule_name']}: $message",
            ]);

            $results['sent']++;
        } else {
            $results['failed']++;
            $results['errors'][] = "Item {$item['id']} (lead {$item['lead_id']}): " . ($error ?? 'send failed');
        }

        // ---- Activity log ---------------------------------
        log_activity(
            $item['tenant_id'], 0,
            $sent ? 'followup.sent' : 'followup.failed',
            'lead', $item['lead_id'],
            ($sent ? 'Auto follow-up sent' : 'Auto follow-up FAILED') .
            " via {$item['channel']} — rule: {$item['rule_name']}"
        );
    }

    return $results;
}

// ---- Run directly if called from CLI ----------------------
if (php_sapi_name() === 'cli') {
    echo "[" . date('Y-m-d H:i:s') . "] PlotSuite follow-up processor starting...\n";
    $result = process_followups();
    echo "Processed : {$result['processed']}\n";
    echo "Sent      : {$result['sent']}\n";
    echo "Failed    : {$result['failed']}\n";
    if ($result['errors']) {
        echo "Errors:\n";
        foreach ($result['errors'] as $e) echo "  - $e\n";
    }
    echo "[" . date('Y-m-d H:i:s') . "] Done.\n";
}
