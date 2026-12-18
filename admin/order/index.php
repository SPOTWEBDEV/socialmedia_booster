<?php
include_once '../../server/connection.php';
include_once '../../server/model.php';
include_once '../../server/auth/admin.php';
include_once '../../server/marketplace.php';

$pageTitle    = 'Orders';
$pageSubtitle = 'all orders placed on the platform';
$activeNav    = 'Orders';
include '../../components/admin/_layout_head.php';
?>

  <main class="flex-1 w-full px-6 py-6">

    <!-- ===== Order type tabs (Boosts / Accounts / Numbers) ===== -->
    <div class="flex gap-2 mb-5 border-b border-line" id="orderTabs">
      <button type="button" data-tab="boosts"   class="otab px-4 py-2.5 text-sm font-medium -mb-px border-b-2"><i class="bi bi-rocket-takeoff mr-1.5"></i>Boosts</button>
      <button type="button" data-tab="accounts" class="otab px-4 py-2.5 text-sm font-medium -mb-px border-b-2"><i class="bi bi-person-badge mr-1.5"></i>Accounts</button>
      <button type="button" data-tab="numbers"  class="otab px-4 py-2.5 text-sm font-medium -mb-px border-b-2"><i class="bi bi-phone mr-1.5"></i>Numbers</button>
    </div>

    <div id="tab-boosts">

    <div class="flex flex-wrap items-center justify-between gap-3 mb-6">
      <p class="text-sm text-slate-400">Boost, account and virtual number orders, newest first.</p>
    </div>

    <details class="mb-6 bg-card border border-line rounded-2xl">
      <summary class="cursor-pointer px-5 py-3 text-sm text-slate-300 flex items-center gap-2"><i class="bi bi-calculator text-blue-400"></i> How is the gain calculated?</summary>
      <div class="px-5 pb-5 text-sm text-slate-400 space-y-2.5 leading-relaxed">
        <p><b class="text-slate-200">Gain = what the customer paid &minus; what the supplier charged us.</b> It is worked out once, when the order is placed, and saved in <b class="text-slate-200">naira and dollars together</b> with that day's rate. It is never converted again, so a later change in the exchange rate cannot change an old order. A <b class="text-slate-200">~</b> means an estimate for an order placed before gain was tracked (dollars exact, naira at the back-fill rate).</p>
        <p><b class="text-slate-200">Boosting:</b> customer price = provider price + (quantity &divide; 1,000 &times; <i>Site order price</i>). The Site order price is in <b class="text-slate-200">US dollars per 1,000 units</b> (set on the dashboard). The gain is that site fee.</p>
        <p><b class="text-slate-200">Accounts:</b> customer price = the supplier's naira price + your markup %, rounded up to the next &#8358;10. The gain is price &minus; supplier cost, exact in naira.</p>
        <p><b class="text-slate-200">Virtual numbers:</b> customer price = SMS-Man's price (in dollars) + your markup %, never below the minimum price, rounded up to the next &#8358;10. A number only earns its gain when the code arrives; cancelled and expired numbers are refunded and earn nothing.</p>
        <p class="text-xs text-slate-500">The totals on the cards add up these stored figures. Full write-up: <code>docs/HOW_PROFIT_WORKS.md</code>.</p>
      </div>
    </details>

    <!-- Summary strip -->
    <div class="grid grid-cols-2 sm:grid-cols-5 gap-4 mb-6">
      <div class="bg-card border border-line rounded-2xl p-5">
        <p class="text-xs text-slate-500 mb-1">Total orders</p>
        <p id="statTotal" class="font-display text-2xl font-semibold text-white">0</p>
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
        <p class="text-xs text-slate-500 mb-1">Total revenue</p>
        <p id="statRevenue" class="font-display text-2xl font-semibold text-blue-400">$0.00</p>
      </div>
      <div class="bg-card border border-line rounded-2xl p-5">
        <p class="text-xs text-slate-500 mb-1">Total gain (stored)</p>
        <p id="statGain" class="font-display text-2xl font-semibold text-emerald-400">&#8358;0</p>
        <p id="statGainUsd" class="text-xs text-slate-500 font-mono mt-0.5">$0.00</p>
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
              <th class="px-3 py-3 font-medium">Gain</th>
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
          <p class="text-slate-300 font-medium">No orders match this search</p>
          <p class="text-slate-500 text-sm mt-1">Try a different search term or status filter.</p>
        </div>

        <div id="loadingState" class="flex flex-col items-center justify-center text-center py-20 px-6">
          <div class="w-8 h-8 rounded-full border-2 border-line border-t-blue-400 animate-spin mb-3"></div>
          <p class="text-slate-400 text-sm">Loading orders…</p>
        </div>
      </div>

      <div class="border-t border-line px-5 py-3 text-xs text-slate-500 font-mono" id="rowCount">
        Loading…
      </div>
    </section>
    </div><!-- /tab-boosts -->

    <!-- ===== Accounts tab ===== -->
    <div id="tab-accounts" class="hidden">
      <div class="grid grid-cols-2 sm:grid-cols-5 gap-4 mb-6">
        <div class="bg-card border border-line rounded-2xl p-5"><p class="text-xs text-slate-500 mb-1">Orders</p><p id="aStatTotal" class="font-display text-2xl font-semibold text-white">0</p></div>
        <div class="bg-card border border-line rounded-2xl p-5"><p class="text-xs text-slate-500 mb-1">Revenue</p><p id="aStatRev" class="font-display text-2xl font-semibold text-blue-400">$0.00</p></div>
        <div class="bg-card border border-line rounded-2xl p-5"><p class="text-xs text-slate-500 mb-1">Supplier cost (stored)</p><p id="aStatCost" class="font-display text-2xl font-semibold text-slate-300">$0.00</p></div>
        <div class="bg-card border border-line rounded-2xl p-5"><p class="text-xs text-slate-500 mb-1">Total gain (stored)</p><p id="aStatProfit" class="font-display text-2xl font-semibold text-emerald-400">&#8358;0</p><p id="aStatProfitUsd" class="text-xs text-slate-500 font-mono mt-0.5">$0.00</p></div>
        <div class="bg-card border border-line rounded-2xl p-5"><p class="text-xs text-slate-500 mb-1">Needs review</p><p id="aStatReview" class="font-display text-2xl font-semibold text-amber-400">0</p></div>
      </div>
      <section class="bg-card border border-line rounded-2xl overflow-hidden">
        <div class="p-5 border-b border-line flex flex-wrap gap-3">
          <input id="aSearch" type="search" placeholder="Search customer, product, order id" class="flex-1 min-w-[200px] bg-surface border border-line rounded-lg px-3 py-2 text-sm text-slate-200 placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-blue-500/50">
          <select id="aStatus" class="bg-surface border border-line rounded-lg px-3 py-2 text-sm text-slate-300"><option value="">All statuses</option><option>completed</option><option>pending</option><option>review</option><option>failed</option></select>
        </div>
        <div class="overflow-x-auto scrollbar-thin"><table class="w-full text-sm">
          <thead><tr class="border-b border-line text-left text-xs uppercase tracking-wider text-slate-500">
            <th class="px-5 py-3 font-medium font-mono">#</th><th class="px-3 py-3 font-medium">Customer</th><th class="px-3 py-3 font-medium">Product</th><th class="px-3 py-3 font-medium">Qty</th>
            <th class="px-3 py-3 font-medium">Paid / Cost</th><th class="px-3 py-3 font-medium">Gain</th><th class="px-3 py-3 font-medium">Status</th><th class="px-3 py-3 font-medium text-right">Action</th></tr></thead>
          <tbody id="aBody" class="divide-y divide-line"></tbody></table></div>
        <p id="aEmpty" class="hidden px-6 py-12 text-center text-sm text-slate-500">No account orders.</p>
      </section>
    </div>

    <!-- ===== Numbers tab ===== -->
    <div id="tab-numbers" class="hidden">
      <div class="grid grid-cols-2 sm:grid-cols-5 gap-4 mb-6">
        <div class="bg-card border border-line rounded-2xl p-5"><p class="text-xs text-slate-500 mb-1">Numbers requested</p><p id="nStatTotal" class="font-display text-2xl font-semibold text-white">0</p></div>
        <div class="bg-card border border-line rounded-2xl p-5"><p class="text-xs text-slate-500 mb-1">Waiting for SMS</p><p id="nStatActive" class="font-display text-2xl font-semibold text-emerald-400">0</p></div>
        <div class="bg-card border border-line rounded-2xl p-5"><p class="text-xs text-slate-500 mb-1">Revenue</p><p id="nStatRev" class="font-display text-2xl font-semibold text-blue-400">$0.00</p></div>
        <div class="bg-card border border-line rounded-2xl p-5"><p class="text-xs text-slate-500 mb-1">Codes delivered</p><p id="nStatSms" class="font-display text-2xl font-semibold text-slate-300">0</p></div>
        <div class="bg-card border border-line rounded-2xl p-5"><p class="text-xs text-slate-500 mb-1">Total gain (stored)</p><p id="nStatGain" class="font-display text-2xl font-semibold text-emerald-400">&#8358;0</p><p id="nStatGainUsd" class="text-xs text-slate-500 font-mono mt-0.5">$0.00</p></div>
      </div>
      <section class="bg-card border border-line rounded-2xl overflow-hidden">
        <div class="p-5 border-b border-line flex flex-wrap gap-3">
          <input id="nSearch" type="search" placeholder="Search customer or number" class="flex-1 min-w-[200px] bg-surface border border-line rounded-lg px-3 py-2 text-sm text-slate-200 placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-blue-500/50">
          <select id="nStatus" class="bg-surface border border-line rounded-lg px-3 py-2 text-sm text-slate-300"><option value="">All statuses</option><option>waiting</option><option>received</option><option>cancelled</option><option>expired</option></select>
        </div>
        <div class="overflow-x-auto scrollbar-thin"><table class="w-full text-sm">
          <thead><tr class="border-b border-line text-left text-xs uppercase tracking-wider text-slate-500">
            <th class="px-5 py-3 font-medium font-mono">#</th><th class="px-3 py-3 font-medium">Customer</th><th class="px-3 py-3 font-medium">Number / service</th><th class="px-3 py-3 font-medium">Paid / cost</th><th class="px-3 py-3 font-medium">Gain</th>
            <th class="px-3 py-3 font-medium">Status</th><th class="px-3 py-3 font-medium">Code</th><th class="px-3 py-3 font-medium text-right">Action</th></tr></thead>
          <tbody id="nBody" class="divide-y divide-line"></tbody></table></div>
        <p id="nEmpty" class="hidden px-6 py-12 text-center text-sm text-slate-500">No numbers yet.</p>
      </section>
    </div>
  </main>

  <!-- ===================== SLIDE-OVER: ORDER DETAIL ===================== -->
  <div id="panelOverlay" class="hidden fixed inset-0 z-50">
    <div class="absolute inset-0 bg-black/60" id="panelBackdrop"></div>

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

  <!-- ===== Slide-over for account order details ===== -->
  <div id="p2Overlay" class="hidden fixed inset-0 z-50">
    <div class="absolute inset-0 bg-black/60" id="p2Backdrop"></div>
    <aside id="p2Panel" class="absolute right-0 top-0 h-full w-full sm:w-[480px] bg-card border-l border-line flex flex-col" style="transform:translateX(100%);transition:transform .25s ease-out;">
      <div class="flex items-start justify-between gap-3 px-6 py-5 border-b border-line">
        <div class="min-w-0"><p class="text-xs text-slate-500 font-mono mb-1" id="p2Ref">—</p><h2 class="font-display font-semibold text-white text-base truncate" id="p2Title">—</h2></div>
        <button id="p2Close" class="w-8 h-8 rounded-lg hover:bg-surface flex items-center justify-center text-slate-400 hover:text-white"><i class="bi bi-x-lg"></i></button>
      </div>
      <div class="flex-1 overflow-y-auto scrollbar-thin px-6 py-5" id="p2Body"></div>
    </aside>
  </div>

