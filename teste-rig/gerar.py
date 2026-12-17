#!/usr/bin/env python3
"""Gera a pagina de teste do rig Dom extraindo os gestos EXATOS da producao.

Nao reescreve coreografia: recorta PARTS/PARENT/ZORD e as funcoes
rigSnapshot/rigClear/J/bigAnim/rigBreathe/rigWake/rigIdleMove/rigReact de
public/assets/js/dom-animation.js e as envolve numa factory por rig.
Adaptacoes mecanicas (declaradas no REGISTRO.md):
  - document.querySelector('#dom-big') -> root (elemento do rig de teste)
  - Math.random() -> rnd() com seed igual nos 3 rigs (mesma variacao V/T)
  - rigClear sem rigTimers/rigLater (nenhum setTimeout na pagina)
  - J/bigAnim registram a animacao (track) e a retornam, p/ encadear
    o movimento completo por evento finish + token, sem setTimeout
  - rigBreathe respeita opts.breath/breathOn (variavel isolada do rig 2)
Producao nao e alterada: este script so LE dom-animation.js.
"""
import base64, json, pathlib, re, sys

AQUI = pathlib.Path(__file__).resolve().parent
PROD = AQUI.parent / "barbearia-dominus" / "public" / "assets" / "js" / "dom-animation.js"
PARTES = AQUI.parent / "barbearia-dominus" / "public" / "assets" / "img" / "partes"
src = PROD.read_text(encoding="utf-8")

def extrair_funcao(nome):
    """Recorta 'function nome(...){...}' com o comentario /* */ imediatamente anterior."""
    i = src.index("function %s(" % nome)
    ini = i
    antes = src[:i].rstrip()
    if antes.endswith("*/"):
        ini = antes.rindex("/*")
    j = src.index("{", i)
    prof, k = 0, j
    while True:
        c = src[k]
        if c == "{":
            prof += 1
        elif c == "}":
            prof -= 1
            if prof == 0:
                return src[ini:k + 1]
        k += 1

def linhas_var(nome):
    i = src.index("var %s=" % nome)
    return src[i:src.index("\n", i)]

trechos = [linhas_var("PARTS"), linhas_var("PARENT"), linhas_var("ZORD")]
for fn in ["rigSnapshot", "rigClear", "J", "bigAnim", "rigBreathe",
           "rigWake", "rigIdleMove", "rigReact"]:
    trechos.append(extrair_funcao(fn))
codigo = "\n".join(trechos)

# --- adaptacoes mecanicas ---
codigo = codigo.replace("document.querySelector('#dom-big')", "root")
codigo = codigo.replace("Math.random()", "rnd()")
codigo = codigo.replace("rigTimers.forEach(clearTimeout);rigTimers=[];\n  ", "")
assert "setTimeout" not in codigo and "Math.random" not in codigo
# J/bigAnim: registrar + retornar a animacao (encadeamento por finish)
codigo = codigo.replace(
    "if(fill!=='forwards')a.onfinish=function(){try{a.cancel();}catch(e){}};\n}",
    "if(fill!=='forwards')a.onfinish=function(){try{a.cancel();}catch(e){}};\n"
    "  track(a,(delay||0)+dur);return a;\n}")
codigo = codigo.replace(
    "a.onfinish=function(){try{a.cancel();}catch(e){}};\n}\n/* Respiração",
    "a.onfinish=function(){try{a.cancel();}catch(e){}};\n"
    "  track(a,(delay||0)+dur);return a;\n}\n/* Respiração")
assert codigo.count("track(a,(delay||0)+dur);return a;") == 2
# rigBreathe: variavel isolada (rig 2 nunca respira; botao global liga/desliga 1 e 3)
codigo = codigo.replace(
    "function rigBreathe(){\n  if(reduced||!rigReady)return;",
    "function rigBreathe(){\n  if(reduced||!rigReady||!opts.breath||!breathOn)return;")
assert "opts.breath" in codigo

nomes = re.findall(r"\['([a-z-]+)','", linhas_var("PARTS"))
assert len(nomes) == 15, nomes

def mapa_src(autossuficiente):
    m = {}
    for n in nomes:
        if autossuficiente:
            b = base64.b64encode((PARTES / (n + ".png")).read_bytes()).decode()
            m[n] = "data:image/png;base64," + b
        else:
            m[n] = "../public/assets/img/partes/%s.png" % n
    return json.dumps(m)

