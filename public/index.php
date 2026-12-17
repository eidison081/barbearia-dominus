<?php
if(PHP_SAPI==='cli-server'){ $f=__DIR__.parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH); if(is_file($f)&&basename($f)!=='index.php') return false; }
spl_autoload_register(fn($c)=>file_exists($f=dirname(__DIR__).'/src/'.str_replace(['Dominus\\','\\'],['','/'],$c).'.php')?require $f:null);
use Dominus\Models\Db; use Dominus\Services\Flow;
$cfg=require dirname(__DIR__).'/config.php'; date_default_timezone_set($cfg['timezone']);
require dirname(__DIR__).'/views/layout.php';
$p=Db::pdo(); $uri=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)??'/';
$json=function($d){header('Content-Type: application/json; charset=utf-8');echo json_encode($d,JSON_UNESCAPED_UNICODE);};
$body=json_decode(file_get_contents('php://input'),true)?:[];
$money=fn($v)=>'R$ '.number_format((float)$v,2,',','.');
if($uri==='/api/flow'){ $f=new Flow(); $json($f->handle($body['state']??[],trim($body['input']??''),$body['choice']??'')); exit; }
if($uri==='/api/teia'){ $json(['nodes'=>$p->query('SELECT * FROM flow_nodes')->fetchAll(),
 'versions'=>$p->query('SELECT id,label,created_at FROM flow_versions ORDER BY id DESC LIMIT 20')->fetchAll()]); exit; }
if($uri==='/api/teia/save'){ $nodes=$p->query('SELECT * FROM flow_nodes')->fetchAll();
 $p->prepare('INSERT INTO flow_versions(label,snapshot,created_at) VALUES(?,?,?)')->execute(['Antes de editar '.$body['slug'],json_encode($nodes,JSON_UNESCAPED_UNICODE),date('c')]);
 $p->prepare('UPDATE flow_nodes SET message=? WHERE slug=?')->execute([$body['message']??'',$body['slug']??'']); $json(['ok'=>true]); exit; }
if($uri==='/api/teia/pos'){ $p->prepare('UPDATE flow_nodes SET x=?,y=? WHERE slug=?')->execute([$body['x'],$body['y'],$body['slug']]); $json(['ok'=>true]); exit; }
if($uri==='/api/teia/restore'){ $s=$p->prepare('SELECT snapshot FROM flow_versions WHERE id=?');$s->execute([(int)$body['id']]);
 $snap=json_decode((string)$s->fetchColumn(),true)?:[];
 foreach($snap as $n)$p->prepare('UPDATE flow_nodes SET message=?,options=?,x=?,y=? WHERE slug=?')->execute([$n['message'],$n['options'],$n['x'],$n['y'],$n['slug']]);
 $json(['ok'=>true]); exit; }
if($uri==='/api/checkout'){ $items=$body['items']??[];$total=0;$lines=[];
 foreach($items as $it){$s=$p->prepare('SELECT * FROM products WHERE id=?');$s->execute([(int)$it['id']]);$pr=$s->fetch();
  if(!$pr||$pr['stock']<(int)$it['qty']){$json(['ok'=>false,'error'=>'Estoque insuficiente: '.($pr['name']??'')]);exit;}
  $total+=$pr['price']*$it['qty'];$lines[]=['id'=>$pr['id'],'name'=>$pr['name'],'qty'=>(int)$it['qty'],'price'=>$pr['price']];}
 foreach($lines as $l)$p->prepare('UPDATE products SET stock=stock-? WHERE id=?')->execute([$l['qty'],$l['id']]);
 $code='PED-'.random_int(1000,9999);
 $p->prepare('INSERT INTO orders(code,client_name,phone,items,total,created_at) VALUES(?,?,?,?,?,?)')
  ->execute([$code,$body['name']??'Cliente',$body['phone']??'',json_encode($lines,JSON_UNESCAPED_UNICODE),$total,date('c')]);
 $json(['ok'=>true,'code'=>$code,'total'=>$total]); exit; }

