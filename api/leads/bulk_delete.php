<?php
// =============================================================
// POST /api/leads/bulk_delete.php
// Body: { "ids": [1,2,3] }          — delete specific leads
//    or { "filter": "lost" }         — delete all lost leads
//    or { "filter": "inactive_30" }  — delete leads with no activity in 30 days
//    or { "filter": "new_inactive" } — delete new leads older than 14 days
// =============================================================

require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../middleware/auth.php';

require_role(['admin', 'manager']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error('Method not allowed', 405);

$b      = body();
$ids    = $b['ids']    ?? [];
$filter = $b['filter'] ?? '';

// Safety: cannot delete leads that have an active reservation
function get_safe_ids(array $ids, int $tenantId): array {
    if (empty($ids)) return [];
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = db()->prepare(
        "SELECT l.id FROM leads l
         WHERE l.id IN ($placeholders)
         AND l.tenant_id = ?
         AND l.id NOT IN (
             SELECT lead_id FROM reservations
             WHERE status IN ('active','completed')
         )"
    );
    $stmt->execute([...$ids, $tenantId]);
    return array_column($stmt->fetchAll(), 'id');
}

// Build target IDs based on filter or explicit IDs
$targetIds = [];

if (!empty($ids) && is_array($ids)) {
    // Explicit list
    $targetIds = get_safe_ids(array_map('intval', $ids), $TENANT_ID);

} elseif ($filter === 'lost') {
    $stmt = db()->prepare(
        "SELECT id FROM leads WHERE tenant_id = ? AND stage = 'lost'
         AND id NOT IN (SELECT lead_id FROM reservations WHERE status IN ('active','completed'))"
    );
    $stmt->execute([$TENANT_ID]);
    $targetIds = array_column($stmt->fetchAll(), 'id');

} elseif ($filter === 'inactive_30') {
    $stmt = db()->prepare(
        "SELECT id FROM leads
         WHERE tenant_id = ?
         AND stage NOT IN ('converted','lost')
         AND updated_at < DATE_SUB(NOW(), INTERVAL 30 DAY)
         AND id NOT IN (SELECT lead_id FROM reservations WHERE status IN ('active','completed'))"
    );
    $stmt->execute([$TENANT_ID]);
    $targetIds = array_column($stmt->fetchAll(), 'id');

} elseif ($filter === 'new_inactive') {
    $stmt = db()->prepare(
        "SELECT id FROM leads
         WHERE tenant_id = ?
         AND stage = 'new'
         AND created_at < DATE_SUB(NOW(), INTERVAL 14 DAY)
         AND id NOT IN (SELECT lead_id FROM reservations WHERE status IN ('active','completed'))"
    );
    $stmt->execute([$TENANT_ID]);
    $targetIds = array_column($stmt->fetchAll(), 'id');

} else {
    json_error('Provide ids array or a valid filter', 422);
}

if (empty($targetIds)) {
    json_success(['deleted' => 0], 'No leads matched — nothing deleted');
}

// Preview mode — return count without deleting
if (!empty($b['preview'])) {
    json_success(['would_delete' => count($targetIds)], 'Preview only');
}

// Delete interactions and queue entries first, then leads
$placeholders = implode(',', array_fill(0, count($targetIds), '?'));

db()->prepare("DELETE FROM lead_interactions WHERE lead_id IN ($placeholders) AND tenant_id = ?")
    ->execute([...$targetIds, $TENANT_ID]);

db()->prepare("DELETE FROM follow_up_queue WHERE lead_id IN ($placeholders) AND tenant_id = ?")
    ->execute([...$targetIds, $TENANT_ID]);

db()->prepare("DELETE FROM site_visits WHERE lead_id IN ($placeholders) AND tenant_id = ?")
    ->execute([...$targetIds, $TENANT_ID]);

db()->prepare("DELETE FROM leads WHERE id IN ($placeholders) AND tenant_id = ?")
    ->execute([...$targetIds, $TENANT_ID]);

$count = count($targetIds);

log_activity($TENANT_ID, $USER_ID, 'leads.bulk_deleted', 'lead', 0,
    "{$AUTH_USER['name']} deleted $count lead(s)" . ($filter ? " (filter: $filter)" : ''));

json_success(['deleted' => $count], "$count lead(s) deleted successfully");
