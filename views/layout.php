<?php function head(string $t){ ?><!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=htmlspecialchars($t)?> — Barbearia Dominus</title><meta name="description" content="Barbearia Dominus: corte, barba, clube e loja. Agende conversando com o Dom.">
<link rel="icon" href="/favicon.ico" sizes="16x16 32x32 48x48"><link rel="icon" type="image/png" sizes="32x32" href="/assets/img/favicon-32.png"><link rel="apple-touch-icon" sizes="180x180" href="/assets/img/apple-touch-icon.png"><meta name="theme-color" content="#0a0a0a">
<link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=Oswald:wght@500;600;700&family=Archivo:wght@400;600;800&display=swap" rel="stylesheet">
<?php $u=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH); if($u==='/'||$u==='/fluxo'): ?><link rel="preload" as="image" type="image/webp" href="/assets/img/barbearia.webp" imagesrcset="/assets/img/barbearia-960.webp 960w, /assets/img/barbearia.webp 1600w" imagesizes="100vw" fetchpriority="high"><?php elseif($u==='/loja'): ?><link rel="preload" as="image" type="image/webp" href="/assets/img/loja.webp" imagesrcset="/assets/img/loja-960.webp 960w, /assets/img/loja.webp 1400w" imagesizes="100vw" fetchpriority="high"><?php endif; ?>
<link rel="stylesheet" href="/assets/css/site.css">
<meta name="csrf-token" content="<?=htmlspecialchars($GLOBALS['csrf']??'',ENT_QUOTES)?>">
<script>/* F2: token CSRF automático (demo aberta, sem senha) em toda chamada /api/ */
(function(){var t=document.querySelector('meta[name="csrf-token"]').content;var f=window.fetch;
window.fetch=function(u,o){o=o||{};if(String(u).indexOf('/api/')===0){o.headers=Object.assign({},o.headers,{'X-CSRF-Token':t});}return f(u,o);};})();</script>
</head><body><a class="skip-link" href="#conteudo">Pular pro conteúdo</a>
<header class="top"><a class="logo" href="/"><span class="pole" aria-hidden="true"></span>DOMINUS<small>BARBEARIA</small></a>
<button id="menu-toggle" aria-label="Abrir menu" aria-expanded="false" aria-controls="menu-principal">☰</button>
<nav id="menu-principal" aria-label="Principal">
<a href="/#servicos">Serviços</a><a href="/cortes">Cortes</a><a href="/loja">Loja</a><a href="/#clube">Clube</a><a href="/#fila">Fila ao vivo</a><a href="/avaliacoes">Avaliações</a><a href="/simulador">Simulador</a>
<button class="btn gold" data-open-flow>Falar com o Dom</button></nav></header>
<script>(function(){var b=document.querySelector('#menu-toggle'),n=document.querySelector('#menu-principal');
b.addEventListener('click',function(){var open=n.classList.toggle('open');b.setAttribute('aria-expanded',open?'true':'false');
b.setAttribute('aria-label',open?'Fechar menu':'Abrir menu');b.textContent=open?'✕':'☰';});
n.addEventListener('click',function(e){if(e.target.closest('a,button')){n.classList.remove('open');b.setAttribute('aria-expanded','false');b.textContent='☰';}});})();</script><main id="conteudo" tabindex="-1"><?php }
function foot($cfg){ ?></main><footer><p class="foot-giant" aria-hidden="true">DOMINUS</p><p>♛ Barbearia Dominus — Rua do Estilo, 100 · Seg a Sáb, 9h às 20h</p>
<p><a href="https://wa.me/<?=$cfg['whatsapp']?>?text=Ol%C3%A1!%20Quero%20agendar%20na%20Dominus" target="_blank" rel="noopener">WhatsApp demonstrativo</a> · Demonstração sem senha para avaliação</p>
<p class="foot-access"><img class="access-sign access-sign-foot" src="/assets/img/laco-neurodivergente.webp" width="640" height="992" loading="lazy" decoding="async" alt="Laço de quebra-cabeça colorido, símbolo de atendimento a crianças neurodivergentes"> <span>Atendemos crianças neurodivergentes — equipe treinada, atendimento no ritmo da criança e horário calmo.</span> <button class="foot-access-btn" data-open-flow data-choice="acessibilidade">Falar com o Dom sobre acessibilidade</button></p>
<p class="demo-links">Área de demonstração (professor): <a href="/painel">Painel do dono</a> · <a href="/teia">Teia do fluxo</a> · <a href="/tv">Modo TV</a></p></footer>
<div id="dom-widget" aria-live="polite">
 <button id="dom-fab" aria-label="Conversar com o Dom"><img id="dom-fab-img" width="192" height="216" decoding="async" src="/assets/img/dom-acenar.webp" alt="Dom, mascote da Dominus"><span>Fala com o Dom</span></button>
 <figure id="dom-big" hidden aria-hidden="true"><img id="dom-big-img" width="360" height="405" decoding="async" src="/assets/img/dom-acenar-livre.webp" alt=""></figure>
 <section id="chat" hidden aria-label="Conversa com o Dom">
  <div class="chat-head"><img id="chat-dom" width="192" height="216" decoding="async" src="/assets/img/dom-acenar.webp" alt=""><div><strong>Dom · Dominus</strong><small id="chat-status">online agora</small></div>
  <button id="chat-voice" type="button" aria-pressed="true" aria-label="Desligar a voz do Dom" title="Voz do Dom ligada — toca pra desligar">🔊</button><button id="chat-close" aria-label="Fechar conversa">✕</button></div>
  <div id="chat-msgs" role="log" aria-live="polite"></div>
  <div id="chat-opts"></div>
  <form id="chat-form"><input id="chat-input" autocomplete="off" placeholder="Digita aqui… ex.: quero cortar sábado de manhã" aria-label="Tua mensagem"><button class="btn gold" aria-label="Enviar">➤</button></form>
 </section>
</div>
<script><?=file_get_contents(__DIR__.'/../public/assets/js/dom-animation.js')?></script>
<script><?=file_get_contents(__DIR__.'/../public/assets/js/chat.js')?></script></body></html><?php } ?>