<!-- Toast -->
<div id="toast" class="fixed bottom-6 right-6 z-50 hidden max-w-sm"></div>

<?php include '../../components/admin/_layout_foot.php'; ?>
<script src="<?php echo $domain; ?>assets/js/pager.js"></script>
<script>window.MP = { base: "<?php echo $domain; ?>", csrf: "<?php echo csrf_token(); ?>" };</script>
<script src="<?php echo $domain; ?>assets/js/marketplace.js"></script>

<script>
const domain = "<?php echo $domain ?>";

let orders = [];
let filteredOrders = [];
let pgTotal = 0, serverStats = {}, statsLoaded = false;
const pg = { page: 1 };
const pager = Pager.create({ target: 'rowCount', mount: 'before', theme: 'dark', onChange: p => { pg.page = p; loadOrders(); } });
let ordersLoaded = false;

// ===================================================
//  FETCH ORDERS
// ===================================================
function loadOrders() {
  document.getElementById("loadingState").classList.remove("hidden");
  document.getElementById("emptyState").classList.add("hidden");
  document.getElementById("tableBody").innerHTML = "";

  let formData = new FormData();
  formData.append("action", "fetchAllOrders");
  formData.append("page", pg.page);
  formData.append("per_page", 20);
  formData.append("q", document.getElementById("searchInput").value.trim());
  if (!statsLoaded) formData.append("stats", 1);

  fetch(domain + "server/api/orders.php", { method: "POST", body: formData })
    .then(res => res.json())
    .then(data => {
      if (data.success) {
        orders = data.data;
        filteredOrders = orders;
        pgTotal = data.total;
        if (data.stats) { serverStats = data.stats; statsLoaded = true; }
        pager.update(data);
        updateStats();
        applySort();
      }
    })
    .catch(err => console.error("API ERROR:", err))
    .finally(() => {
      ordersLoaded = true;
      document.getElementById("loadingState").classList.add("hidden");
    });
}

