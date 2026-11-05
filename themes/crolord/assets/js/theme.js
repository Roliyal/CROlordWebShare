(function () {
  'use strict';
  document.documentElement.classList.add('js-ready');
  document.documentElement.classList.add('fn-focus-ready');

  // Typing into a clicked field should not turn on a heavy keyboard outline.
  document.addEventListener('keydown', function (event) {
    if (event.key === 'Tab' && !event.altKey && !event.ctrlKey && !event.metaKey) document.documentElement.classList.add('fn-keyboard-focus');
  }, true);
  function usePointerFocus() { document.documentElement.classList.remove('fn-keyboard-focus'); }
  document.addEventListener('pointerdown', usePointerFocus, true);
  document.addEventListener('mousedown', usePointerFocus, true);
  document.addEventListener('touchstart', usePointerFocus, { capture: true, passive: true });

  var header = document.querySelector('.site-header');
  var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var headerFrame=0,lastScrolled=null;
  function updateHeader(){if(headerFrame||!header)return;headerFrame=requestAnimationFrame(function(){headerFrame=0;var next=window.scrollY>(document.body.classList.contains('single-post')?12:8);if(next!==lastScrolled){header.classList.toggle('is-scrolled',next);lastScrolled=next;}});}
  updateHeader();
  window.addEventListener('scroll', updateHeader, { passive: true });

  // Keep the compact navigation separate from the native inline search form.
  if (header) {
    var navigation = header.querySelector('.header-navigation');
    var menuToggle = header.querySelector('.menu-toggle');
    var compactHeader = window.matchMedia ? window.matchMedia('(max-width: 1080px)') : null;
    function setMenu(open, restoreFocus) {
      if (!navigation || !menuToggle) return;
      var expanded = !!(open && compactHeader && compactHeader.matches);
      navigation.hidden = !!(compactHeader && compactHeader.matches && !expanded);
      menuToggle.setAttribute('aria-expanded', String(expanded));
      header.classList.toggle('menu-is-open', expanded);
      if (restoreFocus) menuToggle.focus();
    }
    if (navigation && menuToggle && compactHeader) {
      menuToggle.hidden = false;
      setMenu(false);
      menuToggle.addEventListener('click', function () {
        var open = menuToggle.getAttribute('aria-expanded') !== 'true';
        setMenu(open);
        if (open) {
          var firstLink = navigation.querySelector('a');
          if (firstLink) firstLink.focus();
        }
      });
      navigation.addEventListener('click', function (event) {
        if (event.target.closest('a')) setMenu(false);
      });
      function resetMenu() { setMenu(false); }
      if (compactHeader.addEventListener) compactHeader.addEventListener('change', resetMenu);
      else if (compactHeader.addListener) compactHeader.addListener(resetMenu);
    }
    var searchField = header.querySelector('.site-search .search-field');
    if (searchField) {
      searchField.addEventListener('focus', function () { setMenu(false); });
      searchField.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && !event.isComposing) { event.preventDefault(); searchField.blur(); }
      });
    }
    document.addEventListener('click', function (event) {
      if (searchField && !searchField.form.contains(event.target)) searchField.blur();
      if (!header.contains(event.target)) setMenu(false);
    });
    document.addEventListener('keydown', function (event) {
      if (event.key !== 'Escape') return;
      if (menuToggle && menuToggle.getAttribute('aria-expanded') === 'true') {
        event.preventDefault();
        setMenu(false, true);
      }
    });
  }

  // Native details works before JavaScript; desktop pages keep their logo-only header.
  var phoneMenu = document.querySelector('.crolord-mobile-nav');
  if (phoneMenu) {
    var phoneViewport = window.matchMedia('(max-width: 680px)');
    phoneMenu.addEventListener('click', function (event) {
      if (event.target.closest('a')) phoneMenu.open = false;
    });
    document.addEventListener('click', function (event) {
      if (phoneMenu.open && !phoneMenu.contains(event.target)) phoneMenu.open = false;
    });
    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape' && phoneMenu.open) {
        event.preventDefault();
        phoneMenu.open = false;
        phoneMenu.querySelector('summary').focus({ preventScroll: true });
      }
    });
    function resetPhoneMenu() { phoneMenu.open = false; }
    if (phoneViewport.addEventListener) phoneViewport.addEventListener('change', resetPhoneMenu);
    else if (phoneViewport.addListener) phoneViewport.addListener(resetPhoneMenu);
  }

  // Include announcements, wrapped branding and the admin bar in the first view.
  var home = document.querySelector('.page-home');
  var homeSidebar = home && home.querySelector('.sidebar');
  if (homeSidebar) {
    var phoneSidebar = window.matchMedia('(max-width: 680px)');
    function syncPhoneSidebar() {
      var empty = phoneSidebar.matches && Array.prototype.every.call(homeSidebar.children, function (widget) {
        if (getComputedStyle(widget).display === 'none') return true;
        // A hidden search form can leave an otherwise empty widget wrapper behind.
        return widget.children.length > 0 && Array.prototype.every.call(widget.children, function (child) { return getComputedStyle(child).display === 'none'; }) && !Array.prototype.some.call(widget.childNodes, function (node) { return node.nodeType === 3 && node.textContent.trim(); });
      });
      homeSidebar.classList.toggle('crolord-phone-empty', empty);
    }
    syncPhoneSidebar();
    if (phoneSidebar.addEventListener) phoneSidebar.addEventListener('change', syncPhoneSidebar);
    else if (phoneSidebar.addListener) phoneSidebar.addListener(syncPhoneSidebar);
  }
  var hero = home && home.querySelector('.home-hero');
  if (hero) {
    var homeLayoutFrame;
    function measureHome() {
      if (homeLayoutFrame) window.cancelAnimationFrame(homeLayoutFrame);
      homeLayoutFrame = window.requestAnimationFrame(function () {
        var top = Math.max(0, hero.getBoundingClientRect().top + window.scrollY);
        home.style.setProperty('--home-top', top + 'px');
      });
    }
    measureHome();
    window.addEventListener('resize', measureHome, { passive: true });
    window.addEventListener('load', measureHome, { once: true });
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(measureHome);
    if ('ResizeObserver' in window) {
      var homeLayoutObserver = new ResizeObserver(measureHome);
      [header, document.querySelector('.notice-bar'), document.getElementById('wpadminbar')].forEach(function (node) {
        if (node) homeLayoutObserver.observe(node);
      });
    }
  }

  document.addEventListener('click', function (event) {
    var link = event.target.closest('a[href^="#"]');
    if (!link) return;
    var id = link.getAttribute('href').slice(1);
    if (!id) return;
    var target = document.getElementById(decodeURIComponent(id));
    if (!target) return;
    event.preventDefault();
    target.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'start' });
  });

  // New articles appear immediately, without hiding content during a reveal pass.
  var button = document.getElementById('fieldnotes-load-more');
  var list = document.getElementById('fieldnotes-post-list');
  if (button && list && window.fieldnotesConfig) {
    button.addEventListener('click', function () {
      var nextPage = Number(list.dataset.page || 1) + 1;
      var maxPages = Number(list.dataset.maxPages || 1);
      if (nextPage > maxPages || button.disabled) return;
      button.disabled = true;
      button.setAttribute('aria-busy', 'true');
      button.textContent = window.fieldnotesConfig.loadingLabel;
      var data = new FormData();
      data.append('action', 'fieldnotes_load_more');
      data.append('page', String(nextPage));
      data.append('nonce', window.fieldnotesConfig.nonce);
      fetch(window.fieldnotesConfig.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: data })
        .then(function (response) { return response.json(); })
        .then(function (result) {
          if (!result || !result.success) throw new Error('load failed');
          var parsed = new DOMParser().parseFromString(result.data.html, 'text/html');
          Array.prototype.forEach.call(parsed.querySelectorAll('.post-card'), function (card) {
            list.appendChild(card);
          });
          list.dataset.page = String(result.data.page);
          if (!result.data.hasMore) button.remove();
          else {
            button.disabled = false;
            button.removeAttribute('aria-busy');
            button.textContent = window.fieldnotesConfig.moreLabel;
          }
        })
        .catch(function () {
          button.disabled = false;
          button.removeAttribute('aria-busy');
          button.textContent = window.fieldnotesConfig.moreLabel;
        });
    });
  }
}());
(function(){
  'use strict';
  var preference=window.matchMedia?window.matchMedia('(prefers-reduced-motion: reduce)'):null,reduce=function(){return preference&&preference.matches;};
  document.querySelectorAll('.fn-accordion').forEach(function(details){var summary=details.querySelector('summary'),body=details.querySelector('.fn-accordion-content'),animation=null,closing=false;if(!summary||!body||typeof body.animate!=='function')return;
    summary.addEventListener('click',function(event){if(reduce())return;event.preventDefault();var opening=!details.open||closing,from=details.open?body.getBoundingClientRect().height:0;if(animation)animation.cancel();closing=!opening;details.open=true;body.style.overflow='hidden';var to=opening?body.scrollHeight:0;
      animation=body.animate([{height:from+'px',opacity:opening?.8:1},{height:to+'px',opacity:opening?1:.8}],{duration:180,easing:'cubic-bezier(.22,.61,.36,1)'});
      animation.onfinish=function(){details.open=opening;body.style.overflow='';animation=null;closing=false;};animation.oncancel=function(){body.style.overflow='';};
    });
  });
}());

