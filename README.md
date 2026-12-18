# Barbearia Dominus — Página + Fluxo WhatsApp

Projeto PHP (MVC próprio, PDO/SQLite, pt-BR), demonstração aberta sem senha.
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
- Painel do dono, Teia do fluxo e Modo TV ficam no rodapé em “Área de
  demonstração (professor)” — fora do menu do cliente, sem senha
- `/painel` · `/teia` (editor visual; `/teia?demo=1` acende o caminho) · `/tv`

## Roteiro de demonstração pro professor (3 minutos)
1. (30s) Página: hero, serviços com preço, barbeiros, Clube e loja.
2. (30s) Catálogo de cortes: filtra por estilo, abre um corte e clica em
   **"Agendar esse corte"** — o Dom já sabe o corte. Ou digita no fluxo
   **"quero um taper fade sábado"**, ou pede o quiz de 3 perguntas.
3. (45s) Clica no Dom, digita **"quero cortar sábado de manhã"** — ele entende,
   mostra horários livres reais, confirma e gera código. Dom comemora animado.
4. (30s) No menu do Dom: Loja (compra baixa estoque), Clube (créditos) e Indicação.
5. (45s) Teia do fluxo: arrasta um bloco, edita a mensagem de Boas-vindas,
   salva, testa com o Dom e vê o caminho acender em dourado. Mostra estatísticas.
6. (15s) Painel: cortes mais pedidos, agenda, faturamento por barbeiro, estoque com alerta, etiquetas,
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
