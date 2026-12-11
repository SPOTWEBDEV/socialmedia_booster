// Shared pager for server-paged lists.
//   const pager = Pager.create({ target: 'rowCount', mount: 'before', theme: 'dark', onChange: page => load(page) });
//   pager.update(responseJson);    // reads total / page / per_page / pages
// Also: Pager.debounce(fn, ms)
(function () {
  const THEMES = {
    dark:  { bar: 'flex flex-wrap items-center justify-between gap-3 border-t border-line px-5 py-3 text-xs text-slate-400',
             btn: 'px-3 py-1.5 rounded-lg border border-line text-slate-300 hover:bg-surface hover:text-white transition disabled:opacity-40 disabled:cursor-not-allowed disabled:hover:bg-transparent',
             cur: 'font-mono text-slate-300' },
    light: { bar: 'flex flex-wrap items-center justify-between gap-3 px-5 py-3 text-xs text-u-muted',
             btn: 'px-3 py-1.5 rounded-lg border border-u-line text-u-text bg-u-card hover:bg-u-surface transition disabled:opacity-40 disabled:cursor-not-allowed disabled:hover:bg-u-card',
             cur: 'font-mono text-u-text' },
  };
  function create(opts) {
    const t = THEMES[opts.theme] || THEMES.dark;
    const target = typeof opts.target === 'string' ? document.getElementById(opts.target) : opts.target;
    if (!target) return { update() {} };
    const root = document.createElement('div');
    root.className = t.bar; root.style.display = 'none';
    target.insertAdjacentElement(opts.mount === 'before' ? 'beforebegin' : 'afterend', root);
    let cur = 1;
    function go(p) { if (p !== cur) opts.onChange(p); }
    function update(meta) {
      const total = +meta.total || 0, page = +meta.page || 1, per = +meta.per_page || 25, pages = +meta.pages || 1;
      cur = page;
      if (total === 0) { root.style.display = 'none'; return; }
      root.style.display = '';
      const from = (page - 1) * per + 1, to = Math.min(total, page * per);
      root.innerHTML = '<span>Showing <b class="' + t.cur + '">' + from + '–' + to + '</b> of <b class="' + t.cur + '">' + total.toLocaleString() + '</b></span>' +
        '<span class="flex items-center gap-2"><button type="button" data-d="-1" class="' + t.btn + '"' + (page <= 1 ? ' disabled' : '') + '>&larr; Prev</button>' +
        '<span class="' + t.cur + '">Page ' + page + ' / ' + pages + '</span>' +
        '<button type="button" data-d="1" class="' + t.btn + '"' + (page >= pages ? ' disabled' : '') + '>Next &rarr;</button></span>';
      root.querySelectorAll('button').forEach(b => b.addEventListener('click', () => go(page + parseInt(b.dataset.d, 10))));
    }
    return { update };
  }
  function debounce(fn, ms) { let h; return function () { const a = arguments, c = this; clearTimeout(h); h = setTimeout(() => fn.apply(c, a), ms || 350); }; }
  window.Pager = { create, debounce };
})();
