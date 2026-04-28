<?php
// =============================================================
// Auth Middleware
// Include this at the top of every protected endpoint:
//   require_once __DIR__ . '/../middleware/auth.php';
// =============================================================

require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/JWT.php';

// Allow CORS for local React dev server
header('Access-Control-Allow-Origin: http://localhost:5173');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Content-Type: application/json');

// Pre-flight OPTIONS — return immediately
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// ---- Extract Bearer token ----------------------------------
// Apache on XAMPP often strips HTTP_AUTHORIZATION — check all sources
$authHeader = $_SERVER['HTTP_AUTHORIZATION']
           ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
           ?? '';

// Final fallback: getallheaders() works on most Apache+PHP setups
if (!$authHeader && function_exists('getallheaders')) {
    $allHeaders = getallheaders();
    $authHeader = $allHeaders['Authorization'] ?? $allHeaders['authorization'] ?? '';
}

if (!preg_match('/^Bearer\s+(.+)$/i', $authHeader, $m)) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'No token provided']);
    exit;
}

// ---- Decode & verify ---------------------------------------
try {
    $decoded = JWT::decode($m[1], JWT_SECRET);
} catch (RuntimeException $e) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    exit;
}

// ---- Load user from DB (ensures account still active) ------
$stmt = db()->prepare(
    'SELECT id, tenant_id, name, email, role, is_active
     FROM users WHERE id = ? AND tenant_id = ? LIMIT 1'
);
$stmt->execute([$decoded['sub'], $decoded['tenant_id']]);
$user = $stmt->fetch();

if (!$user || !$user['is_active']) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Account not found or disabled']);
    exit;
}

// ---- Inject into scope ------------------------------------
$AUTH_USER = $user;
$TENANT_ID = (int) $user['tenant_id'];
$USER_ID   = (int) $user['id'];
$USER_ROLE = $user['role'];

// ---- Role gate helper -------------------------------------
function require_role(string|array $roles): void
{
    global $USER_ROLE;
    $allowed = (array) $roles;
    if (!in_array($USER_ROLE, $allowed, true)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Insufficient permissions']);
        exit;
    }
}
