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
  <div class="mb-6">
    <h2 class="font-display text-2xl font-bold text-u-text mb-1">Virtual numbers</h2>
    <p class="text-u-muted text-sm">Rent a number, receive texts here in real time. <span id="rentInfo"></span></p>
  </div>

  <section class="bg-u-card border border-u-line rounded-2xl p-5 mb-6">
    <div class="flex flex-wrap items-end gap-3">
      <div><label class="text-xs font-semibold text-u-muted uppercase tracking-wider mb-2 block">Country</label>
        <select id="country" class="border border-u-line rounded-xl px-3 py-2.5 text-sm bg-u-bg"></select></div>
      <div><label class="text-xs font-semibold text-u-muted uppercase tracking-wider mb-2 block">Type</label>
        <select id="ntype" class="border border-u-line rounded-xl px-3 py-2.5 text-sm bg-u-bg">
          <option value="Local">Local</option><option value="Mobile">Mobile</option><option value="TollFree">Toll-free</option></select></div>
      <div><label class="text-xs font-semibold text-u-muted uppercase tracking-wider mb-2 block">Area code (optional)</label>
        <input id="area" inputmode="numeric" maxlength="5" placeholder="e.g. 415" class="w-32 border border-u-line rounded-xl px-3 py-2.5 text-sm bg-u-bg"></div>
      <button id="searchBtn" class="inline-flex items-center gap-2 bg-gradient-to-r from-blue-500 to-indigo-600 hover:from-blue-400 hover:to-indigo-500 text-white text-sm font-semibold px-5 py-2.5 rounded-xl transition shadow-sm"><i class="bi bi-search"></i> Find numbers</button>
      <span class="ml-auto text-sm text-u-muted">Wallet <strong id="walletBal" class="text-u-text">…</strong></span>
    </div>
    <div id="results" class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3 mt-5"></div>
  </section>

  <h3 class="font-display text-lg font-semibold text-u-text mb-3">My numbers</h3>
  <div id="mine" class="grid lg:grid-cols-2 gap-4"></div>
</main>
<?php include '../../components/client/_user_layout_foot.php'; ?>
<script>window.MP = { base: "<?php echo $domain; ?>", csrf: "<?php echo csrf_token(); ?>" };</script>
<script src="<?php echo $domain; ?>assets/js/marketplace.js"></script>
<script>
let cfg = {}, timers = {};
const flag = c => String.fromCodePoint(...[...c].map(ch => 127397 + ch.charCodeAt(0)));

