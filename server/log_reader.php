<?php
// Reads the JSON-lines logs written by logger.php. Newest entries first, read from the END of the file in chunks,
// so opening the viewer stays fast even when a day's log is large.
require_once __DIR__ . '/logger.php';

const LOG_SCAN_LIMIT_BYTES = 26214400;   // never scan more than 25 MB per request

function log_file_valid(string $name): bool { return (bool) preg_match('/^app-\d{4}-\d{2}-\d{2}\.log$/', $name); }

/** @return array<int,array{file:string,date:string,size:int,modified:string}> newest first */
function log_list_files(): array {
    $out = [];
    foreach (glob(app_log_dir() . '/app-*.log') ?: [] as $f) {
        $n = basename($f);
        if (log_file_valid($n)) $out[] = ['file' => $n, 'date' => substr($n, 4, 10), 'size' => (int) filesize($f), 'modified' => date('Y-m-d H:i:s', (int) filemtime($f))];
    }
    usort($out, fn($a, $b) => strcmp($b['file'], $a['file']));
    return $out;
}

/** Yields raw lines, last line first. $info['truncated'] becomes true if the scan cap stopped it early. */
function log_lines_reverse(string $path, array &$info): Generator {
    $info['truncated'] = false;
    $fh = @fopen($path, 'rb');
    if (!$fh) return;
    fseek($fh, 0, SEEK_END);
    $pos = ftell($fh); $buf = ''; $scanned = 0; $chunk = 65536;
    while ($pos > 0) {
        if ($scanned >= LOG_SCAN_LIMIT_BYTES) { $info['truncated'] = true; fclose($fh); return; }
        $read = min($chunk, $pos); $pos -= $read;
        fseek($fh, $pos);
        $buf = fread($fh, $read) . $buf; $scanned += $read;
        $lines = explode("\n", $buf);
        $buf = array_shift($lines);                       // the first piece may be a line cut in half: keep it for the next round
        for ($i = count($lines) - 1; $i >= 0; $i--) if ($lines[$i] !== '') yield $lines[$i];
    }
    if ($buf !== '') yield $buf;                           // the very first line of the file
    fclose($fh);
}

/**
 * @param array{level?:string,channel?:string,q?:string} $f   level = minimum level to show
 * @return array{entries:array,has_more:bool,next_offset:int,truncated:bool}
 */
function log_read(string $file, array $f, int $offset, int $limit): array {
    $path = app_log_dir() . '/' . $file;
    $min  = APP_LOG_LEVELS[strtolower((string) ($f['level'] ?? ''))] ?? 0;
    $ch   = (string) ($f['channel'] ?? '');
    $q    = trim((string) ($f['q'] ?? ''));
    $skipped = 0; $rows = []; $info = [];
    foreach (log_lines_reverse($path, $info) as $line) {
        if ($q !== '' && stripos($line, $q) === false) continue;           // cheap text test before decoding JSON
        $e = json_decode($line, true);
        if (!is_array($e)) continue;
        if ($ch !== '' && ($e['channel'] ?? '') !== $ch) continue;
        if ($min && (APP_LOG_LEVELS[$e['level'] ?? 'info'] ?? 200) < $min) continue;
        if ($skipped < $offset) { $skipped++; continue; }
        $rows[] = $e;
        if (count($rows) > $limit) break;
    }
    $more = count($rows) > $limit;
    if ($more) array_pop($rows);
    return ['entries' => $rows, 'has_more' => $more, 'next_offset' => $offset + $limit, 'truncated' => !empty($info['truncated']) && !$more];
}

/** Counts per level and the channels present, for the filter chips. Skipped for very large files. */
function log_summary(string $file): array {
    $path = app_log_dir() . '/' . $file;
    $out = ['counts' => ['critical' => 0, 'error' => 0, 'warning' => 0, 'info' => 0, 'debug' => 0], 'channels' => []];
    if (!is_file($path) || filesize($path) > LOG_SCAN_LIMIT_BYTES) return $out;
    $c = (string) file_get_contents($path);
    foreach ($out['counts'] as $lvl => $_) $out['counts'][$lvl] = substr_count($c, '"level":"' . $lvl . '"');
    if (preg_match_all('/"channel":"([A-Za-z0-9_.-]{1,30})"/', $c, $m)) { $out['channels'] = array_values(array_unique($m[1])); sort($out['channels']); }
    return $out;
}

