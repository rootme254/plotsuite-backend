<?php
// =============================================================
// GET   /api/followups/queue.php           — view queue
// PATCH /api/followups/queue.php?id=1      — cancel a queued item
// POST  /api/followups/queue.php?fire=1    — manually trigger processor
//       (same as running the cron — useful for testing)
// =============================================================

require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../middleware/auth.php';

require_role(['admin', 'manager']);

$method = $_SERVER['REQUEST_METHOD'];
$itemId = get_int('id');
$fire   = get_int('fire');

// ============================================================
// GET — view queue with filters
// ============================================================
if ($method === 'GET') {

    $paging = paginate(get_int('page', 1), get_int('per_page', 30));
    $status = get_str('status');
    $leadId = get_int('lead_id');

    $where  = 'WHERE fq.tenant_id = ?';
    $params = [$TENANT_ID];

    if ($status) { $where .= ' AND fq.status = ?';  $params[] = $status; }
    if ($leadId) { $where .= ' AND fq.lead_id = ?'; $params[] = $leadId; }

    $total = db()->prepare("SELECT COUNT(*) FROM follow_up_queue fq $where");
    $total->execute($params);
    $total = (int) $total->fetchColumn();

    $stmt = db()->prepare(
        "SELECT fq.*,
                l.name    AS lead_name,
                l.phone   AS lead_phone,
                fr.name   AS rule_name,
                fr.channel,
                fr.trigger_stage
         FROM follow_up_queue fq
         JOIN leads           l  ON l.id  = fq.lead_id
         JOIN follow_up_rules fr ON fr.id = fq.rule_id
         $where
         ORDER BY fq.scheduled_at ASC
         LIMIT {$paging['limit']} OFFSET {$paging['offset']}"
    );
    $stmt->execute($params);

    json_success(paginated_response($stmt->fetchAll(), $total, $paging));
}

// ============================================================
// PATCH — cancel a pending queue item
// ============================================================
elseif ($method === 'PATCH' && $itemId) {

    $item = db()->prepare('SELECT * FROM follow_up_queue WHERE id = ? AND tenant_id = ?');
    $item->execute([$itemId, $TENANT_ID]);
    $item = $item->fetch();
    if (!$item) json_error('Queue item not found', 404);

    if ($item['status'] !== 'pending') {
        json_error('Only pending items can be cancelled', 422);
    }

    db()->prepare("UPDATE follow_up_queue SET status = 'cancelled' WHERE id = ?")
        ->execute([$itemId]);

    json_success(null, 'Follow-up cancelled');
}

// ============================================================
// POST with ?fire=1 — manually run the processor
// ============================================================
elseif ($method === 'POST' && $fire) {

    require_once __DIR__ . '/../../cron/process_followups.php';
    $result = process_followups($TENANT_ID);
    json_success($result, 'Processor ran');

} else {
    json_error('Method not allowed', 405);
}
