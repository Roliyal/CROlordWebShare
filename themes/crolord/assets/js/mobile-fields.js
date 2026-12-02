(function () {
  'use strict';

  var viewport = window.visualViewport;
  if (!viewport || !window.matchMedia('(any-pointer: coarse)').matches) return;

  var root = document.documentElement;
  var textTypes = /^(text|search|email|url|tel|password|number)$/;
  var appleTouch = navigator.maxTouchPoints > 0 && /iPhone|iPad|iPod|Mac/.test(navigator.platform);
  var passive = { passive: true };
  var restingHeight = viewport.height;
  var width = root.clientWidth;
  var field = null;
  var modal = null;
  var keyboard = false;
  var listening = false;
  var manualScroll = false;
  var composing = false;
  var followUntil = 0;
  var frame = 0;
  var timer = 0;
  var observer = typeof ResizeObserver === 'function' ? new ResizeObserver(scheduleReveal) : null;

  function activeField() {
    var active = document.activeElement;
    if (!active || active.matches(':disabled, [readonly], [inputmode="none"]')) return null;
    if (active.isContentEditable || active.tagName === 'TEXTAREA') return active;
    return active.tagName === 'INPUT' && textTypes.test(active.type) ? active : null;
  }

  function setPixels(name, value) {
    var pixels = Math.round(value) + 'px';
    if (root.style.getPropertyValue(name) !== pixels) root.style.setProperty(name, pixels);
  }

  function safeArea() {
    var height = viewport.height;
    var offset = Math.max(0, viewport.offsetTop);
    // iPhone AutoFill controls can float above the reported keyboard edge.
    var lowerGap = appleTouch ? Math.min(72, height / 4) : 14;
    return { top: offset + 12, bottom: offset + height - lowerGap };
  }

  function focusBounds(room) {
    var group = field.closest('.fct-composer-shell, .fnchat-compose, .fnchat-unlock, .crks-life-fields, .fn-market-search-field');
    if (group) {
      var groupBounds = group.getBoundingClientRect();
      if (groupBounds.height <= room) return groupBounds;
    }
    var bounds = field.getBoundingClientRect();
    if (bounds.height <= room) return bounds;
    if (field.isContentEditable) {
      var selection = window.getSelection();
      if (selection && selection.rangeCount && field.contains(selection.focusNode)) {
        var caret = document.createRange();
        caret.setStart(selection.focusNode, selection.focusOffset);
        var caretBounds = caret.getBoundingClientRect();
        if (caretBounds.height) return caretBounds;
      }
    }
    return { top: bounds.top, bottom: bounds.top + Math.min(44, room) };
  }

  function scrollDelta(top, bottom) {
    if (bottom <= top) return 0;
    var bounds = focusBounds(bottom - top);
    return bounds.top < top ? bounds.top - top : Math.max(0, bounds.bottom - bottom);
  }

  function revealField(recheck) {
    timer = 0;
    if (!keyboard || manualScroll || composing || !field || field !== activeField() ||
        !field.getClientRects().length || Math.abs(viewport.scale - 1) >= .03) return;
    var area = safeArea();
    // Scroll the nearest panel first and keep the document behind modals still.
    for (var parent = field.parentElement; parent && parent !== root && parent !== document.body; parent = parent.parentElement) {
      var style = window.getComputedStyle(parent);
      if (/^(auto|scroll)$/.test(style.overflowY) && parent.scrollHeight > parent.clientHeight) {
        var inset = parent.getBoundingClientRect().top + parent.clientTop;
        var localDelta = scrollDelta(Math.max(area.top, inset + 4), Math.min(area.bottom, inset + parent.clientHeight - 4));
        if (Math.abs(localDelta) > 1) parent.scrollBy({ top: localDelta, behavior: 'instant' });
      }
      if (parent === modal || style.position === 'fixed') return;
    }
    var delta = scrollDelta(area.top, area.bottom);
    if (Math.abs(delta) <= 1) return;
    var page = document.scrollingElement;
    var remaining = Math.max(0, page.scrollHeight - page.clientHeight - page.scrollTop);
    if (delta > remaining) {
      var extra = parseFloat(root.style.getPropertyValue('--crolord-input-scroll-room')) || 0;
      setPixels('--crolord-input-scroll-room', Math.ceil(extra + delta - remaining) + 2);
    }
    window.scrollBy({ top: delta, behavior: 'instant' });
    // WebKit may finish panning the visual viewport after the document scrolls.
    if (!recheck) timer = window.setTimeout(function () { revealField(true); }, 120);
  }

  function scheduleReveal() {
    if (!keyboard || !field || manualScroll || composing) return;
    window.clearTimeout(timer);
    timer = window.setTimeout(revealField, 110);
  }

  function trackViewport(track) {
    if (track === listening) return;
    listening = track;
    var method = track ? 'addEventListener' : 'removeEventListener';
    viewport[method]('resize', followViewport, passive);
    viewport[method]('scroll', scheduleViewport, passive);
    window[method]('resize', followViewport, passive);
    window[method]('scroll', scheduleViewport, passive);
  }

  function setModal(next) {
    if (next === modal) return;
    if (modal) modal.classList.remove('crolord-input-dialog');
    modal = next;
    if (modal) modal.classList.add('crolord-input-dialog');
  }

  function syncViewport() {
    frame = 0;
    var next = activeField();
    var height = viewport.height;
    var normalScale = Math.abs(viewport.scale - 1) < .03;
    if (width !== root.clientWidth) {
      width = root.clientWidth;
      restingHeight = Math.max(height, root.clientHeight);
    }
    if (field !== next) {
      field = next;
      composing = false;
      manualScroll = false;
      followUntil = performance.now() + 520;
      window.clearTimeout(timer);
      if (observer) {
        observer.disconnect();
        if (field) observer.observe(field.closest('.comment-form') || field);
      }
    }

    var open = !!(field || keyboard) && normalScale && Math.max(restingHeight, root.clientHeight) - height >= 100;
    if (open) {
      var area = safeArea();
      setPixels('--crolord-input-top', area.top);
      setPixels('--crolord-input-room', area.bottom - area.top);
      if (field) setModal(field.closest('dialog[open], .components-modal__frame[role="dialog"]'));
      root.classList.add('crolord-input-keyboard');
    } else {
      if (keyboard) {
        root.classList.remove('crolord-input-keyboard');
        root.style.removeProperty('--crolord-input-top');
        root.style.removeProperty('--crolord-input-room');
        root.style.removeProperty('--crolord-input-scroll-room');
        setModal(null);
      }
      if (normalScale) restingHeight = field ? Math.max(restingHeight, height) : height;
    }
    keyboard = open;
    trackViewport(!!field || keyboard);
    if (performance.now() < followUntil) scheduleReveal();
  }

  function scheduleViewport() {
    if (!frame) frame = window.requestAnimationFrame(syncViewport);
  }

  function followViewport() {
    followUntil = performance.now() + 520;
    scheduleViewport();
  }

  document.addEventListener('focusin', function () {
    if (activeField()) trackViewport(true);
    followViewport();
  });
  document.addEventListener('focusout', scheduleViewport);
  document.addEventListener('compositionstart', function (event) {
    if (event.target === field) composing = true;
  });
  function afterEdit(event) {
    if (event.target !== field || event.isComposing) return;
    if (event.type === 'compositionend') composing = false;
    manualScroll = false;
    scheduleReveal();
  }
  document.addEventListener('compositionend', afterEdit);
  document.addEventListener('input', afterEdit);
  document.addEventListener('touchmove', function () {
    if (!field) return;
    manualScroll = true;
    window.clearTimeout(timer);
  }, passive);
  window.addEventListener('pageshow', followViewport);
  scheduleViewport();
}());
