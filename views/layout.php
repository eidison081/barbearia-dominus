<?php function head(string $t,?string $desc=null){ $u=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)?:'/';
 $descs=['/'=>'Barbearia Dominus: corte, barba, clube e loja premium. Agende conversando com o Dom, com atendimento exclusivo a crianças neurodivergentes.',
 '/cortes'=>'Catálogo com 15 cortes da Barbearia Dominus: foto, preço, duração e agendamento do corte escolhido com o Dom.',
 '/loja'=>'Loja Dominus: produtos de barbearia com estoque real, carrinho e retirada na casa.',
 '/avaliacoes'=>'Avaliações de clientes da Barbearia Dominus, com foto do corte.',
 '/simulador'=>'Simulador de estilo da Barbearia Dominus: descubra o corte ideal antes de agendar.',
 '/painel'=>'Painel do dono da Barbearia Dominus (demonstração): agenda, pedidos, estoque, relatórios e alertas.',
 '/teia'=>'Teia de fluxo do Dom: editor visual dos blocos, gatilhos e conexões da conversa (demonstração).',
 '/tv'=>'Modo TV da Barbearia Dominus: fila ao vivo para a tela da casa (demonstração).'];
 if($desc===null) $desc=$descs[$u]??(str_starts_with($u,'/cortes/')
  ? $t.' na Barbearia Dominus: foto, preço, duração, manutenção e agendamento com o Dom.'
  : 'Barbearia Dominus: corte, barba, clube e loja. Agende conversando com o Dom.');
 $scheme=(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')?'https':'http';
 $host=$_SERVER['HTTP_HOST']??'barbearia-dominus.infinityfree.io';
 $canonical=$scheme.'://'.$host.$u; $admin=in_array($u,['/painel','/teia','/tv'],true);
 ?><!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=htmlspecialchars($t)?> — Barbearia Dominus</title><meta name="description" content="<?=htmlspecialchars($desc,ENT_QUOTES)?>">
<?php if($admin): ?><meta name="robots" content="noindex,nofollow"><?php endif; ?>
<link rel="canonical" href="<?=htmlspecialchars($canonical,ENT_QUOTES)?>">
<meta property="og:type" content="website"><meta property="og:site_name" content="Barbearia Dominus">
<meta property="og:title" content="<?=htmlspecialchars($t,ENT_QUOTES)?> — Barbearia Dominus">
<meta property="og:description" content="<?=htmlspecialchars($desc,ENT_QUOTES)?>">
<meta property="og:url" content="<?=htmlspecialchars($canonical,ENT_QUOTES)?>">
<meta property="og:image" content="<?=htmlspecialchars($scheme.'://'.$host.'/assets/img/equipe-dominus.webp',ENT_QUOTES)?>">
<meta name="twitter:card" content="summary_large_image">
<link rel="icon" href="/favicon.ico" sizes="16x16 32x32 48x48"><link rel="icon" type="image/png" sizes="32x32" href="/assets/img/favicon-32.png"><link rel="apple-touch-icon" sizes="180x180" href="/assets/img/apple-touch-icon.png"><meta name="theme-color" content="#0a0a0a">
<link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=Oswald:wght@500;600;700&family=Archivo:wght@400;600;800&display=swap" rel="stylesheet">
<?php $u=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH); if($u==='/'): ?><link rel="preload" as="image" type="image/webp" href="/assets/img/equipe-dominus.webp" imagesrcset="/assets/img/equipe-dominus-960.webp 1280w, /assets/img/equipe-dominus.webp 1920w" imagesizes="100vw" fetchpriority="high"><?php elseif($u==='/loja'): ?><link rel="preload" as="image" type="image/webp" href="/assets/img/loja.webp" imagesrcset="/assets/img/loja-960.webp 960w, /assets/img/loja.webp 1400w" imagesizes="100vw" fetchpriority="high"><?php endif; ?>
<link rel="stylesheet" href="/assets/css/site.css?v=pole-girando-auditoria-v6">
<meta name="csrf-token" content="<?=htmlspecialchars($GLOBALS['csrf']??'',ENT_QUOTES)?>">
<script>/* F2: token CSRF automático (demo aberta, sem senha) em toda chamada /api/ */
(function(){var t=document.querySelector('meta[name="csrf-token"]').content;var f=window.fetch;
window.fetch=function(u,o){o=o||{};if(String(u).indexOf('/api/')===0){o.headers=Object.assign({},o.headers,{'X-CSRF-Token':t});}return f(u,o);};})();</script>
</head><body><a class="skip-link" href="#conteudo">Pular para o conteúdo</a>
<header class="top"><a class="logo" href="/"><span class="pole" aria-hidden="true"></span>DOMINUS<small>BARBEARIA</small></a>
<button id="menu-toggle" aria-label="Abrir menu" aria-expanded="false" aria-controls="menu-principal">☰</button>
<nav id="menu-principal" aria-label="Principal">
<a href="/#servicos">Serviços</a><a href="/cortes">Cortes</a><a href="/loja">Loja</a><a href="/#clube">Clube</a><a href="/#fila">Fila ao vivo</a><a href="/avaliacoes">Avaliações</a><a href="/simulador">Simulador</a><a class="nav-demo" href="/teia">Teia de fluxo</a><a class="nav-demo" href="/painel">Painel</a>
<button class="btn gold" data-open-flow>Conversar com o Dom</button></nav></header>
<script>(function(){var b=document.querySelector('#menu-toggle'),n=document.querySelector('#menu-principal');
b.addEventListener('click',function(){var open=n.classList.toggle('open');b.setAttribute('aria-expanded',open?'true':'false');
b.setAttribute('aria-label',open?'Fechar menu':'Abrir menu');b.textContent=open?'✕':'☰';});
n.addEventListener('click',function(e){if(e.target.closest('a,button')){n.classList.remove('open');b.setAttribute('aria-expanded','false');b.textContent='☰';}});})();</script><main id="conteudo" tabindex="-1"><?php }
function foot($cfg){ ?></main><footer><p class="foot-giant" aria-hidden="true">DOMINUS</p><p>♛ Barbearia Dominus — Rua do Estilo, 100 · Seg a Sáb, 9h às 20h</p>
<p><a href="https://wa.me/<?=$cfg['whatsapp']?>?text=Ol%C3%A1!%20Quero%20agendar%20na%20Dominus" target="_blank" rel="noopener">WhatsApp demonstrativo</a> · Demonstração sem senha para avaliação</p>
<p class="foot-access"><img class="access-sign access-sign-foot" src="/assets/img/laco-neurodivergente.webp" width="640" height="992" loading="lazy" decoding="async" alt="Laço de quebra-cabeça colorido, símbolo de atendimento a crianças neurodivergentes"> <span>Atendemos crianças neurodivergentes — equipe treinada, atendimento exclusivo, no ritmo da criança.</span> <button class="foot-access-btn" data-open-flow data-choice="acessibilidade">Conversar com o Dom sobre acessibilidade</button></p>
<p class="demo-links">Área de demonstração (professor): <a href="/painel">Painel do dono</a> · <a href="/teia">Teia do fluxo</a> · <a href="/tv">Modo TV</a></p></footer>
<div id="dom-widget">
 <button id="dom-fab" aria-label="Conversar com o Dom"><img id="dom-fab-img" width="192" height="216" decoding="async" src="/assets/img/dom-acenar.webp" alt="Dom, mascote da Dominus"><span>Conversar com o Dom</span></button>
 <figure id="dom-big" hidden aria-hidden="true"><img id="dom-big-img" width="360" height="405" decoding="async" src="/assets/img/dom-acenar-livre.webp" alt=""></figure>
 <section id="chat" hidden aria-label="Conversa com o Dom">
  <div class="chat-head"><img id="chat-dom" width="192" height="216" decoding="async" src="/assets/img/dom-acenar.webp" alt=""><div><strong>Dom · Dominus</strong><small id="chat-status">online agora</small></div>
  <button id="chat-close" aria-label="Fechar conversa">✕</button></div>
  <div id="chat-msgs" role="log" aria-live="polite"></div>
  <div id="chat-opts"></div>
  <form id="chat-form" aria-label="Enviar mensagem ao Dom"><input id="chat-input" autocomplete="off" maxlength="500" placeholder="Escreva aqui… ex.: quero cortar sábado de manhã" aria-label="Sua mensagem"><button type="submit" class="btn gold" aria-label="Enviar">➤</button></form>
 </section>
</div>
<script><?=file_get_contents(__DIR__.'/../public/assets/js/dom-animation.js')?></script>
<script><?=file_get_contents(__DIR__.'/../public/assets/js/chat.js')?></script></body></html><?php } ?>
<?php function fluxo_page($cfg){ ?><!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<title>Fluxo WhatsApp — Dom · Barbearia Dominus</title><meta name="description" content="Converse com o Dom, concierge da Barbearia Dominus: agendamento real, atendimento exclusivo e confirmação ao final.">
<?php $scheme=(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')?'https':'http'; $host=$_SERVER['HTTP_HOST']??'barbearia-dominus.infinityfree.io'; $canonical=$scheme.'://'.$host.'/fluxo-whatsapp'; ?>
<link rel="canonical" href="<?=htmlspecialchars($canonical,ENT_QUOTES)?>">
<meta property="og:type" content="website"><meta property="og:site_name" content="Barbearia Dominus">
<meta property="og:title" content="Fluxo WhatsApp — Dom · Barbearia Dominus">
<meta property="og:description" content="Converse com o Dom: agendamento real, atendimento exclusivo e confirmação ao final.">
<meta property="og:url" content="<?=htmlspecialchars($canonical,ENT_QUOTES)?>">
<meta property="og:image" content="<?=htmlspecialchars($scheme.'://'.$host.'/assets/img/equipe-dominus.webp',ENT_QUOTES)?>">
<meta name="twitter:card" content="summary_large_image">
<link rel="icon" href="/favicon.ico" sizes="16x16 32x32 48x48"><link rel="icon" type="image/png" sizes="32x32" href="/assets/img/favicon-32.png"><link rel="apple-touch-icon" sizes="180x180" href="/assets/img/apple-touch-icon.png"><meta name="theme-color" content="#0b141a">
<link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=Oswald:wght@500;600;700&family=Archivo:wght@400;600;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/site.css?v=pole-girando-auditoria-v6">
<meta name="csrf-token" content="<?=htmlspecialchars($GLOBALS['csrf']??'',ENT_QUOTES)?>">
<script>(function(){var t=document.querySelector('meta[name="csrf-token"]').content;var f=window.fetch;
window.fetch=function(u,o){o=o||{};if(String(u).indexOf('/api/')===0){o.headers=Object.assign({},o.headers,{'X-CSRF-Token':t});}return f(u,o);};})();</script>
</head><body class="fluxo-whatsapp-page">
<main class="fluxo-shell" id="conteudo">
 <section id="chat" class="fluxo-chat" aria-label="Fluxo de WhatsApp com o Dom, da Barbearia Dominus">
  <div class="chat-head fluxo-head"><span class="pole" aria-hidden="true"></span><img id="chat-dom" width="192" height="216" decoding="async" src="/assets/img/dom-acenar.webp" alt="Dom, concierge da Barbearia Dominus">
   <div class="fluxo-title"><strong>Dom · Barbearia Dominus</strong><small id="chat-status">online agora</small></div>
   <p class="fluxo-access"><img src="/assets/img/laco-neurodivergente.webp" width="640" height="992" decoding="async" alt="Laço de quebra-cabeça colorido, símbolo de atendimento a crianças neurodivergentes"><span>Atendimento<br>exclusivo</span></p>
  </div>
  <p class="fluxo-notice">♛ Atendimento conduzido pelo Dom, com agendamento real e confirmação ao final.<br>Atendimento exclusivo a crianças neurodivergentes, no ritmo da criança.</p>
  <div id="chat-msgs" role="log" aria-live="polite"></div>
  <div id="chat-opts"></div>
  <form id="chat-form" aria-label="Enviar mensagem ao Dom"><input id="chat-input" autocomplete="off" maxlength="500" placeholder="Escreva sua mensagem… ex.: desejo agendar sábado pela manhã" aria-label="Sua mensagem para o Dom"><button type="submit" class="btn gold" aria-label="Enviar mensagem">➤</button></form>
 </section>
</main>
<script><?=file_get_contents(__DIR__.'/../public/assets/js/dom-animation.js')?></script>
<script><?=file_get_contents(__DIR__.'/../public/assets/js/chat.js')?></script></body></html><?php }
