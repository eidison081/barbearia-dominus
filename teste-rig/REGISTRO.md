# Registro de teste — rig Dom (rastro/contorno duplicado)
Data: 17/12/2026. Produção intocada (`dom-animation.js`/`site.css` sem alteração).
Correção da auditoria das 15:58 — comparar maçãs com maçãs.

## Arquivos (todos nesta pasta, no repositório)
- `index.html` — página de comparação; referencia `../public/assets/img/partes/*.png` (sem duplicar binários).
- `teste-rig-dom.html` — mesma página autossuficiente (PNGs embutidos em base64), abrir direto no navegador, sem servidor.
- `gerar.py` — gerador: extrai os gestos da produção e regenera os dois HTML. Rodar após qualquer mudança em `dom-animation.js` para o teste continuar fiel.
- `previa.png` — prévia estática local (fora do GitHub).
- `REGISTRO.md` — este registro.

## Fidelidade dos movimentos (ponto 1 da auditoria)
Nada de movimento simplificado: `gerar.py` recorta de
`public/assets/js/dom-animation.js` as tabelas `PARTS`/`PARENT`/`ZORD` e as
funções `rigSnapshot`, `rigClear`, `J`, `bigAnim`, `rigBreathe`, `rigWake`,
`rigIdleMove` e `rigReact` — antecipação, atrasos por articulação, overshoot,
curvas e tempos exatamente como produção, parametrizadas por rig (factory).
Adaptacões apenas mecânicas, declaradas:
- `document.querySelector('#dom-big')` → elemento raiz de cada rig;
- `Math.random()` → `rnd()` (mulberry32) com **a mesma seed nos três rigs** a
  cada gesto: a variação de amplitude/ritmo (V/T) e a escolha do idle são
  idênticas nos três, senão a comparação não seria sincronizada;
- `J`/`bigAnim` registram e retornam a animação (para encadear por `finish`);
- sem `rigLater`/`rigTimers`: **nenhum `setTimeout` na página**;
- `reduced=false` no teste (produção respeita `prefers-reduced-motion`);
- tamanho padrão 155px, igual à produção (botão amplia para 230px).

Controles = gestos reais da produção: acenar, apontar, comemorar, joinha,
pensar, dormir, acordar (`rigWake` → acenar), idle vivo e completo
(acenar → joinha → comemorar). Respiração liga/desliga (rigs 1 e 3), fundo
dourado/escuro/claro, tamanho 155/230px.

## Uma variável por rig (ponto 2 da auditoria)
A produção atual já é `filter:none` e sem `will-change`; portanto os três
rigs são assim. O que muda é só:
1. **Produção exata** — respiração nas imagens + elipse de sombra `::after` + `isolation:isolate`.
2. **Só sem respiração** — idêntico ao 1, mas `rigBreathe` desligado.
3. **Só sem sombra/isolation** — idêntico ao 1 (respiração ligada), mas sem elipse `::after` e `isolation:auto`.

## Encadeamento sem timer (ponto 3 da auditoria)
Completo e acordar encadeiam pelo evento `finish` da animação mais longa do
gesto, com token: apertar outro botão incrementa o token e a cadeia velha
morre sem disparar passo atrasado.

## Validação feita (17/12/2026)
- `node --check` no JS da página: OK. `setTimeout`: 0 ocorrências.
- Simulação com DOM stub (Node): respiração infinita só nos rigs 1 e 3
  (6 = 3+0+3); acenar gera 24 animações de pose (8 juntas × 3) com frames,
  durações e atrasos **idênticos** nos três rigs; apontar/comemorar/joinha/
  pensar/dormir/idle/acordar rodam; interromper o completo com outro gesto
  impede os passos restantes; completo sem interrupção vai até comemorar.
- Hashes de `dom-animation.js` e `site.css` iguais antes/depois: produção intocada.

## Como ler o resultado
- Fantasma só no 1 e no 3 → respiração nas imagens internas.
- Fantasma só no 1 e no 2 → elipse de sombra/isolation.
- Fantasma nos três → peças/pivôs ou GPU do aparelho.
- Fantasma em nenhum → rastro vinha do contexto da página do site (chat/fundo), não do rig.

## Resultados observados
A preencher após teste no Chrome do Eidison (fantasma de GPU só se confirma no aparelho dele).
Repetir cada gesto olhando mão e cabeça, nos três fundos, em 155px e 230px.
