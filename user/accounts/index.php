<?php
include_once '../../server/connection.php';
include_once '../../server/model.php';
include_once '../../server/auth/user.php';
include_once '../../server/marketplace.php';

$pageTitle    = 'Buy Accounts';
$pageSubtitle = 'Ready-made social media accounts';
$activeNav    = 'Buy Accounts';
include '../../components/client/_user_layout_head.php';
?>
<main class="flex-1 w-full px-6 py-8">
  <div class="mb-6 flex items-start justify-between gap-4 flex-wrap">
    <div>
      <h2 class="font-display text-2xl font-bold text-u-text mb-1">Buy accounts</h2>
      <p class="text-u-muted text-sm">Pick a platform, preview what's in stock, and get the login details instantly.</p>
    </div>
    <a href="./orders/" class="inline-flex items-center gap-2 bg-gradient-to-r from-blue-500 to-indigo-600 hover:from-blue-400 hover:to-indigo-500 text-white text-sm font-semibold px-5 py-2.5 rounded-xl transition shadow-sm">
      <i class="bi bi-key"></i> My accounts
    </a>
  </div>

  <div class="bg-u-card border border-u-line rounded-2xl px-5 py-4 mb-4 flex flex-wrap items-center gap-3">
    <select id="platformFilter" class="border border-u-line rounded-xl px-3 py-2 text-sm bg-u-bg focus:outline-none focus:ring-2 focus:ring-blue-500/30"><option value="">All platforms</option></select>
    <input id="searchInput" type="search" placeholder="Search accounts" class="flex-1 min-w-[200px] border border-u-line rounded-xl px-3 py-2 text-sm bg-u-bg focus:outline-none focus:ring-2 focus:ring-blue-500/30">
    <span class="text-sm text-u-muted">Wallet <strong id="walletBal" class="text-u-text">…</strong></span>
  </div>

  <div id="empty" class="hidden bg-u-card border border-u-line rounded-2xl px-6 py-10 text-center text-sm text-u-muted"></div>
  <div id="grid" class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-4"></div>
</main>

<!-- Buy modal -->
<div id="modal" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4">
  <div class="absolute inset-0 bg-black/40" onclick="closeModal()"></div>
  <div class="modal-in relative bg-u-card rounded-2xl border border-u-line shadow-xl w-full max-w-xl max-h-[90vh] flex flex-col">
    <div class="px-6 py-4 border-b border-u-line flex items-center gap-3">
      <div id="mIcon"></div>
      <div class="min-w-0 flex-1"><p id="mName" class="font-semibold text-u-text truncate"></p><p id="mMeta" class="text-xs text-u-muted"></p></div>
      <button onclick="closeModal()" class="text-u-muted hover:text-u-text"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="px-6 py-4 overflow-y-auto scrollbar-thin flex-1">
            <p id="mDesc" class="hidden text-sm text-u-muted mb-4 whitespace-pre-line"></p>
<div class="flex gap-2 mb-4">
        <button id="tabPick" class="tab-btn flex-1 text-sm font-medium px-3 py-2 rounded-xl border">Choose specific</button>
        <button id="tabQty" class="tab-btn flex-1 text-sm font-medium px-3 py-2 rounded-xl border">Any, by quantity</button>
      </div>
      <div id="paneQty" class="hidden">
        <label class="text-xs font-semibold text-u-muted uppercase tracking-wider mb-2 block">Quantity (1–10)</label>
        <input id="qty" type="number" min="1" max="10" value="1" class="w-full border border-u-line rounded-xl px-4 py-3 text-sm bg-u-bg focus:outline-none focus:ring-2 focus:ring-blue-500/30">
      </div>
      <div id="panePick" class="space-y-2"></div>
    </div>
    <div class="px-6 py-4 border-t border-u-line flex items-center justify-between gap-3">
      <div><p class="text-xs text-u-muted">Total</p><p id="mTotal" class="font-display text-lg font-bold text-u-text">$0.00</p></div>
      <button id="buyBtn" class="inline-flex items-center gap-2 bg-gradient-to-r from-blue-500 to-indigo-600 hover:from-blue-400 hover:to-indigo-500 disabled:opacity-50 text-white text-sm font-semibold px-6 py-3 rounded-xl transition shadow-sm">
        <i class="bi bi-bag-check"></i> Buy now
      </button>
    </div>
  </div>
</div>

<?php include '../../components/client/_user_layout_foot.php'; ?>
<script>window.MP = { base: "<?php echo $domain; ?>", csrf: "<?php echo csrf_token(); ?>" };</script>
<script src="<?php echo $domain; ?>assets/js/marketplace.js"></script>
<script>
let products = [], current = null, mode = 'pick', unit = 0, picked = new Set();