/* ======================================================================================================================
 * PHP's own error_log files.
 * On cPanel hosting PHP writes an `error_log` file into every folder where a script reported an error. Those hold warnings
 * that happened before (or outside) the app logger, so the viewer reads them too and shows everything in one place.
 * ==================================================================================================================== */

/** @return array<int,array{id:string,path:string,label:string,size:int,modified:string}> newest first */
function log_php_files(): array {
    static $cache = null;
    if ($cache !== null) return $cache;
    $root = realpath(dirname(__DIR__)) ?: dirname(__DIR__);
    $skip = ['vendor', 'node_modules', '.git', 'storage', 'mailer', 'cgi-bin'];
    $names = ['error_log', 'php_error_log', 'php_errors.log', 'error.log'];
    $found = [];
    $walk = function (string $dir, int $depth) use (&$walk, &$found, $skip, $names) {
        if ($depth > 6 || count($found) >= 60) return;
        $items = @scandir($dir);
        if (!$items) return;
        foreach ($items as $it) {
            if ($it === '.' || $it === '..') continue;
            $p = $dir . '/' . $it;
            if (is_dir($p) && !is_link($p)) { if (!in_array($it, $skip, true)) $walk($p, $depth + 1); }
            elseif (in_array($it, $names, true) && is_file($p) && filesize($p) > 0) $found[] = $p;
        }
    };
    $walk($root, 0);
    $ini = (string) ini_get('error_log');
    if ($ini !== '' && is_file($ini) && filesize($ini) > 0) $found[] = $ini;
    $list = [];
    foreach (array_unique($found) as $p) {
        $rp = realpath($p) ?: $p;
        $list[$rp] = ['id' => substr(sha1($rp), 0, 12), 'path' => $rp, 'label' => strpos($rp, $root . '/') === 0 ? substr($rp, strlen($root) + 1) : $rp,
                      'size' => (int) filesize($rp), 'modified' => date('Y-m-d H:i:s', (int) filemtime($rp))];
    }
    $list = array_values($list);
    usort($list, fn($a, $b) => strcmp($b['modified'], $a['modified']));
    return $cache = $list;
}
/** Look a file up by id from a FRESH discovery, so callers can never make the viewer open an arbitrary path. */
function log_php_find(string $id): ?array { foreach (log_php_files() as $f) if ($f['id'] === $id) return $f; return null; }

