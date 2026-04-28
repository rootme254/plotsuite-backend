<?php
// =============================================================
// helpers.php — shared utilities for all controllers
// Included automatically via auth.php → constants.php chain
// =============================================================

// ---- Activity log writer ----------------------------------
// Call this after every INSERT / UPDATE / DELETE
function log_activity(
    int    $tenantId,
    int    $userId,
    string $action,
    string $entityType,
    int    $entityId,
    string $description,
    mixed  $oldValue = null,
    mixed  $newValue = null
): void {
    try {
        db()->prepare(
            'INSERT INTO activity_logs
             (tenant_id, user_id, action, entity_type, entity_id, description, old_value, new_value, ip_address, user_agent)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $tenantId,
            $userId,
            $action,
            $entityType,
            $entityId,
            $description,
            $oldValue !== null ? json_encode($oldValue) : null,
            $newValue !== null ? json_encode($newValue) : null,
            $_SERVER['REMOTE_ADDR']    ?? null,
            $_SERVER['HTTP_USER_AGENT'] ?? null,
        ]);
    } catch (Throwable) {
        // Logging must never break the main request
    }
}

// ---- Pagination helper ------------------------------------
function paginate(int $page = 1, int $perPage = 20): array
{
    $page    = max(1, $page);
    $perPage = min(100, max(1, $perPage));
    $offset  = ($page - 1) * $perPage;
    return ['limit' => $perPage, 'offset' => $offset, 'page' => $page, 'per_page' => $perPage];
}

function paginated_response(array $data, int $total, array $paging): array
{
    return [
        'data'  => $data,
        'meta'  => [
            'total'       => $total,
            'page'        => $paging['page'],
            'per_page'    => $paging['per_page'],
            'total_pages' => (int) ceil($total / $paging['per_page']),
        ],
    ];
}

// ---- Input helpers ----------------------------------------
function body(): array
{
    static $body = null;
    if ($body === null) {
        $body = json_decode(file_get_contents('php://input'), true) ?? [];
    }
    return $body;
}

function required_fields(array $fields): void
{
    $body    = body();
    $missing = [];
    foreach ($fields as $f) {
        if (!isset($body[$f]) || (is_string($body[$f]) && trim($body[$f]) === '')) {
            $missing[] = $f;
        }
    }
    if ($missing) {
        json_error('Missing required fields: ' . implode(', ', $missing), 422);
    }
}

function get_int(string $key, int $default = 0): int
{
    return (int) ($_GET[$key] ?? $default);
}

function get_str(string $key, string $default = ''): string
{
    return trim($_GET[$key] ?? $default);
}
