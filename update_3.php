<?php
// Run from the project folder:  php update_3.php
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

/* ---------- 1. support links ---------- */
$helper = <<<'PHP'
<?php
// Support buttons shown to customers. Saved in app_settings; the defaults are the original links.
function support_links(mysqli $c): array {
    $out = [
        'whatsapp' => ['label' => 'WhatsApp', 'url' => 'https://wa.me/+2349164687839', 'on' => true, 'class' => 'whatsapp', 'tip' => 'Send us a message on WhatsApp'],
        'telegram' => ['label' => 'Telegram', 'url' => 'https://t.me/Boostyard01', 'on' => true, 'class' => 'telegram', 'tip' => 'Join Telegram Community'],
        'facebook' => ['label' => 'Facebook', 'url' => 'https://www.facebook.com/share/1DJZ3Ppiwv/?mibextid=wwXIfr', 'on' => true, 'class' => 'telegram', 'tip' => 'Join Facebook Group'],
    ];
    try {
        $r = $c->query("SELECT k, v FROM app_settings WHERE k LIKE 'support\\_%'");
        while ($r && ($row = $r->fetch_assoc())) {
            if (preg_match('/^support_(whatsapp|telegram|facebook)_(url|on)$/', $row['k'], $m)) $out[$m[1]][$m[2]] = $m[2] === 'on' ? $row['v'] === '1' : (string) $row['v'];
        }
    } catch (Throwable $e) { /* table missing: defaults */ }
    return $out;
}
PHP;
if (!is_file("$root/server/support_links.php")) put('server/support_links.php', $helper . "\n");

$float = <<<'PHP'
<?php require_once __DIR__ . '/../../server/support_links.php'; ?>
 <div class="support-float-container">
   <div class="support-tooltip" id="tooltip-text"></div>
   <?php foreach (support_links($connection) as $key => $s): if (!$s['on'] || $s['url'] === '') continue; ?>
   <a href="<?php echo htmlspecialchars($s['url']); ?>" target="_blank" rel="noopener" class="support-btn <?php echo $s['class']; ?>"
     onmouseover="showTooltip('<?php echo $s['tip']; ?>')" onmouseout="hideTooltip()" aria-label="<?php echo $s['label']; ?>">
     <i class="bi bi-<?php echo $key; ?>"></i>
   </a>
   <?php endforeach; ?>
 </div>
PHP;
edit('components/client/_user_layout_foot.php', "support_links(", 'replace', '<div class="support-float-container">', $float, '<i class="bi bi-facebook"></i> </a> </div>');

$save = <<<'PHP'
if ($action === 'save_support_links') {
    require_once '../currency.php';
    require_once '../support_links.php';
    $save = [];
    foreach (support_links($connection) as $key => $s) {
        $url = trim($_POST[$key . '_url'] ?? '');
        $on  = !empty($_POST[$key . '_on']);
        if (($on && $url === '') || ($url !== '' && (!filter_var($url, FILTER_VALIDATE_URL) || stripos($url, 'https://') !== 0))) {
            echo json_encode(['success' => false, 'error' => $s['label'] . ': enter a full link starting with https://']);
            exit;
        }
        $save["support_{$key}_url"] = $url;
        $save["support_{$key}_on"]  = $on ? '1' : '0';
    }
    fx_set($connection, $save);
    echo json_encode(['success' => true]);
    exit;
}

PHP;
edit('server/api/update_admin_settings.php', "save_support_links", 'before', "echo json_encode(['success' => false, 'error' => 'Unknown action.']);", $save);

$f = 'admin/setting/index.php';
$btn = <<<'HTML'
      <button data-tab="support" class="tab-btn px-4 py-2 rounded-lg text-sm font-medium transition">
        <i class="bi bi-headset mr-1.5"></i> Support links
      </button>
