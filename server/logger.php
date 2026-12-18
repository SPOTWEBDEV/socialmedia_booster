<?php
// Central application logger.
//
// One JSON object per line in  storage/logs/app-YYYY-MM-DD.log  (change the folder with LOG_DIR in .env).
// Each entry has: time, request reference, level, channel (sujan / smsman / accounts / numbers / currency / php ...),
// the message, the file:line it came from, the raw third-party answer (HTTP status, body), request details
// (URL, user, admin, IP), and for exceptions the class, file, line and a short trace.
// Passwords, tokens, API keys and account credentials are masked before anything is written.
//
// .env (all optional):  LOG_LEVEL=info|warning|error|debug   (default info)
//                       LOG_DIR=/path/outside/webroot         (default <project>/storage/logs)
//                       LOG_KEEP_DAYS=30                      (older files are deleted automatically)
//
// Logging can never break a page: every failure inside the logger is swallowed.

if (defined('APP_LOGGER_LOADED')) return;
define('APP_LOGGER_LOADED', true);

const APP_LOG_LEVELS = ['debug' => 100, 'info' => 200, 'warning' => 300, 'error' => 400, 'critical' => 500];

/** Short id shared by every log line of one request; also returned to the browser so a report can be matched to its log. */
function app_request_id(): string {
    static $id = null;
    return $id ??= bin2hex(random_bytes(4));
}

function app_log_dir(): string {
    static $dir = null;
    if ($dir !== null) return $dir;
    $d = trim((string) ($_ENV['LOG_DIR'] ?? ''));
    $d = rtrim($d !== '' ? $d : dirname(__DIR__) . '/storage/logs', "/\\");
    if (!is_dir($d)) @mkdir($d, 0775, true);
    if (is_dir($d) && !is_file($d . '/.htaccess')) @file_put_contents($d . '/.htaccess', "Require all denied\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n");
    return $dir = $d;
}

function app_log_short_path(string $p): string {
    $p = str_replace('\\', '/', $p); $root = str_replace('\\', '/', dirname(__DIR__)) . '/';
    return strpos($p, $root) === 0 ? substr($p, strlen($root)) : $p;
}

/* ---------------------------------------------------------------- masking secrets ---------------------------------------------------------------- */
function app_log_secrets(): array {
    static $s = null, $n = -1;
    if ($s !== null && $n === count($_ENV)) return $s;
    $n = count($_ENV); $s = [];
    foreach ($_ENV as $k => $v) if (is_string($v) && strlen($v) >= 8 && preg_match('/(KEY|SECRET|PASSWORD|PASS|TOKEN)/i', (string) $k)) $s[] = $v;
    return $s = array_values(array_unique($s));
}
function app_redact(string $s): string {
    foreach (app_log_secrets() as $secret) $s = str_replace($secret, '***', $s);
    $s = preg_replace('/(Bearer\s+)[A-Za-z0-9._~+\/=-]{8,}/i', '$1***', $s) ?? $s;
    $s = preg_replace('/((?:token|api[_-]?key|apikey|password|passwd|secret|authorization|credential|otp)["\']?\s*[:=]\s*["\']?)([^"\'&\s,}<]+)/i', '$1***', $s) ?? $s;
    return $s;
}
function app_log_clean($v, int $depth = 0) {
    static $sensitive = ['password', 'passwd', 'token', 'api_key', 'apikey', 'authorization', 'credential', 'credentials', 'secret', 'otp', 'sms_code', 'items_enc'];
    if ($depth > 5) return '…';
    if (is_array($v)) {
        $out = [];
        foreach ($v as $k => $x) $out[$k] = (is_string($k) && in_array(strtolower($k), $sensitive, true)) ? '***' : app_log_clean($x, $depth + 1);
        return $out;
    }
    if ($v instanceof Throwable) return get_class($v) . ': ' . app_redact($v->getMessage());
    if (is_string($v)) {
        $v = app_redact($v);
        return strlen($v) > 2000 ? substr($v, 0, 2000) . '…[+' . (strlen($v) - 2000) . ' chars]' : $v;
    }
    return is_scalar($v) || $v === null ? $v : '[' . gettype($v) . ']';
}

/* ---------------------------------------------------------------- writing ---------------------------------------------------------------- */
function app_log_caller(): string {
    foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 10) as $f) {
        if (isset($f['file']) && $f['file'] !== __FILE__) return app_log_short_path($f['file']) . ':' . ($f['line'] ?? 0);
    }
    return '?';
}
function app_is_api_request(): bool {
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    return strpos($uri, '/server/api/') !== false || stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false
        || stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
}
function app_log_request(int $levelNo): array {
    if (PHP_SAPI === 'cli') return ['cli' => true, 'script' => app_log_short_path($_SERVER['SCRIPT_FILENAME'] ?? '')];
    $r = ['method' => $_SERVER['REQUEST_METHOD'] ?? '', 'uri' => app_redact((string) ($_SERVER['REQUEST_URI'] ?? '')),
          'user' => $_SESSION['user_id'] ?? null, 'admin' => $_SESSION['admin_'] ?? null, 'ip' => $_SERVER['REMOTE_ADDR'] ?? null];
    if ($levelNo >= 400 && ($r['method'] === 'POST')) {   // what the browser sent, only when something went wrong
        $in = @file_get_contents('php://input');
        if (is_string($in) && $in !== '') $r['body'] = substr(app_redact($in), 0, 500);
        elseif (!empty($_POST)) $r['post_keys'] = array_keys($_POST);
    }
    return $r;
}
function app_log_cleanup(string $dir): void {
    $marker = $dir . '/.cleanup';
    if (is_file($marker) && time() - filemtime($marker) < 86400) return;
    @touch($marker);
    $days = max(1, (int) ($_ENV['LOG_KEEP_DAYS'] ?? 30));
    foreach (glob($dir . '/app-*.log') ?: [] as $f) if (filemtime($f) < time() - $days * 86400) @unlink($f);
}

