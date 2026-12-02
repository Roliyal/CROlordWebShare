(function () {
  'use strict';
  var root = document.querySelector('main.boughs-unified');
  if (!root) return;
  function createShowcase(section) {
    if (!section) return null;
    var slides = Array.from(section.querySelectorAll('.fn-showcase-slide'));
    if (slides.length < 2) return null;
    var status = section.querySelector('.fn-showcase-status');
    var countdown = section.querySelector('.fn-showcase-countdown');
    var countdownArc = countdown && countdown.querySelector('.fn-showcase-countdown-arc');
    var media = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)');
    var hoverMedia = window.matchMedia && window.matchMedia('(any-hover: hover)');
    var connection = navigator.connection || navigator.mozConnection || navigator.webkitConnection;
    var index = Math.max(0, slides.findIndex(function (slide) { return !slide.hidden; }));
    var target = index, direction = 1, manualSequence = false;
    var alive = true, visible = !('IntersectionObserver' in window), busy = false, paused = false;
    var hovering = mouseOverShowcase();
    var resumeCountdown = false;
    var countdownAnimation = null;
    var timer = null, pending = null, animations = [], listeners = [], observer = null, pointer = null, suppressUntil = 0;
    function listen(target, type, handler, options) { target.addEventListener(type, handler, options); listeners.push(function () { target.removeEventListener(type, handler, options); }); }
    function reducedMotion() { return media && media.matches; }
    function wrap(value) { return (value + slides.length) % slides.length; }
    function commit() {
      slides.forEach(function (slide, i) { slide.style.removeProperty('z-index'); slide.hidden = i !== index; slide.inert = i !== index; slide.setAttribute('aria-hidden', String(i !== index)); });
      section.setAttribute('data-current', slides[index].id);
    }
    function preload() {
      if (!alive || !visible || document.hidden || (connection && (connection.saveData || /^(slow-)?2g$/.test(connection.effectiveType || '')))) return;
      var shown = slides[index].querySelector('.fn-showcase-media img');
      if (shown && !shown.complete) return;
      var next = slides[wrap(index + 1)].querySelector('.fn-showcase-media img');
      if (next) { next.fetchPriority = 'low'; next.loading = 'eager'; }
    }
    function stopClock() {
      if (timer !== null) window.clearTimeout(timer);
      timer = null;
      if (countdownAnimation) countdownAnimation.cancel();
      countdownAnimation = null;
      if (countdown) countdown.hidden = true;
    }
    function canRotate() {
      return alive && visible && !paused && !reducedMotion() && !document.hidden
        && (!section.contains(document.activeElement) || document.activeElement === section)
        && !document.body.classList.contains('fn-preview-open');
    }
    function clock() {
      stopClock();
      var countingDown = hovering || resumeCountdown;
      if (!canRotate() || (countingDown && busy)) return;
      var delay = countingDown ? 4000 : 3000;
      if (countingDown && countdownArc && typeof countdownArc.animate === 'function') {
        countdown.hidden = false;
        countdownAnimation = countdownArc.animate([{ strokeDashoffset: 0 }, { strokeDashoffset: 1 }], { duration: delay, fill: 'forwards' });
      }
      timer = window.setTimeout(function () {
        timer = null;
        if (!canRotate()) { stopClock(); return; }
        resumeCountdown = false;
        if (!hovering) clock();
        if (!busy) show(index + 1, false, 1);
      }, delay);
    }
    function setHover(value) {
      if (hovering === value) return;
      hovering = value;
      if (resumeCountdown && value) return;
      resumeCountdown = false;
      clock();
    }
    function mouseOverShowcase() {
      return !!(hoverMedia && hoverMedia.matches && section.matches(':hover'));
    }
    function resumeAfterPreview(mousePreview) {
      // Let the browser update hit testing after the dialog leaves the top layer.
      window.requestAnimationFrame(function () {
        if (!alive) return;
        hovering = mouseOverShowcase();
        // Show a full countdown even when the dialog's close button sits outside the slides.
        resumeCountdown = mousePreview && !!(hoverMedia && hoverMedia.matches) && canRotate();
        clock();
      });
    }
    function ready(image) {
      if (!image) return Promise.resolve(true);
      return new Promise(function (resolve) {
        var settled = false;
        var timeout = window.setTimeout(function () { finish(false); }, 5000);
        function finish(ok) { if (settled) return; settled = true; window.clearTimeout(timeout); image.removeEventListener('load', loaded); image.removeEventListener('error', failed); if (pending === cancel) pending = null; resolve(ok); }
        function loaded() {
          if (!image.naturalWidth) { finish(false); return; }
          if (typeof image.decode !== 'function') { finish(true); return; }
          Promise.resolve().then(function () { return image.decode(); }).then(function () { finish(true); }, function () { finish(image.naturalWidth > 0); });
        }
        function failed() { finish(false); }
        function cancel() { finish(false); }
        pending = cancel;
        if (image.complete) loaded();
        else { image.addEventListener('load', loaded, { once: true }); image.addEventListener('error', failed, { once: true }); }
      });
    }
    function layer(node, frames, duration, delay) {
      if (node && typeof node.animate === 'function') animations.push(node.animate(frames, { duration: duration, delay: delay || 0, easing: 'cubic-bezier(.22,.72,.24,1)', fill: 'both' }));
    }
    async function advance() {
      if (!alive || busy || target === index) return;
      var next = target, moving = direction;
      busy = true; section.setAttribute('aria-busy', 'true');
      if (hovering || resumeCountdown) stopClock();
      var outgoing = slides[index], incoming = slides[next], image = incoming.querySelector('.fn-showcase-media img');
      if (image) { image.fetchPriority = manualSequence ? 'high' : 'low'; image.loading = 'eager'; }
      var loaded = await ready(image);
      if (!alive) return;
      if (next !== target) { busy = false; section.removeAttribute('aria-busy'); if (target === index) { if (manualSequence || hovering || resumeCountdown) clock(); manualSequence = false; } else advance(); return; }
      if (!loaded) { busy = false; target = index; section.removeAttribute('aria-busy'); if (manualSequence && status) status.textContent = '图片暂未加载，请稍后重试。'; if (manualSequence || hovering || resumeCountdown) clock(); manualSequence = false; return; }
      incoming.hidden = false; incoming.inert = false; incoming.setAttribute('aria-hidden', 'false'); outgoing.inert = true; outgoing.setAttribute('aria-hidden', 'true');
      if (!reducedMotion() && typeof incoming.animate === 'function') {
        incoming.style.zIndex = '1';
        layer(outgoing.querySelector('.fn-work-open'), [{ opacity: 1, transform: 'translateX(0) scale(1)' }, { opacity: 0, transform: 'translateX(' + (-12 * moving) + 'px) scale(.985)' }], 700);
        layer(incoming.querySelector('.fn-work-open'), [{ opacity: 0, transform: 'translateX(' + (28 * moving) + 'px) scale(1.02)' }, { opacity: 1, transform: 'translateX(0) scale(1)' }], 940);
        layer(outgoing.querySelector('.fn-showcase-caption'), [{ opacity: 1, transform: 'translateY(0)' }, { opacity: 0, transform: 'translateY(-7px)' }], 260);
        layer(incoming.querySelector('.fn-showcase-caption h2'), [{ opacity: 0, transform: 'translateY(14px)' }, { opacity: 1, transform: 'translateY(0)' }], 650, 160);
        layer(incoming.querySelector('.fn-showcase-caption p'), [{ opacity: 0, transform: 'translateY(12px)' }, { opacity: 1, transform: 'translateY(0)' }], 650, 230);
        await Promise.all(animations.map(function (animation) { return animation.finished.catch(function () {}); }));
      }
      if (!alive) return;
      incoming.style.removeProperty('z-index'); index = next; commit(); animations.forEach(function (animation) { animation.cancel(); }); animations = []; busy = false;
      section.removeAttribute('aria-busy');
      if (manualSequence && status) status.textContent = slides[index].getAttribute('aria-label');
      if (target !== index) { advance(); return; }
      preload(); if (manualSequence || hovering || resumeCountdown) clock(); manualSequence = false;
    }
    function show(value, manual, moving) {
      target = wrap(value); direction = moving || (target > index ? 1 : -1); manualSequence = manualSequence || manual;
      if (!busy && target === index) { if (manualSequence) clock(); manualSequence = false; return; }
      if (pending) pending();
      advance();
    }
    commit(); section.setAttribute('data-ready', '');
    listen(section, 'keydown', function (event) {
      if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') { event.preventDefault(); var step = event.key === 'ArrowRight' ? 1 : -1; show(target + step, true, step); }
      else if (event.key === 'Home' || event.key === 'End') { event.preventDefault(); show(event.key === 'Home' ? 0 : slides.length - 1, true); }
      else if ((event.key === ' ' || event.key === 'Spacebar') && event.target === section) { event.preventDefault(); paused = !paused; if (status) status.textContent = paused ? '已暂停自动轮播。' : '已继续自动轮播。'; clock(); }
    });
    function hoverOnMouse(event) { if (event.pointerType === 'mouse') setHover(true); }
    listen(section, 'pointerenter', hoverOnMouse);
    listen(section, 'pointermove', hoverOnMouse, { passive: true });
    listen(section, 'pointerleave', function (event) { if (event.pointerType === 'mouse') setHover(false); });
    listen(section, 'focusin', clock);
    listen(section, 'focusout', function () { Promise.resolve().then(clock); });
    listen(section, 'load', preload, true);
    listen(document, 'visibilitychange', function () { clock(); if (!document.hidden) preload(); });
    listen(section, 'pointerdown', function (event) { if (event.target.closest('.fn-showcase-media') && (event.pointerType === 'touch' || event.pointerType === 'pen')) pointer = { id: event.pointerId, x: event.clientX, y: event.clientY }; }, { passive: true });
    listen(section, 'pointercancel', function () { pointer = null; }, { passive: true });
    listen(section, 'pointerup', function (event) {
      if (!pointer || pointer.id !== event.pointerId) return;
      var dx = event.clientX - pointer.x, dy = event.clientY - pointer.y; pointer = null;
      if (Math.abs(dx) < 40 || Math.abs(dx) < Math.abs(dy) * 1.4) return;
      var step = dx < 0 ? 1 : -1; suppressUntil = Date.now() + 450; show(target + step, true, step);
    }, { passive: true });
    if (media && media.addEventListener) listen(media, 'change', function () { if (reducedMotion()) animations.forEach(function (animation) { animation.finish(); }); clock(); });
    if ('IntersectionObserver' in window) { observer = new IntersectionObserver(function (entries) { visible = entries[0].isIntersecting; clock(); preload(); }, { threshold: .12 }); observer.observe(section); } else { clock(); preload(); }
    return { refresh: clock, resumeAfterPreview: resumeAfterPreview, ignoreClick: function (trigger) { return section.contains(trigger) && Date.now() < suppressUntil; }, destroy: function () { alive = false; if (pending) pending(); stopClock(); animations.forEach(function (animation) { animation.cancel(); }); animations = []; commit(); if (observer) observer.disconnect(); listeners.forEach(function (remove) { remove(); }); section.removeAttribute('aria-busy'); } };
  }
  var preference = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)');
  var reduced = function () { return preference && preference.matches; };
  var basePath = window.location.pathname, opener = null, closing = false, sequence = 0, navigation = null;
  var previewPointer = '';
  var pages = new Map(), repositories = new Map(), repoPending = new Map();
  function pageKey(url) { return url.pathname + url.search; }
  function rememberPage(url, html) {
    pages.set(pageKey(url), { html: html, at: Date.now() });
    if (pages.size > 8) pages.delete(pages.keys().next().value);
  }
  rememberPage(new URL(window.location.href), root.outerHTML);
  var showcase = createShowcase(root.querySelector('.fn-showcase'));
  function activeDialog() { return root.querySelector('.fn-work-dialog'); }
  function animate(element, frames, duration) {
    if (reduced() || typeof element.animate !== 'function') return Promise.resolve();
    return element.animate(frames, { duration: duration, easing: 'cubic-bezier(.22,.61,.36,1)' }).finished.catch(function () {});
  }
  function closePreview(immediate, closingPointer) {
    var dialog = activeDialog();
    if (!dialog || !dialog.open || closing) return Promise.resolve();
    closing = true;
    return (immediate ? Promise.resolve() : animate(dialog, [{ opacity: 1, transform: 'translateY(0)' }, { opacity: 0, transform: 'translateY(5px)' }], 130)).then(function () {
      if (typeof dialog.close === 'function') dialog.close(); else dialog.removeAttribute('open');
      document.body.classList.remove('fn-preview-open'); closing = false;
      var pointerType = closingPointer || previewPointer;
      if (opener && opener.isConnected) {
        // Pointer users return to the carousel so focus can stay in place as slides advance.
        var carousel = pointerType && opener.closest('.fn-showcase');
        (carousel || opener).focus({ preventScroll: true });
      }
      opener = null; previewPointer = '';
      if (showcase) showcase.resumeAfterPreview(pointerType === 'mouse');
    });
  }
  function repositoryData(key, ajaxUrl) {
    var saved = repositories.get(key);
    if (saved && Date.now() - saved.at < 15 * 60 * 1000) return Promise.resolve(saved.data);
    if (repoPending.has(key)) return repoPending.get(key);
    var url = new URL(ajaxUrl, window.location.href);
    url.searchParams.set('action', 'fieldnotes_work_repository'); url.searchParams.set('repository', key);
    var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
    var timeout = controller ? window.setTimeout(function () { controller.abort(); }, 9000) : null;
    var pending = fetch(url.href, { credentials: 'same-origin', signal: controller ? controller.signal : undefined }).then(function (response) {
      if (!response.ok) throw Error('Repository unavailable');
      return response.json();
    }).then(function (result) {
      var data = result && result.success && result.data;
      if (!data || typeof data.tag !== 'string' || typeof data.branch !== 'string' || typeof data.updated !== 'string' || typeof data.sha !== 'string' || !/^[a-f0-9]{40}$/.test(data.sha)) throw Error('Invalid repository data');
      repositories.set(key, { data: data, at: Date.now() }); return data;
    }).finally(function () { if (timeout) window.clearTimeout(timeout); repoPending.delete(key); });
    repoPending.set(key, pending); return pending;
  }
  function refreshRepository(content, dialog) {
    var key = content.dataset.repository;
    if (!key || !dialog.dataset.ajaxUrl) return;
    repositoryData(key, dialog.dataset.ajaxUrl).then(function (data) {
      if (!content.isConnected) return;
      content.querySelector('[data-repo-release]').textContent = data.tag ? data.tag + (data.published ? ' · ' + data.published : '') : '尚未发布版本';
      content.querySelector('[data-repo-branch]').textContent = data.branch;
      content.querySelector('[data-repo-updated]').textContent = data.updated;
      content.querySelector('[data-repo-sha]').textContent = data.sha.slice(0, 7);
    }).catch(function () {
      if (content.isConnected) content.querySelector('.fn-repo-update-status').textContent = '版本更新暂未读取，可在 GitHub 核对。';
    });
  }
  function openPreview(trigger, pointerType) {
    var details = document.getElementById(trigger.dataset.workOpen), dialog = activeDialog();
    if (!details || !dialog) return false;
    var content = details.querySelector('.fn-work-detail-content');
    if (!content) return false;
    var body = dialog.querySelector('.fn-work-dialog-body');
    body.replaceChildren(content.cloneNode(true));
    var shown = body.firstElementChild;
    opener = trigger; previewPointer = pointerType; closing = false;
    if (typeof dialog.showModal === 'function') dialog.showModal(); else dialog.setAttribute('open', '');
    dialog.scrollTop = 0; document.body.classList.add('fn-preview-open');
    dialog.querySelector('.fn-work-close').focus({ preventScroll: true });
    if (showcase) showcase.refresh();
    animate(dialog, [{ opacity: 0, transform: 'translateY(7px)' }, { opacity: 1, transform: 'translateY(0)' }], 180);
    refreshRepository(shown, dialog); return true;
  }
  function replacePage(html, url, addHistory, focusLabel) {
    var parsed = new DOMParser().parseFromString(html, 'text/html');
    var next = parsed.querySelector('main.boughs-unified');
    if (!next || !next.querySelector('.fn-work-filter-status')) throw Error('Invalid work page');
    if (showcase) showcase.destroy();
    root.replaceWith(next); root = next;
    showcase = createShowcase(root.querySelector('.fn-showcase'));
    if (addHistory) window.history.pushState({ boughs: true }, '', url.pathname + url.search + url.hash);
    var status = root.querySelector('.fn-work-filter-status');
    if (status) status.textContent = '筛选已更新。';
    if (focusLabel) {
      var links = root.querySelectorAll('[data-work-filter],.boughs-topic-filter a');
      Array.prototype.some.call(links, function (link) { if (link.textContent.replace('×', '').trim() === focusLabel) { link.focus({ preventScroll: true }); return true; } return false; });
    }
    animate(root, [{ opacity: .75 }, { opacity: 1 }], 170);
    if (url.hash === '#practice-notes') {
      var section = root.querySelector('#practice-notes');
      if (section && section.getBoundingClientRect().top < 65) section.scrollIntoView({ behavior: reduced() ? 'auto' : 'smooth', block: 'start' });
    }
  }
  function navigate(url, addHistory, focusLabel) {
    sequence++; var current = sequence;
    if (navigation) navigation.abort();
    navigation = typeof AbortController !== 'undefined' ? new AbortController() : null;
    root.setAttribute('aria-busy', 'true');
    var cached = pages.get(pageKey(url));
    var request = navigation, timeout = null, timedOut = false;
    var work;
    if (cached && Date.now() - cached.at < 120000) work = Promise.resolve(cached.html);
    else {
      var response = fetch(url.href, { credentials: 'same-origin', signal: request ? request.signal : undefined, headers: { 'Accept': 'text/html' } }).then(function (response) { if (!response.ok) throw Error('Navigation failed'); return response.text(); });
      var deadline = new Promise(function (resolve, reject) {
        timeout = window.setTimeout(function () {
          timedOut = true;
          reject(Error('Navigation timed out'));
          if (request) request.abort();
        }, 9000);
      });
      work = Promise.race([response, deadline]).then(function (html) { rememberPage(url, html); return html; });
    }
    return closePreview(true).then(function () { return work; }).then(function (html) {
      if (current !== sequence) return;
      replacePage(html, url, addHistory, focusLabel);
    }).catch(function (error) {
      if (current !== sequence || (error.name === 'AbortError' && !timedOut)) return;
      root.removeAttribute('aria-busy'); window.location.assign(url.href);
    }).finally(function () { if (timeout) window.clearTimeout(timeout); if (current === sequence) root.removeAttribute('aria-busy'); });
  }
  function clickPointer(event) { return event.detail > 0 ? event.pointerType || 'mouse' : ''; }
  document.addEventListener('click', function (event) {
    if (!(event.target instanceof Element)) return;
    var trigger = event.target.closest('[data-work-open]');
    if (trigger && root.contains(trigger) && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey && event.button === 0) {
      if (showcase && showcase.ignoreClick(trigger)) { event.preventDefault(); event.stopPropagation(); return; }
      if (openPreview(trigger, clickPointer(event))) { event.preventDefault(); event.stopPropagation(); } return;
    }
    var dialog = activeDialog();
    if (dialog && dialog.open && (event.target === dialog || event.target.closest('.fn-work-close'))) { event.preventDefault(); closePreview(false, clickPointer(event)); return; }
    var link = event.target.closest('[data-work-filter],.boughs-topic-filter a,.boughs-pagination a');
    if (!link || !root.contains(link) || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || typeof fetch !== 'function') return;
    var url = new URL(link.href, window.location.href);
    if (url.origin !== window.location.origin || url.pathname !== basePath) return;
    event.preventDefault(); navigate(url, true, link.textContent.replace('×', '').trim());
  }, true);
  document.addEventListener('cancel', function (event) { if (event.target === activeDialog()) { event.preventDefault(); closePreview(false); } }, true);
  window.addEventListener('popstate', function () { var url = new URL(window.location.href); if (root.isConnected && url.pathname === basePath) navigate(url, false, ''); });
  window.addEventListener('pagehide', function () { sequence++; if (navigation) navigation.abort(); root.removeAttribute('aria-busy'); if (showcase) showcase.destroy(); document.body.classList.remove('fn-preview-open'); });
  window.addEventListener('pageshow', function (event) { if (event.persisted) { if (showcase) showcase.destroy(); showcase = createShowcase(root.querySelector('.fn-showcase')); } });
}());

