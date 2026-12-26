// Shared helpers for Accounts + Numbers pages. Expects window.MP = { base, csrf }.
const MP_ICONS = {
  facebook:['bi-facebook','#1877F2'], instagram:['bi-instagram','#E4405F'], twitter:['bi-twitter-x','#0F172A'],
  x:['bi-twitter-x','#0F172A'], tiktok:['bi-tiktok','#0F172A'], telegram:['bi-telegram','#27A7E7'],
  whatsapp:['bi-whatsapp','#25D366'], snapchat:['bi-snapchat','#F5C400'], youtube:['bi-youtube','#FF0000'],
  linkedin:['bi-linkedin','#0A66C2'], google:['bi-google','#EA4335'], gmail:['bi-envelope-at-fill','#EA4335'],
  discord:['bi-discord','#5865F2'], reddit:['bi-reddit','#FF4500'], pinterest:['bi-pinterest','#E60023'],
  spotify:['bi-spotify','#1DB954'], threads:['bi-threads','#0F172A'], twitch:['bi-twitch','#9146FF'],
  amazon:['bi-amazon','#FF9900'], microsoft:['bi-microsoft','#00A4EF'], apple:['bi-apple','#0F172A'],
};
function platformIcon(name, size) {
  const key = String(name || '').toLowerCase().replace(/[^a-z]/g, '');
  const hit = Object.keys(MP_ICONS).find(k => key.includes(k));
  const [cls, color] = hit ? MP_ICONS[hit] : ['bi-person-badge', '#64748B'];
  return `<span class="inline-flex items-center justify-center rounded-xl shrink-0" style="width:${size||44}px;height:${size||44}px;background:${color}1A;color:${color}"><i class="bi ${cls}" style="font-size:${Math.round((size||44)*0.5)}px"></i></span>`;
}
function esc(s) { return String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])); }
async function mpApi(path, opts = {}) {
  const o = { headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': MP.csrf }, ...opts };
  if (o.body && typeof o.body !== 'string') o.body = JSON.stringify(o.body);
  const r = await fetch(MP.base + 'server/api/' + path, o);
  const j = await r.json().catch(() => ({ success: false, message: 'Unexpected server response.' }));
  if (!j.success) throw new Error((j.message || 'Request failed') + (j.admin_detail ? '\n[Admin only] ' + j.admin_detail : '') + (j.ref ? ' (ref ' + j.ref + ')' : ''));
  return j;
}
function mpToast(msg, ok = true) {
  const t = document.createElement('div');
  t.className = 'toast-in fixed bottom-5 right-5 z-[60] max-w-sm px-4 py-3 rounded-xl text-sm shadow-lg border ' +
    (ok ? 'bg-emerald-50 border-emerald-200 text-emerald-700' : 'bg-rose-50 border-rose-200 text-rose-700');
  t.textContent = msg; document.body.appendChild(t); setTimeout(() => t.remove(), 4500);
}
function mpCopy(text) { navigator.clipboard.writeText(text).then(() => mpToast('Copied')); }
const usd = n => (typeof window.money === 'function') ? window.money(n) : '$' + Number(n).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });

// ---- Gain display for the admin tables and cards. Amounts are the STORED ones, shown as they were saved. ----
const ngnText = n => '\u20A6' + Math.abs(Number(n) || 0).toLocaleString('en-NG', { minimumFractionDigits: Math.abs(n) < 100 && n != 0 ? 2 : 0, maximumFractionDigits: Math.abs(n) < 100 && n != 0 ? 2 : 0 });
const usdText = u => '$' + Math.abs(Number(u) || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: Math.abs(u) < 1 && u != 0 ? 4 : 2 });
/** Table cell: naira on top, dollars below. "~" marks an estimate (back-filled for an order placed before gain was tracked). */
function gainHtml(ngn, usdAmt, estimated) {
  if (ngn === null || ngn === undefined || ngn === '') return '<span class="text-slate-600">&mdash;</span>';
  const neg = Number(ngn) < 0, est = Number(estimated) === 1, sign = (est ? '~' : '') + (neg ? '-' : '');
  return `<div class="font-mono ${neg ? 'text-rose-400' : 'text-emerald-400'}"${est ? ' title="Estimate: this order was placed before gain tracking began. Dollars are exact; naira uses the rate when it was back-filled."' : ''}>${sign}${ngnText(ngn)}</div><div class="text-xs text-slate-500 font-mono">${sign}${usdText(usdAmt)}</div>`;
}
/** Stat card: big naira figure plus a small dollar line underneath (elements idX and idXUsd). */
function setGain(id, ngn, usdAmt) {
  const a = document.getElementById(id), b = document.getElementById(id + 'Usd');
  if (a) a.textContent = ngnText(ngn); if (b) b.textContent = usdText(usdAmt);
}

// ---- Public order references (BST-/ACC-/NUM-...). The internal counter (1, 2, 3...) is predictable and is never shown. ----
const refOf = o => (o && o.public_id) ? o.public_id : (o && o.id ? '#' + o.id : '');
/** A reference with a small copy button, so a customer can quote it to support. */
function refHtml(o, cls) {
  const r = refOf(o);
  return `<span class="font-mono ${cls || ''}">${esc(r)}</span><button type="button" class="copy-ref ml-1.5 opacity-60 hover:opacity-100" data-ref="${esc(r)}" title="Copy this ID" aria-label="Copy order ID"><i class="bi bi-clipboard"></i></button>`;
}
// capture phase: a click on the copy icon must not also open the row's detail panel
document.addEventListener('click', e => { const b = e.target.closest && e.target.closest('.copy-ref'); if (b) { e.stopPropagation(); e.preventDefault(); mpCopy(b.dataset.ref); } }, true);
