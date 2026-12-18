<?php
// Admin-only: read, download and clear the application logs (storage/logs).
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
function logs_pick_file(?string $name): ?string {
    $files = log_list_files();
    if (!$files) return null;
    if ($name === null || $name === '') return $files[0]['file'];
    return log_file_valid($name) && is_file(app_log_dir() . '/' . $name) ? $name : null;   // only real log files, never a path
}

try {
    switch ($action) {

    case 'files':
        api_json(['success' => true, 'files' => log_list_files(), 'dir_writable' => is_writable(app_log_dir()), 'level' => strtolower((string) ($_ENV['LOG_LEVEL'] ?? 'info'))]);

    case 'entries': {
        $file = logs_pick_file($_GET['file'] ?? null);
        if ($file === null) api_json(['success' => true, 'file' => null, 'entries' => [], 'has_more' => false, 'next_offset' => 0, 'counts' => [], 'channels' => []]);
        $limit  = max(10, min(100, (int) ($_GET['limit'] ?? 50)));
        $offset = max(0, (int) ($_GET['offset'] ?? 0));
        $r = log_read($file, ['level' => (string) ($_GET['level'] ?? ''), 'channel' => (string) ($_GET['channel'] ?? ''), 'q' => (string) ($_GET['q'] ?? '')], $offset, $limit);
        $out = ['success' => true, 'file' => $file] + $r;
        if ($offset === 0) $out += log_summary($file);   // counts + channel list only on the first page
        api_json($out);
    }

    case 'download': {
        $file = logs_pick_file($_GET['file'] ?? null);
        if ($file === null) api_json(['success' => false, 'message' => 'No such log file.'], 404);
        header('Content-Type: text/plain; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $file . '"');
        header('Content-Length: ' . filesize(app_log_dir() . '/' . $file));
        readfile(app_log_dir() . '/' . $file);
        exit;
    }

    case 'delete': {   // one day, or everything older than N days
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

    default: api_json(['success' => false, 'message' => 'Unknown action.'], 400);
    }
} catch (Throwable $e) {
    app_log_exception($e, 'admin', ['action' => $action]);
    api_json(['success' => false, 'message' => 'Could not read the logs.'], 500);
}
