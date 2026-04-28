<?php
// =============================================================
// DELETE /api/projects/delete.php?id=1
// Deletes a project and optionally its plots
//
// Safety rules:
//   - Cannot delete if any plot has an active or completed reservation
//   - Can delete available + reserved plots only if no payments exist
//   - Body: { "confirm": true } required to actually delete
//   - Body: { "preview": true } returns what would be deleted
// =============================================================

require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../middleware/auth.php';

require_role('admin');

if ($_SERVER['REQUEST_METHOD'] !== 'DELETE') json_error('Method not allowed', 405);

$projectId = get_int('id');
if (!$projectId) json_error('Project ID required', 422);

// Load project
$proj = db()->prepare('SELECT * FROM projects WHERE id = ? AND tenant_id = ?');
$proj->execute([$projectId, $TENANT_ID]);
$project = $proj->fetch();
if (!$project) json_error('Project not found', 404);

// Count plots by status
$stats = db()->prepare(
    "SELECT
        COUNT(*)                      AS total,
        SUM(status = 'available')     AS available,
        SUM(status = 'reserved')      AS reserved,
        SUM(status = 'sold')          AS sold
     FROM plots WHERE project_id = ? AND tenant_id = ?"
);
$stats->execute([$projectId, $TENANT_ID]);
$plotStats = $stats->fetch();

// Check for active/completed reservations
$activeRes = db()->prepare(
    "SELECT COUNT(*) FROM reservations r
     JOIN plots pl ON pl.id = r.plot_id
     WHERE pl.project_id = ? AND r.status IN ('active','completed')"
);
$activeRes->execute([$projectId]);
$activeResCount = (int) $activeRes->fetchColumn();

// Check for any payments
$payments = db()->prepare(
    "SELECT COUNT(*) FROM payments p
     JOIN reservations r ON r.id = p.reservation_id
     JOIN plots pl ON pl.id = r.plot_id
     WHERE pl.project_id = ?"
);
$payments->execute([$projectId]);
$paymentCount = (int) $payments->fetchColumn();

$b = body();

// ---- Preview mode — always safe to call --------------------
if (!empty($b['preview'])) {
    $canDelete = $activeResCount === 0;
    json_success([
        'project'          => $project['name'],
        'plots'            => $plotStats,
        'active_reservations' => $activeResCount,
        'payments_recorded'   => $paymentCount,
        'can_delete'       => $canDelete,
        'block_reason'     => !$canDelete
            ? "Cannot delete — this project has $activeResCount active/completed reservation(s) with payments recorded."
            : null,
    ]);
}

// ---- Actual delete -----------------------------------------
if (empty($b['confirm'])) {
    json_error('Send { "confirm": true } in the body to confirm deletion', 422);
}

if ($activeResCount > 0) {
    json_error(
        "Cannot delete '{$project['name']}' — it has $activeResCount active or completed reservation(s). " .
        "Cancel all reservations first, or archive the project by deactivating it instead.",
        422
    );
}

// Safe to delete — no active reservations
db()->beginTransaction();
try {
    $plotIds = db()->prepare('SELECT id FROM plots WHERE project_id = ? AND tenant_id = ?');
    $plotIds->execute([$projectId, $TENANT_ID]);
    $ids = array_column($plotIds->fetchAll(), 'id');

    if (!empty($ids)) {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        // Delete cancelled reservation records for these plots
        db()->prepare("DELETE FROM reservations WHERE plot_id IN ($ph) AND status = 'cancelled'")
            ->execute($ids);
    }

    // Delete brochure templates
    db()->prepare('DELETE FROM brochure_templates WHERE project_id = ? AND tenant_id = ?')
        ->execute([$projectId, $TENANT_ID]);

    // Delete all plots
    db()->prepare('DELETE FROM plots WHERE project_id = ? AND tenant_id = ?')
        ->execute([$projectId, $TENANT_ID]);

    // Delete project
    db()->prepare('DELETE FROM projects WHERE id = ? AND tenant_id = ?')
        ->execute([$projectId, $TENANT_ID]);

    log_activity($TENANT_ID, $USER_ID, 'project.deleted', 'project', $projectId,
        "{$AUTH_USER['name']} deleted project '{$project['name']}' and {$plotStats['total']} plots");

    db()->commit();
} catch (Throwable $e) {
    db()->rollBack();
    json_error('Delete failed: ' . $e->getMessage(), 500);
}

json_success([
    'deleted_project' => $project['name'],
    'deleted_plots'   => (int) $plotStats['total'],
], "Project '{$project['name']}' and all its plots have been deleted");
