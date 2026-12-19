# Barbearia Dominus — Página + Fluxo WhatsApp + 2 sistemas em PHP

Projeto PHP (MVC próprio, PDO/SQLite, pt-BR), demonstração aberta sem senha
para avaliação. Identidade preta e dourada, linguagem editorial premium.

**Site publicado:** https://barbearia-dominus.infinityfree.io/
**Fluxo separado:** https://barbearia-dominus.infinityfree.io/fluxo-whatsapp
**Repositório:** https://github.com/eidison081/barbearia-dominus

O mascote **Dom** (rig articulado em PNGs, estilo BuddyPoke) atende numa
conversa com cara de WhatsApp: opções em botões, texto livre com intenções e
sinônimos, memória do cliente, agendamento real, loja, Clube Dominus,
indicação, avaliação, fila e fila de espera. Ele é um **atendente programado**
(regras, gatilhos, contexto e fluxo) — não é IA generativa, não usa a API
oficial do WhatsApp e não tem voz.

## Como rodar e testar

```bash
php -S localhost:8091 -t public public/index.php
# abra http://localhost:8091
php tests/run.php   # suíte completa em banco SQLite temporário isolado
```

O banco SQLite é criado e populado automaticamente na primeira abertura
(`database/dominus.sqlite`, migrações idempotentes por `meta.seed_version`;
edições feitas na Teia persistem e nunca são sobrescritas pelo seed).

## Rotas

| Rota | O que é |
|---|---|
| `/` | Página: hero com equipe, serviços, cortes, Clube, fila, acessibilidade, loja |
| `/fluxo-whatsapp` (alias `/fluxo`) | **Fluxo de WhatsApp separado**: só a conversa do Dom em tela cheia, sem menu/site |
| `/cortes`, `/cortes/<slug>` | Catálogo de 15 cortes (foto, preço, duração, manutenção, filtro/busca/ordenação, quiz, agendar este corte) |
| `/loja` | Loja com carrinho, estoque real e checkout idempotente |
| `/avaliacoes` | Avaliações com foto (upload validado por conteúdo, metadados removidos) |
| `/simulador` | Simulador de estilo |
| `/painel` | Painel do dono (demo sem senha): agenda arrastável, folgas, serviços, produtos/estoque, pedidos, alertas, fila, relatórios, comissão |
| `/teia` | **Teia do fluxo**: editor visual dos **83 blocos** do Dom (arrastar, zoom/pan, enquadrar tudo, minimapa, criar/editar/excluir, validação estrutural, versões e restauração) |
| `/tv` | Modo TV: fila ao vivo para a tela da casa |

Painel, Teia e Modo TV ficam visíveis no menu/rodapé, sem senha, para o
professor achar de primeira.

## O Dom e a Teia (83 blocos)

- Abertura: ao abrir ou receber um “oi”, o Dom se apresenta (“Olá, tudo
  bem? Eu me chamo Dom, assistente virtual da Barbearia Dominus”), pede o
  nome e, em seguida, o WhatsApp para memorizar o cliente na próxima
  visita — **os dois opcionais**, com botão “Prefiro não informar”. Ao
  concluir (informando ou pulando), responde “Anotado/Sem problema.
  Deseja ver nosso menu ou prefere perguntar alguma coisa?”. Se o cliente
  ignora o cadastro e pede horário ou faz uma pergunta, o Dom responde
  direto, sem voltar a pedir nome/WhatsApp. **Sem código de verificação**:
  fora da abertura, telefone só é exigido quando necessário confirmar a
  reserva (ou ação equivalente). Telefone digitado sozinho não expõe histórico, avisos, saldo
  nem próximo agendamento de cliente existente; cancelar/remarcar exige
  código do agendamento + telefone correspondente, com limite de tentativas.
