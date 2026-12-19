const $=s=>document.querySelector(s);
let state={},started=false,sending=false,lastFocus=null;
const chat=$('#chat'),msgs=$('#chat-msgs'),opts=$('#chat-opts'),input=$('#chat-input');
function pose(p){if(window.DomAnim)DomAnim.react(p);}

/* Voz do Dom: speechSynthesis pt-BR, melhor voz do aparelho, ritmo com pausas.
   Liga por padrão (só fala após o gesto de abrir o chat), botão 🔊/🔇 desliga
   e a escolha fica salva. Sem voz pt-BR no aparelho, fica só no texto. */
const DomVoice=(()=>{const KEY='dominus-dom-voz';let on=true,voice=null,queue=[],timer=null,speaking=false;
 try{on=localStorage.getItem(KEY)!=='0';}catch(e){}
 const btn=document.querySelector('#chat-voice'),status=document.querySelector('#chat-status');
 function paint(){if(!btn)return;btn.textContent=on?'🔊':'🔇';btn.setAttribute('aria-pressed',on?'true':'false');
  btn.setAttribute('aria-label',on?'Desligar a voz do Dom':'Ligar a voz do Dom');
  btn.title=on?'Voz do Dom ligada — toca pra desligar':'Voz do Dom desligada — toca pra ligar';}
 function score(v){const n=(v.name||'').toLowerCase(),l=(v.lang||'').toLowerCase().replace('_','-');let s=0;
  if(l==='pt-br')s+=100;else if(l.startsWith('pt'))s+=40;else return -1;
  if(/natural|neural|online/.test(n))s+=35;
  if(/antonio|antônio|daniel|felipe|ricardo|jorge|thiago|bruno/.test(n))s+=18;
  if(/francisca|luciana|maria|fernanda|camila|vitoria|vitória/.test(n))s+=12;
  if(/google/.test(n))s+=10;if(/microsoft/.test(n))s+=8;if(v.default)s+=3;return s;}
 function pick(){if(!('speechSynthesis' in window))return null;
  const vs=speechSynthesis.getVoices()||[];let best=null,bs=-1;
  vs.forEach(v=>{const sc=score(v);if(sc>bs){bs=sc;best=v;}});
  voice=bs>=40?best:null;return voice;}
 if('speechSynthesis' in window){pick();speechSynthesis.onvoiceschanged=pick;}
 function clean(t){let x=String(t||'');
  x=x.replace(/https?:\/\/\S+/g,' ').replace(/[*_`#>]/g,' ');
  x=x.replace(/R\$\s*([\d.]+),(\d{2})/g,(m,a,b)=>{const reais=a.replace(/\./g,'');return b==='00'?reais+' reais':reais+' reais e '+parseInt(b,10)+' centavos';});
  x=x.replace(/\b(\d{1,2}):(\d{2})\b/g,(m,h,mi)=>mi==='00'?parseInt(h,10)+' horas':mi==='30'?parseInt(h,10)+' e meia':parseInt(h,10)+' horas e '+parseInt(mi,10)+' minutos');
  x=x.replace(/\bDOM-([A-Z0-9]{4,})/g,(m,c)=>c.split('').join(' '));
  x=x.replace(/(\d+)\s*%/g,'$1 por cento').replace(/\bpts?\b/gi,'pontos');
  x=x.replace(/[\u{1F000}-\u{1FAFF}\u{2600}-\u{27BF}\u{FE0F}\u{200D}]/gu,' ');
  x=x.replace(/[•·|/\\]+/g,', ').replace(/\s*[—–]\s*/g,', ').replace(/\.{3,}|…/g,'. ');
  x=x.replace(/\s+/g,' ').replace(/\s+([,.!?;:])/g,'$1').trim();
  if(x.length>460){const cut=x.slice(0,460);const end=Math.max(cut.lastIndexOf('.'),cut.lastIndexOf('!'),cut.lastIndexOf('?'));
   x=(end>180?cut.slice(0,end+1):cut)+' O resto tá na tela pra ti.';}
  return x;}
 function chunks(x){const parts=x.match(/[^.!?;:]+[.!?;:]?/g)||[x];const out=[];
  parts.forEach(pt=>{let t=pt.trim();if(!t)return;
   while(t.length>150){let i=t.lastIndexOf(',',150);if(i<60)i=t.lastIndexOf(' ',150);if(i<40)break;
    out.push(t.slice(0,i+1).trim());t=t.slice(i+1).trim();}
   if(t)out.push(t);});
  return out;}
 function stop(){queue=[];speaking=false;if(timer){clearTimeout(timer);timer=null;}
  if('speechSynthesis' in window)speechSynthesis.cancel();
  if(status&&status.textContent==='falando…')status.textContent='online agora';}
 function next(){const item=queue.shift();if(!item){speaking=false;
   if(status)status.textContent='online agora';return;}
  const u=new SpeechSynthesisUtterance(item);
  if(voice)u.voice=voice;u.lang='pt-BR';
  u.rate=item.endsWith('?')?0.99:item.endsWith('!')?1.03:0.98;
  u.pitch=item.endsWith('?')?1.04:0.94;u.volume=1;
  u.onend=u.onerror=()=>{const pause=item.endsWith('?')||item.endsWith('!')?330:item.endsWith('.')?300:190;
   timer=setTimeout(next,pause);};
  if(status)status.textContent='falando…';
  speechSynthesis.speak(u);}
 function speak(text){if(!on||!('speechSynthesis' in window))return;
  if(!voice)pick();if(!voice)return;
  const x=clean(text);if(!x)return;
  stop();queue=chunks(x);speaking=true;
  /* Chrome às vezes nasce pausado: resume antes de falar */
  try{speechSynthesis.resume();}catch(e){}
  next();}
 function toggle(){on=!on;try{localStorage.setItem(KEY,on?'1':'0');}catch(e){}
  paint();if(!on)stop();else speak('Beleza, voz ligada. Fala comigo.');}
 if(btn)btn.addEventListener('click',toggle);
 paint();
 return{speak,stop,clean,pick,score,isOn:()=>on,voiceName:()=>voice?voice.name:null};})();
window.DomVoice=DomVoice;

function addMsg(text,me){const d=document.createElement('div');d.className='msg'+(me?' me':'');d.textContent=text;msgs.appendChild(d);msgs.scrollTop=msgs.scrollHeight;return d;}
function setOpts(list,actions){opts.innerHTML='';
 (actions||[]).forEach(a=>{if(!a||a.type!=='whatsapp'||!/^https:\/\/wa\.me\/[1-9][0-9]{9,14}\?text=/.test(a.url||''))return;
  const link=document.createElement('a');link.className='whatsapp-summary';link.href=a.url;
  link.target='_blank';link.rel='noopener noreferrer';link.textContent='💬 '+(a.label||'ENVIAR RESUMO PELO WHATSAPP');
  link.setAttribute('aria-label','Enviar resumo do agendamento pelo WhatsApp (abre em nova aba, mensagem pronta)');
  opts.appendChild(link);});
 (list||[]).forEach(o=>{const b=document.createElement('button');b.type='button';b.textContent=o.label;
 b.disabled=sending;b.onclick=()=>{if(sending)return;DomVoice.stop();addMsg(o.label,true);send('',o.value);};opts.appendChild(b);});}
async function send(text,choice){if(sending)return;sending=true;setOpts([]);
 const sendBtn=document.querySelector('#chat-form button');if(sendBtn)sendBtn.disabled=true;
 if(window.DomAnim)DomAnim.armSleep();const t=addMsg('Dom está digitando…');t.classList.add('typing');
 try{const r=await fetch('/api/flow',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({state,input:text,choice})});
  const d=await r.json();if(!r.ok||!Array.isArray(d.messages))throw new Error(d.error||'flow');
  t.remove();state=d.state||state;pose(d.pose||'acenar');
  for(const m of d.messages){addMsg(m);await new Promise(r2=>setTimeout(r2,260));}
  DomVoice.speak(d.messages.join(' '));
  sending=false;setOpts(d.options,d.actions);
  if((d.options||[]).length&&!['comemorar','dormir','apontar'].includes(d.pose)){const tok=d.pose,espera={acenar:2000,joinha:1350,pensar:3500}[tok]||2000;setTimeout(()=>{if(window.DomAnim&&DomAnim.state().pose===tok)pose('apontar');},espera);}
  if(window.__teiaLight)window.__teiaLight(d.visited||[]);
 }catch(e){t.textContent='Ops, tropecei aqui. Tenta de novo?';sending=false;setOpts([{label:'Tentar de novo',value:'menu'}]);}
 finally{sending=false;if(sendBtn)sendBtn.disabled=false;}}
let pendingChoice='';
function openChat(){if(chat.hidden)lastFocus=document.activeElement;
 chat.hidden=false;const db=$('#dom-big');if(db)db.hidden=false;document.body.classList.add('chat-open');
 $('#dom-fab').setAttribute('aria-expanded','true');pose('acenar');
 if(!started){started=true;if(pendingChoice){const c=pendingChoice;pendingChoice='';send('',c);}else send('','');}
 else if(pendingChoice){const c=pendingChoice;pendingChoice='';send('',c);}
 input.focus();}
function closeChat(){DomVoice.stop();chat.hidden=true;const db=$('#dom-big');if(db)db.hidden=true;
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
$('#chat-form').addEventListener('submit',e=>{e.preventDefault();const v=input.value.trim();if(!v||sending)return;DomVoice.stop();input.value='';addMsg(v,true);send(v,'');});
if(location.pathname==='/fluxo')openChat();