$services=$p->query('SELECT * FROM services')->fetchAll();$barbers=$p->query('SELECT * FROM barbers')->fetchAll();$products=$p->query('SELECT * FROM products')->fetchAll();
if($uri==='/'||$uri==='/fluxo'){ head('Início'); ?>
<section class="hero">
 <div class="hero-photo" aria-hidden="true"></div>
 <div class="hero-shade" aria-hidden="true"></div>
 <div class="seal" aria-hidden="true"><svg viewBox="0 0 200 200"><defs><path id="circ" d="M100,100 m-78,0 a78,78 0 1,1 156,0 a78,78 0 1,1 -156,0"/></defs>
 <text><textPath href="#circ">DOMINUS • BARBEARIA PREMIUM • DESDE O PRIMEIRO CORTE • </textPath></text></svg><span>♛</span></div>
 <button class="hero-dom" data-open-flow aria-label="Conversar com o Dom, mascote da Dominus">
  <img src="/assets/img/dom-acenar.webp" alt="Dom, mascote da Dominus acenando">
  <span class="dom-tag">Fala comigo 👆<small>agenda, loja e clube no papo</small></span></button>
 <div class="hero-in">
  <p class="kicker"><span></span>Barbearia premium · Seg a Sáb 9h–20h<span></span></p>
  <h1>DOMINUS</h1>
  <p class="hero-sub">Seu estilo, <strong>comandado por você</strong> — e atendido pelo Dom.</p>
  <div class="cta"><button class="btn gold big" data-open-flow>💈 Agendar com o Dom</button>
  <a class="btn ghost big" href="/loja">Loja Dominus</a>
  <a class="btn ghost big" href="https://wa.me/<?=$cfg['whatsapp']?>?text=Ol%C3%A1!%20Quero%20agendar%20na%20Dominus" target="_blank" rel="noopener">WhatsApp</a></div>
 </div>
 <div class="hero-stats"><div><b>4,9★</b><span>avaliação média</span></div><div><b>3</b><span>barbeiros mestres</span></div><div><b>1 min</b><span>pra agendar no papo</span></div><div><b>Clube</b><span>4 cortes / mês</span></div></div>
</section>
<div class="marquee" aria-hidden="true"><div class="marquee-track"><?php for($i=0;$i<2;$i++):?><span>CORTE ✂ BARBA RITUAL ♛ NAVALHA ✂ PIGMENTAÇÃO ♛ CLUBE DOMINUS ✂ LOJA PRÓPRIA ♛ </span><?php endfor;?></div></div>

<section class="band gold-band" id="servicos"><span class="ghost-num" aria-hidden="true">01</span>
 <div class="wrap"><p class="eyebrow dark">Quadro da casa</p><h2 class="display dark">Serviços <em>&amp; preços</em></h2>
 <div class="price-board"><?php foreach($services as $n=>$s):?>
  <article class="price-row"><span class="pr-num"><?=str_pad($n+1,2,'0',STR_PAD_LEFT)?></span>
   <div class="pr-main"><h3><?=htmlspecialchars($s['name'])?></h3><p><?=htmlspecialchars($s['descr'])?> · <?=$s['duration']?> min</p></div>
   <span class="pr-dots" aria-hidden="true"></span><span class="pr-price"><?=$money($s['price'])?></span>
   <button class="btn dark-btn" data-open-flow>Agendar</button></article><?php endforeach;?></div></div></section>

<section class="band cuts-band" id="cortes"><span class="ghost-num light" aria-hidden="true">✂</span>
 <div class="wrap"><p class="eyebrow">Catálogo da casa · 15 cortes</p><h2 class="display">Escolhe teu <em>corte</em></h2>
 <div class="cuts-strip"><?php $topCuts=$p->query('SELECT * FROM cuts ORDER BY popularity DESC LIMIT 4')->fetchAll(); foreach($topCuts as $n=>$c):?>
  <article class="cut-card tilt-<?=$n%2?'r':'l'?>"><a href="/cortes/<?=$c['slug']?>"><img src="/assets/img/cortes/<?=$c['img']?>" alt="Corte <?=$c['name']?>" loading="lazy"></a>
   <h3><?=$c['name']?></h3><p class="cut-meta"><?=$money($c['price'])?> · <?=$c['duration']?> min · manutenção <?=$c['maintenance']?></p>
   <button class="btn gold" data-open-flow data-cut="<?=$c['slug']?>">Agendar esse corte</button></article><?php endforeach;?></div>
 <p class="cuts-more"><a class="btn ghost big" href="/cortes">Ver os 15 cortes ✂️</a>
 <button class="btn ghost big" data-open-flow data-quiz="1">🤔 Não sei qual corte</button></p></div></section>

<section class="band barbers-band"><span class="ghost-num light" aria-hidden="true">02</span>
 <div class="wrap mosaic">
  <figure class="mosaic-main"><img src="/assets/img/barbeiro.webp" alt="Barbeiro da Dominus trabalhando"><figcaption>Na cadeira, sem pressa. No papo, sem espera.</figcaption></figure>
  <div class="mosaic-side"><p class="eyebrow">Quem comanda a navalha</p><h2 class="display">Barbeiros <em>mestres</em></h2>
  <?php foreach($barbers as $n=>$b):?><article class="barber-card tilt-<?=$n%2?'r':'l'?>"><span class="bc-num">0<?=$n+1?></span>
   <div><h3><?=htmlspecialchars($b['name'])?></h3><p><?=htmlspecialchars($b['specialty'])?></p></div><span class="bc-rate">⭐ <?=$b['rating']?></span></article><?php endforeach;?>
  <blockquote class="quote tilt-r">“O Dom agendou em 1 minuto e o corte ficou absurdo.”<cite>— Carlos M. ⭐⭐⭐⭐⭐</cite></blockquote>
  <blockquote class="quote tilt-l">“Clube Dominus vale cada centavo, nunca fico sem horário.”<cite>— Rafael T. ⭐⭐⭐⭐⭐</cite></blockquote>
  </div></div></section>

<section class="band club-band" id="clube"><span class="ghost-num light" aria-hidden="true">03</span>
 <div class="wrap club-grid">
  <div class="club-copy"><p class="eyebrow">Assinatura da casa</p><h2 class="display">Clube <em>Dominus</em></h2>
   <ul class="club-list"><li>4 cortes inclusos por mês</li><li>Barba com desconto</li><li>Prioridade total na agenda</li><li>Crédito indicando amigos</li></ul>
   <button class="btn gold big" data-open-flow>Quero o Clube 👑</button></div>
  <div class="club-card" aria-label="Cartão do Clube Dominus"><div class="cc-top"><span>♛ DOMINUS</span><span>CLUBE</span></div>
   <div class="cc-chip" aria-hidden="true"></div><p class="cc-num">DOM •••• 0001</p>
   <div class="cc-bottom"><span>MEMBRO PREMIUM</span><span>4 CORTES / MÊS</span></div></div>
 </div></section>

<section class="band shop-band"><span class="ghost-num light" aria-hidden="true">04</span>
 <div class="wrap"><p class="eyebrow">Vitrine da casa</p><h2 class="display">Loja <em>Dominus</em></h2>
  <div class="shelf"><?php foreach(array_slice($products,0,3) as $n=>$pr):?>
   <article class="shelf-card tilt-<?=$n%2?'r':'l'?>"><?php if($n===0):?><span class="shelf-flag">★ Produto do mês</span><?php endif;?>
    <span class="shelf-emoji" aria-hidden="true"><?=$pr['emoji']?></span><h3><?=htmlspecialchars($pr['name'])?></h3>
    <p><?=htmlspecialchars($pr['descr'])?></p><p class="price"><?=$money($pr['price'])?></p>
    <a class="btn gold" href="/loja">Comprar</a></article><?php endforeach;?></div>
  <p class="visit">📍 Rua do Estilo, 100 — Centro · Seg a Sáb, 9h às 20h · Estacionamento no local</p></div></section>
<?php foot($cfg); exit; }