async function init() {
  cfg = await mpApi('numbers.php?action=config');
  document.getElementById('walletBal').textContent = usd(cfg.balance);
  document.getElementById('rentInfo').textContent = `${usd(cfg.price_usd)} per number, active for ${cfg.hours} hours.`;
  const sel = document.getElementById('country'); cfg.countries.forEach(c => sel.add(new Option(flag(c) + ' ' + c, c)));
  loadMine();
}
document.getElementById('searchBtn').onclick = async function () {
  const box = document.getElementById('results'); box.innerHTML = '<p class="text-sm text-u-muted col-span-full">Searching…</p>'; this.disabled = true;
  try {
    const q = new URLSearchParams({ action: 'search', country: country.value, type: ntype.value, area_code: area.value });
    const r = await mpApi('numbers.php?' + q);
    box.innerHTML = r.data.length ? '' : '<p class="text-sm text-u-muted col-span-full">No numbers found. Try another type or area code.</p>';
    r.data.forEach(n => {
      const d = document.createElement('div'); d.className = 'border border-u-line rounded-xl p-3 flex items-center justify-between gap-2';
      d.innerHTML = `<div class="min-w-0"><p class="font-mono text-sm text-u-text">${esc(n.phone_number)}</p><p class="text-xs text-u-muted truncate">${esc(n.label)}</p></div>
        <button class="text-xs font-semibold px-3 py-2 rounded-lg bg-blue-600 text-white hover:bg-blue-500">Rent ${usd(cfg.price_usd)}</button>`;
      d.querySelector('button').onclick = () => buy(n.phone_number); box.appendChild(d);
    });
  } catch (e) { box.innerHTML = `<p class="text-sm text-rose-600 col-span-full">${esc(e.message)}</p>`; }
  this.disabled = false;
};
async function buy(num) {
  if (!confirm(`Rent ${num} for ${usd(cfg.price_usd)}? It stays active for ${cfg.hours} hours.`)) return;
  try { await mpApi('numbers.php?action=buy', { method: 'POST', body: { phone_number: num, country: country.value } });
        mpToast('Number ready. Texts will appear below.'); results.innerHTML = ''; loadMine();
        cfg = await mpApi('numbers.php?action=config'); walletBal.textContent = usd(cfg.balance);
  } catch (e) { mpToast(e.message, false); }
}
async function loadMine() {
  Object.values(timers).forEach(clearInterval); timers = {};
  const box = document.getElementById('mine');
  const r = await mpApi('numbers.php?action=mine');
  if (!r.data.length) { box.innerHTML = '<p class="text-sm text-u-muted">No numbers yet. Search above to rent one.</p>'; return; }
  box.innerHTML = '';
  r.data.forEach(n => {
    const active = n.status === 'active', card = document.createElement('div');
    card.className = 'bg-u-card border border-u-line rounded-2xl overflow-hidden';
    card.innerHTML = `<div class="px-5 py-4 flex items-center justify-between gap-3 border-b border-u-line">
        <div><p class="font-mono font-semibold text-u-text">${esc(n.phone_number)}</p>
        <p class="text-xs text-u-muted">${active ? 'Expires in <span class="cd" data-exp="' + esc(n.expires_at) + '"></span>' : esc(n.status)}</p></div>
        <div class="flex gap-2"><button class="cp text-xs font-semibold px-3 py-1.5 rounded-lg border border-u-line hover:bg-u-surface">Copy</button>
        ${active ? '<button class="rel text-xs font-semibold px-3 py-1.5 rounded-lg border border-rose-200 text-rose-600 hover:bg-rose-50">Release</button>' : ''}</div></div>
      <div class="msgs px-5 py-4 space-y-2 max-h-64 overflow-y-auto scrollbar-thin"><p class="text-sm text-u-muted">${active ? 'Waiting for messages…' : 'No messages.'}</p></div>`;
    card.querySelector('.cp').onclick = () => mpCopy(n.phone_number);
    const rel = card.querySelector('.rel');
    if (rel) rel.onclick = async () => { if (confirm('Release this number? No refund.')) { await mpApi('numbers.php?action=release', { method: 'POST', body: { id: n.id } }); loadMine(); } };
    box.appendChild(card);
    const poll = async () => {
      try {
        const m = await mpApi('numbers.php?action=messages&number_id=' + n.id), el = card.querySelector('.msgs');
        if (!m.data.length) return;
        el.innerHTML = m.data.map(x => { const code = (x.body.match(/\b\d{4,8}\b/) || [''])[0];
          return `<div class="border border-u-line rounded-xl p-3"><div class="flex items-center justify-between gap-2 mb-1"><span class="text-xs text-u-muted">${esc(x.from_number)} · ${esc(x.received_at)}</span>
          ${code ? `<button class="text-xs font-mono font-semibold px-2 py-1 rounded-md bg-blue-50 text-blue-600" onclick="mpCopy('${code}')">${code}</button>` : ''}</div>
          <p class="text-sm text-u-text break-words">${esc(x.body)}</p></div>`; }).join('');
      } catch (e) {}
    };
    poll(); if (active) timers[n.id] = setInterval(poll, 5000);
  });
}
setInterval(() => document.querySelectorAll('.cd').forEach(el => {
  const s = Math.max(0, Math.floor((new Date(el.dataset.exp.replace(' ', 'T')) - Date.now()) / 1000));
  el.textContent = `${Math.floor(s / 3600)}h ${Math.floor(s % 3600 / 60)}m ${s % 60}s`; }), 1000);
init().catch(e => mpToast(e.message, false));
</script>
</body></html>
