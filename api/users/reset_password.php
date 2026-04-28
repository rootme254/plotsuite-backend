<?php
// =============================================================
// POST /api/users/reset_password.php
//
// Two modes:
//   1. Admin resets another user's password:
//      Body: { "user_id": 3, "new_password": "NewPass123" }
//
//   2. User changes their own password:
//      Body: { "current_password": "...", "new_password": "..." }
// =============================================================

require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../middleware/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error('Method not allowed', 405);

$b          = body();
$targetId   = isset($b['user_id']) ? (int)$b['user_id'] : $USER_ID;
$newPassword = trim($b['new_password'] ?? '');

if (strlen($newPassword) < 6) {
    json_error('New password must be at least 6 characters', 422);
}

// ---- Resetting someone else's password --------------------
if ($targetId !== $USER_ID) {

    // Only admins can reset other users' passwords
    require_role('admin');

    // Target must belong to same tenant
    $target = db()->prepare(
        'SELECT id, name, role FROM users WHERE id = ? AND tenant_id = ?'
    );
    $target->execute([$targetId, $TENANT_ID]);
    $target = $target->fetch();
    if (!$target) json_error('User not found', 404);

    // Managers can't be reset by other managers
    if ($USER_ROLE === 'manager' && $target['role'] === 'admin') {
        json_error('Cannot reset an admin password', 403);
    }

    $hash = password_hash($newPassword, PASSWORD_BCRYPT);
    db()->prepare('UPDATE users SET password_hash = ? WHERE id = ? AND tenant_id = ?')
        ->execute([$hash, $targetId, $TENANT_ID]);

    log_activity($TENANT_ID, $USER_ID, 'user.password_reset', 'user', $targetId,
        "{$AUTH_USER['name']} reset password for {$target['name']}");

    json_success(null, "Password reset for {$target['name']}");
}

// ---- Changing own password --------------------------------
else {

    $currentPassword = trim($b['current_password'] ?? '');
    if (!$currentPassword) json_error('Current password is required', 422);

    // Verify current password
    $user = db()->prepare(
        'SELECT password_hash FROM users WHERE id = ? AND tenant_id = ?'
    );
    $user->execute([$USER_ID, $TENANT_ID]);
    $user = $user->fetch();

    if (!password_verify($currentPassword, $user['password_hash'])) {
        json_error('Current password is incorrect', 401);
    }

    $hash = password_hash($newPassword, PASSWORD_BCRYPT);
    db()->prepare('UPDATE users SET password_hash = ? WHERE id = ? AND tenant_id = ?')
        ->execute([$hash, $USER_ID, $TENANT_ID]);

    log_activity($TENANT_ID, $USER_ID, 'user.password_changed', 'user', $USER_ID,
        "{$AUTH_USER['name']} changed their own password");

    json_success(null, 'Password changed successfully');
}
