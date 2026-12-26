<?php
include_once '../../../server/connection.php';
include_once '../../../server/model.php';
include_once '../../../server/auth/user.php';
include_once '../../../server/marketplace.php';

$pageTitle    = 'Orders';
$pageSubtitle = 'boosts, accounts and virtual numbers';
$activeNav    = 'My Orders';
include '../../../components/client/_user_layout_head.php';
?>

  <main class="flex-1 w-full px-6 py-6">

    <!-- ===== Order type tabs (Boosts / Accounts / Numbers) ===== -->
    <div class="flex gap-2 mb-5 border-b border-u-line" id="orderTabs">
      <button type="button" data-tab="boosts"   class="otab px-4 py-2.5 text-sm font-medium -mb-px border-b-2"><i class="bi bi-rocket-takeoff mr-1.5"></i>Boosts</button>
      <button type="button" data-tab="accounts" class="otab px-4 py-2.5 text-sm font-medium -mb-px border-b-2"><i class="bi bi-person-badge mr-1.5"></i>Accounts</button>
      <button type="button" data-tab="numbers"  class="otab px-4 py-2.5 text-sm font-medium -mb-px border-b-2"><i class="bi bi-phone mr-1.5"></i>Numbers</button>
    </div>

    <div id="tab-boosts">

    <div class="flex flex-wrap items-center justify-between gap-3 mb-6">
      <p class="text-sm text-slate-400">Everything you have ordered, newest first.</p>
    </div>

    <!-- Summary strip -->
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-6">
      <div class="bg-card border border-line rounded-2xl p-5">
        <p class="text-xs text-slate-500 mb-1">Total orders</p>
        <p id="statTotal" class="font-display text-2xl font-semibold text-black">0</p>
      </div>
      <div class="bg-card border border-line rounded-2xl p-5">
        <p class="text-xs text-slate-500 mb-1">Completed (this page)</p>
        <p id="statCompleted" class="font-display text-2xl font-semibold text-emerald-400">0</p>
      </div>
      <div class="bg-card border border-line rounded-2xl p-5">
        <p class="text-xs text-slate-500 mb-1">Processing / Pending (this page)</p>
        <p id="statActive" class="font-display text-2xl font-semibold text-amber-400">0</p>
      </div>
      <div class="bg-card border border-line rounded-2xl p-5">
        <p class="text-xs text-slate-500 mb-1">Total spent</p>
        <p id="statRevenue" class="font-display text-2xl font-semibold text-blue-400">$0.00</p>
      </div>
    </div>

    <!-- Table card -->
    <section class="bg-card border border-line rounded-2xl overflow-hidden">

      <div class="p-5 border-b border-line flex flex-wrap items-center gap-3">
        <div class="relative flex-1 min-w-[200px]">
          <svg class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z" /></svg>
          <input id="searchInput" type="search" placeholder="Search order ID, link, name, or status"
            class="w-full bg-surface border border-line rounded-lg pl-9 pr-3 py-2 text-sm text-slate-200 placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-blue-500/50 focus:border-blue-500/50 transition" />
        </div>

        <select id="statusFilter" class="bg-surface border border-line rounded-lg px-3 py-2 text-sm text-slate-300 focus:outline-none focus:ring-2 focus:ring-blue-500/50">
          <option value="">All statuses</option>
          <option value="completed">Completed</option>
          <option value="processing">Processing</option>
          <option value="pending">Pending</option>
          <option value="canceled">Canceled</option>
        </select>

        <select id="sortSelect" class="bg-surface border border-line rounded-lg px-3 py-2 text-sm text-slate-300 focus:outline-none focus:ring-2 focus:ring-blue-500/50">
          <option value="date">Sort: Date</option>
          <option value="order_id">Sort: Order ID</option>
          <option value="price">Sort: Amount</option>
        </select>
      </div>

      <div class="overflow-x-auto scrollbar-thin">
        <table class="w-full text-sm">
          <thead>
            <tr class="border-b border-line text-left text-xs uppercase tracking-wider text-slate-500">
              <th class="px-5 py-3 font-medium font-mono">#</th>
              <th class="px-3 py-3 font-medium">Order ID</th>
              <th class="px-3 py-3 font-medium">Link / Customer</th>
              <th class="px-3 py-3 font-medium">Status</th>
              <th class="px-3 py-3 font-medium">Amount paid</th>
              <th class="px-3 py-3 font-medium text-right">Action</th>
            </tr>
          </thead>
          <tbody id="tableBody" class="divide-y divide-line">
            <!-- rows injected by JS -->
          </tbody>
        </table>

        <div id="emptyState" class="hidden flex-col items-center justify-center text-center py-20 px-6">
          <div class="w-12 h-12 rounded-full bg-surface border border-line flex items-center justify-center mb-3 mx-auto">
            <i class="bi bi-bag text-lg text-slate-500"></i>
          </div>
          <p class="text-black font-medium">No orders match this search</p>
          <p class="text-slate-500 text-sm mt-1">Try a different search term or status filter.</p>
        </div>
      </div>

      <div class="border-t border-line px-5 py-3 text-xs text-slate-500 font-mono" id="rowCount">
        0 orders loaded
      </div>
    </section>
    </div><!-- /tab-boosts -->

    <!-- ===== Accounts tab ===== -->
    <div id="tab-accounts" class="hidden">
      <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <p class="text-sm text-u-muted">Accounts you bought. Open one to see the login details.</p>
        <a href="<?php echo $domain; ?>user/accounts/" class="inline-flex items-center gap-2 bg-gradient-to-r from-blue-500 to-indigo-600 text-white text-sm font-semibold px-4 py-2 rounded-xl"><i class="bi bi-plus-lg"></i> Buy accounts</a>
      </div>
      <section class="bg-u-card border border-u-line rounded-2xl overflow-hidden">
        <div class="overflow-x-auto"><table class="w-full text-sm">
          <thead><tr class="border-b border-u-line text-left text-xs uppercase tracking-wider text-u-muted">
            <th class="px-5 py-3 font-medium">Order</th><th class="px-3 py-3 font-medium">Account</th><th class="px-3 py-3 font-medium">Qty</th>
            <th class="px-3 py-3 font-medium">Paid</th><th class="px-3 py-3 font-medium">Status</th><th class="px-3 py-3 font-medium text-right">Action</th></tr></thead>
          <tbody id="accBody" class="divide-y divide-u-line"></tbody></table></div>
        <p id="accEmpty" class="hidden px-6 py-12 text-center text-sm text-u-muted">No account purchases yet.</p>
      </section>
    </div>

    <!-- ===== Numbers tab ===== -->
    <div id="tab-numbers" class="hidden">
      <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <p class="text-sm text-u-muted">Numbers you have requested. Open one to see its code.</p>
        <a href="<?php echo $domain; ?>user/numbers/" class="inline-flex items-center gap-2 bg-gradient-to-r from-blue-500 to-indigo-600 text-white text-sm font-semibold px-4 py-2 rounded-xl"><i class="bi bi-plus-lg"></i> Get a number</a>
      </div>
      <section class="bg-u-card border border-u-line rounded-2xl overflow-hidden">
        <div class="overflow-x-auto"><table class="w-full text-sm">
          <thead><tr class="border-b border-u-line text-left text-xs uppercase tracking-wider text-u-muted">
            <th class="px-5 py-3 font-medium">Number</th><th class="px-3 py-3 font-medium">Service</th><th class="px-3 py-3 font-medium">Status</th>
            <th class="px-3 py-3 font-medium">Paid</th><th class="px-3 py-3 font-medium text-right">Action</th></tr></thead>
          <tbody id="numBody" class="divide-y divide-u-line"></tbody></table></div>
        <p id="numEmpty" class="hidden px-6 py-12 text-center text-sm text-u-muted">No numbers yet.</p>
      </section>
    </div>
  </main>

  <!-- ===================== SLIDE-OVER: ORDER DETAIL ===================== -->
  <div id="panelOverlay" class="hidden fixed inset-0 z-50">
    <div class="absolute inset-0 bg-black" id="panelBackdrop"></div>

    <aside id="orderPanel" class="absolute right-0 top-0 h-full w-full sm:w-[480px] bg-card border-l border-line flex flex-col"
           style="transform: translateX(100%); transition: transform .25s ease-out;">

      <div class="flex items-start justify-between gap-3 px-6 py-5 border-b border-line">
        <div class="min-w-0">
          <p class="text-xs text-slate-500 font-mono mb-1" id="panelOrderRef">Order —</p>
          <h2 class="font-display font-semibold text-white text-base truncate" id="panelCustomer">—</h2>
        </div>
        <button id="closePanel" class="w-8 h-8 rounded-lg hover:bg-surface flex items-center justify-center text-slate-400 hover:text-white transition shrink-0">
          <i class="bi bi-x-lg"></i>
        </button>
      </div>

      <div class="flex-1 overflow-y-auto scrollbar-thin px-6 py-5 space-y-6">

        <div class="grid grid-cols-2 gap-3">
          <div class="bg-surface border border-line rounded-xl p-4">
            <p class="text-xs text-slate-500 mb-1">Amount paid</p>
            <p class="font-display text-lg font-semibold text-emerald-400" id="panelAmount">$0.00</p>
          </div>
          <div class="bg-surface border border-line rounded-xl p-4">
            <p class="text-xs text-slate-500 mb-1">Status</p>
            <span id="panelStatusBadge" class="inline-flex items-center gap-1.5 text-xs px-2 py-1 rounded-full mt-0.5"></span>
          </div>
        </div>

        <div class="text-xs text-slate-500" id="panelDate">Placed —</div>

        <div class="border-t border-line pt-5">
          <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 mb-2">Link / target</p>
          <div class="bg-surface border border-line rounded-xl p-4 text-sm text-slate-200 break-all" id="panelLink">
            —
          </div>
        </div>

        <div id="panelExtraWrap" class="border-t border-line pt-5 hidden">
          <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 mb-2">Additional details</p>
          <div id="panelExtra" class="space-y-2 text-sm text-slate-300"></div>
        </div>

      </div>
    </aside>
  </div>

  <!-- ===== Slide-over for account / number details ===== -->
  <div id="p2Overlay" class="hidden fixed inset-0 z-50">
    <div class="absolute inset-0 bg-black/40" id="p2Backdrop"></div>
    <aside id="p2Panel" class="absolute right-0 top-0 h-full w-full sm:w-[480px] bg-u-card border-l border-u-line flex flex-col" style="transform:translateX(100%);transition:transform .25s ease-out;">
      <div class="flex items-start justify-between gap-3 px-6 py-5 border-b border-u-line">
        <div class="min-w-0"><p class="text-xs text-u-muted font-mono mb-1" id="p2Ref">—</p><h2 class="font-display font-semibold text-u-text text-base truncate" id="p2Title">—</h2></div>
        <button id="p2Close" class="w-8 h-8 rounded-lg hover:bg-u-surface flex items-center justify-center text-u-muted"><i class="bi bi-x-lg"></i></button>
      </div>
      <div class="flex-1 overflow-y-auto scrollbar-thin px-6 py-5" id="p2Body"></div>
    </aside>
  </div>

