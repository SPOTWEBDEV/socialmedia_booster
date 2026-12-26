<?php
include_once '../../server/connection.php';
include_once '../../server/model.php';
include_once '../../server/auth/user.php';
include_once '../../server/marketplace.php';

$pageTitle    = 'Virtual Numbers';
$pageSubtitle = 'Receive SMS codes on a temporary number';
$activeNav    = 'Virtual Numbers';
include '../../components/client/_user_layout_head.php';
?>
<main class="flex-1 w-full px-6 py-8">
  <div class="mb-6 flex flex-wrap items-start justify-between gap-3">
    <div>
      <h2 class="font-display text-2xl font-bold text-u-text mb-1">Virtual numbers</h2>
      <p class="text-u-muted text-sm">Choose a country and a service, get a number, then watch the code arrive here. Not received? Cancel and you are refunded.</p>
    </div>
    <span class="text-sm text-u-muted">Wallet <strong id="walletBal" class="text-u-text">…</strong></span>
  </div>

  <div id="disabledNote" class="hidden mb-6 bg-amber-50 border border-amber-200 text-amber-800 text-sm rounded-2xl px-5 py-4">Virtual numbers are not available right now. Please check back soon.</div>

  <div class="grid xl:grid-cols-5 gap-6 items-start">

    <!-- ===== Get a number ===== -->
    <section class="xl:col-span-3 bg-u-card border border-u-line rounded-2xl p-5">
      <h3 class="font-display font-semibold text-u-text mb-4">1. Get a number</h3>
      <div class="grid sm:grid-cols-2 gap-3 mb-4">
        <div>
          <label class="text-xs font-semibold text-u-muted uppercase tracking-wider mb-2 block" for="country">Country</label>
          <select id="country" class="w-full border border-u-line rounded-xl px-3 py-2.5 text-sm bg-u-bg focus:outline-none focus:ring-2 focus:ring-blue-500/30"><option value="">Loading…</option></select>
        </div>
        <div>
          <label class="text-xs font-semibold text-u-muted uppercase tracking-wider mb-2 block" for="svcSearch">Find a service</label>
          <input id="svcSearch" type="search" placeholder="e.g. Telegram, WhatsApp" class="w-full border border-u-line rounded-xl px-3 py-2.5 text-sm bg-u-bg focus:outline-none focus:ring-2 focus:ring-blue-500/30">
        </div>
      </div>
      <p id="svcNote" class="text-xs text-u-muted mb-2"></p>
      <div id="svcBox" class="border border-u-line rounded-xl divide-y divide-u-line max-h-[460px] overflow-y-auto">
        <p class="px-4 py-10 text-center text-sm text-u-muted">Loading services…</p>
      </div>
    </section>

    <!-- ===== My numbers ===== -->
    <section class="xl:col-span-2">
      <h3 class="font-display font-semibold text-u-text mb-4">2. Your numbers</h3>
      <div id="mine" class="space-y-4"></div>
      <p id="mineEmpty" class="hidden bg-u-card border border-u-line rounded-2xl px-5 py-10 text-center text-sm text-u-muted">No numbers yet. Choose a country and service to get started.</p>
    </section>
  </div>
</main>
<?php include '../../components/client/_user_layout_foot.php'; ?>
<script>window.MP = { base: "<?php echo $domain; ?>", csrf: "<?php echo csrf_token(); ?>" };</script>
<script src="<?php echo $domain; ?>assets/js/marketplace.js"></script>
<script src="<?php echo $domain; ?>assets/js/pager.js"></script>
<script>
let cfg = { enabled: false }, services = [], pollTimer = null;
const pg = { page: 1 };
const pager = Pager.create({ target: 'mine', mount: 'after', theme: 'light', onChange: p => { pg.page = p; loadMine(); } });
const api = (q, body) => mpApi('numbers.php?' + q, body ? { method: 'POST', body } : {});
const $ = id => document.getElementById(id);

async function init() {
  cfg = await api('action=config');
  $('walletBal').textContent = usd(cfg.balance);
  if (!cfg.enabled) $('disabledNote').classList.remove('hidden');
  const c = await api('action=countries');
  const sel = $('country'); sel.innerHTML = '<option value="">Select a country</option>';
  c.data.forEach(x => sel.add(new Option(x.title, x.id)));
  loadCatalog();   // all services, no country needed
  loadMine();
}

