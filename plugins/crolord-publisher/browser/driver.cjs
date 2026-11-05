'use strict';
// Independent Playwright adapter. Selector research: MultiPost-Extension (see notices).
const {idOf,statusOf,evidence}=require('./core.cjs');
const HOME='https://weibo.com/',LOGIN='https://weibo.com/login.php',VIDEO='https://weibo.com/upload/channel';
const LOGIN_HOSTS=new Set(['weibo.com','www.weibo.com','passport.weibo.com','passport.weibo.cn','login.sina.com.cn','login.sina.com','weibo.cn','m.weibo.cn']);
class WeiboDriver{
    constructor(context){this.context=context;this.page=null;this.loginOpened=false;}
    async open(url=HOME){
        if(!this.page||this.page.isClosed()){
            this.page=await this.context.newPage();this.page.setDefaultTimeout(15000);
            await this.page.route('**/*',async route=>{const r=route.request();if(r.isNavigationRequest()&&r.frame()===this.page.mainFrame()){
                const u=new URL(r.url());if(u.protocol!=='https:'||!LOGIN_HOSTS.has(u.hostname)){await route.abort();return;}}
                await route.fallback();});
            this.page.on('popup',async popup=>{await popup.close().catch(()=>{});});
        }
        await this.page.goto(url,{waitUntil:'domcontentloaded',timeout:45000});return this.page;
    }
    async identity(){
        if(!this.page||!/^https:\/\/weibo\.com\//.test(this.page.url()))return null;
        const data=await this.page.evaluate(async()=>{try{const r=await fetch('/ajax/config/get',{credentials:'same-origin'});if(!r.ok)return null;const j=await r.json();return j.data||j;}catch{return null;}});
        const uid=String(data?.uid??data?.user?.idstr??'');
        if(!/^\d{5,24}$/.test(uid)||!(data?.islogin===true||data?.islogin===1||data?.user?.idstr))return null;
        return {uid,name:String(data?.user?.screen_name||data?.screen_name||'微博账号')};
    }
    async login(command){
        if(command?.op==='login'||!this.page||this.page.isClosed())await this.open(LOGIN);
        else if(command?.op==='reload')await this.open(LOGIN);
        else if(command?.op){
            const signedIn=await this.identity();let challenge=false;try{await this.challenge();}catch{challenge=true;}if(signedIn&&!challenge)return signedIn;
            const u=new URL(this.page.url());if(!LOGIN_HOSTS.has(u.hostname)||u.protocol!=='https:')throw new Error('当前页面不属于微博登录流程，操作已停止。');
            if(command.op==='click')await this.page.mouse.click(command.x,command.y);
            else if(command.op==='drag'){await this.page.mouse.move(command.x0,command.y0);await this.page.mouse.down();try{await this.page.mouse.move(command.x1,command.y1,{steps:12});}finally{await this.page.mouse.up();}}
            else if(command.op==='type')await this.page.keyboard.insertText(command.text);
            else if(command.op==='key')await this.page.keyboard.press(command.key);
        }
        this.loginOpened=true;return this.identity();
    }
    async screenshot(){if(!this.page||this.page.isClosed())return '';return (await this.page.screenshot({type:'jpeg',quality:65,fullPage:false,timeout:10000})).toString('base64');}
    async requireAccount(job){const who=await this.identity();if(!who||who.uid!==job.account)throw new Error('浏览器尚未登录绑定的微博账号，请在设置中打开登录并核对 UID。');return who;}
    async challenge(){
        const captcha=this.page.locator('.geetest_captcha.geetest_boxShow, .geetest_panel_show, iframe[src*="captcha"]');
        for(let i=0;i<await captcha.count();i++)if(await captcha.nth(i).isVisible())throw new Error('微博要求人工验证；请打开登录窗口完成验证后重试。');
    }
    async button(labels){
        for(const label of labels){const q=this.page.getByRole('button',{name:label,exact:true});const visible=[];for(let i=0;i<await q.count();i++)if(await q.nth(i).isVisible())visible.push(q.nth(i));if(visible.length===1)return visible[0];}
        const q=this.page.locator('span.woo-button-content').filter({hasText:/^(发送|发布)$/});
        const visible=[];for(let i=0;i<await q.count();i++)if(await q.nth(i).isVisible())visible.push(q.nth(i));if(visible.length===1)return visible[0];
        throw new Error('未找到唯一的微博发表按钮，界面可能变化，已停止。');
    }
    async declaration(value){
        if(!value)return;
        const names={1:'AI 生成',2:'虚构演绎',3:'转载',4:'原创'};const label=names[value];
        let radio=this.page.getByRole('radio',{name:label,exact:true});
        if(!await radio.count()){
            const opener=this.page.getByText('内容声明',{exact:true});if(await opener.count()===1)await opener.click();radio=this.page.getByRole('radio',{name:label,exact:true});
        }
        if(await radio.count()!==1)throw new Error('微博页面未提供所选内容声明，未忽略该要求或自动发表。');
        await radio.check();if(!await radio.isChecked())throw new Error('内容声明未选中，已停止。');
    }
    async prepare(job,files,progress){
        await this.open(job.format==='video'?VIDEO:HOME);await this.requireAccount(job);await this.challenge();
        if(job.format==='video'){
            const upload=this.page.locator('button[id^="video_button_upload_"]');
            if(await upload.count()===1){const chooser=this.page.waitForEvent('filechooser',{timeout:15000});await upload.click();await (await chooser).setFiles(files);}
            else{const input=this.page.locator('input[type="file"][accept*="video"],input[type="file"][accept*="mp4"]');if(await input.count()!==1)throw new Error('微博视频上传控件不兼容，已停止。');await input.setInputFiles(files);}
            const title=this.page.locator('input[placeholder="填写标题（0～30个字）"]');await title.waitFor({state:'visible',timeout:120000});await title.fill(job.video_title);
        }else{
            const composer=this.page.locator('textarea[placeholder="有什么新鲜事想分享给大家？"]');await composer.waitFor({state:'visible'});
            let input=this.page.locator('input[type="file"]').first();
            if(!await input.count()){const opener=this.page.getByText('图片',{exact:true});if(await opener.count()!==1)throw new Error('微博图片上传控件未出现，已停止。');await opener.click();input=this.page.locator('input[type="file"]').first();}
            await input.setInputFiles(files);
        }
        await progress('uploading');const caption=this.page.locator('textarea[placeholder="有什么新鲜事想分享给大家？"]');await caption.fill(job.caption);await this.declaration(job.statement);
        // Native upload must finish. A single submit is used; never a click retry loop.
        const until=Date.now()+(job.format==='video'?600000:180000);let ready=false;
        while(Date.now()<until){
            await this.challenge();
            const spinners=this.page.locator('[class*="Image_loading_"]');let loading=0;for(let i=0;i<await spinners.count();i++)if(await spinners.nth(i).isVisible())loading++;
            const count=job.format==='video'?1:await this.page.locator('i[title="删除"]').count();
            const button=await this.button(job.format==='video'?['发布']:['发送','发布']);
            const disabled=await button.evaluate(el=>{const b=el.closest('button,[role="button"]')||el;return b.disabled===true||b.getAttribute('aria-disabled')==='true'||/disabled/.test(b.className);});
            if(!loading&&count===job.media.length&&!disabled){ready=true;break;}
            await new Promise(r=>setTimeout(r,1500));
        }
        if(!ready)throw new Error('微博上传或视频转码未在等待期内完成，未点击发表。');
        const who=await this.requireAccount(job);const text=await caption.inputValue();if(text!==job.caption)throw new Error('微博输入框未保留完整文案，未点击发表。');
        return {account:who.uid,caption:text,hashes:job.media.map(m=>m.sha256),count:job.media.length};
    }
    async publish(job,onReceipt){
        let received='';let rejected=false;const handlers=[];
        const listener=response=>{
            const work=(async()=>{try{
                const u=new URL(response.url());if(u.hostname!=='weibo.com'||u.pathname!=='/ajax/statuses/update'||response.request().method()!=='POST')return;
                if(!response.ok()){rejected=true;return;}const j=await response.json();const s=statusOf(j);const id=idOf(s);
                if((j.ok===1||j.ok===true)&&id&&!received){received=id;await onReceipt(id);}
                else if(j.ok===0)rejected=true;
            }catch{/* An unreadable or unconfirmed response remains unknown. */}})();handlers.push(work);
        };
        this.page.on('response',listener);
        try{
            const button=await this.button(job.format==='video'?['发布']:['发送','发布']);await button.click({timeout:20000});
            const until=Date.now()+60000;while(!received&&!rejected&&Date.now()<until)await new Promise(r=>setTimeout(r,500));await Promise.allSettled(handlers);
            if(!received)throw new Error(rejected?'微博拒绝了本次发表；请核对账号页面。任务保留发送意图，未自动重发。':'点击发表后未取得真实微博 ID，结果未知，未自动重发。');
            return received;
        }finally{this.page.off('response',listener);}
    }
    async verify(id,job){
        await this.open('https://weibo.com/detail/'+id);await this.requireAccount(job);await this.challenge();
        const json=await this.page.evaluate(async id=>{try{const r=await fetch('/ajax/statuses/show?id='+encodeURIComponent(id),{credentials:'same-origin'});if(!r.ok)return null;return await r.json();}catch{return null;}},id);
        const status=statusOf(json);if(idOf(status)!==id)throw new Error('暂未读取到同一条微博详情，已保留 ID，未重发。');
        if(status.isLongText){const long=await this.page.evaluate(async id=>{try{const r=await fetch('/ajax/statuses/longtext?id='+encodeURIComponent(id),{credentials:'same-origin'});if(!r.ok)return null;return (await r.json()).data;}catch{return null;}},id);if(long?.longTextContent){status.text_raw=long.longTextContent;status.url_struct=long.url_struct||status.url_struct;}}
        return evidence(status,job);
    }
}
module.exports={WeiboDriver,LOGIN_HOSTS,HOME,LOGIN,VIDEO};
