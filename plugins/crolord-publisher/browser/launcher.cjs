'use strict';
const fs=require('node:fs'),path=require('node:path'),{spawn}=require('node:child_process');
const ROOT=process.env.CROLORD_BROWSER_DATA||'/data',SEED='/opt/crolord';
fs.mkdirSync(ROOT,{recursive:true,mode:0o700});
fs.chmodSync(ROOT,0o700);process.umask(0o077);
function current(){
    try{const a=JSON.parse(fs.readFileSync(path.join(ROOT,'active.json'),'utf8'));if(/^\d+\.\d+\.\d+-[a-f0-9]{16}$/.test(a.release)){const file=path.join(ROOT,'code',a.release,'worker.cjs');if(fs.existsSync(file))return file;}}catch{}
    return path.join(SEED,'worker.cjs');
}
function launch(){const started=Date.now();const child=spawn(process.execPath,[current(),...process.argv.slice(2)],{stdio:'inherit',env:process.env});
    const stop=()=>child.kill('SIGTERM');process.once('SIGTERM',stop);process.once('SIGINT',stop);
    child.on('exit',(code)=>{process.removeListener('SIGTERM',stop);process.removeListener('SIGINT',stop);if(code===75)setTimeout(launch,500);else if(code&&Date.now()-started<30000){let active;try{active=JSON.parse(fs.readFileSync(path.join(ROOT,'active.json'),'utf8'));}catch{}if(active?.previous){fs.writeFileSync(path.join(ROOT,'rejected.json'),JSON.stringify({release:active.release}),{mode:0o600});if(active.previous==='seed')fs.rmSync(path.join(ROOT,'active.json'),{force:true});else fs.writeFileSync(path.join(ROOT,'active.json'),JSON.stringify({release:active.previous}),{mode:0o600});console.error('新运行代码启动失败，已退回先前版本，登录资料保留。');setTimeout(launch,1000);}else process.exit(code);}else process.exit(code||0);});}
launch();
