/* Dom Animation Engine — MOTOR ÚNICO (consolidação 17/12/2026).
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
var reduced=window.matchMedia&&matchMedia('(prefers-reduced-motion: reduce)').matches;
var state={pose:'acenar',mode:'idle',token:0};
var targets=[],idleTimer=null,sleepTimer=null,breathAnims=[],inited=false,rigInited=false;
function srcFor(t,p){return t.big?'/assets/img/dom-'+p+'-livre.png':'/assets/img/dom-'+p+'.webp';}
function preload(){POSES.forEach(function(p){['-livre.png','.webp'].forEach(function(s){var i=new Image();i.src='/assets/img/dom-'+p+s;});});}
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
function init(){
  if(inited)return;inited=true;
  targets=[stage(document.querySelector('#dom-fab-img'),false),
           stage(document.querySelector('#chat-dom'),false)].filter(Boolean);
  preload();breathe();scheduleIdle();initRig();
  var big=document.querySelector('#dom-big');
  if(big)big.addEventListener('click',function(){wake();});
}
function cancelBody(){targets.forEach(function(t){if(t.bodyAnim){try{t.bodyAnim.cancel();}catch(e){}t.bodyAnim=null;}});}
function breathe(){
  breathAnims.forEach(function(a){try{a.cancel();}catch(e){}});breathAnims=[];
  if(reduced||!targets.length)return;
  var slow=state.pose==='dormir';
  targets.forEach(function(t){
    if(!t.wrap.animate)return;
    breathAnims.push(t.wrap.animate([
      {transform:'translateY(0) rotate(-.5deg) scale(1,1)'},
      {transform:'translateY('+(slow?-1:-3)+'px) rotate(.5deg) scale(1.005,'+(slow?1.008:1.015)+')'},
      {transform:'translateY(0) rotate(-.5deg) scale(1,1)'}
    ],{duration:slow?5200:3400,iterations:Infinity,easing:'ease-in-out'}));
  });
}
/* Crossfade cancelável: cada troca cancela a anterior e carrega o token da
   reação. onfinish de uma troca velha (token != atual) não faz nada. */
function crossfade(p,token){
  targets.forEach(function(t){
    var next=srcFor(t,p);
    if(t.fade){try{t.fade.cancel();}catch(e){}t.fade=null;}
    t.over.style.opacity='0';
    if(t.shown===p&&t.img.getAttribute('src')===next)return;
    if(reduced||!t.over.animate){t.img.src=next;t.shown=p;return;}
    t.over.src=next;
    var start=function(){
      if(token!==state.token)return; /* troca velha: ignora */
      var a=t.over.animate([{opacity:0},{opacity:1}],{duration:220,easing:'ease-out',fill:'forwards'});
      t.fade=a;
      a.onfinish=function(){
        if(token!==state.token)return; /* pose nova já chegou: não sobrescreve */
        t.img.src=next;t.shown=p;t.over.style.opacity='0';
        try{a.cancel();}catch(e){}
        if(t.fade===a)t.fade=null;
      };
    };
    if(t.over.decode){t.over.decode().then(start).catch(start);}else start();
  });
}
var MOVES={
  acenar:[{transform:'rotate(0)'},{transform:'rotate(-4deg) translateY(-5px)'},{transform:'rotate(4deg)'},{transform:'rotate(0)'}],
  /* apontar: inclina pras opções, segura, volta */
  apontar:[{transform:'translateX(0) rotate(0)',offset:0},{transform:'translateX(16px) rotate(4deg)',offset:.18},
           {transform:'translateX(11px) rotate(3deg)',offset:.45},{transform:'translateX(16px) rotate(4deg)',offset:.7},
           {transform:'translateX(0) rotate(0)',offset:1}],
  comemorar:[{transform:'rotate(0) translateY(0)'},{transform:'rotate(-7deg) translateY(-16px)'},{transform:'rotate(7deg) translateY(0)'},{transform:'rotate(-7deg) translateY(-16px)'},{transform:'rotate(7deg) translateY(0)'},{transform:'rotate(0) translateY(0)'}],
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
var DUR={acenar:1400,apontar:2600,comemorar:2200,joinha:1100,pensar:3200,dormir:900,acordar:900};
function move(p,token,done){
  cancelBody();if(reduced){if(done)done();return;}
  var pending=targets.length;
  if(!pending){if(done)done();return;}
  targets.forEach(function(t){
    if(!t.body.animate){if(--pending===0&&done)done();return;}
    var a=t.body.animate(MOVES[p],{duration:DUR[p]||1200,easing:'cubic-bezier(.45,0,.55,1)',fill:p==='dormir'?'forwards':'none'});
    t.bodyAnim=a;
    a.onfinish=function(){
      if(t.bodyAnim===a)t.bodyAnim=null;
      if(token!==state.token)return; /* reação nova assumiu */
      if(--pending===0&&done)done();
    };
  });
}
function react(p){
  if(POSES.indexOf(p)<0)p='acenar';
  var token=++state.token;state.pose=p;state.mode='react';
  clearTimeout(idleTimer); /* idle nunca briga com reação */
  crossfade(p,token);breathe();rigReact(p);
  move(p,token,function(){
    if(token!==state.token)return;
    if(p==='dormir'){state.mode='sleep';return;}
    state.mode='idle';scheduleIdle();
  });
  var st=document.querySelector('#chat-status');
  if(st)st.textContent=p==='dormir'?'dormindo… clica pra acordar':'online agora';
  if(p!=='dormir')armSleep();else clearTimeout(sleepTimer);
  return state;
}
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
      var frames=IDLES[Math.floor(Math.random()*IDLES.length)];
      rigIdleMove();
      targets.forEach(function(t){
        if(!t.body.animate)return;
        var a=t.body.animate(frames,{duration:1500,easing:'ease-in-out'});
        t.bodyAnim=a;
        a.onfinish=function(){if(t.bodyAnim===a)t.bodyAnim=null;};
      });
      /* próximo idle só depois deste terminar, se nada interromper */
      idleTimer=setTimeout(function(){if(token===state.token&&state.mode==='idle')scheduleIdle();},1600);
    }else scheduleIdle();
  },3800+Math.random()*5200);
}
function armSleep(){clearTimeout(sleepTimer);sleepTimer=setTimeout(function(){react('dormir');},45000);}
/* Despertar suave: espreguiça (pose dormir ainda), depois acena. */
function wake(){
  if(state.pose!=='dormir'){armSleep();return;}
  var token=++state.token;state.mode='react';clearTimeout(idleTimer);
  rigWake();
  move('acordar',token,function(){if(token===state.token)react('acenar');});
}
function point(){react('apontar');}