<!-- Toast -->
<div id="toast" class="fixed bottom-6 right-6 z-50 hidden max-w-sm"></div>

<?php include '../../../components/client/_user_layout_foot.php'; ?>
<script src="<?php echo $domain; ?>assets/js/pager.js"></script>
<script>window.MP = { base: "<?php echo $domain; ?>", csrf: "<?php echo csrf_token(); ?>" };</script>
<script src="<?php echo $domain; ?>assets/js/marketplace.js"></script>

<script>
const domain = "<?php echo $domain ?>";

let orders = [];
let filteredOrders = [];
let pgTotal = 0, userSpent = 0;
const pg = { page: 1 };
const pager = Pager.create({ target: 'rowCount', mount: 'before', theme: 'light', onChange: p => { pg.page = p; loadOrders(); } });

// ===================================================
//  FETCH ORDERS
// ===================================================
function loadOrders() {
  let formData = new FormData();
  formData.append("action", "fetchUserOrders");
  formData.append("page", pg.page);
  formData.append("per_page", 20);
  formData.append("stats", 1);
  formData.append("q", document.getElementById("searchInput").value.trim());

  fetch(domain + "server/api/orders.php", { method: "POST", body: formData })
    .then(res => res.json())
    .then(data => {
      if (data.success) {
        orders = data.data;
        filteredOrders = orders;
        pgTotal = data.total;
        if (data.stats) userSpent = parseFloat(data.stats.revenue) || 0;
        pager.update(data);
        updateStats();
        applySort();
      }
    })
    .catch(err => console.error("API ERROR:", err));
}