// ---------- services ----------
// SMS-Man's service list is global, so every service shows straight away. Picking a country adds price and availability.
let catalog = [], priced = {}, pricedCount = 0, countrySet = false, priceErr = '', adminDebug = null;
async function loadCatalog() {
  try { catalog = (await api('action=catalog')).data; }
  catch (e) { $('svcBox').innerHTML = `<p class="px-4 py-10 text-center text-sm text-rose-600">${esc(e.message)}</p>`; return; }
  renderServices();
}
$('country').addEventListener('change', async function () {
  priced = {}; pricedCount = 0; priceErr = ''; adminDebug = null; countrySet = this.value !== '';
  renderServices();
  if (!countrySet) return;
  $('svcNote').textContent = 'Loading prices…';
  try { const r = await api('action=services&country_id=' + this.value); r.data.forEach(s => priced[s.id] = s); pricedCount = r.data.length; adminDebug = r.admin_debug || null; }
  catch (e) { priceErr = e.message; mpToast(e.message, false); }
  renderServices();
});
$('svcSearch').addEventListener('input', renderServices);
function renderServices() {
  const box = $('svcBox'), note = $('svcNote'), q = $('svcSearch').value.trim().toLowerCase();
  if (!catalog.length) return;
  const cname = $('country').selectedOptions[0] ? $('country').selectedOptions[0].textContent : '';
  note.textContent = !countrySet ? 'Choose a country above to see prices and what is available.'
    : priceErr ? `Could not load prices: ${priceErr}`
    : pricedCount ? `${pricedCount.toLocaleString()} services available in ${cname}. Others are greyed out.`
    : `No numbers are listed for ${cname} right now. Try another country.`;
  if (adminDebug && countrySet && !pricedCount) note.innerHTML += `<br><span class="text-amber-700">Admin only: SMS-Man answered HTTP ${adminDebug.http} (${adminDebug.bytes} bytes), ${adminDebug.read_ok} prices read, ${adminDebug.apps_known} services known. Start of the raw answer:</span><code class="block mt-1 p-2 bg-u-surface rounded-lg text-[11px] break-all">${esc(adminDebug.body_head)}</code>`;
  let list = catalog.filter(s => s.name.toLowerCase().includes(q));
  if (countrySet) list.sort((a, b) => (!!priced[b.id]) - (!!priced[a.id]));   // available first (sort is stable, so popular/alphabetical order is kept inside each group)
  const more = Math.max(0, list.length - 150); list = list.slice(0, 150);       // never draw thousands of rows
  if (!list.length) { box.innerHTML = `<p class="px-4 py-10 text-center text-sm text-u-muted">No service named “${esc($('svcSearch').value.trim())}”.</p>`; return; }
  box.innerHTML = '';
  list.forEach(s => {
    const p = priced[s.id], row = document.createElement('div');
    row.className = 'flex items-center gap-3 px-4 py-3' + (countrySet && !p ? ' opacity-50' : '');
    row.innerHTML = `${platformIcon(s.name, 36)}<div class="min-w-0 flex-1"><p class="text-sm font-medium text-u-text truncate">${esc(s.name)}</p>
      <p class="text-xs text-u-muted">${p ? p.count.toLocaleString() + ' available' : (countrySet ? 'Not available in this country' : '&nbsp;')}</p></div>` +
      (p ? `<span class="font-mono text-sm font-semibold text-u-text">${usd(p.price_usd)}</span>
            <button class="buy text-xs font-semibold px-3.5 py-2 rounded-lg bg-blue-600 text-white hover:bg-blue-500 disabled:opacity-50" ${cfg.enabled ? '' : 'disabled'}>Get number</button>` : '');
    if (p) row.querySelector('.buy').onclick = e => buy({ id: s.id, name: s.name, price_usd: p.price_usd }, e.target);
    box.appendChild(row);
  });
  if (more) box.insertAdjacentHTML('beforeend', `<p class="px-4 py-3 text-xs text-center text-u-muted">${more.toLocaleString()} more. Type to narrow the list.</p>`);
}
async function buy(s, btn) {
  const country = $('country').selectedOptions[0].textContent;
  if (!confirm(`Get a ${s.name} number (${country}) for ${usd(s.price_usd)}?\n\nYou are refunded automatically if no code arrives, or if you cancel before it does.`)) return;
  btn.disabled = true;
  try {
    await api('action=buy', { country_id: parseInt($('country').value, 10), application_id: s.id });
    mpToast('Number ready. Use it now, the code will appear on the right.');
    pg.page = 1; await loadMine(); const c = await api('action=config'); $('walletBal').textContent = usd(c.balance);
  } catch (e) { mpToast(e.message, false); }
  btn.disabled = false;
}

// ---------- my numbers ----------
const chip = s => ({ waiting: 'bg-amber-50 text-amber-700 border-amber-200', received: 'bg-emerald-50 text-emerald-700 border-emerald-200',
                     cancelled: 'bg-slate-100 text-slate-500 border-slate-200', expired: 'bg-slate-100 text-slate-500 border-slate-200' }[s] || 'bg-slate-100 text-slate-500 border-slate-200');
