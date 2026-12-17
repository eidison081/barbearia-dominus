<?php function head(string $t){ ?><!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=htmlspecialchars($t)?> — Barbearia Dominus</title><meta name="description" content="Barbearia Dominus: corte, barba, clube e loja. Agende conversando com o Dom.">
<link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=Oswald:wght@500;600;700&family=Archivo:wght@400;600;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/site.css"></head><body>
<header class="top"><a class="logo" href="/"><span class="pole" aria-hidden="true"></span>DOMINUS<small>BARBEARIA</small></a><nav aria-label="Principal">
<a href="/#servicos">Serviços</a><a href="/cortes">Cortes</a><a href="/loja">Loja</a><a href="/#clube">Clube</a><a href="/painel">Painel</a><a href="/teia">Teia do fluxo</a>
<button class="btn gold" data-open-flow>Falar com o Dom</button></nav></header><main><?php }
function foot($cfg){ ?></main><footer><p class="foot-giant" aria-hidden="true">DOMINUS</p><p>♛ Barbearia Dominus — Rua do Estilo, 100 · Seg a Sáb, 9h às 20h</p>
<p><a href="https://wa.me/<?=$cfg['whatsapp']?>?text=Ol%C3%A1!%20Quero%20agendar%20na%20Dominus" target="_blank" rel="noopener">WhatsApp demonstrativo</a> · Demonstração sem senha para avaliação</p></footer>
<div id="dom-widget" aria-live="polite">
 <button id="dom-fab" aria-label="Conversar com o Dom"><img id="dom-fab-img" src="/assets/img/dom-acenar.webp" alt="Dom, mascote da Dominus"><span>Fala com o Dom</span></button>
 <figure id="dom-big" hidden aria-hidden="true"><img id="dom-big-img" src="/assets/img/dom-acenar-livre.png" alt=""></figure>
 <section id="chat" hidden aria-label="Conversa com o Dom">
  <div class="chat-head"><img id="chat-dom" src="/assets/img/dom-acenar.webp" alt=""><div><strong>Dom · Dominus</strong><small id="chat-status">online agora</small></div>
  <button id="chat-close" aria-label="Fechar conversa">✕</button></div>
  <div id="chat-msgs" role="log" aria-live="polite"></div>
  <div id="chat-opts"></div>
  <form id="chat-form"><input id="chat-input" autocomplete="off" placeholder="Digita aqui… ex.: quero cortar sábado de manhã" aria-label="Sua mensagem"><button class="btn gold" aria-label="Enviar">➤</button></form>
 </section>
</div>
<script>
const $=s=>document.querySelector(s);
let state={},started=false,idleTimer=null;
const chat=$('#chat'),msgs=$('#chat-msgs'),opts=$('#chat-opts'),input=$('#chat-input');
function pose(p){const img=$('#chat-dom'),fab=$('#dom-fab-img'),big=$('#dom-big-img');const src='/assets/img/dom-'+p+'.webp';
 [img,fab].forEach(i=>{if(i){i.src=src;i.classList.remove('pose-anim');void i.offsetWidth;i.classList.add('pose-anim');}});
 if(big){big.src='/assets/img/dom-'+p+'-livre.png';const fig=$('#dom-big');fig.className='react-'+p;void fig.offsetWidth;fig.classList.add('react-'+p);}
 $('#chat-status').textContent=p==='dormir'?'dormindo… clica pra acordar':'online agora';}
function addMsg(text,me){const d=document.createElement('div');d.className='msg'+(me?' me':'');d.textContent=text;msgs.appendChild(d);msgs.scrollTop=msgs.scrollHeight;return d;}
function setOpts(list){opts.innerHTML='';(list||[]).forEach(o=>{const b=document.createElement('button');b.type='button';b.textContent=o.label;
 b.onclick=()=>{addMsg(o.label,true);send('',o.value);};opts.appendChild(b);});}
async function send(text,choice){resetIdle();const t=addMsg('Dom está digitando…');t.classList.add('typing');
 try{const r=await fetch('/api/flow',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({state,input:text,choice})});
  const d=await r.json();t.remove();state=d.state||state;pose(d.pose||'acenar');
  for(const m of d.messages){addMsg(m);await new Promise(r2=>setTimeout(r2,260));}
  setOpts(d.options);if((d.options||[]).length&&!['comemorar','dormir'].includes(d.pose))pose('apontar');if(window.__teiaLight)window.__teiaLight(d.visited||[]);
 }catch(e){t.textContent='Ops, tropecei aqui. Tenta de novo?';}}
setInterval(()=>{const fig=$('#dom-big');if(!fig||fig.hidden||chat.hidden)return;if(fig.className.startsWith('react-')&&!fig.classList.contains('react-apontar'))return;const moves=['idle-look','idle-lookr','idle-nod','idle-look','idle-lookr','idle-hop'];const m=moves[Math.floor(Math.random()*moves.length)];fig.classList.remove('idle-look','idle-lookr','idle-hop','idle-nod');void fig.offsetWidth;fig.classList.add(m);setTimeout(()=>fig.classList.remove(m),2000);},5600);
function resetIdle(){clearTimeout(idleTimer);idleTimer=setTimeout(()=>pose('dormir'),45000);}
let pendingChoice='';
function openChat(){chat.hidden=false;const db=$('#dom-big');if(db)db.hidden=false;document.body.classList.add('chat-open');pose('acenar');resetIdle();
 if(!started){started=true;if(pendingChoice){const c=pendingChoice;pendingChoice='';send('',c);}else send('','');}
 else if(pendingChoice){const c=pendingChoice;pendingChoice='';send('',c);}
 input.focus();}
document.querySelectorAll('[data-open-flow]').forEach(b=>b.addEventListener('click',()=>{
 if(b.dataset.cut)pendingChoice='cut:'+b.dataset.cut;
 if(b.dataset.quiz)pendingChoice='quiz';
 openChat();}));
$('#dom-fab').addEventListener('click',()=>{if(chat.hidden)openChat();else{pose('acenar');input.focus();}});
$('#chat-close').addEventListener('click',()=>{chat.hidden=true;const db=$('#dom-big');if(db)db.hidden=true;document.body.classList.remove('chat-open');});
$('#chat-form').addEventListener('submit',e=>{e.preventDefault();const v=input.value.trim();if(!v)return;input.value='';addMsg(v,true);send(v,'');});
if(location.pathname==='/fluxo')openChat();

</script></body></html><?php } ?>