/* ===== Rig articulado do personagem grande (ex-dom-rig.js, mesmo motor) ===== */
var PARTS=[['coxa-esq','40.9% 82.1%'],['coxa-dir','61.4% 82.1%'],['canela-esq','40.3% 89.3%'],['canela-dir','61.1% 89.3%'],['pe-esq','39.6% 94.6%'],['pe-dir','62.4% 94.6%'],['tronco','55% 83%'],['pescoco','54.7% 44%'],['braco-esq','68.7% 58.8%'],['antebraco-esq','70.5% 67.9%'],['mao-esq','71.1% 76.2%'],['braco-dir','35% 50%'],['antebraco-dir','23.5% 43.9%'],['mao-dir','19.5% 27.4%'],['cabeca','55.3% 44.6%']];
var rigEl={},rigWrap={},rigReady=false,rigTimers=[],rigBreath=[];
function rigLater(fn,ms){rigTimers.push(setTimeout(fn,ms));}
function rigClear(){rigTimers.forEach(clearTimeout);rigTimers=[];
  Object.keys(rigEl).forEach(function(k){rigEl[k].getAnimations().forEach(function(a){a.cancel();});});
  var big=document.querySelector('#dom-big');if(big)big.getAnimations().forEach(function(a){a.cancel();});}
function rigAnim(node,frames,dur,delay,fill){if(reduced||!node)return;node.animate(frames,{duration:dur,delay:delay||0,easing:'cubic-bezier(.45,0,.35,1)',fill:fill||'backwards'});}
/* Respiração em wrappers próprios: nunca disputa transform com a pose da peça. */
function rigBreathe(){rigBreath.forEach(function(a){try{a.cancel();}catch(e){}});rigBreath=[];
  if(reduced||!rigReady)return;
  var dur=state.pose==='dormir'?5200:3200;
  if(rigWrap.tronco)rigBreath.push(rigWrap.tronco.animate([{transform:'scaleY(1)'},{transform:'scaleY(1.018) translateY(-1px)'},{transform:'scaleY(1)'}],{duration:dur,iterations:Infinity,easing:'ease-in-out'}));
  if(rigWrap.cabeca)rigBreath.push(rigWrap.cabeca.animate([{transform:'rotate(0) translateY(0)'},{transform:'rotate(1.2deg) translateY(-2px)'},{transform:'rotate(0) translateY(0)'}],{duration:dur,delay:180,iterations:Infinity,easing:'ease-in-out'}));}
