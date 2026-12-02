/* Reply controls are local UI actions; feedback and sharing never publish a conversation. */
(function(){
  'use strict';
  var speech=null,speechEpoch=0,shareDialog=null,openMenu=null,isBusy=false;
  var paths={copy:'M8 7V5a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-2M5 8h9a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-9a2 2 0 0 1 2-2Z',check:'m5 12 4 4L19 6',speaker:'m11 4-6 5H2v6h3l6 5V4Zm4 4a6 6 0 0 1 0 8m3-11a10 10 0 0 1 0 14',stop:'M6 6h12v12H6Z',pause:'M8 5v14M16 5v14',play:'m8 5 11 7-11 7V5Z',share:'M12 16V2m-5 5 5-5 5 5M5 12v9h14v-9',retry:'M20 7v5h-5M4 17v-5h5M6.1 6a8 8 0 0 1 13.5 3M4.4 15a8 8 0 0 0 13.5 3',more:'M5 12h.01M12 12h.01M19 12h.01',left:'m14 6-6 6 6 6',right:'m10 6 6 6-6 6',close:'m6 6 12 12M6 18 18 6'};
  function drawHighFive(svg) {
    svg.setAttribute('class', 'crolord-high-five');
    svg.setAttribute('focusable', 'false');
    svg.setAttribute('width', '23');
    svg.setAttribute('height', '23');
    svg.setAttribute('stroke-width', '1.55');
    var parts = [
      ["path", {"d": "M7.3 16.4c.7-.6 1.4-2.9 3.7-2.9s3 2.3 3.7 2.9c1.8 1.7.3 4-1.7 3.3a5.8 5.8 0 0 0-4 0c-2 .7-3.5-1.6-1.7-3.3Z"}],
      ["ellipse", {"fill": "currentColor", "stroke": "none", "cx": "4.7", "cy": "12.2", "rx": "1.2", "ry": "1.55", "transform": "rotate(-25 4.7 12.2)"}],
      ["ellipse", {"fill": "currentColor", "stroke": "none", "cx": "8.5", "cy": "8.7", "rx": "1.27", "ry": "1.64", "transform": "rotate(-12 8.5 8.7)"}],
      ["ellipse", {"fill": "currentColor", "stroke": "none", "cx": "13", "cy": "8.7", "rx": "1.27", "ry": "1.64", "transform": "rotate(12 13 8.7)"}],
      ["ellipse", {"fill": "currentColor", "stroke": "none", "cx": "17", "cy": "12.2", "rx": "1.2", "ry": "1.55", "transform": "rotate(25 17 12.2)"}],
      ["path", {"d": "m17.5 6.7 1.2-2"}],
      ["path", {"class": "crolord-high-five-impact", "d": "m20 8.7 2.1-.8"}]
    ];
    parts.forEach(function (part) {
      var shape = document.createElementNS(svg.namespaceURI, part[0]);
      Object.keys(part[1]).forEach(function (name) { shape.setAttribute(name, part[1][name]); });
      svg.appendChild(shape);
    });
    return svg;
  }
  function icon(name){var svg=document.createElementNS('http://www.w3.org/2000/svg','svg');svg.setAttribute('viewBox','0 0 24 24');svg.setAttribute('width','19');svg.setAttribute('height','19');svg.setAttribute('fill','none');svg.setAttribute('stroke','currentColor');svg.setAttribute('stroke-width','1.5');svg.setAttribute('stroke-linecap','round');svg.setAttribute('stroke-linejoin','round');svg.setAttribute('aria-hidden','true');if(name==='high-five')return drawHighFive(svg);var path=document.createElementNS(svg.namespaceURI,'path');path.setAttribute('d',paths[name]||paths.more);if(name==='more')svg.setAttribute('stroke-width','3.5');svg.appendChild(path);return svg;}
  function button(name,label){var node=document.createElement('button');node.type='button';node.className='fnchat-reply-action';node.setAttribute('aria-label',label);node.title=label;node.appendChild(icon(name));return node;}
  function plain(body){var copy=body.cloneNode(true);copy.querySelectorAll('button,svg,[hidden]').forEach(function(n){n.remove();});copy.querySelectorAll('p,h1,h2,h3,h4,h5,h6,li,pre,tr,blockquote').forEach(function(n){n.appendChild(document.createTextNode('\n'));});return(copy.textContent||'').replace(/\n{3,}/g,'\n\n').trim();}
  function stopSpeech(){speechEpoch++;if(window.speechSynthesis)window.speechSynthesis.cancel();if(speech){speech.button.replaceChildren(icon('speaker'));speech.button.setAttribute('aria-label','朗读回复');speech.button.title='朗读回复';speech.pause.remove();speech=null;}}
  function read(body,trigger,actions,notice){
    if(speech&&speech.button===trigger){stopSpeech();return;}
    stopSpeech();var text=plain(body);if(!text){notice('这条回复没有可朗读的文字。');return;}
    if(!window.speechSynthesis||!window.SpeechSynthesisUtterance){notice('当前浏览器不支持朗读，请使用支持系统语音的浏览器。');return;}
    var chunks=[],rest=text.slice(0,120000);while(rest){var end=Math.min(180,rest.length),part=rest.slice(0,end),split=part.search(/[。！？.!?\n][^。！？.!?\n]{0,45}$/);if(split>=50)end=split+1;chunks.push(rest.slice(0,end));rest=rest.slice(end);}
    var epoch=speechEpoch,pause=button('pause','暂停朗读');pause.classList.add('fnchat-speech-pause');trigger.after(pause);speech={button:trigger,pause:pause,epoch:epoch};trigger.replaceChildren(icon('stop'));trigger.setAttribute('aria-label','停止朗读');trigger.title='停止朗读';
    pause.addEventListener('click',function(){if(!speech||speech.epoch!==epoch)return;var paused=window.speechSynthesis.paused;if(paused)window.speechSynthesis.resume();else window.speechSynthesis.pause();pause.replaceChildren(icon(paused?'pause':'play'));pause.setAttribute('aria-label',paused?'暂停朗读':'继续朗读');pause.title=paused?'暂停朗读':'继续朗读';});
    var voices=window.speechSynthesis.getVoices(),chinese=/[\u3400-\u9fff]/.test(text),lang=chinese?'zh':'en',voice=voices.find(function(v){return v.localService&&v.lang.toLowerCase().startsWith(lang);})||voices.find(function(v){return v.lang.toLowerCase().startsWith(lang);});
    function next(){if(!speech||speechEpoch!==epoch)return;if(!chunks.length){stopSpeech();return;}var utterance=new SpeechSynthesisUtterance(chunks.shift());utterance.lang=voice?voice.lang:(chinese?'zh-CN':'en-US');if(voice)utterance.voice=voice;utterance.rate=1;utterance.onend=next;utterance.onerror=function(event){if(speechEpoch!==epoch)return;stopSpeech();if(event.error!=='interrupted'&&event.error!=='canceled')notice('朗读未完成，请检查设备语音或重新点击朗读。');};speech.utterance=utterance;window.speechSynthesis.speak(utterance);}
    next();
  }
  function exportText(text,names){var value=text+(names.length?'\n\n附件：'+names.join('、'):'');var url=URL.createObjectURL(new Blob([value],{type:'text/markdown;charset=utf-8'})),a=document.createElement('a');a.href=url;a.download='echoes-reply-'+new Date().toISOString().slice(0,10)+'.md';a.click();setTimeout(function(){URL.revokeObjectURL(url);},1000);}
  function closeShare(){if(!shareDialog)return;var trigger=shareDialog.trigger;shareDialog.node.remove();shareDialog=null;if(trigger&&trigger.isConnected)trigger.focus({preventScroll:true});}
  function share(message,body,trigger,options){
    closeShare();var text=plain(body),backdrop=document.createElement('div'),dialog=document.createElement('section'),header=document.createElement('header'),title=document.createElement('strong'),close=button('close','关闭分享'),note=document.createElement('p'),preview=document.createElement('textarea'),actions=document.createElement('div'),copy=document.createElement('button');
    backdrop.className='fnchat-share-backdrop';dialog.className='fnchat-share-dialog';dialog.setAttribute('role','dialog');dialog.setAttribute('aria-modal','true');dialog.setAttribute('aria-label','分享这条回复');title.textContent='分享这条回复';header.append(title,close);note.textContent='仅分享当前回复文字；对话和私有附件不会公开。';preview.value=text;preview.readOnly=true;preview.setAttribute('aria-label','待分享的回复文字');actions.className='fnchat-share-actions';copy.type='button';copy.textContent='复制分享内容';copy.addEventListener('click',function(){options.copy(text).then(function(){copy.textContent='已复制';}).catch(function(){options.notice('复制未完成，请选择预览文字复制。');});});actions.appendChild(copy);
    if(navigator.share){var native=document.createElement('button');native.type='button';native.textContent='系统分享';native.addEventListener('click',function(){navigator.share({title:'issac · 回复',text:text}).catch(function(error){if(error.name!=='AbortError')options.notice('系统分享未完成，可复制回复后分享。');});});actions.appendChild(native);}
    dialog.append(header,note,preview,actions);backdrop.appendChild(dialog);options.root.appendChild(backdrop);shareDialog={node:backdrop,trigger:trigger};close.addEventListener('click',closeShare);backdrop.addEventListener('click',function(e){if(e.target===backdrop)closeShare();});backdrop.addEventListener('keydown',function(e){if(e.key==='Escape'){e.preventDefault();e.stopPropagation();closeShare();}if(e.key==='Tab'){var focusable=Array.from(dialog.querySelectorAll('button,textarea')),first=focusable[0],last=focusable[focusable.length-1];if(e.shiftKey&&document.activeElement===first){e.preventDefault();last.focus();}else if(!e.shiftKey&&document.activeElement===last){e.preventDefault();first.focus();}}});copy.focus();
  }
  function closeMenu(){if(openMenu){openMenu.menu.remove();openMenu.trigger.setAttribute('aria-expanded','false');openMenu=null;}}
  function mount(row,body,message,options){
    var old=row.querySelector('.fnchat-message-actions');if(old)old.remove();var actions=document.createElement('div');actions.className='fnchat-message-actions';actions.setAttribute('role','group');actions.setAttribute('aria-label','回复操作');
    var copy=button('copy','复制回复'),like=button('high-five','喜欢这条回复'),speaker=button('speaker','朗读回复'),sharing=button('share','分享回复'),retry=button('retry','重新生成回复'),more=button('more','更多回复操作'),announcement=document.createElement('span');announcement.className='screen-reader-text';announcement.setAttribute('role','status');
    function announce(text){announcement.textContent=text;}
    copy.addEventListener('click',function(){var text=plain(body),clone=body.cloneNode(true);clone.querySelectorAll('button').forEach(function(n){n.remove();});var promise=window.ClipboardItem&&navigator.clipboard&&navigator.clipboard.write?navigator.clipboard.write([new ClipboardItem({'text/plain':new Blob([text],{type:'text/plain'}),'text/html':new Blob([clone.innerHTML],{type:'text/html'})})]).catch(function(){return options.copy(text);}):options.copy(text);promise.then(function(){copy.replaceChildren(icon('check'));announce('已复制');setTimeout(function(){if(copy.isConnected)copy.replaceChildren(icon('copy'));},1600);}).catch(function(){options.notice('复制未完成，请选择文字复制。');});});
    like.setAttribute('aria-pressed',String(message.feedback==='up'));
    like.title='喜欢 · 保存在本浏览器';
    like.addEventListener('click',function(){
      var liked=message.feedback!=='up';
      message.feedback=liked?'up':'';
      like.setAttribute('aria-pressed',String(liked));
      options.feedback(message.feedback);
      announce(liked?'已点赞':'已取消点赞');
    });
    speaker.addEventListener('click',function(){read(body,speaker,actions,options.notice);});speaker.title='使用设备可用语音朗读';
    sharing.addEventListener('click',function(){share(message,body,sharing,options);});retry.dataset.replyRetry='1';retry.disabled=isBusy;retry.addEventListener('click',function(){if(!isBusy)options.retry();});
    more.setAttribute('aria-haspopup','menu');more.setAttribute('aria-expanded','false');more.addEventListener('click',function(){if(openMenu&&openMenu.trigger===more){closeMenu();return;}closeMenu();var menu=document.createElement('div');menu.className='fnchat-reply-menu';menu.setAttribute('role','menu');[['复制 Markdown',function(){options.copy(message.content).then(function(){announce('已复制 Markdown');}).catch(function(){options.notice('复制未完成。');});}],['导出这条回复',function(){exportText(message.content,(message.artifacts||[]).map(function(f){return f.name;}));}]].forEach(function(pair){var item=document.createElement('button');item.type='button';item.setAttribute('role','menuitem');item.textContent=pair[0];item.addEventListener('click',function(){pair[1]();closeMenu();more.focus();});menu.appendChild(item);});actions.appendChild(menu);openMenu={menu:menu,trigger:more};more.setAttribute('aria-expanded','true');menu.firstChild.focus();});
    actions.addEventListener('keydown',function(e){if(e.key==='Escape'&&openMenu&&openMenu.trigger===more){e.stopPropagation();closeMenu();more.focus();}if(openMenu&&openMenu.trigger===more&&['ArrowDown','ArrowUp','Home','End'].includes(e.key)){e.preventDefault();var items=Array.from(openMenu.menu.querySelectorAll('button')),index=items.indexOf(document.activeElement);index=e.key==='Home'?0:e.key==='End'?items.length-1:(index+(e.key==='ArrowDown'?1:-1)+items.length)%items.length;items[index].focus();}});
    if(Array.isArray(message.variants)&&message.variants.length>1){var versions=document.createElement('span'),prev=button('left','上一版回复'),next=button('right','下一版回复'),index=document.createElement('small'),current=Number(message.version||0);versions.className='fnchat-reply-versions';index.textContent=(current+1)+' / '+message.variants.length;prev.dataset.variantBoundary=current===0?'1':'0';next.dataset.variantBoundary=current===message.variants.length-1?'1':'0';prev.disabled=current===0||isBusy;next.disabled=current===message.variants.length-1||isBusy;prev.dataset.replyVariant=next.dataset.replyVariant='1';prev.addEventListener('click',function(){if(!isBusy)options.variant(current-1);});next.addEventListener('click',function(){if(!isBusy)options.variant(current+1);});versions.append(prev,index,next);actions.appendChild(versions);}
    actions.append(copy,like,speaker,sharing,retry,more,announcement);row.appendChild(actions);
  }
  document.addEventListener('click',function(e){if(openMenu&&!openMenu.menu.contains(e.target)&&!openMenu.trigger.contains(e.target))closeMenu();});
  window.addEventListener('pagehide',function(){stopSpeech();closeMenu();closeShare();});
  window.EchoesActions={mount:mount,stop:function(){stopSpeech();closeMenu();closeShare();},setBusy:function(value,root){isBusy=!!value;root.querySelectorAll('[data-reply-retry],[data-reply-variant]').forEach(function(b){b.disabled=isBusy||(b.dataset.replyVariant==='1'&&b.dataset.variantBoundary==='1');});}};
}());
