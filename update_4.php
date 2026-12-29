<?php
// Run from the project folder:  php update_4.php
// All or nothing: if any change cannot be placed, no file is touched.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$root = __DIR__;
$files = []; $crlf = []; $changed = []; $errors = []; $remove = [];

function get(string $f): ?string {
    global $root, $files, $crlf, $errors;
    if (array_key_exists($f, $files)) return $files[$f];
    if (!is_file("$root/$f")) { $errors[] = "Missing file: $f"; return $files[$f] = null; }
    $s = file_get_contents("$root/$f");
    $crlf[$f] = strpos($s, "\r\n") !== false;
    return $files[$f] = str_replace("\r\n", "\n", $s);
}
function put(string $f, string $s): void { global $files, $changed; $files[$f] = $s; $changed[$f] = true; }
// Matches code regardless of differences in spacing.
function rx(string $code): string {
    return implode('\s+', array_map(fn($p) => preg_quote($p, '~'), preg_split('/\s+/', trim($code))));
}
/** $mode: after | before | replace. $done = text that shows the change is already there. $to = end of a block to replace. */
function edit(string $f, string $done, string $mode, string $anchor, string $new, ?string $to = null): void {
    global $errors;
    $s = get($f);
    if ($s === null || preg_match('~' . rx($done) . '~', $s)) return;
    $re = '~' . rx($anchor) . ($to !== null ? '.*?' . rx($to) : '') . '~s';
    if (!preg_match($re, $s, $m, PREG_OFFSET_CAPTURE)) { $errors[] = "$f: could not find: " . trim($anchor); return; }
    [$hit, $at] = $m[0];
    $out = $mode === 'after' ? "$hit\n$new" : ($mode === 'before' ? "$new\n$hit" : $new);
    put($f, substr_replace($s, $out, $at, strlen($hit)));
}

/* ---------- balance change log ---------- */
$f = 'server/api/update_user_account.php';
$old = <<<'PHP'
// Keep a record of every manual balance change.
    mysqli_query($connection, "CREATE TABLE IF NOT EXISTS balance_log (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, admin_id INT NOT NULL, old_balance VARCHAR(64), new_balance VARCHAR(64), created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY (user_id))");
    $q = mysqli_prepare($connection, "SELECT balance FROM users WHERE id = ?");
    mysqli_stmt_bind_param($q, "i", $userId);
    mysqli_stmt_execute($q);
    $before = mysqli_fetch_row(mysqli_stmt_get_result($q))[0] ?? null;

PHP;
edit($f, "CREATE TABLE IF NOT EXISTS balance_log", 'before', '$stmt = mysqli_prepare($connection, "UPDATE users SET balance = ? WHERE id = ?");', "    $old");
$ins = <<<'PHP'
$adminId = (int) $_SESSION['admin_'];
        $new = (string) $balance;
        $log = mysqli_prepare($connection, "INSERT INTO balance_log (user_id, admin_id, old_balance, new_balance) VALUES (?, ?, ?, ?)");
        mysqli_stmt_bind_param($log, "iiss", $userId, $adminId, $before, $new);
        mysqli_stmt_execute($log);
        echo json_encode(['success' => true, 'balance' => $balance]);
PHP;
edit($f, "INSERT INTO balance_log", 'replace', "echo json_encode(['success' => true, 'balance' => \$balance]);", $ins);

$read = <<<'PHP'
$log = [];
try {
    $q = mysqli_prepare($connection, "SELECT old_balance, new_balance, admin_id, created_at FROM balance_log WHERE user_id = ? ORDER BY id DESC LIMIT 20");
    mysqli_stmt_bind_param($q, "i", $userId);
    mysqli_stmt_execute($q);
    $log = mysqli_fetch_all(mysqli_stmt_get_result($q), MYSQLI_ASSOC);
} catch (Throwable $e) { /* no manual change recorded yet, so the table does not exist */ }