MODELO = r"""<!DOCTYPE html><html lang="pt-BR"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Teste isolado do rig Dom — gestos exatos da produção</title>
<style>
*{box-sizing:border-box}body{margin:0;font-family:system-ui,sans-serif;background:#111;color:#eee;--w:155px}
header{padding:14px 18px}h1{font-size:19px;margin:0 0 4px}p{margin:0;color:#bbb;font-size:13px;line-height:1.5}
.controls{display:flex;flex-wrap:wrap;gap:8px;padding:0 18px 8px}
button{padding:9px 14px;border-radius:8px;border:1px solid #555;background:#222;color:#eee;cursor:pointer;font-size:14px}
button:hover{background:#333}button.on{background:#b8860b;color:#111;border-color:#b8860b}
#status{padding:0 18px 12px;color:#e8c766;font-size:13px;min-height:18px}
.grid{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;padding:0 10px 16px}
@media(max-width:800px){.grid{grid-template-columns:1fr}}
.card{border:2px solid #444;border-radius:12px;overflow:hidden}
.card h2{font-size:15px;margin:0;padding:10px 12px;background:#1c1c1c}
.card h2 small{display:block;font-weight:normal;color:#aaa;font-size:12px;margin-top:2px;line-height:1.45}
.stage{position:relative;height:430px;display:flex;align-items:flex-end;justify-content:center;overflow:hidden}
body[data-bg=dourado] .stage{background:linear-gradient(160deg,#f2c14e,#c8912a)}
body[data-bg=escuro] .stage{background:#141414}
body[data-bg=claro] .stage{background:#f4f1ea}
/* === CSS do rig copiado de site.css (#dom-big -> .rig), producao atual === */
.rig{position:relative;width:var(--w);margin:0 0 34px;cursor:pointer;transform-origin:50% 100%}
.rig img{width:var(--w);height:auto;object-fit:contain;filter:none;transform-origin:50% 100%}
.rig.dom-rig{filter:none;isolation:isolate;aspect-ratio:597/672}
.rig.dom-rig::after{content:'';position:absolute;left:12%;right:12%;bottom:-4%;height:7%;z-index:-1;background:radial-gradient(ellipse at center,rgba(0,0,0,.55),rgba(0,0,0,0) 70%);pointer-events:none}
.rig .dom-part{position:absolute;inset:0;width:100%;height:100%;object-fit:contain;pointer-events:none}
.rig .dom-part-wrap{position:absolute;inset:0;display:block;pointer-events:none}
/* === UNICA diferenca do rig 3: sem elipse de sombra e sem isolation.
   A producao ja e filter:none e sem will-change nos tres rigs. === */
.rig.sem-comp{isolation:auto}
.rig.sem-comp::after{content:none}
footer{padding:0 18px 20px;color:#bbb;font-size:13px;line-height:1.55}
</style></head>
<body data-bg="dourado">
<header><h1>Teste isolado do rig Dom — maçãs com maçãs</h1>
<p>Gestos extraídos <b>exatamente</b> de <code>dom-animation.js</code> (antecipação, atrasos, overshoot e variação V/T com a <b>mesma seed</b> nos três rigs). Uma variável por rig. Olhe mão e cabeça: em qual some o contorno duplicado?</p></header>
<div class="controls">
<button data-gesto="acenar">Acenar</button>
<button data-gesto="apontar">Apontar</button>
<button data-gesto="comemorar">Comemorar (dança)</button>
<button data-gesto="joinha">Joinha (pulo)</button>
<button data-gesto="pensar">Pensar</button>
<button data-gesto="dormir">Dormir</button>
<button data-gesto="acordar">Acordar</button>
<button data-gesto="idle">Idle vivo</button>
<button data-gesto="completo">Completo (acenar → joinha → comemorar)</button>
</div>
<div class="controls">
<button id="breath" class="on">Respiração rigs 1 e 3: ligada</button>
<button id="tamanho">Tamanho: 155px (produção)</button>
<button data-bg="dourado">Fundo dourado</button>
<button data-bg="escuro">Fundo escuro</button>
<button data-bg="claro">Fundo claro</button>
</div>
<div id="status">Pronto. Aperte um gesto e repita olhando mão e cabeça nos três.</div>
<div class="grid">
<section class="card"><h2>1 · Produção exata<small>CSS e gestos de produção: respiração nas imagens + elipse de sombra ::after + isolation:isolate (filter:none, sem will-change)</small></h2><div class="stage"><div class="rig dom-rig" id="rig1"></div></div></section>
<section class="card"><h2>2 · Só sem respiração<small>Idêntico ao rig 1 (sombra + isolation), mas rigBreathe desligado: imagens internas paradas, só os wrappers mexem</small></h2><div class="stage"><div class="rig dom-rig" id="rig2"></div></div></section>
<section class="card"><h2>3 · Só sem sombra/isolation<small>Idêntico ao rig 1 (respiração ligada), mas sem elipse ::after e isolation:auto. É a única diferença — produção já não usa filter nem will-change</small></h2><div class="stage"><div class="rig dom-rig sem-comp" id="rig3"></div></div></section>
</div>
<footer><b>Como ler:</b> fantasma só no 1 e no 3 → respiração nas imagens. Só no 1 e no 2 → elipse de sombra/isolation. Nos três → peças/pivôs ou GPU do aparelho. Em nenhum → rastro vinha do contexto da página do site (chat/fundo), não do rig.</footer>
<script>
'use strict';
var SRC=__SRC__;
/* Factory por rig: dentro dela roda o codigo extraido da producao.
   reduced=false de proposito (comparar movimento; producao respeita
   prefers-reduced-motion). rnd() = mulberry32 com seed igual nos 3 rigs. */
function makeRig(root,opts){
  var reduced=false,state={pose:'acenar'},breathOn=true,seed=1;
  var rigEl={},rigWrap={},rigReady=false,rigBreath=[],breathDur=0,rigFrom={},tracked=[];
  function rnd(){seed|=0;seed=seed+0x6D2B79F5|0;var t=Math.imul(seed^seed>>>15,1|seed);
    t=t+Math.imul(t^t>>>7,61|t)^t;return((t^t>>>14)>>>0)/4294967296;}
  function track(a,end){tracked.push({a:a,end:end});}
__CODIGO__
  /* monta igual ao initRig da producao, sincrono com os mesmos PNGs */
  PARTS.forEach(function(pt){var i=document.createElement('img');
    i.src=SRC[pt[0]];i.alt='';i.className='dom-part';
    i.style.transformOrigin=pt[1];i.style.zIndex=ZORD[pt[0]];
    var w=document.createElement('span');w.className='dom-part-wrap';
    w.style.transformOrigin=pt[1];w.style.zIndex=ZORD[pt[0]];
    w.appendChild(i);rigEl[pt[0]]=i;rigWrap[pt[0]]=w;});
  PARTS.forEach(function(pt){var pai=PARENT[pt[0]];
    if(pai&&rigWrap[pai])rigWrap[pai].appendChild(rigWrap[pt[0]]);
    else root.appendChild(rigWrap[pt[0]]);});
  rigReady=true;rigBreathe();
  return{
    resetSeed:function(s){seed=s;},
    react:function(name){state.pose=name;tracked=[];rigReact(name);},
    wake:function(){tracked=[];rigWake();},
    idle:function(){tracked=[];rigIdleMove();},
    setBreath:function(on){breathOn=on;
      if(!on){rigBreath.forEach(function(a){try{a.cancel();}catch(e){}});
        rigBreath=[];breathDur=0;}
      else rigBreathe();},
    /* animacao mais longa do gesto atual: encadeia por finish, sem timer */
    longest:function(){var m=null;
      tracked.forEach(function(t){if(!m||t.end>m.end)m=t;});
      return m?m.a:null;}
  };
}
var rigs=[makeRig(document.getElementById('rig1'),{breath:true}),
          makeRig(document.getElementById('rig2'),{breath:false}),
          makeRig(document.getElementById('rig3'),{breath:true})];
var token=0,seedCounter=0,statusEl=document.getElementById('status');
function novaSeed(){return (++seedCounter)*7919+13;}
function gesto(nome){
  var tk=++token,seed=novaSeed();
  rigs.forEach(function(r){r.resetSeed(seed);
    if(nome==='idle')r.idle();else r.react(nome);});
  statusEl.textContent='Gesto: '+nome+' (seed '+seed+', igual nos três rigs)';
  return tk;
}
/* Encadeia o proximo passo no finish da animacao mais longa.
   Botao novo incrementa o token: a cadeia velha morre sem disparar. */
function encadear(tk,passos,i){
  if(tk!==token||i>=passos.length)return;
  var seed=novaSeed();
  rigs.forEach(function(r){r.resetSeed(seed);
    if(passos[i]==='__wake')r.wake();else r.react(passos[i]);});
  statusEl.textContent='Sequência: '+passos[i].replace('__wake','acordar (espreguiçar)')+
    ' ('+(i+1)+'/'+passos.length+', seed '+seed+')';
  var a=rigs[0].longest();
  if(!a){encadear(tk,passos,i+1);return;}
  a.addEventListener('finish',function(){encadear(tk,passos,i+1);});
}
document.querySelectorAll('[data-gesto]').forEach(function(b){
  b.onclick=function(){
    if(b.dataset.gesto==='completo')encadear(++token,['acenar','joinha','comemorar'],0);
    else if(b.dataset.gesto==='acordar')encadear(++token,['__wake','acenar'],0);
    else gesto(b.dataset.gesto);
  };});
document.querySelectorAll('[data-bg]').forEach(function(b){
  b.onclick=function(){document.body.dataset.bg=b.dataset.bg;};});
var breathOn=true,bb=document.getElementById('breath');
bb.onclick=function(){breathOn=!breathOn;
  bb.textContent='Respiração rigs 1 e 3: '+(breathOn?'ligada':'desligada');
  bb.classList.toggle('on',breathOn);
  rigs.forEach(function(r){r.setBreath(breathOn);});};
var grande=false,tb=document.getElementById('tamanho');
tb.onclick=function(){grande=!grande;
  document.body.style.setProperty('--w',grande?'230px':'155px');
  tb.textContent='Tamanho: '+(grande?'230px (ampliação)':'155px (produção)');};
</script></body></html>
"""

for nome_arq, auto in [("index.html", False), ("teste-rig-dom.html", True)]:
    html = MODELO.replace("__SRC__", mapa_src(auto)).replace("__CODIGO__", codigo)
    assert "setTimeout" not in html, nome_arq
    (AQUI / nome_arq).write_text(html, encoding="utf-8")
    print(nome_arq, len(html), "bytes")
print("gestos extraidos de", PROD)
