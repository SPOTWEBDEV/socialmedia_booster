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
  if (!j.success) throw new Error(j.message || 'Request failed');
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
