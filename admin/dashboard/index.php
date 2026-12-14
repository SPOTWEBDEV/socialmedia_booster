<?php
include_once '../../server/connection.php';
include_once '../../server/model.php';
include_once '../../server/auth/admin.php';   // OTP gate: runs BEFORE any API call or query
include_once '../../server/controller/boosting.php';
include_once '../../server/auth/admin/otp.php';

// Provider balances (cached 60s with short timeouts: a slow/failed API must not break the dashboard)
include_once '../../server/provider_balances.php';
include_once '../../server/currency.php';
$providerBalances = [];
try { $providerBalances = provider_balances(new Api($api_key)); }
catch (Throwable $e) { error_log('Provider balances error: ' . $e->getMessage()); }

// COUNT(*) instead of fetching every row
function count_rows(mysqli $db, string $sql): int
{
    $r = mysqli_query($db, $sql);
    return $r ? (int) mysqli_fetch_row($r)[0] : 0;
}

$totalUsers      = count_rows($connection, "SELECT COUNT(*) FROM users");
$totalOrders     = count_rows($connection, "SELECT COUNT(*) FROM user_orders");
$totalSupport    = count_rows($connection, "SELECT COUNT(*) FROM support_messages");
$pendingDeposit  = count_rows($connection, "SELECT COUNT(*) FROM deposits WHERE status='pending'");
$approvedDeposit = count_rows($connection, "SELECT COUNT(*) FROM deposits WHERE status='approved'");
$declinedDeposit = count_rows($connection, "SELECT COUNT(*) FROM deposits WHERE status='declined'");

// Accounts + virtual numbers (guarded: dashboard must still load before the migration is run)
$mkt = ['acc_orders' => 0, 'acc_revenue' => 0.0, 'acc_review' => 0, 'num_active' => 0, 'num_revenue' => 0.0];
try {
    $mkt['acc_orders']  = count_rows($connection, "SELECT COUNT(*) FROM account_orders WHERE status='completed'");
    $mkt['acc_review']  = count_rows($connection, "SELECT COUNT(*) FROM account_orders WHERE status IN ('review','pending')");
    $mkt['acc_revenue'] = (float) mysqli_fetch_row(mysqli_query($connection, "SELECT COALESCE(SUM(price_usd),0) FROM account_orders WHERE status='completed'"))[0];
    $mkt['num_active']  = count_rows($connection, "SELECT COUNT(*) FROM virtual_numbers WHERE status='waiting'");
    $mkt['num_revenue'] = (float) mysqli_fetch_row(mysqli_query($connection, "SELECT COALESCE(SUM(price_usd),0) FROM virtual_numbers WHERE status='received'"))[0];
} catch (Throwable $e) { error_log('admin marketplace stats: ' . $e->getMessage()); }

$getAmount = mysqli_query($connection, "SELECT SUM(amount) AS total FROM deposits WHERE status='approved'");
$totalDepositAmount = $getAmount ? (mysqli_fetch_assoc($getAmount)['total'] ?? 0) : 0;

// Current settings (for the logged-in admin)
$adminId = (int) $_SESSION['admin_'];
$stmt = $connection->prepare("SELECT sitePrice, usd_to_naria_rate FROM admin WHERE id = ? LIMIT 1");
$stmt->bind_param('i', $adminId);
$stmt->execute();
$data = $stmt->get_result()->fetch_assoc();
$stmt->close();
$price             = $data['sitePrice'] ?? 0;
$usd_to_naria_rate = $data['usd_to_naria_rate'] ?? 0;

// Update price
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_price'])) {
    if (!csrf_check($_POST['csrf'] ?? null)) {
        $flashError = 'Your session expired. Refresh the page and try again.';
    } else {
        $new_price = trim((string) ($_POST['price'] ?? ''));
        $new_rate  = trim((string) ($_POST['usd_to_naria_rate'] ?? ''));

        if (!is_numeric($new_price) || !is_numeric($new_rate) || (float) $new_price < 0 || (float) $new_rate <= 0) {
            $flashError = 'Enter a valid price and a USD to Naira rate greater than 0.';
        } else {
            $stmt = $connection->prepare("UPDATE admin SET sitePrice = ?, usd_to_naria_rate = ? WHERE id = ?");
            $p = (string) $new_price;
            $r = (string) $new_rate;
            $stmt->bind_param("ssi", $p, $r, $adminId);

            if ($stmt->execute()) {
                // Editing the rate by hand pauses the daily auto-update (turn it back on in the Exchange rate panel).
                try { if (abs((float) $new_rate - (float) $usd_to_naria_rate) > 0.004) fx_set($connection, ['fx_mode' => 'manual']); }
                catch (Throwable $e) { error_log('fx manual flag: ' . $e->getMessage()); }
                header('Location: ?updated=1');   // PRG: refreshing won't resubmit the form
                exit;
            }
            error_log('Settings update failed: ' . $stmt->error);
            $flashError = 'Could not update site settings.';
        }
    }
}

