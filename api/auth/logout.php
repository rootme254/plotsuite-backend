<?php
// POST /api/auth/logout.php
// Requires: Bearer token
// JWT is stateless so we just log the event.
// The React app must delete the token from localStorage on its side.

require_once __DIR__ . '/../middleware/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_error('Method not allowed', 405);
}

db()->prepare(
    'INSERT INTO activity_logs (tenant_id, user_id, action, entity_type, entity_id, description, ip_address)
     VALUES (?, ?, ?, ?, ?, ?, ?)'
)->execute([
    $TENANT_ID,
    $USER_ID,
    'auth.logout',
    'user',
    $USER_ID,
    $AUTH_USER['name'] . ' logged out',
    $_SERVER['REMOTE_ADDR'] ?? null,
]);

json_success(null, 'Logged out successfully');
