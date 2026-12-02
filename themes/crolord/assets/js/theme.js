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

  var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var cleanupPage = function () {};
  function mountPage() {
    cleanupPage();
    var cleanups = [];
    function listen(target, name, handler, options) {
      target.addEventListener(name, handler, options);
      cleanups.push(function () { target.removeEventListener(name, handler, options); });
    }
    cleanupPage = function () {
      cleanups.forEach(function (cleanup) { cleanup(); });
      cleanups = [];
    };
    var header = document.querySelector('.site-header');
    var headerFrame=0,lastScrolled=null;
    function updateHeader(){if(headerFrame||!header||!header.isConnected)return;headerFrame=requestAnimationFrame(function(){headerFrame=0;var next=window.scrollY>(document.body.classList.contains('single-post')?12:8);if(next!==lastScrolled){header.classList.toggle('is-scrolled',next);lastScrolled=next;}});}
    updateHeader();
    listen(window, 'scroll', updateHeader, { passive: true });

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
        listen(menuToggle, 'click', function () {
          var open = menuToggle.getAttribute('aria-expanded') !== 'true';
          setMenu(open);
          if (open) {
            var firstLink = navigation.querySelector('a');
            if (firstLink) firstLink.focus();
          }
        });
        listen(navigation, 'click', function (event) {
          if (event.target.closest('a')) setMenu(false);
        });
        function resetMenu() { setMenu(false); }
        if (compactHeader.addEventListener) listen(compactHeader, 'change', resetMenu);
        else if (compactHeader.addListener) { compactHeader.addListener(resetMenu); cleanups.push(function () { compactHeader.removeListener(resetMenu); }); }
      }
      var searchField = header.querySelector('.site-search .search-field');
      if (searchField) {
        listen(searchField, 'focus', function () { setMenu(false); });
        listen(searchField, 'keydown', function (event) {
          if (event.key === 'Escape' && !event.isComposing) { event.preventDefault(); searchField.blur(); }
        });
      }
      listen(document, 'click', function (event) {
        if (searchField && !searchField.form.contains(event.target)) searchField.blur();
        if (!header.contains(event.target)) setMenu(false);
      });
      listen(document, 'keydown', function (event) {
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
      listen(phoneMenu, 'click', function (event) {
        if (event.target.closest('a')) phoneMenu.open = false;
      });
      listen(document, 'click', function (event) {
        if (phoneMenu.open && !phoneMenu.contains(event.target)) phoneMenu.open = false;
      });
      listen(document, 'keydown', function (event) {
        if (event.key === 'Escape' && phoneMenu.open) {
          event.preventDefault();
          phoneMenu.open = false;
          phoneMenu.querySelector('summary').focus({ preventScroll: true });
        }
      });
      function resetPhoneMenu() { phoneMenu.open = false; }
      if (phoneViewport.addEventListener) listen(phoneViewport, 'change', resetPhoneMenu);
      else if (phoneViewport.addListener) { phoneViewport.addListener(resetPhoneMenu); cleanups.push(function () { phoneViewport.removeListener(resetPhoneMenu); }); }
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
      if (phoneSidebar.addEventListener) listen(phoneSidebar, 'change', syncPhoneSidebar);
      else if (phoneSidebar.addListener) { phoneSidebar.addListener(syncPhoneSidebar); cleanups.push(function () { phoneSidebar.removeListener(syncPhoneSidebar); }); }
    }
    var hero = home && home.querySelector('.home-hero');
    if (hero) {
      var homeLayoutFrame;
      function measureHome() {
        if (!home.isConnected) return;
        if (homeLayoutFrame) window.cancelAnimationFrame(homeLayoutFrame);
        homeLayoutFrame = window.requestAnimationFrame(function () {
          var top = Math.max(0, hero.getBoundingClientRect().top + window.scrollY);
          home.style.setProperty('--home-top', top + 'px');
        });
      }
      measureHome();
      listen(window, 'resize', measureHome, { passive: true });
      listen(window, 'load', measureHome, { once: true });
      if (document.fonts && document.fonts.ready) document.fonts.ready.then(measureHome);
      if ('ResizeObserver' in window) {
        var homeLayoutObserver = new ResizeObserver(measureHome);
        cleanups.push(function () { homeLayoutObserver.disconnect(); });
        [header, document.querySelector('.notice-bar'), document.getElementById('wpadminbar')].forEach(function (node) {
          if (node) homeLayoutObserver.observe(node);
        });
      }
    }

    // New articles appear immediately, without hiding content during a reveal pass.
    var button = document.getElementById('fieldnotes-load-more');
    var list = document.getElementById('fieldnotes-post-list');
    if (button && list && window.fieldnotesConfig) {
      listen(button, 'click', function () {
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
  }
  mountPage();
  document.addEventListener('crolord:view-leave', function () { cleanupPage(); });
  document.addEventListener('crolord:view-ready', mountPage);

  document.addEventListener('click', function (event) {
    var link = event.target.closest('a[href^="#"]');
    if (!link) return;
    var id = link.getAttribute('href').slice(1);
    if (!id) return;
    var target = document.getElementById(decodeURIComponent(id));
    if (!target) return;
    event.preventDefault();
    if (id === 'latest-notes') target.focus({preventScroll:true});
    target.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'start' });
  });

}());
(function(){
  'use strict';
  var enhanced = new WeakSet();
  function mount() {
  var preference=window.matchMedia?window.matchMedia('(prefers-reduced-motion: reduce)'):null,reduce=function(){return preference&&preference.matches;};
  document.querySelectorAll('.fn-accordion').forEach(function(details){if(enhanced.has(details))return;var summary=details.querySelector('summary'),body=details.querySelector('.fn-accordion-content'),animation=null,closing=false;if(!summary||!body||typeof body.animate!=='function')return;enhanced.add(details);
    summary.addEventListener('click',function(event){if(reduce())return;event.preventDefault();var opening=!details.open||closing,from=details.open?body.getBoundingClientRect().height:0;if(animation)animation.cancel();closing=!opening;details.open=true;body.style.overflow='hidden';var to=opening?body.scrollHeight:0;
      animation=body.animate([{height:from+'px',opacity:opening?.8:1},{height:to+'px',opacity:opening?1:.8}],{duration:180,easing:'cubic-bezier(.22,.61,.36,1)'});
      animation.onfinish=function(){details.open=opening;body.style.overflow='';animation=null;closing=false;};animation.oncancel=function(){body.style.overflow='';};
    });
  });
  }
  mount();
  document.addEventListener('crolord:view-ready', mount);
}());

