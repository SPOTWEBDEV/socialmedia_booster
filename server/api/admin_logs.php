<?php
// Admin-only: read, download and clear the application log (storage/logs) and PHP's own error_log files.
ini_set('display_errors', '0');
require_once '../connection.php';
require_once '../paginate.php';
require_once '../log_reader.php';

api_require_admin($connection);
$action = $_GET['action'] ?? $_POST['action'] ?? '';
$in     = json_decode(file_get_contents('php://input'), true) ?: [];

function logs_need_csrf(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) api_json(['success' => false, 'message' => 'Session expired. Refresh the page.'], 419);
}
function logs_pick_file(?string $name): ?string {   // app log: only real log files by name, never a path
    $files = log_list_files();
    if (!$files) return null;
    if ($name === null || $name === '') return $files[0]['file'];
    return log_file_valid($name) && is_file(app_log_dir() . '/' . $name) ? $name : null;
}
function logs_diag(): array {
    $dir = app_log_dir(); $files = log_list_files();
    return ['dir' => $dir, 'exists' => is_dir($dir), 'writable' => is_dir($dir) && is_writable($dir), 'php_user' => log_php_user(),
            'level' => strtolower((string) ($_ENV['LOG_LEVEL'] ?? 'info')), 'last_write' => $files ? $files[0]['modified'] : null,
            'php_version' => PHP_VERSION, 'php_error_log' => (string) ini_get('error_log') ?: '(server default)'];
}
function logs_public_php_files(): array { return array_map(fn($f) => ['id' => $f['id'], 'label' => $f['label'], 'size' => $f['size'], 'modified' => $f['modified']], log_php_files()); }

try {
    switch ($action) {

    case 'files':
        api_json(['success' => true, 'files' => log_list_files(), 'php_files' => logs_public_php_files(), 'diag' => logs_diag()]);

    case 'entries': {
        $limit  = max(10, min(100, (int) ($_GET['limit'] ?? 50)));
        $offset = max(0, (int) ($_GET['offset'] ?? 0));
        $filter = ['level' => (string) ($_GET['level'] ?? ''), 'channel' => (string) ($_GET['channel'] ?? ''), 'q' => (string) ($_GET['q'] ?? '')];
        if (($_GET['source'] ?? 'app') === 'php') {
            $f = log_php_find((string) ($_GET['file'] ?? '')) ?? (log_php_files()[0] ?? null);
            if (!$f) api_json(['success' => true, 'source' => 'php', 'file' => null, 'entries' => [], 'has_more' => false, 'next_offset' => 0, 'counts' => [], 'channels' => []]);
            $out = ['success' => true, 'source' => 'php', 'file' => $f['id']] + log_php_read($f['path'], $filter, $offset, $limit, ($_GET['group'] ?? '1') === '1');
            if ($offset === 0) $out += log_php_summary($f['path']);
            api_json($out);
        }
        $file = logs_pick_file($_GET['file'] ?? null);
        if ($file === null) api_json(['success' => true, 'source' => 'app', 'file' => null, 'entries' => [], 'has_more' => false, 'next_offset' => 0, 'counts' => [], 'channels' => []]);
        $out = ['success' => true, 'source' => 'app', 'file' => $file] + log_read($file, $filter, $offset, $limit);
        if ($offset === 0) $out += log_summary($file);   // counts + channel list only on the first page
        api_json($out);
    }

    case 'download': {
        if (($_GET['source'] ?? 'app') === 'php') { $f = log_php_find((string) ($_GET['file'] ?? '')); $path = $f['path'] ?? null; $name = $f ? 'php-error_log-' . $f['id'] . '.txt' : ''; }
        else { $file = logs_pick_file($_GET['file'] ?? null); $path = $file ? app_log_dir() . '/' . $file : null; $name = (string) $file; }
        if (!$path || !is_file($path)) api_json(['success' => false, 'message' => 'No such log file.'], 404);
        header('Content-Type: text/plain; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Content-Length: ' . filesize($path));
        readfile($path);
        exit;
    }

    case 'delete': {   // app log: one day, or everything older than N days
        logs_need_csrf();
        $deleted = 0;
        if (!empty($in['file'])) {
            $file = logs_pick_file((string) $in['file']);
            if ($file === null) api_json(['success' => false, 'message' => 'No such log file.'], 404);
            if (@unlink(app_log_dir() . '/' . $file)) $deleted++;
        } else {
            $days = max(0, (int) ($in['older_than_days'] ?? 7));
            foreach (log_list_files() as $f) if (strtotime($f['date']) < strtotime("-$days days midnight") && @unlink(app_log_dir() . '/' . $f['file'])) $deleted++;
        }
        app_log('info', 'admin', "Admin cleared $deleted log file(s)", ['admin' => $_SESSION['admin_'] ?? null, 'request' => $in]);
        api_json(['success' => true, 'deleted' => $deleted]);
    }

    case 'truncate': {   // empty one PHP error_log file (they grow forever on shared hosting)
        logs_need_csrf();
        $f = log_php_find((string) ($in['file'] ?? ''));
        if (!$f) api_json(['success' => false, 'message' => 'No such file.'], 404);
        if (@file_put_contents($f['path'], '') === false) api_json(['success' => false, 'message' => 'The server did not allow emptying that file.'], 422);
        app_log('info', 'admin', 'Admin emptied a PHP error_log file', ['file' => $f['label'], 'admin' => $_SESSION['admin_'] ?? null]);
        api_json(['success' => true]);
    }

    case 'selftest': {   // proves the app log can really be written, and says why not if it cannot
        logs_need_csrf();
        $probe = 'selftest-' . bin2hex(random_bytes(3));
        $dir   = app_log_dir(); $file = $dir . '/app-' . date('Y-m-d') . '.log';
        $ref   = app_log('error', 'selftest', "Self-test entry $probe (written by the Error Logs page)", ['probe' => $probe]);
        $tail  = is_file($file) ? (string) @file_get_contents($file, false, null, max(0, filesize($file) - 8192)) : '';
        $ok    = strpos($tail, $probe) !== false;
        api_json(['success' => true, 'ok' => $ok, 'ref' => $ref] + logs_diag() + ['message' => $ok
            ? 'Logging works. A test entry was written (search "selftest").'
            : 'The test entry could NOT be written to ' . $dir . '. ' . (!is_dir($dir) ? 'The folder does not exist and could not be created.' : (!is_writable($dir) ? 'The folder is not writable by "' . log_php_user() . '".' : 'The file could not be written.')) . ' Make the folder writable (permissions 775) or set LOG_DIR in .env to a folder that is.']);
    }

    default: api_json(['success' => false, 'message' => 'Unknown action.'], 400);
    }
} catch (Throwable $e) {
    app_log_exception($e, 'admin', ['action' => $action]);
    api_json(['success' => false, 'message' => 'Could not read the logs.'], 500);
}