// ===================================================
//  STATS
// ===================================================
function updateStats() {
  document.getElementById("statTotal").textContent = pgTotal.toLocaleString();
  document.getElementById("statCompleted").textContent = orders.filter(o => (o.status || '').toLowerCase() === 'completed').length;
  document.getElementById("statActive").textContent = orders.filter(o => ['processing', 'pending'].includes((o.status || '').toLowerCase())).length;
  document.getElementById("statRevenue").textContent = fmtMoney(userSpent);
}

function statusMeta(status) {
  switch ((status || '').toLowerCase()) {
    case 'completed':  return { label: 'Completed',  cls: 'bg-emerald-500/15 text-emerald-400' };
    case 'processing': return { label: 'Processing', cls: 'bg-amber-500/15 text-amber-400' };
    case 'pending':    return { label: 'Pending',     cls: 'bg-sky-500/15 text-sky-400' };
    case 'canceled':   return { label: 'Canceled',    cls: 'bg-rose-500/15 text-rose-400' };
    default:           return { label: status || 'Unknown', cls: 'bg-slate-500/15 text-slate-400' };
  }
}

function escapeHtml(str) {
  const div = document.createElement("div");
  div.textContent = str ?? "";
  return div.innerHTML;
}

function fmtMoney(n) {
  return money(parseFloat(n) || 0);   // follows the customer's display currency (NGN or USD)
}

