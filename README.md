# Barbearia Dominus — Página + Fluxo WhatsApp

Projeto PHP (MVC próprio, PDO/SQLite, pt-BR), demonstração aberta sem senha.

**Site publicado:** https://barbearia-dominus.infinityfree.io/
**Repositório:** https://github.com/eidison081/barbearia-dominus
Mascote **Dom** (estilo BuddyPoke) atende no fluxo com cara de WhatsApp, opções em
botões, texto livre, memória do cliente, agendamento real, loja, Clube Dominus,
indicação, avaliação e fila de espera. Painel do dono e **teia do fluxo** visual:
editar um bloco e salvar faz o Dom obedecer na hora; no teste ao vivo o caminho
acende em dourado.

## Rodar local
```bash
php -S localhost:8091 -t public public/index.php
# abra http://localhost:8091
php tests/run.php   # suíte completa (fluxo, cortes, módulos, F1/F2)
```
O banco SQLite é criado e populado automaticamente na primeira abertura.

## Rotas
- `/` página · `/fluxo` abre direto no Dom · `/loja` loja com carrinho
- `/cortes` catálogo de 15 cortes com foto, filtro/busca/ordenação e detalhe por corte
- **Teia de fluxo** e **Painel** ficam visíveis no menu principal (destaque
  dourado, mobile e desktop), sem senha — pro professor achar de primeira.
  O rodapé repete os links em “Área de demonstração (professor)” com o Modo TV
- `/painel` · `/teia` (editor visual; `/teia?demo=1` acende o caminho) · `/tv`

## Roteiro de demonstração pro professor (3 minutos)
1. (30s) Página: hero, serviços com preço, barbeiros, Clube e loja.
2. (30s) Catálogo de cortes: filtra por estilo, abre um corte e clica em
   **"Agendar este corte"** — o Dom já sabe o corte. Ou digita no fluxo
   **"quero um taper fade sábado"**, ou pede o quiz de 3 perguntas.
3. (45s) Clica no Dom, digita **"quero cortar sábado de manhã"** — ele entende,
   mostra horários livres reais, confirma e gera código. Dom comemora animado.
4. (30s) No menu do Dom: Loja (compra baixa estoque), Clube (créditos) e Indicação.
5. (45s) No menu principal, **Teia de fluxo**: arrasta um bloco, edita a mensagem de Boas-vindas,
   salva, testa com o Dom e vê o caminho acender em dourado. Mostra estatísticas.
6. (15s) No menu principal, **Painel**: cortes mais pedidos, agenda, faturamento por barbeiro, estoque com alerta, etiquetas,
   aniversariantes e alertas.

## Deploy InfinityFree
Suba o conteúdo de `barbearia-dominus-deploy.zip` em `htdocs/` (o `.htaccess` da
raiz aponta para `public/`). Garanta permissão de escrita em `database/`.
Troque o WhatsApp demonstrativo em `config.php`.

## Segurança (F2, 18/12/2026)
Demo aberta sem senha, mas com CSRF automático por sessão (token vai sozinho
nas chamadas da página), headers de segurança, escapes anti-XSS, preço sempre
do banco, checkout/agendamento em transação, fila pública sem telefone,
upload de foto validado por conteúdo e `.htaccess` bloqueando arquivos de
desenvolvimento/dados. JS continua inline porque a hospedagem gratuita
retorna 403 para `.js` externo.

## Auditoria 10 blocos (18/12/2026)
- Identidade por telefone: cliente existente só revela histórico, Clube,
  créditos e notificações após código de 6 dígitos (tabela
  `phone_verifications`, expira em 10 min, máx. 5 tentativas). Na demo o
  código aparece na conversa; em produção deve ir por WhatsApp/SMS.
- Créditos, Clube, aniversário e retorno só com telefone verificado e
  valores lidos do banco; estado enviado pelo navegador não é fonte.
- Cancelar/remarcar exige telefone verificado igual ao do agendamento;
  código com 10 caracteres aleatórios e limite de tentativas na sessão.
- `/api/avisos` exige sessão verificada; `/api/painel/mover` não retorna
  telefone; Painel/TV mascaram telefones.
