<?php
namespace Dominus\Models;
use PDO;
class Db {
 public static function pdo(): PDO {
  static $pdo=null; if($pdo) return $pdo;
  $path=getenv('DOMINUS_DB') ?: dirname(__DIR__,2).'/database/dominus.sqlite';
  @mkdir(dirname($path),0775,true);
  $pdo=new PDO('sqlite:'.$path,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
  $pdo->exec('PRAGMA journal_mode=WAL; PRAGMA foreign_keys=ON;');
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
           ['appointments','credit_used','INTEGER DEFAULT 0'],['appointments','referral_code','TEXT'],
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
   foreach([[1,'Corte Dominus',45,40,'Degradê ou social, acabamento na navalha e finalização premium.'],[2,'Barba Ritual',35,30,'Toalha quente, navalha, óleo e balm Dominus.'],[3,'Combo Corte + Barba',70,70,'O ritual completo. Economize R$ 10.'],[4,'Pigmentação',55,50,'Cobertura natural de falhas.'],[5,'Sobrancelha',20,15,'Desenho e alinhamento.'],[6,'Corte Infantil',35,35,'Paciência e estilo para os pequenos.']] as $r)$s->execute($r);
   $b=$p->prepare('INSERT INTO barbers VALUES(?,?,?,?)');
   foreach([[1,'Rafael “Navalha”','Degradê e freestyle',4.9],[2,'Thiago Santos','Barba ritual e social',4.8],[3,'Lucas Ferreira','Pigmentação e infantil',4.9]] as $r)$b->execute($r);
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
    [1,'degrade','Degradê (Fade)','Laterais em degradê marcado e topo curto texturizado. O queridinho da casa.',50,45,'alta','curto','moderno,curto','degrade.webp',142],
    [2,'social','Social','Clássico repartido ao lado, alinhado pra qualquer ocasião.',45,40,'media','medio','classico,medio','social.webp',98],
    [3,'americano','Americano','Topo médio penteado e laterais baixas, visual limpo e versátil.',45,40,'baixa','medio','classico,medio','americano.webp',76],
    [4,'militar','Militar','Bem curto e uniforme, postura firme e zero trabalho.',40,30,'baixa','curto','classico,curto','militar.webp',54],
    [5,'undercut','Undercut','Topo longo desconectado das laterais raspadas. Presença forte.',55,50,'alta','longo','moderno,longo','undercut.webp',88],
    [6,'pompadour','Pompadour','Topete volumoso pra trás, elegância de outro nível.',60,55,'alta','longo','classico,longo','pompadour.webp',67],
    [7,'mullet','Mullet','Curto na frente, longo atrás. Atitude pura.',55,50,'media','longo','moderno,longo','mullet.webp',61],
    [8,'buzz-cut','Buzz Cut','Raspado uniforme na máquina. Prático e marcante.',35,25,'baixa','curto','moderno,curto','buzz-cut.webp',73],
    [9,'moicano','Moicano','Faixa central levantada e laterais raspadas. Pra quem não passa despercebido.',55,50,'alta','medio','moderno,medio','moicano.webp',39],
    [10,'samurai','Samurai (Coque Alto)','Cabelo longo preso no coque alto, laterais baixas e alinhadas.',60,55,'media','longo','moderno,longo','samurai.webp',44],
    [11,'surfista','Surfista','Médio-longo ondulado e solto, cara de praia o ano inteiro.',50,45,'baixa','longo','moderno,longo','surfista.webp',58],
    [12,'taper-fade','Taper Fade','Degradê suave nas têmporas e na nuca, topo com ondas.',50,45,'media','medio','moderno,medio','taper-fade.webp',121],
    [13,'razor-part','Razor Part','Risco raspado lateral bem marcado e topo penteado pro lado.',55,50,'media','medio','moderno,medio','razor-part.webp',82],
    [14,'texturizado','Texturizado Moderno','Topo texturizado bagunçado com franja curta e degradê baixo.',50,45,'media','medio','moderno,medio','texturizado.webp',95],
    [15,'jaca','Jaca (Franja Destacada)','Franja reta destacada na testa e laterais baixas. Estilo de rua premium.',45,40,'media','curto','moderno,curto','jaca.webp',69],
   ] as $r)$ct->execute($r);
  }
  // F1: corrige nome com barras em banco já existente + tratamento "tu" consistente
  $p->exec("UPDATE barbers SET name='Rafael “Navalha”' WHERE name LIKE 'Rafael%Navalha%'");
  foreach([['você','tu'],['Você','Tu'],['seu jeito','teu jeito'],['Seu código','Teu código'],
           ['seu último','teu último'],['com tu','contigo'],['Seu amigo','Teu amigo']] as [$a,$b]){
   $p->prepare('UPDATE flow_nodes SET message=REPLACE(message,?,?)')->execute([$a,$b]); }
  $p->exec("UPDATE flow_nodes SET message='Clube Dominus: assinatura com 4 créditos na adesão (cada um abate até R$ 45 num agendamento), prioridade na agenda e desconto fora de pico. Tu tem {creditos} crédito(s).' WHERE slug='clube'");
  $p->exec("UPDATE flow_nodes SET message='Teu código de indicação é {codigo}. Teu amigo ganha 15% no primeiro agendamento e, quando ele fechar, tu ganha 1 crédito (vale até R$ 45). Compartilha aí! 🎁' WHERE slug='indicacao'");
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
     ->execute(["E aí, {nome}, beleza? 👋 Como é que eu posso te ajudar hoje? Ah, e aqui a gente atende crianças neurodivergentes 🧩 — equipe treinada, no ritmo da criança e com horário calmo.","E aí, {nome}, beleza? 👋 Como é que eu posso te ajudar hoje?"]);
   $p->prepare("UPDATE flow_nodes SET message=? WHERE slug='boasvindas' AND message=?")
     ->execute(["Fala, {nome}! Eu sou o Dom, da Barbearia Dominus. ✂️ Como posso te deixar no estilo hoje? Aqui todo mundo é bem-vindo: atendemos crianças neurodivergentes 🧩, com equipe treinada, no ritmo da criança e horário calmo.","Fala, {nome}! Eu sou o Dom, da Barbearia Dominus. ✂️ Como posso te deixar no estilo hoje?"]);
   $row=$p->query("SELECT options FROM flow_nodes WHERE slug='saudacao'")->fetchColumn();
   $opts=json_decode((string)$row,true)?:[];
   if(!in_array('acessibilidade',array_column($opts,1),true)){
    array_splice($opts,max(0,count($opts)-1),0,[['🧩 Atendimento neurodivergente','acessibilidade']]);
    $p->prepare("UPDATE flow_nodes SET options=? WHERE slug='saudacao'")
      ->execute([json_encode($opts,JSON_UNESCAPED_UNICODE)]); }
   $p->prepare("INSERT OR REPLACE INTO meta(key,value) VALUES('seed_version','5')")->execute(); }
 }
 public static function seedTeiaGrande(PDO $p): void {
  if((int)$p->query('SELECT COUNT(*) FROM drinks')->fetchColumn()===0){
   $d=$p->prepare('INSERT INTO drinks VALUES(?,?,?,?,?,?,?)');
   foreach([
    [1,'Café passado',0,99,'Café da casa, por conta da Dominus pra quem agenda.','☕','quente'],
    [2,'Cappuccino',9.9,30,'Cremoso, com canela por cima.','☕','quente'],
    [3,'Suco natural',8.9,24,'Laranja ou maracujá, feito na hora.','🧃','frio'],
    [4,'Água mineral sem gás',4.9,48,'Garrafa 500ml gelada.','💧','frio'],
    [5,'Água com gás',5.9,36,'Garrafa 500ml, bem gelada.','🫧','frio'],
    [6,'Energético',12.9,20,'Lata 269ml pra acordar pro corte.','⚡','frio'],
    [7,'Cerveja long neck',11.9,24,'Gelada, pra maior de 18 relaxar na espera.','🍺','alcool'],
    [8,'Cerveja sem álcool',9.9,18,'O sabor da cerveja, zero álcool.','🍻','frio'],
   ] as $r)$d->execute($r); }
  $nodes=[
   ['saudacao','conversa','Saudação','E aí, {nome}, beleza? 👋 Como é que eu posso te ajudar hoje? Ah, e aqui a gente atende crianças neurodivergentes 🧩 — equipe treinada, no ritmo da criança e com horário calmo.',[['📅 Agendar horário','agendar'],['✂️ Catálogo de cortes','cortes'],['🥤 Bebidas da casa','bebidas'],['🧩 Atendimento neurodivergente','acessibilidade'],['Ver menu','menu']],60,860],
   ['horarios-livres','pergunta','Tem horário?','Temos sim, {nome}! Quer que eu te mande o catálogo de cortes ou já escolhe o serviço que eu mostro os horários livres de verdade?',[['✂️ Manda o catálogo','cortes'],['📅 Agendar direto','agendar'],['🤔 Quiz do corte','quiz'],['Ver menu','menu']],300,860],
   ['catalogo-oferta','mensagem','Oferta do catálogo','Te mando o catálogo completinho, {nome}: 15 cortes com foto, preço e tempo. Escolhe um que eu já agendo com ele. ✂️',[['✂️ Ver os 15 cortes','cortes'],['🤔 Não sei, faz o quiz','quiz'],['Ver menu','menu']],540,860],
   ['bebidas','pergunta','Bebidas da casa','Temos sim, {nome}! ☕ Café, suco, água com e sem gás, energético, cappuccino e cerveja com e sem álcool. Quer que eu te mande o cardápio com os preços?',[['🥤 Manda o cardápio','bebidas_cardapio'],['📅 Agendar horário','agendar'],['Ver menu','menu']],780,860],
   ['bebidas-cardapio','venda','Cardápio de bebidas','Cardápio da Dominus, {nome}: escolhe que eu deixo anotado pra tua visita e tu paga na casa. 🥤',[],1020,860],
   ['bebida-anotada','venda','Bebida anotada','Anotado, {nome}! 🥤 {bebida} te esperando na visita. Paga na casa, sem pressa.',[['📅 Agendar horário','agendar'],['🥤 Outra bebida','bebidas_cardapio'],['Ver menu','menu']],1260,860],
   ['acessibilidade','acessibilidade','Acessibilidade 🧩','Aqui todo mundo é bem-vindo, {nome}. 🧩 Nossa equipe tem treinamento para atender crianças neurodivergentes e clientes com necessidades sensoriais: atendimento no ritmo da criança, sem pressa, com pausa quando precisar e ambiente mais tranquilo nos horários calmos.',[['💙 Como é o atendimento?','crianca_neuro'],['🌿 Horário calmo','horario_calmo'],['📅 Agendar','agendar'],['Ver menu','menu']],60,1060],
   ['crianca-neuro','acessibilidade','Criança neurodivergente','Pode trazer sem medo, {nome}. 💙 A gente conversa antes, mostra as ferramentas, deixa a criança tocar e se acostumar, e só começa quando ela estiver confortável. Se precisar parar no meio, para — sem estresse e sem cobrança extra pelo tempo.',[['📅 Agendar com calma','agendar'],['🌿 Horário calmo','horario_calmo'],['🙋 Falar com humano','humano'],['Ver menu','menu']],300,1060],
   ['horario-calmo','acessibilidade','Horário calmo','Horário calmo é de manhã cedo ou no começo da tarde, {nome}, com a casa mais vazia e menos barulho. 🌿 Quer que eu já agende num desses?', [['📅 Agendar','agendar'],['Ver menu','menu']],540,1060],
   ['lembrete','pergunta','Lembrete da vaga','Posso sim, {nome}! 🔔 Eu te mando uma mensagem quando estiver faltando pouco pra tua vaga. Com quanta antecedência tu quer o aviso?',[['🔔 30 min antes','lembrete:30'],['🔔 1 hora antes','lembrete:60'],['🔔 2 horas antes','lembrete:120'],['Ver menu','menu']],780,1060],
   ['lembrete-confirmado','mensagem','Lembrete confirmado','Pode deixar comigo, {nome}! ✅ Lembrete registrado: eu te aviso {antecedencia} antes do teu horário. (Na demonstração o aviso fica registrado no sistema e aparece aqui quando tu voltar; em produção ele vai por WhatsApp.)',[['📅 Agendar horário','agendar'],['Ver menu','menu']],1020,1060],
   ['pagamento','pergunta','Pagamento','Aceitamos Pix, cartão de crédito e débito e dinheiro, {nome}. 💳 Paga na casa, depois do corte — sem taxa escondida.',[['📅 Agendar','agendar'],['Ver menu','menu']],1260,1060],
   ['estacionamento','conversa','Estacionamento','Tem estacionamento no local, {nome}. 🚗 Chega 5 min antes que a gente te recebe com café.',[['📅 Agendar','agendar'],['Ver menu','menu']],60,1260],
   ['wifi','conversa','Wi-Fi','Tem Wi-Fi liberado na casa, {nome}. 📶 A senha fica no balcão e eu te passo na chegada.',[['Ver menu','menu']],300,1260],
   ['acompanhante','conversa','Acompanhante','Pode trazer acompanhante sim, {nome}. 🪑 Tem sala de espera com café, suco e cerveja gelada pra quem espera.',[['🥤 Ver bebidas','bebidas'],['📅 Agendar','agendar'],['Ver menu','menu']],540,1260],
   ['atraso','conversa','Atraso','Atrasou um pouquinho? Sem pânico, {nome}. ⏰ Avisa aqui que a gente segura tua vaga por até 10 minutos; passou disso, remarco contigo sem custo.',[['🗓️ Remarcar','remarcar_menu'],['Ver menu','menu']],780,1260],
   ['primeira-vez','conversa','Primeira vez','Primeira vez na Dominus, {nome}? 💈 Chega 5 min antes, escolhe o corte no catálogo ou faz o quiz comigo, e o café de boas-vindas é por nossa conta.',[['🤔 Quiz do corte','quiz'],['✂️ Catálogo','cortes'],['📅 Agendar','agendar']],1020,1260],
   ['alergia','acessibilidade','Alergia / pele sensível','Conta pra gente antes, {nome}: temos produtos hipoalergênicos e fazemos teste rápido na pele se tu quiser. 🌿 Tua segurança vem antes do estilo.',[['🙋 Falar com humano','humano'],['📅 Agendar','agendar'],['Ver menu','menu']],1260,1260],
   ['crianca-corte','pergunta','Corte infantil','Corte infantil é com paciência e estilo, {nome}: R$ 35, uns 35 min, e a criança escolhe o desenho do acabamento. 🧒 Equipe treinada também pra crianças neurodivergentes, no ritmo delas.',[['📅 Agendar infantil','agendar'],['💙 Atendimento neurodivergente','crianca_neuro'],['Ver menu','menu']],60,1460],
   ['fila-info','pergunta','Fila ao vivo','A fila da casa é ao vivo, {nome}: tu entra pelo site, acompanha tua posição e o tempo estimado, e quando faltar 1 a gente avisa. ⏳',[['📅 Prefiro agendar','agendar'],['Ver menu','menu']],300,1460],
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
   foreach([['Carlos M.',5,'Degradê absurdo, melhor da região.','degrade.webp','Degradê (Fade)'],
    ['Rafael T.',5,'Clube vale cada centavo.','taper-fade.webp','Taper Fade'],
    ['André L.',5,'Social alinhado, atendimento nota mil.','social.webp','Social'],
    ['Victor H.',4,'Pompadour ficou presença demais.','pompadour.webp','Pompadour'],
    ['Lucas P.',5,'Buzz prático e rápido.','buzz-cut.webp','Buzz Cut'],
    ['Gabriel S.',5,'Texturizado do jeito que pedi.','texturizado.webp','Texturizado Moderno']]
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
   ['inicio','gatilho','Início','',[],60,240],['boasvindas','mensagem','Boas-vindas','Fala, {nome}! Eu sou o Dom, da Barbearia Dominus. ✂️ Como posso te deixar no estilo hoje? Aqui todo mundo é bem-vindo: atendemos crianças neurodivergentes 🧩, com equipe treinada, no ritmo da criança e horário calmo.',[],240,240],
   ['menu','menu','Menu principal','Escolhe aí embaixo ou digita do teu jeito, tipo: "quero cortar sábado de manhã".',[['📅 Agendar horário','agendar'],['🛍️ Loja Dominus','loja'],['👑 Clube Dominus','clube'],['🎁 Indicar amigo','indicacao'],['🎁 Tenho código de indicação','indicacao_usar'],['🗓️ Cancelar/remarcar','cancelar_menu'],['⭐ Avaliar meu corte','avaliacao'],['🥤 Bebidas da casa','bebidas'],['🧩 Acessibilidade','acessibilidade'],['🔔 Lembrete da vaga','lembrete'],['🙋 Falar com humano','humano']],460,240],
   ['agendar','agendamento','Agendar: serviço','Qual serviço vai ser, {nome}?',[],700,80],
   ['barbeiro','agendamento','Agendar: barbeiro','Com quem tu quer cortar?',[],920,80],
   ['dia','agendamento','Agendar: dia','Qual dia fica melhor?',[],1140,80],
   ['horario','condicao','Agendar: horário','Horários livres de verdade para {barbeiro}:',[],1360,80],
   ['lotado','condicao','Horário lotado','Esse dia lotou, {nome}. Quer entrar na fila de espera? Te aviso se abrir vaga.',[['Entrar na fila','fila'],['Escolher outro dia','dia']],1360,300],
   ['fila','mensagem','Fila de espera','Pronto! Tu tá na fila. Se abrir vaga, eu te chamo aqui. ⏳',[['Voltar ao menu','menu']],1140,300],
   ['combo','pergunta','Combo sugerido','Só o corte? Por mais um pouquinho o Combo Corte + Barba sai com desconto e tu sai outro homem. Topa?',[],920,300],
   ['confirmar','agendamento','Confirmar agendamento','Confere comigo, {nome}: {servico} com {barbeiro}, {horario}. Posso fechar?',[],700,300],
   ['confirmado','mensagem','Agendamento confirmado','Fechado, {nome}! ✅ {servico} com {barbeiro}, {horario}. Teu código é {codigo}. Chega 5 min antes que o café é por nossa conta. ☕',[['🛍️ Ver produtos','loja'],['Voltar ao menu','menu']],460,460],
   ['loja','venda','Loja Dominus','Loja Dominus: produtos que a gente usa aqui na cadeira. O que tu quer levar?',[],700,560],
   ['pedido','venda','Pedido fechado','Pedido {codigo} fechado, {nome}! Total {total}. Retira aqui na barbearia ou a gente combina a entrega. 🎁',[['Voltar ao menu','menu']],920,560],
   ['clube','pergunta','Clube Dominus','Clube Dominus: assinatura com 4 créditos na adesão (cada um abate até R$ 45 num agendamento), prioridade na agenda e desconto fora de pico. Tu tem {creditos} crédito(s).',[],460,700],
   ['indicacao','mensagem','Indicação','Teu código de indicação é {codigo}. Teu amigo ganha 15% no primeiro agendamento e, quando ele fechar, tu ganha 1 crédito (vale até R$ 45). Compartilha aí! 🎁',[['Voltar ao menu','menu']],700,700],
   ['avaliacao','pergunta','Avaliação','Como foi teu último corte, {nome}? Manda a nota:',[],920,700],
   ['gerente','humano','Gerente acionado','Poxa, {nome}, desculpa por isso. Já chamei o gerente aqui na conversa e ele vai resolver contigo. 🙏',[['Voltar ao menu','menu']],1140,700],
   ['humano','humano','Falar com humano','Beleza, {nome}! Já avisei a equipe. Um humano continua daqui em instantes. 🙋',[['Voltar ao menu','menu']],240,460],
   ['promo','mensagem','Promoção do dia','🔥 Promo do dia: Combo Corte + Barba com preço especial hoje. Quer aproveitar?',[['Quero o combo','agendar'],['Agora não','menu']],240,80],
  ];
  $st=$p->prepare('INSERT INTO flow_nodes(slug,type,title,message,options,x,y,passes,clicks) VALUES(?,?,?,?,?,?,?,?,?)');
  $demoPass=['inicio'=>412,'boasvindas'=>398,'menu'=>390,'agendar'=>260,'barbeiro'=>238,'dia'=>220,'horario'=>205,'confirmar'=>180,'confirmado'=>171,'loja'=>96,'pedido'=>41,'clube'=>58,'humano'=>22];
  foreach($nodes as $n)$st->execute([$n[0],$n[1],$n[2],$n[3],json_encode($n[4],JSON_UNESCAPED_UNICODE),$n[5],$n[6],$demoPass[$n[0]]??12,'{}']);
 }
}
