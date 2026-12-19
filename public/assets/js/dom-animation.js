/* Dom Animation Engine — MOTOR ÚNICO + VIDA CORPORAL (17/12/2026).
   FLUIDEZ (18/12/2026): movimento limpo, tipo emoji vivo trabalhando —
   easing senoidal POR SEGMENTO (velocidade zero em cada reversão, sem
   tranco nem overshoot), gestos encadeados partindo da pose atual com
   blend longo, respiração contínua em camada separada, idle vivo sem
   buracos, crossfades longos e durações do rig e das poses pequenas
   sincronizadas. Nada corta: tudo desacelera e acelera de novo.
   Hierarquia real de articulações, gestos coordenados com antecipação,
   overshoot, follow-through, assimetria e variação a cada execução.
   Grande: rig articulado 2.5D (peças em /assets/img/partes/); pequenos: crossfade.
   Fallback: se peça falhar, grande volta ao crossfade da imagem original.
   Sem interceptação nem reação dupla: um estado, um token, uma API.
   Correções da auditoria 17/12/2026 (commit df49df5):
   1) crossfade cancelável com token: animação antiga nunca sobrescreve pose nova;
   2) movimento corporal no palco (.dom-body), as duas camadas juntas — sem fantasma;
   3) ciclos completos dormir/acordar, pensar, apontar-e-voltar;
   4) idle aleatório só em repouso, cancelado limpo ao reagir. */