- Seed/normalização rodam uma vez (`meta.seed_version`); edições da Teia
  persistem. Datas de relatório/previsão usam America/Recife; janela de
  agendamento única de 30 dias.
- JS continua inline: testado na hospedagem gratuita em 17/12/2026, que
  retorna 403 para `.js` externo direto; por isso a CSP mantém
  `'unsafe-inline'` em `script-src`. Favicons existem em
  `public/assets/` e `public/assets/img/`.

### Rotas públicas da demo (sem senha, de propósito)
Página, catálogo, loja, fila, avaliações, simulador e fluxo do Dom são
públicos para o professor avaliar. Painel, Teia e Modo TV também ficam
abertos nesta demonstração (Teia e Painel no menu principal), com dados simulados e
telefones mascarados — não usar assim em produção.

## Teia máxima (19/12/2026)
O Dom entende o máximo de intenções e sinônimos sem IA externa: contexto
sensorial (criança neurodivergente, barulho, toque, ambiente tranquilo) é
guardado e vira atendimento exclusivo em horário reservado, com notas no
agendamento e alerta para a equipe — mesmo quando a mensagem chega na etapa
do nome ou do WhatsApp. São **63+ blocos** na teia, incluindo tesoura sem
máquina, pausa/acolhimento, visita de adaptação, mobilidade, Libras,
higiene, tipos de cabelo e dezenas de dúvidas do dia a dia, tudo em tom
formal de luxo e editável na Teia.

## Teia grande (19/12/2026)
A teia do fluxo virou uma verdadeira teia de aranha: **40 blocos** ligados
(migração `seed_version=3`, idempotente — só adiciona, nunca sobrescreve
edição feita na Teia). Novos ramos, todos editáveis na Teia e obedecidos
pelo Dom na hora:
- **Saudação formal**: "oi" → "Olá, {nome}. É um prazer receber você na Dominus. Como posso ajudar você hoje?"
- **Tem horário?** → "Temos sim! Quer que eu te mande o catálogo?" (catálogo/quiz/agendar)
- **Bebidas da casa**: café, suco, água com e sem gás, energético, cappuccino
  e cerveja com e sem álcool — cardápio com preços (tabela `drinks`, 8 itens),
  pedido anotado pra visita com baixa de estoque; também na `/loja` e no painel.
- **Acessibilidade 🧩**: equipe com treinamento para atender crianças
  neurodivergentes, atendimento exclusivo, no ritmo da criança.
  Laço de quebra-cabeça colorido (`public/assets/img/laco-neurodivergente.webp`,
  fundo transparente) — no selo do hero, em tamanho grande na seção
  própria e no rodapé; botões abrem o Dom já no assunto (`data-choice`).
- **Lembrete da vaga**: cliente pede, Dom confirma ("pode deixar comigo"),
  escolhe antecedência (30 min/1h/2h), registro na tabela `reminders`
  ligado ao agendamento (ou preferência que liga sozinha no próximo booking).
  Disparo quando falta pouco: painel → "Disparar lembretes vencidos"
  (`POST /api/lembretes/disparar`) gera o aviso no sistema — na demonstração
  ele aparece quando o cliente volta pelo telefone; em produção, WhatsApp/SMS.
- Papo do dia a dia: pagamento/Pix, estacionamento, Wi-Fi, acompanhante,
  atraso, primeira vez, alergia, corte infantil e fila ao vivo.
Suíte: `php tests/run.php` — 160 testes.

## Evolução profissional (19/12/2026)
Painel e Teia continuam abertos sem senha para avaliação, por requisito da
demonstração. Correções e evoluções reais:
- Painel gerencia preço/duração de serviços, preço/estoque de produtos,
  status de pedidos com transições válidas (cancelar devolve estoque) e
  resolução de alertas.
- Teia cria blocos personalizados com palavras-gatilho, edita título,
  mensagem, gatilhos e opções/conexões (`node:slug`), exclui só blocos
  criados pelo usuário e versiona antes de criar/editar/excluir. O Dom
  executa o bloco novo no texto livre e pelas conexões.
