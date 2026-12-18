<?php
// Shared helpers for list endpoints: paging arguments, safe LIKE, prepared-statement helpers and auth guards.
// Rule for every list endpoint: a page size is always applied (default 25, hard maximum 100).

require_once __DIR__ . '/logger.php';

if (!function_exists('api_json')) {
    function api_json(array $d, int $code = 200): void {
        if (($d['success'] ?? true) === false && !isset($d['ref'])) $d['ref'] = app_request_id();
        http_response_code($code);
        header('Content-Type: application/json');
        echo json_encode($d);
        exit;
    }
}

function api_arg(string $k, string $d = ''): string {
    return trim((string) ($_POST[$k] ?? $_GET[$k] ?? $d));
}

/** @return array{0:int,1:int,2:int} [page, perPage, offset] */
function page_args(int $defaultPer = 25, int $maxPer = 100): array {
    $page = max(1, (int) api_arg('page', '1'));
    $per  = (int) api_arg('per_page', (string) $defaultPer);
    $per  = max(5, min($maxPer, $per));
    return [$page, $per, ($page - 1) * $per];
}

function like_arg(string $s): string { return '%' . addcslashes($s, "%_\\") . '%'; }

function page_meta(int $total, int $page, int $per): array {
    return ['total' => $total, 'page' => $page, 'per_page' => $per, 'pages' => max(1, (int) ceil($total / $per))];
}

/** Run a prepared SELECT and return all rows. $types like 'ssi'. */
function db_all(mysqli $c, string $sql, string $types = '', array $params = []): array {
    $st = $c->prepare($sql);
    if ($types !== '') $st->bind_param($types, ...$params);
    $st->execute();
    $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();
    return $rows;
}
function db_one(mysqli $c, string $sql, string $types = '', array $params = []): ?array {
    $rows = db_all($c, $sql . ' LIMIT 1', $types, $params);
    return $rows[0] ?? null;
}
function db_count(mysqli $c, string $sql, string $types = '', array $params = []): int {
    $r = db_all($c, $sql, $types, $params);
    return (int) (array_values($r[0] ?? [0])[0]);
}

/** Admin-only gate for JSON endpoints. Same session key the admin pages use. */
function api_require_admin(mysqli $c): int {
    if (empty($_SESSION['admin_'])) api_json(['success' => false, 'message' => 'Admin sign-in required.'], 401);
    $id  = (int) $_SESSION['admin_'];
    $row = db_one($c, 'SELECT id FROM admin WHERE id = ?', 'i', [$id]);
    if (!$row) api_json(['success' => false, 'message' => 'Admin sign-in required.'], 401);
    return $id;
}
function api_is_admin(mysqli $c): bool {
    if (empty($_SESSION['admin_'])) return false;
    return (bool) db_one($c, 'SELECT id FROM admin WHERE id = ?', 'i', [(int) $_SESSION['admin_']]);
}
/** Signed-in customer gate. The user id ALWAYS comes from the session, never from the request. */
function api_require_user(): int {
    if (empty($_SESSION['user_id']) || !ctype_digit((string) $_SESSION['user_id'])) {
        api_json(['success' => false, 'message' => 'Please sign in.'], 401);
    }
    return (int) $_SESSION['user_id'];
}
