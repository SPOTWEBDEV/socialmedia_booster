<?php
include_once '../../../server/connection.php';
include_once '../../../server/model.php';
include_once '../../../server/auth/user.php';
include_once '../../../server/marketplace.php';

$pageTitle    = 'My Accounts';
$pageSubtitle = 'Accounts you have purchased';
$activeNav    = 'Buy Accounts';
include '../../../components/client/_user_layout_head.php';
?>
<main class="flex-1 w-full px-6 py-8">
  <div class="flex items-center gap-2 text-sm text-u-muted mb-6">
    <a href="../" class="hover:text-u-text">Buy accounts</a><i class="bi bi-chevron-right text-xs"></i><span class="text-u-text font-medium">My accounts</span>
  </div>
  <div class="grid lg:grid-cols-5 gap-4">
    <section class="lg:col-span-2 bg-u-card border border-u-line rounded-2xl overflow-hidden self-start">
      <div id="list" class="divide-y divide-u-line"></div>
    </section>
    <section id="detail" class="lg:col-span-3 bg-u-card border border-u-line rounded-2xl p-6 min-h-[200px]">
      <p class="text-sm text-u-muted">Select an order to see the login details.</p>
    </section>
  </div>
</main>
<?php include '../../../components/client/_user_layout_foot.php'; ?>
<script>window.MP = { base: "<?php echo $domain; ?>", csrf: "<?php echo csrf_token(); ?>" };</script>
<script src="<?php echo $domain; ?>assets/js/marketplace.js"></script>
<script src="<?php echo $domain; ?>assets/js/pager.js"></script>
<script>
const badge = s => ({completed:'bg-emerald-50 text-emerald-600 border-emerald-200', pending:'bg-amber-50 text-amber-600 border-amber-200',
  review:'bg-amber-50 text-amber-600 border-amber-200', failed:'bg-rose-50 text-rose-600 border-rose-200'}[s] || 'bg-slate-100 text-slate-500 border-slate-200');

const lpg = { page: 1 };
const lpager = Pager.create({ target: 'list', mount: 'after', theme: 'light', onChange: p => { lpg.page = p; loadList(); } });
async function loadList() {
  const list = document.getElementById('list');
  try {
    const r = await mpApi('accounts.php?action=orders&page=' + lpg.page);
    lpager.update(r);
    if (!r.data.length) { list.innerHTML = '<p class="p-6 text-sm text-u-muted">No purchases yet.</p>'; return; }
    list.innerHTML = '';
    r.data.forEach(o => {
      const b = document.createElement('button');
      b.className = 'w-full text-left px-5 py-4 flex items-center gap-3 hover:bg-u-surface/60 transition';
      b.innerHTML = `${platformIcon(o.platform, 38)}<div class="min-w-0 flex-1"><p class="text-sm font-semibold text-u-text truncate">${esc(o.product_name)}</p>
        <p class="text-xs text-u-muted">${esc(refOf(o))} · ${o.quantity} × · ${usd(o.price_usd)}</p></div>
        <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full border ${badge(o.status)}">${esc(o.status)}</span>`;
      b.onclick = () => openOrder(o.id); list.appendChild(b);
    });
  } catch (e) { list.innerHTML = `<p class="p-6 text-sm text-rose-600">${esc(e.message)}</p>`; }
}
async function openOrder(id) {
  const d = document.getElementById('detail'); d.innerHTML = '<p class="text-sm text-u-muted">Loading…</p>';
  try {
    const { order: o } = (await mpApi('accounts.php?action=order&id=' + id));
    let html = `<div class="flex items-center gap-3 mb-5">${platformIcon(o.platform)}<div><p class="font-semibold text-u-text">${esc(o.product_name)}</p>
      <p class="text-xs text-u-muted">Order ${refHtml(o)} · ${esc(o.created_at)}</p></div></div>`;
    if (o.status !== 'completed') {
      html += `<p class="text-sm text-u-muted">This order is <strong>${esc(o.status)}</strong>. Details appear here as soon as the supplier confirms. Refresh in a minute.
        If it stays like this for over 15 minutes, open a support ticket quoting order ${esc(refOf(o))}.</p>`;
    } else {
      html += '<p class="text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded-xl px-3 py-2 mb-4">Change the password and recovery details right after first login. Save these details now.</p>';
      o.items.forEach((it, i) => {
        html += `<div class="border border-u-line rounded-xl p-4 mb-3"><p class="text-xs text-u-muted mb-2">${esc(it.public_data)}</p>
          <div class="flex items-start gap-2"><code class="flex-1 break-all text-xs bg-u-surface rounded-lg px-3 py-2 font-mono" id="cred${i}">${esc(it.credential)}</code>
          <button class="copy shrink-0 text-xs font-semibold px-3 py-2 rounded-lg border border-u-line hover:bg-u-surface" data-i="${i}">Copy</button></div></div>`;
      });
    }
    d.innerHTML = html;
    d.querySelectorAll('.copy').forEach(b => b.onclick = () => mpCopy(document.getElementById('cred' + b.dataset.i).textContent));
  } catch (e) { d.innerHTML = `<p class="text-sm text-rose-600">${esc(e.message)}</p>`; }
}
loadList();
const openId = new URLSearchParams(location.search).get('open'); if (openId) openOrder(encodeURIComponent(openId));
</script>
</body></html>