/* Espreguiçar do grande ao acordar, antes do acenar. */
function rigWake(){if(!rigReady||reduced)return;rigClear();rigBreathe();
  var big=document.querySelector('#dom-big');
  rigAnim(big,[{transform:'translateY(2px) scaleY(1)'},{transform:'translateY(-9px) scaleY(1.045)',offset:.55},{transform:'translateY(0) scaleY(1)'}],900);
  rigAnim(rigEl.cabeca,[{transform:'rotate(11deg) translateY(6px)'},{transform:'rotate(-5deg) translateY(-4px)',offset:.55},{transform:'rotate(0) translateY(0)'}],900);
  rigAnim(rigEl['antebraco-dir'],[{transform:'rotate(0)'},{transform:'rotate(-26deg)',offset:.55},{transform:'rotate(0)'}],900);
  rigAnim(rigEl['braco-esq'],[{transform:'rotate(0)'},{transform:'rotate(24deg)',offset:.55},{transform:'rotate(0)'}],900,80);
  rigAnim(rigEl.tronco,[{transform:'scaleY(1)'},{transform:'scaleY(1.03)',offset:.55},{transform:'scaleY(1)'}],900);}
function initRig(){
  if(rigInited)return;rigInited=true;
  var big=document.querySelector('#dom-big');if(!big)return;
  var load=function(pt){return new Promise(function(res,rej){var i=new Image();
    i.onload=function(){(i.decode?i.decode():Promise.resolve()).then(function(){res(i);},function(){res(i);});};
    i.onerror=rej;i.src='/assets/img/partes/'+pt[0]+'.png';});};
  Promise.all(PARTS.map(load)).then(function(imgs){
    /* só substitui a imagem original depois que TODAS as peças carregaram */
    big.innerHTML='';big.classList.add('dom-rig');
    PARTS.forEach(function(pt,idx){var i=imgs[idx];i.alt='';i.className='dom-part';i.style.transformOrigin=pt[1];var w=document.createElement('span');w.className='dom-part-wrap';w.style.transformOrigin=pt[1];w.appendChild(i);big.appendChild(w);rigEl[pt[0]]=i;rigWrap[pt[0]]=w;});
    rigReady=true;rigBreathe();
    rigReact(state.pose); /* pose atual sempre, em qualquer mode */
  }).catch(function(){
    /* fallback: grande entra no crossfade com a imagem original, sem tocar nas peças */
    var t=stage(document.querySelector('#dom-big-img'),true);
    if(t){targets.push(t);breathe();}
  });
}
function rigIdleMove(){if(!rigReady||reduced)return;var m=Math.random();
  if(m<.4)rigAnim(rigEl.cabeca,[{transform:'rotate(0)'},{transform:'rotate(-5deg)'},{transform:'rotate(3deg)'},{transform:'rotate(0)'}],1600);
  else if(m<.7)rigAnim(rigEl['antebraco-dir'],[{transform:'rotate(0)'},{transform:'rotate(-12deg)'},{transform:'rotate(10deg)'},{transform:'rotate(-8deg)'},{transform:'rotate(0)'}],1500);
  else rigAnim(rigEl['braco-esq'],[{transform:'rotate(0)'},{transform:'rotate(9deg)'},{transform:'rotate(0)'}],1300);}
