<?php
include_once '../../server/connection.php';
include_once '../../server/model.php';
include_once '../../server/auth/admin.php';
include_once '../../server/paginate.php';
include_once '../../server/marketplace.php';

$pageTitle    = 'Webhooks';
$pageSubtitle = 'instant delivery of account orders';
$activeNav    = 'Webhooks';
include '../../components/admin/_layout_head.php';
?>
<main class="flex-1 w-full px-6 py-6">
  <div class="mb-5">
    <h2 class="font-display text-xl font-semibold text-white">Supplier webhooks</h2>
    <p class="text-sm text-slate-400 max-w-3xl">When the accounts supplier finishes an order, it can call this site straight away so the customer gets their accounts at once. If the webhook is not set up, pending orders are still re-checked whenever a customer opens their orders and by the cron job, just a little later.</p>
  </div>

  <div id="banner" class="hidden mb-4 rounded-2xl px-5 py-3 text-sm"></div>

  <div class="grid xl:grid-cols-2 gap-4 mb-4">
    <!-- 1. set up -->
    <section class="bg-card border border-line rounded-2xl p-5">
      <h3 class="font-display font-semibold text-white mb-3">1. Set it up</h3>
      <ol class="text-sm text-slate-400 space-y-2 list-decimal list-inside mb-4">
        <li>In your Sujan dashboard, open the API / webhook settings and set the <b class="text-slate-200">Webhook URL</b> to the address below.</li>
        <li>Copy the <b class="text-slate-200">webhook secret</b> they show you and paste it here.</li>
        <li>Press <b class="text-slate-200">Send test event</b> to prove the address works.</li>
      </ol>
      <label class="text-xs text-slate-500 mb-1.5 block">Webhook URL (give this to Sujan)</label>
      <div class="flex gap-2 mb-4"><input id="url" readonly class="flex-1 bg-surface border border-line rounded-lg px-3 py-2.5 text-sm font-mono text-slate-200"><button id="bCopy" class="px-4 rounded-lg border border-line text-slate-300 hover:bg-surface text-sm">Copy</button></div>
      <label class="text-xs text-slate-500 mb-1.5 block">Webhook secret <span id="secState" class="ml-2"></span></label>
      <div class="flex gap-2 mb-2"><input id="secret" type="password" autocomplete="off" placeholder="Paste the secret from Sujan" class="flex-1 bg-surface border border-line rounded-lg px-3 py-2.5 text-sm text-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500/50"><button id="bSave" class="px-4 rounded-lg bg-gradient-to-r from-blue-500 to-indigo-600 text-white text-sm font-semibold">Save</button></div>
      <div class="flex flex-wrap gap-2 mt-3">
        <button id="bTest" class="text-sm px-4 py-2 rounded-lg border border-line text-slate-200 hover:bg-surface">Send test event</button>
        <button id="bClear" class="text-sm px-4 py-2 rounded-lg border border-line text-rose-400 hover:bg-rose-500/10">Remove saved secret</button>
      </div>
      <p id="testOut" class="hidden mt-3 text-sm rounded-lg px-3 py-2"></p>
      <p class="text-[11px] text-slate-600 mt-3">The secret is stored encrypted. You can instead put it in <code>.env</code> as <code>SUJAN_WEBHOOK_SECRET</code> (that takes priority). Opening the URL in a browser shows a short "reachable" message.</p>
    </section>

    <!-- 2. is it working -->
    <section class="bg-card border border-line rounded-2xl p-5">
      <h3 class="font-display font-semibold text-white mb-3">2. Is it working?</h3>
      <div id="health" class="grid grid-cols-2 gap-3 mb-4 text-sm"></div>
      <div class="flex items-center justify-between mb-2"><h4 class="text-sm font-semibold text-slate-200">Orders still pending <span id="pendN" class="text-slate-500 font-normal"></span></h4><button id="bSync" class="text-xs px-3 py-1.5 rounded-lg border border-line text-slate-200 hover:bg-surface">Check them with the supplier now</button></div>
      <div id="pending" class="divide-y divide-line border border-line rounded-xl text-sm"></div>
      <p id="syncOut" class="hidden mt-3 text-sm text-slate-300"></p>
    </section>
  </div>

  <!-- 3. events -->
  <section class="bg-card border border-line rounded-2xl overflow-hidden">
    <div class="p-4 border-b border-line flex flex-wrap items-center gap-3">
      <h3 class="font-display font-semibold text-white mr-2">3. Every call the supplier has made</h3>
      <select id="fRes" class="bg-surface border border-line rounded-lg px-3 py-2 text-sm text-slate-300">
        <option value="">All results</option><option>completed</option><option>already_completed</option><option>failed</option><option>unmatched</option><option>bad_signature</option><option>not_configured</option><option>test</option><option>error</option>
      </select>
      <button id="bRef" class="ml-auto text-sm px-3 py-2 rounded-lg border border-line text-slate-300 hover:bg-surface"><i class="bi bi-arrow-clockwise"></i></button>
    </div>
    <div id="events" class="divide-y divide-line"></div>
    <p id="evEmpty" class="hidden px-6 py-12 text-center text-sm text-slate-500">Nothing has called this address yet. Once the webhook is set up in Sujan, each completed order appears here.</p>
    <div id="pagerBox"></div>
  </section>