function log_php_short(string $path): string {
    $root = str_replace('\\', '/', realpath(dirname(__DIR__)) ?: dirname(__DIR__)) . '/';
    $p = str_replace('\\', '/', $path);
    if (strpos($p, $root) === 0) return substr($p, strlen($root));
    return preg_replace('#^/home/[^/]+/[^/]+/#', '', $p);   // shared-hosting style: /home/account/site/...
}
/** One header line of PHP's log format: "[11-Dec-2025 19:30:22 UTC] PHP Warning:  message in /path/file.php on line 55". */
function log_php_parse_header(string $line, array $stack): ?array {
    if (!preg_match('/^\[([^\]]+)\]\s+(.*)$/s', $line, $m)) return null;
    $msg = trim(preg_replace('/\s{2,}/', ' ', $m[2]));
    if (preg_match('/^PHP (Fatal error|Parse error|Core error|Compile error)|^(PHP )?Uncaught/i', $msg)) $level = 'critical';
    elseif (preg_match('/^PHP (Warning|Recoverable)/i', $msg))                                         $level = 'warning';
    elseif (preg_match('/^PHP (Notice|Deprecated|Strict)/i', $msg))                                    $level = 'debug';
    else                                                                                               $level = 'error';
    $src = '';
    if (preg_match('/ in (\S+) on line (\d+)/', $msg, $s)) $src = log_php_short($s[1]) . ':' . $s[2];
    try { $d = new DateTime($m[1]); $ts = $d->format('Y-m-d H:i:s'); $tz = $d->format('T'); } catch (Throwable $e) { $ts = $m[1]; $tz = ''; }
    return ['ts' => $ts, 'tz' => $tz, 'ref' => '', 'level' => $level, 'channel' => 'php-errorlog', 'msg' => preg_replace('/^PHP /', '', $msg),
            'src' => $src !== '' ? $src : '?', 'ctx' => $stack ? ['stack_trace' => implode("\n", $stack)] : []];
}
/** Parsed entries, newest first. Lines that do not start with a timestamp (stack traces) belong to the entry above them. */
function log_php_entries_reverse(string $path, array &$info): Generator {
    $cont = [];
    foreach (log_lines_reverse($path, $info) as $line) {
        if (preg_match('/^\[[^\]]+\]\s/', $line)) {
            $e = log_php_parse_header($line, array_reverse($cont)); $cont = [];
            if ($e) yield $e;
        } else $cont[] = $line;
    }
}
/** Like log_read() but for a PHP error_log file. $group = collapse repeats of the same message and place into one row with a count. */
function log_php_read(string $path, array $f, int $offset, int $limit, bool $group): array {
    $min = APP_LOG_LEVELS[strtolower((string) ($f['level'] ?? ''))] ?? 0;
    $q   = strtolower(trim((string) ($f['q'] ?? '')));
    $info = []; $rows = []; $groups = []; $skipped = 0; $seen = 0;
    foreach (log_php_entries_reverse($path, $info) as $e) {
        if ($min && (APP_LOG_LEVELS[$e['level']] ?? 200) < $min) continue;
        if ($q !== '' && strpos(strtolower($e['msg'] . ' ' . $e['src']), $q) === false) continue;
        if ($group) {
            $k = $e['msg'] . '|' . $e['src'];
            if (!isset($groups[$k])) { $e['count'] = 1; $e['first_ts'] = $e['ts']; $groups[$k] = $e; }
            else { $groups[$k]['count']++; $groups[$k]['first_ts'] = $e['ts']; }          // scanning newest to oldest, so this keeps moving back in time
            if (++$seen >= 20000) { $info['truncated'] = true; break; }
        } else {
            if ($skipped < $offset) { $skipped++; continue; }
            $rows[] = $e;
            if (count($rows) > $limit) break;
        }
    }
    if ($group) { $all = array_values($groups); $rows = array_slice($all, $offset, $limit + 1); }
    $more = count($rows) > $limit;
    if ($more) array_pop($rows);
    return ['entries' => $rows, 'has_more' => $more, 'next_offset' => $offset + $limit, 'truncated' => !empty($info['truncated']) && !$more];
}
function log_php_summary(string $path): array {
    $out = ['counts' => ['critical' => 0, 'error' => 0, 'warning' => 0, 'info' => 0, 'debug' => 0], 'channels' => []];
    if (!is_file($path) || filesize($path) > LOG_SCAN_LIMIT_BYTES) return $out;
    $c = (string) file_get_contents($path);
    $out['counts']['critical'] = preg_match_all('/\]\s+(PHP (Fatal error|Parse error|Core error|Compile error)|(PHP )?Uncaught)/i', $c);
    $out['counts']['warning']  = preg_match_all('/\]\s+PHP (Warning|Recoverable)/i', $c);
    $out['counts']['debug']    = preg_match_all('/\]\s+PHP (Notice|Deprecated|Strict)/i', $c);
    return $out;
}

/** Who PHP runs as, for the "folder not writable" hint. */
function log_php_user(): string {
    if (function_exists('posix_geteuid') && function_exists('posix_getpwuid')) { $u = @posix_getpwuid(posix_geteuid()); if ($u) return $u['name']; }
    return (string) get_current_user();
}