/* Copy visible text cleanly; layout space is never clipboard content. */
(function () {
  'use strict';
  document.addEventListener('copy', function (event) {
    if (event.defaultPrevented || !event.clipboardData) return;
    var focused = document.activeElement;
    if (focused && (focused.matches('input, textarea') || focused.isContentEditable)) return;
    var selection = window.getSelection();
    if (!selection || selection.isCollapsed || !selection.rangeCount) return;
    var ancestor = selection.getRangeAt(0).commonAncestorContainer;
    var element = ancestor.nodeType === 1 ? ancestor : ancestor.parentElement;
    if (element && element.closest('pre, code, [contenteditable="true"]')) return;
    var text = selection.toString()
      .replace(/[\u200B\uFEFF]/g, '')
      .replace(/\u00A0/g, ' ')
      .replace(/[ \t]+$/gm, '')
      .replace(/\n(?:[ \t]*\n){2,}/g, '\n\n')
      .trim();
    if (!text) return;
    event.clipboardData.setData('text/plain', text);
    event.preventDefault();
  });
}());

/* Warm public navigation without intercepting or executing the destination. */
(function () {
  'use strict';
  var config = window.fieldnotesNavigation;
  if (!config || !Array.isArray(config.urls)) return;
  var connection = navigator.connection || navigator.mozConnection || navigator.webkitConnection;
  var current = new URL(location.href), urls = [], targets = new Map(), resources = new Map(), documents = new Map();
  var queue = [], active = 0, requested = 0, consumed = 0, intentTimer = 0, paused = false, openingMenu = null;
  var limit = 524288, budget = 2097152;
  function allowed() { return !paused && document.visibilityState !== 'hidden' && !(connection && (connection.saveData || /^(slow-)?2g$/.test(connection.effectiveType || ''))); }
  config.urls.slice(0, 6).forEach(function (value) {
    try {
      var url = new URL(value, location.href);
      if (url.origin !== current.origin || url.username || url.password || url.search || url.hash || url.pathname === current.pathname || /\/(?:wp-admin|wp-json|wp-login\.php|xmlrpc\.php|oauth|authorize|login|logout|callback|share)(?:\/|$)/i.test(url.pathname) || urls.indexOf(url.href) !== -1) return;
      urls.push(url.href);
    } catch (error) { /* A malformed hint must never affect a real link. */ }
  });
  function supportsRules() { return typeof HTMLScriptElement.supports === 'function' && HTMLScriptElement.supports('speculationrules'); }
  function supportsPrefetch() {
    try { var link = document.createElement('link'); return !!(link.relList && link.relList.supports && link.relList.supports('prefetch')); }
    catch (error) { return false; }
  }
  function stopBody(response) { if (response.body && typeof response.body.cancel === 'function') Promise.resolve(response.body.cancel()).catch(function () {}); }
  function consume(response, html) {
    var length = response.headers && response.headers.get('Content-Length');
    if (length && Number(length) > limit) { stopBody(response); return Promise.reject(Error('Warm response too large')); }
    function count(bytes, total) {
      consumed += bytes;
      if (total > limit || consumed > budget) throw Error('Warm response limit');
    }
    if (response.body && typeof response.body.getReader === 'function') {
      var reader = response.body.getReader(), total = 0;
      function read() {
        return reader.read().then(function (part) {
          if (part.done) return;
          total += part.value.byteLength;
          try { count(part.value.byteLength, total); }
          catch (error) { Promise.resolve(reader.cancel()).catch(function () {}); throw error; }
          return read();
        });
      }
      return read();
    }
    // HTML warming is optional on old Fetch implementations without bounded streams.
    if (html || typeof response.arrayBuffer !== 'function') { stopBody(response); return Promise.reject(Error('No bounded response stream')); }
    return response.arrayBuffer().then(function (body) { count(body.byteLength, body.byteLength); });
  }
  function removeTarget(target) {
    if (!target || !target.alive) return;
    target.alive = false;
    window.clearTimeout(target.expiry);
    window.clearTimeout(target.deadline);
    if (target.hint) target.hint.remove();
    if (target.controller) target.controller.abort();
    targets.delete(target.url);
    resources.forEach(function (resource) {
      resource.owners.delete(target);
      if (!resource.owners.size && resource.state === 'loading' && resource.controller) Promise.resolve().then(function () { if (!resource.owners.size && resource.controller) resource.controller.abort(); });
    });
  }
  function cancel() {
    window.clearTimeout(intentTimer); intentTimer = 0;
    targets.forEach(removeTarget);
    queue = [];
    documents.clear();
  }
  function assetUrl(value, extension) {
    try {
      var url = new URL(value, location.href), valid = true;
      if (url.origin !== current.origin || url.username || url.password || url.hash || !/^\/wp-content\/(?:themes\/crolord|plugins\/(?:crolord-map|crolord-keepsakes|crolord-comment-tools))\/assets\/.+\.(?:css|js)$/.test(url.pathname) || !url.pathname.endsWith('.' + extension) || url.searchParams.getAll('ver').length !== 1) return '';
      url.searchParams.forEach(function (version, key) { if (key !== 'ver' || !/^\d+(?:\.\d+)*$/.test(version)) valid = false; });
      return valid ? url.href : '';
    } catch (error) { return ''; }
  }
  function pump() {
    if (!allowed() || consumed >= budget) return;
    while (active < 2 && queue.length && requested < 12) {
      var resource = queue.shift();
      if (!resource.owners.size || resource.state !== 'queued') continue;
      resource.state = 'loading'; active++; requested++;
      loadAsset(resource);
    }
  }
  function loadAsset(resource) {
    var controller = typeof AbortController === 'function' ? new AbortController() : null;
    resource.controller = controller;
    var timeout, deadline = new Promise(function (resolve, reject) { timeout = window.setTimeout(function () { reject(Error('Warm timed out')); if (controller) controller.abort(); }, 4000); });
    var work = Promise.resolve().then(function () {
      if (!allowed() || !resource.owners.size) throw Error('Warm cancelled');
      return fetch(resource.url, { credentials: 'same-origin', cache: 'force-cache', priority: 'low', redirect: 'error', signal: controller ? controller.signal : undefined });
    }).then(function (response) {
      if (!response.ok || !allowed() || !resource.owners.size) { stopBody(response); throw Error('Warm failed'); }
      return consume(response, false);
    });
    Promise.race([work, deadline]).then(function () { resource.state = 'done'; }).catch(function () { resource.state = 'failed'; }).finally(function () {
      window.clearTimeout(timeout); resource.controller = null; active--; pump();
    });
  }
  function warmAssets(target) {
    if (typeof fetch !== 'function' || typeof AbortController !== 'function') return;
    [['stylesByUrl', 'css'], ['scriptsByUrl', 'js']].forEach(function (kind) {
      var values = config[kind[0]] && config[kind[0]][target.url];
      (Array.isArray(values) ? values : []).slice(0, 6).forEach(function (value) {
        var url = assetUrl(value, kind[1]);
        if (!url) return;
        var present = Array.prototype.some.call(document.querySelectorAll('link[href],script[src]'), function (node) { return (node.src || node.href) === url && (node.tagName === 'SCRIPT' || /^(stylesheet|preload)$/.test(node.rel)); });
        if (present) return;
        var resource = resources.get(url);
        if (resource && resource.state === 'done') return;
        if (!resource || resource.state === 'failed' || (!resource.owners.size && resource.state === 'queued')) {
          resource = { url: url, owners: new Set(), state: 'queued', controller: null };
          resources.set(url, resource); queue.push(resource);
        }
        resource.owners.add(target);
      });
    });
    pump();
  }
  function warmDocument(target) {
    if (documents.get(target.url) > Date.now()) return;
    if (supportsRules()) {
      target.hint = document.createElement('script'); target.hint.type = 'speculationrules';
      target.hint.textContent = JSON.stringify({ prefetch: [{ source: 'list', urls: [target.url], eagerness: 'immediate' }] });
    } else if (supportsPrefetch()) {
      target.hint = document.createElement('link'); target.hint.rel = 'prefetch'; target.hint.href = target.url;
    } else if (typeof fetch === 'function' && typeof AbortController === 'function' && consumed < budget) {
      var controller = typeof AbortController === 'function' ? new AbortController() : null;
      target.controller = controller;
      var deadline = new Promise(function (resolve, reject) { target.deadline = window.setTimeout(function () { reject(Error('Warm timed out')); if (controller) controller.abort(); }, 4000); });
      var work = Promise.resolve().then(function () {
        if (!allowed() || !target.alive) throw Error('Warm cancelled');
        return fetch(target.url, { credentials: 'same-origin', cache: 'force-cache', priority: 'low', redirect: 'error', signal: controller ? controller.signal : undefined });
      }).then(function (response) {
        var type = response.headers && response.headers.get('Content-Type');
        if (!response.ok || !allowed() || !target.alive || !/^(?:text\/html|application\/xhtml\+xml)(?:;|$)/i.test(type || '')) { stopBody(response); throw Error('Not public HTML'); }
        return consume(response, true);
      });
      Promise.race([work, deadline]).then(function () { if (target.alive) documents.set(target.url, Date.now() + 30000); }).catch(function () {}).finally(function () {
        window.clearTimeout(target.deadline); target.controller = null;
      });
    }
    if (target.hint) { target.hint.setAttribute('data-crolord-section-prefetch', ''); document.head.appendChild(target.hint); }
  }
  function prepare(destination, explicit) {
    if (!allowed() || urls.indexOf(destination) === -1) return;
    var target = targets.get(destination);
    if (target) { if (explicit && !target.explicit) { target.explicit = true; warmAssets(target); } return; }
    if (targets.size >= 2) {
      var oldest = Array.from(targets.values());
      removeTarget(oldest.find(function (value) { return !value.explicit; }) || oldest[0]);
    }
    target = { url: destination, explicit: !!explicit, alive: true, hint: null, controller: null, deadline: 0, expiry: 0 };
    targets.set(destination, target);
    warmDocument(target);
    if (explicit) warmAssets(target);
    target.expiry = window.setTimeout(function () { removeTarget(target); pump(); }, 30000);
  }
  function eligible(link) { return link && !link.matches('[download], [target="_blank"], [rel~="nofollow"]') && !link.closest('.no-prefetch') && urls.indexOf(link.href) !== -1; }
  function menuOpened(menu) {
    if (!allowed() || !menu) return;
    var seen = [];
    Array.prototype.some.call(menu.querySelectorAll('a[href]'), function (link) {
      if (eligible(link) && seen.indexOf(link.href) === -1) { seen.push(link.href); prepare(link.href, false); }
      return seen.length === 2;
    });
  }
  document.addEventListener('toggle', function (event) {
    var menu = event.target;
    if (menu.matches && menu.matches('.crolord-mobile-nav') && menu.open) menuOpened(menu);
  }, true);
  document.addEventListener('click', function (event) { openingMenu = event.target.closest && event.target.closest('.site-header .menu-toggle'); }, true);
  document.addEventListener('click', function () {
    var button = openingMenu; openingMenu = null;
    if (button && button.getAttribute('aria-expanded') === 'true') menuOpened(document.getElementById(button.getAttribute('aria-controls')));
  });
  document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'hidden') cancel(); });
  window.addEventListener('pagehide', function () { cancel(); paused = true; });
  window.addEventListener('pageshow', function (event) { if (event.persisted) { cancel(); paused = false; } });
  document.addEventListener('submit', function () { cancel(); paused = true; }, true);
  function intent(event) {
    if (event.type === 'focusin' && openingMenu) return;
    var link = event.target.closest && event.target.closest('a[href]');
    if (!eligible(link)) return;
    if (event.type === 'pointerover') {
      if (link.contains(event.relatedTarget)) return;
      window.clearTimeout(intentTimer);
      intentTimer = window.setTimeout(function () { intentTimer = 0; prepare(link.href, true); }, 80);
    } else prepare(link.href, true);
  }
  document.addEventListener('pointerout', function (event) {
    var link = event.target.closest && event.target.closest('a[href]');
    if (link && !link.contains(event.relatedTarget)) { window.clearTimeout(intentTimer); intentTimer = 0; }
  }, { passive: true });
  document.addEventListener('pointerover', intent, { passive: true });
  document.addEventListener('touchstart', intent, { passive: true });
  document.addEventListener('focusin', intent);
}());