// ===================================================
//  STATS
// ===================================================
function updateStats() {
  // Total and revenue are counted by the server across ALL orders.
  // Completed / active come from the provider's live status, so they describe the orders on this page.
  const st = serverStats || {};
  document.getElementById("statTotal").textContent = Number(st.total || 0).toLocaleString();
  document.getElementById("statCompleted").textContent = orders.filter(o => (o.status || '').toLowerCase() === 'completed').length;
  document.getElementById("statActive").textContent = orders.filter(o => ['processing', 'pending'].includes((o.status || '').toLowerCase())).length;
  document.getElementById("statRevenue").textContent = '$' + (parseFloat(st.revenue) || 0).toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
  setGain("statGain", st.gain_ngn || 0, st.gain_usd || 0);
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
  const num = parseFloat(n) || 0;
  return '$' + num.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
}

// ===================================================
//  RENDER TABLE
// ===================================================
function renderTable() {
  const tbody = document.getElementById("tableBody");
  const emptyState = document.getElementById("emptyState");
  tbody.innerHTML = "";

  if (ordersLoaded && filteredOrders.length === 0) {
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
      <td class="px-3 py-3 font-mono text-slate-300">${escapeHtml(order.order_id)}</td>
      <td class="px-3 py-3">
        <div class="text-slate-200 max-w-xs truncate">${escapeHtml(order.social_url)}</div>
        <div class="text-xs text-slate-500">${escapeHtml(order.fullname)}</div>
      </td>
      <td class="px-3 py-3">
        <span class="inline-flex items-center gap-1.5 text-xs px-2 py-1 rounded-full ${meta.cls}">
          ${meta.label}
        </span>
      </td>
      <td class="px-3 py-3">
        <div class="text-slate-200 font-mono">${fmtMoney(order.order_price)}</div>
        <div class="text-xs text-slate-500 font-mono">${escapeHtml(order.created_at)}</div>
      </td>
      <td class="px-3 py-3">${gainHtml(order.gain_ngn, order.gain_usd, order.gain_estimated)}</td>
      <td class="px-3 py-3 text-right">
        <button class="inline-flex items-center gap-1.5 text-xs px-3 py-1.5 rounded-lg border border-line text-slate-300 hover:bg-surface hover:text-white transition">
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
    const haystack = `${o.order_id} ${o.social_url} ${o.fullname} ${o.status}`.toLowerCase();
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

  document.getElementById("panelOrderRef").textContent = `Order ${order.order_id}`;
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

  Object.keys(order).forEach(key => {
    if (KNOWN_FIELDS.has(key)) return;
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
//  ACCOUNTS + NUMBERS TABS (admin)
// ===================================================
(function () {
  const loaded = {}; let accData = [], numData = [];
  const cls = s => ({completed:'bg-emerald-500/15 text-emerald-400', active:'bg-emerald-500/15 text-emerald-400', pending:'bg-sky-500/15 text-sky-400',
    review:'bg-amber-500/15 text-amber-400', failed:'bg-rose-500/15 text-rose-400', expired:'bg-slate-500/15 text-slate-400', released:'bg-slate-500/15 text-slate-400', waiting:'bg-amber-500/15 text-amber-400', received:'bg-emerald-500/15 text-emerald-400', cancelled:'bg-slate-500/15 text-slate-400'}[s] || 'bg-slate-500/15 text-slate-400');
  const pill = s => `<span class="inline-flex text-xs px-2 py-1 rounded-full ${cls(s)}">${esc(s)}</span>`;
  const who = r => `<div class="text-slate-200">${esc(r.fullname || 'Deleted user')}</div><div class="text-xs text-slate-500">${esc(r.email || '')}</div>`;
  const api = (p, body) => mpApi('admin_marketplace.php?' + p, body ? { method: 'POST', body } : {});

  function showTab(t) {
    ['boosts','accounts','numbers'].forEach(k => document.getElementById('tab-' + k).classList.toggle('hidden', k !== t));
    document.querySelectorAll('.otab').forEach(b => {
      const on = b.dataset.tab === t;
      b.classList.toggle('border-blue-500', on); b.classList.toggle('text-blue-400', on);
      b.classList.toggle('border-transparent', !on); b.classList.toggle('text-slate-400', !on);
    });
    if (!loaded[t]) { loaded[t] = true; if (t === 'accounts') loadAccounts(); if (t === 'numbers') loadNumbers(); }
  }
  document.querySelectorAll('.otab').forEach(b => b.addEventListener('click', () => showTab(b.dataset.tab)));

  const ov = document.getElementById('p2Overlay'), pn = document.getElementById('p2Panel');
  function openP2(ref, title, html) {
    document.getElementById('p2Ref').textContent = ref; document.getElementById('p2Title').textContent = title;
    document.getElementById('p2Body').innerHTML = html; ov.classList.remove('hidden');
    requestAnimationFrame(() => pn.style.transform = 'translateX(0)');
  }
  function closeP2() { pn.style.transform = 'translateX(100%)'; setTimeout(() => ov.classList.add('hidden'), 250); }
  document.getElementById('p2Close').onclick = closeP2; document.getElementById('p2Backdrop').onclick = closeP2;
  const kv = (k, v) => `<div class="flex items-center justify-between gap-3 bg-surface border border-line rounded-lg px-3 py-2 mb-2"><span class="text-xs text-slate-500">${esc(k)}</span><span class="text-sm text-slate-200 font-mono truncate">${v}</span></div>`;

  // ---------- accounts ----------
  const aPg = { page: 1 }, nPg = { page: 1 }; let aStats = {}, nStats = {};
  const aPager = Pager.create({ target: 'aEmpty', mount: 'before', theme: 'dark', onChange: p => { aPg.page = p; loadAccounts(); } });
  const nPager = Pager.create({ target: 'nEmpty', mount: 'before', theme: 'dark', onChange: p => { nPg.page = p; loadNumbers(); } });
  async function loadAccounts() {
    try {
      const q = encodeURIComponent(document.getElementById('aSearch').value.trim()), st = encodeURIComponent(document.getElementById('aStatus').value);
      const r = await api(`action=accounts&page=${aPg.page}&per_page=25&q=${q}&status=${st}&stats=1`);
      accData = r.data; aStats = r.stats || aStats; aPager.update(r); renderAccounts();
    } catch (e) { mpToast(e.message, false); }
  }
  function renderAccounts() {
    const rows = accData;   // already filtered and paged by the server
    const rev = +aStats.revenue || 0, cost = +aStats.cost_usd || 0;
    document.getElementById('aStatTotal').textContent = (+aStats.orders || 0).toLocaleString(); document.getElementById('aStatRev').textContent = usd(rev);
    document.getElementById('aStatCost').textContent = usd(cost);
    if (aStats.gain_ngn !== undefined) setGain('aStatProfit', aStats.gain_ngn, aStats.gain_usd);
    else { document.getElementById('aStatProfit').textContent = usd(rev - cost) + ' (est.)'; document.getElementById('aStatProfitUsd').textContent = 'run migration 007'; }
    document.getElementById('aStatReview').textContent = (+aStats.review || 0).toLocaleString();
    document.getElementById('aEmpty').classList.toggle('hidden', rows.length > 0);
    const body = document.getElementById('aBody'); body.innerHTML = '';
    rows.forEach(r => {
      const tr = document.createElement('tr'); tr.className = 'hover:bg-surface/60 cursor-pointer';
      tr.innerHTML = `<td class="px-5 py-3 font-mono text-slate-500">#${r.id}<div class="text-[11px]">${esc(r.created_at)}</div></td><td class="px-3 py-3">${who(r)}</td>
        <td class="px-3 py-3"><div class="flex items-center gap-2">${platformIcon(r.platform, 30)}<span class="text-slate-200">${esc(r.product_name)}</span></div></td>
        <td class="px-3 py-3 text-slate-300">${r.quantity}</td>
        <td class="px-3 py-3 font-mono"><div class="text-slate-200">${usd(r.price_usd)}</div><div class="text-xs text-slate-500">cost ${usd(r.cost_usd)}</div></td>
        <td class="px-3 py-3">${r.status === 'completed' ? gainHtml(r.gain_ngn, r.gain_usd, r.gain_estimated) : '<span class="text-slate-600">&mdash;</span>'}</td>
        <td class="px-3 py-3">${pill(r.status)}</td>
        <td class="px-3 py-3 text-right"><span class="inline-flex items-center gap-1.5 text-xs px-3 py-1.5 rounded-lg border border-line text-slate-400"><i class="bi bi-eye"></i> View</span></td>`;
      tr.onclick = () => showAccount(r.id); body.appendChild(tr);
    });
  }
  async function showAccount(id) {
    openP2('Account order #' + id, 'Loading…', '<p class="text-sm text-slate-500">Loading…</p>');
    try {
      const { order: o } = await api('action=account&id=' + id);
      let h = kv('Status', pill(o.status)) + kv('Customer', esc(o.fullname || '—')) + kv('Email', esc(o.email || '—')) + kv('Quantity', o.quantity)
            + kv('Customer paid', usd(o.price_usd)) + kv('Supplier cost (est.)', usd(o.cost_usd)) + kv('Supplier order', esc(o.upstream_order_id || 'none')) + kv('Placed', esc(o.created_at));
      if (o.items.length) h += '<p class="text-xs font-semibold uppercase tracking-wider text-slate-500 mt-5 mb-2">Delivered accounts (credentials hidden)</p>' +
        o.items.map(i => `<div class="bg-surface border border-line rounded-lg px-3 py-2 mb-2 text-xs text-slate-300 break-all">${esc(i.public_data)}</div>`).join('');
      if (['pending', 'review'].includes(o.status)) h += `<div class="flex gap-2 mt-5">
          <button id="bSync" class="flex-1 text-sm font-semibold px-4 py-2 rounded-lg border border-line text-slate-200 hover:bg-surface">Check with supplier</button>
          <button id="bRefund" class="flex-1 text-sm font-semibold px-4 py-2 rounded-lg bg-rose-500/15 text-rose-400 hover:bg-rose-500/25">Refund customer</button></div>
          <p class="text-xs text-slate-500 mt-3">Review orders are ones where the supplier did not answer in time. Check the supplier dashboard first, then sync or refund.</p>`;
      openP2('Account order #' + o.id, o.product_name, h);
      const bs = document.getElementById('bSync'), br = document.getElementById('bRefund');
      if (bs) bs.onclick = async () => { try { const r = await api('action=sync_account', { id }); mpToast('Supplier says: ' + r.supplier_status); loadAccounts(); showAccount(id); } catch (e) { mpToast(e.message, false); } };
      if (br) br.onclick = async () => { if (!confirm('Refund ' + usd(o.price_usd) + ' to the customer and mark this order failed?')) return;
        try { await api('action=refund_account', { id }); mpToast('Refunded'); loadAccounts(); closeP2(); } catch (e) { mpToast(e.message, false); } };
    } catch (e) { openP2('Account order #' + id, 'Error', `<p class="text-sm text-rose-400">${esc(e.message)}</p>`); }
  }

  // ---------- numbers ----------
  async function loadNumbers() {
    try {
      const q = encodeURIComponent(document.getElementById('nSearch').value.trim()), st = encodeURIComponent(document.getElementById('nStatus').value);
      const r = await api(`action=numbers&page=${nPg.page}&per_page=25&q=${q}&status=${st}&stats=1`);
      numData = r.data; nStats = r.stats || nStats; nPager.update(r); renderNumbers();
    } catch (e) { mpToast(e.message, false); }
  }
  function renderNumbers() {
    const rows = numData;   // already filtered and paged by the server
    document.getElementById('nStatTotal').textContent = (+nStats.total || 0).toLocaleString();
    document.getElementById('nStatActive').textContent = (+nStats.active || 0).toLocaleString();
    document.getElementById('nStatRev').textContent = usd(+nStats.revenue || 0);
    document.getElementById('nStatSms').textContent = (+nStats.sms || 0).toLocaleString();
    setGain('nStatGain', nStats.gain_ngn || 0, nStats.gain_usd || 0);
    document.getElementById('nEmpty').classList.toggle('hidden', rows.length > 0);
    const body = document.getElementById('nBody'); body.innerHTML = '';
    rows.forEach(r => {
      const tr = document.createElement('tr'); tr.className = 'hover:bg-surface/60';
      tr.innerHTML = `<td class="px-5 py-3 font-mono text-slate-500">#${r.id}<div class="text-[11px]">${esc(r.created_at)}</div></td><td class="px-3 py-3">${who(r)}</td>
        <td class="px-3 py-3"><div class="font-mono text-slate-200">+${esc(r.phone_number)}</div><div class="text-xs text-slate-500">${esc(r.service_name)} · ${esc(r.country_name)}</div></td>
        <td class="px-3 py-3 font-mono"><div class="text-slate-200">${usd(r.price_usd)}</div><div class="text-xs text-slate-500">cost ${Number(r.cost_raw).toFixed(2)}</div></td>
        <td class="px-3 py-3">${r.status === 'received' ? gainHtml(r.gain_ngn, r.gain_usd, r.gain_estimated) : '<span class="text-slate-600">&mdash;</span>'}</td>
        <td class="px-3 py-3">${pill(r.status)}<div class="text-[11px] text-slate-500 font-mono mt-1">${esc(r.expires_at)}</div></td>
        <td class="px-3 py-3 text-slate-300">${+r.got_code ? '<span class="text-emerald-400">Delivered</span>' : '<span class="text-slate-500">None</span>'}</td>
        <td class="px-3 py-3 text-right">${r.status === 'waiting' ? '<button class="rel text-xs px-3 py-1.5 rounded-lg border border-line text-rose-400 hover:bg-rose-500/10">Cancel &amp; refund</button>' : ''}</td>`;
      const b = tr.querySelector('.rel');
      if (b) b.onclick = async () => { if (!confirm('Cancel +' + r.phone_number + ' with SMS-Man and refund ' + usd(r.price_usd) + ' to the customer?')) return;
        try { await api('action=cancel_number', { id: r.id }); mpToast('Cancelled and refunded'); loadNumbers(); } catch (e) { mpToast(e.message, false); } };
      body.appendChild(tr);
    });
  }
  // search/filter run on the server so they cover every page (debounced)
  const aReload = Pager.debounce(() => { aPg.page = 1; loadAccounts(); }, 350), nReload = Pager.debounce(() => { nPg.page = 1; loadNumbers(); }, 350);
  document.getElementById('aSearch').addEventListener('input', aReload); document.getElementById('aStatus').addEventListener('change', aReload);
  document.getElementById('nSearch').addEventListener('input', nReload); document.getElementById('nStatus').addEventListener('change', nReload);

  const want = new URLSearchParams(location.search).get('tab');
  showTab(['accounts', 'numbers'].includes(want) ? want : 'boosts');
})();
</script>

</body>
</html>



# File: booster/admin/payment/error_log

[11-Dec-2025 19:30:22 UTC] PHP Warning:  Undefined variable $status in /home/yahhhcom/boostyard.com/server/auth/user.php on line 55
[11-Dec-2025 19:30:26 UTC] PHP Warning:  Undefined variable $status in /home/yahhhcom/boostyard.com/server/auth/user.php on line 55
[11-Dec-2025 19:30:44 UTC] PHP Warning:  Undefined variable $status in /home/yahhhcom/boostyard.com/server/auth/user.php on line 55
[11-Dec-2025 20:31:45 UTC] PHP Warning:  Undefined variable $status in /home/yahhhcom/boostyard.com/server/auth/user.php on line 55
[12-Dec-2025 07:25:23 UTC] PHP Warning:  Undefined variable $status in /home/yahhhcom/boostyard.com/server/auth/user.php on line 55
[05-Mar-2026 13:39:55 UTC] PHP Fatal error:  Uncaught Error: Call to undefined function mysqli_connect() in /home/yahhhcom/boostyard.com/server/connection.php:51
Stack trace:
#0 /home/yahhhcom/boostyard.com/admin/payment/index.php(3): include_once()
#1 {main}
  thrown in /home/yahhhcom/boostyard.com/server/connection.php on line 51
[05-Mar-2026 13:41:25 UTC] PHP Fatal error:  Uncaught Error: Call to undefined function mysqli_connect() in /home/yahhhcom/boostyard.com/server/connection.php:51
Stack trace:
#0 /home/yahhhcom/boostyard.com/admin/payment/index.php(3): include_once()
#1 {main}
  thrown in /home/yahhhcom/boostyard.com/server/connection.php on line 51
[06-Mar-2026 07:46:09 UTC] PHP Fatal error:  Uncaught Error: Call to undefined function mysqli_connect() in /home/yahhhcom/boostyard.com/server/connection.php:51
Stack trace:
#0 /home/yahhhcom/boostyard.com/admin/payment/index.php(3): include_once()
#1 {main}
  thrown in /home/yahhhcom/boostyard.com/server/connection.php on line 51
[07-Mar-2026 10:38:23 UTC] PHP Fatal error:  Uncaught Error: Call to undefined function mysqli_connect() in /home/yahhhcom/boostyard.com/server/connection.php:51
Stack trace:
#0 /home/yahhhcom/boostyard.com/admin/payment/index.php(3): include_once()
#1 {main}
  thrown in /home/yahhhcom/boostyard.com/server/connection.php on line 51
[07-Mar-2026 12:33:23 UTC] PHP Fatal error:  Uncaught Error: Call to undefined function mysqli_connect() in /home/yahhhcom/boostyard.com/server/connection.php:51
Stack trace:
#0 /home/yahhhcom/boostyard.com/admin/payment/index.php(3): include_once()
#1 {main}
  thrown in /home/yahhhcom/boostyard.com/server/connection.php on line 51
[07-Mar-2026 19:04:38 UTC] PHP Fatal error:  Uncaught Error: Call to undefined function mysqli_connect() in /home/yahhhcom/boostyard.com/server/connection.php:51
Stack trace:
#0 /home/yahhhcom/boostyard.com/admin/payment/index.php(3): include_once()
#1 {main}
  thrown in /home/yahhhcom/boostyard.com/server/connection.php on line 51
[07-Mar-2026 19:04:41 UTC] PHP Fatal error:  Uncaught Error: Call to undefined function mysqli_connect() in /home/yahhhcom/boostyard.com/server/connection.php:51
Stack trace:
#0 /home/yahhhcom/boostyard.com/admin/payment/index.php(3): include_once()
#1 {main}
  thrown in /home/yahhhcom/boostyard.com/server/connection.php on line 51
[07-Mar-2026 19:56:42 UTC] PHP Fatal error:  Uncaught Error: Call to undefined function mysqli_connect() in /home/yahhhcom/boostyard.com/server/connection.php:51
Stack trace:
#0 /home/yahhhcom/boostyard.com/admin/payment/index.php(3): include_once()
#1 {main}
  thrown in /home/yahhhcom/boostyard.com/server/connection.php on line 51