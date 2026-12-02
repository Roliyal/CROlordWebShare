/* No external requests or credentials in previews. */
(() => {
  'use strict';
  const root = document.querySelector('.cseo');
  if (!root) return;
  const form = root.querySelector('#cseo-form');
  const auto = form.querySelector('[name="home_auto"]');
  const descriptionAuto = form.querySelector('[name="home_description_auto"]');
  function render() {
    if (!auto) return;
    root.classList.toggle('cseo-is-auto', auto.checked);
    const read = name => form.querySelector(`[name="${name}"]`)?.value || '';
    root.querySelector('[data-result="site"]').textContent = read('site_name');
    root.querySelector('[data-result="title"]').textContent = auto.checked ? root.dataset.autoTitle : read('home_title');
    const automaticDescription = descriptionAuto ? descriptionAuto.checked : auto.checked;
    form.querySelector('[name="description"]').readOnly = automaticDescription;
    root.querySelector('[data-result="description"]').textContent = automaticDescription ? root.dataset.autoDescription : read('description');
    const result = root.querySelector('.cseo-result-sections');
    result.replaceChildren();
    form.querySelectorAll('.cseo-section').forEach(row => {
      const name = row.querySelector('[data-row="name"]').value;
      const titleAuto = row.querySelector('[data-row="title-auto"]');
      if (titleAuto) {
        row.querySelector('[data-row="custom-title"]').hidden = titleAuto.checked;
        row.querySelector('[data-row="generated-title"]').value = name.trim().slice(0, 80);
      }
      const descriptionAuto = row.querySelector('[data-row="description-auto"]');
      if (descriptionAuto) row.querySelector('[data-row="description"]').readOnly = descriptionAuto.checked;
      if (!name) return;
      const item = document.createElement('div');
      const title = document.createElement('strong');
      const desc = document.createElement('span');
      title.textContent = name;
      desc.textContent = row.querySelector('[data-row="description"]').value;
      item.append(title, desc); result.append(item);
    });
  }
  if (auto) {
    form.addEventListener('input', event => {
      if (event.target.matches('[name="site_name"], [name="home_title"], [name="description"], [data-row="name"], [data-row="description"]')) render();
    });
    form.addEventListener('change', event => {
      if (event.target.matches('[name="home_auto"], [name="home_description_auto"], [data-row="title-auto"], [data-row="description-auto"]')) render();
    });
    render();
  }
  const media = new Map([...form.querySelectorAll('.cseo-media')].map(block => [block.querySelector('input').name, block]));
  function showImage(img, url) {
    if (url) img.setAttribute('src', url);
    else img.removeAttribute('src');
    img.hidden = !url;
  }
  function renderMedia() {
    const share = media.get('image_id');
    const shareUrl = share.dataset.selected || share.dataset.fallback;
    const urls = {
      image_id: shareUrl,
      logo_id: media.get('logo_id').dataset.selected || shareUrl,
      icon_id: media.get('icon_id').dataset.selected || media.get('icon_id').dataset.fallback
    };
    media.forEach((block, key) => {
      showImage(block.querySelector('img'), urls[key]);
      block.querySelector('[data-image-source]').textContent = block.dataset.selected ? '媒体库已选' : block.dataset.fallbackLabel;
      block.querySelector('.cseo-clear').hidden = block.querySelector('input').value === '0';
    });
    showImage(root.querySelector('[data-brand-preview="icon"]'), urls.icon_id);
    showImage(root.querySelector('[data-brand-preview="logo"]'), urls.logo_id);
  }
  media.forEach(block => {
    const input = block.querySelector('input');
    block.querySelector('.cseo-choose').addEventListener('click', () => {
      if (!window.wp?.media) return;
      const picker = window.wp.media({title:'选择 SEO 图片', library:{type:'image'}, multiple:false});
      picker.on('select', () => {
        const selected = picker.state().get('selection').first().toJSON();
        input.value = selected.id;
        block.dataset.selected = selected.url;
        renderMedia();
      });
      picker.open();
    });
    block.querySelector('.cseo-clear').addEventListener('click', () => {
      input.value = '0';
      block.dataset.selected = '';
      renderMedia();
    });
  });
  const checkButton = root.querySelector('#cseo-check');
  const fullButton = root.querySelector('#cseo-full');
  const checkResult = root.querySelector('#cseo-check-result');
  const transport = root.querySelector('#cseo-baidu-transport');
  const transportButton = root.querySelector('#cseo-baidu-transport-button');
  const transportConsent = root.querySelector('#cseo-baidu-http-consent');
  const transportResult = root.querySelector('#cseo-baidu-transport-result');
  let checking = false;
  let pending = Number(root.querySelector('.cseo-deliveries')?.dataset.pending) || 0;
  let nextDue = Number(root.querySelector('.cseo-deliveries')?.dataset.nextDue) || 0;
  let pollTimer = null, pollCount = 0;
  function updateCheckControls() {
    if (checkButton) checkButton.disabled = checking || (pending > 0 && nextDue * 1000 <= Date.now());
    if (fullButton) fullButton.disabled = checking || pending > 0;
    root.querySelectorAll('.cseo-baidu-retry').forEach(button => { button.disabled = checking || pending > 0; });
  }
  function updateTransportControl() {
    if (!transportButton) return;
    transportButton.disabled = checking || (transport.dataset.enabled !== '1' && !transportConsent.checked);
    transportButton.textContent = transport.dataset.enabled === '1' ? '后续恢复 HTTPS' : '启用官方 HTTP 并试提交';
  }
  function showDelivery(html) {
    const parsed = new DOMParser().parseFromString(html, 'text/html');
    root.querySelector('#cseo-delivery').replaceChildren(...parsed.body.childNodes);
    pending = Number(root.querySelector('.cseo-deliveries')?.dataset.pending) || 0;
    nextDue = Number(root.querySelector('.cseo-deliveries')?.dataset.nextDue) || 0;
  }
  async function dispatch(manual, full = false, baidu = false) {
    if (checking || !root.dataset.ajax) return;
    if (pollTimer !== null) { clearTimeout(pollTimer); pollTimer = null; }
    checking = true;
    updateTransportControl();
    updateCheckControls();
    if (checkButton) { checkButton.disabled = true; checkButton.textContent = '正在核验并提交…'; }
    if (checkResult) checkResult.textContent = '正在使用已保存凭据读取真实接口回执…';
    const body = new URLSearchParams({action:'crolord_seo_delivery', _ajax_nonce:root.dataset.nonce});
    if (manual) body.set('check','1');
    if (full) { body.delete('check'); body.set('full','1'); }
    if (baidu) { body.delete('check'); body.delete('full'); body.set('retry_baidu','1'); }
    try {
      const response = await fetch(root.dataset.ajax, {method:'POST', credentials:'same-origin', body});
      const data = await response.json();
      if (!data.success || typeof data.data?.html !== 'string') throw new Error('No confirmed status');
      // HTML is rendered by our capability + nonce protected, same-origin status endpoint.
      showDelivery(data.data.html);
      if (Number.isInteger(data.data.pending) && data.data.pending >= 0) pending = data.data.pending;
      if (Number.isInteger(data.data.next_due) && data.data.next_due >= 0) nextDue = data.data.next_due;
      const delayed = pending > 0 && nextDue * 1000 > Date.now() + 5000;
      if (checkResult) checkResult.textContent = pending > 0 ? (delayed ? `还有 ${pending} 项等待接口配额或重试时间；不会持续请求，后台将到期继续。` : `还有 ${pending} 项排队，正在自动更新批次进度…`) : (data.data.processed ? '本轮队列处理完成。接口回执、官方报告与收录请分别核对。' : '已有后台检查正在处理，或当前暂停索引；请稍后刷新状态。');
      if (pending > 0 && !delayed && pollCount < 12) { pollCount++; pollTimer = setTimeout(()=>dispatch(false),5000); }
    } catch (error) {
      if (checkResult) checkResult.textContent = '本次没有取得检查回执；后台可能仍在处理，请稍后刷新查看。';
    } finally {
      checking = false;
      updateTransportControl();
      updateCheckControls();
      if (checkButton) checkButton.textContent = '检查凭据（仅首页）';
    }
  }
  if (checkButton) checkButton.addEventListener('click', () => dispatch(true));
  if (fullButton) fullButton.addEventListener('click', () => { pollCount = 0; dispatch(false,true); });
  const inspecting = new Set();
  root.addEventListener('click', async event => {
    if (event.target.closest('.cseo-baidu-retry')) { pollCount = 0; dispatch(false,false,true); return; }
    const copy = event.target.closest('.cseo-copy-url');
    if (copy) {
      const url = copy.closest('[data-url]')?.dataset.url;
      if (!url) return;
      try { await navigator.clipboard.writeText(url); copy.textContent = '网址已复制'; }
      catch { copy.textContent = '请复制上方网址'; }
      return;
    }
    const button = event.target.closest('.cseo-inspect-url');
    if (!button || !root.dataset.ajax) return;
    const row = button.closest('[data-url]'), url = row?.dataset.url, output = row?.querySelector('.cseo-url-inspection');
    if (!url || !output || inspecting.has(url)) return;
    inspecting.add(url); button.disabled = true;
    output.textContent = '正在只读回查 Google 官方索引记录；不会重新提交通知…';
    try {
      const response = await fetch(root.dataset.ajax,{method:'POST',credentials:'same-origin',body:new URLSearchParams({action:'crolord_seo_inspect_url',_ajax_nonce:root.dataset.nonce,url})});
      const data = await response.json();
      if (!data.success || typeof data.data?.html !== 'string' || typeof data.data?.message !== 'string') throw new Error('Unconfirmed inspection');
      if (data.data.html) { const parsed = new DOMParser().parseFromString(data.data.html,'text/html'); output.replaceChildren(...parsed.body.childNodes); }
      else output.textContent = data.data.message;
    } catch { output.textContent = '本次未取得官方核对结果；提交回执与队列保持原样。'; }
    finally { inspecting.delete(url); button.disabled = false; }
  });
  if (transportButton) {
    transportConsent.addEventListener('change', updateTransportControl);
    transportButton.addEventListener('click', async () => {
      if (checking || !root.dataset.ajax) return;
      const enable = transport.dataset.enabled !== '1';
      if (enable && !transportConsent.checked) return;
      checking = true; updateTransportControl();
      updateCheckControls();
      if (checkButton) checkButton.disabled = true;
      transportResult.textContent = enable ? '正在记录本次明确授权并读取百度提交回执…' : '正在恢复后续 HTTPS 提交…';
      const body = new URLSearchParams({action:'crolord_seo_baidu_transport',_ajax_nonce:transport.dataset.nonce,mode:enable?'official_http':'https'});
      if (enable) body.set('consent','allow_token_over_http');
      try {
        const response = await fetch(root.dataset.ajax,{method:'POST',credentials:'same-origin',body});
        const data = await response.json();
        if (!data.success || typeof data.data?.enabled !== 'boolean' || typeof data.data?.html !== 'string') throw new Error('Unconfirmed consent');
        transport.dataset.enabled = data.data.enabled ? '1' : '0';
        transport.querySelector('[data-transport-consent]').hidden = data.data.enabled;
        transportConsent.checked = false;
        transport.querySelector('[data-transport-status]').textContent = data.data.enabled ? '已授权使用百度官方 HTTP 地址；推送 Token 和公开网址会经明文传输。' : '当前使用 HTTPS 并校验证书，不会自动降级。';
        showDelivery(data.data.html);
        transportResult.textContent = data.data.enabled ? '已记录 HTTP 授权；请查看百度的实际提交回执。' : '后续已恢复 HTTPS；HTTP 授权已移除。';
      } catch (error) {
        transportResult.textContent = '本次未取得确认，配置可能已更新；请刷新页面核对，不要重复提交。';
      } finally {
        checking = false; updateTransportControl();
        updateCheckControls();
      }
    });
    updateTransportControl();
  }
  // Saving already queued the changed URLs; this request only dispatches that queue.
  updateCheckControls();
  if (root.dataset.saved === '1' || (pending > 0 && nextDue * 1000 <= Date.now())) dispatch(false);
})();