HTML;
edit($f, 'data-tab="support"', 'after', '<i class="bi bi-envelope-check mr-1.5"></i> Auth email </button>', $btn);
$panel = <<<'HTML'
    <div id="tab-support" class="tab-panel hidden">
      <?php require_once '../../server/support_links.php'; ?>
      <form id="supportForm" class="bg-card border border-line rounded-2xl overflow-hidden">
        <div class="px-6 py-5 border-b border-line">
          <h2 class="font-display font-semibold text-white text-sm">Support buttons</h2>
          <p class="text-xs text-slate-500 mt-0.5">The floating buttons customers see. Untick one to hide it.</p>
        </div>
        <div class="px-6 py-5 space-y-5">
          <?php foreach (support_links($connection) as $key => $s): ?>
            <div>
              <label class="flex items-center gap-2 text-sm text-slate-200 mb-2 cursor-pointer">
                <input type="checkbox" name="<?php echo $key; ?>_on" value="1" class="w-4 h-4 accent-blue-500" <?php echo $s['on'] ? 'checked' : ''; ?>>
                <i class="bi bi-<?php echo $key; ?>"></i> Show <?php echo $s['label']; ?>
              </label>
              <input type="url" name="<?php echo $key; ?>_url" value="<?php echo htmlspecialchars($s['url']); ?>" placeholder="https://"
                class="w-full bg-surface border border-line rounded-lg px-3 py-2.5 text-sm text-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500/50">
            </div>
          <?php endforeach; ?>
        </div>
        <div class="px-6 py-4 border-t border-line flex justify-end">
          <button type="submit" class="text-sm font-semibold px-4 py-2.5 rounded-lg bg-gradient-to-r from-blue-500 to-indigo-600 text-white">Save links</button>
        </div>
      </form>
    </div>

HTML;
edit($f, 'id="tab-support"', 'before', '</main>', $panel);
$js = <<<'HTML'
<script>
document.getElementById("supportForm").addEventListener("submit", e => {
  e.preventDefault();
  const fd = new FormData(e.target);
  fd.append("action", "save_support_links");
  fetch(domain + "server/api/update_admin_settings.php", { method: "POST", body: fd })
    .then(r => r.json())
    .then(d => showToast(d.success ? "Support links saved." : (d.error || "Couldn't save."), d.success ? "success" : "error"))
    .catch(() => showToast("Network error.", "error"));
});
</script>
HTML;
edit($f, 'getElementById("supportForm")', 'before', '</body>', $js);

/* ---------- 2. account previews ---------- */
$f = 'server/api/accounts.php';
// Repair the line the last update put in the wrong place, and add it where it belongs.
if (($s = get($f)) !== null) {
    $n = preg_replace("~\\s*'public_id' => \\\$o\\['public_id'\\],(?=\\s*'public_data')~", '', $s);
    if ($n !== $s) put($f, $n);
}
edit($f, "'public_id' => \$o['public_id'], 'product_name'", 'replace', "'id' => (int)\$o['id'], 'product_name' => \$o['product_name'],", "'id' => (int)\$o['id'], 'public_id' => \$o['public_id'], 'product_name' => \$o['product_name'],");
$stock = <<<'PHP'
$opts = []; $available = flat_int($prod['available_stock'] ?? $prod['stock'] ?? 0); $note = '';
        $cache = sys_get_temp_dir() . '/by_stock_' . $pid . '.json';
        $s = null;
        try { $s = $sujan->stock($pid); @file_put_contents($cache, json_encode($s), LOCK_EX); }
        catch (SujanException $e) {   // supplier slow or down: use a recent copy if there is one
            if (is_file($cache) && time() - filemtime($cache) < 600) $s = json_decode((string) file_get_contents($cache), true);
            if (!$s) $note = 'Account previews are unavailable right now. Try again, or buy by quantity.';
        }
        if ($s) {
            $available = flat_int($s['data']['available_stock'] ?? $available);
            foreach (($s['data']['options'] ?? []) as $o) {
                if (!isset($o['id'])) continue;
                $opts[] = ['id' => (int) $o['id'], 'public_data' => flat_text($o['public_data'] ?? ''), 'preview' => is_array($o['preview'] ?? null) ? $o['preview'] : []];
            }
        }
        json_out(['success' => true, 'available' => $available, 'unit_usd' => $unit, 'options' => $opts, 'note' => $note,
                  'description' => trim(strip_tags(flat_text($prod['description'] ?? '')))]);