// ===================================================
//  RENDER TABLE
// ===================================================
function renderTable() {
  const tbody = document.getElementById("tableBody");
  const emptyState = document.getElementById("emptyState");
  tbody.innerHTML = "";

  if (filteredOrders.length === 0) {
    emptyState.classList.remove("hidden");
    emptyState.classList.add("flex");
  } else {
    emptyState.classList.add("hidden");
    emptyState.classList.remove("flex");
  }

  filteredOrders.forEach((order, index) => {
    const meta = statusMeta(order.status);
    const tr = document.createElement("tr");
    tr.className = "hover:bg-surface/60 transition-colors cursor-pointer";
    tr.addEventListener("click", () => openPanel(order));
    tr.innerHTML = `
      <td class="px-5 py-3 font-mono text-slate-500">#${index + 1}</td>
      <td class="px-3 py-3 font-mono text-slate-500">${escapeHtml(order.public_id || order.order_id)}<button type="button" class="copy-ref ml-1.5 opacity-60 hover:opacity-100" data-ref="${escapeHtml(order.public_id || order.order_id)}" title="Copy this ID" aria-label="Copy order ID"><i class="bi bi-clipboard"></i></button></td>
      <td class="px-3 py-3">
        <div class="text-slate-500 max-w-xs truncate">${escapeHtml(order.social_url)}</div>
        <div class="text-xs text-slate-500">${escapeHtml(order.fullname)}</div>
      </td>
      <td class="px-3 py-3">
        <span class="inline-flex items-center gap-1.5 text-xs px-2 py-1 rounded-full ${meta.cls}">
          ${meta.label}
        </span>
      </td>
      <td class="px-3 py-3">
        <div class="text-slate-500 font-mono">${fmtMoney(order.order_price)}</div>
        <div class="text-xs text-slate-500 font-mono">${escapeHtml(order.created_at)}</div>
      </td>
      <td class="px-3 py-3 text-right">
        <button class="inline-flex items-center gap-1.5 text-xs px-3 py-1.5 rounded-lg border border-line text-slate-500 hover:bg-surface hover:text-white transition">
          <i class="bi bi-eye"></i> View
        </button>
      </td>
    `;
    tbody.appendChild(tr);
  });

  document.getElementById("rowCount").textContent = `${orders.length} shown on this page · ${pgTotal.toLocaleString()} match`;
}

// ===================================================
//  SEARCH + FILTER + SORT
// ===================================================
function applyFilters() {
  const term = document.getElementById("searchInput").value.toLowerCase().trim();
  const status = document.getElementById("statusFilter").value;

  filteredOrders = orders.filter(o => {
    const haystack = `${o.public_id || ''} ${o.order_id} ${o.social_url} ${o.fullname} ${o.status}`.toLowerCase();
    const matchesTerm = !term || haystack.includes(term);
    const matchesStatus = !status || (o.status || '').toLowerCase() === status;
    return matchesTerm && matchesStatus;
  });
  applySort();
}