(function () {
  'use strict';
  const page = document.querySelector('.about-unhurried');
  if (!page) return;
  page.querySelectorAll('[data-about-contact]').forEach(function (button) {
    const dialog = document.getElementById(button.dataset.aboutContact);
    if (!dialog) return;
    button.addEventListener('click', function () {
      if (!dialog.open) dialog.showModal();
    });
    dialog.addEventListener('click', function (event) {
      if (event.target === dialog) dialog.close();
    });
    dialog.addEventListener('close', function () {
      button.focus({ preventScroll:true });
    });
  });
}());

(function () {
  'use strict';
  const frame = document.querySelector('.about-films-frame');
  if (!frame) return;
  const slides = Array.from(frame.querySelectorAll('.about-film'));
  if (slides.length < 2) return;
  const covers = slides.map(slide => slide.querySelector('.about-film-cover'));

  const hover = window.matchMedia('(any-hover: hover)');
  let active = 0;
  const nextIndex = () => (active + 1) % slides.length;

  function prepareNextCover() {
    const cover = covers[nextIndex()];
    if (document.hidden || !cover || !cover.dataset.src) return;
    cover.srcset = cover.dataset.srcset;
    cover.src = cover.dataset.src;
    delete cover.dataset.src;
    delete cover.dataset.srcset;
  }

  window.setTimeout(prepareNextCover, 2000);

  window.setInterval(function () {
    const current = slides[active];
    const link = current.querySelector('.about-film-link');
    if (document.hidden || frame.contains(document.activeElement) || (hover.matches && link.matches(':hover'))) return;

    const next = nextIndex();
    const incoming = slides[next];
    prepareNextCover();
    if (covers[next] && (!covers[next].complete || !covers[next].naturalWidth)) return;

    current.inert = true;
    current.classList.remove('is-current');
    incoming.inert = false;
    incoming.classList.add('is-current');
    active = next;
    window.setTimeout(prepareNextCover, 2000);
  }, 4000);
}());