/**
 * Write one log entry. Returns the request reference id.
 * @param string $channel  where it came from: sujan, smsman, accounts, numbers, currency, boosting, php ...
 * @param array  $ctx      anything useful: http status, url, raw body, ids ... (secrets are masked). A '_src' key overrides the file:line.
 */
function app_log(string $level, string $channel, string $message, array $ctx = [], ?Throwable $e = null): string {
    $ref = app_request_id();
    try {
        $levelNo = APP_LOG_LEVELS[$level] ?? 300;
        $min     = APP_LOG_LEVELS[strtolower((string) ($_ENV['LOG_LEVEL'] ?? 'info'))] ?? 200;
        if ($levelNo < $min) return $ref;

        $src = $ctx['_src'] ?? null; unset($ctx['_src']);
        $entry = [
            'ts' => date('Y-m-d H:i:s'), 'tz' => date('T'), 'ref' => $ref, 'level' => $level, 'channel' => $channel,
            'msg' => app_log_clean($message), 'src' => $src ?? ($e ? app_log_short_path($e->getFile()) . ':' . $e->getLine() : app_log_caller()),
        ];
        if ($ctx) $entry['ctx'] = app_log_clean($ctx);
        if ($e) {
            $trace = [];
            foreach (array_slice($e->getTrace(), 0, 12) as $f) $trace[] = (isset($f['file']) ? app_log_short_path($f['file']) . ':' . ($f['line'] ?? 0) : '[internal]') . ' ' . (isset($f['class']) ? $f['class'] . ($f['type'] ?? '::') : '') . ($f['function'] ?? '') . '()';
            $entry['ex'] = ['class' => get_class($e), 'code' => $e->getCode(), 'message' => app_log_clean($e->getMessage()), 'file' => app_log_short_path($e->getFile()), 'line' => $e->getLine(), 'trace' => $trace];
            if ($e->getPrevious()) $entry['ex']['previous'] = get_class($e->getPrevious()) . ': ' . app_log_clean($e->getPrevious()->getMessage());
        }
        $entry['req'] = app_log_request($levelNo);
        $entry['php'] = PHP_VERSION; $entry['mem'] = round(memory_get_peak_usage(true) / 1048576, 1) . 'MB';

        $dir  = app_log_dir();
        $file = $dir . '/app-' . date('Y-m-d') . '.log';
        if ($levelNo < 400 && is_file($file) && filesize($file) > 100 * 1048576) return $ref;   // runaway file: keep room for real errors only
        $line = json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        if ($line === false || @file_put_contents($file, $line . "\n", FILE_APPEND | LOCK_EX) === false) { error_log('[app_log fallback] ' . $level . ' ' . $channel . ': ' . $message); return $ref; }
        app_log_cleanup($dir);
    } catch (Throwable $ignored) { /* logging must never break the page */ }
    return $ref;
}
function app_log_exception(Throwable $e, string $channel, array $ctx = [], string $level = 'error'): string {
    return app_log($level, $channel, get_class($e) . ': ' . $e->getMessage(), $ctx, $e);
}

/* ---------------------------------------------------------------- catch everything PHP itself reports ---------------------------------------------------------------- */
function app_logger_install(): void {
    static $done = false;
    if ($done) return; $done = true;

    set_error_handler(function (int $no, string $str, string $file, int $line) {
        if (!(error_reporting() & $no)) return false;
        $level = in_array($no, [E_WARNING, E_USER_WARNING, E_CORE_WARNING, E_COMPILE_WARNING], true) ? 'warning'
               : (in_array($no, [E_USER_ERROR, E_RECOVERABLE_ERROR], true) ? 'error' : 'debug');   // notices and deprecations: debug only
        app_log($level, 'php', 'PHP ' . ($level === 'debug' ? 'notice/deprecation' : $level) . ': ' . $str, ['_src' => app_log_short_path($file) . ':' . $line, 'php_error_no' => $no]);
        return false;   // let PHP carry on with its normal handling (display in development)
    });

    set_exception_handler(function (Throwable $e) {
        $ref = app_log('critical', 'php', 'Uncaught ' . get_class($e) . ': ' . $e->getMessage(), [], $e);
        if (!headers_sent()) http_response_code(500);
        $dev = !in_array(strtolower((string) ini_get('display_errors')), ['', '0', 'off', 'false', 'stderr'], true);
        $where = app_log_short_path($e->getFile()) . ':' . $e->getLine();
        if (PHP_SAPI === 'cli') { @file_put_contents('php://stderr', '[' . $ref . '] Uncaught ' . get_class($e) . ': ' . $e->getMessage() . " at $where\n"); exit(255); }
        if (app_is_api_request()) {
            if (!headers_sent()) header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Something went wrong. Please try again.', 'ref' => $ref] + ($dev ? ['debug' => get_class($e) . ': ' . $e->getMessage() . ' at ' . $where] : []));
        } else {
            echo $dev ? '<pre style="white-space:pre-wrap">Uncaught ' . htmlspecialchars(get_class($e) . ': ' . $e->getMessage()) . "\n at " . htmlspecialchars($where) . "\n ref " . $ref . '</pre>'
                      : '<p style="font-family:sans-serif;padding:2rem">Something went wrong. Please try again. (ref ' . htmlspecialchars($ref) . ')</p>';
        }
    });

    register_shutdown_function(function () {
        $err = error_get_last();
        if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
            app_log('critical', 'php', 'Fatal error: ' . $err['message'], ['_src' => app_log_short_path($err['file']) . ':' . $err['line']]);
        }
    });
}
app_logger_install();
