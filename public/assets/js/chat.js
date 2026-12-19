const $=s=>document.querySelector(s);
let state={},started=false,sending=false,lastFocus=null,lastPayload=null;
const chat=$('#chat'),msgs=$('#chat-msgs'),opts=$('#chat-opts'),input=$('#chat-input');
const standalone=document.body.classList.contains('fluxo-whatsapp-page');
const statusEl=$('#chat-status');
function pose(p){if(window.DomAnim)DomAnim.react(p);}
function nearBottom(){return msgs.scrollHeight-msgs.scrollTop-msgs.clientHeight<90;}
let newMsgBtn=null;
function showNewMsgBtn(){if(newMsgBtn)return;
 newMsgBtn=document.createElement('button');newMsgBtn.type='button';newMsgBtn.className='chat-new-msgs';
 newMsgBtn.textContent='↓ Novas mensagens';
 newMsgBtn.addEventListener('click',()=>{msgs.scrollTo({top:msgs.scrollHeight,behavior:'smooth'});hideNewMsgBtn();});
 chat.appendChild(newMsgBtn);}
function hideNewMsgBtn(){if(newMsgBtn){newMsgBtn.remove();newMsgBtn=null;}}
msgs.addEventListener('scroll',()=>{if(nearBottom())hideNewMsgBtn();});
function addMsg(text,me){const stick=me||nearBottom();
 const d=document.createElement('div');d.className='msg'+(me?' me':'');d.textContent=text;
 msgs.appendChild(d);
 if(stick)msgs.scrollTop=msgs.scrollHeight;else showNewMsgBtn();
 return d;}
function setOpts(list,actions){opts.innerHTML='';
 (actions||[]).forEach(a=>{if(!a||a.type!=='whatsapp'||!/^https:\/\/wa\.me\/[1-9][0-9]{9,14}\?text=/.test(a.url||''))return;
  const link=document.createElement('a');link.className='whatsapp-summary';link.href=a.url;
  link.target='_blank';link.rel='noopener noreferrer';link.textContent='💬 '+(a.label||'ENVIAR RESUMO PELO WHATSAPP');
  link.setAttribute('aria-label','Enviar resumo do agendamento pelo WhatsApp (abre em nova aba, mensagem pronta)');
  opts.appendChild(link);});
 (list||[]).forEach(o=>{const b=document.createElement('button');b.type='button';b.textContent=o.label;
 b.disabled=sending;b.onclick=()=>{if(sending)return;addMsg(o.label,true);send('',o.value);};opts.appendChild(b);});}
async function send(text,choice,isRetry){if(sending)return;sending=true;setOpts([]);
 if(!isRetry)lastPayload={text,choice};
 const sendBtn=document.querySelector('#chat-form button');if(sendBtn)sendBtn.disabled=true;
 if(window.DomAnim)DomAnim.armSleep();
 if(statusEl)statusEl.textContent='digitando…';
 const t=addMsg('Dom está digitando');t.classList.add('typing');t.setAttribute('aria-hidden','true');
 const dots=document.createElement('span');dots.className='typing-dots';dots.setAttribute('aria-hidden','true');
 dots.innerHTML='<i></i><i></i><i></i>';t.appendChild(dots);
 const ctrl=('AbortController' in window)?new AbortController():null;
 const timer=ctrl?setTimeout(()=>ctrl.abort(),20000):null;
 try{const r=await fetch('/api/flow',{method:'POST',headers:{'Content-Type':'application/json'},
   body:JSON.stringify({state,input:text,choice}),signal:ctrl?ctrl.signal:undefined});
  const d=await r.json();if(!Array.isArray(d.messages))throw new Error(d.error||'flow');
  t.remove();state=d.state||state;pose(d.pose||'acenar');
  if(statusEl)statusEl.textContent=(d.pose==='dormir')?'em pausa… selecione para conversar':'online agora';
  for(const m of d.messages){addMsg(m);await new Promise(r2=>setTimeout(r2,260));}
  sending=false;setOpts(d.options,d.actions);
  if((d.options||[]).length&&!['comemorar','dormir','apontar'].includes(d.pose)){const tok=d.pose,espera={acenar:2000,joinha:1350,pensar:3500}[tok]||2000;setTimeout(()=>{if(window.DomAnim&&DomAnim.state().pose===tok)pose('apontar');},espera);}
  if(window.__teiaLight)window.__teiaLight(d.visited||[]);
 }catch(e){t.remove();sending=false;
  if(statusEl)statusEl.textContent='online agora';
  addMsg('Pedimos desculpas: a conexão oscilou e sua mensagem não foi concluída. Deseja tentar novamente?');
  /* tentar de novo reenvia exatamente o que a pessoa pediu, sem duplicar a bolha */
  const retry=document.createElement('button');retry.type='button';retry.textContent='Tentar novamente';
  retry.onclick=()=>{if(sending||!lastPayload)return;opts.innerHTML='';send(lastPayload.text,lastPayload.choice,true);};
  opts.innerHTML='';opts.appendChild(retry);
  const menu=document.createElement('button');menu.type='button';menu.textContent='Voltar ao menu';
  menu.onclick=()=>{if(sending)return;addMsg('Voltar ao menu',true);send('','menu');};
  opts.appendChild(menu);}
 finally{if(timer)clearTimeout(timer);sending=false;if(sendBtn)sendBtn.disabled=false;}}
let pendingChoice='';
function openChat(){if(chat.hidden)lastFocus=document.activeElement;
 chat.hidden=false;const db=$('#dom-big');if(db)db.hidden=false;document.body.classList.add('chat-open');
 const fab=$('#dom-fab');if(fab)fab.setAttribute('aria-expanded','true');pose('acenar');
 if(!started){started=true;if(pendingChoice){const c=pendingChoice;pendingChoice='';send('',c);}else send('','');}
 else if(pendingChoice){const c=pendingChoice;pendingChoice='';send('',c);}
 input.focus();}
function closeChat(){if(standalone)return;chat.hidden=true;const db=$('#dom-big');if(db)db.hidden=true;
 document.body.classList.remove('chat-open');const fab=$('#dom-fab');if(fab)fab.setAttribute('aria-expanded','false');
 if(lastFocus&&lastFocus.focus)lastFocus.focus();}
document.querySelectorAll('[data-open-flow]').forEach(b=>b.addEventListener('click',()=>{
 if(b.dataset.cut)pendingChoice='cut:'+b.dataset.cut;
 if(b.dataset.quiz)pendingChoice='quiz';
 if(b.dataset.choice)pendingChoice=b.dataset.choice;
 openChat();}));
const fabBtn=$('#dom-fab');
if(fabBtn){fabBtn.setAttribute('aria-expanded','false');fabBtn.setAttribute('aria-controls','chat');
 fabBtn.addEventListener('click',()=>{if(chat.hidden)openChat();else closeChat();});}
const closeBtn=$('#chat-close');if(closeBtn)closeBtn.addEventListener('click',closeChat);
document.addEventListener('keydown',e=>{if(e.key==='Escape'&&!chat.hidden)closeChat();});
/* digitando = acordado: o Dom não dorme no meio da frase do cliente */
input.addEventListener('input',()=>{if(window.DomAnim&&DomAnim.state().pose!=='dormir')DomAnim.armSleep();});
$('#chat-form').addEventListener('submit',e=>{e.preventDefault();const v=input.value.trim();if(!v||sending)return;input.value='';addMsg(v,true);send(v,'');});
if(location.pathname==='/fluxo'||location.pathname==='/fluxo-whatsapp')openChat();