if($uri==='/cortes'||str_starts_with($uri,'/cortes/')){
 $slug=trim(substr($uri,8),'/');
 if($slug!==''){ $q=$p->prepare('SELECT * FROM cuts WHERE slug=?');$q->execute([$slug]);$c=$q->fetch();
  if(!$c){ http_response_code(404); head('Corte não encontrado'); echo '<section class="blk"><h2>Corte não encontrado</h2><p><a href="/cortes">Ver catálogo</a></p></section>'; foot($cfg); exit; }
  head($c['name']); ?>
<section class="cut-detail"><div class="wrap cut-detail-grid">
 <figure class="cut-detail-photo tilt-l"><img src="/assets/img/cortes/<?=$c['img']?>" alt="Homem com corte <?=$c['name']?>"></figure>
 <div><p class="eyebrow">Catálogo Dominus</p><h2 class="display giant"><?=$c['name']?></h2>
 <p class="cut-desc"><?=$c['descr']?></p>
 <ul class="cut-facts"><li>💰 <?=$money($c['price'])?></li><li>⏱️ <?=$c['duration']?> minutos</li>
 <li>🪮 Manutenção <?=$c['maintenance']?></li><li>📏 Comprimento <?=$c['length']?></li>
 <li>🏷️ <?=str_replace(',',', ',$c['tags'])?></li></ul>
 <div class="cta"><button class="btn gold big" data-open-flow data-cut="<?=$c['slug']?>">✂️ Agendar esse corte</button>
 <a class="btn ghost big" href="/cortes">Voltar ao catálogo</a></div></div></div></section>
<?php foot($cfg); exit; }
 $cat=$_GET['cat']??'todos'; $q=trim($_GET['q']??''); $sort=$_GET['sort']??'pop';
 $cuts=$p->query('SELECT * FROM cuts')->fetchAll();
 $norm=fn($t)=>strtr(mb_strtolower($t),['á'=>'a','à'=>'a','â'=>'a','ã'=>'a','é'=>'e','ê'=>'e','í'=>'i','ó'=>'o','ô'=>'o','õ'=>'o','ú'=>'u','ç'=>'c']);
 if($cat!=='todos') $cuts=array_values(array_filter($cuts,fn($c)=>str_contains($c['tags'],$cat)||$c['length']===$cat));
 if($q!=='') $cuts=array_values(array_filter($cuts,fn($c)=>str_contains($norm($c['name'].' '.$c['descr']),$norm($q))));
 usort($cuts,match($sort){'preco-asc'=>fn($a,$b)=>$a['price']<=>$b['price'],'preco-desc'=>fn($a,$b)=>$b['price']<=>$a['price'],
  'tempo'=>fn($a,$b)=>$a['duration']<=>$b['duration'],'nome'=>fn($a,$b)=>strcmp($a['name'],$b['name']),
  default=>fn($a,$b)=>$b['popularity']<=>$a['popularity']});
 head('Catálogo de cortes'); ?>
<section class="shop-hero cuts-hero"><div class="wrap"><p class="eyebrow">15 cortes · foto real de cada um</p>
<h2 class="display giant">Catálogo de <em>cortes</em></h2>
<p>Escolhe o teu e agenda com o Dom já sabendo o corte. Indeciso? Ele faz um quiz de 3 perguntas e recomenda.</p>
<button class="btn gold big" data-open-flow data-quiz="1">🤔 Faz o quiz comigo, Dom</button></div></section>
<section class="blk"><form class="cuts-filter" method="get" action="/cortes" role="search">
 <label>Buscar <input type="search" name="q" value="<?=htmlspecialchars($q)?>" placeholder="ex.: fade, franja…"></label>
 <label>Estilo <select name="cat"><?php foreach(['todos'=>'Todos','classico'=>'Clássico','moderno'=>'Moderno','curto'=>'Curto','medio'=>'Médio','longo'=>'Longo'] as $v=>$l):?>
  <option value="<?=$v?>" <?=$cat===$v?'selected':''?>><?=$l?></option><?php endforeach;?></select></label>
 <label>Ordenar <select name="sort"><?php foreach(['pop'=>'Mais pedidos','preco-asc'=>'Menor preço','preco-desc'=>'Maior preço','tempo'=>'Mais rápido','nome'=>'Nome'] as $v=>$l):?>
  <option value="<?=$v?>" <?=$sort===$v?'selected':''?>><?=$l?></option><?php endforeach;?></select></label>
 <button class="btn gold" type="submit">Filtrar</button></form>
 <p role="status"><?=count($cuts)?> corte(s) encontrado(s)</p>
 <div class="cuts-grid"><?php foreach($cuts as $n=>$c):?>
  <article class="cut-card tilt-<?=$n%2?'r':'l'?>"><a href="/cortes/<?=$c['slug']?>"><img src="/assets/img/cortes/<?=$c['img']?>" alt="Corte <?=$c['name']?>" loading="lazy"></a>
   <span class="cut-tag"><?=explode(',',$c['tags'])[0]?></span><h3><?=$c['name']?></h3><p><?=$c['descr']?></p>
   <p class="cut-meta"><?=$money($c['price'])?> · <?=$c['duration']?> min · manutenção <?=$c['maintenance']?></p>
   <div class="cta"><button class="btn gold" data-open-flow data-cut="<?=$c['slug']?>">Agendar esse corte</button>
   <a class="btn ghost" href="/cortes/<?=$c['slug']?>">Detalhes</a></div></article><?php endforeach;?></div>
 <?php if(!$cuts):?><p>Nenhum corte com esse filtro. <a href="/cortes">Limpar</a></p><?php endif;?>
</section>
<?php foot($cfg); exit; }
if($uri==='/loja'){ head('Loja'); ?><section class="shop-hero"><div class="wrap"><p class="eyebrow">Vitrine escura · retirada na casa</p>
<h2 class="display giant">Loja <em>Dominus</em></h2><p>Os mesmos produtos que usamos na cadeira. Compra aqui ou pede pro Dom no fluxo.</p></div></section>
<section class="blk shop-page"><div class="split shop-split"><img class="shop-photo tilt-l" src="/assets/img/loja.webp" alt="Prateleira de produtos Dominus">
<div>
<div class="card"><h3>🛒 Carrinho</h3><div id="cart">Vazio por enquanto.</div>
<p><input id="buyer" placeholder="Seu nome" aria-label="Seu nome"></p>
<button class="btn gold" id="checkout">Fechar pedido</button><p id="cart-msg" role="status"></p></div></div></div>
<div class="shelf shelf-all"><?php foreach($products as $n=>$pr):?><article class="shelf-card tilt-<?=$n%2?'r':'l'?>"><h3><?=$pr['emoji']?> <?=htmlspecialchars($pr['name'])?></h3>
<p><?=htmlspecialchars($pr['descr'])?></p><p class="price"><?=$money($pr['price'])?></p>
<p><?=$pr['stock']>0?($pr['stock']<=3?'<span class="badge">🔥 últimas '.$pr['stock'].' unidades</span>':'Em estoque'):'<span class="badge">Esgotado</span>'?></p>
<?php if($pr['stock']>0):?><button class="btn" onclick="addCart(<?=$pr['id']?>,'<?=addslashes($pr['name'])?>',<?=$pr['price']?>)">Adicionar</button><?php endif;?>
</article><?php endforeach;?></div></section>
<script>let cart={};function addCart(id,name,price){cart[id]=cart[id]||{id,name,price,qty:0};cart[id].qty++;render();}
function render(){const items=Object.values(cart);document.querySelector('#cart').innerHTML=items.length?
 items.map(i=>`${i.qty}× ${i.name} — R$ ${(i.qty*i.price).toFixed(2).replace('.',',')}`).join('<br>')+
 `<hr><strong>Total: R$ ${items.reduce((a,i)=>a+i.qty*i.price,0).toFixed(2).replace('.',',')}</strong>`:'Vazio por enquanto.';}
document.querySelector('#checkout').onclick=async()=>{const items=Object.values(cart);if(!items.length)return;
 const r=await fetch('/api/checkout',{method:'POST',headers:{'Content-Type':'application/json'},
 body:JSON.stringify({items,name:document.querySelector('#buyer').value||'Cliente'})});const d=await r.json();
 document.querySelector('#cart-msg').textContent=d.ok?`✅ Pedido ${d.code} fechado! Total R$ ${d.total.toFixed(2).replace('.',',')}. Retira na Dominus.`:'⚠️ '+d.error;
 if(d.ok){cart={};render();}};</script>
<?php foot($cfg); exit; }
if($uri==='/painel'){ head('Painel do dono');
 $today=date('Y-m-d');$apps=$p->prepare("SELECT a.*,COALESCE('Corte '||ct.name,s.name) sn,b.name bn FROM appointments a JOIN services s ON s.id=a.service_id LEFT JOIN cuts ct ON ct.id=a.cut_id JOIN barbers b ON b.id=a.barber_id WHERE a.date>=? ORDER BY a.date,a.time");$apps->execute([$today]);$apps=$apps->fetchAll();
 $rev=(float)$p->query("SELECT COALESCE(SUM(price),0) FROM appointments WHERE status='confirmado'")->fetchColumn();
 $sales=(float)$p->query("SELECT COALESCE(SUM(total),0) FROM orders")->fetchColumn();
 $orders=$p->query('SELECT * FROM orders ORDER BY id DESC LIMIT 10')->fetchAll();
 $alerts=$p->query('SELECT * FROM alerts WHERE resolved=0 ORDER BY id DESC')->fetchAll();
 $clients=$p->query('SELECT * FROM clients ORDER BY id DESC LIMIT 12')->fetchAll();
 $byBarber=$p->query("SELECT b.name,COUNT(*) c,COALESCE(SUM(a.price),0) v FROM barbers b LEFT JOIN appointments a ON a.barber_id=b.id AND a.status='confirmado' GROUP BY b.id")->fetchAll();
 $max=max(1,...array_map(fn($r)=>(float)$r['v'],$byBarber)); ?>
<section class="blk"><h2>Painel <em>do dono</em> 👑</h2><p>Demonstração aberta, sem senha.</p>
<div class="grid"><div class="card"><h3>💈 Serviços</h3><p class="price"><?=$money($rev)?></p></div>
<div class="card"><h3>🛍️ Loja</h3><p class="price"><?=$money($sales)?></p></div>
<div class="card"><h3>📅 Agendamentos ativos</h3><p class="price"><?=count($apps)?></p></div>
<div class="card"><h3>🚨 Alertas</h3><p class="price"><?=count($alerts)?></p></div></div>
<?php foreach($alerts as $a):?><div class="alert">🚨 <?=htmlspecialchars($a['message'])?> <small><?=htmlspecialchars(substr($a['created_at'],0,16))?></small></div><?php endforeach;?>
<h3>Faturamento por barbeiro</h3><?php foreach($byBarber as $r):?><p><?=htmlspecialchars($r['name'])?> — <?=$r['c']?> cortes · <?=$money($r['v'])?></p>
<div style="background:#241a0e;border-radius:8px;height:18px"><div style="height:18px;border-radius:8px;background:linear-gradient(90deg,#d4a72c,#f3c94f);width:<?=round(100*$r['v']/$max)?>%"></div></div><?php endforeach;?>
<h3>✂️ Cortes mais pedidos</h3><?php $topCuts=$p->query("SELECT c.name,c.popularity+COUNT(a.id) total FROM cuts c LEFT JOIN appointments a ON a.cut_id=c.id AND a.status='confirmado' GROUP BY c.id ORDER BY total DESC LIMIT 5")->fetchAll();
 $maxCut=max(1,...array_map(fn($r)=>(int)$r['total'],$topCuts)); foreach($topCuts as $r):?>
<p><?=htmlspecialchars($r['name'])?> — <?=$r['total']?> pedidos</p>
<div style="background:#241a0e;border-radius:8px;height:18px"><div style="height:18px;border-radius:8px;background:linear-gradient(90deg,#d4a72c,#f3c94f);width:<?=round(100*$r['total']/$maxCut)?>%"></div></div><?php endforeach;?>
<h3>Agenda</h3><div style="overflow:auto"><table><tr><th>Código</th><th>Cliente</th><th>Serviço</th><th>Barbeiro</th><th>Quando</th><th>Valor</th></tr>
<?php foreach($apps as $a):?><tr><td><?=$a['code']?></td><td><?=htmlspecialchars($a['client_name'])?></td><td><?=$a['sn']?></td><td><?=$a['bn']?></td><td><?=date('d/m',strtotime($a['date']))?> <?=$a['time']?></td><td><?=$money($a['price'])?></td></tr><?php endforeach;?></table></div>
<h3>Estoque</h3><table><tr><th>Produto</th><th>Estoque</th><th>Preço</th></tr>
<?php foreach($products as $pr):?><tr><td><?=$pr['emoji']?> <?=htmlspecialchars($pr['name'])?></td><td><?=$pr['stock']<=3?'<span class="badge">⚠️ '.$pr['stock'].'</span>':$pr['stock']?></td><td><?=$money($pr['price'])?></td></tr><?php endforeach;?></table>
<h3>Pedidos da loja</h3><table><tr><th>Código</th><th>Cliente</th><th>Itens</th><th>Total</th><th>Status</th></tr>
<?php foreach($orders as $o):?><tr><td><?=$o['code']?></td><td><?=htmlspecialchars($o['client_name'])?></td>
<td><?=htmlspecialchars(implode(', ',array_map(fn($i)=>$i['qty'].'× '.$i['name'],json_decode($o['items'],true)?:[])))?></td><td><?=$money($o['total'])?></td><td><span class="badge"><?=$o['status']?></span></td></tr><?php endforeach;?></table>
<h3>Clientes, etiquetas, aniversário e retorno</h3><table><tr><th>Nome</th><th>Etiquetas</th><th>Clube</th><th>Créditos</th><th>Última visita</th><th>Ação</th></tr>
<?php foreach($clients as $c): $sumido=$c['last_visit']&&strtotime($c['last_visit'])<strtotime('-30 days'); $aniv=$c['birthday']===date('m-d');?>
<tr><td><?=htmlspecialchars($c['name'])?></td><td><?=htmlspecialchars($c['tags'])?><?=$aniv?' <span class="badge">🎂 hoje</span>':''?><?=$sumido?' <span class="badge">sumido</span>':''?></td>
<td><?=$c['club']?'👑 sim':'—'?></td><td><?=$c['credits']?></td><td><?=$c['last_visit']?date('d/m/Y',strtotime($c['last_visit'])):'—'?></td>
<td><a href="https://wa.me/55<?=preg_replace('/\D/','',$c['phone'])?>?text=<?=urlencode($aniv?'Feliz aniversário, '.$c['name'].'! 🎂 A Dominus tem um presente pra você.':'Fala, '.$c['name'].'! Sentimos sua falta na Dominus. Bora agendar? ✂️')?>" target="_blank" rel="noopener">Mensagem pronta</a></td></tr><?php endforeach;?></table>
</section><?php foot($cfg); exit; }
if($uri==='/teia'){ head('Teia do fluxo'); ?>
<section style="padding:1.2rem;max-width:1500px;margin:auto"><h2>Teia <em>do fluxo</em> 🕸️</h2>
<p>Arrasta os blocos, clica pra editar a mensagem do Dom e salva: o fluxo real obedece na hora. Testa na conversa do Dom e vê o caminho <strong>acender em dourado</strong>. Blocos mais usados brilham mais.</p>
<div class="teia-tools"><button class="btn" id="zoom-in">Zoom +</button><button class="btn" id="zoom-out">Zoom −</button>
<input id="search" placeholder="🔎 Buscar bloco" aria-label="Buscar bloco">
<select id="versions" aria-label="Versões"></select><button class="btn" id="restore">Restaurar versão</button>
<button class="btn gold" data-open-flow>▶ Testar com o Dom</button></div></section>
<div class="teia-wrap"><div id="teia-box"><svg id="teia-svg" aria-hidden="true"></svg><div id="teia-world"></div><canvas id="minimap" width="170" height="110"></canvas></div>
<aside class="panel"><h3 id="ed-title">Clica num bloco</h3><p id="ed-stats"></p>
<label>Mensagem do Dom<br><textarea id="ed-msg" placeholder="Usa variáveis: {nome} {servico} {barbeiro} {horario} {codigo}"></textarea></label>
<p>Variáveis: <code>{nome}</code> <code>{servico}</code> <code>{barbeiro}</code> <code>{horario}</code> <code>{codigo}</code> <code>{total}</code> <code>{creditos}</code></p>
<button class="btn gold" id="ed-save">Salvar e o Dom obedece</button>
<p>Gatilhos: botão na página, texto livre, promoção do dia, retorno de cliente sumido e aniversário.</p></aside></div>
<script>
const box=document.querySelector('#teia-box'),world=document.querySelector('#teia-world'),svg=document.querySelector('#teia-svg');
let nodes=[],edges=[],scale=.62,panX=10,panY=10,sel=null;
const EDGES=[['inicio','boasvindas'],['boasvindas','menu'],['menu','agendar'],['agendar','combo'],['combo','barbeiro'],['agendar','barbeiro'],['barbeiro','dia'],['dia','horario'],['horario','lotado'],['lotado','fila'],['horario','confirmar'],['confirmar','confirmado'],['menu','loja'],['loja','pedido'],['menu','clube'],['menu','indicacao'],['menu','avaliacao'],['avaliacao','gerente'],['menu','humano'],['promo','menu'],['confirmado','loja']];
async function load(){const r=await fetch('/api/teia');const d=await r.json();nodes=d.nodes;render();
 const v=document.querySelector('#versions');v.innerHTML=d.versions.map(x=>`<option value="${x.id}">${x.label} · ${x.created_at.slice(0,16).replace('T',' ')}</option>`).join('')||'<option value="">sem versões</option>';}
function apply(){world.style.transform=`translate(${panX}px,${panY}px) scale(${scale})`;drawEdges();drawMini();}
function render(){world.querySelectorAll('.node').forEach(e=>e.remove());
 const max=Math.max(...nodes.map(n=>+n.passes),1);
 nodes.forEach(n=>{const el=document.createElement('div');el.className='node';el.dataset.slug=n.slug;
  el.style.left=n.x+'px';el.style.top=n.y+'px';el.style.boxShadow=`0 0 ${Math.round(22*(n.passes/max))}px rgba(212,167,44,${.15+.5*(n.passes/max)})`;
  const clicks=JSON.parse(n.clicks||'{}');const top=Object.entries(clicks).sort((a,b)=>b[1]-a[1])[0];
  el.innerHTML=`<span class="tp">${n.type}</span><h4>${n.title}</h4><small>${n.passes} passagens${top?' · top: '+top[0]+' ('+top[1]+')':''}</small>`;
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

</script>
<?php foot($cfg); exit; }
http_response_code(404); head('Não encontrado'); echo '<section class="blk"><h2>Ops, página não encontrada</h2><p><a href="/">Voltar pra Dominus</a></p></section>'; foot($cfg);