- Tom formal de luxo (concierge). Atendimento exclusivo a crianças
  neurodivergentes: contexto sensorial guardado (barulho, toque, medo de
  espelho/capa/secador, colo do responsável, fone abafador, TDAH, síndrome
  de Down, baixa visão, comunicação por figuras, laudo não exigido etc.),
  notas sensoriais no agendamento e alerta para a equipe. Sem promessas
  falsas: sem garantia de concluir o corte, sem contenção, sem corte durante
  o sono, sem certificação inventada.
- Editar um bloco na Teia e salvar faz o Dom obedecer na hora; o teste ao
  vivo acende o caminho em dourado. Blocos personalizados têm
  palavras-gatilho (4+ letras, palavra inteira) e conexões `node:slug`.
- **Validação estrutural** (`Extras::validateTeia`): destino
  inexistente/desconhecido, ciclo próprio, bloco sem saída, mensagem vazia,
  gatilho curto/duplicado e bloco órfão aparecem no painel da `/teia`;
  salvar/criar recusa destino inválido, ciclo próprio e gatilho duplicado.
  Excluir bloco reescreve opções que apontavam para ele de volta ao menu,
  em transação.
- **Restauração integral de versão** (`Extras::restoreTeiaSnapshot`): o
  snapshot é validado inteiro antes de qualquer escrita (slug duplicado,
  bloco malformado, destino inexistente/desconhecido, ciclo próprio ou
  gatilho duplicado abortam sem alterar nada). Na transação, o estado atual
  vira nova versão (restaurar é reversível), blocos personalizados criados
  depois do snapshot são removidos, blocos excluídos voltam e todos os
  campos são reaplicados (tipo, título, mensagem, opções/conexões,
  gatilhos, posição X/Y, custom, passes, clicks, drops). Blocos permanentes
  da casa ausentes de um snapshot antigo são preservados (apagá-los
  quebraria intenções nativas). Qualquer erro faz rollback integral.
- Chat resiliente: “Tentar novamente” reenvia exatamente o que falhou,
  timeout de 20s, status “digitando…”, rolagem inteligente com botão
  “Novas mensagens”, limite de 500 caracteres, digitar mantém o Dom acordado.
- Animação articulada preservada (cabeça, tronco, braços, mãos, pernas),
  com respiração, gestos por intenção, `prefers-reduced-motion` respeitado
  inclusive se alterado com a página aberta, e pausa com a aba oculta.

## WhatsApp: conversa no site × click-to-chat

- A conversa do Dom acontece **dentro do site** e grava no banco
  (agendamento, cancelamento/remarcação, Clube, loja, bebidas, lembrete).
- Depois da confirmação gravada pelo backend — e só então — o Dom mostra
  **ENVIAR RESUMO PELO WHATSAPP**: link `wa.me` montado no servidor com
  nome, serviço, corte, barbeiro, data, horário, valor e código. O cliente
  ainda pressiona enviar no WhatsApp.
- **WhatsApp Cloud API não é implementada**: nada é enviado
  automaticamente, não há webhook nem token.
- O número é **demonstrativo fictício** (`5581000000000`, 81 000000000 —
  não existe), centralizado em `config.php` (`'whatsapp'`); trocar ali troca
  página, rodapé e resumo. Endereço e dados da casa também são fictícios.

## Segurança da demonstração (honesto)

Painel, Teia, Modo TV e APIs administrativas ficam abertos **de propósito**
para avaliação, com dados simulados e telefones mascarados. Isso **não é
segurança de produção**: quem tiver o link pode editar a demonstração.
Proteções que existem mesmo assim:

- `demo_open_access` em `config.php` é respeitado: com `false`, Painel,
  Teia, Modo TV e APIs administrativas (`/api/teia*`, `/api/painel/*`,
  avançar fila, disparar lembretes) respondem 403. Com `true` (avaliação),
  tudo segue aberto sem senha.