$pageTitle    = 'Dashboard';
$pageSubtitle = 'overview · site settings';
$activeNav    = 'Dashboard';
include '../../components/admin/_layout_head.php';
?>

  <main class="flex-1 w-full px-6 py-6">

    <p class="text-sm text-slate-400 mb-6">A snapshot of your platform right now.</p>

    <!-- ===================== PROVIDER BALANCES ===================== -->
    <div class="mb-8">
      <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 mb-3">Provider balances</p>
      <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <?php foreach ($providerBalances as $pb): ?>
          <div class="bg-card border border-line rounded-2xl p-5 flex items-center gap-4">
            <div class="w-11 h-11 rounded-xl bg-<?php echo $pb['color']; ?>-500/15 flex items-center justify-center shrink-0">
              <i class="bi <?php echo $pb['icon']; ?> text-lg text-<?php echo $pb['color']; ?>-400"></i>
            </div>
            <div class="min-w-0">
              <p class="text-xs text-slate-500 mb-1 truncate"><?php echo htmlspecialchars($pb['label']); ?></p>
              <p class="font-display text-xl font-semibold <?php echo $pb['ok'] ? 'text-white' : 'text-slate-500'; ?>"><?php echo htmlspecialchars($pb['value']); ?></p>
              <?php if (!$pb['ok']): ?><p class="text-[11px] text-amber-400/80 mt-0.5">Unavailable · check API keys</p>
              <?php else: ?><p class="text-[11px] text-slate-600 mt-0.5"><?php echo htmlspecialchars($pb['hint']); ?></p><?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- ===================== OVERVIEW ===================== -->
    <div class="mb-8">
      <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 mb-3">Overview</p>
      <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">

        <div class="bg-card border border-line rounded-2xl p-5 flex items-center gap-4">
          <div class="w-11 h-11 rounded-xl bg-blue-500/15 flex items-center justify-center shrink-0">
            <i class="bi bi-people text-lg text-blue-400"></i>
          </div>
          <div class="min-w-0">
            <p class="text-xs text-slate-500 mb-1 truncate">Total users</p>
            <p class="font-display text-xl font-semibold text-white"><?php echo (int) $totalUsers; ?></p>
          </div>
        </div>

        <div class="bg-card border border-line rounded-2xl p-5 flex items-center gap-4">
          <div class="w-11 h-11 rounded-xl bg-emerald-500/15 flex items-center justify-center shrink-0">
            <i class="bi bi-bag-check text-lg text-emerald-400"></i>
          </div>
          <div class="min-w-0">
            <p class="text-xs text-slate-500 mb-1 truncate">Total orders</p>
            <p class="font-display text-xl font-semibold text-white"><?php echo (int) $totalOrders; ?></p>
          </div>
        </div>

        <div class="bg-card border border-line rounded-2xl p-5 flex items-center gap-4">
          <div class="w-11 h-11 rounded-xl bg-sky-500/15 flex items-center justify-center shrink-0">
            <i class="bi bi-chat-dots text-lg text-sky-400"></i>
          </div>
          <div class="min-w-0">
            <p class="text-xs text-slate-500 mb-1 truncate">Support messages</p>
            <p class="font-display text-xl font-semibold text-white"><?php echo (int) $totalSupport; ?></p>
          </div>
        </div>

      </div>
    </div>

    <!-- ===================== DEPOSITS ===================== -->
    <div class="mb-8">
      <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 mb-3">Deposits</p>
      <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">

        <div class="bg-card border border-line rounded-2xl p-5 flex items-center gap-4">
          <div class="w-11 h-11 rounded-xl bg-amber-500/15 flex items-center justify-center shrink-0">
            <i class="bi bi-hourglass-split text-lg text-amber-400"></i>
          </div>
          <div class="min-w-0">
            <p class="text-xs text-slate-500 mb-1 truncate">Pending</p>
            <p class="font-display text-xl font-semibold text-white"><?php echo (int) $pendingDeposit; ?></p>
          </div>
        </div>

        <div class="bg-card border border-line rounded-2xl p-5 flex items-center gap-4">
          <div class="w-11 h-11 rounded-xl bg-emerald-500/15 flex items-center justify-center shrink-0">
            <i class="bi bi-check-circle text-lg text-emerald-400"></i>
          </div>
          <div class="min-w-0">
            <p class="text-xs text-slate-500 mb-1 truncate">Approved</p>
            <p class="font-display text-xl font-semibold text-white"><?php echo (int) $approvedDeposit; ?></p>
          </div>
        </div>

        <div class="bg-card border border-line rounded-2xl p-5 flex items-center gap-4">
          <div class="w-11 h-11 rounded-xl bg-rose-500/15 flex items-center justify-center shrink-0">
            <i class="bi bi-x-circle text-lg text-rose-400"></i>
          </div>
          <div class="min-w-0">
            <p class="text-xs text-slate-500 mb-1 truncate">Declined</p>
            <p class="font-display text-xl font-semibold text-white"><?php echo (int) $declinedDeposit; ?></p>
          </div>
        </div>

        <div class="bg-card border border-line rounded-2xl p-5 flex items-center gap-4">
          <div class="w-11 h-11 rounded-xl bg-blue-500/15 flex items-center justify-center shrink-0">
            <i class="bi bi-cash-stack text-lg text-blue-400"></i>
          </div>
          <div class="min-w-0">
            <p class="text-xs text-slate-500 mb-1 truncate">Total approved amount</p>
            <p class="font-display text-xl font-semibold text-white">₦<?php echo number_format((float) $totalDepositAmount); ?></p>
          </div>
        </div>

      </div>
    </div>

    <!-- ===================== ACCOUNTS & NUMBERS ===================== -->
    <div class="mb-8">
      <div class="flex items-center justify-between mb-3">
        <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Accounts &amp; virtual numbers</p>
        <a href="<?php echo $domain; ?>admin/order/?tab=accounts" class="text-xs text-blue-400 hover:underline">Manage</a>
      </div>
      <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-5 gap-4">
        <div class="bg-card border border-line rounded-2xl p-5 flex items-center gap-4">
          <div class="w-11 h-11 rounded-xl bg-violet-500/15 flex items-center justify-center shrink-0">
            <i class="bi bi-person-badge text-lg text-violet-400"></i>
          </div>
          <div class="min-w-0">
            <p class="text-xs text-slate-500 mb-1 truncate">Accounts sold</p>
            <p class="font-display text-xl font-semibold text-white"><?php echo (int) $mkt['acc_orders']; ?></p>
          </div>
        </div>
        <div class="bg-card border border-line rounded-2xl p-5 flex items-center gap-4">
          <div class="w-11 h-11 rounded-xl bg-blue-500/15 flex items-center justify-center shrink-0">
            <i class="bi bi-cash-coin text-lg text-blue-400"></i>
          </div>
          <div class="min-w-0">
            <p class="text-xs text-slate-500 mb-1 truncate">Account revenue</p>
            <p class="font-display text-xl font-semibold text-white">$<?php echo number_format($mkt['acc_revenue'], 2); ?></p>
          </div>
        </div>
        <div class="bg-card border border-line rounded-2xl p-5 flex items-center gap-4">
          <div class="w-11 h-11 rounded-xl bg-amber-500/15 flex items-center justify-center shrink-0">
            <i class="bi bi-exclamation-triangle text-lg text-amber-400"></i>
          </div>
          <div class="min-w-0">
            <p class="text-xs text-slate-500 mb-1 truncate">Orders needing review</p>
            <p class="font-display text-xl font-semibold text-white"><?php echo (int) $mkt['acc_review']; ?></p>
          </div>
        </div>
        <div class="bg-card border border-line rounded-2xl p-5 flex items-center gap-4">
          <div class="w-11 h-11 rounded-xl bg-emerald-500/15 flex items-center justify-center shrink-0">
            <i class="bi bi-phone text-lg text-emerald-400"></i>
          </div>
          <div class="min-w-0">
            <p class="text-xs text-slate-500 mb-1 truncate">Numbers waiting for SMS</p>
            <p class="font-display text-xl font-semibold text-white"><?php echo (int) $mkt['num_active']; ?></p>
          </div>
        </div>
        <div class="bg-card border border-line rounded-2xl p-5 flex items-center gap-4">
          <div class="w-11 h-11 rounded-xl bg-sky-500/15 flex items-center justify-center shrink-0">
            <i class="bi bi-cash-stack text-lg text-sky-400"></i>
          </div>
          <div class="min-w-0">
            <p class="text-xs text-slate-500 mb-1 truncate">Number revenue</p>
            <p class="font-display text-xl font-semibold text-white">$<?php echo number_format($mkt['num_revenue'], 2); ?></p>
          </div>
        </div>
      </div>
    </div>

    <!-- ===================== EXCHANGE RATE ===================== -->
    <div class="mb-8">
      <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 mb-3">Exchange rate (USD to NGN)</p>
      <div class="bg-card border border-line rounded-2xl overflow-hidden max-w-2xl">
        <div class="px-6 py-5 flex flex-wrap items-center justify-between gap-4 border-b border-line">
          <div>
            <p class="text-xs text-slate-500 mb-1">Rate in use everywhere</p>
            <p class="font-display text-3xl font-semibold text-white">&#8358;<span id="fxRate">…</span> <span class="text-sm text-slate-500 font-normal">per $1</span></p>
          </div>
          <span id="fxMode" class="text-xs font-semibold px-3 py-1.5 rounded-full border border-line text-slate-400">…</span>
        </div>
        <div class="px-6 py-4 text-sm text-slate-400 space-y-1.5" id="fxDetail">Loading…</div>
        <div id="fxError" class="hidden mx-6 mb-4 text-xs text-amber-300 bg-amber-500/10 border border-amber-500/20 rounded-lg px-3 py-2"></div>

        <div class="px-6 py-5 border-t border-line grid sm:grid-cols-3 gap-4">
          <label class="flex items-center gap-3 sm:col-span-3 cursor-pointer">
            <input type="checkbox" id="fxAuto" class="w-4 h-4 accent-blue-500">
            <span class="text-sm text-slate-200">Update the rate automatically every day</span>
          </label>
          <div>
            <label class="text-xs text-slate-400 mb-1.5 block" for="fxBuffer">Add to fetched rate (&#8358;)</label>
            <input id="fxBuffer" type="number" min="0" step="1" class="w-full bg-surface border border-line rounded-lg px-3 py-2.5 text-sm text-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500/50">
          </div>
          <div>
            <label class="text-xs text-slate-400 mb-1.5 block" for="fxRound">Round up to a multiple of (&#8358;)</label>
            <input id="fxRound" type="number" min="0" step="1" class="w-full bg-surface border border-line rounded-lg px-3 py-2.5 text-sm text-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500/50">
          </div>
          <div class="flex items-end gap-2">
            <button id="fxSave" type="button" class="flex-1 text-sm font-semibold px-4 py-2.5 rounded-lg border border-line text-slate-200 hover:bg-surface">Save</button>
            <button id="fxFetch" type="button" class="flex-1 text-sm font-semibold px-4 py-2.5 rounded-lg bg-gradient-to-r from-blue-500 to-indigo-600 text-white hover:from-blue-400 hover:to-indigo-500">Fetch now</button>
          </div>
        </div>
        <p class="px-6 pb-5 text-[11px] text-slate-500 leading-relaxed">
          Example: the exchange returns &#8358;1,345, add 5 and round up to a multiple of 5 and customers see &#8358;1,350. If the exchange cannot be reached the last rate simply stays.
          To set it yourself, type a rate in the pricing form below and save: that pauses the daily update until you tick the box again.
          Exchange APIs give the official bank rate; if you price at the street rate, raise the amount added or set it by hand.
          Rates by <a class="underline hover:text-slate-300" href="https://www.exchangerate-api.com" target="_blank" rel="noopener">ExchangeRate-API</a>.
        </p>
      </div>
    </div>

    <!-- ===================== SITE SETTINGS ===================== -->
    <div>
      <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 mb-3">Site settings</p>
      <form method="POST" class="bg-card border border-line rounded-2xl overflow-hidden max-w-2xl">
        <?php echo csrf_field(); ?>
        <div class="px-6 py-5 border-b border-line">
          <h2 class="font-display font-semibold text-white text-sm">Pricing</h2>
          <p class="text-xs text-slate-500 mt-0.5">Used to calculate order costs across the platform.</p>
        </div>

        <div class="px-6 py-5 grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label class="text-xs text-slate-400 mb-1.5 block">Site order price</label>
            <input type="text" name="price" inputmode="decimal" value="<?php echo htmlspecialchars((string) $price); ?>"
              class="w-full bg-surface border border-line rounded-lg px-3 py-2.5 text-sm text-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500/50 focus:border-blue-500/50 transition font-mono" />
          </div>
          <div>
            <label class="text-xs text-slate-400 mb-1.5 block">USD to Naira rate</label>
            <input type="text" name="usd_to_naria_rate" inputmode="decimal" value="<?php echo htmlspecialchars((string) $usd_to_naria_rate); ?>"
              class="w-full bg-surface border border-line rounded-lg px-3 py-2.5 text-sm text-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500/50 focus:border-blue-500/50 transition font-mono" />
          </div>
        </div>

        <div class="px-6 py-4 border-t border-line flex justify-end">
          <button type="submit" name="update_price"
            class="text-sm font-semibold px-4 py-2.5 rounded-lg bg-gradient-to-r from-blue-500 to-indigo-600 hover:from-blue-400 hover:to-indigo-500 text-white transition">
            Save settings
          </button>
        </div>
      </form>
    </div>

  </main>

<!-- Toast -->
<div id="toast" class="fixed bottom-6 right-6 z-50 hidden max-w-sm"></div>

<?php include '../../components/admin/_layout_foot.php'; ?>

<script>
(function () {
  const BASE = "<?php echo $domain; ?>server/api/admin_rate.php", CSRF = "<?php echo htmlspecialchars(csrf_token(), ENT_QUOTES); ?>";
  const $ = id => document.getElementById(id);
  const ago = s => s === null ? 'never' : s < 90 ? 'just now' : s < 5400 ? Math.round(s / 60) + ' min ago' : s < 172800 ? Math.round(s / 3600) + ' h ago' : Math.round(s / 86400) + ' days ago';
  const n2 = x => Number(x).toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  async function call(q, body) {
    const r = await fetch(BASE + '?action=' + q, { method: body ? 'POST' : 'GET', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF }, body: body ? JSON.stringify(body) : undefined });
    return r.json().catch(() => ({ success: false, message: 'Unexpected server response.' }));
  }
  function render(d) {
    if (!d.table_ok) { $('fxDetail').innerHTML = 'Run <code>database/006_currency.sql</code> to enable automatic updates.'; $('fxRate').textContent = n2(d.rate); $('fxMode').textContent = 'Not set up'; return; }
    $('fxRate').textContent = n2(d.rate);
    const auto = d.mode === 'auto';
    $('fxMode').textContent = auto ? 'Auto-update ON' : 'Manual rate (auto paused)';
    $('fxMode').className = 'text-xs font-semibold px-3 py-1.5 rounded-full border ' + (auto ? 'border-emerald-500/30 text-emerald-400 bg-emerald-500/10' : 'border-amber-500/30 text-amber-400 bg-amber-500/10');
    $('fxAuto').checked = auto; $('fxBuffer').value = d.buffer; $('fxRound').value = d.round;
    $('fxDetail').innerHTML = d.raw === null ? 'No automatic update has run yet. It runs on its own once a day, or press <b>Fetch now</b>.'
      : `Last fetched <b class="text-slate-200">${ago(d.fetched_ago)}</b> from ${d.source || 'the exchange'}: &#8358;${n2(d.raw)} + &#8358;${n2(d.buffer)} added, rounded up to a multiple of ${d.round}.`;
    const e = $('fxError'); e.classList.toggle('hidden', !d.error); e.textContent = d.error || '';
  }
  async function refresh() { render(await call('status')); }
  $('fxSave').onclick = async () => { const r = await call('save', { mode: $('fxAuto').checked ? 'auto' : 'manual', buffer: $('fxBuffer').value, round: $('fxRound').value }); showToast(r.message || 'Saved', r.success ? 'success' : 'error'); render(r); };
  $('fxFetch').onclick = async () => { $('fxFetch').disabled = true; const r = await call('fetch', {}); showToast(r.message, r.success ? 'success' : 'error'); render(r); $('fxFetch').disabled = false; };
  refresh();
})();
</script>
<script>
<?php if (isset($_GET['updated'])): ?>
  showToast("Site settings updated successfully.", "success");
<?php endif; ?>
<?php if (isset($flashError)): ?>
  showToast(<?php echo json_encode($flashError); ?>, "error");
<?php endif; ?>
</script>

</body>
</html>