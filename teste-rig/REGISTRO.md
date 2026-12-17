# Registro de teste — rig Dom (rastro/contorno duplicado)
Data: 17/12/2026. Produção intocada (`dom-animation.js`/`site.css` sem alteração).

## Arquivos
- `index.html` — versão do repositório, referencia `../public/assets/img/partes/*.png` (sem duplicar binários).
- `teste-rig-dom.html` — versão autossuficiente anexável (PNGs embutidos em base64), abrir direto no navegador.

## O que testar
Três rigs lado a lado, mesmos 15 PNGs/hierarquia/pivôs/movimentos sincronizados:
1. Original (respiração nas imagens + elipse de sombra + isolation, igual produção)
2. Sem respiração (só wrappers mexem)
3. Composição simplificada (sem filter/sombra/isolation/will-change; respiração ligada)

Controles: cabeça, mãos, braços (aceno), pernas, movimento completo (aceno+pulo),
respiração liga/desliga, fundo dourado/escuro/claro. Repetir cada movimento
olhando mão e cabeça, nos três fundos.

## Como ler o resultado
- Fantasma só no 1 e no 3 → respiração nas imagens internas.
- Fantasma só no 1 e no 2 → sombra/isolation/composição de camadas.
- Fantasma nos três → peças/pivôs ou GPU do aparelho.
- Fantasma em nenhum → rastro vinha do contexto da página do site (chat/fundo), não do rig.

## Resultados observados
A preencher após teste no Chrome do Eidison (fantasma de GPU só se confirma no aparelho dele).