echo json_encode(['success' => true, 'data' => $rows, 'log' => $log]);
PHP;
edit('server/api/user_deposits.php', "'log' => \$log", 'replace', "echo json_encode(['success' => true, 'data' => \$rows]);", $read);

$f = 'admin/user/index.php';
$html = <<<'HTML'
<div class="border-t border-line pt-5">
          <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 mb-3">Manual balance changes</p>
          <div id="balanceLog" class="space-y-2 text-sm text-slate-400">Loading…</div>
        </div>

HTML;
edit($f, 'id="balanceLog"', 'before', '<!-- Deposit history -->', "        $html        ");
$js = <<<'JS'
function showBalanceLog(rows) {
  document.getElementById("balanceLog").innerHTML = (rows || []).length ? rows.map(r => `<div class="bg-surface border border-line rounded-lg px-3 py-2">
    <p class="font-mono text-slate-200">${fmtMoney(r.old_balance)} &rarr; ${fmtMoney(r.new_balance)}</p>
    <p class="text-xs text-slate-500">${escapeHtml(r.created_at)} · admin #${escapeHtml(r.admin_id)}</p></div>`).join('') : 'None recorded.';
}

JS;
edit($f, "function showBalanceLog", 'before', "function loadDeposits(userId) {", $js);
edit($f, "showBalanceLog(data.log);", 'before', "if (!data.success || !data.data || data.data.length === 0) {", "      showBalanceLog(data.log);");
edit($f, "US dollars, not naira", 'replace', ">Set balance</label>", ">Set balance (US dollars, not naira)</label>");

/* ---------- user dashboard ---------- */
$f = 'user/dashboard/index.php';
$card = 'class="bg-u-card border border-u-line rounded-2xl px-5 py-5 flex items-center gap-3 shadow-sm"';
edit($f, "col-span-2 lg:col-span-1", 'replace', "<div $card> <div class=\"w-11 h-11 rounded-full bg-emerald-50",
    "<div class=\"col-span-2 lg:col-span-1 bg-u-card border border-u-line rounded-2xl px-5 py-5 flex items-center gap-3 shadow-sm\">\n        <div class=\"w-11 h-11 rounded-full bg-emerald-50");
edit($f, "select.length = 1;", 'after', 'const select = document.getElementById("categoryFilter");', "  select.length = 1;   // keep only \"All statuses\", so options are not repeated");
$esc = "function esc(s) {\n  return String(s ?? '').replace(/[&<>\"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '\"': '&quot;', \"'\": '&#39;' }[c]));\n}\n";
edit($f, "function esc(", 'before', "function loadOrders() {", $esc);
edit($f, '${esc(order.social_url)}', 'replace', '${order.social_url}', '${esc(order.social_url)}');

/* ---------- logo on phones ---------- */
edit('components/client/_user_layout_head.php', 'class="lg:hidden h-10 w-auto"', 'after', '<i class="bi bi-list text-lg"></i> </button>',
    '          <img src="<?php echo $domain ?>assets/images/logo.png" alt="Boost Yard" class="lg:hidden h-10 w-auto">');

if ($errors) { echo "NOTHING WAS CHANGED. Problems:\n - " . implode("\n - ", $errors) . "\n"; exit(1); }
if (!$changed) exit("Everything is already applied.\n");
$backup = dirname($root) . '/' . basename($root) . '_backup_' . date('Ymd_His') . '_4';
foreach (array_keys($changed) as $f) {
    if (!is_dir(dirname("$backup/$f"))) mkdir(dirname("$backup/$f"), 0775, true);
    if (!copy("$root/$f", "$backup/$f")) exit("Backup failed for $f.\n");
}
foreach (array_keys($changed) as $f) {
    file_put_contents("$root/$f", !empty($crlf[$f]) ? str_replace("\n", "\r\n", $files[$f]) : $files[$f]);
    echo "Updated: $f\n";
}
echo "Backup: $backup\n";