- CSRF automático por sessão (token vai sozinho nas chamadas da página;
  professor não digita senha nem código), validação de origem, sessão
  strict, cookie HttpOnly/SameSite e Secure em HTTPS, headers de segurança
  e CSP (com `'unsafe-inline'` porque a hospedagem gratuita retorna 403 para
  `.js` externo — por isso o JS é embutido).
- Rate limit por rota/IP (mais apertado em restaurar/excluir e no admin),
  JSON inválido vira 400, rota de API desconhecida vira 404 JSON, métodos
  HTTP conferidos antes de ler/escrever.
- Preço/estoque/benefício sempre lidos do banco; estado do chat saneado por
  whitelist; agendamento sem choque (duração, almoço, folgas, concorrência
  em transação com `busy_timeout`); checkout idempotente por chave;
  cancelar pedido devolve estoque; relatório não conta pedido cancelado;
  lembrete reivindicado atomicamente; upload de foto validado por conteúdo
  (JPG/PNG/WebP, máx. 2 MB) com EXIF/XMP removidos; `.htaccess` bloqueia
  arquivos de dados/desenvolvimento.
- Recuperação da demonstração: versões da Teia permitem reverter o fluxo;
  para zerar tudo, apague `database/dominus.sqlite` e abra o site (o seed
  recria os dados fictícios). Em produção real seria necessário login de
  verdade no painel — fora do escopo desta demonstração.

## SEO e acessibilidade

Título e descrição específicos por rota (inclusive detalhe de corte),
Open Graph, canonical, favicon e `noindex` nas áreas administrativas.
Skip-link, foco visível, navegação por teclado (blocos da Teia focáveis),
`aria-expanded` no menu, alvos de toque de 44px+, tabelas roláveis no
mobile, imagens com dimensões/lazy loading e preload só do hero/loja.

## Estrutura

```
config.php            WhatsApp demonstrativo, demo_open_access, timezone
public/index.php      rotas, APIs e páginas (PHP)
public/assets/        CSS, JS (embutido nas páginas) e imagens otimizadas
src/Models/Db.php     SQLite, migrações e seeds (83 blocos)
src/Services/Flow.php conversa do Dom (intenções, agendamento, Clube...)
src/Services/Extras.php fila, relatório, validação/restauração da Teia, rate limit
views/layout.php      cabeçalho/rodapé, widget do Dom e página do fluxo
tests/run.php         suíte automatizada (banco temporário isolado)
database/             SQLite criado na primeira abertura (não vai no ZIP)
storage/              uploads de avaliações (não vai no ZIP)
```

## Deploy InfinityFree

Pacote atual: **`barbearia-dominus-fluxo-v9.zip`** (raiz pronta para
`htdocs`, sem SQLite e sem `.env` — extrair por cima preserva o banco e a
configuração ao vivo). No gerenciador de arquivos da conta da Dominus,
entre em `htdocs`, use “upload e extrair zip”, marque
**“Carregar e extrair arquivo”** e inicie o upload. Garanta permissão de
escrita em `database/` e `storage/`. ZIPs antigos (`-fluxo-v3/v4/v5/v6/v7/v8`,
`-pole-v2` etc.) são histórico; o vigente é o v9.

## Roteiro rápido para o avaliador (3 minutos)

1. Página: hero com equipe, serviços, Clube, acessibilidade e loja.
2. `/cortes`: filtra, abre um corte, **Agendar este corte** — ou no fluxo
   digita “quero um taper fade sábado de manhã” sem informar nome.
3. `/fluxo-whatsapp`: pede horário, escolhe barbeiro/horário livre real,
   confirma com telefone e recebe código + botão de resumo no WhatsApp.
4. Menu → **Teia de fluxo**: 83 blocos enquadrados, painel de validação
   íntegro, edita uma mensagem, salva e testa com o Dom; restaura a versão
   anterior e confere que voltou.
5. Menu → **Painel**: agenda, pedidos, estoque, relatórios e alertas com
   dados reais do banco demonstrativo.
