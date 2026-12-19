const $=s=>document.querySelector(s);
let state={},started=false;
const chat=$('#chat'),msgs=$('#chat-msgs'),opts=$('#chat-opts'),input=$('#chat-input');
function pose(p){if(window.DomAnim)DomAnim.react(p);}
function addMsg(text,me){const d=document.createElement('div');d.className='msg'+(me?' me':'');d.textContent=text;msgs.appendChild(d);msgs.scrollTop=msgs.scrollHeight;return d;}
function setOpts(list){opts.innerHTML='';(list||[]).forEach(o=>{const b=document.createElement('button');b.type='button';b.textContent=o.label;
 b.onclick=()=>{addMsg(o.label,true);send('',o.value);};opts.appendChild(b);});}
async function send(text,choice){if(window.DomAnim)DomAnim.armSleep();const t=addMsg('Dom está digitando…');t.classList.add('typing');
 try{const r=await fetch('/api/flow',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({state,input:text,choice})});
  const d=await r.json();t.remove();state=d.state||state;pose(d.pose||'acenar');
  for(const m of d.messages){addMsg(m);await new Promise(r2=>setTimeout(r2,260));}
  setOpts(d.options);if((d.options||[]).length&&!['comemorar','dormir','apontar'].includes(d.pose)){/* não corta o gesto: aponta só depois dele terminar */const tok=d.pose,espera={acenar:2000,joinha:1350,pensar:3500}[tok]||2000;setTimeout(()=>{if(window.DomAnim&&DomAnim.state().pose===tok)pose('apontar');},espera);}if(window.__teiaLight)window.__teiaLight(d.visited||[]);
 }catch(e){t.textContent='Ops, tropecei aqui. Tenta de novo?';}}
let pendingChoice='';
function openChat(){chat.hidden=false;const db=$('#dom-big');if(db)db.hidden=false;document.body.classList.add('chat-open');pose('acenar');
 if(!started){started=true;if(pendingChoice){const c=pendingChoice;pendingChoice='';send('',c);}else send('','');}
 else if(pendingChoice){const c=pendingChoice;pendingChoice='';send('',c);}
 input.focus();}
document.querySelectorAll('[data-open-flow]').forEach(b=>b.addEventListener('click',()=>{
 if(b.dataset.cut)pendingChoice='cut:'+b.dataset.cut;
 if(b.dataset.quiz)pendingChoice='quiz';
 if(b.dataset.choice)pendingChoice=b.dataset.choice;
 openChat();}));
$('#dom-fab').addEventListener('click',()=>{if(chat.hidden)openChat();else{pose('acenar');input.focus();}});
$('#chat-close').addEventListener('click',()=>{chat.hidden=true;const db=$('#dom-big');if(db)db.hidden=true;document.body.classList.remove('chat-open');});
$('#chat-form').addEventListener('submit',e=>{e.preventDefault();const v=input.value.trim();if(!v)return;input.value='';addMsg(v,true);send(v,'');});
if(location.pathname==='/fluxo')openChat();
