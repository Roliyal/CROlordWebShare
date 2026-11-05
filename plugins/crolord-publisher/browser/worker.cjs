'use strict';
const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto');
const {VERSION,atomic,read,journalKey,safeURL,updateBundle}=require('./core.cjs');
const {WeiboDriver}=require('./driver.cjs');
const {chromium}=require('playwright');
const ROOT=process.env.CROLORD_BROWSER_DATA||'/data';
const sleep=ms=>new Promise(r=>setTimeout(r,ms));
class Client{
    constructor(config){this.config=config;this.origin=new URL(config.site).origin;}
    endpoint(op){const u=new URL(this.config.site.replace(/\/$/,'')+'/');u.searchParams.set('rest_route','/crolord-publisher/v3/weibo-browser/'+op);return u;}
    headers(extra={}){return {'Content-Type':'application/json','Authorization':'Bearer '+this.config.token,'X-Crolord-Device':this.config.device,'X-Crolord-Token':this.config.token,...extra};}
    async call(op,data={},anonymous=false){
        const response=await fetch(this.endpoint(op),{method:'POST',headers:anonymous?{'Content-Type':'application/json'}:this.headers(),body:JSON.stringify(data),redirect:'error',signal:AbortSignal.timeout(30000)});
        if(!response.ok){const err=new Error(response.status===401?'浏览器配对已失效，请在后台重新配对。':'站点接口未完成请求，HTTP '+response.status+'；请查看 Publisher 队列。');err.http=response.status;throw err;}
        const value=await response.json();if(!value||value.code)throw new Error('站点返回非预期数据。');return value;
    }
    async download(media,job,destination){
        const url=safeURL(media.url,this.origin);if(!Number.isSafeInteger(media.size)||media.size<1||media.size>1073741824||!/^[a-f0-9]{64}$/.test(media.sha256))throw new Error('媒体清单无效。');
        const r=await fetch(url,{headers:this.headers({'X-Crolord-Lease':job.lease}),redirect:'error',signal:AbortSignal.timeout(600000)});if(!r.ok||!r.body)throw new Error('媒体下载失败，未继续上传。');
        const hash=crypto.createHash('sha256');const fd=fs.openSync(destination,'wx',0o600);let total=0;
        try{for await(const chunk of r.body){total+=chunk.length;if(total>media.size)throw new Error('媒体长度超出快照，已停止。');hash.update(chunk);let offset=0;while(offset<chunk.length)offset+=fs.writeSync(fd,chunk,offset,chunk.length-offset);}fs.fsyncSync(fd);}finally{fs.closeSync(fd);}
        if(total!==media.size||hash.digest('hex')!==media.sha256)throw new Error('媒体下载哈希或长度不一致，已停止。');
    }
}
async function pair(site,code,repair=false){
    const u=new URL(site);if(u.protocol!=='https:'||u.username||u.password||u.search||u.hash)throw new Error('请填写本站 HTTPS 地址。');if(!/^[a-f0-9]{32}$/.test(code))throw new Error('配对码格式无效。');
    const existing=read(path.join(ROOT,'config.json'));
    if(existing?.token){
        if(!repair||new URL(existing.site).href.replace(/\/$/,'')!==u.href.replace(/\/$/,''))throw new Error('已有配对或站点不同，未覆盖。请先核对本站设置。');
        try{await new Client(existing).call('probe');throw new Error('现有配对仍有效，不替换。');}catch(e){if(e.http!==401)throw e;}
    }
    const device=crypto.randomUUID(),client=new Client({site:u.href.replace(/\/$/,''),device,token:''});
    const result=await client.call('pair',{code,device},true);if(!/^[a-f0-9]{64}$/.test(result.token)||result.device!==device||result.protocol!==1)throw new Error('配对响应无效。');
    atomic(path.join(ROOT,'config.json'),JSON.stringify({site:client.config.site,device,token:result.token}));console.log('浏览器组件配对成功。');
}
function recordHealth(connected,status){
    atomic(path.join(ROOT,'health.json'),JSON.stringify({instance:process.env.CROLORD_BROWSER_INSTANCE_ID||'',version:VERSION,at:Date.now(),connected,status}));
}
function validPoll(r){return !!r&&typeof r.enabled==='boolean'&&typeof r.account==='string'&&Number.isFinite(r.login_until)&&typeof r.preview==='boolean'&&r.command!==null&&typeof r.command==='object';}
async function run(){
    fs.rmSync(path.join(ROOT,'busy.json'),{force:true});const config=read(path.join(ROOT,'config.json'));if(!config?.token)throw new Error('尚未配对，请先运行安装脚本。');const client=new Client(config);
    recordHealth(false,'正在连接站点');
    let context,driver,lastUse=0,lastUpdate=0,status='组件在线，等待任务',who=null,failures=0,pause=false;
    const open=async()=>{if(!context){context=await chromium.launchPersistentContext(path.join(ROOT,'profile'),{headless:false,chromiumSandbox:true,viewport:{width:960,height:720},acceptDownloads:false,locale:'zh-CN',permissions:[],timeout:45000});driver=new WeiboDriver(context);}lastUse=Date.now();return driver;};
    const close=async()=>{if(context)await context.close().catch(()=>{});context=null;driver=null;who=null;};
    process.once('SIGTERM',()=>{close().finally(()=>process.exit(0));});process.once('SIGINT',()=>{close().finally(()=>process.exit(0));});
    async function task(job){
        atomic(path.join(ROOT,'busy.json'),JSON.stringify({job:job.id}));const dir=path.join(ROOT,'media',String(job.id));fs.mkdirSync(dir,{recursive:true,mode:0o700});
        const journalFile=path.join(ROOT,'journal',journalKey(job)+'.json');let log=read(journalFile,{}),phase='account',heartbeatError=null;
        const api=(op,data={})=>client.call(op,{id:job.id,lease:job.lease,...data});
        const journal=values=>{log={...log,...values};atomic(journalFile,JSON.stringify(log));};
        const progress=async next=>{phase=next;if(heartbeatError)throw heartbeatError;await api('progress',{phase});recordHealth(true,'任务心跳通过');};
        const timer=setInterval(()=>{api('progress',{phase}).then(()=>recordHealth(true,'任务心跳通过')).catch(e=>{heartbeatError=e;recordHealth(false,'任务心跳未完成');});},25000);
        try{
            const browser=await open();
            let id=job.remote_ids?.[0]||log.id;
            if(log.stage==='intent'&&!id)throw new Error('本地日志显示已点击或即将发表但没有回执。请核对平台，确认未发出后在队列勾选确认再重试。');
            if(!id){
                await progress('media');const files=[];
                for(let i=0;i<job.media.length;i++){const m=job.media[i],f=path.join(dir,`${i}.${m.ext==='mp4'?'mp4':m.ext==='jpg'?'jpg':'png'}`);fs.rmSync(f,{force:true});await client.download(m,job,f);files.push(f);}
                await progress('composer');const e=await browser.prepare(job,files,progress);await progress('checking');
                journal({stage:'armed',hash:job.payload_hash});const result=await api('authorize',{evidence:e});if(!result.allowed)throw new Error('站点未授予本次发表许可。');
                // Both durable checkpoints precede the ONE click; ambiguous results cannot re-click.
                journal({stage:'intent',at:Date.now()});if(heartbeatError)throw heartbeatError;
                id=await browser.publish(job,async actual=>{journal({stage:'receipt',id:actual});await api('receipt',{remote_id:actual});});await api('receipt',{remote_id:id});
            }else{
                // Existing IDs are read only. Store recovered receipts before verification.
                await api('receipt',{remote_id:String(id)});
            }
            await progress('verifying');let e,last;
            for(let i=0;i<4;i++){try{e=await browser.verify(String(id),job);break;}catch(error){last=error;await sleep(2000*(i+1));}}
            if(!e)throw last;await api('result',{state:'succeeded',evidence:e});journal({stage:'done'});status='同一条微博回执核对通过';
        }catch(error){
            status=error instanceof Error&&/^[\u0000-\u007f]*$/.test(error.message)?'浏览器连接或页面操作未完成，请查看队列并检查登录':String(error.message).slice(0,240);
            if(status.includes('尚未登录')||status.includes('人工验证'))pause=true;
            await api('result',{state:'failed',message:status}).catch(()=>{});
        }finally{clearInterval(timer);fs.rmSync(path.join(ROOT,'busy.json'),{force:true});fs.rmSync(dir,{recursive:true,force:true});lastUse=Date.now();}
    }
    try{
        while(true){
            try{
                let preview='';
                const response=await client.call('poll',{version:VERSION,status,pause,...(who||{}),...(preview?{preview}:{})});if(!validPoll(response))throw new Error('站点返回了不兼容的组件响应。');recordHealth(true,'站点认证与轮询通过');failures=0;pause=false;
                if(response.login_until*1000>Date.now()){
                    if(!response.preview){if(context&&Date.now()-lastUse>60000)await close();await sleep(10000);continue;}
                    const browser=await open();let ack='';
                    try{who=await browser.login(response.command);status=who?'已登录，核对 UID 后启用自动发布':'请在预览中选择扫码登录，验证需本人完成';ack=response.command?.id||'';}
                    catch(e){status='微博登录页面未完成，请刷新登录页或检查服务器网络';ack=response.command?.id||'';}
                    const screen=response.preview?await browser.screenshot():'';
                    await client.call('poll',{version:VERSION,status,...(who||{}),ack,...(screen?{preview:screen}:{})});
                    await sleep(2000);continue;
                }
                if(driver?.loginOpened)await close();
                // Automatic code updates happen only between jobs, never during an upload/submit.
                if(Date.now()-lastUpdate>600000){
                    lastUpdate=Date.now();const bundle=await client.call('package');
                    if(bundle.version!==VERSION){await close();updateBundle(bundle,ROOT);console.log('运行代码已校验并更新。');return 75;}
                }
                if(response.enabled){const claimed=await client.call('claim');if(claimed.job){await task(claimed.job);continue;}}
                if(context&&Date.now()-lastUse>120000)await close();await sleep(30000);
            }catch(e){
                failures++;status=e.http===401?'配对权限已撤销，请重新配对':(e.http?'组件请求未完成 · HTTP '+e.http+'，请检查站点 REST 或安全插件':'组件请求未完成，请检查站点 REST、TLS 与服务器网络');recordHealth(false,status);console.error(status);
                await close();await sleep(Math.min(60000,10000*failures));
            }
        }
    }finally{await close();}
}
if(require.main===module){
    (async()=>{if(process.argv[2]==='pair'){let input='';for await(const chunk of process.stdin)input+=chunk;const data=JSON.parse(input);await pair(data.site,data.code,process.argv[3]==='repair');return 0;}if(process.argv[2])throw new Error('不支持该命令。');return run();})().then(code=>process.exit(code||0)).catch(()=>{console.error('组件操作失败；请检查私有配置、浏览器运行环境与配对状态。未输出账号资料。');process.exit(1);});
}
module.exports={Client,pair,run,recordHealth,validPoll};