PHP;
edit($f, "by_stock_", 'replace', "\$opts = []; \$available = flat_int(", $stock, "'options' => \$opts, 'note' => \$note]);");

$f = 'user/accounts/index.php';
edit($f, 'id="mDesc"', 'before', '<div class="flex gap-2 mb-4"> <button id="tabPick"', "      <p id=\"mDesc\" class=\"hidden text-sm text-u-muted mb-4 whitespace-pre-line\"></p>");
edit($f, "desc.textContent = r.description", 'after', "unit = r.unit_usd;", "    const desc = document.getElementById('mDesc'); desc.textContent = r.description || ''; desc.classList.toggle('hidden', !r.description);");
edit($f, "retryStock", 'after', "Use “Any, by quantity”.</p>`;", "    if (!r.options.length && r.note) { const b = document.createElement('button'); b.id = 'retryStock'; b.className = 'text-sm font-semibold text-blue-600'; b.textContent = 'Try previews again'; b.onclick = () => openModal(p); pane.appendChild(b); }");
$row = <<<'JS'
row.innerHTML = `<input type="checkbox" class="mt-1"><div class="min-w-0 flex-1 text-sm">${detailRows(o)}</div>`;
JS;
edit($f, "detailRows(o)}", 'replace', 'row.innerHTML = `<input type="checkbox" class="mt-1">', $row, '${esc(pv.profile_url || o.public_data)}</p></div>`;');
$fn = <<<'JS'
// Every detail the supplier provides for one account, one per line.
function detailRows(o) {
  let pairs = String(o.public_data || '').split('|').map(t => t.trim()).filter(Boolean).map(t => {
    const i = t.indexOf(':');
    return i > 0 && !/^https?:/i.test(t) ? [t.slice(0, i), t.slice(i + 1).trim()] : ['', t];
  });
  if (!pairs.length) pairs = Object.entries(o.preview || {}).map(([k, v]) => [k.replace(/_/g, ' '), String(v)]);
  return pairs.map(([k, v]) => `<p class="break-all text-u-text">${k ? `<span class="text-xs text-u-muted capitalize">${esc(k)}: </span>` : ''}${/^https?:\/\/\S+$/i.test(v)
    ? `<a href="${esc(v).replace(/"/g, '&quot;')}" target="_blank" rel="noopener noreferrer" class="text-blue-600 hover:underline">${esc(v)}</a>` : esc(v)}</p>`).join('');
}
JS;
edit($f, "function detailRows", 'before', "async function openModal(p) {", $fn);

if ($errors) { echo "NOTHING WAS CHANGED. Problems:\n - " . implode("\n - ", $errors) . "\n"; exit(1); }
if (!$changed) exit("Everything is already applied.\n");
$backup = dirname($root) . '/' . basename($root) . '_backup_' . date('Ymd_His') . '_3';
foreach (array_keys($changed) as $f) {
    if (!is_file("$root/$f")) continue;
    if (!is_dir(dirname("$backup/$f"))) mkdir(dirname("$backup/$f"), 0775, true);
    if (!copy("$root/$f", "$backup/$f")) exit("Backup failed for $f.\n");
}
foreach (array_keys($changed) as $f) {
    file_put_contents("$root/$f", !empty($crlf[$f]) ? str_replace("\n", "\r\n", $files[$f]) : $files[$f]);
    echo "Updated: $f\n";
}
echo "Backup: $backup\n";
