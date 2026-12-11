<?php
include_once '../../server/connection.php';
include_once '../../server/model.php';
include_once '../../server/auth/admin.php';
include_once '../../server/paginate.php';

$flashError = '';

// =========================================================
//  SAVE REPLY  (sets status to 'replied' automatically)
// =========================================================
if (isset($_POST['save_reply'])) {
    $reply  = $_POST['reply'];
    $status = 'replied';
    $msg_id = (int) $_POST['msg_id'];

    $stmt = $connection->prepare("
        UPDATE support_messages
        SET reply = ?, status = ?
        WHERE id = ?
    ");
    $stmt->bind_param("ssi", $reply, $status, $msg_id);

    if ($stmt->execute()) {
        echo "<script>window.location.href = './?replied=$msg_id';</script>";
        exit;
    } else {
        $flashError = "Failed to save reply.";
    }
}

// =========================================================
//  DELETE REPLY
// =========================================================
if (isset($_POST['delete_reply'])) {
    $msg_id = (int) $_POST['msg_id'];

    $stmt = $connection->prepare("UPDATE support_messages SET reply = '' WHERE id = ?");
    $stmt->bind_param("i", $msg_id);

    if ($stmt->execute()) {
        echo "<script>window.location.href = './?deleted=$msg_id';</script>";
        exit;
    } else {
        $flashError = "Failed to delete reply.";
    }
}

// =========================================================
//  MANUAL STATUS UPDATE (used by the AJAX status dropdown-free
//  flow is intentionally NOT here per spec — status is reply-driven only)
// =========================================================

$pageTitle    = 'Support Tickets';
$pageSubtitle = 'customer messages · replies';
$activeNav    = 'Support';
include '../../components/admin/_layout_head.php';
?>

  <main class="flex-1 w-full px-6 py-6">

    <!-- Page header row -->
    <div class="flex flex-wrap items-center justify-between gap-3 mb-6">
      <p class="text-sm text-slate-400">Customer support messages and your replies. Includes messages sent through the public contact form, shown as <span class="text-slate-300 font-medium">Website Guest</span>.</p>
    </div>

    <!-- Summary strip -->
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-6">
      <div class="bg-card border border-line rounded-2xl p-5">
        <p class="text-xs text-slate-500 mb-1">Total tickets</p>
        <p id="statTotal" class="font-display text-2xl font-semibold text-white">0</p>
      </div>
      <div class="bg-card border border-line rounded-2xl p-5">
        <p class="text-xs text-slate-500 mb-1">Pending</p>
        <p id="statPending" class="font-display text-2xl font-semibold text-rose-400">0</p>
      </div>
      <div class="bg-card border border-line rounded-2xl p-5">
        <p class="text-xs text-slate-500 mb-1">In progress</p>
        <p id="statProgress" class="font-display text-2xl font-semibold text-sky-400">0</p>
      </div>
      <div class="bg-card border border-line rounded-2xl p-5">
        <p class="text-xs text-slate-500 mb-1">Replied / resolved</p>
        <p id="statDone" class="font-display text-2xl font-semibold text-emerald-400">0</p>
      </div>
    </div>

    <!-- Table card -->
    <section class="bg-card border border-line rounded-2xl overflow-hidden">

      <div class="p-5 border-b border-line flex flex-wrap items-center gap-3">
        <div class="relative flex-1 min-w-[200px]">
          <svg class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z" /></svg>
          <input id="searchInput" type="search" placeholder="Search name, email, or message"
            class="w-full bg-surface border border-line rounded-lg pl-9 pr-3 py-2 text-sm text-slate-200 placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-blue-500/50 focus:border-blue-500/50 transition" />
        </div>

        <select id="statusFilter" class="bg-surface border border-line rounded-lg px-3 py-2 text-sm text-slate-300 focus:outline-none focus:ring-2 focus:ring-blue-500/50">
          <option value="">All statuses</option>
          <option value="pending">Pending</option>
          <option value="inprogress">In progress</option>
          <option value="replied">Replied</option>
          <option value="resolved">Resolved</option>
        </select>

        <select id="sourceFilter" class="bg-surface border border-line rounded-lg px-3 py-2 text-sm text-slate-300 focus:outline-none focus:ring-2 focus:ring-blue-500/50">
          <option value="">All sources</option>
          <option value="user">Registered users</option>
          <option value="guest">Website contact form</option>
        </select>
      </div>

      <div class="overflow-x-auto scrollbar-thin">
        <table class="w-full text-sm">
          <thead>
            <tr class="border-b border-line text-left text-xs uppercase tracking-wider text-slate-500">
              <th class="px-5 py-3 font-medium font-mono">Ticket</th>
              <th class="px-3 py-3 font-medium">Customer</th>
              <th class="px-3 py-3 font-medium">Message preview</th>
              <th class="px-3 py-3 font-medium">Date</th>
              <th class="px-3 py-3 font-medium">Status</th>
              <th class="px-3 py-3 font-medium text-right">Action</th>
            </tr>
          </thead>
          <tbody id="tableBody" class="divide-y divide-line">
            <!-- rows injected by JS -->
          </tbody>
        </table>

        <div id="emptyState" class="hidden flex-col items-center justify-center text-center py-20 px-6">
          <div class="w-12 h-12 rounded-full bg-surface border border-line flex items-center justify-center mb-3 mx-auto">
            <i class="bi bi-headset text-lg text-slate-500"></i>
          </div>
          <p class="text-slate-300 font-medium">No tickets match this search</p>
          <p class="text-slate-500 text-sm mt-1">Try a different name, email, or status filter.</p>
        </div>
      </div>

      <div class="border-t border-line px-5 py-3 text-xs text-slate-500 font-mono" id="rowCount">
        0 tickets loaded
      </div>
    </section>
  </main>

  <!-- ===================== SLIDE-OVER: TICKET DETAIL + REPLY ===================== -->
  <div id="panelOverlay" class="hidden fixed inset-0 z-50">
    <div class="absolute inset-0 bg-black/60" id="panelBackdrop"></div>

    <aside id="ticketPanel" class="absolute right-0 top-0 h-full w-full sm:w-[480px] bg-card border-l border-line flex flex-col"
           style="transform: translateX(100%); transition: transform .25s ease-out;">

      <div class="flex items-start justify-between gap-3 px-6 py-5 border-b border-line">
        <div class="min-w-0">
          <p class="text-xs text-slate-500 font-mono mb-1" id="panelTicketId">Ticket #—</p>
          <h2 class="font-display font-semibold text-white text-base truncate" id="panelName">—</h2>
          <p class="text-xs text-slate-500 truncate" id="panelEmail">—</p>
        </div>
        <button id="closePanel" class="w-8 h-8 rounded-lg hover:bg-surface flex items-center justify-center text-slate-400 hover:text-white transition shrink-0">
          <i class="bi bi-x-lg"></i>
        </button>
      </div>

      <div class="flex-1 overflow-y-auto scrollbar-thin px-6 py-5 space-y-6">

        <div>
          <div class="flex items-center justify-between mb-2">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Status</p>
            <span id="panelStatusBadge" class="text-xs px-2 py-1 rounded-full"></span>
          </div>
          <p class="text-xs text-slate-500" id="panelDate">—</p>
        </div>

        <div>
          <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 mb-2">Customer message</p>
          <div class="bg-surface border border-line rounded-xl p-4 text-sm text-slate-200 leading-relaxed whitespace-pre-line" id="panelMessage">
            —
          </div>
        </div>

        <div id="panelExistingReplyWrap" class="hidden">
          <div class="flex items-center justify-between mb-2">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Current reply</p>
            <form method="POST" id="deleteReplyForm">
              <input type="hidden" name="msg_id" id="deleteReplyMsgId" value="">
              <button type="submit" name="delete_reply" class="text-xs text-rose-400 hover:text-rose-300 flex items-center gap-1 transition">
                <i class="bi bi-trash3"></i> Delete reply
              </button>
            </form>
          </div>
          <div class="bg-emerald-500/5 border border-emerald-500/20 rounded-xl p-4 text-sm text-slate-200 leading-relaxed whitespace-pre-line" id="panelExistingReply">
            —
          </div>
        </div>

        <form method="POST" id="replyForm">
          <input type="hidden" name="msg_id" id="replyMsgId" value="">
          <label class="text-xs font-semibold uppercase tracking-wider text-slate-500 mb-2 block">Write a reply</label>
          <textarea name="reply" id="replyTextarea" rows="5" placeholder="Type your response to the customer…"
            class="w-full bg-surface border border-line rounded-lg px-3 py-2.5 text-sm text-slate-100 placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-blue-500/50 focus:border-blue-500/50 transition resize-none"></textarea>
          <p class="text-xs text-slate-500 mt-1.5" id="replyHint">Saving sets this ticket's status to <span class="text-amber-400 font-medium">Replied</span> automatically.</p>
          <button type="submit" name="save_reply"
            class="mt-3 w-full bg-gradient-to-r from-blue-500 to-indigo-600 hover:from-blue-400 hover:to-indigo-500 text-white font-semibold text-sm py-2.5 rounded-lg transition flex items-center justify-center gap-2">
            <i class="bi bi-send"></i> Save reply
          </button>
        </form>

      </div>
    </aside>
  </div>

<!-- Toast -->
<div id="toast" class="fixed bottom-6 right-6 z-50 hidden max-w-sm"></div>

<?php include '../../components/admin/_layout_foot.php'; ?>
<script src="<?php echo $domain; ?>assets/js/pager.js"></script>

<script>
const domain = "<?php echo $domain ?>";

// Tickets are rendered server-side into JSON so we get one DB query,
// then all filtering/search/panel logic runs client-side.
//
// LEFT JOIN (not the original inner join) so tickets with no matching user —
// i.e. guest submissions from the public landing page contact form, where
// `user` is NULL — still show up here instead of silently disappearing.
let tickets = <?php
    // Paged on the server: 25 tickets per page, with search / status / source filters applied in SQL.
    [$page, $per, $off] = page_args(25, 100);
    $q       = api_arg('q');
    $fStatus = api_arg('status');
    $fSource = api_arg('source');

    $where = []; $types = ''; $params = [];
    if ($q !== '') {
        $like = like_arg($q);
        $where[] = '(users.fullname LIKE ? OR users.email LIKE ? OR support_messages.message LIKE ?)';
        $types .= 'sss'; array_push($params, $like, $like, $like);
    }
    if (in_array($fStatus, ['pending', 'inprogress', 'replied', 'resolved'], true)) { $where[] = 'support_messages.status = ?'; $types .= 's'; $params[] = $fStatus; }
    if ($fSource === 'guest') $where[] = 'support_messages.user IS NULL';
    if ($fSource === 'user')  $where[] = 'support_messages.user IS NOT NULL';
    $w = $where ? ' WHERE ' . implode(' AND ', $where) : '';

    $from  = ' FROM support_messages LEFT JOIN users ON users.id = support_messages.user';
    $total = db_count($connection, "SELECT COUNT(*)$from$w", $types, $params);
    $found = db_all($connection, "SELECT support_messages.*, users.fullname, users.email$from$w ORDER BY support_messages.id DESC LIMIT ? OFFSET ?",
                    $types . 'ii', array_merge($params, [$per, $off]));
    $pgMeta = page_meta($total, $page, $per);
    $ticketStats = db_one($connection, "SELECT COUNT(*) AS total, COALESCE(SUM(status='pending'),0) AS pending, COALESCE(SUM(status='inprogress'),0) AS inprogress,
                                               COALESCE(SUM(status IN ('replied','resolved')),0) AS done FROM support_messages");
    $rows = [];
    foreach ($found as $row) {
        $isGuest = empty($row['user']);
        $rows[] = [
            'id'        => (int) $row['id'],
            'fullname'  => $isGuest ? 'Website Guest' : $row['fullname'],
            'email'     => $isGuest ? '(via contact form)' : $row['email'],
            'message'   => $row['message'],
            'reply'     => $row['reply'],
            'status'    => $row['status'],
            'created_at'=> $row['created_at'],
            'isGuest'   => $isGuest,
        ];
    }
    echo json_encode($rows, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
?>;
const pgMeta = <?php echo json_encode($pgMeta); ?>;
const serverStats = <?php echo json_encode($ticketStats); ?>;
const initialFilters = <?php echo json_encode(['q' => $q, 'status' => $fStatus, 'source' => $fSource], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;

// Filters and paging are server-side, so they reload the page with the right query string.
function goTo(over) {
  const f = Object.assign({
    q: document.getElementById("searchInput").value.trim(),
    status: document.getElementById("statusFilter").value,
    source: document.getElementById("sourceFilter").value,
    page: 1
  }, over || {});
  const u = new URLSearchParams();
  Object.entries(f).forEach(([k, v]) => { if (v !== "" && !(k === "page" && +v === 1)) u.set(k, v); });
  window.location.search = u.toString();
}
const pager = Pager.create({ target: 'rowCount', mount: 'before', theme: 'dark', onChange: p => goTo({ page: p }) });
let filteredTickets = tickets;

// ===================================================
//  STATUS HELPERS
// ===================================================
function statusMeta(status) {
  switch ((status || '').toLowerCase()) {
    case 'pending':    return { label: 'Pending',     cls: 'bg-rose-500/15 text-rose-400' };
    case 'inprogress': return { label: 'In progress', cls: 'bg-sky-500/15 text-sky-400' };
    case 'resolved':   return { label: 'Resolved',    cls: 'bg-emerald-500/15 text-emerald-400' };
    case 'replied':    return { label: 'Replied',     cls: 'bg-amber-500/15 text-amber-400' };
    default:           return { label: 'Unknown',     cls: 'bg-slate-500/15 text-slate-400' };
  }
}

function escapeHtml(str) {
  const div = document.createElement("div");
  div.textContent = str ?? "";
  return div.innerHTML;
}

// ===================================================
//  TOAST
// ===================================================
let toastTimer = null;
function showToast(message, type = 'success') {
  const toast = document.getElementById('toast');
  const bg = type === 'error' ? 'bg-rose-600' : 'bg-emerald-600';
  const icon = type === 'error' ? 'bi-exclamation-circle-fill' : 'bi-check-circle-fill';

  toast.innerHTML = `
    <div class="${bg} text-white text-sm font-medium px-4 py-3 rounded-xl shadow-lg flex items-center gap-2">
      <i class="bi ${icon}"></i>
      <span>${escapeHtml(message)}</span>
    </div>
  `;
  toast.classList.remove('hidden');

  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => toast.classList.add('hidden'), 4000);
}

// ===================================================
//  STATS
// ===================================================
function updateStats() {
  document.getElementById("statTotal").textContent = Number(serverStats.total || 0).toLocaleString();
  document.getElementById("statPending").textContent = Number(serverStats.pending || 0).toLocaleString();
  document.getElementById("statProgress").textContent = Number(serverStats.inprogress || 0).toLocaleString();
  document.getElementById("statDone").textContent = Number(serverStats.done || 0).toLocaleString();
}

// ===================================================
//  RENDER TABLE
// ===================================================
function renderTable() {
  const tbody = document.getElementById("tableBody");
  const emptyState = document.getElementById("emptyState");
  tbody.innerHTML = "";

  if (filteredTickets.length === 0) {
    emptyState.classList.remove("hidden");
    emptyState.classList.add("flex");
  } else {
    emptyState.classList.add("hidden");
    emptyState.classList.remove("flex");
  }

  filteredTickets.forEach(t => {
    const meta = statusMeta(t.status);
    let preview = (t.message || '').slice(0, 50);
    if ((t.message || '').length > 50) preview += '…';

    const tr = document.createElement("tr");
    tr.className = "hover:bg-surface/60 transition-colors cursor-pointer";
    tr.addEventListener("click", () => openPanel(t.id));
    tr.innerHTML = `
      <td class="px-5 py-3 font-mono text-slate-500">#${t.id}</td>
      <td class="px-3 py-3">
        <div class="flex items-center gap-2">
          <div class="font-medium text-slate-200">${escapeHtml(t.fullname)}</div>
          ${t.isGuest ? '<span class="text-[10px] px-1.5 py-0.5 rounded-full bg-indigo-500/15 text-indigo-300">Guest</span>' : ''}
        </div>
        <div class="text-xs text-slate-500">${escapeHtml(t.email)}</div>
      </td>
      <td class="px-3 py-3 text-slate-400 max-w-xs truncate">${escapeHtml(preview)}</td>
      <td class="px-3 py-3 text-slate-400 text-xs font-mono">${escapeHtml(t.created_at)}</td>
      <td class="px-3 py-3">
        <span class="inline-flex items-center gap-1.5 text-xs px-2 py-1 rounded-full ${meta.cls}">
          ${meta.label}
        </span>
      </td>
      <td class="px-3 py-3 text-right">
        <button class="inline-flex items-center gap-1.5 text-xs px-3 py-1.5 rounded-lg border border-line text-slate-300 hover:bg-surface hover:text-white transition">
          <i class="bi bi-eye"></i> View
        </button>
      </td>
    `;
    tbody.appendChild(tr);
  });

  document.getElementById("rowCount").textContent = `${tickets.length} shown on this page · ${Number(pgMeta.total).toLocaleString()} match`;
}

// ===================================================
//  SEARCH + FILTER
// ===================================================
function applyFilters() {
  const term = document.getElementById("searchInput").value.toLowerCase().trim();
  const status = document.getElementById("statusFilter").value;
  const source = document.getElementById("sourceFilter").value;

  filteredTickets = tickets.filter(t => {
    const haystack = `${t.fullname} ${t.email} ${t.message}`.toLowerCase();
    const matchesTerm = !term || haystack.includes(term);
    const matchesStatus = !status || (t.status || '').toLowerCase() === status;
    const matchesSource = !source || (source === 'guest' ? t.isGuest : !t.isGuest);
    return matchesTerm && matchesStatus && matchesSource;
  });
  renderTable();
}

// Server-side filtering: reload with the new filters (search is debounced)
document.getElementById("searchInput").value = initialFilters.q;
document.getElementById("statusFilter").value = initialFilters.status;
document.getElementById("sourceFilter").value = initialFilters.source;
document.getElementById("searchInput").addEventListener("input", Pager.debounce(() => goTo({ page: 1 }), 600));
document.getElementById("statusFilter").addEventListener("change", () => goTo({ page: 1 }));
document.getElementById("sourceFilter").addEventListener("change", () => goTo({ page: 1 }));
pager.update(pgMeta);

// ===================================================
//  SLIDE-OVER PANEL
// ===================================================
const panelOverlay = document.getElementById("panelOverlay");
const ticketPanel = document.getElementById("ticketPanel");

function openPanel(id) {
  const t = tickets.find(x => x.id === id);
  if (!t) return;

  const meta = statusMeta(t.status);

  document.getElementById("panelTicketId").textContent = `Ticket #${t.id}`;
  document.getElementById("panelName").textContent = t.fullname;
  document.getElementById("panelEmail").textContent = t.email;
  document.getElementById("panelDate").textContent = t.created_at;
  document.getElementById("panelMessage").textContent = t.message;

  const badge = document.getElementById("panelStatusBadge");
  badge.textContent = meta.label;
  badge.className = `text-xs px-2 py-1 rounded-full ${meta.cls}`;

  const existingWrap = document.getElementById("panelExistingReplyWrap");
  if (t.reply && t.reply.trim() !== '') {
    existingWrap.classList.remove("hidden");
    document.getElementById("panelExistingReply").textContent = t.reply;
    document.getElementById("deleteReplyMsgId").value = t.id;
  } else {
    existingWrap.classList.add("hidden");
  }

  document.getElementById("replyMsgId").value = t.id;
  document.getElementById("replyTextarea").value = t.reply || '';

  const replyHint = document.getElementById("replyHint");
  if (t.isGuest) {
    replyHint.innerHTML = 'This came from the public contact form — there\'s no account to notify, so replies here are for your own record-keeping unless you follow up manually.';
  } else {
    replyHint.innerHTML = 'Saving sets this ticket\'s status to <span class="text-amber-400 font-medium">Replied</span> automatically.';
  }

  panelOverlay.classList.remove("hidden");
  requestAnimationFrame(() => { ticketPanel.style.transform = "translateX(0)"; });
}

function closePanel() {
  ticketPanel.style.transform = "translateX(100%)";
  setTimeout(() => panelOverlay.classList.add("hidden"), 250);
}

document.getElementById("closePanel").addEventListener("click", closePanel);
document.getElementById("panelBackdrop").addEventListener("click", closePanel);

// ===================================================
//  INIT
// ===================================================
updateStats();
renderTable();

<?php if (isset($_GET['replied'])): ?>
  showToast("Reply saved — ticket marked as Replied.", "success");
<?php endif; ?>
<?php if (isset($_GET['deleted'])): ?>
  showToast("Reply deleted.", "success");
<?php endif; ?>
<?php if (!empty($flashError)): ?>
  showToast(<?php echo json_encode($flashError); ?>, "error");
<?php endif; ?>
</script>

</body>
</html>