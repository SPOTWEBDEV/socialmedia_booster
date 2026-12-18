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