/* Paint the selected text range without the browser's gap fill between blocks. */
(function () {
  'use strict';
  if (!window.CSS || !CSS.highlights || typeof window.Highlight !== 'function'
      || !CSS.supports('selector(::highlight(crolord-selection))')) return;

  var root = document.documentElement;
  var highlightName = 'crolord-selection';
  var forcedColors = window.matchMedia('(forced-colors: active)');
  var frame = 0;

  function clearHighlight() {
    CSS.highlights.delete(highlightName);
    root.classList.remove('crolord-text-selection');
  }

  function paintSelection() {
    frame = 0;
    var selection = window.getSelection();
    var focused = document.activeElement;
    if (forcedColors.matches || !selection || selection.isCollapsed || !selection.rangeCount
        || (focused && (focused.matches('input, textarea') || focused.isContentEditable))) {
      clearHighlight();
      return;
    }

    var highlight = new Highlight();
    for (var index = 0; index < selection.rangeCount; index++) {
      highlight.add(selection.getRangeAt(index).cloneRange());
    }
    CSS.highlights.set(highlightName, highlight);
    root.classList.add('crolord-text-selection');
  }

  document.addEventListener('selectionchange', function () {
    if (!frame) frame = window.requestAnimationFrame(paintSelection);
  });
  window.addEventListener('pagehide', function () {
    window.cancelAnimationFrame(frame);
    frame = 0;
    clearHighlight();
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

/* Prepare the public destination under the pointer or keyboard focus. */
(function () {
  'use strict';
  var config = window.fieldnotesNavigation;
  if (!config || !Array.isArray(config.urls)) return;
  var connection = navigator.connection;
  var current = new URL(location.href);
  var phoneMenu = document.querySelector('.crolord-mobile-nav');
  var supportsRules = typeof HTMLScriptElement.supports === 'function' && HTMLScriptElement.supports('speculationrules');
  var urls = new Set();
  var render = new Set(Array.isArray(config.render) ? config.render : []);
  var target = null, intentTimer = 0, expiry = 0;
  function publicDestination(url) {
    return url.origin === current.origin && !url.username && !url.password &&
      !url.search && !url.hash &&
      !/\/(?:wp-admin|wp-json|wp-login\.php|xmlrpc\.php|echoes|oauth|authorize|login|logout|callback|share)(?:\/|$)/i.test(url.pathname);
  }
  config.urls.forEach(function (value) {
    try {
      var url = new URL(value, current.href);
      if (publicDestination(url)) urls.add(url.href);
    } catch (error) { /* The link itself stays usable. */ }
  });
  function allowed() {
    return !config.privatePage && !document.hidden && !(connection && (connection.saveData || /^(slow-)?2g$/.test(connection.effectiveType || '')));
  }
  function canWarmSections() {
    return allowed() && !(connection && connection.effectiveType === '3g');
  }
  function ruleNode(url, kind) {
    var rules = document.createElement('script');
    rules.type = 'speculationrules';
    rules.dataset.crolordPrefetch = kind;
    var directive = {};
    directive[kind] = [{source:'list',urls:[url],eagerness:'immediate'}];
    rules.textContent = JSON.stringify(directive);
    return rules;
  }
  function warmSharedStyles() {
    if (!canWarmSections() || !Array.isArray(config.assets) || document.head.querySelector('[data-crolord-prefetch="section-css"]')) return;
    config.assets.forEach(function (value) {
      var url;
      try { url = new URL(value, current.href); } catch (error) { return; }
      if (url.origin !== current.origin || !url.pathname.endsWith('.css')) return;
      var link = prefetchLink(url.href, 'style');
      if (link) {
        link.dataset.crolordPrefetch = 'section-css';
        document.head.appendChild(link);
      }
    });
  }
  function idleWarmup() {
    if (typeof window.requestIdleCallback === 'function') window.requestIdleCallback(warmSharedStyles, {timeout:1000});
    else window.setTimeout(warmSharedStyles, 200);
  }
  function prefetchLink(url, type) {
    var link = document.createElement('link');
    if (!link.relList || typeof link.relList.supports !== 'function' || !link.relList.supports('prefetch')) return null;
    link.rel = 'prefetch';
    link.as = type;
    link.href = url;
    link.fetchPriority = 'low';
    return link;
  }
  function clearTarget() {
    window.clearTimeout(expiry);
    if (target) target.remove();
    target = null;
  }
  function warm(url, settle) {
    if (!allowed() || (target && target.dataset.crolordSectionPrefetch === url)) return;
    clearTarget();
    var kind = settle && canWarmSections() && urls.has(url) && render.has(url) ? 'prerender' : 'prefetch';
    target = supportsRules ? ruleNode(url, kind) : prefetchLink(url, 'document');
    if (!target) return;
    target.dataset.crolordSectionPrefetch = url;
    document.head.appendChild(target);
    expiry = window.setTimeout(clearTarget, 8000);
  }
  function linkFrom(event) {
    var link = event.target.closest && event.target.closest('a[href]');
    if (!link || link.href === location.href || link.matches('[download],[target="_blank"],[rel~="nofollow"]') || link.closest('.no-prefetch')) return null;
    if (urls.has(link.href)) return link;
    if (link.dataset.crolordArticle !== 'true') return null;
    try {
      return publicDestination(new URL(link.href, current.href)) ? link : null;
    } catch (error) { return null; }
  }
  function intent(event) {
    var link = linkFrom(event);
    if (!link || link.contains(event.relatedTarget)) return;
    window.clearTimeout(intentTimer);
    if (event.type === 'pointerover') {
      if (event.pointerType === 'touch') return;
      intentTimer = window.setTimeout(function () { warm(link.href, true); }, 85);
    } else if (link.matches(':focus-visible')) warm(link.href, true);
  }
  document.addEventListener('pointerover', intent, {passive:true});
  document.addEventListener('focusin', intent);
  document.addEventListener('pointerout', function (event) {
    var link = linkFrom(event);
    if (link && !link.contains(event.relatedTarget)) window.clearTimeout(intentTimer);
  }, {passive:true});
  document.addEventListener('pointerdown', function (event) {
    window.clearTimeout(intentTimer);
    var link = linkFrom(event);
    if (event.button === 0 && !event.ctrlKey && !event.metaKey && !event.altKey && !event.shiftKey && link && urls.has(link.href)) warm(link.href, false);
  }, {passive:true});
  document.addEventListener('click', function (event) {
    var button = event.target.closest && event.target.closest('.menu-toggle');
    if (button && button.getAttribute('aria-expanded') === 'true') warmSharedStyles();
  });
  if (phoneMenu) phoneMenu.addEventListener('toggle', function () {
    if (phoneMenu.open) warmSharedStyles();
  });
  if (document.readyState === 'complete') idleWarmup();
  else window.addEventListener('load', idleWarmup, {once:true});
  window.addEventListener('pagehide', function () {
    window.clearTimeout(intentTimer);
    clearTarget();
  });
  window.addEventListener('pageshow', function (event) { if (event.persisted) idleWarmup(); });
}());

(function () {
  'use strict';
  var link = document.querySelector('#wp-admin-bar-crolord-performance a');
  if (!link || !window.performance || !performance.getEntriesByType) return;
  function reportNavigation() {
    var navigation = performance.getEntriesByType('navigation')[0];
    if (!navigation) return;
    link.dataset.activationMs = Math.round(navigation.activationStart || 0);
    link.dataset.navigationResponseMs = Math.round(navigation.responseStart - navigation.requestStart);
    link.dataset.delivery = navigation.deliveryType || 'network';
  }
  if (document.prerendering) document.addEventListener('prerenderingchange', reportNavigation, {once:true});
  else reportNavigation();
}());