function rigReact(name){if(!rigReady)return;rigClear();rigBreathe();
  var big=document.querySelector('#dom-big');
  if(name==='acenar'||name==='joinha'){rigAnim(rigEl['antebraco-dir'],[{transform:'rotate(0)'},{transform:'rotate(-16deg)'},{transform:'rotate(14deg)'},{transform:'rotate(-16deg)'},{transform:'rotate(14deg)'},{transform:'rotate(0)'}],1700);
    rigAnim(rigEl['mao-dir'],[{transform:'rotate(0)'},{transform:'rotate(-18deg)'},{transform:'rotate(16deg)'},{transform:'rotate(-18deg)'},{transform:'rotate(16deg)'},{transform:'rotate(0)'}],1700,60);rigAnim(rigEl.cabeca,[{transform:'rotate(0)'},{transform:'rotate(-4deg)'},{transform:'rotate(3deg)'},{transform:'rotate(0)'}],1700,140);rigAnim(rigEl.pescoco,[{transform:'rotate(0)'},{transform:'rotate(-2deg)'},{transform:'rotate(1.5deg)'},{transform:'rotate(0)'}],1700,220);}
  else if(name==='apontar'){rigAnim(rigEl['antebraco-esq'],[{transform:'rotate(0)'},{transform:'rotate(-30deg)'},{transform:'rotate(-26deg)'},{transform:'rotate(-30deg)'},{transform:'rotate(0)'}],2400,60);rigAnim(rigEl['mao-esq'],[{transform:'rotate(0)'},{transform:'rotate(-12deg)'},{transform:'rotate(-12deg)'},{transform:'rotate(0)'}],2400,120);rigAnim(rigEl['braco-esq'],[{transform:'rotate(0)'},{transform:'rotate(-38deg)'},{transform:'rotate(-34deg)'},{transform:'rotate(-38deg)'},{transform:'rotate(0)'}],2400);
    rigAnim(rigEl.cabeca,[{transform:'rotate(0)'},{transform:'rotate(6deg) translateX(3px)'},{transform:'rotate(6deg) translateX(3px)'},{transform:'rotate(0)'}],2400,120);}
  else if(name==='comemorar'){
    rigAnim(big,[{transform:'translateY(0) scaleY(1)'},{transform:'translateY(7px) scaleY(.92)',offset:.18},{transform:'translateY(-30px) scaleY(1.05)',offset:.45},{transform:'translateY(0) scaleY(.9)',offset:.72},{transform:'translateY(-12px) scaleY(1.02)',offset:.86},{transform:'translateY(0) scaleY(1)'}],1500);
    rigAnim(rigEl['antebraco-dir'],[{transform:'rotate(0)'},{transform:'rotate(-24deg)'},{transform:'rotate(18deg)'},{transform:'rotate(-24deg)'},{transform:'rotate(0)'}],1500);
    rigAnim(rigEl['braco-esq'],[{transform:'rotate(0)'},{transform:'rotate(26deg)'},{transform:'rotate(-14deg)'},{transform:'rotate(26deg)'},{transform:'rotate(0)'}],1500,90);
    rigAnim(rigEl.cabeca,[{transform:'rotate(0)'},{transform:'rotate(-7deg)'},{transform:'rotate(7deg)'},{transform:'rotate(-5deg)'},{transform:'rotate(0)'}],1500,160);
    rigAnim(rigEl['canela-esq'],[{transform:'rotate(0)'},{transform:'rotate(16deg)',offset:.18},{transform:'rotate(-6deg)',offset:.45},{transform:'rotate(14deg)',offset:.72},{transform:'rotate(0)'}],1500);
    rigAnim(rigEl['canela-dir'],[{transform:'rotate(0)'},{transform:'rotate(-16deg)',offset:.18},{transform:'rotate(6deg)',offset:.45},{transform:'rotate(-14deg)',offset:.72},{transform:'rotate(0)'}],1500);
    rigAnim(rigEl['pe-esq'],[{transform:'rotate(0)'},{transform:'rotate(-12deg)',offset:.45},{transform:'rotate(8deg)',offset:.72},{transform:'rotate(0)'}],1500);
    rigAnim(rigEl['pe-dir'],[{transform:'rotate(0)'},{transform:'rotate(12deg)',offset:.45},{transform:'rotate(-8deg)',offset:.72},{transform:'rotate(0)'}],1500);
    rigAnim(rigEl['mao-dir'],[{transform:'rotate(0)'},{transform:'rotate(-20deg)'},{transform:'rotate(18deg)'},{transform:'rotate(0)'}],1500,60);}
  else if(name==='pensar'){rigAnim(rigEl.cabeca,[{transform:'rotate(0)'},{transform:'rotate(8deg) translateY(3px)',offset:.3},{transform:'rotate(8deg) translateY(3px)',offset:.75},{transform:'rotate(0)'}],3200);
    rigAnim(rigEl['braco-esq'],[{transform:'rotate(0)'},{transform:'rotate(-16deg)'},{transform:'rotate(-16deg)'},{transform:'rotate(0)'}],3200,100);}
  else if(name==='dormir'){/* estado persistente: cabeça inclinada (forwards) + respiração lenta no wrapper */
    rigAnim(rigEl.cabeca,[{transform:'rotate(0)'},{transform:'rotate(11deg) translateY(6px)'}],1800,0,'forwards');}
}

window.DomAnim={react:react,point:point,wake:wake,armSleep:armSleep,state:function(){return{pose:state.pose,mode:state.mode};},init:init};
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);else init();
})();
