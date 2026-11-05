'use strict';
// Read-only diagnostics. No job claims, browser login, upload, or publishing.
const fs=require('node:fs'),path=require('node:path');
const VERSION='1.19.1';
function siteURL(value){const u=new URL(value);if(u.protocol!=='https:'||u.username||u.password||u.search||u.hash)throw new Error('invalid site');return u.href.replace(/\/$/,'');}
function configAt(root){
    let c;try{c=JSON.parse(fs.readFileSync(path.join(root,'config.json'),'utf8'));}catch(e){if(e.code==='ENOENT')return {code:20,message:'尚未配对。'};return {code:21,message:'本地配对文件不可读取或已损坏，未覆盖。'};}
    try{siteURL(c.site);if(!/^[a-f0-9]{64}$/.test(c.token)||!/^[-a-f0-9]{36}$/.test(c.device))throw new Error();}catch{return {code:21,message:'本地配对格式无效，未覆盖。'};}return {code:0,config:c};
}
async function probe({root='/data',site='',paused=false,request=fetch}={}){
    const result=configAt(root);if(result.code)return result;const c=result.config;
    try{if(site&&siteURL(site)!==siteURL(c.site))return {code:22,message:'当前配对属于其他站点，未覆盖。'};}catch{return {code:22,message:'站点地址无效，未覆盖。'};}
    try{
        const url=new URL(siteURL(c.site)+'/');url.searchParams.set('rest_route','/crolord-publisher/v3/weibo-browser/probe');
        const r=await request(url,{method:'POST',headers:{'Content-Type':'application/json','Authorization':'Bearer '+c.token,'X-Crolord-Token':c.token,'X-Crolord-Device':c.device},body:'{}',redirect:'error',signal:AbortSignal.timeout(15000)});
        if(r.status===401)return {code:23,message:'本站已撤销旧配对；可用后台新配对码重连，保留浏览器资料和任务日志。'};
        if(!r.ok)return {code:24,message:'站点检查未通过 · HTTP '+r.status+'；请检查插件版本、REST 或安全插件，现有配对未修改。'};
        const v=await r.json();if(v?.component!=='crolord-publisher'||v.protocol!==1||v.device!==c.device||typeof v.enabled!=='boolean'||typeof v.busy!=='boolean')return {code:24,message:'站点返回不兼容的诊断数据，现有配对未修改。'};
        if(v.version!==VERSION)return {code:24,message:'站点与安装包版本不同，请先覆盖上传本版本 Publisher。'};
        if(paused&&(v.enabled||v.busy))return {code:25,message:'组件正在启用或处理任务。请先在 Publisher 暂停发布，等当前任务结束后再更新运行环境。'};
        return {code:0,message:'通过：站点 HTTPS、REST 与组件授权；'+(v.enabled?'自动发布已启用。':'自动发布已暂停。'),enabled:v.enabled,busy:v.busy};
    }catch{return {code:24,message:'站点连接/解析未完成，请检查 DNS、TLS、网络及 REST 响应。未修改配对。'};}
}
function health({root='/data',instance=process.env.CROLORD_BROWSER_INSTANCE_ID||'',now=Date.now()}={}){
    try{
        const h=JSON.parse(fs.readFileSync(path.join(root,'health.json'),'utf8'));
        if(h.instance!==instance||h.version!==VERSION||h.connected!==true||!Number.isFinite(h.at)||now-h.at>90000||h.at-now>5000)return {code:27,message:'组件尚未完成本次启动的站点认证与心跳，请检查诊断输出。'};
        return {code:0,message:'通过：当前组件已与 WordPress 完成认证和心跳。'};
    }catch{return {code:27,message:'尚未取得当前组件的认证心跳；可能仍在启动或需要更新运行环境。'};}
}
async function main(){
    const op=process.argv[2];let r;
    if(op==='probe')r=await probe({root:process.env.CROLORD_BROWSER_DATA||'/data',site:process.argv[3]||'',paused:process.argv[4]==='paused'});
    else if(op==='health')r=health({root:process.env.CROLORD_BROWSER_DATA||'/data'});
    else r={code:2,message:'诊断命令无效。'};
    console.log(r.message);process.exitCode=r.code;
}
if(require.main===module)main().catch(()=>{console.error('只读诊断未完成，未输出凭据。');process.exitCode=24;});
module.exports={probe,health,configAt,siteURL};
