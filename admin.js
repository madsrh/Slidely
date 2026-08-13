(function () {
  const DEFAULTS = { defaultDuration: 5, transitionDuration: 2, transitionType: 'fade', shuffle: false, maxItems: 200, location: '', theme: 'light' };
  const state = { playlist: [], config: Object.assign({}, DEFAULTS) };

  const listEl     = document.getElementById('list');
  const settingsEl = document.getElementById('settings');
  const dropzone   = document.getElementById('dropzone');
  const fileInput  = document.getElementById('fileInput');
  const saveState  = document.getElementById('saveState');
  const locLabel   = document.getElementById('locLabel');
  const noticeEl    = document.getElementById('notice');
  const settingsBtn   = document.getElementById('settingsBtn');
  const settingsModal = document.getElementById('settingsModal');

  const STATUS = { live: 'Vist nu', scheduled: 'Planlagt', off: 'Slået fra', ended: 'Udløbet' };

  function bound(date, time, isEnd) {
    if (!date) return null;
    const t = time || (isEnd ? '23:59' : '00:00');
    return new Date(date + 'T' + t + ':00');
  }
  function statusOf(it) {
    if (!it.enabled) return 'off';
    const now = new Date();
    const s = bound(it.start, it.startTime, false);
    const e = bound(it.end, it.endTime, true);
    if (e && now > e) return 'ended';
    if (s && now < s) return 'scheduled';
    return 'live';
  }
  function esc(s) {
    return String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  }
  function fmtSize(b) {
    if (!b && b !== 0) return '';
    if (b < 1024) return b + ' B';
    if (b < 1048576) return Math.round(b / 1024) + ' KB';
    return (b / 1048576).toFixed(1) + ' MB';
  }
  function fileExt(name) { const p = String(name).split('.'); return p.length > 1 ? p.pop().toUpperCase() : ''; }

  function applyTheme(theme) {
    const t = theme === 'dark' ? 'dark' : 'light';
    document.documentElement.classList.remove('theme-light', 'theme-dark');
    document.documentElement.classList.add('theme-' + t);
  }

  // ---- load state ---------------------------------------------------
  async function loadState() {
    try {
      const res = await fetch('admin.php?action=state', { headers: { Accept: 'application/json' } });
      if (res.status === 401) { location.reload(); return; }
      const data = await res.json();
      if (data.ok) {
        state.config = Object.assign({}, DEFAULTS, data.config || {});
        state.playlist = Array.isArray(data.playlist) ? data.playlist : [];
        applyTheme(state.config.theme);
        updateLocationLabel();
        renderNotice(data.writable === false);
        renderList();
        renderSettings();
      } else { showLoadError(); }
    } catch (e) { showLoadError(); }
  }
  function showLoadError() {
    listEl.innerHTML = '<div class="empty"><strong>Kunne ikke indlæse</strong>Prøv at genindlæse siden.</div>';
  }
  function renderNotice(show) {
    noticeEl.innerHTML = show
      ? '<div class="notice">Mappen er skrivebeskyttet — upload og gemte ændringer virker ikke. Giv webserveren skriverettigheder til mappen.</div>'
      : '';
  }
  function updateLocationLabel() {
    const l = (state.config.location || '').trim();
    locLabel.textContent = l ? '· ' + l : '';
    document.title = l ? 'Slidely · ' + l : 'Slidely';
  }

  // ---- autosave -----------------------------------------------------
  let saveTimer = null, saving = false, pending = false;
  const markSaved  = () => { saveState.textContent = 'Alt er gemt'; saveState.classList.remove('saving'); };
  const markSaving = () => { saveState.textContent = 'Gemmer…';     saveState.classList.add('saving'); };

  function scheduleSave() { markSaving(); clearTimeout(saveTimer); saveTimer = setTimeout(doSave, 500); }
  async function doSave() {
    if (saving) { pending = true; return; }
    saving = true;
    try {
      const res = await fetch('admin.php?action=save', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ playlist: state.playlist, config: state.config }),
      });
      if (res.status === 401) { location.reload(); return; }
      markSaved();
    } catch (e) { saveState.textContent = 'Kunne ikke gemme'; saveState.classList.add('saving'); }
    finally { saving = false; if (pending) { pending = false; scheduleSave(); } }
  }

  // ---- playlist -----------------------------------------------------
  function renderList() {
    listEl.innerHTML = '';
    if (!state.playlist.length) {
      const e = document.createElement('div');
      e.className = 'empty';
      e.innerHTML = '<strong>Ingen slides endnu</strong>Tilføj billeder eller en video for at komme i gang.';
      listEl.appendChild(e);
      return;
    }
    state.playlist.forEach(it => listEl.appendChild(buildRow(it)));
  }

  function buildRow(it) {
    const st = statusOf(it);
    const row = document.createElement('div');
    row.className = 'row st-' + st;
    row.dataset.file = it.file;

    const handle = document.createElement('div');
    handle.className = 'handle'; handle.textContent = '⋮⋮';
    handle.title = 'Træk for at flytte'; handle.setAttribute('draggable', 'true');
    handle.setAttribute('aria-label', 'Flyt slide');
    wireDrag(handle, row);

    const thumb = document.createElement('div');
    thumb.className = 'thumb';
    if (it.type === 'video') {
      const v = document.createElement('video');
      v.src = it.file + '#t=0.5'; v.muted = true; v.preload = 'metadata'; v.playsInline = true;
      thumb.appendChild(v);
      const b = document.createElement('span'); b.className = 'vbadge'; b.textContent = 'VIDEO';
      thumb.appendChild(b);
    } else {
      const img = document.createElement('img');
      img.src = it.file; img.alt = ''; img.loading = 'lazy';
      thumb.appendChild(img);
    }

    const meta = document.createElement('div');
    meta.className = 'meta';
    const bits = [(it.ext || fileExt(it.file)), fmtSize(it.size)].filter(Boolean).map(esc);
    meta.innerHTML =
      '<div class="name" title="' + esc(it.file) + '">' + esc(it.file) + '</div>' +
      '<div class="sub">' + (bits.length ? bits.join(' · ') + ' · ' : '') +
        '<span class="status"><span class="dot"></span>' + STATUS[st] + '</span></div>';

    const controls = document.createElement('div');
    controls.className = 'controls';

    // enable switch
    const swWrap = document.createElement('div');
    swWrap.className = 'field sw';
    const sw = document.createElement('label'); sw.className = 'switch';
    const cb = document.createElement('input'); cb.type = 'checkbox'; cb.checked = !!it.enabled; cb.title = 'Til / fra';
    cb.addEventListener('change', () => { it.enabled = cb.checked; refreshRowStatus(row, it); scheduleSave(); });
    const sl = document.createElement('span'); sl.className = 'slider';
    sw.append(cb, sl); swWrap.append(sw);

    const from = dateTimeField('Fra', it.start, it.startTime, (d, t) => { it.start = d; it.startTime = t; refreshRowStatus(row, it); scheduleSave(); });
    const to   = dateTimeField('Til', it.end,   it.endTime,   (d, t) => { it.end = d;   it.endTime = t;   refreshRowStatus(row, it); scheduleSave(); });

    controls.append(swWrap, from, to);

    if (it.type !== 'video') {
      const durWrap = document.createElement('div');
      durWrap.className = 'field dur';
      const durLab = document.createElement('label'); durLab.textContent = 'Sek';
      const dur = document.createElement('input');
      dur.type = 'number'; dur.min = '1'; dur.value = it.duration || '';
      dur.placeholder = String(state.config.defaultDuration || 5);
      dur.title = 'Varighed for dette slide';
      dur.addEventListener('change', () => { it.duration = Math.max(0, parseInt(dur.value || '0', 10)); scheduleSave(); });
      durWrap.append(durLab, dur);
      controls.append(durWrap);
    }

    const del = document.createElement('button');
    del.className = 'del'; del.textContent = '🗑'; del.title = 'Slet slide';
    del.setAttribute('aria-label', 'Slet ' + it.file);
    del.addEventListener('click', () => removeItem(it));
    controls.append(del);

    row.append(handle, thumb, meta, controls);
    return row;
  }

  function dateTimeField(label, dateVal, timeVal, onChange) {
    const wrap = document.createElement('div');
    wrap.className = 'field';
    const lab = document.createElement('label'); lab.textContent = label;
    const pair = document.createElement('div'); pair.className = 'pair';
    const d = document.createElement('input'); d.type = 'date'; d.value = dateVal || '';
    const t = document.createElement('input'); t.type = 'time'; t.value = timeVal || '';
    const fire = () => onChange(d.value, t.value);
    d.addEventListener('change', fire);
    t.addEventListener('change', fire);
    pair.append(d, t); wrap.append(lab, pair);
    return wrap;
  }

  function refreshRowStatus(row, it) {
    const st = statusOf(it);
    row.className = 'row st-' + st;
    const s = row.querySelector('.status');
    if (s) s.innerHTML = '<span class="dot"></span>' + STATUS[st];
  }

  // ---- drag reorder -------------------------------------------------
  let draggingRow = null;
  function wireDrag(handle, row) {
    handle.addEventListener('dragstart', e => {
      draggingRow = row; row.classList.add('dragging');
      e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', '');
      try { e.dataTransfer.setDragImage(row, 24, 24); } catch (_) {}
    });
    handle.addEventListener('dragend', () => { row.classList.remove('dragging'); draggingRow = null; commitOrder(); });
  }
  listEl.addEventListener('dragover', e => {
    if (!draggingRow) return;
    e.preventDefault();
    const after = afterElement(e.clientY);
    if (after == null) listEl.appendChild(draggingRow);
    else if (after !== draggingRow) listEl.insertBefore(draggingRow, after);
  });
  function afterElement(y) {
    const rows = [...listEl.querySelectorAll('.row:not(.dragging)')];
    let closest = { offset: -Infinity, el: null };
    for (const r of rows) {
      const box = r.getBoundingClientRect();
      const offset = y - box.top - box.height / 2;
      if (offset < 0 && offset > closest.offset) closest = { offset, el: r };
    }
    return closest.el;
  }
  function commitOrder() {
    const order = [...listEl.querySelectorAll('.row')].map(r => r.dataset.file);
    const byFile = Object.fromEntries(state.playlist.map(it => [it.file, it]));
    const next = order.map(f => byFile[f]).filter(Boolean);
    if (next.length === state.playlist.length) { state.playlist = next; scheduleSave(); }
  }

  // ---- delete / upload ---------------------------------------------
  async function removeItem(it) {
    if (!confirm('Slet "' + it.file + '"? Filen fjernes permanent.')) return;
    markSaving();
    try {
      const res = await fetch('admin.php?action=delete', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ file: it.file }),
      });
      if (res.status === 401) { location.reload(); return; }
      const data = await res.json();
      if (data.ok) { state.playlist = data.playlist; renderList(); }
      markSaved();
    } catch (e) { saveState.textContent = 'Kunne ikke slette'; }
  }

  async function uploadFiles(files) {
    if (!files || !files.length) return;
    const fd = new FormData();
    [...files].forEach(f => fd.append('files[]', f));
    dropzone.classList.add('uploading');
    dropzone.querySelector('strong').textContent = 'Uploader…';
    try {
      const res = await fetch('admin.php?action=upload', { method: 'POST', body: fd });
      if (res.status === 401) { location.reload(); return; }
      const data = await res.json();
      if (data.ok) {
        state.playlist = data.playlist; renderList();
        if (data.errors && data.errors.length) alert('Nogle filer blev ikke tilføjet:\n' + data.errors.join('\n'));
      }
    } catch (e) { alert('Upload mislykkedes.'); }
    finally {
      dropzone.classList.remove('uploading');
      dropzone.querySelector('strong').textContent = 'Tilføj billeder eller video';
    }
  }

  dropzone.addEventListener('click', () => fileInput.click());
  dropzone.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); fileInput.click(); } });
  fileInput.addEventListener('change', () => { uploadFiles(fileInput.files); fileInput.value = ''; });
  ['dragenter', 'dragover'].forEach(ev => dropzone.addEventListener(ev, e => { e.preventDefault(); dropzone.classList.add('over'); }));
  ['dragleave', 'drop'].forEach(ev => dropzone.addEventListener(ev, e => { e.preventDefault(); dropzone.classList.remove('over'); }));
  dropzone.addEventListener('drop', e => { if (e.dataTransfer.files.length) uploadFiles(e.dataTransfer.files); });

  // ---- settings modal ----------------------------------------------
  const openSettings  = () => { settingsModal.hidden = false; };
  const closeSettings = () => { settingsModal.hidden = true; };
  settingsBtn.addEventListener('click', openSettings);
  settingsModal.addEventListener('click', e => { if (e.target.dataset.close !== undefined) closeSettings(); });
  document.addEventListener('keydown', e => { if (e.key === 'Escape' && !settingsModal.hidden) closeSettings(); });

  function renderSettings() {
    settingsEl.innerHTML = '';
    addText('location',           'Placering', 'Navn på denne skærm, fx Reception');
    addThemeSwitch();
    addNumber('defaultDuration',    'Standard varighed', 'Sekunder pr. billede', 1);
    addNumber('transitionDuration', 'Overgang',          'Længde i sekunder',     0, 0.1);
    addSelect('transitionType',     'Overgangstype', [
      ['fade', 'Fade'], ['slide', 'Slide'], ['overexpose', 'Overeksponering'], ['random', 'Tilfældig'], ['none', 'Ingen'],
    ]);
    addSwitch('shuffle',            'Bland rækkefølge',  'Ignorér rækkefølgen ovenfor');
    addNumber('maxItems',           'Maks. antal slides', '', 1);
  }
  function setRow(labelHtml, stack) {
    const r = document.createElement('div'); r.className = 'set-row' + (stack ? ' stack' : '');
    const l = document.createElement('div'); l.className = 'lab'; l.innerHTML = labelHtml;
    r.appendChild(l); settingsEl.appendChild(r); return r;
  }
  function labelHtml(label, hint) { return esc(label) + (hint ? '<small>' + esc(hint) + '</small>' : ''); }
  function addText(key, label, hint) {
    const r = setRow(labelHtml(label, hint), true);
    const inp = document.createElement('input');
    inp.type = 'text'; inp.value = state.config[key] || ''; inp.maxLength = 60; inp.placeholder = 'fx Reception';
    inp.addEventListener('input', () => { state.config[key] = inp.value; updateLocationLabel(); });
    inp.addEventListener('change', scheduleSave);
    r.appendChild(inp);
  }
  function addThemeSwitch() {
    const r = setRow(labelHtml('Lyst tema', 'Slå fra for mørkt tema'));
    const sw = document.createElement('label'); sw.className = 'switch';
    const cb = document.createElement('input'); cb.type = 'checkbox'; cb.checked = state.config.theme !== 'dark';
    cb.addEventListener('change', () => {
      state.config.theme = cb.checked ? 'light' : 'dark';
      applyTheme(state.config.theme); scheduleSave();
    });
    const sl = document.createElement('span'); sl.className = 'slider';
    sw.append(cb, sl); r.appendChild(sw);
  }
  function addNumber(key, label, hint, min, step) {
    const r = setRow(labelHtml(label, hint));
    const inp = document.createElement('input');
    inp.type = 'number'; if (min != null) inp.min = min; if (step) inp.step = step;
    inp.value = state.config[key];
    inp.addEventListener('change', () => {
      let v = step ? parseFloat(inp.value) : parseInt(inp.value, 10);
      if (isNaN(v)) v = min != null ? min : 0;
      if (min != null) v = Math.max(min, v);
      state.config[key] = v; inp.value = v; scheduleSave();
      if (key === 'defaultDuration') renderList();
    });
    r.appendChild(inp);
  }
  function addSwitch(key, label, hint) {
    const r = setRow(labelHtml(label, hint));
    const sw = document.createElement('label'); sw.className = 'switch';
    const cb = document.createElement('input'); cb.type = 'checkbox'; cb.checked = !!state.config[key];
    cb.addEventListener('change', () => { state.config[key] = cb.checked; scheduleSave(); });
    const sl = document.createElement('span'); sl.className = 'slider';
    sw.append(cb, sl); r.appendChild(sw);
  }
  function addSelect(key, label, options) {
    const r = setRow(labelHtml(label, ''));
    const sel = document.createElement('select');
    options.forEach(([val, text]) => {
      const o = document.createElement('option'); o.value = val; o.textContent = text;
      if (state.config[key] === val) o.selected = true;
      sel.appendChild(o);
    });
    sel.addEventListener('change', () => { state.config[key] = sel.value; scheduleSave(); });
    r.appendChild(sel);
  }

  loadState();
})();
