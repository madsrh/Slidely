(function () {
  const slides   = window.SLIDES   || [];
  const settings = window.SETTINGS || {};
  const container = document.getElementById('slideshow');

  const transitionSec = settings.transition != null ? settings.transition : 2;
  const chosen = ['fade', 'slide', 'overexpose', 'none', 'random'].includes(settings.transitionType) ? settings.transitionType : 'fade';
  const RANDOM_POOL = ['fade', 'slide', 'overexpose'];   // random never picks "none"
  const maxItems = settings.maxItems > 0 ? settings.maxItems : slides.length;

  document.documentElement.style.setProperty('--transition-duration', transitionSec + 's');

  let transitionMs = 0;
  function applyMode() {
    const m = chosen === 'random' ? RANDOM_POOL[Math.floor(Math.random() * RANDOM_POOL.length)] : chosen;
    container.classList.remove('mode-fade', 'mode-slide', 'mode-overexpose', 'mode-none');
    container.classList.add('mode-' + m);
    transitionMs = m === 'none' ? 0 : transitionSec * 1000;
  }

  // Fixed play order (shuffled once so membership can change without reshuffling).
  let order = slides.slice();
  if (settings.shuffle) {
    for (let i = order.length - 1; i > 0; i--) {
      const j = Math.floor(Math.random() * (i + 1));
      [order[i], order[j]] = [order[j], order[i]];
    }
  }

  let current = null;        // { el, slide }
  let dwellTimer = null;

  // ---- schedule: is this slide inside its date+time window now? ----
  function bound(date, time, isEnd) {
    if (!date) return null;
    const t = time || (isEnd ? '23:59:59' : '00:00:00');
    return new Date(date + 'T' + (t.length === 5 ? t + (isEnd ? ':59' : ':00') : t));
  }
  function inWindow(s, now) {
    const start = bound(s.start, s.startTime, false);
    const end   = bound(s.end,   s.endTime,   true);
    if (start && now < start) return false;
    if (end   && now > end)   return false;
    return true;
  }
  function activeList() {
    const now = new Date();
    return order.filter(s => inWindow(s, now)).slice(0, maxItems);
  }

  // ---- element construction ----------------------------------------
  function buildSlide(slide, eager) {
    if (slide.type === 'video') {
      const v = document.createElement('video');
      v.className = 'slide';
      v.src = slide.src;
      v.muted = true; v.setAttribute('muted', '');
      v.playsInline = true; v.setAttribute('playsinline', '');
      v.preload = 'auto';
      return v;
    }
    const pic = document.createElement('picture');
    pic.className = 'slide';
    if (slide.webp) {
      const src = document.createElement('source');
      src.srcset = slide.webp; src.type = 'image/webp';
      pic.appendChild(src);
    }
    const img = document.createElement('img');
    img.src = slide.src; img.alt = '';
    img.loading = eager ? 'eager' : 'lazy';
    img.decoding = 'async';
    pic.appendChild(img);
    return pic;
  }
  function whenReady(el, slide, cb) {
    if (slide.type === 'video') {
      if (el.readyState >= 3) { cb(); return; }
      el.addEventListener('canplay', cb, { once: true });
      setTimeout(cb, 4000);
    } else {
      const img = el.querySelector('img');
      if (img.complete) { cb(); return; }
      img.addEventListener('load', cb, { once: true });
      img.addEventListener('error', cb, { once: true });
    }
  }

  // ---- transition to a given slide ---------------------------------
  function transitionTo(slide, eager) {
    applyMode();                                // pick fade/slide/overexpose/none (random each time)
    const el = buildSlide(slide, eager);
    container.appendChild(el);
    whenReady(el, slide, () => {
      void el.offsetWidth;                      // force reflow so the animation runs
      el.classList.add('active');

      const out = current;
      if (out) {
        out.el.classList.remove('active');
        out.el.classList.add('exit');
        setTimeout(() => {
          if (out.el.tagName === 'VIDEO') { try { out.el.pause(); } catch (e) {} }
          if (out.el.parentNode) container.removeChild(out.el);
        }, transitionMs);
      }
      current = { el, slide };
      dwell(slide, el);
    });
  }

  // ---- how long the current slide stays ----------------------------
  function dwell(slide, el) {
    clearTimeout(dwellTimer);
    if (slide.type === 'video') {
      el.loop = false;
      const p = el.play();
      if (p && p.catch) p.catch(() => {});
      el.onended = () => advance();
    } else {
      const dur = slide.duration > 0 ? slide.duration : 5;
      dwellTimer = setTimeout(advance, dur * 1000);
    }
  }

  // ---- move to the next in-window slide ----------------------------
  function advance() {
    const list = activeList();
    if (!list.length) { current = null; clearTimeout(dwellTimer); return; }

    // Only one slide and it's already showing: hold it, don't refade.
    if (list.length === 1 && current && current.slide.src === list[0].src) {
      if (current.el.tagName === 'VIDEO') { current.el.loop = true; }
      else { const d = list[0].duration > 0 ? list[0].duration : 5; dwellTimer = setTimeout(advance, d * 1000); }
      return;
    }

    let idx = current ? list.findIndex(s => s.src === current.slide.src) : -1;
    const next = list[(idx + 1) % list.length] || list[0];
    transitionTo(next, false);
  }

  // Kick things off.
  (function start() {
    const list = activeList();
    if (list.length) transitionTo(list[0], true);
  })();

  // Re-check windows periodically so time-of-day changes take effect
  // (no page reload). Starts playback if something enters its window,
  // and moves on if the current slide leaves its window.
  setInterval(() => {
    if (document.hidden) return;
    const now = new Date();
    if (!current) { advance(); return; }
    if (!inWindow(current.slide, now)) advance();
  }, 15000);

  // Pause while the screen is hidden.
  document.addEventListener('visibilitychange', () => {
    if (document.hidden) {
      clearTimeout(dwellTimer);
      if (current && current.el.tagName === 'VIDEO') { try { current.el.pause(); } catch (e) {} }
    } else if (current) {
      dwell(current.slide, current.el);
    } else {
      advance();
    }
  });

  // Reload just after midnight to pick up newly added / removed files.
  (function midnightReload() {
    const now = new Date();
    const midnight = new Date(now.getFullYear(), now.getMonth(), now.getDate() + 1, 0, 0, 5);
    setTimeout(() => location.reload(), midnight - now);
  })();
})();
