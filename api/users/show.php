<?php
// =============================================================
// GET    /api/users/show.php?id=2        — user detail
// PUT    /api/users/show.php?id=2        — edit name/phone/role
// PATCH  /api/users/show.php?id=2        — toggle active/inactive
// DELETE /api/users/show.php?id=2        — deactivate (soft)
// POST   /api/users/reset.php?id=2       — reset password
// =============================================================

require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../middleware/auth.php';

require_role(['admin', 'manager']);

$method = $_SERVER['REQUEST_METHOD'];
$userId = get_int('id');

if (!$userId) json_error('User ID required', 422);

// Load user — must belong to same tenant
$stmt = db()->prepare(
    'SELECT id, name, email, phone, role, is_active, last_login_at, created_at
     FROM users WHERE id = ? AND tenant_id = ?'
);
$stmt->execute([$userId, $TENANT_ID]);
$target = $stmt->fetch();

if (!$target) json_error('User not found', 404);

// Managers cannot manage admins
if ($USER_ROLE === 'manager' && $target['role'] === 'admin') {
    json_error('Managers cannot modify admin accounts', 403);
}

// ============================================================
// GET — user detail
// ============================================================
if ($method === 'GET') {

    // Recent activity
    $activity = db()->prepare(
        'SELECT action, description, created_at
         FROM activity_logs
         WHERE user_id = ? AND tenant_id = ?
         ORDER BY created_at DESC LIMIT 20'
    );
    $activity->execute([$userId, $TENANT_ID]);
    $target['recent_activity'] = $activity->fetchAll();

    // Lead stats for agents
    if ($target['role'] === 'agent') {
        $stats = db()->prepare(
            "SELECT
                COUNT(*)                      AS total_leads,
                SUM(stage = 'converted')      AS conversions,
                SUM(stage = 'lost')           AS lost
             FROM leads WHERE assigned_to = ? AND tenant_id = ?"
        );
        $stats->execute([$userId, $TENANT_ID]);
        $target['lead_stats'] = $stats->fetch();
    }

    json_success($target);
}

// ============================================================
// PUT — edit user details
// ============================================================
elseif ($method === 'PUT') {

    require_role('admin');
    $b   = body();
    $old = $target;

    $allowed = ['name', 'phone'];
    $sets    = [];
    $params  = [];

    foreach ($allowed as $f) {
        if (array_key_exists($f, $b)) {
            $sets[]   = "$f = ?";
            $params[] = trim($b[$f]);
        }
    }

    // Role change — admins only, can't demote yourself
    if (isset($b['role'])) {
        if ((int)$userId === $USER_ID) {
            json_error('You cannot change your own role', 422);
        }
        if (!in_array($b['role'], ['admin','manager','agent'])) {
            json_error('Invalid role', 422);
        }
        $sets[]   = 'role = ?';
        $params[] = $b['role'];
    }

    if (empty($sets)) json_error('No fields to update', 422);

    $params[] = $userId;
    $params[] = $TENANT_ID;

    db()->prepare('UPDATE users SET ' . implode(', ', $sets) . ' WHERE id = ? AND tenant_id = ?')
        ->execute($params);

    log_activity($TENANT_ID, $USER_ID, 'user.updated', 'user', $userId,
        "{$AUTH_USER['name']} updated account for {$target['name']}",
        $old, $b);

    $updated = db()->prepare(
        'SELECT id, name, email, phone, role, is_active FROM users WHERE id = ?'
    );
    $updated->execute([$userId]);
    json_success($updated->fetch(), 'User updated');
}

// ============================================================
// PATCH — toggle active/inactive
// Body: { "is_active": 0 } or { "is_active": 1 }
// ============================================================
elseif ($method === 'PATCH') {

    require_role('admin');

    if ((int)$userId === $USER_ID) {
        json_error('You cannot deactivate your own account', 422);
    }

    $isActive = (int)(body()['is_active'] ?? 0);

    db()->prepare('UPDATE users SET is_active = ? WHERE id = ? AND tenant_id = ?')
        ->execute([$isActive, $userId, $TENANT_ID]);

    $action = $isActive ? 'user.activated' : 'user.deactivated';
    $desc   = $isActive ? "activated" : "deactivated";

    log_activity($TENANT_ID, $USER_ID, $action, 'user', $userId,
        "{$AUTH_USER['name']} $desc account for {$target['name']}");

    json_success(['is_active' => $isActive],
        'Account ' . ($isActive ? 'activated' : 'deactivated'));
}

// ============================================================
// DELETE — soft delete (deactivate)
// ============================================================
elseif ($method === 'DELETE') {

    require_role('admin');

    if ((int)$userId === $USER_ID) {
        json_error('You cannot delete your own account', 422);
    }

    // Check if user has leads assigned — warn but allow
    $leadCount = db()->prepare(
        "SELECT COUNT(*) FROM leads WHERE assigned_to = ? AND stage NOT IN ('converted','lost')"
    );
    $leadCount->execute([$userId]);
    $active = (int)$leadCount->fetchColumn();

    // Soft delete — just deactivate so data stays intact
    db()->prepare('UPDATE users SET is_active = 0 WHERE id = ? AND tenant_id = ?')
        ->execute([$userId, $TENANT_ID]);

    log_activity($TENANT_ID, $USER_ID, 'user.deactivated', 'user', $userId,
        "{$AUTH_USER['name']} deactivated account for {$target['name']}");

    $warning = $active > 0
        ? " Note: this user had $active active leads — reassign them."
        : '';

    json_success(['active_leads' => $active], 'Account deactivated.' . $warning);

} else {
    json_error('Method not allowed', 405);
}