(function(){
'use strict';
var POSES=['acenar','apontar','comemorar','joinha','pensar','dormir'];
var mq=window.matchMedia?matchMedia('(prefers-reduced-motion: reduce)'):null;
var reduced=!!(mq&&mq.matches);
var state={pose:'acenar',mode:'idle',token:0};
var EASE='cubic-bezier(.37,0,.63,1)'; /* seno: entra e sai macio */
function smooth(frames){return frames.map(function(fr,i){
  var o={};for(var k in fr)o[k]=fr[k];
  if(i<frames.length-1)o.easing=EASE;return o;});}
var targets=[],idleTimer=null,idleCount=0,idleGesture=0,sleepTimer=null,breathAnims=[],breathSlow=null,inited=false,rigInited=false;
function srcFor(t,p){return t.big?'/assets/img/dom-'+p+'-livre.webp':'/assets/img/dom-'+p+'.webp';}
/* poses pequenas só no tempo ocioso; rig/peças e poses grandes sob demanda (não disputam banda com o hero) */
function preload(){var run=function(){POSES.forEach(function(p){var i=new Image();i.decoding='async';i.src='/assets/img/dom-'+p+'.webp';});};
 if(window.requestIdleCallback)requestIdleCallback(run,{timeout:2500});else setTimeout(run,1200);}
/* Palco: .dom-stage (respiração) > .dom-body (movimento) > 2 camadas (crossfade).
   Respiração e movimento em elementos diferentes: nunca disputam transform.
   As duas camadas vivem dentro de .dom-body: movem juntas, sem rastro. */
function stage(img,big){
  if(!img)return null;
  var wrap=document.createElement('span');wrap.className='dom-stage'+(big?' dom-stage-big':'');
  var body=document.createElement('span');body.className='dom-body';
  img.parentNode.insertBefore(wrap,img);wrap.appendChild(body);body.appendChild(img);
  var over=img.cloneNode();over.removeAttribute('id');over.className='dom-layer';over.alt='';over.setAttribute('aria-hidden','true');
  body.appendChild(over);
  img.classList.add('dom-layer','dom-base');
  return {img:img,over:over,wrap:wrap,body:body,big:!!big,fade:null,bodyAnim:null,shown:'acenar'};
}
/* Hero: Dom troca de pose (imagens livres) em ciclo, não fica só de mão
   levantada pulando. Pausa com chat aberto, aba oculta ou reduced-motion. */
function heroCycle(){
  if(reduced)return;
  var btn=document.querySelector('.hero-dom');if(!btn)return;
  var img=btn.querySelector('img');if(!img)return;
  var over=img.cloneNode();over.removeAttribute('id');over.className='hero-dom-over';
  over.alt='';over.setAttribute('aria-hidden','true');btn.appendChild(over);
  var seq=['acenar','apontar','comemorar','joinha','pensar'],i=0,busy=false;
  var run=function(){seq.forEach(function(p){var im=new Image();im.decoding='async';im.src='/assets/img/dom-'+p+'-livre.webp';});};
  if(window.requestIdleCallback)requestIdleCallback(run,{timeout:3000});else setTimeout(run,1500);
  setInterval(function(){
    var chat=document.querySelector('#chat');
    if(busy||document.hidden||(chat&&!chat.hidden))return;
    busy=true;i=(i+1)%seq.length;
    over.src='/assets/img/dom-'+seq[i]+'-livre.webp';
    var go=function(){
      if(!over.animate){img.src=over.src;busy=false;return;}
      var a=over.animate([{opacity:0,transform:'translateY(6px) scale(.985)'},
                          {opacity:1,transform:'translateY(0) scale(1)'}],
                         {duration:700,easing:EASE,fill:'forwards'});
      img.animate([{opacity:1},{opacity:.25}],{duration:700,easing:EASE,fill:'forwards'});
      a.onfinish=function(){img.src=over.src;
        img.getAnimations().forEach(function(x){x.cancel();});
        over.style.opacity='0';try{a.cancel();}catch(e){}busy=false;};
    };
    if(over.decode)over.decode().then(go).catch(go);else go();
  },4600);
}
function init(){
  if(inited)return;inited=true;
  targets=[stage(document.querySelector('#dom-fab-img'),false),
           stage(document.querySelector('#chat-dom'),false)].filter(Boolean);
  preload();breathe();scheduleIdle();heroCycle();
  /* rig pré-carrega no tempo ocioso (depois do hero) e ao primeiro sinal de
     intenção de abrir o chat: quando reagir, o gesto já está pronto */
  var warm=function(){initRig();};
  if(window.requestIdleCallback)requestIdleCallback(warm,{timeout:4000});else setTimeout(warm,2500);
  ['#dom-fab','.hero-dom'].forEach(function(sel){var el=document.querySelector(sel);
    if(el){el.addEventListener('pointerenter',warm);el.addEventListener('focus',warm);}});
  var big=document.querySelector('#dom-big');
  if(big)big.addEventListener('click',function(){wake();});
}
function cancelBody(){targets.forEach(function(t){if(t.bodyAnim){try{t.bodyAnim.cancel();}catch(e){}t.bodyAnim=null;}});}
function breathe(){
  if(reduced||!targets.length)return;
  var slow=state.pose==='dormir';
  /* mesmo ritmo: mantém a respiração correndo, sem salto de fase */
  if(slow===breathSlow&&breathAnims.length===targets.length)return;
  breathSlow=slow;
  breathAnims.forEach(function(a){try{a.cancel();}catch(e){}});breathAnims=[];
  targets.forEach(function(t){
    if(!t.wrap.animate)return;
    breathAnims.push(t.wrap.animate(smooth([
      {transform:'translateY(0) rotate(-.35deg) scale(1,1)'},
      {transform:'translateY('+(slow?-1:-2)+'px) rotate(.35deg) scale(1.004,'+(slow?1.007:1.012)+')'},
      {transform:'translateY(0) rotate(-.35deg) scale(1,1)'}
    ]),{duration:slow?5600:3800,iterations:Infinity,easing:'linear'}));
  });
}
/* Crossfade cancelável: cada troca cancela a anterior e carrega o token da
   reação. onfinish de uma troca velha (token != atual) não faz nada. */
function crossfade(p,token){
  targets.forEach(function(t){
    var next=srcFor(t,p);
    if(t.fade){try{t.fade.cancel();}catch(e){}t.fade=null;t.img.getAnimations().forEach(function(x){x.cancel();});t.img.style.opacity='1';}
    t.over.style.opacity='0';
    if(t.shown===p&&t.img.getAttribute('src')===next)return;
    if(reduced||!t.over.animate){t.img.src=next;t.shown=p;return;}
    t.over.src=next;
    var start=function(){
      if(token!==state.token)return; /* troca velha: ignora */
      var a=t.over.animate([{opacity:0,transform:'translateY(4px) scale(.99)'},
                            {opacity:1,transform:'translateY(0) scale(1)'}],
                           {duration:460,easing:EASE,fill:'forwards'});
      t.img.animate([{opacity:1},{opacity:.3}],{duration:460,easing:EASE,fill:'forwards'});
      t.fade=a;
      a.onfinish=function(){
        /* sempre limpa a camada de cima: fill forwards de troca velha
           nunca fica aplicando opacidade 1 com pose antiga (fantasma) */
        if(token===state.token){t.img.src=next;t.shown=p;}
        t.img.getAnimations().forEach(function(x){if(x!==a)x.cancel();});
        t.img.style.opacity='1';t.over.style.opacity='0';
        try{a.cancel();}catch(e){}
        if(t.fade===a)t.fade=null;
      };
    };
    if(t.over.decode){t.over.decode().then(start).catch(function(){});}else start();
  });
}
var MOVES={
  acenar:[{transform:'rotate(0)'},{transform:'rotate(-8deg) translateY(-8px)'},{transform:'rotate(8deg)'},{transform:'rotate(-6deg) translateY(-5px)'},{transform:'rotate(0)'}],
  /* apontar: inclina pras opções, segura, volta */
  apontar:[{transform:'translateX(0) rotate(0)',offset:0},{transform:'translateX(16px) rotate(4deg)',offset:.18},
           {transform:'translateX(11px) rotate(3deg)',offset:.45},{transform:'translateX(16px) rotate(4deg)',offset:.7},
           {transform:'translateX(0) rotate(0)',offset:1}],
  comemorar:[{transform:'rotate(0) translateY(0)'},{transform:'rotate(-11deg) translateY(-24px)'},{transform:'rotate(11deg) translateY(0)'},{transform:'rotate(-11deg) translateY(-24px)'},{transform:'rotate(11deg) translateY(0)'},{transform:'rotate(0) translateY(0)'}],
  joinha:[{transform:'translateY(0) scale(1,1)'},{transform:'translateY(6px) scale(1.05,.92)'},{transform:'translateY(-38px) rotate(-3deg) scale(.99,1.02)'},{transform:'translateY(0) scale(1.04,.94)'},{transform:'translateY(0) scale(1,1)'}],
  /* pensar: inclina, pausa pensando, endireita */
  pensar:[{transform:'rotate(0) translateY(0)',offset:0},{transform:'rotate(-3.5deg) translateY(3px)',offset:.2},
          {transform:'rotate(-2.5deg) translateY(2px)',offset:.55},{transform:'rotate(-3.5deg) translateY(3px)',offset:.8},
          {transform:'rotate(0) translateY(0)',offset:1}],
  /* dormir: deita de leve e fica (fill forwards); respiração lenta no palco */
  dormir:[{transform:'rotate(0) translateY(0)'},{transform:'rotate(-3deg) translateY(2px)'}],
  /* acordar: espreguiça antes de acenar */
  acordar:[{transform:'rotate(-3deg) translateY(2px) scale(1,1)'},{transform:'rotate(2deg) translateY(-8px) scale(.98,1.04)'},
           {transform:'rotate(-2deg) translateY(-4px)'},{transform:'rotate(0) translateY(0) scale(1,1)'}]
};
var DUR={acenar:1900,apontar:2600,comemorar:2700,joinha:1250,pensar:3400,dormir:1900,acordar:1050}; /* = rig: pequeno e grande juntos */
function move(p,token,done){
  cancelBody();if(reduced){if(done)done();return;}
  var pending=targets.length;
  if(!pending){if(done)done();return;}
  targets.forEach(function(t){
    if(!t.body.animate){if(--pending===0&&done)done();return;}
    var a=t.body.animate(smooth(MOVES[p]),{duration:DUR[p]||1200,easing:'linear',fill:p==='dormir'?'forwards':'none'});
    t.bodyAnim=a;
    a.onfinish=function(){
      if(t.bodyAnim===a)t.bodyAnim=null;
      if(token!==state.token)return; /* reação nova assumiu */
      if(--pending===0&&done)done();
    };
  });
}
function react(p,internal){
  initRig();
  if(POSES.indexOf(p)<0)p='acenar';
  if(p===state.pose&&state.mode==='react'){if(p!=='dormir'&&!internal)armSleep();return state;}
  var token=++state.token;state.pose=p;state.mode='react';
  clearTimeout(idleTimer); /* idle nunca briga com reação */
  crossfade(p,token);breathe();rigReact(p);
  move(p,token,function(){
    if(token!==state.token)return;
    if(p==='dormir'){state.mode='sleep';return;}
    state.mode='idle';scheduleIdle();
  });
  var st=document.querySelector('#chat-status');
  if(st)st.textContent=p==='dormir'?'em pausa… selecione para conversar':'online agora';
  if(p!=='dormir'){if(!internal)armSleep();}else clearTimeout(sleepTimer);
  return state;
}
var IDLE_GESTURES=['acenar','apontar','pensar','joinha','comemorar'];
var IDLES=[
  [{transform:'rotate(0)'},{transform:'rotate(-2.4deg) translateX(-4px)'},{transform:'rotate(0)'}],
  [{transform:'rotate(0)'},{transform:'rotate(2.4deg) translateX(4px)'},{transform:'rotate(0)'}],
  [{transform:'translateY(0)'},{transform:'translateY(3px) scale(1.03,.96)'},{transform:'translateY(-12px)'},{transform:'translateY(0)'}],
  [{transform:'rotate(0)'},{transform:'rotate(1.6deg) translateY(3px)'},{transform:'rotate(0)'}],
  [{transform:'scale(1,1)'},{transform:'scale(1.01,.985)'},{transform:'scale(1,1)'}] /* piscada corporal sutil */
];
function scheduleIdle(){
  clearTimeout(idleTimer);if(reduced)return;
  idleTimer=setTimeout(function(){
    var chat=document.querySelector('#chat');
    /* só em repouso de verdade: sem reação em andamento, sem dormir */
    if(state.mode==='idle'&&state.pose!=='dormir'&&chat&&!chat.hidden){
      var token=state.token;
      /* idle vivo de verdade: alterna micro movimento e gesto completo
         (acenar/apontar/pensar/joinha), sem adiar o sono pra sempre */
      idleCount++;
      if(idleCount%2===0){react(IDLE_GESTURES[idleGesture++%IDLE_GESTURES.length],true);return;}
      var frames=IDLES[Math.floor(Math.random()*IDLES.length)];
      rigIdleMove();
      targets.forEach(function(t){
        if(!t.body.animate)return;
        if(t.bodyAnim){try{t.bodyAnim.cancel();}catch(e){}t.bodyAnim=null;}
        var a=t.body.animate(smooth(frames),{duration:2100,easing:'linear'});
        t.bodyAnim=a;
        a.onfinish=function(){if(t.bodyAnim===a)t.bodyAnim=null;};
      });
      /* próximo idle só depois deste terminar, se nada interromper */
      idleTimer=setTimeout(function(){if(token===state.token&&state.mode==='idle')scheduleIdle();},1900);
    }else if(chat&&!chat.hidden)scheduleIdle(); /* fechado: para; abrir o chat reage e retoma */
  },2400+Math.random()*2600);
}
function armSleep(){clearTimeout(sleepTimer);sleepTimer=setTimeout(function(){react('dormir');},75000);}
/* Despertar suave: espreguiça (pose dormir ainda), depois acena. */
function wake(){
  initRig();
  if(state.pose!=='dormir'){armSleep();return;}
  var token=++state.token;state.mode='react';clearTimeout(idleTimer);
  rigWake();
  move('acordar',token,function(){if(token===state.token)react('acenar');});
}
function point(){react('apontar');}

/* ===== Rig articulado do personagem grande — HIERARQUIA REAL (17/12/2026) =====
   Árvore de articulações (filho herda o movimento do pai):
     tronco ─┬─ pescoco ─ cabeca
             ├─ braco-esq ─ antebraco-esq ─ mao-esq
             ├─ braco-dir ─ antebraco-dir ─ mao-dir
             ├─ coxa-esq ─ canela-esq ─ pe-esq
             └─ coxa-dir ─ canela-dir ─ pe-dir
   Cada junta é um wrapper inset:0 (mesma tela 298x336 das peças) com
   transform-origin no pivô: girar o ombro carrega cotovelo e pulso.
   Pose anima o wrapper da junta; respiração anima a imagem (camada separada).
   Gestos coordenados: antecipação, overshoot/settle, follow-through com
   atrasos por articulação, assimetria entre lados, curvas e tempos próprios
   por ação e variação aleatória leve de amplitude/ritmo a cada execução.
   Transição suave: cada gesto parte do transform atual da junta (snapshot),
   sem corte brusco; interrupção segura pelo token do motor. */
var PARTS=[['coxa-esq','40.9% 82.1%'],['coxa-dir','61.4% 82.1%'],['canela-esq','40.3% 89.3%'],['canela-dir','61.1% 89.3%'],['pe-esq','39.6% 94.6%'],['pe-dir','62.4% 94.6%'],['tronco','55% 83%'],['pescoco','54.7% 44%'],['braco-esq','68.7% 58.8%'],['antebraco-esq','70.5% 67.9%'],['mao-esq','71.1% 76.2%'],['braco-dir','35% 50%'],['antebraco-dir','23.5% 43.9%'],['mao-dir','19.5% 27.4%'],['cabeca','55.3% 44.6%']];
var PARENT={'pescoco':'tronco','cabeca':'pescoco','braco-esq':'tronco','antebraco-esq':'braco-esq','mao-esq':'antebraco-esq','braco-dir':'tronco','antebraco-dir':'braco-dir','mao-dir':'antebraco-dir','coxa-esq':'tronco','canela-esq':'coxa-esq','pe-esq':'canela-esq','coxa-dir':'tronco','canela-dir':'coxa-dir','pe-dir':'canela-dir'};
var ZORD={'coxa-esq':1,'coxa-dir':1,'canela-esq':2,'canela-dir':2,'pe-esq':3,'pe-dir':3,'tronco':4,'pescoco':5,'braco-esq':6,'antebraco-esq':7,'mao-esq':8,'braco-dir':9,'antebraco-dir':10,'mao-dir':11,'cabeca':12};
var rigEl={},rigWrap={},rigReady=false,rigTimers=[],rigBreath=[],breathDur=0,rigFrom={};
function rigLater(fn,ms){rigTimers.push(setTimeout(fn,ms));}
/* Snapshot do transform atual de cada junta: o próximo gesto parte daqui. */
function rigSnapshot(){rigFrom={};
  Object.keys(rigWrap).forEach(function(k){try{rigFrom[k]=getComputedStyle(rigWrap[k]).transform;}catch(e){}});
  var big=document.querySelector('#dom-big');
  if(big){try{rigFrom.__big=getComputedStyle(big).transform;}catch(e){}}}
/* Cancela só POSE (wrappers das juntas + #dom-big). A respiração vive nas
   IMAGENS (rigBreath) e NÃO é cancelada aqui de propósito: cancelar a cada
   gesto reiniciaria a fase e daria salto visual. Ela só é trocada em
   rigBreathe() quando o ritmo muda (dormir/acordar). */
function rigClear(){rigTimers.forEach(clearTimeout);rigTimers=[];
  rigBreath=rigBreath.filter(function(a){return a.playState!=='idle';});
  Object.keys(rigWrap).forEach(function(k){rigWrap[k].getAnimations().forEach(function(a){a.cancel();});});
  var big=document.querySelector('#dom-big');if(big)big.getAnimations().forEach(function(a){a.cancel();});}
/* Anima uma junta partindo da pose atual (transição suave, sem corte). */
function J(name,frames,dur,delay,easing,fill){
  if(reduced||!rigWrap[name])return;
  var from=rigFrom[name],f=frames;
  if(from&&from!=='none'){
    f=[{transform:from,offset:0}].concat(frames.map(function(fr,i){
      var o=(fr.offset!=null)?fr.offset:(frames.length>1?i/(frames.length-1):1);
      return {transform:fr.transform,offset:0.2+0.8*o};}));
    dur=Math.round(dur*1.12); /* blend da pose atual sem pressa */
  }
  var a=rigWrap[name].animate(smooth(f),{duration:dur,delay:delay||0,
    easing:'linear',fill:fill||'backwards'});
  /* terminou, sai da pilha: nenhuma animação velha sobrevive ao gesto
     (fill forwards do dormir é estado, fica até acordar/reagir) */
  if(fill!=='forwards')a.onfinish=function(){try{a.cancel();}catch(e){}};
}
function bigAnim(frames,dur,delay,easing){
  var big=document.querySelector('#dom-big');if(reduced||!big)return;
  var from=rigFrom.__big,f=frames;
  if(from&&from!=='none'){
    f=[{transform:from,offset:0}].concat(frames.map(function(fr,i){
      var o=(fr.offset!=null)?fr.offset:(frames.length>1?i/(frames.length-1):1);
      return {transform:fr.transform,offset:0.2+0.8*o};}));
    dur=Math.round(dur*1.12);
  }
  var a=big.animate(smooth(f),{duration:dur,delay:delay||0,easing:'linear',fill:'backwards'});
  a.onfinish=function(){try{a.cancel();}catch(e){}};
}
/* Respiração na IMAGEM de tronco/pescoço/cabeça (atrasos em cascata):
   nunca disputa transform com a pose, que vive nos wrappers das juntas.
   Não reinicia se o ritmo não mudou: continuidade entre reações. */
function rigBreathe(){
  if(reduced||!rigReady)return;
  var dur=state.pose==='dormir'?5600:3600;
  if(dur===breathDur&&rigBreath.length)return;
  breathDur=dur;
  rigBreath.forEach(function(a){try{a.cancel();}catch(e){}});rigBreath=[];
  var amp=state.pose==='dormir'?1.01:1.018;
  if(rigEl.tronco)rigBreath.push(rigEl.tronco.animate(smooth([{transform:'scaleY(1)'},{transform:'scaleY('+amp+') translateY(-1px)'},{transform:'scaleY(1)'}]),{duration:dur,iterations:Infinity,easing:'linear'}));
  if(rigEl.pescoco)rigBreath.push(rigEl.pescoco.animate(smooth([{transform:'rotate(0)'},{transform:'rotate(.6deg)'},{transform:'rotate(0)'}]),{duration:dur,delay:90,iterations:Infinity,easing:'linear'}));
  if(rigEl.cabeca)rigBreath.push(rigEl.cabeca.animate(smooth([{transform:'rotate(0) translateY(0)'},{transform:'rotate(1.1deg) translateY(-2px)'},{transform:'rotate(0) translateY(0)'}]),{duration:dur,delay:190,iterations:Infinity,easing:'linear'}));
}
/* Espreguiçar do grande ao acordar: corpo alonga, braços abrem assimétricos,
   cabeça sai da inclinação com atraso e overshoot, joelhos destravam. */
function rigWake(){if(!rigReady||reduced)return;rigSnapshot();rigClear();
  var V=0.92+Math.random()*0.16;
  bigAnim([{transform:'translateY(2px) scaleY(1)'},{transform:'translateY(4px) scaleY(.97)',offset:.22},
           {transform:'translateY(-10px) scaleY(1.05)',offset:.6},{transform:'translateY(1px) scaleY(.99)',offset:.85},
           {transform:'translateY(0) scaleY(1)'}],1050,0,'cubic-bezier(.45,0,.35,1)');
  J('tronco',[{transform:'rotate(-1deg)'},{transform:'rotate(1.5deg)',offset:.6},{transform:'rotate(0)'}],1050,40);
  J('pescoco',[{transform:'rotate(3deg)'},{transform:'rotate(-3deg)',offset:.6},{transform:'rotate(0)'}],1050,110);
  J('cabeca',[{transform:'rotate(7deg) translateY(5px)'},{transform:'rotate(-6deg) translateY(-4px)',offset:.62},
              {transform:'rotate(2deg)',offset:.85},{transform:'rotate(0) translateY(0)'}],1050,190);
  J('braco-dir',[{transform:'rotate(0)'},{transform:'rotate('+(-14*V)+'deg)',offset:.6},{transform:'rotate(0)'}],1050,60);
  J('antebraco-dir',[{transform:'rotate(0)'},{transform:'rotate('+(-20*V)+'deg)',offset:.62},{transform:'rotate(0)'}],1050,150);
  J('mao-dir',[{transform:'rotate(0)'},{transform:'rotate(-16deg)',offset:.65},{transform:'rotate(0)'}],1050,240);
  J('braco-esq',[{transform:'rotate(0)'},{transform:'rotate('+(18*V)+'deg)',offset:.58},{transform:'rotate(0)'}],1050,120);
  J('antebraco-esq',[{transform:'rotate(0)'},{transform:'rotate(14deg)',offset:.62},{transform:'rotate(0)'}],1050,210);
  J('canela-esq',[{transform:'rotate(0)'},{transform:'rotate(7deg)',offset:.3},{transform:'rotate(0)',offset:.7},{transform:'rotate(0)'}],1050,0);
  J('canela-dir',[{transform:'rotate(0)'},{transform:'rotate(-6deg)',offset:.3},{transform:'rotate(0)',offset:.7},{transform:'rotate(0)'}],1050,50);
}
function initRig(){
  if(rigInited)return;rigInited=true;
  var big=document.querySelector('#dom-big');if(!big)return;
  var load=function(pt){return new Promise(function(res,rej){var i=new Image();
    i.onload=function(){(i.decode?i.decode():Promise.resolve()).then(function(){res(i);},function(){res(i);});};
    i.onerror=rej;i.decoding='async';i.src='/assets/img/partes/'+pt[0]+'.png';});};
  Promise.all(PARTS.map(load)).then(function(imgs){
    /* só substitui a imagem original depois que TODAS as peças carregaram */
    big.innerHTML='';big.classList.add('dom-rig');
    PARTS.forEach(function(pt,idx){var i=imgs[idx];i.alt='';i.className='dom-part';
      i.style.transformOrigin=pt[1];i.style.zIndex=ZORD[pt[0]];
      var w=document.createElement('span');w.className='dom-part-wrap';
      w.style.transformOrigin=pt[1];w.style.zIndex=ZORD[pt[0]];
      w.appendChild(i);rigEl[pt[0]]=i;rigWrap[pt[0]]=w;});
    /* monta a árvore: filho dentro do wrapper do pai, mesma tela de referência */
    PARTS.forEach(function(pt){var pai=PARENT[pt[0]];
      if(pai&&rigWrap[pai])rigWrap[pai].appendChild(rigWrap[pt[0]]);
      else big.appendChild(rigWrap[pt[0]]);});
    rigReady=true;rigBreathe();
    rigReact(state.pose); /* pose atual sempre, em qualquer mode */
  }).catch(function(){
    /* fallback: grande entra no crossfade com a imagem original, sem tocar nas peças */
    var t=stage(document.querySelector('#dom-big-img'),true);
    if(t){targets.push(t);breathe();}
  });
}
/* Idle vivo: troca de apoio entre os pés, micro cabeça/ombros, nunca congelado.
   Cada micro gesto tem atraso próprio por articulação (follow-through). */
function rigIdleMove(){if(!rigReady||reduced)return;rigSnapshot();rigClear();
  var V=0.85+Math.random()*0.35,m=Math.random();
  if(m<.35){ /* troca de apoio: quadril desloca, tronco compensa, cabeça atrasa */
    var s=Math.random()<.5?-1:1;
    bigAnim([{transform:'translateX(0)'},{transform:'translateX('+(4*s*V)+'px)',offset:.45},
             {transform:'translateX('+(3*s*V)+'px)',offset:.75},{transform:'translateX(0)'}],2100,0,'ease-in-out');
    J('tronco',[{transform:'rotate(0)'},{transform:'rotate('+(-2.2*s*V)+'deg)',offset:.45},{transform:'rotate(0)'}],2100,60,'ease-in-out');
    J('coxa-esq',[{transform:'rotate(0)'},{transform:'rotate('+(2.5*s*V)+'deg)',offset:.45},{transform:'rotate(0)'}],2100,0,'ease-in-out');
    J('coxa-dir',[{transform:'rotate(0)'},{transform:'rotate('+(-2*s*V)+'deg)',offset:.45},{transform:'rotate(0)'}],2100,90,'ease-in-out');
    J('pescoco',[{transform:'rotate(0)'},{transform:'rotate('+(1.6*s*V)+'deg)',offset:.5},{transform:'rotate(0)'}],2100,220,'ease-in-out');
    J('cabeca',[{transform:'rotate(0)'},{transform:'rotate('+(-3.4*s*V)+'deg)',offset:.52},{transform:'rotate('+(1*s)+'deg)',offset:.8},{transform:'rotate(0)'}],2100,340,'ease-in-out');
    J('braco-esq',[{transform:'rotate(0)'},{transform:'rotate('+(3*s*V)+'deg)',offset:.5},{transform:'rotate(0)'}],2100,180,'ease-in-out');
  }else if(m<.65){ /* olha pros lados: pescoço lidera, cabeça passa do ponto */
    var s2=Math.random()<.5?-1:1;
    J('pescoco',[{transform:'rotate(0)'},{transform:'rotate('+(2.4*s2*V)+'deg)',offset:.4},{transform:'rotate(0)'}],1900,0,'ease-in-out');
    J('cabeca',[{transform:'rotate(0)'},{transform:'rotate('+(5.5*s2*V)+'deg)',offset:.45},
                {transform:'rotate('+(4.2*s2*V)+'deg)',offset:.72},{transform:'rotate(0)'}],1900,150,'ease-in-out');
    J('tronco',[{transform:'rotate(0)'},{transform:'rotate('+(1.2*s2*V)+'deg)',offset:.5},{transform:'rotate(0)'}],1900,260,'ease-in-out');
    J('mao-dir',[{transform:'rotate(0)'},{transform:'rotate('+(-7*V)+'deg)',offset:.5},{transform:'rotate(0)'}],1900,320,'ease-in-out');
  }else if(m<.85){ /* encolhe ombros assimétrico + antebraço mexe */
    J('braco-dir',[{transform:'rotate(0)'},{transform:'rotate('+(-5*V)+'deg)',offset:.4},{transform:'rotate(0)'}],1600,0,'ease-in-out');
    J('braco-esq',[{transform:'rotate(0)'},{transform:'rotate('+(4*V)+'deg)',offset:.45},{transform:'rotate(0)'}],1750,140,'ease-in-out');
    J('antebraco-dir',[{transform:'rotate(0)'},{transform:'rotate('+(-11*V)+'deg)',offset:.45},
                       {transform:'rotate('+(5*V)+'deg)',offset:.75},{transform:'rotate(0)'}],1600,180,'ease-in-out');
    J('mao-dir',[{transform:'rotate(0)'},{transform:'rotate('+(-9*V)+'deg)',offset:.5},{transform:'rotate(0)'}],1600,300,'ease-in-out');
    J('cabeca',[{transform:'rotate(0)'},{transform:'rotate('+(2.6*V)+'deg)',offset:.5},{transform:'rotate(0)'}],1600,240,'ease-in-out');
  }else{ /* micro hop com antecipação e joelhos */
    bigAnim([{transform:'translateY(0) scaleY(1)'},{transform:'translateY(4px) scaleY(.96)',offset:.3},
             {transform:'translateY(-11px) scaleY(1.02)',offset:.62},{transform:'translateY(2px) scaleY(.97)',offset:.88},
             {transform:'translateY(0) scaleY(1)'}],1150,0,'cubic-bezier(.45,0,.35,1)');
    J('canela-esq',[{transform:'rotate(0)'},{transform:'rotate(10deg)',offset:.3},{transform:'rotate(-4deg)',offset:.62},{transform:'rotate(8deg)',offset:.88},{transform:'rotate(0)'}],1150,0);
    J('canela-dir',[{transform:'rotate(0)'},{transform:'rotate(-9deg)',offset:.3},{transform:'rotate(4deg)',offset:.62},{transform:'rotate(-7deg)',offset:.88},{transform:'rotate(0)'}],1150,60);
    J('braco-esq',[{transform:'rotate(0)'},{transform:'rotate(8deg)',offset:.62},{transform:'rotate(0)'}],1150,120);
    J('cabeca',[{transform:'rotate(0)'},{transform:'rotate(-3deg)',offset:.62},{transform:'rotate(0)'}],1150,200);
  }
}
function rigReact(name){if(!rigReady)return;rigSnapshot();rigClear();rigBreathe();
  /* variação leve a cada execução: amplitude e ritmo nunca idênticos */
  /* amplitude ampliada: a 155px o gesto sutil sumia e parecia só pular */
  var V=(name==='dormir'?0.95:1.32)+Math.random()*0.12,T=1.02+Math.random()*0.1; /* limpo e visível, ritmo calmo */
  var d=function(ms){return Math.round(ms*T);};
  if(name==='acenar'){
    /* ombro prepara (antecipação), cotovelo acompanha, pulso oscila com
       overshoot decrescente, tronco compensa, cabeça/pescoço atrasam */
    J('braco-dir',[{transform:'rotate(0)'},{transform:'rotate('+(6*V)+'deg)',offset:.14},
                   {transform:'rotate('+(-9*V)+'deg)',offset:.34},{transform:'rotate('+(-6*V)+'deg)',offset:.6},
                   {transform:'rotate('+(-8*V)+'deg)',offset:.82},{transform:'rotate(0)'}],d(1900),0,'cubic-bezier(.4,0,.3,1)');
    J('antebraco-dir',[{transform:'rotate(0)'},{transform:'rotate('+(8*V)+'deg)',offset:.14},
                       {transform:'rotate('+(-17*V)+'deg)',offset:.36},{transform:'rotate('+(13*V)+'deg)',offset:.56},
                       {transform:'rotate('+(-14*V)+'deg)',offset:.76},{transform:'rotate('+(6*V)+'deg)',offset:.9},
                       {transform:'rotate(0)'}],d(1900),90,'cubic-bezier(.4,0,.3,1)');
    J('mao-dir',[{transform:'rotate(0)'},{transform:'rotate('+(10*V)+'deg)',offset:.16},
                 {transform:'rotate('+(-19*V)+'deg)',offset:.4},{transform:'rotate('+(15*V)+'deg)',offset:.6},
                 {transform:'rotate('+(-13*V)+'deg)',offset:.8},{transform:'rotate('+(5*V)+'deg)',offset:.93},
                 {transform:'rotate(0)'}],d(1900),190,'cubic-bezier(.4,0,.3,1)');
    J('tronco',[{transform:'rotate(0)'},{transform:'rotate('+(1.6*V)+'deg)',offset:.2},
                {transform:'rotate('+(-2.4*V)+'deg)',offset:.45},{transform:'rotate('+(-1.4*V)+'deg)',offset:.75},
                {transform:'rotate(0)'}],d(1900),60,'ease-in-out');
    J('pescoco',[{transform:'rotate(0)'},{transform:'rotate('+(-2*V)+'deg)',offset:.45},{transform:'rotate(0)'}],d(1900),240,'ease-in-out');
    J('cabeca',[{transform:'rotate(0)'},{transform:'rotate('+(-4.5*V)+'deg)',offset:.42},
                {transform:'rotate('+(3*V)+'deg)',offset:.68},{transform:'rotate('+(-1.5*V)+'deg)',offset:.87},
                {transform:'rotate(0)'}],d(1900),330,'ease-in-out');
    J('braco-esq',[{transform:'rotate(0)'},{transform:'rotate('+(5*V)+'deg)',offset:.45},{transform:'rotate(0)'}],d(1900),200,'ease-in-out');
    J('coxa-esq',[{transform:'rotate(0)'},{transform:'rotate('+(2*V)+'deg)',offset:.45},{transform:'rotate(0)'}],d(1900),0,'ease-in-out');
  }
  else if(name==='joinha'){
    /* pulo com peso: agacha, comprime, impulsiona, joelhos dobram no ar,
       aterrissa flexionando com squash e settle; braço do joinha lidera */
    bigAnim([{transform:'translateY(0) scaleY(1)'},{transform:'translateY(8px) scaleY(.9)',offset:.2},
             {transform:'translateY(-34px) scaleY(1.05)',offset:.48},{transform:'translateY(-30px) scaleY(1.02)',offset:.62},
             {transform:'translateY(3px) scaleY(.92)',offset:.82},{transform:'translateY(-3px) scaleY(1.01)',offset:.93},
             {transform:'translateY(0) scaleY(1)'}],d(1250),0,'cubic-bezier(.45,0,.35,1)');
    J('coxa-esq',[{transform:'rotate(0)'},{transform:'rotate('+(7*V)+'deg)',offset:.2},{transform:'rotate('+(-5*V)+'deg)',offset:.5},{transform:'rotate('+(6*V)+'deg)',offset:.82},{transform:'rotate(0)'}],d(1250),0);
    J('coxa-dir',[{transform:'rotate(0)'},{transform:'rotate('+(-6*V)+'deg)',offset:.2},{transform:'rotate('+(5*V)+'deg)',offset:.5},{transform:'rotate('+(-5*V)+'deg)',offset:.82},{transform:'rotate(0)'}],d(1250),40);
    J('canela-esq',[{transform:'rotate(0)'},{transform:'rotate('+(15*V)+'deg)',offset:.2},{transform:'rotate('+(-8*V)+'deg)',offset:.52},{transform:'rotate('+(13*V)+'deg)',offset:.82},{transform:'rotate(0)'}],d(1250),30);
    J('canela-dir',[{transform:'rotate(0)'},{transform:'rotate('+(-14*V)+'deg)',offset:.2},{transform:'rotate('+(7*V)+'deg)',offset:.52},{transform:'rotate('+(-12*V)+'deg)',offset:.82},{transform:'rotate(0)'}],d(1250),80);
    J('pe-esq',[{transform:'rotate(0)'},{transform:'rotate('+(-9*V)+'deg)',offset:.2},{transform:'rotate('+(13*V)+'deg)',offset:.55},{transform:'rotate('+(-7*V)+'deg)',offset:.82},{transform:'rotate(0)'}],d(1250),60);
    J('pe-dir',[{transform:'rotate(0)'},{transform:'rotate('+(8*V)+'deg)',offset:.2},{transform:'rotate('+(-12*V)+'deg)',offset:.55},{transform:'rotate('+(6*V)+'deg)',offset:.82},{transform:'rotate(0)'}],d(1250),110);
    J('braco-dir',[{transform:'rotate(0)'},{transform:'rotate('+(7*V)+'deg)',offset:.18},{transform:'rotate('+(-13*V)+'deg)',offset:.5},{transform:'rotate('+(-8*V)+'deg)',offset:.82},{transform:'rotate(0)'}],d(1250),0);
    J('antebraco-dir',[{transform:'rotate(0)'},{transform:'rotate('+(9*V)+'deg)',offset:.18},{transform:'rotate('+(-15*V)+'deg)',offset:.52},{transform:'rotate(0)'}],d(1250),90);
    J('mao-dir',[{transform:'rotate(0)'},{transform:'rotate('+(-12*V)+'deg)',offset:.52},{transform:'rotate('+(6*V)+'deg)',offset:.82},{transform:'rotate(0)'}],d(1250),190);
    J('braco-esq',[{transform:'rotate(0)'},{transform:'rotate('+(-6*V)+'deg)',offset:.2},{transform:'rotate('+(16*V)+'deg)',offset:.52},{transform:'rotate(0)'}],d(1250),130);
    J('cabeca',[{transform:'rotate(0)'},{transform:'rotate('+(4*V)+'deg)',offset:.2},{transform:'rotate('+(-5*V)+'deg)',offset:.55},{transform:'rotate('+(3*V)+'deg)',offset:.85},{transform:'rotate(0)'}],d(1250),210);
    J('tronco',[{transform:'rotate(0)'},{transform:'rotate('+(2*V)+'deg)',offset:.2},{transform:'rotate('+(-2.5*V)+'deg)',offset:.52},{transform:'rotate(0)'}],d(1250),50);
  }
  else if(name==='apontar'){
    /* tronco gira junto pras opções; ombro antecipa pra trás, cotovelo
       estende com atraso, pulso firma, cabeça olha, peso vai pro pé */
    bigAnim([{transform:'translateX(0)'},{transform:'translateX('+(5*V)+'px)',offset:.3},
             {transform:'translateX('+(4*V)+'px)',offset:.7},{transform:'translateX(0)'}],d(2600),0,'ease-in-out');
    J('tronco',[{transform:'rotate(0)'},{transform:'rotate('+(-2*V)+'deg)',offset:.14},
                {transform:'rotate('+(4.5*V)+'deg)',offset:.34},{transform:'rotate('+(3.6*V)+'deg)',offset:.68},
                {transform:'rotate(0)'}],d(2600),0,'cubic-bezier(.4,0,.3,1)');
    J('braco-esq',[{transform:'rotate(0)'},{transform:'rotate('+(9*V)+'deg)',offset:.14},
                   {transform:'rotate('+(-36*V)+'deg)',offset:.36},{transform:'rotate('+(-33*V)+'deg)',offset:.55},
                   {transform:'rotate('+(-36*V)+'deg)',offset:.74},{transform:'rotate(0)'}],d(2600),40,'cubic-bezier(.4,0,.3,1)');
    J('antebraco-esq',[{transform:'rotate(0)'},{transform:'rotate('+(12*V)+'deg)',offset:.16},
                       {transform:'rotate('+(-9*V)+'deg)',offset:.4},{transform:'rotate('+(-7*V)+'deg)',offset:.7},
                       {transform:'rotate(0)'}],d(2600),150,'cubic-bezier(.4,0,.3,1)');
    J('mao-esq',[{transform:'rotate(0)'},{transform:'rotate('+(-8*V)+'deg)',offset:.44},
                 {transform:'rotate('+(-5*V)+'deg)',offset:.62},{transform:'rotate('+(-8*V)+'deg)',offset:.78},
                 {transform:'rotate(0)'}],d(2600),260,'ease-in-out');
    J('pescoco',[{transform:'rotate(0)'},{transform:'rotate('+(2.6*V)+'deg)',offset:.38},{transform:'rotate(0)'}],d(2600),200,'ease-in-out');
    J('cabeca',[{transform:'rotate(0)'},{transform:'rotate('+(5*V)+'deg) translateX(2px)',offset:.42},
                {transform:'rotate('+(4*V)+'deg) translateX(2px)',offset:.72},{transform:'rotate(0)'}],d(2600),300,'ease-in-out');
    J('coxa-dir',[{transform:'rotate(0)'},{transform:'rotate('+(-3*V)+'deg)',offset:.35},{transform:'rotate(0)'}],d(2600),0,'ease-in-out');
    J('braco-dir',[{transform:'rotate(0)'},{transform:'rotate('+(6*V)+'deg)',offset:.4},{transform:'rotate(0)'}],d(2600),220,'ease-in-out');
  }
  else if(name==='comemorar'){
    /* dança com peso: apoio alterna entre os pés, quadril balança, braços
       assimétricos em fases diferentes, cabeça atrasa, joelhos marcam o ritmo */
    bigAnim([{transform:'translate(0,0) scaleY(1)'},{transform:'translate('+(-6*V)+'px,5px) scaleY(.95)',offset:.16},
             {transform:'translate('+(-7*V)+'px,-14px) scaleY(1.03)',offset:.34},
             {transform:'translate('+(6*V)+'px,5px) scaleY(.95)',offset:.55},
             {transform:'translate('+(7*V)+'px,-14px) scaleY(1.03)',offset:.73},
             {transform:'translate(0,3px) scaleY(.97)',offset:.9},{transform:'translate(0,0) scaleY(1)'}],d(2700),0,'cubic-bezier(.45,0,.35,1)');
    J('tronco',[{transform:'rotate(0)'},{transform:'rotate('+(-4.5*V)+'deg)',offset:.18},
                {transform:'rotate('+(4.5*V)+'deg)',offset:.55},{transform:'rotate('+(-2*V)+'deg)',offset:.82},
                {transform:'rotate(0)'}],d(2700),40,'ease-in-out');
    J('braco-dir',[{transform:'rotate(0)'},{transform:'rotate('+(8*V)+'deg)',offset:.12},
                   {transform:'rotate('+(-16*V)+'deg)',offset:.36},{transform:'rotate('+(10*V)+'deg)',offset:.58},
                   {transform:'rotate('+(-13*V)+'deg)',offset:.78},{transform:'rotate(0)'}],d(2700),0,'cubic-bezier(.4,0,.3,1)');
    J('antebraco-dir',[{transform:'rotate(0)'},{transform:'rotate('+(-20*V)+'deg)',offset:.38},
                       {transform:'rotate('+(14*V)+'deg)',offset:.6},{transform:'rotate('+(-16*V)+'deg)',offset:.8},
                       {transform:'rotate(0)'}],d(2700),120,'cubic-bezier(.4,0,.3,1)');
    J('mao-dir',[{transform:'rotate(0)'},{transform:'rotate('+(-18*V)+'deg)',offset:.42},
                 {transform:'rotate('+(16*V)+'deg)',offset:.64},{transform:'rotate('+(-12*V)+'deg)',offset:.84},
                 {transform:'rotate(0)'}],d(2700),230,'cubic-bezier(.4,0,.3,1)');
    J('braco-esq',[{transform:'rotate(0)'},{transform:'rotate('+(20*V)+'deg)',offset:.3},
                   {transform:'rotate('+(-12*V)+'deg)',offset:.55},{transform:'rotate('+(17*V)+'deg)',offset:.8},
                   {transform:'rotate(0)'}],d(2700),170,'cubic-bezier(.4,0,.3,1)');
    J('antebraco-esq',[{transform:'rotate(0)'},{transform:'rotate('+(15*V)+'deg)',offset:.36},
                       {transform:'rotate('+(-13*V)+'deg)',offset:.62},{transform:'rotate(0)'}],d(2700),290,'cubic-bezier(.4,0,.3,1)');
    J('mao-esq',[{transform:'rotate(0)'},{transform:'rotate('+(14*V)+'deg)',offset:.42},
                 {transform:'rotate('+(-11*V)+'deg)',offset:.68},{transform:'rotate(0)'}],d(2700),400,'cubic-bezier(.4,0,.3,1)');
    J('pescoco',[{transform:'rotate(0)'},{transform:'rotate('+(-3*V)+'deg)',offset:.4},
                 {transform:'rotate('+(3*V)+'deg)',offset:.72},{transform:'rotate(0)'}],d(2700),260,'ease-in-out');
    J('cabeca',[{transform:'rotate(0)'},{transform:'rotate('+(-6*V)+'deg)',offset:.42},
                {transform:'rotate('+(6*V)+'deg)',offset:.74},{transform:'rotate('+(-2.5*V)+'deg)',offset:.9},
                {transform:'rotate(0)'}],d(2700),370,'ease-in-out');
    J('coxa-esq',[{transform:'rotate(0)'},{transform:'rotate('+(6*V)+'deg)',offset:.18},
                  {transform:'rotate('+(-4*V)+'deg)',offset:.55},{transform:'rotate('+(3*V)+'deg)',offset:.82},
                  {transform:'rotate(0)'}],d(2700),0,'ease-in-out');
    J('coxa-dir',[{transform:'rotate(0)'},{transform:'rotate('+(-5*V)+'deg)',offset:.18},
                  {transform:'rotate('+(6*V)+'deg)',offset:.55},{transform:'rotate('+(-3*V)+'deg)',offset:.82},
                  {transform:'rotate(0)'}],d(2700),70,'ease-in-out');
    J('canela-esq',[{transform:'rotate(0)'},{transform:'rotate('+(13*V)+'deg)',offset:.18},
                    {transform:'rotate('+(-6*V)+'deg)',offset:.38},{transform:'rotate('+(11*V)+'deg)',offset:.58},
                    {transform:'rotate(0)'}],d(2700),30,'ease-in-out');
    J('canela-dir',[{transform:'rotate(0)'},{transform:'rotate('+(-11*V)+'deg)',offset:.2},
                    {transform:'rotate('+(6*V)+'deg)',offset:.58},{transform:'rotate('+(-9*V)+'deg)',offset:.78},
                    {transform:'rotate(0)'}],d(2700),100,'ease-in-out');
    J('pe-esq',[{transform:'rotate(0)'},{transform:'rotate('+(-8*V)+'deg)',offset:.36},
                {transform:'rotate('+(6*V)+'deg)',offset:.58},{transform:'rotate(0)'}],d(2700),90,'ease-in-out');
    J('pe-dir',[{transform:'rotate(0)'},{transform:'rotate('+(7*V)+'deg)',offset:.6},
                {transform:'rotate('+(-5*V)+'deg)',offset:.8},{transform:'rotate(0)'}],d(2700),160,'ease-in-out');
  }
  else if(name==='pensar'){
    /* peso num pé, tronco cede, mão sobe pro queixo, cabeça+pescoço inclinam
       em cascata, micro acenos durante a pausa, saída com overshoot */
    bigAnim([{transform:'translateX(0)'},{transform:'translateX('+(-4*V)+'px)',offset:.3},
             {transform:'translateX('+(-3*V)+'px)',offset:.75},{transform:'translateX(0)'}],d(3400),0,'ease-in-out');
    J('coxa-esq',[{transform:'rotate(0)'},{transform:'rotate('+(3.5*V)+'deg)',offset:.3},{transform:'rotate(0)'}],d(3400),0,'ease-in-out');
    J('canela-dir',[{transform:'rotate(0)'},{transform:'rotate('+(-7*V)+'deg)',offset:.32},{transform:'rotate(0)'}],d(3400),80,'ease-in-out');
    J('pe-dir',[{transform:'rotate(0)'},{transform:'rotate('+(6*V)+'deg)',offset:.34},{transform:'rotate(0)'}],d(3400),160,'ease-in-out');
    J('tronco',[{transform:'rotate(0)'},{transform:'rotate('+(-2.6*V)+'deg)',offset:.3},
                {transform:'rotate('+(-2*V)+'deg)',offset:.6},{transform:'rotate('+(-2.6*V)+'deg)',offset:.8},
                {transform:'rotate(0)'}],d(3400),60,'ease-in-out');
    J('braco-esq',[{transform:'rotate(0)'},{transform:'rotate('+(-11*V)+'deg)',offset:.32},
                   {transform:'rotate('+(-9*V)+'deg)',offset:.7},{transform:'rotate(0)'}],d(3400),120,'ease-in-out');
    J('antebraco-esq',[{transform:'rotate(0)'},{transform:'rotate('+(-30*V)+'deg)',offset:.38},
                       {transform:'rotate('+(-27*V)+'deg)',offset:.55},{transform:'rotate('+(-30*V)+'deg)',offset:.74},
                       {transform:'rotate(0)'}],d(3400),240,'ease-in-out');
    J('mao-esq',[{transform:'rotate(0)'},{transform:'rotate('+(-10*V)+'deg)',offset:.42},
                 {transform:'rotate('+(-7*V)+'deg)',offset:.62},{transform:'rotate(0)'}],d(3400),360,'ease-in-out');
    J('pescoco',[{transform:'rotate(0)'},{transform:'rotate('+(3.4*V)+'deg)',offset:.36},
                 {transform:'rotate('+(2.8*V)+'deg)',offset:.7},{transform:'rotate(0)'}],d(3400),300,'ease-in-out');
    J('cabeca',[{transform:'rotate(0)'},{transform:'rotate('+(6.5*V)+'deg) translateY(3px)',offset:.4},
                {transform:'rotate('+(5*V)+'deg) translateY(2px)',offset:.58},
                {transform:'rotate('+(6.5*V)+'deg) translateY(3px)',offset:.78},
                {transform:'rotate('+(-2*V)+'deg)',offset:.93},{transform:'rotate(0)'}],d(3400),420,'ease-in-out');
    J('braco-dir',[{transform:'rotate(0)'},{transform:'rotate('+(4*V)+'deg)',offset:.4},{transform:'rotate(0)'}],d(3400),300,'ease-in-out');
  }
  else if(name==='dormir'){
    /* estado persistente: corpo cede em cascata e FICA (fill forwards),
       respiração lenta nas imagens, idle não interfere */
    J('tronco',[{transform:'rotate(0)'},{transform:'rotate('+(-1.6*V)+'deg) translateY(2px)'}],d(1900),0,'ease-in-out','forwards');
    J('pescoco',[{transform:'rotate(0)'},{transform:'rotate('+(3.2*V)+'deg)'}],d(1900),180,'ease-in-out','forwards');
    J('cabeca',[{transform:'rotate(0)'},{transform:'rotate('+(7.5*V)+'deg) translateY(5px)'}],d(1900),360,'ease-in-out','forwards');
    J('braco-dir',[{transform:'rotate(0)'},{transform:'rotate('+(5*V)+'deg)'}],d(1900),240,'ease-in-out','forwards');
    J('antebraco-dir',[{transform:'rotate(0)'},{transform:'rotate('+(7*V)+'deg)'}],d(1900),420,'ease-in-out','forwards');
    J('braco-esq',[{transform:'rotate(0)'},{transform:'rotate('+(-4*V)+'deg)'}],d(1900),320,'ease-in-out','forwards');
    J('coxa-esq',[{transform:'rotate(0)'},{transform:'rotate('+(2*V)+'deg)'}],d(1900),0,'ease-in-out','forwards');
    J('coxa-dir',[{transform:'rotate(0)'},{transform:'rotate('+(-2*V)+'deg)'}],d(1900),90,'ease-in-out','forwards');
  }
}

/* Auditoria: lista animações vivas por camada (pose=wrappers, respiração=imagens).
   Snapshot captura só wrappers; respiração nunca entra no rigFrom. */
function debugAnimations(){var out={pose:{},respiracao:rigBreath.length,ritmo:breathDur};
  Object.keys(rigWrap).forEach(function(k){out.pose[k]=rigWrap[k].getAnimations().length;});
  var big=document.querySelector('#dom-big');out.big=big?big.getAnimations().length:0;return out;}
window.DomAnim={react:react,point:point,wake:wake,armSleep:armSleep,state:function(){return{pose:state.pose,mode:state.mode};},debugAnimations:debugAnimations,init:init};
/* preferência de movimento muda com a página aberta: respeita na hora */
if(mq&&mq.addEventListener)mq.addEventListener('change',function(e){
  reduced=e.matches;
  if(reduced){clearTimeout(idleTimer);cancelBody();
    breathAnims.forEach(function(a){try{a.cancel();}catch(err){}});breathAnims=[];breathSlow=null;
    rigClear();rigBreath.forEach(function(a){try{a.cancel();}catch(err){}});rigBreath=[];breathDur=0;}
  else{breathe();rigBreathe();scheduleIdle();}
});
/* aba oculta: respiração pausa (sem gastar bateria/compositor à toa) */
document.addEventListener('visibilitychange',function(){
  var all=breathAnims.concat(rigBreath);
  all.forEach(function(a){try{document.hidden?a.pause():a.play();}catch(e){}});
});
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);else init();
})();
