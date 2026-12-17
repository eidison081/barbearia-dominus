/* Dom Animation Engine — único controlador visual do mascote.
   Estado único, crossfade curto entre poses, transform corporal via WAAPI
   (independente da troca de imagem), idle aleatório, interrupção segura. */
(function(){
'use strict';
var POSES=['acenar','apontar','comemorar','joinha','pensar','dormir'];
var reduced=window.matchMedia&&matchMedia('(prefers-reduced-motion: reduce)').matches;
var state={pose:'acenar',mode:'idle',token:0};
var targets=[],bodyAnims=[],idleTimer=null,sleepTimer=null,breathAnims=[];
function srcFor(t,p){return t.big?'/assets/img/dom-'+p+'-livre.png':'/assets/img/dom-'+p+'.webp';}
function preload(){POSES.forEach(function(p){['-livre.png','.webp'].forEach(function(s){var i=new Image();i.src='/assets/img/dom-'+p+s;});});}
function stage(img,big){
  if(!img)return null;
  var wrap=document.createElement('span');wrap.className='dom-stage'+(big?' dom-stage-big':'');
  img.parentNode.insertBefore(wrap,img);wrap.appendChild(img);
  var over=img.cloneNode();over.removeAttribute('id');over.className='dom-layer';over.alt='';over.setAttribute('aria-hidden','true');
  wrap.appendChild(over);
  img.classList.add('dom-layer','dom-base');
  return {img:img,over:over,wrap:wrap,big:!!big};
}
function init(){
  targets=[stage(document.querySelector('#dom-fab-img'),false),
           stage(document.querySelector('#chat-dom'),false),
           stage(document.querySelector('#dom-big-img'),true)].filter(Boolean);
  preload();breathe();scheduleIdle();
  var big=document.querySelector('#dom-big');
  if(big)big.addEventListener('click',function(){wake();});
}
function cancelBody(){bodyAnims.forEach(function(a){try{a.cancel();}catch(e){}});bodyAnims=[];}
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
function crossfade(p){
  targets.forEach(function(t){
    var next=srcFor(t,p);
    if(t.img.getAttribute('src')===next)return;
    t.over.src=next;
    if(reduced||!t.over.animate){t.img.src=next;return;}
    t.over.style.opacity='0';
    var a=t.over.animate([{opacity:0},{opacity:1}],{duration:220,easing:'ease-out',fill:'forwards'});
    a.onfinish=function(){t.img.src=next;t.over.style.opacity='0';try{a.cancel();}catch(e){}};
  });
}
var MOVES={
  acenar:[{transform:'rotate(0)'},{transform:'rotate(-4deg) translateY(-5px)'},{transform:'rotate(4deg)'},{transform:'rotate(0)'}],
  apontar:[{transform:'translateX(0) rotate(0)'},{transform:'translateX(16px) rotate(4deg)'},{transform:'translateX(10px) rotate(3deg)'},{transform:'translateX(16px) rotate(4deg)'},{transform:'translateX(0) rotate(0)'}],
  comemorar:[{transform:'rotate(0) translateY(0)'},{transform:'rotate(-7deg) translateY(-16px)'},{transform:'rotate(7deg) translateY(0)'},{transform:'rotate(-7deg) translateY(-16px)'},{transform:'rotate(7deg) translateY(0)'},{transform:'rotate(0) translateY(0)'}],
  joinha:[{transform:'translateY(0) scale(1,1)'},{transform:'translateY(6px) scale(1.05,.92)'},{transform:'translateY(-38px) rotate(-3deg) scale(.99,1.02)'},{transform:'translateY(0) scale(1.04,.94)'},{transform:'translateY(0) scale(1,1)'}],
  pensar:[{transform:'rotate(0) translateY(0)'},{transform:'rotate(-3deg) translateY(3px)'},{transform:'rotate(-2deg) translateY(2px)'},{transform:'rotate(0) translateY(0)'}],
  dormir:[{transform:'rotate(0)'},{transform:'rotate(-3deg) translateY(2px)'}]
};
var DUR={acenar:1400,apontar:1600,comemorar:2200,joinha:1100,pensar:2400,dormir:900};
function move(p,token){
  cancelBody();if(reduced)return;
  targets.forEach(function(t){
    if(!t.img.animate)return;
    var frames=MOVES[p].map(function(f){return{transform:f.transform};});
    var a=t.img.animate(frames,{duration:DUR[p]||1200,easing:'cubic-bezier(.45,0,.55,1)',fill:p==='dormir'?'forwards':'none'});
    bodyAnims.push(a);
    a.onfinish=function(){if(token===state.token&&p!=='dormir'&&p!=='apontar'&&p!=='pensar'){state.mode='idle';scheduleIdle();}};
  });
}
function react(p){
  if(POSES.indexOf(p)<0)p='acenar';
  var token=++state.token;state.pose=p;state.mode='react';
  clearTimeout(idleTimer);
  crossfade(p);breathe();move(p,token);
  var st=document.querySelector('#chat-status');
  if(st)st.textContent=p==='dormir'?'dormindo… clica pra acordar':'online agora';
  if(p!=='dormir')armSleep();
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
    if(state.mode==='idle'&&state.pose!=='dormir'&&chat&&!chat.hidden){
      cancelBody();
      var frames=IDLES[Math.floor(Math.random()*IDLES.length)];
      targets.forEach(function(t){if(t.img.animate)bodyAnims.push(t.img.animate(frames,{duration:1500,easing:'ease-in-out'}));});
    }
    scheduleIdle();
  },3800+Math.random()*5200);
}
function armSleep(){clearTimeout(sleepTimer);sleepTimer=setTimeout(function(){react('dormir');},45000);}
function wake(){if(state.pose==='dormir')react('acenar');else armSleep();}
function point(){react('apontar');}
window.DomAnim={react:react,point:point,wake:wake,armSleep:armSleep,state:function(){return{pose:state.pose,mode:state.mode};},init:init};
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);else init();
})();
