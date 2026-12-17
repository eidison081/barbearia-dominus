/* Dom Animation Engine v2 — único controlador visual do mascote.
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
var targets=[],idleTimer=null,sleepTimer=null,breathAnims=[];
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
  targets=[stage(document.querySelector('#dom-fab-img'),false),
           stage(document.querySelector('#chat-dom'),false),
           stage(document.querySelector('#dom-big-img'),true)].filter(Boolean);
  preload();breathe();scheduleIdle();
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
  crossfade(p,token);breathe();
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
  move('acordar',token,function(){if(token===state.token)react('acenar');});
}
function point(){react('apontar');}
window.DomAnim={react:react,point:point,wake:wake,armSleep:armSleep,state:function(){return{pose:state.pose,mode:state.mode};},init:init};
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);else init();
})();