const label = s => ({ waiting: 'Waiting for SMS', received: 'Code received', cancelled: 'Cancelled, refunded', expired: 'Expired, refunded' }[s] || s);
const mmss = s => `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;

function cardHtml(n) {
  const waiting = n.status === 'waiting';
  const body = n.sms_code
    ? `<div class="flex items-center justify-between gap-3 bg-emerald-50 border border-emerald-200 rounded-xl px-4 py-3"><span class="font-mono text-2xl font-bold tracking-widest text-emerald-700">${esc(n.sms_code)}</span><button data-copy="${esc(n.sms_code)}" class="cp text-xs font-semibold px-3 py-1.5 rounded-lg border border-emerald-300 text-emerald-700 hover:bg-emerald-100">Copy code</button></div>`
    : waiting ? `<div class="flex items-center gap-2 text-sm text-u-muted bg-u-surface rounded-xl px-4 py-3"><span class="inline-block w-2 h-2 rounded-full bg-amber-500 animate-pulse"></span>Waiting for the SMS. Use the number now. <span class="ml-auto font-mono text-u-text" data-left="${n.seconds_left}">${mmss(n.seconds_left)}</span></div>`
    : '';
  return `<div class="bg-u-card border border-u-line rounded-2xl overflow-hidden ${waiting || n.sms_code ? '' : 'opacity-75'}" data-id="${n.id}">
    <div class="px-5 py-4 flex items-start gap-3">${platformIcon(n.service_name, 40)}
      <div class="min-w-0 flex-1"><p class="text-sm font-semibold text-u-text truncate">${esc(n.service_name || 'Service')}</p>
        <p class="text-xs text-u-muted">${esc(n.country_name || '')} · ${usd(n.price_usd)} · ${refHtml(n)}</p></div>
      <span class="text-[11px] font-semibold px-2.5 py-1 rounded-full border ${chip(n.status)}">${esc(label(n.status))}</span></div>
    <div class="px-5 pb-4 space-y-3">
      <div class="flex items-center justify-between gap-2"><code class="font-mono text-base text-u-text">+${esc(n.phone_number)}</code>
        <button data-copy="${esc(n.phone_number)}" class="cp text-xs font-semibold px-3 py-1.5 rounded-lg border border-u-line hover:bg-u-surface">Copy number</button></div>
      ${body}
      ${waiting ? `<button class="cancel w-full text-xs font-semibold px-3 py-2 rounded-lg border border-rose-200 text-rose-600 hover:bg-rose-50">Cancel and refund</button>` : ''}
    </div></div>`;
}
async function loadMine() {
  const box = $('mine');
  try {
    const r = await api('action=mine&page=' + pg.page);
    pager.update(r);
    $('mineEmpty').classList.toggle('hidden', r.data.length > 0);
    box.innerHTML = r.data.map(cardHtml).join('');
    box.querySelectorAll('.cp').forEach(b => b.onclick = () => mpCopy(b.dataset.copy));
    box.querySelectorAll('.cancel').forEach(b => b.onclick = () => cancel(parseInt(b.closest('[data-id]').dataset.id, 10)));
    startPolling(r.data.filter(n => n.status === 'waiting').map(n => n.id));
  } catch (e) { mpToast(e.message, false); }
}
async function cancel(id) {
  if (!confirm('Cancel this number and get your money back?')) return;
  try { await api('action=cancel', { id }); mpToast('Cancelled. Your wallet has been refunded.'); await loadMine(); const c = await api('action=config'); $('walletBal').textContent = usd(c.balance); }
  catch (e) { mpToast(e.message, false); loadMine(); }
}

// One timer checks every waiting number every 5 seconds and ticks the countdowns every second.
let waitingIds = [], tick = 0;
function startPolling(ids) {
  waitingIds = ids;
  if (!pollTimer) pollTimer = setInterval(async () => {
    document.querySelectorAll('[data-left]').forEach(el => { const s = Math.max(0, parseInt(el.dataset.left, 10) - 1); el.dataset.left = s; el.textContent = mmss(s); });
    if (++tick % 5 !== 0 || !waitingIds.length) return;
    let changed = false;
    for (const id of waitingIds) {
      try { const r = await api('action=check&id=' + id); if (r.data.status !== 'waiting') { changed = true; if (r.data.status === 'received') mpToast('Your code has arrived.'); if (r.data.status === 'expired') mpToast('No code arrived. You have been refunded.', false); } } catch (e) {}
    }
    if (changed) { await loadMine(); const c = await api('action=config'); $('walletBal').textContent = usd(c.balance); }
  }, 1000);
}
init().catch(e => mpToast(e.message, false));
</script>
</body></html>
