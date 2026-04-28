<?php
// GET /api/auth/me.php
// Returns the current authenticated user.
// React calls this on app load to restore session from stored token.

require_once __DIR__ . '/../middleware/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_error('Method not allowed', 405);
}

// Fetch fresh tenant info alongside user
$stmt = db()->prepare(
    'SELECT u.id, u.name, u.email, u.role, u.phone, u.tenant_id,
            t.name AS tenant_name, t.slug AS tenant_slug, t.brand_color, t.logo_path
     FROM users u
     JOIN tenants t ON t.id = u.tenant_id
     WHERE u.id = ? LIMIT 1'
);
$stmt->execute([$USER_ID]);
$row = $stmt->fetch();

json_success([
    'id'          => (int) $row['id'],
    'name'        => $row['name'],
    'email'       => $row['email'],
    'phone'       => $row['phone'],
    'role'        => $row['role'],
    'tenant_id'   => (int) $row['tenant_id'],
    'tenant_name' => $row['tenant_name'],
    'tenant_slug' => $row['tenant_slug'],
    'brand_color' => $row['brand_color'],
    'logo_path'   => $row['logo_path'],
]);
