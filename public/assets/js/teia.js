const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const box=document.querySelector('#teia-box'),world=document.querySelector('#teia-world'),svg=document.querySelector('#teia-svg');
let nodes=[],edges=[],scale=.62,panX=10,panY=10,sel=null;
const EDGES=[['inicio','boasvindas'],['boasvindas','menu'],['menu','agendar'],['agendar','combo'],['combo','barbeiro'],['agendar','barbeiro'],['barbeiro','dia'],['dia','horario'],['horario','lotado'],['lotado','fila'],['horario','confirmar'],['confirmar','confirmado'],['menu','loja'],['loja','pedido'],['menu','clube'],['menu','indicacao'],['menu','avaliacao'],['avaliacao','gerente'],['menu','humano'],['promo','menu'],['confirmado','loja']];
async function load(){const r=await fetch('/api/teia');const d=await r.json();nodes=d.nodes;render();
 const v=document.querySelector('#versions');v.innerHTML=d.versions.map(x=>`<option value="${+x.id}">${esc(x.label)} · ${esc(String(x.created_at).slice(0,16).replace('T',' '))}</option>`).join('')||'<option value="">sem versões</option>';}
function apply(){world.style.transform=`translate(${panX}px,${panY}px) scale(${scale})`;drawEdges();drawMini();}
function render(){world.querySelectorAll('.node').forEach(e=>e.remove());
 const max=Math.max(...nodes.map(n=>+n.passes),1);
 nodes.forEach(n=>{const el=document.createElement('div');el.className='node';el.dataset.slug=n.slug;
  el.style.left=n.x+'px';el.style.top=n.y+'px';el.style.boxShadow=`0 0 ${Math.round(22*(n.passes/max))}px rgba(212,167,44,${.15+.5*(n.passes/max)})`;
  const clicks=JSON.parse(n.clicks||'{}');const top=Object.entries(clicks).sort((a,b)=>b[1]-a[1])[0];
  el.innerHTML=`<span class="tp">${esc(n.type)}</span><h4>${esc(n.title)}</h4><small>${+n.passes} passagens${top?' · top: '+esc(top[0])+' ('+(+top[1])+')':''}</small>`;
  el.addEventListener('pointerdown',e=>startDrag(e,n,el));el.addEventListener('click',()=>select(n));
  world.appendChild(el);});
 apply();}
function center(slug){const n=nodes.find(x=>x.slug===slug);return n?[n.x+95,n.y+42]:[0,0];}
function drawEdges(){svg.setAttribute('viewBox',`0 0 ${box.clientWidth} ${box.clientHeight}`);svg.innerHTML='';
 EDGES.forEach(([a,b])=>{const [x1,y1]=center(a),[x2,y2]=center(b);const p=document.createElementNS('http://www.w3.org/2000/svg','path');
  p.setAttribute('d',`M ${x1*scale+panX} ${y1*scale+panY} C ${x1*scale+panX+70} ${y1*scale+panY}, ${x2*scale+panX-70} ${y2*scale+panY}, ${x2*scale+panX} ${y2*scale+panY}`);
  p.setAttribute('class','edge');p.dataset.from=a;p.dataset.to=b;svg.appendChild(p);});}
function drawMini(){const c=document.querySelector('#minimap');if(!c)return;const g=c.getContext('2d');g.clearRect(0,0,170,110);
 g.strokeStyle='#8a6d2f';EDGES.forEach(([a,b])=>{const [x1,y1]=center(a),[x2,y2]=center(b);g.beginPath();g.moveTo(x1/10,y1/8);g.lineTo(x2/10,y2/8);g.stroke();});
 nodes.forEach(n=>{g.fillStyle=n.slug===sel?'#f3c94f':'#d4a72c';g.fillRect(n.x/10,n.y/8,7,5);});}
function startDrag(e,n,el){e.preventDefault();const sx=e.clientX,sy=e.clientY,ox=n.x,oy=n.y;let moved=false;
 const mv=ev=>{moved=true;n.x=ox+(ev.clientX-sx)/scale;n.y=oy+(ev.clientY-sy)/scale;el.style.left=n.x+'px';el.style.top=n.y+'px';drawEdges();drawMini();};
 const up=()=>{removeEventListener('pointermove',mv);removeEventListener('pointerup',up);if(moved)savePos(n);};
 addEventListener('pointermove',mv);addEventListener('pointerup',up);}
async function savePos(n){await fetch('/api/teia/pos',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({slug:n.slug,x:n.x,y:n.y})});}
function select(n){sel=n.slug;document.querySelectorAll('.node').forEach(e=>e.classList.toggle('sel',e.dataset.slug===sel));
 document.querySelector('#ed-title').textContent=n.title+' ('+n.type+')';
 document.querySelector('#ed-msg').value=n.message||'';
 document.querySelector('#ed-stats').textContent=n.passes+' passagens · cliques: '+(n.clicks||'{}');
 drawMini();}
document.querySelector('#ed-save').addEventListener('click',async()=>{if(!sel)return alert('Clica num bloco primeiro.');
 const msg=document.querySelector('#ed-msg').value;
 const r=await fetch('/api/teia/save',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({slug:sel,message:msg})});
 const d=await r.json();alert(d.ok?'Salvo! O Dom já responde do jeito novo. Testa na conversa ao lado. 👑':'Erro ao salvar');load();});
document.querySelector('#restore').addEventListener('click',async()=>{const id=document.querySelector('#versions').value;if(!id)return;
 await fetch('/api/teia/restore',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({id})});alert('Versão restaurada.');load();});
document.querySelector('#zoom-in').onclick=()=>{scale=Math.min(1.4,scale*1.15);apply();};
document.querySelector('#zoom-out').onclick=()=>{scale=Math.max(.3,scale/1.15);apply();};
document.querySelector('#search').addEventListener('input',e=>{const q=e.target.value.toLowerCase();
 document.querySelectorAll('.node').forEach(el=>{el.style.opacity=!q||el.textContent.toLowerCase().includes(q)?1:.25;});});
let panning=null;box.addEventListener('pointerdown',e=>{if(e.target===box||e.target===svg)panning=[e.clientX-panX,e.clientY-panY];});
addEventListener('pointermove',e=>{if(panning){panX=e.clientX-panning[0];panY=e.clientY-panning[1];apply();}});
addEventListener('pointerup',()=>panning=null);
box.addEventListener('wheel',e=>{e.preventDefault();scale=Math.max(.3,Math.min(1.4,scale*(e.deltaY<0?1.08:.92)));apply();},{passive:false});
window.__teiaLight=function(visited){document.querySelectorAll('.node.lit,.edge.lit').forEach(e=>e.classList.remove('lit'));
 visited.forEach((slug,i)=>{setTimeout(()=>{const el=document.querySelector(`.node[data-slug="${slug}"]`);if(el)el.classList.add('lit');
  document.querySelectorAll(`.edge[data-to="${slug}"]`).forEach(p=>p.classList.add('lit'));},i*450);});};
load().then(()=>{if(location.search.includes('demo'))setTimeout(()=>window.__teiaLight(['inicio','boasvindas','menu','agendar','barbeiro','dia','horario','confirmar','confirmado']),600);});
