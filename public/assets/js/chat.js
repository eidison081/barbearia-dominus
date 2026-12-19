const $=s=>document.querySelector(s);
let state={},started=false,sending=false,lastFocus=null;
const chat=$('#chat'),msgs=$('#chat-msgs'),opts=$('#chat-opts'),input=$('#chat-input');
function pose(p){if(window.DomAnim)DomAnim.react(p);}
function addMsg(text,me){const d=document.createElement('div');d.className='msg'+(me?' me':'');d.textContent=text;msgs.appendChild(d);msgs.scrollTop=msgs.scrollHeight;return d;}
function setOpts(list,actions){opts.innerHTML='';
 (actions||[]).forEach(a=>{if(!a||a.type!=='whatsapp'||!/^https:\/\/wa\.me\/[1-9][0-9]{9,14}\?text=/.test(a.url||''))return;
  const link=document.createElement('a');link.className='whatsapp-summary';link.href=a.url;
  link.target='_blank';link.rel='noopener noreferrer';link.textContent='💬 '+(a.label||'ENVIAR RESUMO PELO WHATSAPP');
  link.setAttribute('aria-label','Enviar resumo do agendamento pelo WhatsApp (abre em nova aba, mensagem pronta)');
  opts.appendChild(link);});
 (list||[]).forEach(o=>{const b=document.createElement('button');b.type='button';b.textContent=o.label;
 b.disabled=sending;b.onclick=()=>{if(sending)return;addMsg(o.label,true);send('',o.value);};opts.appendChild(b);});}
async function send(text,choice){if(sending)return;sending=true;setOpts([]);
 const sendBtn=document.querySelector('#chat-form button');if(sendBtn)sendBtn.disabled=true;
 if(window.DomAnim)DomAnim.armSleep();const t=addMsg('Dom está digitando…');t.classList.add('typing');
 try{const r=await fetch('/api/flow',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({state,input:text,choice})});
  const d=await r.json();if(!r.ok||!Array.isArray(d.messages))throw new Error(d.error||'flow');
  t.remove();state=d.state||state;pose(d.pose||'acenar');
  for(const m of d.messages){addMsg(m);await new Promise(r2=>setTimeout(r2,260));}
  sending=false;setOpts(d.options,d.actions);
  if((d.options||[]).length&&!['comemorar','dormir','apontar'].includes(d.pose)){const tok=d.pose,espera={acenar:2000,joinha:1350,pensar:3500}[tok]||2000;setTimeout(()=>{if(window.DomAnim&&DomAnim.state().pose===tok)pose('apontar');},espera);}
  if(window.__teiaLight)window.__teiaLight(d.visited||[]);
 }catch(e){t.textContent='Não foi possível concluir. Deseja tentar novamente?';sending=false;setOpts([{label:'Tentar novamente',value:'menu'}]);}
 finally{sending=false;if(sendBtn)sendBtn.disabled=false;}}
let pendingChoice='';
function openChat(){if(chat.hidden)lastFocus=document.activeElement;
 chat.hidden=false;const db=$('#dom-big');if(db)db.hidden=false;document.body.classList.add('chat-open');
 $('#dom-fab').setAttribute('aria-expanded','true');pose('acenar');
 if(!started){started=true;if(pendingChoice){const c=pendingChoice;pendingChoice='';send('',c);}else send('','');}
 else if(pendingChoice){const c=pendingChoice;pendingChoice='';send('',c);}
 input.focus();}
function closeChat(){chat.hidden=true;const db=$('#dom-big');if(db)db.hidden=true;
 document.body.classList.remove('chat-open');$('#dom-fab').setAttribute('aria-expanded','false');
 if(lastFocus&&lastFocus.focus)lastFocus.focus();}
document.querySelectorAll('[data-open-flow]').forEach(b=>b.addEventListener('click',()=>{
 if(b.dataset.cut)pendingChoice='cut:'+b.dataset.cut;
 if(b.dataset.quiz)pendingChoice='quiz';
 if(b.dataset.choice)pendingChoice=b.dataset.choice;
 openChat();}));
$('#dom-fab').setAttribute('aria-expanded','false');$('#dom-fab').setAttribute('aria-controls','chat');
$('#dom-fab').addEventListener('click',()=>{if(chat.hidden)openChat();else closeChat();});
$('#chat-close').addEventListener('click',closeChat);
document.addEventListener('keydown',e=>{if(e.key==='Escape'&&!chat.hidden)closeChat();});
$('#chat-form').addEventListener('submit',e=>{e.preventDefault();const v=input.value.trim();if(!v||sending)return;input.value='';addMsg(v,true);send(v,'');});
if(location.pathname==='/fluxo')openChat();