function applySort() {
  const field = document.getElementById("sortSelect").value;
  filteredOrders.sort((a, b) => {
    if (field === "order_id") return String(a.order_id).localeCompare(String(b.order_id));
    if (field === "price") return parseFloat(b.order_price) - parseFloat(a.order_price);
    return new Date(b.created_at) - new Date(a.created_at);
  });
  renderTable();
}

document.getElementById("searchInput").addEventListener("input", applyFilters);
document.getElementById("statusFilter").addEventListener("change", applyFilters);
document.getElementById("searchInput").addEventListener("input", Pager.debounce(() => { pg.page = 1; loadOrders(); }, 350));
document.getElementById("sortSelect").addEventListener("change", applySort);

// ===================================================
//  SLIDE-OVER PANEL
// ===================================================
const panelOverlay = document.getElementById("panelOverlay");
const orderPanel = document.getElementById("orderPanel");

// Fields already shown in the main summary — anything else on the order
// object gets surfaced automatically in "Additional details" below.
const KNOWN_FIELDS = new Set(['order_id', 'social_url', 'fullname', 'status', 'order_price', 'created_at', 'user', 'id']);

function prettifyKey(key) {
  return key.replace(/_/g, ' ').replace(/\b\w/g, c => c.toUpperCase());
}

function openPanel(order) {
  const meta = statusMeta(order.status);

  document.getElementById("panelOrderRef").textContent = `Order ${order.public_id || order.order_id}`;
  document.getElementById("panelCustomer").textContent = order.fullname || '—';
  document.getElementById("panelAmount").textContent = fmtMoney(order.order_price);
  document.getElementById("panelDate").textContent = `Placed ${order.created_at}`;
  document.getElementById("panelLink").textContent = order.social_url || '—';

  const badge = document.getElementById("panelStatusBadge");
  badge.textContent = meta.label;
  badge.className = `inline-flex items-center gap-1.5 text-xs px-2 py-1 rounded-full mt-0.5 ${meta.cls}`;

  // Surface any extra fields the API returns beyond the known set,
  // so this panel stays correct even if more order data gets added later.
  const extraWrap = document.getElementById("panelExtraWrap");
  const extraEl = document.getElementById("panelExtra");
  extraEl.innerHTML = "";
  let hasExtra = false;

  // charge api , currncy Api , charge => i don't want to display this in the extra details section, so we will skip these fields
  const SKIP_FIELDS = new Set(['charge', 'currency', 'charge_api' , 'charge Api' , 'charge api']);
  Object.keys(order).forEach(key => {
    if (KNOWN_FIELDS.has(key)) return;
    if (SKIP_FIELDS.has(key)) return;
    const value = order[key];
    if (value === null || value === undefined || value === '') return;
    hasExtra = true;
    const row = document.createElement("div");
    row.className = "flex items-center justify-between gap-3 bg-surface border border-line rounded-lg px-3 py-2";
    row.innerHTML = `
      <span class="text-xs text-slate-500">${escapeHtml(prettifyKey(key))}</span>
      <span class="text-sm text-slate-200 font-mono truncate">${escapeHtml(value)}</span>
    `;
    extraEl.appendChild(row);
  });

  extraWrap.classList.toggle("hidden", !hasExtra);

  panelOverlay.classList.remove("hidden");
  requestAnimationFrame(() => { orderPanel.style.transform = "translateX(0)"; });
}

function closePanel() {
  orderPanel.style.transform = "translateX(100%)";
  setTimeout(() => panelOverlay.classList.add("hidden"), 250);
}

document.getElementById("closePanel").addEventListener("click", closePanel);
document.getElementById("panelBackdrop").addEventListener("click", closePanel);

// ===================================================
//  INIT
// ===================================================
loadOrders();
</script>

