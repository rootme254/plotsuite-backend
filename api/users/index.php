<?php
// =============================================================
// GET  /api/users/index.php  — list all users for tenant
// POST /api/users/index.php  — create a new user
// =============================================================

require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../middleware/auth.php';

require_role(['admin', 'manager']);

$method = $_SERVER['REQUEST_METHOD'];

// ============================================================
// GET — list users
// ============================================================
if ($method === 'GET') {

    $stmt = db()->prepare(
        "SELECT id, name, email, phone, role, is_active, last_login_at, created_at
         FROM users
         WHERE tenant_id = ?
         ORDER BY FIELD(role,'admin','manager','agent'), name ASC"
    );
    $stmt->execute([$TENANT_ID]);

    json_success($stmt->fetchAll());
}

// ============================================================
// POST — create user (admin only)
// ============================================================
elseif ($method === 'POST') {

    require_role('admin');
    required_fields(['name', 'email', 'password', 'role']);

    $b = body();

    $validRoles = ['admin', 'manager', 'agent'];
    if (!in_array($b['role'], $validRoles)) {
        json_error('Invalid role. Must be: admin, manager, or agent', 422);
    }

    if (strlen($b['password']) < 6) {
        json_error('Password must be at least 6 characters', 422);
    }

    // Check email not already taken in this tenant
    $exists = db()->prepare(
        'SELECT id FROM users WHERE email = ? AND tenant_id = ? LIMIT 1'
    );
    $exists->execute([trim($b['email']), $TENANT_ID]);
    if ($exists->fetch()) {
        json_error('A user with this email already exists', 409);
    }

    $hash = password_hash(trim($b['password']), PASSWORD_BCRYPT);

    db()->prepare(
        'INSERT INTO users (tenant_id, name, email, phone, password_hash, role, is_active)
         VALUES (?, ?, ?, ?, ?, ?, 1)'
    )->execute([
        $TENANT_ID,
        trim($b['name']),
        trim($b['email']),
        trim($b['phone'] ?? ''),
        $hash,
        $b['role'],
    ]);

    $newId = (int) db()->lastInsertId();

    log_activity($TENANT_ID, $USER_ID, 'user.created', 'user', $newId,
        "{$AUTH_USER['name']} created account for {$b['name']} ({$b['role']})");

    $user = db()->prepare(
        'SELECT id, name, email, phone, role, is_active, created_at FROM users WHERE id = ?'
    );
    $user->execute([$newId]);

    json_success($user->fetch(), 'User created successfully');

} else {
    json_error('Method not allowed', 405);
}
