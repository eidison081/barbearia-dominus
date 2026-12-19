<?php
namespace Dominus\Models;
use PDO;
class Db {
 public static function pdo(): PDO {
  static $pdo=null; if($pdo) return $pdo;
  $path=getenv('DOMINUS_DB') ?: dirname(__DIR__,2).'/database/dominus.sqlite';
  @mkdir(dirname($path),0775,true);
  $pdo=new PDO('sqlite:'.$path,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
  $pdo->exec('PRAGMA journal_mode=WAL; PRAGMA foreign_keys=ON; PRAGMA busy_timeout=5000;');
  self::migrate($pdo); return $pdo;
 }
 public static function migrate(PDO $p): void {
  $p->exec("
  CREATE TABLE IF NOT EXISTS services(id INTEGER PRIMARY KEY,name TEXT,price REAL,duration INTEGER,descr TEXT);
  CREATE TABLE IF NOT EXISTS barbers(id INTEGER PRIMARY KEY,name TEXT,specialty TEXT,rating REAL);
  CREATE TABLE IF NOT EXISTS products(id INTEGER PRIMARY KEY,name TEXT,price REAL,stock INTEGER,descr TEXT,emoji TEXT);
  CREATE TABLE IF NOT EXISTS clients(id INTEGER PRIMARY KEY AUTOINCREMENT,name TEXT,phone TEXT UNIQUE,barber_id INTEGER,last_service TEXT,last_visit TEXT,birthday TEXT,credits INTEGER DEFAULT 0,club INTEGER DEFAULT 0,referral_code TEXT,tags TEXT DEFAULT '');
  CREATE TABLE IF NOT EXISTS appointments(id INTEGER PRIMARY KEY AUTOINCREMENT,code TEXT UNIQUE,client_name TEXT,phone TEXT,service_id INTEGER,barber_id INTEGER,date TEXT,time TEXT,status TEXT DEFAULT 'confirmado',price REAL,created_at TEXT);
  CREATE TABLE IF NOT EXISTS orders(id INTEGER PRIMARY KEY AUTOINCREMENT,code TEXT UNIQUE,client_name TEXT,phone TEXT,items TEXT,total REAL,status TEXT DEFAULT 'separando',created_at TEXT);
  CREATE TABLE IF NOT EXISTS waitlist(id INTEGER PRIMARY KEY AUTOINCREMENT,name TEXT,phone TEXT,service_id INTEGER,barber_id INTEGER,date TEXT,created_at TEXT);
  CREATE TABLE IF NOT EXISTS ratings(id INTEGER PRIMARY KEY AUTOINCREMENT,name TEXT,stars INTEGER,comment TEXT,created_at TEXT);
  CREATE TABLE IF NOT EXISTS alerts(id INTEGER PRIMARY KEY AUTOINCREMENT,type TEXT,message TEXT,created_at TEXT,resolved INTEGER DEFAULT 0);
  CREATE TABLE IF NOT EXISTS flow_nodes(slug TEXT PRIMARY KEY,type TEXT,title TEXT,message TEXT,options TEXT,x REAL,y REAL,passes INTEGER DEFAULT 0,clicks TEXT DEFAULT '{}',drops INTEGER DEFAULT 0);
  CREATE TABLE IF NOT EXISTS flow_versions(id INTEGER PRIMARY KEY AUTOINCREMENT,label TEXT,snapshot TEXT,created_at TEXT);
  CREATE TABLE IF NOT EXISTS referrals(id INTEGER PRIMARY KEY AUTOINCREMENT,code TEXT,from_name TEXT,to_name TEXT,created_at TEXT);
  CREATE TABLE IF NOT EXISTS cuts(id INTEGER PRIMARY KEY,slug TEXT UNIQUE,name TEXT,descr TEXT,price REAL,duration INTEGER,maintenance TEXT,length TEXT,tags TEXT,img TEXT,popularity INTEGER DEFAULT 0);
  CREATE TABLE IF NOT EXISTS queue_entries(id INTEGER PRIMARY KEY AUTOINCREMENT,name TEXT,phone TEXT,barber_id INTEGER,service TEXT,status TEXT DEFAULT 'aguardando',created_at TEXT);
  CREATE TABLE IF NOT EXISTS barber_blocks(id INTEGER PRIMARY KEY AUTOINCREMENT,barber_id INTEGER,date TEXT,time TEXT,reason TEXT,created_at TEXT);
  CREATE TABLE IF NOT EXISTS benefit_claims(id INTEGER PRIMARY KEY AUTOINCREMENT,phone TEXT,kind TEXT,ref TEXT,created_at TEXT,UNIQUE(phone,kind,ref));
  CREATE TABLE IF NOT EXISTS notifications(id INTEGER PRIMARY KEY AUTOINCREMENT,phone TEXT,name TEXT,type TEXT,message TEXT,created_at TEXT,seen INTEGER DEFAULT 0);
  CREATE TABLE IF NOT EXISTS meta(key TEXT PRIMARY KEY,value TEXT);
  CREATE TABLE IF NOT EXISTS phone_verifications(phone TEXT PRIMARY KEY,code_hash TEXT,expires_at TEXT,attempts INTEGER DEFAULT 0,token_hash TEXT,token_expires_at TEXT);
  CREATE TABLE IF NOT EXISTS drinks(id INTEGER PRIMARY KEY,name TEXT,price REAL,stock INTEGER,descr TEXT,emoji TEXT,category TEXT);
  CREATE TABLE IF NOT EXISTS reminders(id INTEGER PRIMARY KEY AUTOINCREMENT,phone TEXT,name TEXT,appointment_id INTEGER,minutes_before INTEGER,status TEXT DEFAULT 'pendente',created_at TEXT,sent_at TEXT);
  CREATE TABLE IF NOT EXISTS rate_limits(bucket TEXT PRIMARY KEY,hits INTEGER DEFAULT 0,window_start INTEGER);
  ");
  foreach([['orders','checkout_key','TEXT'],['flow_nodes','keywords',"TEXT DEFAULT ''"],['flow_nodes','custom','INTEGER DEFAULT 0'],['clients','club_points','INTEGER DEFAULT 0'],['clients','last_cut_slug','TEXT'],
           ['clients','club_joined_at','TEXT'],['ratings','photo','TEXT'],['ratings','cut_name','TEXT'],
           ['appointments','duration','INTEGER'],['appointments','benefits','TEXT'],
           ['appointments','credit_used','INTEGER DEFAULT 0'],['appointments','referral_code','TEXT'],['appointments','notes',"TEXT DEFAULT ''"],
           ['referrals','status',"TEXT DEFAULT 'pendente'"],['referrals','from_phone','TEXT'],
           ['referrals','to_phone','TEXT'],['referrals','used_at','TEXT'],
           ['waitlist','status',"TEXT DEFAULT 'aguardando'"],['waitlist','notified_at','TEXT'],
           ['waitlist','notified_message','TEXT'],
           ['phone_verifications','code_requests','INTEGER DEFAULT 0'],
           ['phone_verifications','code_window_start','INTEGER DEFAULT 0']] as [$t,$c,$ty]){
   $cols=array_column($p->query("PRAGMA table_info($t)")->fetchAll(),'name');
   if(!in_array($c,$cols)) $p->exec("ALTER TABLE $t ADD COLUMN $c $ty"); }
  /* Seed/normalização uma única vez (meta.seed_version). Banco já existente
     sem meta é considerado semeado: não sobrescreve edições da Teia nem
     reseta pontos de clientes reais a cada requisição. */
  $p->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_orders_checkout_key ON orders(checkout_key) WHERE checkout_key IS NOT NULL;
   CREATE INDEX IF NOT EXISTS idx_appt_barber_date ON appointments(barber_id,date,status);
   CREATE INDEX IF NOT EXISTS idx_orders_created ON orders(created_at DESC);
   CREATE INDEX IF NOT EXISTS idx_notifications_phone_seen ON notifications(phone,seen);
   CREATE INDEX IF NOT EXISTS idx_queue_status ON queue_entries(status,id);
   CREATE INDEX IF NOT EXISTS idx_reminders_status ON reminders(status,appointment_id)");
  $seedVer=$p->query("SELECT value FROM meta WHERE key='seed_version'")->fetchColumn();
  $alreadySeeded=(int)$p->query('SELECT COUNT(*) FROM services')->fetchColumn()>0;
  if($seedVer===false&&$alreadySeeded){
   $p->prepare("INSERT OR REPLACE INTO meta(key,value) VALUES('seed_version','2')")->execute();
   $seedVer='2'; }
  if($seedVer===false){
  if((int)$p->query('SELECT COUNT(*) FROM services')->fetchColumn()===0){
   $s=$p->prepare('INSERT INTO services VALUES(?,?,?,?,?)');
   foreach([[1,'Corte Dominus',45,40,'Degradê ou social, acabamento na navalha e finalização premium.'],[2,'Barba Ritual',35,30,'Toalha quente, navalha, óleo e balm Dominus.'],[3,'Combo Corte + Barba',70,70,'O ritual completo. Economize R$ 10.'],[4,'Pigmentação',55,50,'Cobertura natural de falhas.'],[5,'Sobrancelha',20,15,'Desenho e alinhamento.'],[6,'Corte Infantil',35,35,'Paciência, cuidado e estilo para crianças.']] as $r)$s->execute($r);
   $b=$p->prepare('INSERT INTO barbers VALUES(?,?,?,?)');
   foreach([[1,'Rafael “Navalha”','Degradê e design personalizado',4.9],[2,'Thiago Santos','Barba ritual e social',4.8],[3,'Lucas Ferreira','Pigmentação e infantil',4.9]] as $r)$b->execute($r);
   $pr=$p->prepare('INSERT INTO products VALUES(?,?,?,?,?,?)');
   foreach([[1,'Óleo de Barba Dominus 30ml',49.9,18,'Hidrata, perfuma e alinha os fios.','🧴'],[2,'Pomada Matte Dominus',39.9,3,'Fixação forte, efeito seco.','🫙'],[3,'Shampoo Mentolado 250ml',34.9,22,'Limpeza profunda e refrescância.','🧼'],[4,'Navalha Profissional Dominus',89.9,7,'Aço inox, cabo em madeira nobre.','🪒'],[5,'Kit Ritual Completo',149.9,5,'Óleo, balm, shampoo e pente de madeira.','🎁'],[6,'Balm Pós-Barba',44.9,0,'Calma a pele após a navalha.','✨']] as $r)$pr->execute($r);
   $c=$p->prepare('INSERT INTO clients(name,phone,barber_id,last_service,last_visit,birthday,credits,club,referral_code,tags) VALUES(?,?,?,?,?,?,?,?,?,?)');
   $c->execute(['Carlos Demo','81999990001',1,'Combo Corte + Barba',date('Y-m-d',strtotime('-32 days')),date('m-d'),2,1,'DOM-CARLOS','clube,vip']);
   $c->execute(['João Aniversariante','81999990002',2,'Corte Dominus',date('Y-m-d',strtotime('-10 days')),date('m-d'),0,0,'DOM-JOAO','aniversario']);
   $c->execute(['Pedro Sumido','81999990003',3,'Barba Ritual',date('Y-m-d',strtotime('-45 days')),'01-10',0,0,'DOM-PEDRO','sumido']);
  }
  $cols=array_column($p->query('PRAGMA table_info(appointments)')->fetchAll(),'name');
  if(!in_array('cut_id',$cols)) $p->exec('ALTER TABLE appointments ADD COLUMN cut_id INTEGER');
  if((int)$p->query('SELECT COUNT(*) FROM cuts')->fetchColumn()===0){
   $ct=$p->prepare('INSERT INTO cuts VALUES(?,?,?,?,?,?,?,?,?,?,?)');
   foreach([
    [1,'degrade','Degradê (Fade)','Laterais em degradê marcado e topo curto texturizado. Um dos serviços mais procurados da casa.',50,45,'alta','curto','moderno,curto','degrade.webp',142],
    [2,'social','Social','Clássico repartido ao lado, alinhado para qualquer ocasião.',45,40,'media','medio','classico,medio','social.webp',98],
    [3,'americano','Americano','Topo médio penteado e laterais baixas, visual limpo e versátil.',45,40,'baixa','medio','classico,medio','americano.webp',76],
    [4,'militar','Militar','Bem curto e uniforme, postura firme e manutenção prática.',40,30,'baixa','curto','classico,curto','militar.webp',54],
    [5,'undercut','Undercut','Topo longo desconectado das laterais raspadas. Presença forte.',55,50,'alta','longo','moderno,longo','undercut.webp',88],
    [6,'pompadour','Pompadour','Topete volumoso para trás, elegância atemporal.',60,55,'alta','longo','classico,longo','pompadour.webp',67],
    [7,'mullet','Mullet','Curto na frente, longo atrás. Atitude pura.',55,50,'media','longo','moderno,longo','mullet.webp',61],
    [8,'buzz-cut','Buzz Cut','Raspado uniforme na máquina. Prático e marcante.',35,25,'baixa','curto','moderno,curto','buzz-cut.webp',73],
    [9,'moicano','Moicano','Faixa central levantada e laterais raspadas. Pra quem não passa despercebido.',55,50,'alta','medio','moderno,medio','moicano.webp',39],
    [10,'samurai','Samurai (Coque Alto)','Cabelo longo preso no coque alto, laterais baixas e alinhadas.',60,55,'media','longo','moderno,longo','samurai.webp',44],
    [11,'surfista','Surfista','Médio-longo ondulado e solto, visual leve e natural durante todo o ano.',50,45,'baixa','longo','moderno,longo','surfista.webp',58],
    [12,'taper-fade','Taper Fade','Degradê suave nas têmporas e na nuca, topo com ondas.',50,45,'media','medio','moderno,medio','taper-fade.webp',121],
    [13,'razor-part','Razor Part','Risco raspado lateral bem marcado e topo penteado para o lado.',55,50,'media','medio','moderno,medio','razor-part.webp',82],
    [14,'texturizado','Texturizado Moderno','Topo texturizado com movimento controlado com franja curta e degradê baixo.',50,45,'media','medio','moderno,medio','texturizado.webp',95],
    [15,'jaca','Jaca (Franja Destacada)','Franja reta destacada na testa e laterais baixas. Estilo urbano com acabamento premium.',45,40,'media','curto','moderno,curto','jaca.webp',69],
   ] as $r)$ct->execute($r);
  }
  // Corrige nome com barras em banco já existente.
  $p->exec("UPDATE barbers SET name='Rafael “Navalha”' WHERE name LIKE 'Rafael%Navalha%'");
  $p->exec("UPDATE flow_nodes SET message='Clube Dominus: assinatura com 4 créditos na adesão (cada um abate até R$ 45 em um agendamento), prioridade na agenda e desconto fora de pico. Você possui {creditos} crédito(s).' WHERE slug='clube'");
  $p->exec("UPDATE flow_nodes SET message='Seu código de indicação é {codigo}. Seu convidado recebe 15% no primeiro agendamento e, após a confirmação, você recebe 1 crédito (válido até R$ 45). 🎁' WHERE slug='indicacao'");
  self::seedExtras($p);
  if((int)$p->query('SELECT COUNT(*) FROM flow_nodes')->fetchColumn()===0) self::seedFlow($p);
  $p->prepare("INSERT OR REPLACE INTO meta(key,value) VALUES('seed_version','2')")->execute();
  }
  /* Teia grande (19/12/2026): migração v3 idempotente — só ADICIONA blocos
     novos e o cardápio de bebidas; nunca sobrescreve edição da Teia. */
  if((int)($seedVer?:0)<3){ self::seedTeiaGrande($p);
   $p->prepare("INSERT OR REPLACE INTO meta(key,value) VALUES('seed_version','3')")->execute(); }
  /* Laço quebra-cabeça (19/12/2026): migração v4 troca só o símbolo ∞
     pelo 🧩 nos textos já semeados, preservando edições da Teia. */
  if((int)($seedVer?:0)<4){
   foreach([['Acessibilidade ∞','Acessibilidade 🧩'],['∞ Acessibilidade','🧩 Acessibilidade'],
            ['. ∞ Nossa equipe','. 🧩 Nossa equipe']] as [$a,$b]){
    foreach(['title','message','options'] as $col)
     $p->prepare("UPDATE flow_nodes SET $col=REPLACE($col,?,?)")->execute([$a,$b]); }
   $p->prepare("INSERT OR REPLACE INTO meta(key,value) VALUES('seed_version','4')")->execute(); }
  /* Laço maior + Dom anuncia (19/12/2026): migração v5 — saudação e
     boas-vindas passam a falar do atendimento neurodivergente. Só troca
     os textos-padrão antigos; edição feita na Teia é preservada. */
  if((int)($seedVer?:0)<5){
   $p->prepare("UPDATE flow_nodes SET message=? WHERE slug='saudacao' AND message=?")
     ->execute(["Olá, {nome}. É um prazer receber você na Dominus. Como posso ajudar você hoje? Também oferecemos atendimento exclusivo a crianças neurodivergentes 🧩, com equipe treinada e respeito ao ritmo de cada criança.","Olá, {nome}. É um prazer receber você na Dominus. Como posso ajudar você hoje?"]);
   $p->prepare("UPDATE flow_nodes SET message=? WHERE slug='boasvindas' AND message=?")
     ->execute(["Olá, {nome}. Eu sou o Dom, concierge digital da Barbearia Dominus. ✂️ Como posso ajudar você hoje? Todos são bem-vindos: oferecemos atendimento exclusivo a crianças neurodivergentes 🧩, com equipe treinada e respeito ao ritmo de cada criança.","Olá, {nome}. Eu sou o Dom, concierge digital da Barbearia Dominus. ✂️ Como posso ajudar você hoje?"]);
   $row=$p->query("SELECT options FROM flow_nodes WHERE slug='saudacao'")->fetchColumn();
   $opts=json_decode((string)$row,true)?:[];
   if(!in_array('acessibilidade',array_column($opts,1),true)){
    array_splice($opts,max(0,count($opts)-1),0,[['🧩 Atendimento neurodivergente','acessibilidade']]);
    $p->prepare("UPDATE flow_nodes SET options=? WHERE slug='saudacao'")
      ->execute([json_encode($opts,JSON_UNESCAPED_UNICODE)]); }
   $p->prepare("INSERT OR REPLACE INTO meta(key,value) VALUES('seed_version','5')")->execute(); }
  /* Tom formal de luxo (19/12/2026): migração v6 atualiza somente os
     textos-padrão antigos; blocos personalizados/edições são preservados. */
  if((int)($seedVer?:0)<6){
   foreach([
    ['saudacao','E aí, {nome}, beleza? 👋 Como é que eu posso te ajudar hoje? Ah, e aqui a gente atende crianças neurodivergentes 🧩 — equipe treinada, no ritmo da criança e com horário calmo.','Olá, {nome}. É um prazer receber você na Dominus. Como posso ajudar você hoje? Também oferecemos atendimento exclusivo a crianças neurodivergentes 🧩, com equipe treinada e respeito ao ritmo de cada criança.'],
    ['horarios-livres','Temos sim, {nome}! Quer que eu te mande o catálogo de cortes ou já escolhe o serviço que eu mostro os horários livres de verdade?','Temos disponibilidade, {nome}. Deseja receber o catálogo de cortes ou selecionar um serviço para consultar os horários disponíveis?'],
    ['catalogo-oferta','Te mando o catálogo completinho, {nome}: 15 cortes com foto, preço e tempo. Escolhe um que eu já agendo com ele. ✂️','Apresento o catálogo completo, {nome}: 15 cortes com foto, preço e duração. Selecione uma opção para prosseguir com o agendamento. ✂️'],
    ['bebidas','Temos sim, {nome}! ☕ Café, suco, água com e sem gás, energético, cappuccino e cerveja com e sem álcool. Quer que eu te mande o cardápio com os preços?','Sim, {nome}. ☕ Oferecemos café, suco, água com e sem gás, energético, cappuccino e cerveja com e sem álcool. Deseja consultar o cardápio com os preços?'],
    ['bebidas-cardapio','Cardápio da Dominus, {nome}: escolhe que eu deixo anotado pra tua visita e tu paga na casa. 🥤','Cardápio da Dominus, {nome}: selecione uma opção e deixarei registrada para a sua visita. O pagamento é realizado na casa. 🥤'],
    ['bebida-anotada','Anotado, {nome}! 🥤 {bebida} te esperando na visita. Paga na casa, sem pressa.','Registrado, {nome}. 🥤 {bebida} estará reservado para a sua visita. O pagamento poderá ser feito na casa.'],
    ['acessibilidade','Aqui todo mundo é bem-vindo, {nome}. 🧩 Nossa equipe tem treinamento para atender crianças neurodivergentes e clientes com necessidades sensoriais: atendimento no ritmo da criança, sem pressa, com pausa quando precisar e ambiente mais tranquilo nos horários calmos.','Todos são bem-vindos à Dominus, {nome}. 🧩 Nossa equipe é treinada para atender crianças neurodivergentes e clientes com necessidades sensoriais, com atendimento exclusivo, respeito ao ritmo da criança, pausas quando necessárias e ambiente tranquilo em horário reservado.'],
    ['crianca-neuro','Pode trazer sem medo, {nome}. 💙 A gente conversa antes, mostra as ferramentas, deixa a criança tocar e se acostumar, e só começa quando ela estiver confortável. Se precisar parar no meio, para — sem estresse e sem cobrança extra pelo tempo.','Você pode trazer a criança com tranquilidade, {nome}. 💙 Conversamos antes, apresentamos as ferramentas e permitimos que ela se familiarize com o ambiente. O atendimento começa somente quando ela estiver confortável e pode ser interrompido a qualquer momento, sem estresse e sem cobrança adicional pelo tempo.'],
    ['lembrete','Posso sim, {nome}! 🔔 Eu te mando uma mensagem quando estiver faltando pouco pra tua vaga. Com quanta antecedência tu quer o aviso?','Certamente, {nome}. 🔔 Posso enviar um lembrete antes do seu horário. Com quanta antecedência você deseja receber o aviso?'],
    ['lembrete-confirmado','Pode deixar comigo, {nome}! ✅ Lembrete registrado: eu te aviso {antecedencia} antes do teu horário. (Na demonstração o aviso fica registrado no sistema e aparece aqui quando tu voltar; em produção ele vai por WhatsApp.)','Perfeito, {nome}. ✅ O lembrete foi registrado para {antecedencia} antes do seu horário. (Nesta demonstração, o aviso fica registrado no sistema; em produção, será enviado por WhatsApp.)'],
    ['pagamento','Aceitamos Pix, cartão de crédito e débito e dinheiro, {nome}. 💳 Paga na casa, depois do corte — sem taxa escondida.','Aceitamos Pix, cartão de crédito, cartão de débito e dinheiro, {nome}. 💳 O pagamento é realizado na casa, após o atendimento, sem taxas ocultas.'],
    ['estacionamento','Tem estacionamento no local, {nome}. 🚗 Chega 5 min antes que a gente te recebe com café.','Dispomos de estacionamento no local, {nome}. 🚗 Recomendamos chegar cinco minutos antes; nossa equipe receberá você com café.'],
    ['wifi','Tem Wi-Fi liberado na casa, {nome}. 📶 A senha fica no balcão e eu te passo na chegada.','Oferecemos Wi-Fi aos clientes, {nome}. 📶 A senha será informada pela nossa equipe na chegada.'],
    ['acompanhante','Pode trazer acompanhante sim, {nome}. 🪑 Tem sala de espera com café, suco e cerveja gelada pra quem espera.','Acompanhantes são bem-vindos, {nome}. 🪑 Nossa sala de espera oferece café, suco e outras bebidas.'],
    ['atraso','Atrasou um pouquinho? Sem pânico, {nome}. ⏰ Avisa aqui que a gente segura tua vaga por até 10 minutos; passou disso, remarco contigo sem custo.','Em caso de atraso, {nome}, informe-nos por aqui. ⏰ Manteremos sua reserva por até 10 minutos; após esse período, poderemos remarcar sem custo.'],
    ['primeira-vez','Primeira vez na Dominus, {nome}? 💈 Chega 5 min antes, escolhe o corte no catálogo ou faz o quiz comigo, e o café de boas-vindas é por nossa conta.','Será um prazer receber você pela primeira vez, {nome}. 💈 Recomendamos chegar cinco minutos antes, selecionar um corte no catálogo ou responder ao quiz. O café de boas-vindas é cortesia da casa.'],
    ['alergia','Conta pra gente antes, {nome}: temos produtos hipoalergênicos e fazemos teste rápido na pele se tu quiser. 🌿 Tua segurança vem antes do estilo.','Informe nossa equipe antecipadamente, {nome}. Dispomos de produtos hipoalergênicos e podemos realizar um teste rápido na pele, se você desejar. 🌿 Sua segurança é prioridade.'],
    ['crianca-corte','Corte infantil é com paciência e estilo, {nome}: R$ 35, uns 35 min, e a criança escolhe o desenho do acabamento. 🧒 Equipe treinada também pra crianças neurodivergentes, no ritmo delas.','O corte infantil é realizado com paciência e atenção aos detalhes, {nome}: R$ 35, aproximadamente 35 minutos, com acabamento escolhido pela criança. 🧒 Nossa equipe também é treinada para atender crianças neurodivergentes, respeitando o ritmo de cada uma.'],
    ['fila-info','A fila da casa é ao vivo, {nome}: tu entra pelo site, acompanha tua posição e o tempo estimado, e quando faltar 1 a gente avisa. ⏳','A fila da casa é atualizada em tempo real, {nome}: você pode entrar pelo site, acompanhar sua posição e o tempo estimado de espera. ⏳'],
    ['boasvindas','Fala, {nome}! Eu sou o Dom, da Barbearia Dominus. ✂️ Como posso te deixar no estilo hoje? Aqui todo mundo é bem-vindo: atendemos crianças neurodivergentes 🧩, com equipe treinada, no ritmo da criança e horário calmo.','Olá, {nome}. Eu sou o Dom, concierge digital da Barbearia Dominus. ✂️ Como posso ajudar você hoje? Todos são bem-vindos: oferecemos atendimento exclusivo a crianças neurodivergentes 🧩, com equipe treinada e respeito ao ritmo de cada criança.'],
    ['menu','Escolhe aí embaixo ou digita do teu jeito, tipo: "quero cortar sábado de manhã".','Selecione uma opção abaixo ou escreva sua solicitação, por exemplo: "quero cortar sábado de manhã".'],
    ['agendar','Qual serviço vai ser, {nome}?','Qual serviço você deseja agendar, {nome}?'],
    ['barbeiro','Com quem tu quer cortar?','Com qual barbeiro você deseja ser atendido?'],
    ['dia','Qual dia fica melhor?','Qual dia é mais conveniente para você?'],
    ['horario','Horários livres de verdade para {barbeiro}:','Horários disponíveis com {barbeiro}:'],
    ['lotado','Esse dia lotou, {nome}. Quer entrar na fila de espera? Te aviso se abrir vaga.','Não há horários disponíveis nesse dia, {nome}. Deseja entrar na fila de espera? Avisaremos se surgir uma vaga.'],
    ['fila','Pronto! Tu tá na fila. Se abrir vaga, eu te chamo aqui. ⏳','Você entrou na fila de espera. Avisaremos por aqui se surgir uma vaga. ⏳'],
    ['combo','Só o corte? Por mais um pouquinho o Combo Corte + Barba sai com desconto e tu sai outro homem. Topa?','Deseja complementar a experiência? O Combo Corte + Barba oferece condições especiais e o ritual completo da casa.'],
    ['confirmar','Confere comigo, {nome}: {servico} com {barbeiro}, {horario}. Posso fechar?','Por favor, confirme os detalhes, {nome}: {servico} com {barbeiro}, {horario}. Posso concluir a reserva?'],
    ['confirmado','Fechado, {nome}! ✅ {servico} com {barbeiro}, {horario}. Teu código é {codigo}. Chega 5 min antes que o café é por nossa conta. ☕','Reserva confirmada, {nome}. ✅ {servico} com {barbeiro}, {horario}. Seu código é {codigo}. Recomendamos chegar cinco minutos antes; o café é cortesia da casa. ☕'],
    ['loja','Loja Dominus: produtos que a gente usa aqui na cadeira. O que tu quer levar?','Loja Dominus: produtos selecionados e utilizados em nossos atendimentos. O que você deseja adquirir?'],
    ['pedido','Pedido {codigo} fechado, {nome}! Total {total}. Retira aqui na barbearia ou a gente combina a entrega. 🎁','Pedido {codigo} confirmado, {nome}. Total: {total}. A retirada poderá ser feita na barbearia ou combinada com nossa equipe. 🎁'],
    ['clube','Clube Dominus: assinatura com 4 créditos na adesão (cada um abate até R$ 45 num agendamento), prioridade na agenda e desconto fora de pico. Tu tem {creditos} crédito(s).','Clube Dominus: assinatura com 4 créditos na adesão (cada um abate até R$ 45 em um agendamento), prioridade na agenda e desconto fora de pico. Você possui {creditos} crédito(s).'],
    ['indicacao','Teu código de indicação é {codigo}. Teu amigo ganha 15% no primeiro agendamento e, quando ele fechar, tu ganha 1 crédito (vale até R$ 45). Compartilha aí! 🎁','Seu código de indicação é {codigo}. Seu convidado recebe 15% no primeiro agendamento e, após a confirmação, você recebe 1 crédito (válido até R$ 45). 🎁'],
    ['avaliacao','Como foi teu último corte, {nome}? Manda a nota:','Como avalia seu último atendimento, {nome}? Selecione uma nota:'],
    ['gerente','Poxa, {nome}, desculpa por isso. Já chamei o gerente aqui na conversa e ele vai resolver contigo. 🙏','Pedimos desculpas pelo inconveniente, {nome}. Acionei o gerente responsável, que dará continuidade ao atendimento. 🙏'],
    ['humano','Beleza, {nome}! Já avisei a equipe. Um humano continua daqui em instantes. 🙋','Perfeito, {nome}. Nossa equipe foi acionada e um atendente dará continuidade em instantes. 🙋'],
    ['promo','🔥 Promo do dia: Combo Corte + Barba com preço especial hoje. Quer aproveitar?','Condição especial do dia: Combo Corte + Barba com preço diferenciado. Deseja aproveitar?'],
   ] as [$slug,$oldMsg,$newMsg])
    $p->prepare('UPDATE flow_nodes SET message=? WHERE slug=? AND COALESCE(custom,0)=0 AND message=?')->execute([$newMsg,$slug,$oldMsg]);
   foreach([['Manda o catálogo','Ver catálogo'],['Manda o cardápio','Ver cardápio'],['Horário calmo','Horário reservado'],['Agendar com calma','Agendar atendimento exclusivo'],['Não sei, faz o quiz','Fazer o quiz'],['Agendar direto','Agendar agora'],['Quero o combo','Agendar o combo']] as [$a,$b])
    $p->prepare('UPDATE flow_nodes SET options=REPLACE(options,?,?) WHERE COALESCE(custom,0)=0')->execute([$a,$b]);
   $p->exec("UPDATE flow_nodes SET title='Horário reservado' WHERE slug='horario-calmo' AND title='Horário calmo'");
   $p->exec("UPDATE flow_nodes SET title='Pedido confirmado' WHERE slug='pedido' AND title='Pedido confirmado'");
   foreach([
    ['Laterais em degradê marcado e topo curto texturizado. O queridinho da casa.','Laterais em degradê marcado e topo curto texturizado. Um dos serviços mais procurados da casa.'],
    ['Clássico repartido ao lado, alinhado pra qualquer ocasião.','Clássico repartido ao lado, alinhado para qualquer ocasião.'],
    ['Bem curto e uniforme, postura firme e zero trabalho.','Bem curto e uniforme, postura firme e manutenção prática.'],
    ['Topete volumoso para trás, elegância de outro nível.','Topete volumoso para trás, elegância atemporal.'],
    ['Médio-longo ondulado e solto, cara de praia o ano inteiro.','Médio-longo ondulado e solto, visual leve e natural durante todo o ano.'],
    ['Risco raspado lateral bem marcado e topo penteado pro lado.','Risco raspado lateral bem marcado e topo penteado para o lado.'],
    ['Topo texturizado bagunçado com franja curta e degradê baixo.','Topo texturizado com movimento controlado com franja curta e degradê baixo.'],
    ['Franja reta destacada na testa e laterais baixas. Estilo de rua premium.','Franja reta destacada na testa e laterais baixas. Estilo urbano com acabamento premium.'],
    ['Café da casa, por conta da Dominus pra quem agenda.','Café da casa, cortesia da Dominus para clientes com agendamento.'],
    ['Garrafa 500ml gelada.','Garrafa de 500 ml, servida gelada.'],
    ['Garrafa 500ml, bem gelada.','Garrafa de 500 ml, servida bem gelada.'],
    ['Lata 269ml pra acordar pro corte.','Lata de 269 ml, para acompanhar a experiência.'],
    ['Gelada, pra maior de 18 relaxar na espera.','Servida gelada, exclusivamente para maiores de 18 anos.'],
    ['Degradê absurdo, melhor da região.','Degradê impecável, o melhor da região.'],
    ['Pompadour ficou presença demais.','Pompadour com presença e acabamento impecável.'],
    ['Buzz prático e rápido.','Buzz prático, preciso e elegante.'],
    ['Texturizado do jeito que pedi.','Texturizado exatamente como solicitado.'],
   ] as [$a,$b]){
    $p->prepare('UPDATE cuts SET descr=? WHERE descr=?')->execute([$b,$a]);
    $p->prepare('UPDATE drinks SET descr=? WHERE descr=?')->execute([$b,$a]);
    $p->prepare('UPDATE ratings SET comment=? WHERE comment=?')->execute([$b,$a]); }
   $p->prepare("INSERT OR REPLACE INTO meta(key,value) VALUES('seed_version','6')")->execute(); }
  /* Teia máxima (19/12/2026): migração v7 só ADICIONA blocos de intenções
     (sensorial, acessibilidade, dúvidas do dia a dia); nunca sobrescreve
     edição feita na Teia. O Dom entende os sinônimos em Flow::maxTeia(). */
  if((int)($seedVer?:0)<7){ self::seedTeiaMaxima($p);
   $p->prepare("INSERT OR REPLACE INTO meta(key,value) VALUES('seed_version','7')")->execute(); }
  /* Base de conhecimento do Dom (19/12/2026): migração v8 só ADICIONA os
     blocos sensoriais/acessibilidade do manual (espelho, capa, colo,
     abafador, alergia a produto, secador, água, fios na pele, TDAH,
     síndrome de Down, baixa visão, corte incompleto, limites de
     segurança, vídeo, visita prévia, figuras e laudo dispensado);
     nunca sobrescreve edição feita na Teia nem inventa certificação. */
  if((int)($seedVer?:0)<8){ self::seedBaseConhecimentoDom($p);
   $p->prepare("INSERT OR REPLACE INTO meta(key,value) VALUES('seed_version','8')")->execute(); }
  /* Enquadrar a Teia (19/12/2026): migração v9 redistribui os blocos
     que ainda estão nas posições-padrão de seed (grade alta de 6
     colunas, ~3.150px de altura, que escondia metade da rede) numa
     grade larga de 10 colunas que cabe na tela com o fit-to-view.
     Bloco arrastado pelo usuário ou personalizado NÃO é movido. */
  if((int)($seedVer?:0)<9){ self::reorganizarTeia($p);
   $p->prepare("INSERT OR REPLACE INTO meta(key,value) VALUES('seed_version','9')")->execute(); }
 }
 public static function reorganizarTeia(PDO $p): void {
  $padrao=[];
  foreach([[60,240],[240,240],[460,240],[700,80],[920,80],[1140,80],[1360,80],
   [1360,300],[1140,300],[920,300],[700,300],[460,460],[700,560],[920,560],
   [460,700],[700,700],[920,700],[1140,700],[240,460],[240,80],
   [60,860],[300,860],[540,860],[780,860],[1020,860],[1260,860],
   [60,1060],[300,1060],[540,1060],[780,1060],[1020,1060],[1260,1060],
   [60,1260],[300,1260],[540,1260],[780,1260],[1020,1260],[1260,1260],
   [60,1460],[300,1460]] as [$x,$y]) $padrao["$x,$y"]=true;
  for($i=0;$i<23;$i++) $padrao[(60+($i%6)*240).','.(1660+intdiv($i,6)*200)]=true;
  for($i=0;$i<20;$i++) $padrao[(60+($i%6)*240).','.(2460+intdiv($i,6)*200)]=true;
  $rows=$p->query('SELECT slug,x,y,COALESCE(custom,0) custom FROM flow_nodes ORDER BY y,x,slug')->fetchAll();
  $up=$p->prepare('UPDATE flow_nodes SET x=?,y=? WHERE slug=?'); $slot=0;
  foreach($rows as $r){
   if((int)$r['custom']===1) continue;
   $key=((int)round((float)$r['x'])).','.((int)round((float)$r['y']));
   if(!isset($padrao[$key])) continue; // posição mexida pelo usuário: preserva
   $up->execute([40+($slot%10)*228,40+intdiv($slot,10)*148,$r['slug']]); $slot++; }
 }
 public static function seedTeiaMaxima(PDO $p): void {
  $opts=[['📅 Agendar atendimento exclusivo','agendar'],['🧩 Acessibilidade','acessibilidade'],['🙋 Falar com humano','humano'],['Ver menu','menu']];
  $nodes=[
   ['so-tesoura','acessibilidade','Somente tesoura','Certamente, {nome}. Podemos realizar o atendimento somente com a tesoura, sem máquina e sem secador, apresentando cada ferramenta antes do uso. Informe essa preferência ao agendar e nossa equipe preparará tudo com antecedência.'],
   ['crise-pausa','acessibilidade','Pausa e acolhimento','Não se preocupe, {nome}. Se houver choro ou desconforto, pausamos imediatamente, acolhemos a criança e só continuamos quando ela estiver confortável. Se não for possível concluir, reagendamos sem estresse e sem cobrança adicional pelo tempo de adaptação.'],
   ['visita-adaptacao','acessibilidade','Visita de adaptação','Será um prazer receber vocês para uma visita de adaptação, {nome}. A criança conhece o ambiente, a cadeira e as ferramentas, sem compromisso de cortar no mesmo dia. Podemos reservar esse momento em horário exclusivo e tranquilo.'],
   ['acompanhante-junto','acessibilidade','Responsável ao lado','O responsável pode permanecer ao lado durante todo o atendimento, {nome}, inclusive segurando a mão da criança ou com ela no colo, se isso trouxer mais segurança.'],
   ['acessibilidade-fisica','acessibilidade','Mobilidade reduzida','A Dominus recebe clientes com mobilidade reduzida, {nome}. Nossa equipe auxilia na chegada e adapta a cadeira para o atendimento com conforto e segurança. Se desejar, reserve um horário exclusivo para uma chegada mais tranquila.'],
   ['libras-comunicacao','acessibilidade','Comunicação acessível','Todos são bem-vindos à Dominus, {nome}. Nossa equipe se comunica com calma, por escrito quando necessário, e adapta o atendimento às necessidades de cada cliente, incluindo a presença de cão-guia.'],
   ['idade-infantil','pergunta','Idade do corte infantil','Atendemos crianças de todas as idades, {nome}, sempre no ritmo de cada uma e com o responsável ao lado. Para os menores, recomendamos o atendimento exclusivo no início da manhã, com a casa tranquila.'],
   ['mesmo-barbeiro','pergunta','Mesmo barbeiro','Você pode escolher o barbeiro e manter sempre o mesmo profissional, {nome}, o que ajuda muito na rotina e na confiança. Para crianças, nossa equipe é treinada e o atendimento é feito sem pressa.'],
   ['tempo-extra','pergunta','Duração dos serviços','O Corte Dominus leva cerca de 40 minutos, a Barba Ritual 30 e o Combo 70, {nome}. No atendimento exclusivo infantil reservamos tempo adicional de adaptação, sem cobrança extra.'],
   ['higiene-seguranca','pergunta','Higiene e segurança','A higiene é prioridade na Dominus, {nome}: lâminas descartáveis trocadas a cada cliente, ferramentas esterilizadas e toalhas individuais.'],
   ['tipos-cabelo','pergunta','Tipos de cabelo','Nossa equipe atende todos os tipos de cabelo, {nome} — crespo, cacheado, ondulado ou liso — e indica o corte e os produtos adequados. Para caspa, coceira ou queda persistente, recomendamos também a avaliação de um dermatologista.'],
   ['manutencao-corte','pergunta','Manutenção do corte','Para manter o acabamento, {nome}, o degradê pede retoque a cada 15 dias e os cortes clássicos a cada 3 ou 4 semanas. O Clube Dominus ajuda a manter essa rotina com créditos e prioridade na agenda.'],
   ['foto-referencia','pergunta','Foto de referência','Pode trazer a foto de referência, {nome}. Nosso barbeiro avalia o seu tipo de cabelo e adapta o modelo para o melhor resultado.'],
   ['vale-presente','venda','Vale-presente','Oferecemos vale-presente Dominus, {nome}, ideal para presentear com um ritual completo. Nossa equipe registra o presente e o convidado agenda quando desejar.'],
   ['eventos-grupo','pergunta','Casamentos e grupos','Preparamos grupos para casamentos e eventos, {nome}, com horários reservados e atendimento exclusivo para noivo e padrinhos. Informe a data e a quantidade de pessoas para organizarmos a experiência.'],
   ['trabalho-vagas','conversa','Vagas e parcerias','Agradecemos o interesse, {nome}. Para vagas e parcerias, nossa equipe recebe currículos e propostas diretamente na casa, em horário comercial.'],
   ['reclamacao','humano','Reclamação','Pedimos sinceras desculpas pelo inconveniente, {nome}. Sua experiência é prioridade: acionarei o gerente responsável para resolver a situação com você.'],
   ['domingo-feriado','pergunta','Domingos e feriados','A casa funciona de segunda a sábado, das 9h às 20h, {nome}. Aos domingos e feriados descansamos as tesouras para recebê-lo com excelência na segunda-feira.'],
   ['parcelamento','pergunta','Parcelamento','Aceitamos Pix, dinheiro e cartão de crédito e débito, {nome}. Para valores maiores, nossa equipe confirma as condições de parcelamento no momento do pagamento, sem taxas ocultas.'],
   ['pet','conversa','Animais de estimação','Animais de estimação são bem-vindos na sala de espera, {nome}, acompanhados do responsável. Cães-guia têm acesso garantido a todos os ambientes.'],
   ['desconto-promo','pergunta','Condições especiais','Condições especiais para você, {nome}: o Combo Corte + Barba, 15% para convidados indicados e os créditos do Clube Dominus. Deseja aproveitar alguma delas?'],
   ['agendar-outro','agendamento','Agendar para outra pessoa','Certamente, {nome}. Posso reservar o horário para outra pessoa: basta selecionar o serviço e o barbeiro, e o código da reserva ficará registrado em seu nome.'],
   ['contato-redes','conversa','Contato','Você pode falar conosco pelo botão de WhatsApp do site, {nome}, ou diretamente por aqui comigo. Estou à disposição para agendar e tirar dúvidas.'],
  ];
  $st=$p->prepare('INSERT OR IGNORE INTO flow_nodes(slug,type,title,message,options,x,y,passes,clicks) VALUES(?,?,?,?,?,?,?,?,?)');
  $i=0;
  foreach($nodes as $n){ $st->execute([$n[0],$n[1],$n[2],$n[3],json_encode($opts,JSON_UNESCAPED_UNICODE),60+($i%6)*240,1660+intdiv($i,6)*200,4,'{}']); $i++; }
 }
 public static function seedBaseConhecimentoDom(PDO $p): void {
  $opts=[['📅 Agendar atendimento exclusivo','agendar'],['🧩 Acessibilidade','acessibilidade'],['🙋 Falar com humano','humano'],['Ver menu','menu']];
  $nodes=[
   ['medo-espelho','acessibilidade','Medo de espelho','Compreendo, {nome}. Registramos a preferência e posicionamos o atendimento de forma a reduzir o contato visual com o espelho, sem movimentos surpresa. No atendimento exclusivo, cada etapa é anunciada antes e pode ser pausada a qualquer momento.'],
   ['capa-corte','acessibilidade','Não aceita capa','Sem problema, {nome}. Não forçamos o uso da capa: nossa equipe utiliza uma proteção alternativa tolerada pela criança e faz pausas para a limpeza dos fios. Registramos essa preferência para o atendimento exclusivo.'],
   ['colo-responsavel','acessibilidade','Corte no colo do responsável','O responsável permanece ao lado durante todo o atendimento, {nome}. O corte no colo é avaliado pela equipe quanto à segurança da criança, do responsável e do profissional; sendo seguro, mantemos essa posição, e, caso contrário, utilizamos a cadeira com o responsável junto, segurando a mão da criança.'],
   ['fone-abafador','acessibilidade','Fone abafador','Pode utilizar o fone abafador, {nome}, especialmente se a criança já estiver habituada a ele. Nossa equipe ajusta o atendimento à compatibilidade com o corte, faz pausas para reposicionar o fone e pode começar somente com a tesoura, em atendimento exclusivo.'],
   ['alergia-produto','acessibilidade','Alergia a produto','Informe nossa equipe, {nome}, qual produto ou componente causa reação. Dispomos de produtos hipoalergênicos e podemos realizar um teste rápido na pele; nenhum produto é aplicado sem essa confirmação prévia. Em caso de alergia importante, acionamos um atendente humano para avaliar o atendimento com segurança.'],
   ['medo-secador','acessibilidade','Incômodo com secador','Não utilizamos o secador de surpresa, {nome}. Registramos a preferência e finalizamos sem secador sempre que o corte permitir, com cada etapa anunciada antes no atendimento exclusivo.'],
   ['agua-cabelo','acessibilidade','Incômodo com água no cabelo','Podemos realizar o atendimento sem lavagem e sem borrifador, {nome}, sempre que o corte permitir. Se for necessário umedecer minimamente, combinamos antes com a criança e com o responsável, sem surpresas.'],
   ['cabelo-pescoco','acessibilidade','Cabelo no pescoço e na pele','Compreendo, {nome}. Utilizamos proteção alternativa, fazemos pausas frequentes para a limpeza suave dos fios no pescoço e na pele, sempre anunciando o contato antes. Se desejar, traga uma camiseta extra para a troca ao final do atendimento exclusivo.'],
   ['tdah','acessibilidade','Atendimento com TDAH','Todos são bem-vindos à Dominus, {nome}. Para crianças com TDAH, organizamos o atendimento exclusivo em etapas curtas e previsíveis, com pausas para movimentação, escolhas simples e o responsável ao lado, respeitando o ritmo de cada criança.'],
   ['sindrome-down','acessibilidade','Síndrome de Down','Todos são bem-vindos à Dominus, {nome}. Atendemos crianças com síndrome de Down de forma individualizada: comunicação calma e clara, etapas anunciadas antes, responsável ao lado e pausas quando necessárias, sem presumir necessidades a partir do diagnóstico.'],
   ['baixa-visao','acessibilidade','Baixa visão e cegueira','Todos são bem-vindos à Dominus, {nome}. Para clientes com baixa visão ou cegueira, oferecemos orientação verbal clara, aviso antes de cada toque e de cada ferramenta, apoio no deslocamento pela casa e acesso garantido ao cão-guia.'],
   ['corte-incompleto','acessibilidade','Corte incompleto e cobrança','A segurança e o conforto vêm primeiro, {nome}. Se for necessário pausar ou encerrar antes da conclusão, não há cobrança adicional pelo tempo de adaptação, e nossa equipe alinha com transparência, antes de qualquer pagamento, o valor correspondente ao serviço efetivamente realizado. Podemos reagendar a continuidade sem estresse.'],
   ['garantia-corte','acessibilidade','Garantia de concluir o corte','Não seria correto garantir a conclusão do corte, {nome}: cada criança reage de uma forma e pode ter dias diferentes. O que asseguramos é o plano de atendimento exclusivo, com apresentação das ferramentas, pausas combinadas e reagendamento sem estresse se não for o momento.'],
   ['contencao-nao','acessibilidade','Sem contenção ou força','Não seguramos a cabeça, não imobilizamos e não forçamos o atendimento, {nome}. Se não houver estabilidade e segurança, interrompemos o procedimento, afastamos as ferramentas e combinamos uma alternativa, como pausa, visita de adaptação ou atendimento somente com a tesoura.'],
   ['cortar-dormindo','acessibilidade','Corte durante o sono','Não realizamos o corte com a criança dormindo, {nome}. O atendimento exige condições seguras, participação adequada e a possibilidade de interromper a qualquer momento. Podemos reservar um horário exclusivo em que ela esteja acordada e confortável.'],
   ['video-tablet','acessibilidade','Vídeo ou tablet durante o corte','Pode trazer o vídeo ou tablet familiar, {nome}, se esse recurso costuma ajudar. Nossa equipe posiciona o aparelho de forma segura, com volume baixo ou fone, e pausa o uso se ele interferir na segurança do procedimento.'],
   ['visita-previa','acessibilidade','Visita prévia ao ambiente','Será um prazer receber vocês para uma visita prévia, {nome}: a criança conhece o ambiente, a cadeira, o barbeiro e as ferramentas, sem compromisso de cortar no mesmo dia. Reservamos esse momento em atendimento exclusivo, com a casa tranquila.'],
   ['comunicacao-figuras','acessibilidade','Comunicação por figuras','Com certeza, {nome}. Tragam as figuras ou pictogramas que a criança já utiliza: apresentamos escolhas simples, combinamos os sinais de sim, não e pausa, e não exigimos fala nem contato visual durante o atendimento exclusivo.'],
   ['laudo-dispensado','acessibilidade','Laudo não exigido','Não exigimos laudo para conversar sobre as necessidades da criança, {nome}. Basta compartilhar as informações práticas que ajudam no atendimento, com privacidade e somente o necessário para organizar o atendimento exclusivo.'],
   ['formacao-equipe','acessibilidade','Formação da equipe','Nossa equipe é treinada para o atendimento exclusivo e acolhedor de crianças neurodivergentes, {nome}, com respeito ao ritmo de cada criança. Não anunciamos certificações que não estejam documentadas; para detalhes sobre a formação da equipe, um atendente humano pode informar com precisão.'],
  ];
  $st=$p->prepare('INSERT OR IGNORE INTO flow_nodes(slug,type,title,message,options,x,y,passes,clicks) VALUES(?,?,?,?,?,?,?,?,?)');
  $i=0;
  foreach($nodes as $n){ $st->execute([$n[0],$n[1],$n[2],$n[3],json_encode($opts,JSON_UNESCAPED_UNICODE),60+($i%6)*240,2460+intdiv($i,6)*200,4,'{}']); $i++; }
 }
 public static function seedTeiaGrande(PDO $p): void {
  if((int)$p->query('SELECT COUNT(*) FROM drinks')->fetchColumn()===0){
   $d=$p->prepare('INSERT INTO drinks VALUES(?,?,?,?,?,?,?)');
   foreach([
    [1,'Café passado',0,99,'Café da casa, cortesia da Dominus para clientes com agendamento.','☕','quente'],
    [2,'Cappuccino',9.9,30,'Cremoso, finalizado com canela.','☕','quente'],
    [3,'Suco natural',8.9,24,'Laranja ou maracujá, preparado na hora.','🧃','frio'],
    [4,'Água mineral sem gás',4.9,48,'Garrafa de 500 ml, servida gelada.','💧','frio'],
    [5,'Água com gás',5.9,36,'Garrafa de 500 ml, servida bem gelada.','🫧','frio'],
    [6,'Energético',12.9,20,'Lata de 269 ml, para acompanhar a experiência.','⚡','frio'],
    [7,'Cerveja long neck',11.9,24,'Servida gelada, exclusivamente para maiores de 18 anos.','🍺','alcool'],
    [8,'Cerveja sem álcool',9.9,18,'O sabor da cerveja, zero álcool.','🍻','frio'],
   ] as $r)$d->execute($r); }
  $nodes=[
   ['saudacao','conversa','Saudação','Olá, {nome}. É um prazer receber você na Dominus. Como posso ajudar você hoje? Também oferecemos atendimento exclusivo a crianças neurodivergentes 🧩, com equipe treinada e respeito ao ritmo de cada criança.',[['📅 Agendar horário','agendar'],['✂️ Catálogo de cortes','cortes'],['🥤 Bebidas da casa','bebidas'],['🧩 Atendimento neurodivergente','acessibilidade'],['Ver menu','menu']],60,860],
   ['horarios-livres','pergunta','Tem horário?','Temos disponibilidade, {nome}. Deseja receber o catálogo de cortes ou selecionar um serviço para consultar os horários disponíveis?',[['✂️ Ver catálogo','cortes'],['📅 Agendar agora','agendar'],['🤔 Quiz do corte','quiz'],['Ver menu','menu']],300,860],
   ['catalogo-oferta','mensagem','Oferta do catálogo','Apresento o catálogo completo, {nome}: 15 cortes com foto, preço e duração. Selecione uma opção para prosseguir com o agendamento. ✂️',[['✂️ Ver os 15 cortes','cortes'],['🤔 Fazer o quiz','quiz'],['Ver menu','menu']],540,860],
   ['bebidas','pergunta','Bebidas da casa','Sim, {nome}. ☕ Oferecemos café, suco, água com e sem gás, energético, cappuccino e cerveja com e sem álcool. Deseja consultar o cardápio com os preços?',[['🥤 Ver cardápio','bebidas_cardapio'],['📅 Agendar horário','agendar'],['Ver menu','menu']],780,860],
   ['bebidas-cardapio','venda','Cardápio de bebidas','Cardápio da Dominus, {nome}: selecione uma opção e deixarei registrada para a sua visita. O pagamento é realizado na casa. 🥤',[],1020,860],
   ['bebida-anotada','venda','Bebida anotada','Registrado, {nome}. 🥤 {bebida} estará reservado para a sua visita. O pagamento poderá ser feito na casa.',[['📅 Agendar horário','agendar'],['🥤 Outra bebida','bebidas_cardapio'],['Ver menu','menu']],1260,860],
   ['acessibilidade','acessibilidade','Acessibilidade 🧩','Todos são bem-vindos à Dominus, {nome}. 🧩 Nossa equipe é treinada para atender crianças neurodivergentes e clientes com necessidades sensoriais, com atendimento exclusivo, respeito ao ritmo da criança, pausas quando necessárias e ambiente tranquilo em horário reservado.',[['💙 Como é o atendimento?','crianca_neuro'],['🌿 Horário reservado','horario_calmo'],['📅 Agendar','agendar'],['Ver menu','menu']],60,1060],
   ['crianca-neuro','acessibilidade','Criança neurodivergente','Você pode trazer a criança com tranquilidade, {nome}. 💙 Conversamos antes, apresentamos as ferramentas e permitimos que ela se familiarize com o ambiente. O atendimento começa somente quando ela estiver confortável e pode ser interrompido a qualquer momento, sem estresse e sem cobrança adicional pelo tempo.',[['📅 Agendar atendimento exclusivo','agendar'],['🌿 Horário reservado','horario_calmo'],['🙋 Falar com humano','humano'],['Ver menu','menu']],300,1060],
   ['horario-calmo','acessibilidade','Horário calmo','O horário reservado é oferecido no início da manhã ou da tarde, {nome}, com ambiente mais tranquilo e menor movimento. 🌿 Deseja agendar em um desses períodos?', [['📅 Agendar','agendar'],['Ver menu','menu']],540,1060],
   ['lembrete','pergunta','Lembrete da vaga','Certamente, {nome}. 🔔 Posso enviar um lembrete antes do seu horário. Com quanta antecedência você deseja receber o aviso?',[['🔔 30 min antes','lembrete:30'],['🔔 1 hora antes','lembrete:60'],['🔔 2 horas antes','lembrete:120'],['Ver menu','menu']],780,1060],
   ['lembrete-confirmado','mensagem','Lembrete confirmado','Perfeito, {nome}. ✅ O lembrete foi registrado para {antecedencia} antes do seu horário. (Nesta demonstração, o aviso fica registrado no sistema; em produção, será enviado por WhatsApp.)',[['📅 Agendar horário','agendar'],['Ver menu','menu']],1020,1060],
   ['pagamento','pergunta','Pagamento','Aceitamos Pix, cartão de crédito, cartão de débito e dinheiro, {nome}. 💳 O pagamento é realizado na casa, após o atendimento, sem taxas ocultas.',[['📅 Agendar','agendar'],['Ver menu','menu']],1260,1060],
   ['estacionamento','conversa','Estacionamento','Dispomos de estacionamento no local, {nome}. 🚗 Recomendamos chegar cinco minutos antes; nossa equipe receberá você com café.',[['📅 Agendar','agendar'],['Ver menu','menu']],60,1260],
   ['wifi','conversa','Wi-Fi','Oferecemos Wi-Fi aos clientes, {nome}. 📶 A senha será informada pela nossa equipe na chegada.',[['Ver menu','menu']],300,1260],
   ['acompanhante','conversa','Acompanhante','Acompanhantes são bem-vindos, {nome}. 🪑 Nossa sala de espera oferece café, suco e outras bebidas.',[['🥤 Ver bebidas','bebidas'],['📅 Agendar','agendar'],['Ver menu','menu']],540,1260],
   ['atraso','conversa','Atraso','Em caso de atraso, {nome}, informe-nos por aqui. ⏰ Manteremos sua reserva por até 10 minutos; após esse período, poderemos remarcar sem custo.',[['🗓️ Remarcar','remarcar_menu'],['Ver menu','menu']],780,1260],
   ['primeira-vez','conversa','Primeira vez','Será um prazer receber você pela primeira vez, {nome}. 💈 Recomendamos chegar cinco minutos antes, selecionar um corte no catálogo ou responder ao quiz. O café de boas-vindas é cortesia da casa.',[['🤔 Quiz do corte','quiz'],['✂️ Catálogo','cortes'],['📅 Agendar','agendar']],1020,1260],
   ['alergia','acessibilidade','Alergia / pele sensível','Informe nossa equipe antecipadamente, {nome}. Dispomos de produtos hipoalergênicos e podemos realizar um teste rápido na pele, se você desejar. 🌿 Sua segurança é prioridade.',[['🙋 Falar com humano','humano'],['📅 Agendar','agendar'],['Ver menu','menu']],1260,1260],
   ['crianca-corte','pergunta','Corte infantil','O corte infantil é realizado com paciência e atenção aos detalhes, {nome}: R$ 35, aproximadamente 35 minutos, com acabamento escolhido pela criança. 🧒 Nossa equipe também é treinada para atender crianças neurodivergentes, respeitando o ritmo de cada uma.',[['📅 Agendar infantil','agendar'],['💙 Atendimento neurodivergente','crianca_neuro'],['Ver menu','menu']],60,1460],
   ['fila-info','pergunta','Fila ao vivo','A fila da casa é atualizada em tempo real, {nome}: você pode entrar pelo site, acompanhar sua posição e o tempo estimado de espera. ⏳',[['📅 Prefiro agendar','agendar'],['Ver menu','menu']],300,1460],
  ];
  $st=$p->prepare('INSERT OR IGNORE INTO flow_nodes(slug,type,title,message,options,x,y,passes,clicks) VALUES(?,?,?,?,?,?,?,?,?)');
  foreach($nodes as $n)$st->execute([$n[0],$n[1],$n[2],$n[3],json_encode($n[4],JSON_UNESCAPED_UNICODE),$n[5],$n[6],8,'{}']);
 }
 public static function seedExtras(PDO $p): void {
  // Clube: pontos e corte de sempre dos clientes demo
  $p->exec("UPDATE clients SET club_points=620,last_cut_slug='degrade' WHERE phone='81999990001'");
  $p->exec("UPDATE clients SET club_points=260,last_cut_slug='social' WHERE phone='81999990002'");
  $p->exec("UPDATE clients SET club_points=90,last_cut_slug='buzz-cut' WHERE phone='81999990003'");
  if((int)$p->query('SELECT COUNT(*) FROM queue_entries')->fetchColumn()===0){
   $q=$p->prepare('INSERT INTO queue_entries(name,phone,barber_id,service,status,created_at) VALUES(?,?,?,?,?,?)');
   foreach([['Marcos V.','81990001111',1,'Degradê (Fade)','na-cadeira'],['Diego R.','81990002222',2,'Barba Ritual','aguardando'],
    ['Felipe A.','81990003333',1,'Taper Fade','aguardando'],['Bruno S.','81990004444',3,'Social','aguardando']]
    as $r)$q->execute([...$r,date('c')]); }
  if((int)$p->query("SELECT COUNT(*) FROM ratings WHERE photo IS NOT NULL")->fetchColumn()===0){
   $r=$p->prepare('INSERT INTO ratings(name,stars,comment,created_at,photo,cut_name) VALUES(?,?,?,?,?,?)');
   foreach([['Carlos M.',5,'Degradê impecável, o melhor da região.','degrade.webp','Degradê (Fade)'],
    ['Rafael T.',5,'Clube vale cada centavo.','taper-fade.webp','Taper Fade'],
    ['André L.',5,'Social alinhado, atendimento nota mil.','social.webp','Social'],
    ['Victor H.',4,'Pompadour com presença e acabamento impecável.','pompadour.webp','Pompadour'],
    ['Lucas P.',5,'Buzz prático, preciso e elegante.','buzz-cut.webp','Buzz Cut'],
    ['Gabriel S.',5,'Texturizado exatamente como solicitado.','texturizado.webp','Texturizado Moderno']]
    as $x)$r->execute([$x[0],$x[1],$x[2],date('c'),'/assets/img/cortes/'.$x[3],$x[4]]); }
  // Histórico coerente p/ previsão e relatório (28 dias, pico sex/sáb noite)
  if((int)$p->query("SELECT COUNT(*) FROM appointments WHERE code LIKE 'HIST-%'")->fetchColumn()===0){
   $a=$p->prepare('INSERT INTO appointments(code,client_name,phone,service_id,barber_id,date,time,price,created_at,cut_id) VALUES(?,?,?,?,?,?,?,?,?,?)');
   $times=['09:00','10:00','11:00','13:00','14:00','15:00','16:00','17:00','18:00','19:00'];$n=0;
   for($d=28;$d>=1;$d--){ $date=date('Y-m-d',strtotime("-$d days"));$w=(int)date('w',strtotime($date));if($w===0)continue;
    $qty=($w>=5)?9:($w===1?3:6);
    for($i=0;$i<$qty;$i++){ $t=$times[($i*3+$d)%10]; if($w>=5&&$i<4)$t=$times[7+($i%3)];
     $cut=1+(($d+$i)%15); $a->execute(['HIST-'.(++$n),'Cliente histórico','',1,1+(($d+$i)%3),$date,$t,45+(($d+$i)%4)*5,date('c'),$cut]); } } }
  if((int)$p->query('SELECT COUNT(*) FROM barber_blocks')->fetchColumn()===0)
   $p->prepare('INSERT INTO barber_blocks(barber_id,date,time,reason,created_at) VALUES(?,?,?,?,?)')
     ->execute([2,date('Y-m-d',strtotime('+1 day')),'13:00','Folga programada',date('c')]);
 }
 public static function seedFlow(PDO $p): void {
  $nodes=[
   ['inicio','gatilho','Início','',[],60,240],['boasvindas','mensagem','Boas-vindas','Olá, {nome}. Eu sou o Dom, concierge digital da Barbearia Dominus. ✂️ Como posso ajudar você hoje? Todos são bem-vindos: oferecemos atendimento exclusivo a crianças neurodivergentes 🧩, com equipe treinada e respeito ao ritmo de cada criança.',[],240,240],
   ['menu','menu','Menu principal','Selecione uma opção abaixo ou escreva sua solicitação, por exemplo: "quero cortar sábado de manhã".',[['📅 Agendar horário','agendar'],['🛍️ Loja Dominus','loja'],['👑 Clube Dominus','clube'],['🎁 Indicar amigo','indicacao'],['🎁 Tenho código de indicação','indicacao_usar'],['🗓️ Cancelar/remarcar','cancelar_menu'],['⭐ Avaliar meu corte','avaliacao'],['🥤 Bebidas da casa','bebidas'],['🧩 Acessibilidade','acessibilidade'],['🔔 Lembrete da vaga','lembrete'],['🙋 Falar com humano','humano']],460,240],
   ['agendar','agendamento','Agendar: serviço','Qual serviço você deseja agendar, {nome}?',[],700,80],
   ['barbeiro','agendamento','Agendar: barbeiro','Com qual barbeiro você deseja ser atendido?',[],920,80],
   ['dia','agendamento','Agendar: dia','Qual dia é mais conveniente para você?',[],1140,80],
   ['horario','condicao','Agendar: horário','Horários disponíveis com {barbeiro}:',[],1360,80],
   ['lotado','condicao','Horário lotado','Não há horários disponíveis nesse dia, {nome}. Deseja entrar na fila de espera? Avisaremos se surgir uma vaga.',[['Entrar na fila','fila'],['Escolher outro dia','dia']],1360,300],
   ['fila','mensagem','Fila de espera','Você entrou na fila de espera. Avisaremos por aqui se surgir uma vaga. ⏳',[['Voltar ao menu','menu']],1140,300],
   ['combo','pergunta','Combo sugerido','Deseja complementar a experiência? O Combo Corte + Barba oferece condições especiais e o ritual completo da casa.',[],920,300],
   ['confirmar','agendamento','Confirmar agendamento','Por favor, confirme os detalhes, {nome}: {servico} com {barbeiro}, {horario}. Posso concluir a reserva?',[],700,300],
   ['confirmado','mensagem','Agendamento confirmado','Reserva confirmada, {nome}. ✅ {servico} com {barbeiro}, {horario}. Seu código é {codigo}. Recomendamos chegar cinco minutos antes; o café é cortesia da casa. ☕',[['🛍️ Ver produtos','loja'],['Voltar ao menu','menu']],460,460],
   ['loja','venda','Loja Dominus','Loja Dominus: produtos selecionados e utilizados em nossos atendimentos. O que você deseja adquirir?',[],700,560],
   ['pedido','venda','Pedido confirmado','Pedido {codigo} confirmado, {nome}. Total: {total}. A retirada poderá ser feita na barbearia ou combinada com nossa equipe. 🎁',[['Voltar ao menu','menu']],920,560],
   ['clube','pergunta','Clube Dominus','Clube Dominus: assinatura com 4 créditos na adesão (cada um abate até R$ 45 em um agendamento), prioridade na agenda e desconto fora de pico. Você possui {creditos} crédito(s).',[],460,700],
   ['indicacao','mensagem','Indicação','Seu código de indicação é {codigo}. Seu convidado recebe 15% no primeiro agendamento e, após a confirmação, você recebe 1 crédito (válido até R$ 45). 🎁',[['Voltar ao menu','menu']],700,700],
   ['avaliacao','pergunta','Avaliação','Como avalia seu último atendimento, {nome}? Selecione uma nota:',[],920,700],
   ['gerente','humano','Gerente acionado','Pedimos desculpas pelo inconveniente, {nome}. Acionei o gerente responsável, que dará continuidade ao atendimento. 🙏',[['Voltar ao menu','menu']],1140,700],
   ['humano','humano','Falar com humano','Perfeito, {nome}. Nossa equipe foi acionada e um atendente dará continuidade em instantes. 🙋',[['Voltar ao menu','menu']],240,460],
   ['promo','mensagem','Promoção do dia','Condição especial do dia: Combo Corte + Barba com preço diferenciado. Deseja aproveitar?',[['Agendar o combo','agendar'],['Agora não','menu']],240,80],
  ];
  $st=$p->prepare('INSERT INTO flow_nodes(slug,type,title,message,options,x,y,passes,clicks) VALUES(?,?,?,?,?,?,?,?,?)');
  $demoPass=['inicio'=>412,'boasvindas'=>398,'menu'=>390,'agendar'=>260,'barbeiro'=>238,'dia'=>220,'horario'=>205,'confirmar'=>180,'confirmado'=>171,'loja'=>96,'pedido'=>41,'clube'=>58,'humano'=>22];
  foreach($nodes as $n)$st->execute([$n[0],$n[1],$n[2],$n[3],json_encode($n[4],JSON_UNESCAPED_UNICODE),$n[5],$n[6],$demoPass[$n[0]]??12,'{}']);
 }
}