<script>
// ===================================================
//  ACCOUNTS + NUMBERS TABS
// ===================================================
(function () {
  const loaded = {};
  const badgeCls = s => ({completed:'bg-emerald-50 text-emerald-600', active:'bg-emerald-50 text-emerald-600',
    pending:'bg-amber-50 text-amber-600', review:'bg-amber-50 text-amber-600',
    failed:'bg-rose-50 text-rose-600', expired:'bg-slate-100 text-slate-500', released:'bg-slate-100 text-slate-500', waiting:'bg-amber-50 text-amber-600', received:'bg-emerald-50 text-emerald-600', cancelled:'bg-slate-100 text-slate-500'}[s] || 'bg-slate-100 text-slate-500');
  const pill = s => `<span class="inline-flex text-xs px-2 py-1 rounded-full ${badgeCls(s)}">${esc(s)}</span>`;

  function showTab(t) {
    ['boosts','accounts','numbers'].forEach(k => document.getElementById('tab-' + k).classList.toggle('hidden', k !== t));
    document.querySelectorAll('.otab').forEach(b => {
      const on = b.dataset.tab === t;
      b.classList.toggle('border-blue-500', on); b.classList.toggle('text-blue-600', on);
      b.classList.toggle('border-transparent', !on); b.classList.toggle('text-u-muted', !on);
    });
    if (!loaded[t]) { loaded[t] = true; if (t === 'accounts') loadAccounts(); if (t === 'numbers') loadNumbers(); }
  }
  document.querySelectorAll('.otab').forEach(b => b.addEventListener('click', () => showTab(b.dataset.tab)));

  // slide-over
  const ov = document.getElementById('p2Overlay'), pn = document.getElementById('p2Panel');
  function openP2(ref, title, html) {
    document.getElementById('p2Ref').textContent = ref; document.getElementById('p2Title').textContent = title;
    document.getElementById('p2Body').innerHTML = html; ov.classList.remove('hidden');
    requestAnimationFrame(() => pn.style.transform = 'translateX(0)');
  }
  function closeP2() { pn.style.transform = 'translateX(100%)'; setTimeout(() => ov.classList.add('hidden'), 250); }
  document.getElementById('p2Close').onclick = closeP2; document.getElementById('p2Backdrop').onclick = closeP2;
  const kv = (k, v) => `<div class="flex items-center justify-between gap-3 bg-u-surface border border-u-line rounded-lg px-3 py-2 mb-2"><span class="text-xs text-u-muted">${esc(k)}</span><span class="text-sm text-u-text font-mono truncate">${v}</span></div>`;

  const accPg = { page: 1 };
  const accPager = Pager.create({ target: 'accEmpty', mount: 'before', theme: 'light', onChange: p => { accPg.page = p; loadAccounts(); } });
  async function loadAccounts() {
    const body = document.getElementById('accBody'); body.innerHTML = '';
    try {
      const r = await mpApi('accounts.php?action=orders&page=' + accPg.page);
      accPager.update(r);
      document.getElementById('accEmpty').classList.toggle('hidden', r.data.length > 0);
      r.data.forEach(o => {
        const tr = document.createElement('tr'); tr.className = 'hover:bg-u-surface/60 cursor-pointer';
        tr.innerHTML = `<td class="px-5 py-3 text-u-muted">${refHtml(o)}<div class="text-[11px]">${esc(o.created_at)}</div></td>
          <td class="px-3 py-3"><div class="flex items-center gap-2">${platformIcon(o.platform, 32)}<span class="text-u-text">${esc(o.product_name)}</span></div></td>
          <td class="px-3 py-3 text-u-text">${o.quantity}</td><td class="px-3 py-3 font-mono text-u-text">${usd(o.price_usd)}</td>
          <td class="px-3 py-3">${pill(o.status)}</td>
          <td class="px-3 py-3 text-right"><span class="inline-flex items-center gap-1.5 text-xs px-3 py-1.5 rounded-lg border border-u-line text-u-muted"><i class="bi bi-eye"></i> View</span></td>`;
        tr.onclick = () => showAccount(o.id); body.appendChild(tr);
      });
    } catch (e) { mpToast(e.message, false); }
  }
  async function showAccount(id) {
    openP2('Account order', 'Loading…', '<p class="text-sm text-u-muted">Loading…</p>');
    try {
      const { order: o } = await mpApi('accounts.php?action=order&id=' + id);
      let h = kv('Status', pill(o.status).replace(/font-mono/g, '')) + kv('Paid', usd(o.price_usd)) + kv('Placed', esc(o.created_at));
      if (o.status !== 'completed') {
        h += `<p class="text-sm text-u-muted mt-4">This order is ${esc(o.status)}. Login details appear as soon as the supplier confirms. If it stays like this for over 15 minutes, open a support ticket with order ${esc(refOf(o))}.</p>`;
      } else {
        h += '<p class="text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded-xl px-3 py-2 my-4">Change the password and recovery details after your first login.</p>';
        o.items.forEach((it, i) => h += `<div class="border border-u-line rounded-xl p-4 mb-3"><p class="text-xs text-u-muted mb-2">${esc(it.public_data)}</p>
          <div class="flex items-start gap-2"><code id="c${i}" class="flex-1 break-all text-xs bg-u-surface rounded-lg px-3 py-2 font-mono">${esc(it.credential)}</code>
          <button data-i="${i}" class="cpy shrink-0 text-xs font-semibold px-3 py-2 rounded-lg border border-u-line hover:bg-u-surface">Copy</button></div></div>`);
      }
      openP2('Account order ' + refOf(o), o.product_name, h);
      document.querySelectorAll('#p2Body .cpy').forEach(b => b.onclick = () => mpCopy(document.getElementById('c' + b.dataset.i).textContent));
    } catch (e) { openP2('Account order', 'Error', `<p class="text-sm text-rose-600">${esc(e.message)}</p>`); }
  }

  const numPg = { page: 1 };
  const numPager = Pager.create({ target: 'numEmpty', mount: 'before', theme: 'light', onChange: p => { numPg.page = p; loadNumbers(); } });
  async function loadNumbers() {
    const body = document.getElementById('numBody'); body.innerHTML = '';
    try {
      const r = await mpApi('numbers.php?action=mine&page=' + numPg.page);
      numPager.update(r);
      document.getElementById('numEmpty').classList.toggle('hidden', r.data.length > 0);
      r.data.forEach(n => {
        const tr = document.createElement('tr'); tr.className = 'hover:bg-u-surface/60 cursor-pointer';
        tr.innerHTML = `<td class="px-5 py-3 font-mono text-u-text">+${esc(n.phone_number)}<div class="text-[11px] text-u-muted">${refHtml(n)} · ${esc(n.created_at)}</div></td>
          <td class="px-3 py-3"><div class="flex items-center gap-2">${platformIcon(n.service_name, 30)}<span class="text-u-text">${esc(n.service_name)}</span></div><div class="text-[11px] text-u-muted">${esc(n.country_name)}</div></td>
          <td class="px-3 py-3">${pill(n.status)}</td><td class="px-3 py-3 font-mono text-u-text">${usd(n.price_usd)}</td>
          <td class="px-3 py-3 text-right"><span class="inline-flex items-center gap-1.5 text-xs px-3 py-1.5 rounded-lg border border-u-line text-u-muted"><i class="bi bi-chat-text"></i> View</span></td>`;
        tr.onclick = () => showNumber(n); body.appendChild(tr);
      });
    } catch (e) { mpToast(e.message, false); }
  }
  function showNumber(n) {
    let h = kv('Status', pill(n.status)) + kv('Service', esc(n.service_name)) + kv('Country', esc(n.country_name)) + kv('Paid', usd(n.price_usd)) + kv('Requested', esc(n.created_at));
    if (n.sms_code) h += `<div class="flex items-center justify-between gap-3 bg-emerald-50 border border-emerald-200 rounded-xl px-4 py-3 mt-4"><span class="font-mono text-2xl font-bold tracking-widest text-emerald-700">${esc(n.sms_code)}</span><button class="text-xs font-semibold px-3 py-1.5 rounded-lg border border-emerald-300 text-emerald-700" onclick="mpCopy('${esc(n.sms_code)}')">Copy</button></div>`;
    else if (n.status === 'waiting') h += `<p class="text-sm text-u-muted mt-4">Still waiting for the SMS.</p><a href="${MP.base}user/numbers/" class="inline-flex mt-2 text-sm font-semibold text-blue-600">Open the live page</a>`;
    else h += '<p class="text-sm text-u-muted mt-4">No code arrived for this number and your wallet was refunded.</p>';
    openP2('Number ' + refOf(n), '+' + n.phone_number, h);
  }

  const want = new URLSearchParams(location.search).get('tab');
  showTab(['accounts', 'numbers'].includes(want) ? want : 'boosts');
})();
</script>

</body>
</html>