'use strict';
// GPL-2.0-or-later. No platform credentials or real data in this file.
const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto');
const VERSION='1.19.1',PROTOCOL=1,RUNTIME='playwright-1.58.2';
function atomic(file,data){
    fs.mkdirSync(path.dirname(file),{recursive:true,mode:0o700});const temp=file+'.'+crypto.randomBytes(6).toString('hex')+'.tmp';
    const fd=fs.openSync(temp,'wx',0o600);try{fs.writeFileSync(fd,data);fs.fsyncSync(fd);}finally{fs.closeSync(fd);}fs.renameSync(temp,file);
    const dir=fs.openSync(path.dirname(file),'r');try{fs.fsyncSync(dir);}finally{fs.closeSync(dir);}
}
function read(file,fallback=null){try{return JSON.parse(fs.readFileSync(file,'utf8'));}catch(e){if(e.code==='ENOENT')return fallback;throw new Error('本地状态文件损坏，请先核对任务，不自动重置。');}}
function journalKey(job){return `${job.id}-${job.payload_hash}-${job.reset||0}`;}
function safeURL(url,origin){const u=new URL(url);if(u.protocol!=='https:'||u.origin!==origin||u.username||u.password)throw new Error('站点接口 URL 不在同一 HTTPS 来源。');return u;}
function idOf(status){const id=status?.idstr??status?.id;if(typeof id==='number'&&!Number.isSafeInteger(id))return '';return /^\d{5,24}$/.test(String(id||''))?String(id):'';}
function statusOf(json){for(const v of [json?.data?.status,json?.data,json?.status,json])if(v&&idOf(v)&&!Array.isArray(v))return v;return null;}
function sameURL(a,b){try{const x=new URL(a),y=new URL(b);return x.protocol==='https:'&&x.origin===y.origin&&encodeURI(decodeURI(x.pathname))===encodeURI(decodeURI(y.pathname))&&x.search===y.search&&x.hash===y.hash;}catch{return false;}}
function evidence(status,job){
    const id=idOf(status),account=String(status?.user?.idstr??status?.user?.id??'');
    const raw=status?.text_raw||status?.longText?.longTextContent||'';
    const expanded=(status?.url_struct||[]).map(u=>u.long_url||u.ori_url||u.url_title||'');
    const titleMatch=raw.startsWith(job.title),urlMatch=raw.includes(job.url)||expanded.some(u=>sameURL(u,job.url));
    const pictures=Array.isArray(status?.pic_ids)?status.pic_ids:Object.keys(status?.pic_infos||{});
    const video=status?.page_info?.object_type==='video'||!!status?.page_info?.media_info?.playback_list?.length;
    const format=video?'video':'images',count=video?1:pictures.length;
    if(!id||account!==job.account||!titleMatch||!urlMatch||format!==job.format||count!==job.media.length)throw new Error('微博 ID、账号、完整标题、原网址或媒体回查未核对通过。');
    return {id,account,title_match:true,url_match:true,format,count};
}
function updateBundle(bundle,root){
    if(bundle.protocol!==PROTOCOL||bundle.runtime!==RUNTIME)throw new Error('浏览器运行环境版本不兼容，需要按 README 升级一次运行环境。');
    if(!/^\d+\.\d+\.\d+$/.test(bundle.version)||!Array.isArray(bundle.files)||bundle.files.length!==3)throw new Error('更新包无效。');
    const names=new Set(['worker.cjs','driver.cjs','core.cjs']),decoded=[];
    for(const f of bundle.files){if(!names.delete(f.name)||typeof f.content!=='string'||f.content.length>1000000||!/^[a-f0-9]{64}$/.test(f.sha256))throw new Error('更新文件无效。');const bytes=Buffer.from(f.content,'base64');if(crypto.createHash('sha256').update(bytes).digest('hex')!==f.sha256)throw new Error('更新文件校验失败。');decoded.push([f.name,bytes]);}
    const hash=crypto.createHash('sha256').update(decoded.map(x=>crypto.createHash('sha256').update(x[1]).digest('hex')).join('')).digest('hex');
    const release=bundle.version+'-'+hash.slice(0,16),dir=path.join(root,'code',release);
    fs.mkdirSync(dir,{recursive:true,mode:0o700});
    for(const [name,bytes]of decoded){atomic(path.join(dir,name),bytes);const p=require('node:child_process').spawnSync(process.execPath,['--check',path.join(dir,name)],{stdio:'pipe',timeout:10000});if(p.status!==0)throw new Error('更新代码语法检查未通过，继续使用旧版本。');}
    const rejected=read(path.join(root,'rejected.json'));if(rejected?.release===release)throw new Error('此更新先前启动失败，保留旧版本，等待新的插件版本。');const previous=read(path.join(root,'active.json'));atomic(path.join(root,'active.json'),JSON.stringify({release,previous:previous?.release||'seed'}));return release;
}
module.exports={VERSION,PROTOCOL,RUNTIME,atomic,read,journalKey,safeURL,idOf,statusOf,sameURL,evidence,updateBundle};
