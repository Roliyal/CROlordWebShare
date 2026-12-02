(function () {
  'use strict';

  window.EchoesDraftPublication = function (root, request, onPublished) {
    const dialog = root.querySelector('.fnchat-publication-dialog');
    if (!dialog || typeof dialog.showModal !== 'function') return null;

    const heading = dialog.querySelector('h2');
    const article = dialog.querySelector('[data-publication-article]');
    const status = dialog.querySelector('[data-publication-status]');
    const confirm = dialog.querySelector('[data-publication-confirm]');
    const cancel = dialog.querySelector('[data-publication-close]');
    const articleLink = dialog.querySelector('[data-publication-url]');
    let preview = '';
    let prepared = null;
    let saving = false;
    let opening = 0;
    let revising = false;

    function showResult(result) {
      article.textContent = result.title;
      article.hidden = !result.title;
      if (result.status === 'publish') {
        const url = new URL(result.url, location.href);
        if (url.origin !== location.origin) throw new Error('已发布，请在 WordPress 查看文章。');
        articleLink.href = url.href;
        articleLink.hidden = false;
        heading.textContent = result.stock_update ? '原手记已更新' : '文章已发布';
        articleLink.textContent = result.stock_update ? '查看原手记' : '查看已发布文章';
        status.textContent = '';
        cancel.textContent = '完成';
        confirm.hidden = true;
        onPublished(preview, url.href);
        return;
      }
      if (!['draft', 'revision'].includes(result.status) || !result.confirmation || !result.version) {
        throw new Error('暂时无法核对这篇手记。');
      }
      prepared = result;
      status.textContent = result.stock_update ? '确认后会将本次交易补写到同一篇公开手记。' : '确认后，这篇原稿会在 roliyal.com 公开。';
      confirm.textContent = result.stock_update ? '确认更新' : '确认发布';
      confirm.hidden = false;
    }

    function showFailure(error) {
      prepared = null;
      status.textContent = error.message || '暂时无法核对发布结果。';
      confirm.textContent = '重新核对';
      confirm.hidden = false;
    }

    function prepare() {
      const current = opening;
      confirm.hidden = true;
      status.textContent = revising ? '正在核对原手记和修订…' : '正在核对草稿…';
      request('draft_publication', {draft: preview}).then(function (result) {
        if (dialog.open && current === opening) showResult(result);
      }).catch(function (error) {
        if (dialog.open && current === opening) showFailure(error);
      });
    }

    cancel.addEventListener('click', function () {
      if (!saving) dialog.close();
    });
    dialog.addEventListener('cancel', function (event) {
      if (saving) event.preventDefault();
    });
    confirm.addEventListener('click', function () {
      if (saving) return;
      if (!prepared) {
        prepare();
        return;
      }
      saving = true;
      confirm.disabled = true;
      cancel.disabled = true;
      status.textContent = '正在发布并核对结果…';
      request('draft_publication', {
        draft: preview,
        confirmation: prepared.confirmation,
        version: prepared.version
      }).then(showResult).catch(showFailure).finally(function () {
        saving = false;
        cancel.disabled = false;
        confirm.disabled = false;
        if (confirm.hidden) cancel.focus();
      });
    });

    return function openPublication(url, result) {
      let target;
      try { target = new URL(url, location.href); } catch (error) { return; }
      if (dialog.open || target.origin !== location.origin ||
        !/^\d+$/.test(target.searchParams.get('p') || '') ||
        !/^[a-f0-9]{64}$/.test(target.searchParams.get('echoes_draft') || '')) return;
      opening++;
      preview = target.href;
      revising = target.searchParams.has('echoes_stock_revision');
      prepared = null;
      heading.textContent = revising ? '更新原手记' : '发布到 Roliyal';
      article.hidden = true;
      status.textContent = '';
      confirm.hidden = true;
      articleLink.hidden = true;
      cancel.textContent = '取消';
      dialog.showModal();
      if (result) {
        try { showResult(result); } catch (error) { showFailure(error); }
      } else {
        prepare();
      }
    };
  };
})();