- Dom entende variações sem acento e sinônimos como “marcar/reservar”.
- Loja altera/remove quantidades, respeita estoque, aceita WhatsApp opcional
  e checkout idempotente por chave (repetir não duplica pedido nem estoque).
- Segurança: rate limit por rota/IP, cookie Secure em HTTPS, sessão strict,
  índices SQLite, preço administrativo em centavos e remoção de metadados
  EXIF/XMP de fotos enviadas.
- UX/acessibilidade: skip-link, chat sem envio duplicado, Escape fecha e
  devolve foco, `aria-expanded`, feedback de salvamento e tabelas roláveis.
Suíte: `php tests/run.php` — 172 testes.

## WhatsApp: Dom no site × click-to-chat (19/12/2026)
- **Conversa do Dom dentro do site**: agendamento, cancelamento/remarcação,
  Clube, loja, bebidas e lembrete acontecem no fluxo do Dom e gravam no
  banco (PDO/SQLite). É essa conversa que o professor testa em `/fluxo`.
- **Transferência pro WhatsApp (click-to-chat)**: depois que o agendamento é
  criado e confirmado pelo backend — e só então — o Dom mostra o botão
  **ENVIAR RESUMO PELO WHATSAPP**. O link é
  `https://wa.me/NUMERO?text=MENSAGEM`, montado no servidor a partir do
  agendamento gravado (nome, serviço, corte, barbeiro, data, horário, valor
  final e código), abre em nova aba com a mensagem pronta e o cliente ainda
  precisa pressionar enviar no WhatsApp. Remarcação confirmada também gera
  o resumo atualizado. Erro/horário recusado não gera botão, e repetir a
  confirmação não duplica a reserva.
- **API oficial (WhatsApp Cloud API)**: não implementada. Nada é enviado
  automaticamente; não há webhook, token nem disparo pelo servidor.
- O número é **demonstrativo fictício** (`5581000000000`, ou seja
  81 000000000 — não existe, pra não cair no WhatsApp de ninguém) e fica
  centralizado em `config.php` (`'whatsapp'`) — trocar ali troca página,
  rodapé e resumo do Dom.

### Roteiro rápido pro avaliador (agendamento + WhatsApp)
1. Abre `/fluxo` (ou clica em **Conversar com o Dom**), informe seu nome e WhatsApp.
2. Digita **"quero um taper fade sábado de manhã"** (ou escolhe no catálogo/quiz).
3. Escolhe barbeiro e um horário livre real; confere o valor fechado.
4. Toca em **✅ Confirmar** — o Dom gera o código do agendamento.
5. Toca em **ENVIAR RESUMO PELO WHATSAPP**: o WhatsApp abre em nova aba com
   nome, serviço, corte, barbeiro, data, horário, valor e código já escritos.
   (Na demo o número é fictício; em produção, basta trocar em `config.php`.)
Suíte: `php tests/run.php` — 242 testes.

O Dom pergunta **"Como posso chamar você?"** e só aceita nome de verdade
(1–3 palavras): frase/pedido digitado nessa etapa ("me indique o melhor
corte") cai na intenção certa (quiz/agendamento) em vez de virar o nome
do cliente.

### Hardening do fluxo (telefone verificado)
O `state` da conversa vem do navegador, então toda ação que usa telefone —
lembrete (`lembrete`/`lembrete:N`), fila de espera, Clube, indicação,
cancelar/remarcar — exige `isVerified()`: sem verificação o Dom não revela
próximo agendamento nem código, não grava lembrete/fila e não altera
`clients` nem pontos (inclusive no `book()`: histórico e `club_points` só
mudam com telefone verificado). Painel, Teia e fila ao vivo seguem sem senha
(demo intencional). Blocos personalizados da Teia só disparam com
palavra-gatilho de 4+ caracteres casando palavra inteira, e depois das
intenções nativas. Preços citados pelo Dom vêm da tabela `services`.
Reenviar código de verificação dentro da validade não zera as tentativas e
há limite de 5 pedidos de código por telefone por hora.
