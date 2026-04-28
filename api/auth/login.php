<?php
// POST /api/auth/login.php
// Body: { "email": "...", "password": "..." }
// Returns: { "success": true, "token": "...", "user": { ... } }

require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../middleware/JWT.php';

header('Access-Control-Allow-Origin: http://localhost:5173');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST')    { json_error('Method not allowed', 405); }

// ---- Parse body -------------------------------------------
$body = json_decode(file_get_contents('php://input'), true);
$email    = trim($body['email']    ?? '');
$password = trim($body['password'] ?? '');

if (!$email || !$password) {
    json_error('Email and password are required');
}

// ---- Look up user -----------------------------------------
$stmt = db()->prepare(
    'SELECT u.*, t.name AS tenant_name, t.slug AS tenant_slug, t.brand_color
     FROM users u
     JOIN tenants t ON t.id = u.tenant_id
     WHERE u.email = ? AND u.is_active = 1
     LIMIT 1'
);
$stmt->execute([$email]);
$user = $stmt->fetch();

if (!$user || !password_verify($password, $user['password_hash'])) {
    // Generic message — don't reveal which field was wrong
    json_error('Invalid email or password', 401);
}

// ---- Build JWT --------------------------------------------
$now     = time();
$expiry  = $now + (JWT_EXPIRY_HOURS * 3600);

$payload = [
    'sub'       => $user['id'],
    'tenant_id' => $user['tenant_id'],
    'role'      => $user['role'],
    'iat'       => $now,
    'exp'       => $expiry,
];

$token = JWT::encode($payload, JWT_SECRET);

// ---- Update last_login_at ---------------------------------
db()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')
    ->execute([$user['id']]);

// ---- Log the action ---------------------------------------
db()->prepare(
    'INSERT INTO activity_logs (tenant_id, user_id, action, entity_type, entity_id, description, ip_address)
     VALUES (?, ?, ?, ?, ?, ?, ?)'
)->execute([
    $user['tenant_id'],
    $user['id'],
    'auth.login',
    'user',
    $user['id'],
    $user['name'] . ' logged in',
    $_SERVER['REMOTE_ADDR'] ?? null,
]);

// ---- Respond ----------------------------------------------
json_success([
    'token'      => $token,
    'expires_at' => $expiry,
    'user' => [
        'id'           => (int) $user['id'],
        'name'         => $user['name'],
        'email'        => $user['email'],
        'role'         => $user['role'],
        'tenant_id'    => (int) $user['tenant_id'],
        'tenant_name'  => $user['tenant_name'],
        'tenant_slug'  => $user['tenant_slug'],
        'brand_color'  => $user['brand_color'],
    ],
], 'Login successful');