async function load() {
  try {
    const r = await mpApi('accounts.php?action=products');
    products = r.data.filter(p => p.stock > 0);   // sold-out accounts are never shown
    document.getElementById('walletBal').textContent = usd(r.balance);
    const sel = document.getElementById('platformFilter');
    [...new Set(products.map(p => p.platform).filter(Boolean))].sort().forEach(p => sel.add(new Option(p, p)));
    render();
  } catch (e) { showEmpty(e.message); }
}
function showEmpty(m) { const el = document.getElementById('empty'); el.textContent = m; el.classList.remove('hidden'); document.getElementById('grid').innerHTML = ''; }
function render() {
  const q = document.getElementById('searchInput').value.toLowerCase(), pf = document.getElementById('platformFilter').value;
  const list = products.filter(p => (!pf || p.platform === pf) && p.name.toLowerCase().includes(q));
  if (!list.length) return showEmpty(products.length ? 'No accounts match your search.' : 'No accounts are in stock right now. Please check back soon.');
  document.getElementById('empty').classList.add('hidden');
  const grid = document.getElementById('grid'); grid.innerHTML = '';
  list.forEach(p => {
    const el = document.createElement('div');
    el.className = 'bg-u-card border border-u-line rounded-2xl shadow-sm flex flex-col';
    el.innerHTML = `
      <div class="px-5 pt-5 pb-4 flex items-center gap-3 border-b border-u-line">${platformIcon(p.platform)}
        <div class="min-w-0"><p class="text-sm font-semibold text-u-text truncate">${esc(p.name)}</p><p class="text-xs text-u-muted">${esc(p.platform || 'Account')}</p></div></div>
      <div class="px-5 py-4 flex items-end justify-between flex-1">
        <div><p class="text-xs text-u-muted">Each</p><p class="font-display text-xl font-bold text-u-text">${usd(p.price_usd)}</p></div>
        <span class="text-xs font-semibold px-2.5 py-1 rounded-full border bg-emerald-50 text-emerald-600 border-emerald-200">${p.stock} in stock</span></div>
      <div class="px-5 py-3 border-t border-u-line bg-u-surface/40">
        <button class="open w-full text-sm font-semibold px-4 py-2 rounded-xl border border-u-line text-u-text hover:bg-u-surface disabled:opacity-50 transition">View &amp; buy</button></div>`;
    el.querySelector('.open').onclick = () => openModal(p);
    grid.appendChild(el);
  });
}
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
async function openModal(p) {
  current = p; picked.clear();
  document.getElementById('mIcon').innerHTML = platformIcon(p.platform, 40);
  document.getElementById('mName').textContent = p.name; document.getElementById('mMeta').textContent = p.platform;
  document.getElementById('modal').classList.remove('hidden');
  const pane = document.getElementById('panePick'); pane.innerHTML = '<p class="text-sm text-u-muted">Loading stock…</p>';
  let startMode = 'pick';
  try {
    const r = await mpApi('accounts.php?action=stock&product_id=' + p.id); unit = r.unit_usd;
    const desc = document.getElementById('mDesc'); desc.textContent = r.description || ''; desc.classList.toggle('hidden', !r.description);
    const maxQty = Math.max(1, Math.min(10, r.available || 10));
    const q = document.getElementById('qty'); q.max = maxQty; if (+q.value > maxQty) q.value = maxQty;
    startMode = r.options.length ? 'pick' : 'qty';
    pane.innerHTML = r.options.length ? '' : `<p class="text-sm text-u-muted">${esc(r.note || 'No previews available for this product.')} Use “Any, by quantity”.</p>`;
    if (!r.options.length && r.note) { const b = document.createElement('button'); b.id = 'retryStock'; b.className = 'text-sm font-semibold text-blue-600'; b.textContent = 'Try previews again'; b.onclick = () => openModal(p); pane.appendChild(b); }
    r.options.forEach(o => {
      const pv = o.preview || {}, row = document.createElement('label');
      row.className = 'flex items-start gap-3 p-3 border border-u-line rounded-xl cursor-pointer hover:bg-u-surface/60';
      row.innerHTML = `<input type="checkbox" class="mt-1"><div class="min-w-0 flex-1 text-sm">${detailRows(o)}</div>`;
      row.querySelector('input').onchange = e => { e.target.checked ? picked.add(o.id) : picked.delete(o.id); total(); };
      pane.appendChild(row);
    });
  } catch (e) { pane.innerHTML = `<p class="text-sm text-rose-600">${esc(e.message)}</p>`; }
  setMode(startMode);
}
function setMode(m) {
  mode = m;
  document.getElementById('panePick').classList.toggle('hidden', m !== 'pick');
  document.getElementById('paneQty').classList.toggle('hidden', m !== 'qty');
  document.getElementById('tabPick').className = 'tab-btn flex-1 text-sm font-medium px-3 py-2 rounded-xl border ' + (m === 'pick' ? 'bg-blue-50 border-blue-200 text-blue-600' : 'border-u-line text-u-muted');
  document.getElementById('tabQty').className  = 'tab-btn flex-1 text-sm font-medium px-3 py-2 rounded-xl border ' + (m === 'qty' ? 'bg-blue-50 border-blue-200 text-blue-600' : 'border-u-line text-u-muted');
  total();
}
function count() { return mode === 'pick' ? picked.size : Math.min(10, Math.max(1, parseInt(document.getElementById('qty').value) || 1)); }
function total() { document.getElementById('mTotal').textContent = usd(count() * (unit || current.price_usd)); }
function closeModal() { document.getElementById('modal').classList.add('hidden'); }

document.getElementById('tabPick').onclick = () => setMode('pick');
document.getElementById('tabQty').onclick  = () => setMode('qty');
document.getElementById('qty').oninput = total;
document.getElementById('searchInput').oninput = render;
document.getElementById('platformFilter').onchange = render;
document.getElementById('buyBtn').onclick = async function () {
  if (mode === 'pick' && !picked.size) return mpToast('Select at least one account.', false);
  if (!confirm(`Buy ${count()} account(s) for ${document.getElementById('mTotal').textContent}?`)) return;
  this.disabled = true;
  try {
    const body = mode === 'pick' ? { product_id: current.id, inventory_item_ids: [...picked] } : { product_id: current.id, quantity: count() };
    const r = await mpApi('accounts.php?action=buy', { method: 'POST', body });
    window.location.href = './orders/?open=' + (r.public_id || r.order_id);
  } catch (e) { mpToast(e.message, false); this.disabled = false; }
};
load();
</script>
</body></html>
