(() => {
  const root = document.querySelector('.boughs-guide');
  if (!root || root.dataset.previewReady) return;
  root.dataset.previewReady = 'true';
  const article = root.closest('.reading-entry') || root;
  let viewer;
  let image;
  let closeButton;
  let trigger;

  const restoreFocus = () => {
    if (trigger && trigger.isConnected) trigger.focus({ preventScroll: true });
  };
  const close = () => {
    if (!viewer) return;
    if (typeof viewer.close === 'function') viewer.close();
    else {
      viewer.removeAttribute('open');
      restoreFocus();
    }
  };
  const createViewer = () => {
    viewer = document.createElement('dialog');
    viewer.className = 'guide-lightbox';
    viewer.setAttribute('aria-label', '图片预览');
    closeButton = document.createElement('button');
    closeButton.type = 'button';
    closeButton.className = 'guide-lightbox-close';
    closeButton.setAttribute('aria-label', '关闭图片');
    closeButton.innerHTML = '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>';
    image = document.createElement('img');
    image.decoding = 'async';
    viewer.append(closeButton, image);
    document.body.append(viewer);
    closeButton.addEventListener('click', close);
    viewer.addEventListener('click', event => {
      if (event.target === viewer || event.target === image) close();
    });
    viewer.addEventListener('cancel', event => {
      event.preventDefault();
      close();
    });
    viewer.addEventListener('close', restoreFocus);
  };

  article.addEventListener('click', event => {
    if (!(event.target instanceof Element)) return;
    const button = event.target.closest('button.guide-image');
    if (!button || !article.contains(button)) return;
    const thumbnail = button.querySelector('img');
    if (!thumbnail) return;
    event.preventDefault();
    if (!viewer) createViewer();
    trigger = button;
    image.style.setProperty('--guide-image-clip', getComputedStyle(button).getPropertyValue('--guide-image-clip').trim() || 'none');
    image.src = button.dataset.fullsrc || thumbnail.currentSrc || thumbnail.src;
    image.alt = thumbnail.alt;
    if (typeof viewer.showModal === 'function') viewer.showModal();
    else viewer.setAttribute('open', '');
    closeButton.focus({ preventScroll: true });
  });
})();

(() => {
  const root = document.querySelector('.boughs-guide');
  if (!root || root.dataset.readerReady) return;
  root.dataset.readerReady = 'true';
  root.querySelectorAll('.guide-copy').forEach(button => {
    button.hidden = false;
    button.addEventListener('click', async () => {
      const code = button.closest('.guide-code')?.querySelector('pre > code');
      if (!code) return;
      const label = button.querySelector('span');
      try {
        await navigator.clipboard.writeText(code.textContent);
        label.textContent = '已复制';
      } catch {
        const selection = window.getSelection();
        const range = document.createRange();
        range.selectNodeContents(code);
        selection.removeAllRanges();
        selection.addRange(range);
        label.textContent = '请按 Ctrl/Cmd+C';
      }
      window.setTimeout(() => { label.textContent = '复制'; }, 2200);
    });
  });
})();