</main>

<?php include '../../components/admin/_layout_foot.php'; ?>
<script src="<?php echo $domain; ?>assets/js/pager.js"></script>
<div id="toast" class="fixed bottom-5 right-5 z-[60]"></div>
<script>
(function () {
  const BASE = "<?php echo $domain; ?>server/api/admin_webhooks.php", CSRF = "<?php echo htmlspecialchars(csrf_token(), ENT_QUOTES); ?>";
  const $ = id => document.getElementById(id);
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const toast = (m, ok = true) => { if (typeof showToast === 'function') showToast(m, ok ? 'success' : 'error'); else alert(m); };
  const BADGE = { completed: 'bg-emerald-500/15 text-emerald-400', already_completed: 'bg-slate-500/15 text-slate-400', test: 'bg-sky-500/15 text-sky-400', failed: 'bg-amber-500/15 text-amber-400',
                  unmatched: 'bg-amber-500/15 text-amber-400', bad_signature: 'bg-rose-500/15 text-rose-400', not_configured: 'bg-rose-500/15 text-rose-400', error: 'bg-rose-500/15 text-rose-400', ignored: 'bg-slate-500/15 text-slate-400' };
  async function api(q, body) {
    const r = await fetch(BASE + '?action=' + q, { method: body ? 'POST' : 'GET', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF }, body: body ? JSON.stringify(body) : undefined });
    return r.json().catch(() => ({ success: false, message: 'Unexpected server response.' }));
  }
  let page = 1; const pager = Pager.create({ target: 'pagerBox', mount: 'after', theme: 'dark', onChange: p => { page = p; loadEvents(); } });

  async function status() {
    const s = await api('status'); if (!s.success) return;
    $('url').value = s.url;
    const sec = s.secret; $('secState').innerHTML = sec.configured ? `<span class="text-emerald-400">saved (${esc(sec.masked)}, from ${sec.source === 'env' ? '.env' : 'this page'})</span>` : '<span class="text-rose-400">not set</span>';
    const b = $('banner'); b.className = 'mb-4 rounded-2xl px-5 py-3 text-sm';
    if (!s.table_ok) { b.classList.add('bg-rose-500/10', 'border', 'border-rose-500/30', 'text-rose-300'); b.innerHTML = 'Run <code>database/008_public_ids_and_webhooks.sql</code> first: it creates the table that records webhook calls.'; }
    else if (!s.sujan_key) { b.classList.add('bg-amber-500/10', 'border', 'border-amber-500/30', 'text-amber-300'); b.textContent = 'SUJAN_API_KEY is not set in .env, so the site cannot talk to the accounts supplier at all.'; }
    else if (!sec.configured) { b.classList.add('bg-amber-500/10', 'border', 'border-amber-500/30', 'text-amber-300'); b.textContent = 'No webhook secret yet, so webhook calls are being refused. Paste the secret from Sujan below.'; }
    else if (!s.last_good) { b.classList.add('bg-sky-500/10', 'border', 'border-sky-500/30', 'text-sky-300'); b.textContent = 'The secret is saved, but no webhook has been received yet. Press "Send test event", and make sure the URL is set in the Sujan dashboard.'; }
    else b.classList.add('hidden');
    const r = s.results_7d || {}, n = k => r[k] || 0;
    const cell = (t, v, cls = 'text-white') => `<div class="rounded-xl bg-surface border border-line p-3"><p class="text-[11px] text-slate-500">${t}</p><p class="text-lg font-semibold ${cls}">${v}</p></div>`;
    $('health').innerHTML = cell('Last good webhook', s.last_good ? esc(s.last_good.slice(5, 16)) : 'never', s.last_good ? 'text-emerald-400' : 'text-slate-500')
      + cell('Orders completed by webhook (7 days)', n('completed')) + cell('Refused: bad signature (7 days)', n('bad_signature'), n('bad_signature') ? 'text-rose-400' : 'text-white') + cell('Orders pending now', s.pending, s.pending ? 'text-amber-400' : 'text-white');
    $('pendN').textContent = s.pending ? '(' + s.pending + ')' : '';
  }
  async function pending() {
    const r = await api('pending_orders');
    $('pending').innerHTML = (r.data || []).length ? r.data.map(o => `<div class="px-3 py-2 flex items-center justify-between gap-3"><div class="min-w-0"><span class="font-mono text-slate-200">${esc(o.public_id || '#' + o.id)}</span> <span class="text-slate-400">${esc(o.product_name)} ×${o.quantity}</span><div class="text-[11px] text-slate-500">${esc(o.status)} · waiting ${o.minutes} min${o.upstream_order_id ? ' · supplier order ' + esc(o.upstream_order_id) : ' · no supplier order id'}</div></div></div>`).join('') : '<p class="px-3 py-4 text-slate-500">None. Every account order is settled.</p>';
  }
  async function loadEvents() {
    const r = await api(`events&page=${page}&per_page=25&result=${encodeURIComponent($('fRes').value)}`);
    const box = $('events'); box.innerHTML = '';
    $('evEmpty').classList.toggle('hidden', (r.data || []).length > 0); pager.update(r);
    (r.data || []).forEach(e => {
      const row = document.createElement('div');
      row.innerHTML = `<button type="button" class="w-full text-left px-5 py-3 flex flex-wrap items-center gap-3 hover:bg-surface/60">
          <span class="font-mono text-[11px] text-slate-500 w-[110px] shrink-0">${esc((e.received_at || '').slice(5))}</span>
          <span class="text-[11px] font-semibold px-2 py-0.5 rounded ${BADGE[e.result] || BADGE.ignored}">${esc(e.result)}</span>
          <span class="text-xs text-slate-400">${esc(e.event || '')}</span><span class="font-mono text-xs text-slate-300">${esc(e.upstream_order_id || '')}</span>
          <span class="text-xs text-slate-500 truncate flex-1 min-w-[180px]">${esc(e.detail || '')}</span><span class="text-[11px] ${+e.signature_ok ? 'text-emerald-400' : 'text-rose-400'}">${+e.signature_ok ? 'signature ok' : 'signature NOT ok'}</span></button>
        <pre class="hidden px-5 pb-4 text-[11px] text-slate-400 whitespace-pre-wrap break-all">From ${esc(e.ip || '?')}\n${esc(e.payload_head || '')}</pre>`;
      row.querySelector('button').onclick = () => row.querySelector('pre').classList.toggle('hidden');
      box.appendChild(row);
    });
  }
  const refreshAll = () => { status(); pending(); loadEvents(); };
  $('bCopy').onclick = () => navigator.clipboard.writeText($('url').value).then(() => toast('Copied'));
  $('bSave').onclick = async () => { const r = await api('save_secret', { secret: $('secret').value }); toast(r.message, r.success); if (r.success) { $('secret').value = ''; refreshAll(); } };
  $('bClear').onclick = async () => { if (!confirm('Remove the saved secret? Webhooks will be refused until a new one is saved.')) return; const r = await api('clear_secret', {}); toast(r.message, r.success); refreshAll(); };
  $('bTest').onclick = async () => { $('bTest').disabled = true; const r = await api('test', {}); const o = $('testOut'); o.className = 'mt-3 text-sm rounded-lg px-3 py-2 ' + (r.success ? 'bg-emerald-500/10 text-emerald-300' : 'bg-rose-500/10 text-rose-300'); o.textContent = r.message; $('bTest').disabled = false; refreshAll(); };
  $('bSync').onclick = async () => { $('bSync').disabled = true; const r = await api('sync_pending', {}); const o = $('syncOut'); o.classList.remove('hidden'); o.textContent = r.message; $('bSync').disabled = false; refreshAll(); };
  $('fRes').onchange = () => { page = 1; loadEvents(); }; $('bRef').onclick = refreshAll;
  refreshAll();
})();
</script>
</body>
</html>
