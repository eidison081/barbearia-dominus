<?php function head(string $t){ ?><!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=htmlspecialchars($t)?> — Barbearia Dominus</title><meta name="description" content="Barbearia Dominus: corte, barba, clube e loja. Agende conversando com o Dom.">
<link rel="icon" href="/favicon.ico" sizes="16x16 32x32 48x48"><link rel="icon" type="image/png" sizes="32x32" href="/assets/img/favicon-32.png"><link rel="apple-touch-icon" sizes="180x180" href="/assets/img/apple-touch-icon.png"><meta name="theme-color" content="#0a0a0a">
<link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=Oswald:wght@500;600;700&family=Archivo:wght@400;600;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/site.css"></head><body>
<header class="top"><a class="logo" href="/"><span class="pole" aria-hidden="true"></span>DOMINUS<small>BARBEARIA</small></a><nav aria-label="Principal">
<a href="/#servicos">Serviços</a><a href="/cortes">Cortes</a><a href="/loja">Loja</a><a href="/#clube">Clube</a><a href="/#fila">Fila ao vivo</a><a href="/avaliacoes">Avaliações</a><a href="/simulador">Simulador</a><a href="/tv">TV</a><a href="/painel">Painel</a><a href="/teia">Teia do fluxo</a>
<button class="btn gold" data-open-flow>Falar com o Dom</button></nav></header><main><?php }
function foot($cfg){ ?></main><footer><p class="foot-giant" aria-hidden="true">DOMINUS</p><p>♛ Barbearia Dominus — Rua do Estilo, 100 · Seg a Sáb, 9h às 20h</p>
<p><a href="https://wa.me/<?=$cfg['whatsapp']?>?text=Ol%C3%A1!%20Quero%20agendar%20na%20Dominus" target="_blank" rel="noopener">WhatsApp demonstrativo</a> · Demonstração sem senha para avaliação</p></footer>
<div id="dom-widget" aria-live="polite">
 <button id="dom-fab" aria-label="Conversar com o Dom"><img id="dom-fab-img" src="/assets/img/dom-acenar.webp" alt="Dom, mascote da Dominus"><span>Fala com o Dom</span></button>
 <figure id="dom-big" hidden aria-hidden="true"><img id="dom-big-img" src="/assets/img/dom-acenar-livre.png" alt=""></figure>
 <section id="chat" hidden aria-label="Conversa com o Dom">
  <div class="chat-head"><img id="chat-dom" src="/assets/img/dom-acenar.webp" alt=""><div><strong>Dom · Dominus</strong><small id="chat-status">online agora</small></div>
  <button id="chat-close" aria-label="Fechar conversa">✕</button></div>
  <div id="chat-msgs" role="log" aria-live="polite"></div>
  <div id="chat-opts"></div>
  <form id="chat-form"><input id="chat-input" autocomplete="off" placeholder="Digita aqui… ex.: quero cortar sábado de manhã" aria-label="Sua mensagem"><button class="btn gold" aria-label="Enviar">➤</button></form>
 </section>
</div>
<script><?=file_get_contents(__DIR__.'/../public/assets/js/dom-animation.js')?></script>
<script><?=file_get_contents(__DIR__.'/../public/assets/js/chat.js')?></script></body></html><?php } ?>
