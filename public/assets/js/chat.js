const $=s=>document.querySelector(s);
let state={},started=false,idleTimer=null;
const chat=$('#chat'),msgs=$('#chat-msgs'),opts=$('#chat-opts'),input=$('#chat-input');
function pose(p){const img=$('#chat-dom'),fab=$('#dom-fab-img');const src='/assets/img/dom-'+p+'.webp';
 [img,fab].forEach(i=>{if(i){i.src=src;i.classList.remove('pose-anim');void i.offsetWidth;i.classList.add('pose-anim');}});
 $('#chat-status').textContent=p==='dormir'?'dormindo… clica pra acordar':'online agora';}
function addMsg(text,me){const d=document.createElement('div');d.className='msg'+(me?' me':'');d.textContent=text;msgs.appendChild(d);msgs.scrollTop=msgs.scrollHeight;return d;}
function setOpts(list){opts.innerHTML='';(list||[]).forEach(o=>{const b=document.createElement('button');b.type='button';b.textContent=o.label;
 b.onclick=()=>{addMsg(o.label,true);send('',o.value);};opts.appendChild(b);});}
async function send(text,choice){resetIdle();const t=addMsg('Dom está digitando…');t.classList.add('typing');
 try{const r=await fetch('/api/flow',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({state,input:text,choice})});
  const d=await r.json();t.remove();state=d.state||state;pose(d.pose||'acenar');
  for(const m of d.messages){addMsg(m);await new Promise(r2=>setTimeout(r2,260));}
  setOpts(d.options);if(window.__teiaLight)window.__teiaLight(d.visited||[]);
 }catch(e){t.textContent='Ops, tropecei aqui. Tenta de novo?';}}
function resetIdle(){clearTimeout(idleTimer);idleTimer=setTimeout(()=>pose('dormir'),45000);}
let pendingChoice='';
function openChat(){chat.hidden=false;pose('acenar');resetIdle();
 if(!started){started=true;if(pendingChoice){const c=pendingChoice;pendingChoice='';send('',c);}else send('','');}
 else if(pendingChoice){const c=pendingChoice;pendingChoice='';send('',c);}
 input.focus();}
document.querySelectorAll('[data-open-flow]').forEach(b=>b.addEventListener('click',()=>{
 if(b.dataset.cut)pendingChoice='cut:'+b.dataset.cut;
 if(b.dataset.quiz)pendingChoice='quiz';
 openChat();}));
$('#dom-fab').addEventListener('click',()=>{if(chat.hidden)openChat();else{pose('acenar');input.focus();}});
$('#chat-close').addEventListener('click',()=>chat.hidden=true);
$('#chat-form').addEventListener('submit',e=>{e.preventDefault();const v=input.value.trim();if(!v)return;input.value='';addMsg(v,true);send(v,'');});
if(location.pathname==='/fluxo')openChat();
