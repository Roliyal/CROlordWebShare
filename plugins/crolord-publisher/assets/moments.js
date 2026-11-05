(() => {
    'use strict';
    const root = document.querySelector('#cp-moments'), config = window.CrolordMoments;
    if (!root || !config) return;
    const form = root.querySelector('#cp-moments-compose-form'), settings = root.querySelector('#cp-moments-config-form');
    const notice = root.querySelector('.cp-moments-notice'), status = root.querySelector('.cp-moments-status'), login = root.querySelector('.cp-moments-login');
    const list = root.querySelector('.cp-moments-jobs'), publish = root.querySelector('.cp-moments-publish');
    const type = form.elements.format, text = form.elements.text, article = form.elements.post_id;
    let busy = true, online = false, stopped = false, uncertain = false, clientRequestId = '', capabilities = null;
    let images = [], video = null, cover = null, loginId = '', loginExpires = 0, pollTimer = 0, pollFailures = 0, loginGeneration = 0, polling = false;
    const formats = {text:'文字',images:'图片',video:'视频',link:'文章链接'};
    const states = {queued:'等待执行',preparing:'准备媒体',submitting:'正在提交',accepted:'平台已接收 · 等待核验',unknown:'发表结果待核对 · 不会自动重发',succeeded:'发布成功',failed:'执行失败',cancelled:'已取消'};
    const messages = {online:'已登录',offline:'微信未登录',disconnected:'微信未连接',unconfigured:'尚未配置执行服务',verification_required:'微信要求本人验证，请在手机端处理',expired:'登录已过期，需要重新扫码',scanned:'已扫码，请在手机上确认',waiting:'等待扫码',pending:'等待扫码',unavailable:'执行服务暂不可用'};
    function say(message) { notice.textContent = message || ''; }
    function clearLogin() { loginGeneration++;clearTimeout(pollTimer); pollTimer = 0; loginId = ''; loginExpires = 0; login.hidden = true; login.querySelector('img').removeAttribute('src'); }
    function valid() { return type.value === 'text' ? !!text.value.trim() : type.value === 'images' ? images.length > 0 : type.value === 'video' ? !!video && !!cover : type.value === 'link' && !!article.value; }
    function controls() {
        root.querySelectorAll('button').forEach(button => { button.disabled = busy; });
        const start = root.querySelector('[data-moments-action="login"]');
        const native = (config.config.transport || 'native') === 'native';
        const routeReady = native || /^[0-9]{2,8}$/.test(config.config.region_id || '') || /^[0-9]{6}$/.test(config.config.aid || '');
        if (start) start.disabled = busy || !config.config.configured || !routeReady || !!loginId;
        const report = root.querySelector('[data-moments-action="report_device_restriction"]');
        if (report) report.disabled = busy || !config.canManage || !!config.config.device_restriction_reported;
        const supported = !native || (capabilities?.[type.value]?.implemented === true && capabilities?.[type.value]?.enabled === true);
        publish.disabled = busy || uncertain || !online || !config.config.enabled || !supported || !valid();
        for (const option of type.options) option.disabled = native && !(capabilities?.[option.value]?.implemented === true && capabilities?.[option.value]?.enabled === true);
    }
    function changed() { if (!uncertain) clientRequestId = ''; controls(); }
    function uuid() {
        if (!window.crypto || !window.crypto.getRandomValues) throw Error('当前浏览器无法生成发布请求编号。');
        if (window.crypto.randomUUID) return window.crypto.randomUUID();
        const bytes = window.crypto.getRandomValues(new Uint8Array(16)); bytes[6] = (bytes[6] & 15) | 64; bytes[8] = (bytes[8] & 63) | 128;
        const hex = Array.from(bytes, b => b.toString(16).padStart(2,'0')).join('');
        return hex.slice(0,8)+'-'+hex.slice(8,12)+'-'+hex.slice(12,16)+'-'+hex.slice(16,20)+'-'+hex.slice(20);
    }
    async function request(operation, data = {}) {
        const body = new URLSearchParams({action:'crolord_publisher_moments',nonce:config.nonce,operation});
        Object.entries(data).forEach(([key,value]) => body.set(key, Array.isArray(value) ? JSON.stringify(value) : String(value)));
        const controller = new AbortController(), timer = setTimeout(() => controller.abort(), 25000);
        try {
            const response = await fetch(config.ajax,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8'},body,signal:controller.signal});
            const result = await response.json();
            if (!response.ok || !result.success) { const error = Error(result.data?.message || '本次操作未完成。'); error.status = response.status; throw error; }
            return result.data;
        } finally { clearTimeout(timer); body.delete('token'); }
    }
    function renderRestriction(value) {
        if (typeof value?.device_restriction_reported==='boolean') config.config.device_restriction_reported=value.device_restriction_reported;
        const reported=!!config.config.device_restriction_reported;
        if (reported) {config.config.enabled=false;if(settings?.elements.enabled)settings.elements.enabled.checked=false;}
        const output=root.querySelector('.cp-moments-restriction');
        if(output){output.hidden=!reported;output.textContent=reported?'你已报告手机提示辅助设备限制，已暂停本站新任务；节点无法解除此限制。':'';}
    }
    function renderStatus(value) {
        if(typeof value?.configured==='boolean')config.config.configured=value.configured;
        if(typeof value?.enabled==='boolean')config.config.enabled=value.enabled;
        renderRestriction(value);
        const state = value?.state || 'offline'; online = state === 'online';
        capabilities = value?.capabilities || null;
        const output = root.querySelector('.cp-moments-capabilities');
        if (output) output.textContent = (config.config.transport || 'native') === 'native'
            ? Object.entries(formats).map(([kind,label]) => { const cap = capabilities?.[kind]; return label+'：'+(cap?.implemented !== true ? '暂未支持' : cap?.enabled !== true ? '未启用' : cap?.verified === true ? '已核验' : '实验功能，待真实账号验证'); }).join(' · ')
            : '兼容节点：发布结果以本人朋友圈回读核验为准。';
        const account = value?.account?.name || value?.account?.id || '';
        status.textContent = [messages[state] || '登录状态尚未核验', account, value?.message || ''].filter(Boolean).join(' · ');
        if (online || ['verification_required','expired','disconnected','unconfigured'].includes(state)) clearLogin();
        controls();
    }
    function rowButton(row, operation, id, label) {
        const button = document.createElement('button'); button.type='button';button.className='button';button.dataset.momentsAction=operation;button.dataset.jobId=id;button.textContent=label;row.append(button);
    }
    function renderJobs(rows) {
        const jobs = Array.isArray(rows) ? rows : Array.isArray(rows?.jobs) ? rows.jobs : [];
        list.replaceChildren();
        if (!jobs.length) { const empty=document.createElement('p');empty.textContent='暂无朋友圈发布记录。';list.append(empty);return; }
        for (const job of jobs) {
            const row=document.createElement('article');row.className='cp-moments-job';row.dataset.state=job.state || 'unknown';
            const head=document.createElement('div');head.className='cp-moments-job-head';
            const kind=document.createElement('strong');kind.textContent=formats[job.format] || '朋友圈';
            const label=document.createElement('span');label.className='cp-moments-job-state';label.textContent=job.outcome==='rejected'?'微信明确拒绝':job.outcome==='preparation_failed'?'发表前已停止':states[job.state] || states.unknown;head.append(kind,label);row.append(head);
            const content = job.text || job.title || '';
            if (content) {const p=document.createElement('p');p.textContent=content;row.append(p);}
            const message=job.message || job.error || job.error_text || '';
            if (message) {const p=document.createElement('p');p.textContent=message;row.append(p);}
            if (typeof job.diagnostic_code==='string' && /^[a-z][a-z0-9_]{0,47}$/.test(job.diagnostic_code)) {const p=document.createElement('p');p.className='cp-moments-diagnostic';p.textContent='诊断码：'+job.diagnostic_code;row.append(p);}
            const id=document.createElement('p');id.className='cp-moments-job-id';id.textContent='任务 '+String(job.id || '')+(job.remote_id?' · 朋友圈 ID '+String(job.remote_id):'');row.append(id);
            if (job.id && ['accepted','unknown'].includes(job.state)) rowButton(row,'refresh',job.id,'核对发布结果');
            if (job.id && ['queued','preparing'].includes(job.state)) rowButton(row,'cancel',job.id,'取消待发布任务');
            list.append(row);
        }
    }
    async function readJobs() { renderJobs(await request('jobs')); }
    async function poll() {
        clearTimeout(pollTimer);pollTimer=0;
        if (stopped || !loginId || document.hidden || polling) return;
        if (Date.now() >= loginExpires) {clearLogin();say('本次二维码已过期，可主动重新扫码连接。');controls();return;}
        if (busy) {pollTimer=setTimeout(poll,4000);return;}
        const generation=loginGeneration,id=loginId;polling=true;
        try {
            const result=await request('login_poll',{login_id:id});
            if(stopped || generation!==loginGeneration || id!==loginId)return;
            pollFailures=0;
            if (result.state==='online') {renderStatus(result);say('微信账号登录已核验。');return;}
            if (['verification_required','expired','failed','cancelled','offline'].includes(result.state)) {clearLogin();status.textContent=result.message || messages[result.state] || '本次登录未完成。';controls();return;}
            status.textContent=result.message || messages[result.state] || '等待扫码确认。';
            pollTimer=setTimeout(poll,5000);
        } catch (error) {
            if(stopped || generation!==loginGeneration || id!==loginId)return;
            pollFailures++;
            if (pollFailures>=5) {clearLogin();say('扫码状态暂未确认，请检测登录状态；不会自动重新登录。');controls();return;}
            say('扫码状态暂未确认，正在核对同一次扫码。');pollTimer=setTimeout(poll,Math.min(30000,5000*2**pollFailures));
        } finally {polling=false;}
    }
    function safeImage(url) {try {const parsed=new URL(url,location.href);return ['https:','http:'].includes(parsed.protocol)?parsed.href:'';}catch {return '';}}
    function preview(target, values, remove) {
        target.replaceChildren();
        values.forEach((value,index) => {
            const figure=document.createElement('figure');figure.className='cp-moments-media-item';const source=safeImage(value.sizes?.thumbnail?.url || value.url || '');
            if (source) {const img=document.createElement('img');img.src=source;img.alt=value.alt || value.filename || '';img.referrerPolicy='no-referrer';figure.append(img);}
            const button=document.createElement('button');button.type='button';button.textContent='移除';button.addEventListener('click',()=>{remove(index);changed();});figure.append(button);target.append(figure);
        });
    }
    function mediaViews() {
        preview(root.querySelector('.cp-moments-images'),images,index=>{images.splice(index,1);mediaViews();});
        preview(root.querySelector('.cp-moments-cover'),cover?[cover]:[],()=>{cover=null;mediaViews();});
        root.querySelector('.cp-moments-video-name').textContent=video?video.filename || '已选择视频':'';
    }
    function fields() {
        root.querySelector('.cp-moments-image-fields').hidden=type.value!=='images';root.querySelector('.cp-moments-video-fields').hidden=type.value!=='video';root.querySelector('.cp-moments-link-fields').hidden=type.value!=='link';
        changed();
    }
    root.addEventListener('click',async event => {
        const media=event.target.closest('[data-moments-media]');
        if (media) {
            event.preventDefault();if(busy || !window.wp?.media)return;
            const kind=media.dataset.momentsMedia, picker=wp.media({title:kind==='video'?'选择 MP4 视频':kind==='cover'?'选择视频封面':'选择朋友圈图片',library:{type:kind==='video'?'video':'image'},multiple:kind==='images'});
            picker.on('select',()=>{
                const selected=picker.state().get('selection').toJSON();
                if(kind==='video') {if(selected[0]?.mime!=='video/mp4'){say('请选择 MP4 视频。');return;}video=selected[0];}
                else {if(selected.some(x=>!['image/jpeg','image/png'].includes(x.mime))){say('请选择 JPEG 或 PNG 图片。');return;}if(kind==='images'){if(selected.length>9){say('最多选择九张图片。');return;}images=selected;}else cover=selected[0] || null;}
                mediaViews();changed();
            });picker.open();return;
        }
        const button=event.target.closest('[data-moments-action]');
        if(!button || busy)return;event.preventDefault();const operation=button.dataset.momentsAction;
        busy=true;controls();say('正在处理…');
        try {
            if(operation==='login') {
                clearLogin();const result=await request('login');
                if(typeof result.login_id!=='string'||!result.login_id||typeof result.qr_data_url!=='string'||result.qr_data_url.length>1048576||!/^data:image\/(?:png|jpe?g);base64,[A-Za-z0-9+/]+={0,2}$/.test(result.qr_data_url))throw Error('执行服务没有返回有效的微信登录二维码。');
                loginId=result.login_id;loginExpires=Date.now()+Math.max(1,Math.min(300,Number(result.expires_in)||180))*1000;pollFailures=0;
                login.querySelector('img').src=result.qr_data_url;login.hidden=false;status.textContent='等待本人扫码确认。';say('');pollTimer=setTimeout(poll,4000);
            } else if(operation==='status') {renderStatus(await request('status'));say('登录状态已检测。');}
            else if(operation==='disconnect') {clearLogin();renderStatus(await request('disconnect'));say('已断开微信连接。');}
            else if(operation==='report_device_restriction') {const result=await request('report_device_restriction');config.config.enabled=!!result.enabled;renderRestriction(result);say('已按你的手机提示暂停本站发布；微信会话和原任务结果保持不变。');}
            else if(operation==='jobs') {await readJobs();say('发布记录已刷新。');}
            else if(['refresh','cancel'].includes(operation)) {await request(operation,{id:button.dataset.jobId});await readJobs();say(operation==='refresh'?'已核对发布记录；没有重发。':'已更新待发布任务。');}
        } catch(error) {say(error.message || '操作未完成，请检测执行服务状态。');}
        finally {busy=false;controls();}
    });
    if(settings)settings.addEventListener('submit',async event=>{
        event.preventDefault();if(busy)return;busy=true;controls();
        const wasReported=!!config.config.device_restriction_reported;
        const values={endpoint:settings.elements.endpoint.value,token:settings.elements.token.value,transport:settings.elements.transport?.value || 'native',enabled:settings.elements.enabled.checked?'1':''};settings.elements.token.value='';
        try {const result=await request('config',values);config.config={configured:!!result.configured,enabled:!!result.enabled,transport:result.transport || 'native',device_restriction_reported:!!result.device_restriction_reported};clearLogin();renderStatus(await request('status'));say(wasReported&&result.enabled&&!result.device_restriction_reported?'已按你的操作恢复本站发布调度；这不代表微信设备限制已经解除。':'连接设置已保存。');}
        catch(error){say(error.message || '连接设置未能保存。');}
        finally{values.token='';busy=false;controls();}
    });
    form.addEventListener('submit',async event=>{
        event.preventDefault();if(busy||publish.disabled)return;
        busy=true;controls();say('正在创建发布任务…');
        try {
            if(!clientRequestId)clientRequestId=uuid();
            await request('enqueue',{format:type.value,text:text.value,image_ids:type.value==='images'?images.map(x=>x.id):[],video_id:type.value==='video'?video.id:0,cover_id:type.value==='video'?cover.id:0,post_id:type.value==='link'?article.value:0,client_request_id:clientRequestId});
            form.reset();images=[];video=null;cover=null;clientRequestId='';mediaViews();fields();say('任务已建立，发布结果请查看下方记录。');
            await readJobs();
        } catch(error) {
            if(!error.status||error.status>=500){uncertain=true;say('创建任务的结果尚未确认。请刷新发布记录核对；当前页面不会重复提交。');}
            else say(error.message || '任务尚未建立，请检查内容。');
        } finally {busy=false;controls();}
    });
    type.addEventListener('change',fields);text.addEventListener('input',changed);article.addEventListener('change',changed);
    document.addEventListener('visibilitychange',()=>{if(document.hidden){clearTimeout(pollTimer);pollTimer=0;}else if(loginId&&!stopped)poll();});
    window.addEventListener('pagehide',()=>{stopped=true;clearLogin();});
    renderRestriction(config.config);fields();
    Promise.allSettled([request('status').then(renderStatus),request('jobs').then(renderJobs)]).then(results=>{
        if(results.some(x=>x.status==='rejected'))say('部分状态尚未读取，请主动检测登录状态或刷新发布记录。');busy=false;controls();
    });
})();
