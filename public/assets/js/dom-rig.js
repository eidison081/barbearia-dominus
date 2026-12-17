/* Dom 2.5D articulado — peças com overlap e preenchimento atrás das juntas */
(function(){
var big=document.getElementById('dom-big'); if(!big) return;
var reduced=matchMedia('(prefers-reduced-motion: reduce)').matches;
var PARTS=[['perna-esq','41.9% 81.8%'],['perna-dir','60.3% 81.8%'],['tronco','55% 83%'],['braco-esq','68.7% 58.8%'],['antebraco-dir','23.5% 43.9%'],['cabeca','55.3% 44.6%']];
var el={};
function loadPart(p){return new Promise(function(res,rej){var i=new Image();i.onload=function(){(i.decode?i.decode():Promise.resolve()).then(function(){res(i);},function(){res(i);});};i.onerror=rej;i.src='/assets/img/partes/'+p[0]+'.png';});}
Promise.all(PARTS.map(loadPart)).then(function(imgs){
 /* fallback: só substitui a imagem original depois que TODAS as peças carregaram */
 big.innerHTML=''; big.classList.add('dom-rig');
 PARTS.forEach(function(p,idx){var i=imgs[idx];i.alt='';i.className='dom-part';i.style.transformOrigin=p[1];big.appendChild(i);el[p[0]]=i;});
 start();
}).catch(function(){ /* peça falhou: mantém #dom-big-img e o motor v2, sem tocar no DOM */ });
function start(){
var token=0, timers=[];
function later(fn,ms){timers.push(setTimeout(fn,ms));}
function clearAll(){timers.forEach(clearTimeout);timers=[];Object.values(el).forEach(function(i){i.getAnimations().forEach(function(a){a.cancel();});});big.getAnimations().forEach(function(a){a.cancel();});}
function anim(node,frames,dur,delay){if(reduced)return;node.animate(frames,{duration:dur,delay:delay||0,easing:'cubic-bezier(.45,0,.35,1)',fill:'backwards'});}
function breathe(){if(reduced)return;el.tronco.animate([{transform:'scaleY(1)'},{transform:'scaleY(1.018) translateY(-1px)'},{transform:'scaleY(1)'}],{duration:3200,iterations:Infinity,easing:'ease-in-out'});
 el.cabeca.animate([{transform:'rotate(0) translateY(0)'},{transform:'rotate(1.2deg) translateY(-2px)'},{transform:'rotate(0) translateY(0)'}],{duration:3200,delay:180,iterations:Infinity,easing:'ease-in-out'});}
function idle(){var t=++token;clearAll();breathe();
 (function loop(){if(t!==token)return;var wait=3800+Math.random()*5200;
  later(function(){if(t!==token)return;var m=Math.random();
   if(m<.4){anim(el.cabeca,[{transform:'rotate(0)'},{transform:'rotate(-5deg)'},{transform:'rotate(3deg)'},{transform:'rotate(0)'}],1600);}
   else if(m<.7){anim(el['antebraco-dir'],[{transform:'rotate(0)'},{transform:'rotate(-12deg)'},{transform:'rotate(10deg)'},{transform:'rotate(-8deg)'},{transform:'rotate(0)'}],1500);}
   else{anim(el['braco-esq'],[{transform:'rotate(0)'},{transform:'rotate(9deg)'},{transform:'rotate(0)'}],1300);}
   loop();},wait);})();}
function react(name){var t=++token;clearAll();breathe();
 if(name==='acenar'||name==='joinha'){anim(el['antebraco-dir'],[{transform:'rotate(0)'},{transform:'rotate(-16deg)'},{transform:'rotate(14deg)'},{transform:'rotate(-16deg)'},{transform:'rotate(14deg)'},{transform:'rotate(0)'}],1700);
  anim(el.cabeca,[{transform:'rotate(0)'},{transform:'rotate(-4deg)'},{transform:'rotate(3deg)'},{transform:'rotate(0)'}],1700,140);}
 else if(name==='apontar'){anim(el['braco-esq'],[{transform:'rotate(0)'},{transform:'rotate(-38deg)'},{transform:'rotate(-34deg)'},{transform:'rotate(-38deg)'},{transform:'rotate(0)'}],2400);
  anim(el.cabeca,[{transform:'rotate(0)'},{transform:'rotate(6deg) translateX(3px)'},{transform:'rotate(6deg) translateX(3px)'},{transform:'rotate(0)'}],2400,120);}
 else if(name==='comemorar'){ /* antecipação, salto, squash */
  anim(big,[{transform:'translateY(0) scaleY(1)'},{transform:'translateY(7px) scaleY(.92)',offset:.18},{transform:'translateY(-30px) scaleY(1.05)',offset:.45},{transform:'translateY(0) scaleY(.9)',offset:.72},{transform:'translateY(-12px) scaleY(1.02)',offset:.86},{transform:'translateY(0) scaleY(1)'}],1500);
  anim(el['antebraco-dir'],[{transform:'rotate(0)'},{transform:'rotate(-24deg)'},{transform:'rotate(18deg)'},{transform:'rotate(-24deg)'},{transform:'rotate(0)'}],1500);
  anim(el['braco-esq'],[{transform:'rotate(0)'},{transform:'rotate(26deg)'},{transform:'rotate(-14deg)'},{transform:'rotate(26deg)'},{transform:'rotate(0)'}],1500,90);
  anim(el.cabeca,[{transform:'rotate(0)'},{transform:'rotate(-7deg)'},{transform:'rotate(7deg)'},{transform:'rotate(-5deg)'},{transform:'rotate(0)'}],1500,160);
  anim(el['perna-esq'],[{transform:'rotate(0)'},{transform:'rotate(7deg)'},{transform:'rotate(0)'}],1500);
  anim(el['perna-dir'],[{transform:'rotate(0)'},{transform:'rotate(-7deg)'},{transform:'rotate(0)'}],1500);}
 else if(name==='pensar'){anim(el.cabeca,[{transform:'rotate(0)'},{transform:'rotate(8deg) translateY(3px)',offset:.3},{transform:'rotate(8deg) translateY(3px)',offset:.75},{transform:'rotate(0)'}],3200);
  anim(el['braco-esq'],[{transform:'rotate(0)'},{transform:'rotate(-16deg)'},{transform:'rotate(-16deg)'},{transform:'rotate(0)'}],3200,100);}
 else if(name==='dormir'){anim(el.cabeca,[{transform:'rotate(0)'},{transform:'rotate(11deg) translateY(6px)'}],1800);
  anim(el.tronco,[{transform:'scaleY(1)'},{transform:'scaleY(1.012)'}],2600);return;}
 later(function(){if(t===token)idle();},name==='pensar'?3300:1900);}
window.DomRig={react:react,idle:idle};
var orig=window.DomAnim&&DomAnim.react;
if(orig){DomAnim.react=function(n){orig(n);react(n);};}
idle();
}
})();
