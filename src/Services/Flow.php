<?php
namespace Dominus\Services;
use Dominus\Models\Db; use PDO;
class Flow {
 public const MAX_BOOKING_DAYS=30;
 private PDO $p; public array $visited=[];
 function __construct(){ $this->p=Db::pdo(); }
 function node(string $slug): array { $s=$this->p->prepare('SELECT * FROM flow_nodes WHERE slug=?');$s->execute([$slug]);$n=$s->fetch(); if(!$n) throw new \Exception("bloco $slug"); $n['options']=json_decode($n['options'],true)?:[]; return $n; }
 function hit(string $slug,string $click=''): void { $this->visited[]=$slug; $this->p->prepare('UPDATE flow_nodes SET passes=passes+1 WHERE slug=?')->execute([$slug]);
  if($click!==''){ $n=$this->node($slug); $c=json_decode($n['clicks'],true)?:[]; $c[$click]=($c[$click]??0)+1; $this->p->prepare('UPDATE flow_nodes SET clicks=? WHERE slug=?')->execute([json_encode($c,JSON_UNESCAPED_UNICODE),$slug]); } }
 function render(string $msg,array $st): string { $map=['{nome}'=>$st['name']??'cliente Dominus','{servico}'=>$st['service_name']??'','{barbeiro}'=>$st['barber_name']??'','{horario}'=>$st['when']??'','{codigo}'=>$st['code']??'','{total}'=>isset($st['total'])?'R$ '.number_format($st['total'],2,',','.'):'','{creditos}'=>($vc=$this->verifiedClient($st))?(int)$vc['credits']:0,'{bebida}'=>$st['drink_name']??'','{antecedencia}'=>$st['reminder_label']??''];
  return strtr($msg,$map); }
 function say(string $slug,array $st): string { $n=$this->node($slug); $this->hit($slug); return $this->render($n['message'],$st); }
 /* Boas-vindas só na abertura/primeiro contato. Se a conversa já começou
    (apresentação feita, nome/WhatsApp pedidos ou qualquer etapa além do
    início), a resposta vai direto ao assunto, sem repetir "bem-vindo" —
    inclusive quando o texto vem de um bloco da Teia já semeado no banco. */
 private function conversationStarted(array $st,string $step): bool {
  return !empty($st['intro_done'])||!empty($st['intro'])||!empty($st['name'])
   ||!in_array($step,['','start'],true); }
 private function directAnswer(string $msg,array $st,string $step): string {
  if(!$this->conversationStarted($st,$step)) return $msg;
  $msg=(string)preg_replace('/^Seja muito bem-vind[oa] à Dominus, [^.]+\. Todos são bem-vindos aqui\. /u','Temos sim. ',$msg);
  $msg=(string)preg_replace('/^Todos são bem-vindos à Dominus, [^.]+\. /u','',$msg);
  $msg=(string)preg_replace('/^Aqui todo mundo é bem-vind[oa], [^.]+\. /u','',$msg);
  return $msg; }
 function opts(string $slug): array { $o=array_map(fn($o)=>['label'=>$o[0],'value'=>$o[1]],$this->node($slug)['options']);
  if($slug==='menu'){ $vals=array_column($o,'value');
   if(!in_array('cortes',$vals)) array_splice($o,1,0,[['label'=>'✂️ Catálogo de cortes','value'=>'cortes'],['label'=>'🤔 Não sei qual corte (quiz)','value'=>'quiz']]);
   if(!in_array('indicacao_usar',$vals)) $o[]=['label'=>'🎁 Tenho código de indicação','value'=>'indicacao_usar'];
   if(!in_array('cancelar_menu',$vals)) $o[]=['label'=>'🗓️ Cancelar/remarcar','value'=>'cancelar_menu'];
   if(!in_array('bebidas',$vals)) $o[]=['label'=>'🥤 Bebidas da casa','value'=>'bebidas'];
   if(!in_array('acessibilidade',$vals)) $o[]=['label'=>'🧩 Acessibilidade','value'=>'acessibilidade'];
   if(!in_array('lembrete',$vals)) $o[]=['label'=>'🔔 Lembrete da vaga','value'=>'lembrete']; }
  return $o; }
 public static function normalizeText(string $t): string { return trim(preg_replace('/\s+/',' ',strtr(mb_strtolower($t),['á'=>'a','à'=>'a','â'=>'a','ã'=>'a','é'=>'e','ê'=>'e','í'=>'i','ó'=>'o','ô'=>'o','õ'=>'o','ú'=>'u','ç'=>'c']))); }
 function customNodeFor(string $txt): ?array { $norm=self::normalizeText($txt);
  foreach($this->p->query("SELECT * FROM flow_nodes WHERE custom=1 AND COALESCE(keywords,'')<>'' ORDER BY slug")->fetchAll() as $n){
   foreach(array_filter(array_map('trim',explode(',',(string)$n['keywords']))) as $kw){
    $k=self::normalizeText($kw);
    // gatilho curto demais ('a', 'oi') ou dentro de outra palavra não captura a conversa
    if(mb_strlen($k)>=4&&preg_match('/(?<![a-z0-9])'.preg_quote($k,'/').'(?![a-z0-9])/u',$norm)){
     $n['options']=json_decode($n['options'],true)?:[]; return $n; } } }
  return null; }
 function services(): array { return $this->p->query('SELECT * FROM services')->fetchAll(); }
 function barbers(): array { return $this->p->query('SELECT * FROM barbers')->fetchAll(); }
 function products(): array { return $this->p->query('SELECT * FROM products')->fetchAll(); }
 function drinks(): array { return $this->p->query('SELECT * FROM drinks ORDER BY category,id')->fetchAll(); }
 function drinkOpts(): array { $o=[];
  foreach($this->drinks() as $d){ if((int)$d['stock']>0)
   $o[]=['label'=>$d['emoji'].' '.$d['name'].' — '.((float)$d['price']>0?'R$ '.number_format($d['price'],2,',','.'):'cortesia da casa'),'value'=>'drink:'.$d['id']]; }
  $o[]=['label'=>'Voltar ao menu','value'=>'menu']; return $o; }
 function reminderLabel(int $min): string { return $min>=1440?'1 dia':($min>=60?($min/60).' hora'.($min>60?'s':''):$min.' min'); }
 function nextAppointment(string $phone): ?array {
  $q=$this->p->prepare("SELECT * FROM appointments WHERE phone=? AND status='confirmado' AND date>=? ORDER BY date,time LIMIT 1");
  $q->execute([$phone,Extras::todayRecife()]); return $q->fetch()?:null; }
 function cuts(): array { return $this->p->query('SELECT * FROM cuts ORDER BY popularity DESC')->fetchAll(); }
 function cutBySlug(string $slug): ?array { $q=$this->p->prepare('SELECT * FROM cuts WHERE slug=?');$q->execute([$slug]);return $q->fetch()?:null; }
 function findCut(string $txt): ?array { $t=strtr(mb_strtolower($txt),['á'=>'a','à'=>'a','â'=>'a','ã'=>'a','é'=>'e','ê'=>'e','í'=>'i','ó'=>'o','ô'=>'o','õ'=>'o','ú'=>'u','ç'=>'c']);
  $aliases=['taper'=>'taper-fade','razor'=>'razor-part','buzz'=>'buzz-cut','texturizado'=>'texturizado','degrade'=>'degrade','fade'=>'degrade','social'=>'social','americano'=>'americano','militar'=>'militar','undercut'=>'undercut','pompadour'=>'pompadour','topete'=>'pompadour','mullet'=>'mullet','buzz'=>'buzz-cut','moicano'=>'moicano','mohawk'=>'moicano','samurai'=>'samurai','coque'=>'samurai','surfista'=>'surfista','taper'=>'taper-fade','razor'=>'razor-part','risco'=>'razor-part','texturizado'=>'texturizado','jaca'=>'jaca','franja'=>'jaca'];
  foreach($aliases as $a=>$slug) if(str_contains($t,$a)) return $this->cutBySlug($slug); return null; }
 function applyCut(array $st,array $cut): array { $st['cut_id']=(int)$cut['id'];$st['cut_name']=$cut['name'];$st['cut_slug']=$cut['slug'];
  $st['service_id']=1;$st['service_name']='Corte '.$cut['name'];$st['price']=(float)$cut['price']; return $st; }
 function quizRecommend(array $st): array { $score=[];
  foreach($this->cuts() as $c){ $sc=0; if($c['length']===$st['quiz_len'])$sc+=3; if($c['maintenance']===$st['quiz_maint'])$sc+=3;
   if(str_contains($c['tags'],$st['quiz_style']))$sc+=3; if($st['quiz_style']==='ousado'&&in_array($c['slug'],['moicano','mullet','samurai','jaca','undercut']))$sc+=3;
   $score[]=['cut'=>$c,'score'=>$sc]; }
  usort($score,fn($a,$b)=>$b['score']<=>$a['score']?:$b['cut']['popularity']<=>$a['cut']['popularity']); return $score; }
 function validDate(string $date): bool { $d=\DateTime::createFromFormat('Y-m-d',$date);
  $today=Extras::todayRecife();
  return $d&&$d->format('Y-m-d')===$date&&$date>=$today
   &&$date<=date('Y-m-d',strtotime($today.' +'.self::MAX_BOOKING_DAYS.' days'))&&(int)$d->format('w')!==0; }
 function durationFor(array $st): int {
  if(!empty($st['cut_id'])){ $q=$this->p->prepare('SELECT duration FROM cuts WHERE id=?');$q->execute([(int)$st['cut_id']]);
   if($d=$q->fetchColumn()) return (int)$d; }
  $q=$this->p->prepare('SELECT duration FROM services WHERE id=?');$q->execute([(int)($st['service_id']??1)]);
  return (int)($q->fetchColumn()?:40); }
 function freeTimes(int $barber,string $date,int $duration=40,int $excludeId=0): array {
  if(!$this->validDate($date)) return [];
  $all=['09:00','10:00','11:00','13:00','14:00','15:00','16:00','17:00','18:00','19:00'];
  if($date===date('Y-m-d')) $all=array_values(array_filter($all,fn($t)=>$t>date('H:i')));
  return array_values(array_filter($all,fn($t)=>!Extras::overlaps($this->p,$barber,$date,$t,$duration,$excludeId))); }
 /* Preço fechado com benefícios reais. Percentual: vale o maior (aniversário 20%,
    indicação 15%, retorno 15%); crédito abate até R$ 45 depois do desconto. */
 function priceQuote(array $st,string $time): array {
  $serviceId=(int)($st['service_id']??1);
  $sq=$this->p->prepare('SELECT price FROM services WHERE id=?');$sq->execute([$serviceId]);
  $base=(float)($sq->fetchColumn()?:45);
  if(!empty($st['cut_id'])){ $cq=$this->p->prepare('SELECT price FROM cuts WHERE id=?');$cq->execute([(int)$st['cut_id']]);
   if($v=$cq->fetchColumn()) $base=(float)$v; }
  $cli=$this->claimedClient($st); // benefícios pelo telefone informado na confirmação; dados sensíveis exigem confiança forte
  $club=$cli?(bool)$cli['club']:false;
  $dyn=Extras::dynamicPrice($base,$time,$club); $price=$dyn['price']; $labels=[];
  if($dyn['label']) $labels[]=$dyn['label'];
  $date=(string)($st['date']??date('Y-m-d')); $pct=0;$pctLabel='';$claims=[];
  if($cli&&($cli['birthday']??'')===date('m-d',strtotime($date))){
   $ref=date('Y',strtotime($date));
   if(!$this->claimed($st['phone'],'aniversario',$ref)){$pct=20;$pctLabel='🎂 aniversário −20%';$claims[]=['aniversario',$ref];} }
  if($cli&&!empty($cli['last_visit'])&&strtotime($cli['last_visit'])<strtotime($date.' -30 days')){
   if(!$this->claimed($st['phone'],'retorno',$cli['last_visit'])&&15>$pct){
    $pct=15;$pctLabel='💈 retorno +30 dias −15%';$claims=[['retorno',$cli['last_visit']]];} }
  if(!empty($st['referral_code'])&&15>$pct&&!$this->referralError($st,strtoupper((string)$st['referral_code']))){
   $pct=15;$pctLabel='🎁 indicação −15%';$claims=[]; }
  if($pct>0){ $price=round($price*(100-$pct)/100,2); $labels[]=$pctLabel; }
  $credit=0;
  if(!empty($st['use_credit'])){
   $have=$cli?(int)$cli['credits']:0; // $st['credits'] do navegador nunca é fonte
   if($have>0){ $credit=min(45.0,$price); $price=round($price-$credit,2);
    $labels[]='👑 1 crédito −R$ '.number_format($credit,2,',','.'); } }
  return ['base'=>$base,'price'=>$price,'labels'=>$labels,'claims'=>$claims,
   'credit'=>$credit,'pct'=>$pct,'client'=>$cli]; }
 private function claimed(string $phone,string $kind,string $ref): bool {
  $q=$this->p->prepare('SELECT COUNT(*) FROM benefit_claims WHERE phone=? AND kind=? AND ref=?');
  $q->execute([$phone,$kind,$ref]); return (int)$q->fetchColumn()>0; }
 function clientByPhone(string $phone): ?array { $s=$this->p->prepare('SELECT * FROM clients WHERE phone=?');$s->execute([$phone]);return $s->fetch()?:null; }
 function normalizePhone(string $raw): string { $ph=preg_replace('/\D/','',$raw);
  if(strlen($ph)>=12&&str_starts_with($ph,'55')) $ph=substr($ph,2); return $ph; }
 public function isVerified(array $st): bool {
  $phone=$this->normalizePhone((string)($st['phone']??''));
  if($phone===''||($st['verified_phone']??'')!==$phone||empty($st['verified_token'])) return false;
  $q=$this->p->prepare('SELECT token_hash,token_expires_at FROM phone_verifications WHERE phone=?');
  $q->execute([$phone]); $r=$q->fetch();
  return $r&&$r['token_hash']&&hash_equals($r['token_hash'],hash('sha256',(string)$st['verified_token']))
   &&strtotime($r['token_expires_at'])>time(); }
 function verifiedClient(array $st): ?array {
  return $this->isVerified($st)?$this->clientByPhone($this->normalizePhone((string)$st['phone'])):null; }
 /* Telefone informado na conversa (sem código): serve para confirmar reserva
    e benefícios da própria reserva, mas NÃO expõe histórico, avisos, saldo
    ou próximo agendamento. Confiança forte só com código do agendamento +
    telefone correspondente (cancelar/remarcar) ou cadastro novo da sessão. */
 function claimedClient(array $st): ?array {
  $phone=$this->normalizePhone((string)($st['phone']??''));
  return $phone!==''?$this->clientByPhone($phone):null; }
 private function validPhone(string $phone): bool {
  return (bool)preg_match('/^[1-9][0-9]9?[0-9]{8}$/',$phone)&&strlen($phone)>=10; }
 private function trustPhone(array $st): array {
  $phone=$this->normalizePhone((string)($st['phone']??''));
  $token=bin2hex(random_bytes(32));
  $this->p->prepare('INSERT INTO phone_verifications(phone,token_hash,token_expires_at) VALUES(?,?,?)
   ON CONFLICT(phone) DO UPDATE SET token_hash=excluded.token_hash,token_expires_at=excluded.token_expires_at,code_hash=NULL')
   ->execute([$phone,hash('sha256',$token),date('c',time()+86400)]);
  $st['phone']=$phone;$st['verified_phone']=$phone;$st['verified_token']=$token;
  return $st; }
 private function ensureClient(array $st): array {
  $phone=$this->normalizePhone((string)($st['phone']??''));
  if($phone===''||$this->clientByPhone($phone)) return $st;
  $code='DOM-'.strtoupper(substr(preg_replace('/[^a-z]/i','',$st['name']??'Cliente'),0,6));
  $this->p->prepare('INSERT OR IGNORE INTO clients(name,phone,referral_code,tags) VALUES(?,?,?,?)')
   ->execute([$st['name']??'Cliente',$phone,$code,'novo']);
  $prior=$this->p->prepare('SELECT (SELECT COUNT(*) FROM notifications WHERE phone=?)
   +(SELECT COUNT(*) FROM appointments WHERE phone=?)');
  $prior->execute([$phone,$phone]);
  return (int)$prior->fetchColumn()===0?$this->trustPhone($st):$st; }
 /* Sem código de verificação: informado o telefone, o fluxo segue direto.
    Cadastro novo ganha confiança da sessão; telefone já existente não expõe
    histórico/avisos/saldo só por ser digitado. */
 private function proceedAfterPhone(array $st,string $pending,array $prefix=[]): array {
  $st['phone']=$this->normalizePhone((string)($st['phone']??''));
  $st=$this->ensureClient($st);
  $st['pending_after_verify']=$pending;
  return $this->afterVerified($st,$prefix); }
 /* Ação que usa telefone: pede só o número quando ainda não informado.
    Sem código; a ação em si não revela dados sensíveis de terceiros. */
 private function requirePhone(array $st,string $pending,string $ask): ?array {
  if($this->validPhone($this->normalizePhone((string)($st['phone']??'')))) return null;
  $st['pending_after_verify']=$pending; $st['step']='phone';
  return $this->out([$ask],[],$st,'pensar'); }
 private function afterVerified(array $st,array $prefix=[]): array {
  $pending=$st['pending_after_verify']??'menu'; unset($st['pending_after_verify']);
  if($pending==='cancel') return $this->doCancel($st,(string)($st['pending_code']??''));
  if($pending==='reschedule') return $this->doRescheduleStart($st,(string)($st['pending_code']??''));
  if(in_array($pending,['club_join','club_use','indicacao','lembrete','fila'],true)) return $this->choice($st,$pending,'menu');
  if(str_starts_with($pending,'lembrete:')) return $this->choice($st,$pending,'menu');
  $msgs=$prefix;$phone=$st['phone'];
  $cli=null;
  if($this->isVerified($st)){
   $nt=$this->p->prepare('SELECT * FROM notifications WHERE phone=? AND seen=0 ORDER BY id');
   $nt->execute([$phone]);
   foreach($nt->fetchAll() as $n){ $msgs[]=$n['message'];
    $this->p->prepare('UPDATE notifications SET seen=1 WHERE id=?')->execute([$n['id']]); }
   $cli=$this->clientByPhone($phone); }
  if($cli){ $st['name']=$cli['name'];
   $bname=''; foreach($this->barbers() as $b) if($b['id']==$cli['barber_id'])$bname=$b['name'];
   $lvl=Extras::level((int)($cli['club_points']??0));
   $msgs[]='Te reconheci, '.$st['name'].'! 👑 Último serviço: '.$cli['last_service'].' com '.$bname
    .'. Clube '.$lvl['icon'].' '.$lvl['name'].' ('.$lvl['points'].' pts).';
   if(($cli['birthday']??'')===date('m-d')) $msgs[]='🎂 Feliz aniversário. Em agendamentos para hoje, você recebe 20% de desconto aplicado ao valor.';
   elseif(!empty($cli['last_visit'])&&strtotime($cli['last_visit'])<strtotime('-30 days'))
    $msgs[]='Sentimos sua falta. Como já se passaram mais de 30 dias, seu próximo agendamento contará com 15% de desconto de retorno. ✂️';
   if(!empty($cli['last_cut_slug'])&&empty($st['cut_id'])){
    $usual=$this->cutBySlug($cli['last_cut_slug']);
    if($usual){ $st['step']='menu';
     return $this->out(array_merge($msgs,['Teu corte de sempre é '.$usual['name'].'. Repete ele ou varia hoje?']),
      [['✂️ Repetir '.$usual['name'],'cut:'.$usual['slug']],['Ver catálogo','cortes'],['Menu','menu']],$st,'joinha'); } } }
  if(!empty($st['cut_id'])){ $st['step']='barber';
   $msgs[]='Você selecionou '.$st['cut_name'].'. ✂️ '.$this->say('barbeiro',$st);
   return $this->out($msgs,$this->barberOpts(),$st,'apontar'); }
  $msgs[]=$this->say('promo',$st); $st['step']='menu';
  return $this->out($msgs,$this->opts('menu'),$st,'acenar'); }
 private function doCancel(array $st,string $code): array {
  $aq=$this->p->prepare("SELECT * FROM appointments WHERE code=? AND status='confirmado'");
  $aq->execute([$code]);$appt=$aq->fetch();
  if(!$appt){ $st['step']='menu';
   return $this->out(['Não localizei agendamento ativo com esse código. Poderia conferir e informar novamente?'],$this->opts('menu'),$st,'pensar'); }
  if($this->normalizePhone((string)($st['phone']??''))!==$this->normalizePhone((string)$appt['phone'])){
   $st['step']='menu';
   return $this->out(['Esse agendamento não corresponde ao telefone informado. Cancelamento recusado. 🔒'],
    $this->opts('menu'),$st,'pensar'); }
  $st=$this->trustPhone($st);
  $this->p->prepare("UPDATE appointments SET status='cancelado' WHERE id=?")->execute([$appt['id']]);
  $msgs=["Agendamento $code cancelado. Quando quiser, agenda de novo comigo. ✂️"];
  $notified=Extras::notifyWaitlist($this->p,(int)$appt['barber_id'],$appt['date'],$appt['time']);
  if($notified) $msgs[]='O horário liberado já foi comunicado a '.$notified['name'].', que estava na fila de espera. 🔔';
  unset($st['pending_code']); $st['step']='menu';
  return $this->out($msgs,$this->opts('menu'),$st,'joinha'); }
 private function doRescheduleStart(array $st,string $code): array {
  $aq=$this->p->prepare("SELECT a.*,COALESCE('Corte '||ct.name,s.name) sn,b.name bn FROM appointments a
   JOIN services s ON s.id=a.service_id LEFT JOIN cuts ct ON ct.id=a.cut_id JOIN barbers b ON b.id=a.barber_id
   WHERE a.code=? AND a.status='confirmado'");$aq->execute([$code]);$appt=$aq->fetch();
  if(!$appt){ $st['step']='menu';
   return $this->out(['Não localizei agendamento ativo com esse código. Poderia conferir e informar novamente?'],$this->opts('menu'),$st,'pensar'); }
  if($this->normalizePhone((string)($st['phone']??''))!==$this->normalizePhone((string)$appt['phone'])){
   $st['step']='menu';
   return $this->out(['Esse agendamento não corresponde ao telefone informado. Remarcação recusada. 🔒'],
    $this->opts('menu'),$st,'pensar'); }
  $st=$this->trustPhone($st);
  $st['reschedule_id']=(int)$appt['id'];$st['reschedule_code']=$code;
  $st['service_id']=(int)$appt['service_id'];$st['service_name']=$appt['sn'];
  $st['cut_id']=$appt['cut_id']?(int)$appt['cut_id']:null;
  $st['barber_id']=(int)$appt['barber_id'];$st['barber_name']=$appt['bn'];
  unset($st['date'],$st['time'],$st['pending_code']);
  $st['step']='day'; $opts=[];
  for($i=0;$i<7;$i++){ $d=strtotime("+$i days"); if(date('w',$d)==='0')continue;
   $opts[]=['label'=>ucfirst($this->weekday($d)).' '.date('d/m',$d),'value'=>'day:'.date('Y-m-d',$d)]; }
  return $this->out(['Achei: '.$appt['sn'].' com '.$appt['bn'].', '.date('d/m',strtotime($appt['date']))
   .' às '.$appt['time'].'. Para qual dia você deseja remarcar?'],$opts,$st,'apontar'); }


 /* Nome de verdade, não frase: 1–3 palavras só de letras (aceita "meu nome é
    X", "pode me chamar de X"). Frase/pedido ("me indique o melhor corte")
    retorna null e cai nas intenções, em vez de virar o nome do cliente. */
 private function extractName(string $input): ?string {
  $t=trim((string)preg_replace('/\s+/',' ',$input));
  $t=(string)preg_replace('/^(meu nome (é|e)|me chamo|sou (o|a)?|pode me chamar de|me chama de|chama de)\s+/iu','',$t);
  $t=trim($t," .!");
  if($t===''||mb_strlen($t)>30||preg_match('/[0-9?!.,;:\/\\\\@#]/',$t)) return null;
  $words=explode(' ',$t);
  if(count($words)>3) return null;
  $blocked=['me','indique','indica','indicar','melhor','corte','cortar','quero','agendar',
   'marcar','reservar','horario','barba','loja','clube','preco','quanto','qual','recomenda',
   'recomende','ajuda','oi','ola','bom','dia','boa','tarde','noite','obrigado','valeu',
   'cancelar','remarcar','fila','bebida','pix','pagamento','onde','quando','como','posso',
   'devo','chamar','voce','tu','nome','sim','nao','hoje','amanha','sabado','cabelo','estilo'];
  foreach($words as $i=>$w){
   if(!preg_match("/^\\p{L}[\\p{L}'-]*$/u",$w)) return null;
   if(mb_strlen($w)<2&&!($w==='e'&&$i>0)) return null;
   if(in_array(self::normalizeText($w),$blocked,true)) return null;
  }
  return mb_convert_case(mb_strtolower($t),MB_CASE_TITLE,'UTF-8');
 }


 /* ===== Teia máxima (19/12/2026): intenções, sinônimos e contexto =====
    O Dom é determinístico (sem IA externa): entende o máximo de formas de
    dizer a mesma coisa, guarda o contexto (criança, sensibilidade a barulho/
    toque etc.) e responde em tom formal de luxo, em qualquer etapa da
    conversa — inclusive quando esperava nome ou WhatsApp. */
 private function parseWhen(array $st,string $n): array {
  if(preg_match('/depois de amanha/',$n)) $st['date']=date('Y-m-d',strtotime('+2 days'));
  elseif(preg_match('/\bamanha\b/',$n)) $st['date']=date('Y-m-d',strtotime('+1 day'));
  elseif(preg_match('/\bhoje\b|\bagora\b/',$n)) $st['date']=date('Y-m-d');
  elseif(preg_match('/semana que vem|proxima semana/',$n)) $st['date']=date('Y-m-d',strtotime('+7 days'));
  else { $days=['segunda'=>1,'terca'=>2,'quarta'=>3,'quinta'=>4,'sexta'=>5,'sabado'=>6];
   foreach($days as $d=>$w) if(preg_match('/\b'.$d.'\b/',$n)){
    $diff=($w-(int)date('w')+7)%7; if($diff===0)$diff=7;
    $st['date']=date('Y-m-d',strtotime("+$diff days")); break; } }
  if(isset($st['date'])&&date('w',strtotime($st['date']))==='0')
   $st['date']=date('Y-m-d',strtotime($st['date'].' +1 day'));
  if(preg_match('/\bmanha\b|cedo|primeiro horario/',$n)) $st['pref']='manha';
  elseif(preg_match('/\btarde\b/',$n)) $st['pref']='tarde';
  elseif(preg_match('/\bnoite\b|fim do dia|ultimo horario/',$n)) $st['pref']='tarde';
  if(preg_match('/\b(?:as|a)\s*(\d{1,2})(?:h|:00)?\b/',$n,$m)){
   $h=(int)$m[1]; if($h>=9&&$h<=19&&$h!==12) $st['pref']=$h<12?'manha':'tarde'; }
  return $st; }
 private function childName(string $raw,string $n): ?string {
  $stop=['crianca','autista','neurodivergente','muito','bem','um','uma','o','a','de','anos','ano'];
  foreach(['/(?i:tenho) (?:o |a )?([A-ZÀ-Ú][a-zà-ú]+)/u','/(?i:meu filho) (?:se chama |é |e )?([A-ZÀ-Ú][a-zà-ú]+)/u',
           '/(?i:minha filha) (?:se chama |é |e )?([A-ZÀ-Ú][a-zà-ú]+)/u','/criança chamada ([A-ZÀ-Ú][a-zà-ú]+)/u',
           '/nome (?:dele|dela) é ([A-ZÀ-Ú][a-zà-ú]+)/u'] as $re)
   if(preg_match($re,$raw,$m)&&!in_array(self::normalizeText($m[1]),$stop,true)) return $m[1];
  return null; }
 private function sensoryContext(array $st,string $raw,string $n): array {
  $flags=[];
  if(preg_match('/barulho|ruido|maquina|secador|som alto|musica alta|nao suporta som|odeia som/',$n)) $flags[]='sensibilidade a barulho';
  if(preg_match('/tocando|toque|encostar|mao na cabeca|nao gosta que toque|nao suporta toque|contato fisico/',$n)) $flags[]='sensibilidade ao toque';
  if(preg_match('/muita gente|lotado|movimento|multidao|ambiente cheio/',$n)) $flags[]='prefere ambiente tranquilo';
  if(preg_match('/luz forte|claridade|iluminacao/',$n)) $flags[]='sensibilidade à luz';
  if(preg_match('/cheiro|perfume|fragrancia/',$n)) $flags[]='sensibilidade a cheiros';
  if(preg_match('/medo|chora|chorando|crise|agitado|nao deixa|foge|ansiedade|nervoso/',$n)) $flags[]='precisa de adaptação sem pressa';
  if(preg_match('/rotina|previsibilidade|mesmo barbeiro|sempre o mesmo/',$n)) $flags[]='prefere rotina e o mesmo barbeiro';
  if(preg_match('/espelho/',$n)) $flags[]='incômodo com espelho';
  if(preg_match('/\bcapa\b/',$n)) $flags[]='não aceita capa de corte';
  if(preg_match('/abafador|protetor auricular/',$n)) $flags[]='utiliza fone abafador';
  if(preg_match('/agua no cabelo|borrifador|molhar o cabelo/',$n)) $flags[]='incômodo com água no cabelo';
  if(preg_match('/cabelo no pescoco|cabelo na pele|fios no pescoco/',$n)) $flags[]='incômodo com fios no pescoço/pele';
  if(preg_match('/figuras|pictograma|comunicacao alternativa/',$n)) $flags[]='comunicação por figuras';
  if(preg_match('/\bcolo\b/',$n)) $flags[]='prefere o colo do responsável';
  if($flags) $st['sensory_notes']=implode('; ',$flags);
  if($cn=$this->childName($raw,$n)) $st['child_name']=$cn;
  return $st; }
 private function nodeOr(string $slug,string $fallback,array $st): string {
  try{ return $this->say($slug,$st); }catch(\Throwable $e){ return $this->render($fallback,$st); } }
 private function maxTeia(array $st,string $input,string $step): ?array {
  $n=self::normalizeText($input);
  $letters=preg_replace('/[^a-z]/','',$n);
  if($letters===''||preg_match('/^dom-[a-z0-9]+$/',$n)) return null;
  if(preg_match('/^[\d\s()+-]+$/',trim($input))) return null; // telefone/código: etapa decide
  $st=$this->sensoryContext($st,$input,$n);
  $child=preg_match('/crianca|filho|filha|infantil|bebe|menino|menina|pequeno|pequena/',$n);
  $neuro=preg_match('/neurodiverg|autis|tdah|defici|sindrome de down|sensorial|cadeirante|acessib|libras|surdo|cego|baixa visao|mobilidade/',$n);
  $sensory=!empty($st['sensory_notes']);
  $wantsTime=preg_match('/horario|agendar|marcar|reservar|vaga|atendimento|conseguir|quando|bom horario|melhor horario/',$n);
  /* --- base de conhecimento do Dom: intenções específicas antes do
     contexto genérico, para a resposta ser a do bloco certo da Teia --- */
  $baseTopics=[
   'formacao-equipe'=>['/certificad|especializad|curso de autismo|formacao da equipe|qualificac/',
    'Nossa equipe é treinada para o atendimento exclusivo e acolhedor de crianças neurodivergentes, {nome}, com respeito ao ritmo de cada criança. Não anunciamos certificações que não estejam documentadas; para detalhes sobre a formação da equipe, um atendente humano pode informar com precisão.'],
   'contencao-nao'=>['/segurar a cabeca|segurar a crianca|segurar ele|segurar ela|imobiliz|conter a crianca|contencao|a forca|forcar o corte|forcando/',
    'Não seguramos a cabeça, não imobilizamos e não forçamos o atendimento, {nome}. Se não houver estabilidade e segurança, interrompemos o procedimento, afastamos as ferramentas e combinamos uma alternativa, como pausa, visita de adaptação ou atendimento somente com a tesoura.'],
   'cortar-dormindo'=>['/dormindo|enquanto dorme|durante o sono|no sono|cochilando/',
    'Não realizamos o corte com a criança dormindo, {nome}. O atendimento exige condições seguras, participação adequada e a possibilidade de interromper a qualquer momento. Podemos reservar um horário exclusivo em que ela esteja acordada e confortável.'],
   'garantia-corte'=>['/garant(e|em|ia).*(cort|conclu|termin|quiet|ficar)|vai conseguir cortar|certeza que (ele|ela) (corta|consegue)/',
    'Não seria correto garantir a conclusão do corte, {nome}: cada criança reage de uma forma e pode ter dias diferentes. O que asseguramos é o plano de atendimento exclusivo, com apresentação das ferramentas, pausas combinadas e reagendamento sem estresse se não for o momento.'],
   'laudo-dispensado'=>['/laudo|precisa comprovar|comprovar o diagnostico|documento medico|atestado/',
    'Não exigimos laudo para conversar sobre as necessidades da criança, {nome}. Basta compartilhar as informações práticas que ajudam no atendimento, com privacidade e somente o necessário para organizar o atendimento exclusivo.'],
   'alergia-produto'=>['/alergia|alergico|alergica|reacao a produto|produto.*reacao/',
    'Informe nossa equipe, {nome}, qual produto ou componente causa reação. Dispomos de produtos hipoalergênicos e podemos realizar um teste rápido na pele; nenhum produto é aplicado sem essa confirmação prévia. Em caso de alergia importante, acionamos um atendente humano para avaliar o atendimento com segurança.'],
   'medo-espelho'=>['/espelho/',
    'Compreendo, {nome}. Registramos a preferência e posicionamos o atendimento de forma a reduzir o contato visual com o espelho, sem movimentos surpresa. No atendimento exclusivo, cada etapa é anunciada antes e pode ser pausada a qualquer momento.'],
   'capa-corte'=>['/\bcapa\b|tecido no pescoco/',
    'Sem problema, {nome}. Não forçamos o uso da capa: nossa equipe utiliza uma proteção alternativa tolerada pela criança e faz pausas para a limpeza dos fios. Registramos essa preferência para o atendimento exclusivo.'],
   'colo-responsavel'=>['/\bcolo\b/',
    'O responsável permanece ao lado durante todo o atendimento, {nome}. O corte no colo é avaliado pela equipe quanto à segurança da criança, do responsável e do profissional; sendo seguro, mantemos essa posição, e, caso contrário, utilizamos a cadeira com o responsável junto, segurando a mão da criança.'],
   'fone-abafador'=>['/abafador|protetor auricular|fone.*(barulho|ouvido)|abafar o som/',
    'Pode utilizar o fone abafador, {nome}, especialmente se a criança já estiver habituada a ele. Nossa equipe ajusta o atendimento à compatibilidade com o corte, faz pausas para reposicionar o fone e pode começar somente com a tesoura, em atendimento exclusivo.'],
   'medo-secador'=>['/secador/',
    'Não utilizamos o secador de surpresa, {nome}. Registramos a preferência e finalizamos sem secador sempre que o corte permitir, com cada etapa anunciada antes no atendimento exclusivo.'],
   'agua-cabelo'=>['/agua no cabelo|molhar.*cabelo|borrifador|lavar o cabelo|nao gosta de agua|medo de agua/',
    'Podemos realizar o atendimento sem lavagem e sem borrifador, {nome}, sempre que o corte permitir. Se for necessário umedecer minimamente, combinamos antes com a criança e com o responsável, sem surpresas.'],
   'cabelo-pescoco'=>['/cabelo no pescoco|cabelo na pele|fios no pescoco|fio no pescoco|cabelo caindo|pelos no pescoco/',
    'Compreendo, {nome}. Utilizamos proteção alternativa, fazemos pausas frequentes para a limpeza suave dos fios no pescoço e na pele, sempre anunciando o contato antes. Se desejar, traga uma camiseta extra para a troca ao final do atendimento exclusivo.'],
   'tdah'=>['/tdah|deficit de atencao|hiperativ/',
    'Todos são bem-vindos à Dominus, {nome}. Para crianças com TDAH, organizamos o atendimento exclusivo em etapas curtas e previsíveis, com pausas para movimentação, escolhas simples e o responsável ao lado, respeitando o ritmo de cada criança.'],
   'sindrome-down'=>['/sindrome de down|trissomia/',
    'Todos são bem-vindos à Dominus, {nome}. Atendemos crianças com síndrome de Down de forma individualizada: comunicação calma e clara, etapas anunciadas antes, responsável ao lado e pausas quando necessárias, sem presumir necessidades a partir do diagnóstico.'],
   'baixa-visao'=>['/baixa visao|deficiencia visual|\bcego\b|\bcega\b|nao enxerga|enxerga pouco/',
    'Todos são bem-vindos à Dominus, {nome}. Para clientes com baixa visão ou cegueira, oferecemos orientação verbal clara, aviso antes de cada toque e de cada ferramenta, apoio no deslocamento pela casa e acesso garantido ao cão-guia.'],
   'corte-incompleto'=>['/corte incompleto|ficar incompleto|nao terminar.*(paga|cobra)|pagar.*valor inteiro|valor inteiro|so um pouquinho hoje|cortar so um pouco/',
    'A segurança e o conforto vêm primeiro, {nome}. Se for necessário pausar ou encerrar antes da conclusão, não há cobrança adicional pelo tempo de adaptação, e nossa equipe alinha com transparência, antes de qualquer pagamento, o valor correspondente ao serviço efetivamente realizado. Podemos reagendar a continuidade sem estresse.'],
   'video-tablet'=>['/tablet|video durante|assistir.*durante|celular durante|desenho durante|youtube|video para (ele|ela|distrair)/',
    'Pode trazer o vídeo ou tablet familiar, {nome}, se esse recurso costuma ajudar. Nossa equipe posiciona o aparelho de forma segura, com volume baixo ou fone, e pausa o uso se ele interferir na segurança do procedimento.'],
   'comunicacao-figuras'=>['/figuras|pictograma|comunicacao alternativa|cartao de comunicacao|imagens para escolher|nao fala|nao verbal/',
    'Com certeza, {nome}. Tragam as figuras ou pictogramas que a criança já utiliza: apresentamos escolhas simples, combinamos os sinais de sim, não e pausa, e não exigimos fala nem contato visual durante o atendimento exclusivo.'],
   'visita-previa'=>['/visita previa|conhecer o ambiente|conhecer o barbeiro|so (para )?olhar antes|conhecer antes sem cortar|passar para conhecer/',
    'Será um prazer receber vocês para uma visita prévia, {nome}: a criança conhece o ambiente, a cadeira, o barbeiro e as ferramentas, sem compromisso de cortar no mesmo dia. Reservamos esse momento em atendimento exclusivo, com a casa tranquila.'],
  ];
  foreach($baseTopics as $slug=>[$re,$fallback])
   if(preg_match($re,$n)){ $st['step']='menu'; $st['access_context']=1;
    if($child){ $st['service_id']=6; $st['service_name']=$this->serviceName(6); }
    if(empty($st['pref'])) $st['pref']='manha';
    $msgs=[$this->directAnswer($this->nodeOr($slug,$fallback,$st),$st,$step)];
    if($wantsTime||(preg_match('/autis|neurodiverg/',$n)&&!in_array($slug,['tdah','sindrome-down','baixa-visao','formacao-equipe'],true)))
     $msgs[]='Também oferecemos atendimento exclusivo a crianças neurodivergentes 🧩, em horário reservado e sem pressa. Deseja que eu reserve esse horário?';
    return $this->out($msgs,
     [['📅 Agendar atendimento exclusivo','agendar'],['🧩 Acessibilidade','acessibilidade'],
      ['🙋 Falar com humano','humano'],['Ver menu','menu']],$st,'joinha'); }
  /* --- contexto rico: criança/neurodivergência/sensibilidade --- */
  if($neuro||($child&&$sensory)||preg_match('/horario (mais )?(tranquilo|vazio|reservado|exclusivo)|ambiente (mais )?tranquilo|sem movimento|menos movimento/',$n)){
   $st['access_context']=1; if($child){ $st['service_id']=6; $st['service_name']=$this->serviceName(6); }
   if(empty($st['pref'])) $st['pref']='manha';
   $who=!empty($st['child_name'])?'o '.$st['child_name']:'a criança';
   $msgs=[];
   $msgs[]=$this->conversationStarted($st,$step)
    ?'Temos sim'.(!empty($st['name'])?', '.$st['name']:'').'. 🧩 Nossa equipe é treinada para atender crianças neurodivergentes e clientes com necessidades sensoriais, com atendimento exclusivo e respeito ao ritmo de cada criança.'
    :'Seja muito bem-vindo à Dominus, '.($st['name']??'cliente Dominus').'. Todos são bem-vindos aqui. 🧩 Nossa equipe é treinada para atender crianças neurodivergentes e clientes com necessidades sensoriais, com atendimento exclusivo e respeito ao ritmo de cada criança.';
   $detail=[];
   if(str_contains($st['sensory_notes']??'','barulho'))
    $detail[]='quanto ao barulho, podemos começar somente com a tesoura, apresentar cada ferramenta antes e ligar a máquina apenas se '.$who.' estiver confortável';
   if(str_contains($st['sensory_notes']??'','toque'))
    $detail[]='quanto ao toque, cada contato é anunciado antes e nada é feito sem a permissão de '.$who.'; o responsável pode permanecer ao lado durante todo o atendimento';
   if(str_contains($st['sensory_notes']??'','ambiente'))
    $detail[]='reservamos um horário exclusivo, no início da manhã ou da tarde, com a casa mais tranquila e menor movimento';
   if(str_contains($st['sensory_notes']??'','adaptação'))
    $detail[]='se houver desconforto, pausamos ou interrompemos sem estresse e sem cobrança adicional pelo tempo de adaptação';
   if(preg_match('/cadeirante|mobilidade|rampa/',$n)) $detail[]='nossa equipe auxilia na chegada de clientes com mobilidade reduzida e adapta a cadeira com conforto e segurança';
   if(preg_match('/libras|surdo|cego|baixa visao|cao guia/',$n)) $detail[]='nossa equipe se comunica com calma, por escrito quando necessário, e cães-guia têm acesso garantido';
   if($detail) $msgs[]='Compreendo perfeitamente: '.implode('; ',$detail).'.';
   $msgs[]=$wantsTime
    ?'O melhor horário para '.$who.' é o atendimento exclusivo no início da manhã, com a casa tranquila. Deseja que eu reserve esse horário?'
    :'Deseja que eu reserve um atendimento exclusivo para '.$who.', em horário reservado e sem pressa?';
   $st['step']='menu';
   return $this->out($msgs,[['📅 Agendar atendimento exclusivo','agendar'],['🌿 Horário reservado','horario_calmo'],
    ['💙 Como é o atendimento?','crianca_neuro'],['🙋 Falar com humano','humano'],['Ver menu','menu']],$st,'joinha'); }
  /* --- assuntos novos da teia máxima: slug => [regex, fallback] --- */
  $topics=[
   'so-tesoura'=>['/so (na )?tesoura|sem maquina|medo da maquina|nao usa maquina|maquina silenciosa|tesoura silenciosa/',
    'Certamente, {nome}. Podemos realizar o atendimento somente com a tesoura, sem máquina e sem secador, apresentando cada ferramenta antes do uso. Informe essa preferência ao agendar e nossa equipe preparará tudo com antecedência.'],
   'crise-pausa'=>['/se (ele|ela|a crianca) chorar|chorar no meio|entrar em crise|nao conseguir|desistir|parar no meio|se nao deixar|ficar agitado/',
    'Não se preocupe, {nome}. Se houver choro ou desconforto, pausamos imediatamente, acolhemos a criança e só continuamos quando ela estiver confortável. Se não for possível concluir, reagendamos sem estresse e sem cobrança adicional pelo tempo de adaptação.'],
   'visita-adaptacao'=>['/conhecer antes|visitar antes|passar ai antes|adaptacao|acostumar|conhecer o lugar|conhecer a barbearia/',
    'Será um prazer receber vocês para uma visita de adaptação, {nome}. A criança conhece o ambiente, a cadeira e as ferramentas, sem compromisso de cortar no mesmo dia. Podemos reservar esse momento em horário exclusivo e tranquilo.'],
   'acompanhante-junto'=>['/ficar junto|ficar do lado|permanecer ao lado|no colo|segurar a mao|pai pode ficar|mae pode ficar|responsavel junto/',
    'O responsável pode permanecer ao lado durante todo o atendimento, {nome}, inclusive segurando a mão da criança ou com ela no colo, se isso trouxer mais segurança.'],
   'acessibilidade-fisica'=>['/cadeira de rodas|rampa|banheiro acessivel|mobilidade reduzida|muletas|andador|elevador/',
    'A Dominus recebe clientes com mobilidade reduzida, {nome}. Nossa equipe auxilia na chegada e adapta a cadeira para o atendimento com conforto e segurança. Se desejar, reserve um horário exclusivo para uma chegada mais tranquila.'],
   'libras-comunicacao'=>['/libras|surdo|surda|deficiencia auditiva|interprete|cego|cega|baixa visao|braille|cao guia|audiodescricao/',
    'Todos são bem-vindos à Dominus, {nome}. Nossa equipe se comunica com calma, por escrito quando necessário, e adapta o atendimento às necessidades de cada cliente, incluindo a presença de cão-guia.'],
   'idade-infantil'=>['/idade minima|quantos anos|a partir de que idade|bebe pode|crianca de \d|meu filho tem|filha tem \d/',
    'Atendemos crianças de todas as idades, {nome}, sempre no ritmo de cada uma e com o responsável ao lado. Para os menores, recomendamos o atendimento exclusivo no início da manhã, com a casa tranquila.'],
   'mesmo-barbeiro'=>['/mesmo barbeiro|barbeiro paciente|quem atende crianca|qual barbeiro|barbeiro de sempre|profissional paciente/',
    'Você pode escolher o barbeiro e manter sempre o mesmo profissional, {nome}, o que ajuda muito na rotina e na confiança. Para crianças, nossa equipe é treinada e o atendimento é feito sem pressa.'],
   'tempo-extra'=>['/quanto tempo demora|demora quanto|duracao|leva quanto tempo|tempo do corte|tempo de atendimento/',
    'O Corte Dominus leva cerca de 40 minutos, a Barba Ritual 30 e o Combo 70, {nome}. No atendimento exclusivo infantil reservamos tempo adicional de adaptação, sem cobrança extra.'],
   'higiene-seguranca'=>['/higiene|esteriliz|navalha descartavel|lamina nova|toalha limpa|seguranca|limpeza|desinfet/',
    'A higiene é prioridade na Dominus, {nome}: lâminas descartáveis trocadas a cada cliente, ferramentas esterilizadas e toalhas individuais.'],
   'tipos-cabelo'=>['/crespo|cacheado|ondulado|liso|calvo|careca|falha no cabelo|queda de cabelo|caspa|coceira|dermatite|alopecia/',
    'Nossa equipe atende todos os tipos de cabelo, {nome} — crespo, cacheado, ondulado ou liso — e indica o corte e os produtos adequados. Para caspa, coceira ou queda persistente, recomendamos também a avaliação de um dermatologista.'],
   'manutencao-corte'=>['/de quanto em quanto tempo|voltar quando|manutencao|retocar|quando cortar de novo|frequencia/',
    'Para manter o acabamento, {nome}, o degradê pede retoque a cada 15 dias e os cortes clássicos a cada 3 ou 4 semanas. O Clube Dominus ajuda a manter essa rotina com créditos e prioridade na agenda.'],
   'foto-referencia'=>['/mostrar (uma )?foto|foto de referencia|quero igual|referencia do corte|print do corte/',
    'Pode trazer a foto de referência, {nome}. Nosso barbeiro avalia o seu tipo de cabelo e adapta o modelo para o melhor resultado.'],
   'vale-presente'=>['/vale presente|gift card|cartao presente|presentear|presente para/',
    'Oferecemos vale-presente Dominus, {nome}, ideal para presentear com um ritual completo. Nossa equipe registra o presente e o convidado agenda quando desejar.'],
   'eventos-grupo'=>['/casamento|noivo|padrinhos|grupo|empresa|evento|formatura|dia do noivo/',
    'Preparamos grupos para casamentos e eventos, {nome}, com horários reservados e atendimento exclusivo para noivo e padrinhos. Informe a data e a quantidade de pessoas para organizarmos a experiência.'],
   'trabalho-vagas'=>['/vaga de emprego|trabalhar ai|curriculo|contratando|emprego|parceria|franquia/',
    'Agradecemos o interesse, {nome}. Para vagas e parcerias, nossa equipe recebe currículos e propostas diretamente na casa, em horário comercial.'],
   'reclamacao'=>['/reclamacao|insatisfeito|nao gostei|problema com|mal atendido|pessimo|horrivel|decepcionado/',
    'Pedimos sinceras desculpas pelo inconveniente, {nome}. Sua experiência é prioridade: acionarei o gerente responsável para resolver a situação com você.'],
   'domingo-feriado'=>['/domingo|feriado|abre no feriado|funciona domingo/',
    'A casa funciona de segunda a sábado, das 9h às 20h, {nome}. Aos domingos e feriados descansamos as tesouras para recebê-lo com excelência na segunda-feira.'],
   'parcelamento'=>['/parcela|parcelado|divide no cartao|quantas vezes|sem juros/',
    'Aceitamos Pix, dinheiro e cartão de crédito e débito, {nome}. Para valores maiores, nossa equipe confirma as condições de parcelamento no momento do pagamento, sem taxas ocultas.'],
   'pet'=>['/cachorro|pet|animal de estimacao|levar meu cao/',
    'Animais de estimação são bem-vindos na sala de espera, {nome}, acompanhados do responsável. Cães-guia têm acesso garantido a todos os ambientes.'],
   'desconto-promo'=>['/desconto|promocao|oferta|preco especial|mais barato|condicao especial/',
    'Condições especiais para você, {nome}: o Combo Corte + Barba, 15% para convidados indicados e os créditos do Clube Dominus. Deseja aproveitar alguma delas?'],
   'agendar-outro'=>['/agendar para (meu|minha|o|a)|marcar para (meu|minha)|horario para meu filho|horario para minha filha|para meu marido|para meu pai/',
    'Certamente, {nome}. Posso reservar o horário para outra pessoa: basta selecionar o serviço e o barbeiro, e o código da reserva ficará registrado em seu nome.'],
   'contato-redes'=>['/instagram|rede social|telefone|numero de contato|whatsapp da barbearia|como falo com voces/',
    'Você pode falar conosco pelo botão de WhatsApp do site, {nome}, ou diretamente por aqui comigo. Estou à disposição para agendar e tirar dúvidas.'],
  ];
  foreach($topics as $slug=>[$re,$fallback])
   if(preg_match($re,$n)){ $st['step']='menu';
    if($slug==='reclamacao') $this->p->prepare('INSERT INTO alerts(type,message,created_at) VALUES(?,?,?)')
     ->execute(['reclamacao',($st['name']??'Cliente').' relatou insatisfação pelo Dom',date('c')]);
    return $this->out([$this->directAnswer($this->nodeOr($slug,$fallback,$st),$st,$step)],
     [['📅 Agendar horário','agendar'],['🙋 Falar com humano','humano'],['Ver menu','menu']],$st,'joinha'); }
  /* produto específico: preço e estoque reais */
  if(preg_match('/pomada|oleo de barba|shampoo|balm|navalha profissional|kit ritual/',$n)
     &&preg_match('/tem|preco|quanto|estoque|comprar|vende/',$n)){
   foreach($this->products() as $pr){
    $key=self::normalizeText(explode(' ',$pr['name'])[0]);
    if(str_contains($n,$key)||str_contains($n,self::normalizeText($pr['name']))){
     $st['step']='menu';
     return $this->out([$pr['emoji'].' '.$pr['name'].' — R$ '.number_format($pr['price'],2,',','.')
      .'. '.((int)$pr['stock']>0?'Temos '.(int)$pr['stock'].' unidade(s) em estoque, {nome}.':'No momento está esgotado, {nome}, mas posso avisar quando chegar.')],
      [['🛍️ Ver loja','loja'],['Ver menu','menu']],$st,'apontar'); } } }
  /* sinônimos de agendar que a teia antiga não conhecia */
  if(preg_match('/tapa no visual|dar um trato|arrumar o cabelo|arrumar meu cabelo|renovar o visual|consegue me atender|conseguem me atender|quero um horario|preciso de um horario|marca pra mim|marque para mim|fazer a barba|fazer barba|dar um grau|cuidar do visual|me atender (hoje|amanha|sabado)/',$n)){
   $st=$this->parseWhen($st,$n);
   $st['service_id']=preg_match('/barba/',$n)&&!preg_match('/cabelo|corte/',$n)?2:1;
   if($child){ $st['service_id']=6; }
   $st['service_name']=$this->serviceName($st['service_id']);
   $msgs=['Perfeito, '.($st['name']??'cliente Dominus').'. '.$st['service_name']
    .(!empty($st['date'])?' em '.date('d/m',strtotime($st['date'])):'')
    .(!empty($st['pref'])?' no período da '.($st['pref']==='manha'?'manhã':'tarde'):'').'. Vamos prosseguir com a reserva.'];
   $st['step']='barber'; $msgs[]=$this->say('barbeiro',$st);
   return $this->out($msgs,$this->barberOpts(),$st,'apontar'); }
  /* etapa de nome/telefone/código: frase longa não é dado inválido, é conversa */
  if(in_array($step,['phone','intro_phone','verify_phone_input','verify_code','cancel_code','reschedule_code','referral_code'],true)
     &&str_word_count($n)>=4){
   $st['step']='menu';
   return $this->out(['Compreendo, '.($st['name']??'cliente Dominus').'. Para ajudar da melhor forma, selecione uma opção abaixo ou escreva sua solicitação, por exemplo: "quero agendar sábado de manhã" ou "atendimento para criança neurodivergente".'],
    [['📅 Agendar horário','agendar'],['🧩 Atendimento neurodivergente','acessibilidade'],
     ['✂️ Catálogo de cortes','cortes'],['🙋 Falar com humano','humano'],['Ver menu','menu']],$st,'pensar'); }
  return null; }
 private function humanOpts(): array {
  return [['📅 Agendar horário','agendar'],['Voltar ao menu','menu']]; }
 private function humanOut(array $st,array $msgs,string $pose='acenar'): array {
  $st['step']='humano';
  return $this->out($msgs,$this->humanOpts(),$st,$pose); }
 /* Abertura do Dom: apresenta-se, pede nome e WhatsApp — os dois opcionais.
    Pular, ignorar ou já chegar perguntando/agendando nunca trava a conversa:
    a intenção do cliente é respondida direto, sem voltar ao cadastro. */
 private function introNameOut(array $st): array {
  $st['step']='name'; $st['intro']=1;
  return $this->out(['Olá, tudo bem? Eu me chamo Dom, assistente virtual da Barbearia Dominus. ✂️ Qual é o seu nome? Se preferir não informar, é só pular — sem problema.'],
   [['Prefiro não informar','intro_skip_name'],['📅 Agendar horário','agendar'],['Ver menu','menu']],$st,'acenar'); }
 private function introPhoneOut(array $st,string $prefix): array {
  if($this->validPhone($this->normalizePhone((string)($st['phone']??''))))
   return $this->introDoneOut($st,true);
  $st['step']='intro_phone'; $st['intro']=1;
  return $this->out([$prefix.' Se desejar, informe seu WhatsApp para eu memorizar você na próxima visita. É opcional: pode pular, sem problema.'],
   [['Prefiro não informar','intro_skip_phone'],['📅 Agendar horário','agendar'],['Ver menu','menu']],$st,'joinha'); }
 private function introDoneOut(array $st,bool $anotado): array {
  $st['step']='menu'; $st['intro_done']=1; unset($st['intro']);
  $who=!empty($st['name'])?', '.$st['name']:'';
  return $this->out([($anotado?'Anotado'.$who.'. ✅':'Sem problema'.$who.'.')
    .' Deseja ver nosso menu ou prefere perguntar alguma coisa?'],
   [['Ver menu','menu'],['❓ Fazer uma pergunta','intro_question'],['📅 Agendar horário','agendar']],$st,'joinha'); }
 private function isSkipText(string $n): bool {
  return (bool)preg_match('/^(pular|pula|passo|depois|agora nao|nao quero( informar| passar)?|prefiro nao( informar| passar)?|sem (nome|whatsapp|telefone)|nao vou (informar|passar)|nao informo|dispenso)$/',$n); }
 private function isPureGreeting(string $n): bool {
  return (bool)preg_match('/^(oi|ola|opa|eae|e ai|fala|salve|bom dia|boa tarde|boa noite)(,? tudo bem)?[!.?]*$/',$n); }
 public function handle(array $st,string $input,string $choice): array {
  $msgs=[];$options=[];$pose='acenar';$step=$st['step']??'start';
  $txt=mb_strtolower(trim($input)); $ntxt=self::normalizeText($input);
  /* Handoff humano é um estado próprio: depois de acionar a equipe, o Dom
     para de empurrar catálogo/menu completo. O campo livre vira recado para
     o atendente; só os botões mínimos saem desse estado. Cliques antigos
     (ex.: lista de cortes já aberta) também não reabrem o catálogo. */
  if($step==='humano'){
   if(in_array($choice,['menu','agendar'],true)) return $this->choice($st,$choice,'menu');
   if($choice!=='')
    return $this->humanOut($st,['Você já está com nossa equipe acionada, '.($st['name']??'cliente Dominus')
     .'. Pode escrever sua mensagem aqui que um atendente dará continuidade. 🙋']);
   if(trim($input)!==''){
    if(in_array($ntxt,['menu','voltar ao menu','voltar'],true)) return $this->choice($st,'menu','menu');
    $this->p->prepare('INSERT INTO alerts(type,message,created_at) VALUES(?,?,?)')
     ->execute(['humano',($st['name']??'Cliente').' escreveu para o atendente: '.mb_substr(trim($input),0,500),date('c')]);
    return $this->humanOut($st,['Mensagem registrada para nossa equipe, '.($st['name']??'cliente Dominus')
     .'. Um atendente dará continuidade por aqui em instantes. 🙋'],'joinha'); }
   return $this->humanOut($st,[$this->say('humano',$st)]); }
  if(in_array($choice,['humano','node:humano'],true)) return $this->choice($st,'humano',$step);
  if($input!==''&&$choice===''&&preg_match('/\b(falar|conversar|chamar|quero|preciso|atendimento)\b.*\b(humano|atendente)\b|\b(humano|atendente)\b.*\b(falar|conversar|chamar)\b/',$ntxt))
   return $this->choice($st,'humano',$step);
  /* abertura opcional: pular nome/WhatsApp ou clicar numa opção sai do
     cadastro na hora; "oi" puro apresenta o Dom e pede o nome */
  if($choice==='intro_skip_name') return $this->introPhoneOut($st,'Sem problema.');
  if($choice==='intro_skip_phone') return $this->introDoneOut($st,false);
  if($choice==='intro_question'){ $st['step']='menu'; $st['intro_done']=1; unset($st['intro']);
   return $this->out(['Claro. Pode perguntar à vontade — horário, corte, preço, atendimento exclusivo ou o que desejar.'],
    [['📅 Agendar horário','agendar'],['Ver menu','menu']],$st,'pensar'); }
  if($choice!==''&&in_array($step,['name','intro_phone'],true)){
   $st['intro_done']=1; unset($st['intro']); return $this->choice($st,$choice,'menu'); }
  if($input!==''&&$choice===''&&$this->isSkipText($ntxt)){
   if($step==='name') return $this->introPhoneOut($st,'Sem problema.');
   if($step==='intro_phone') return $this->introDoneOut($st,false); }
  if($input!==''&&$choice===''&&$this->isPureGreeting($ntxt)){
   if($step==='intro_phone') return $this->introDoneOut($st,false);
   if(in_array($step,['start','name'],true)&&empty($st['name'])&&empty($st['intro_done']))
    return $this->introNameOut($st); }
  if($input!==''&&$choice===''){ $max=$this->maxTeia($st,$input,$step); if($max) return $max; }
  // texto livre inteligente
  if($input!=='' && !in_array($step,['phone','verify_code','verify_phone_input','rating_comment','referral_code','reschedule_code','cancel_code'],true) && !($step==='name' && ($this->extractName($input)!==null || $this->validPhone($this->normalizePhone($input))))){

   // conversa solta: intenções nativas primeiro; bloco personalizado da Teia
   // só responde o que o Dom não reconhece (não sequestra agendar/cancelar/etc.)
   $menuOpts=$this->opts('menu');
   if(preg_match('/qual (é |e )?seu nome|como você se chama|como vc se chama|quem é você|quem e voce|seu nome/',$txt)){
     $msgs[]='Eu sou o Dom, concierge digital da Barbearia Dominus. 💈 Como posso ajudar você?';
     $st['step']='menu'; return $this->out($msgs,$menuOpts,$st,'acenar'); }
   // teia grande: bebidas, acessibilidade, lembrete e papo do dia a dia
   if(preg_match('/neurodiverg|autis|tdah|defici|acessib|sensorial|síndrome de down|sindrome de down/',$txt)){
     $st['step']='menu'; return $this->out([$this->directAnswer($this->say('acessibilidade',$st),$st,$step)],$this->opts('acessibilidade'),$st,'joinha'); }
   if(preg_match('/alergia|pele sensível|pele sensivel|dermatite/',$txt)){
     $st['step']='menu'; return $this->out([$this->say('alergia',$st)],$this->opts('alergia'),$st,'pensar'); }
   if(preg_match('/lembrete|lembrar|me avisa|avisar|avisa quando|faltando pouco|mensagem antes|me chama antes/',$txt)){
     return $this->choice($st,'lembrete','menu'); }
   if(preg_match('/^(oi|ola|eae|e ai|fala|opa|salve|bom dia|boa tarde|boa noite)\b/',$ntxt)){
     $msgs[]=$this->say('saudacao',$st);
     $st['step']='menu'; return $this->out($msgs,$menuOpts,$st,'acenar'); }
   if(preg_match('/tem horario|horario disponivel|tem vaga|encaixe|vaga (hoje|amanha|disponivel)/',$ntxt)){
     $st['step']='menu'; return $this->out([$this->say('horarios-livres',$st)],$this->opts('horarios-livres'),$st,'apontar'); }
   if(preg_match('/bebida|café|cafe|cappuccino|suco|água|agua|energético|energetico|cerveja|refrigerante|gelada|pra beber|para beber/',$txt)){
     if(preg_match('/cardápio|cardapio|preço|preco|quanto custa|catálogo|valor/',$txt))
      return $this->choice($st,'bebidas_cardapio','menu');
     $st['step']='menu'; return $this->out([$this->say('bebidas',$st)],$this->opts('bebidas'),$st,'joinha'); }
   if(preg_match('/pagamento|aceita pix|pix|cartão|cartao|dinheiro|débito|debito|crédito/',$txt) && !preg_match('/clube|crédito do clube/',$txt)){
     $st['step']='menu'; return $this->out([$this->say('pagamento',$st)],$this->opts('pagamento'),$st,'joinha'); }
   if(preg_match('/estacionamento|onde (eu )?paro|deixar o carro/',$txt)){
     $st['step']='menu'; return $this->out([$this->say('estacionamento',$st)],$this->opts('estacionamento'),$st,'apontar'); }
   if(preg_match('/wi-?fi|internet/',$txt)){
     $st['step']='menu'; return $this->out([$this->say('wifi',$st)],$this->opts('wifi'),$st,'joinha'); }
   if(preg_match('/acompanhante|levar (minha|meu|a|o)|esperar (lá|la|aí|ai)|sala de espera/',$txt)){
     $st['step']='menu'; return $this->out([$this->say('acompanhante',$st)],$this->opts('acompanhante'),$st,'joinha'); }
   if(preg_match('/atraso|atrasar|vou atrasar|chegar atrasado/',$txt)){
     $st['step']='menu'; return $this->out([$this->say('atraso',$st)],$this->opts('atraso'),$st,'pensar'); }
   if(preg_match('/primeira vez|nunca (fui|vim)|sou novo/',$txt)){
     $st['step']='menu'; return $this->out([$this->say('primeira-vez',$st)],$this->opts('primeira-vez'),$st,'acenar'); }
   if(preg_match('/criança|crianca|infantil|meu filho|minha filha|filho|filha/',$txt) && !preg_match('/agendar|cortar|corte/',$txt)){
     $st['step']='menu'; return $this->out([$this->say('crianca-corte',$st)],$this->opts('crianca-corte'),$st,'joinha'); }
   if(preg_match('/fila|espera|quantos (tem|na frente)|posição/',$txt) && !preg_match('/agendar/',$txt)){
     $st['step']='menu'; return $this->out([$this->say('fila-info',$st)],$this->opts('fila-info'),$st,'apontar'); }
   if(preg_match('/tudo bem|como você está|como vc ta|beleza\?/',$txt)){
     $msgs[]='Estou muito bem, obrigado. ☕ E você, '.($st['name']??'cliente Dominus').'? Posso ajudar a selecionar o corte ideal?';
     $st['step']='menu'; return $this->out($msgs,$menuOpts,$st,'joinha'); }
   if(preg_match('/onde|endereço|endereco|fica|localização|localizacao/',$txt)){
     $msgs[]='Estamos na Rua do Estilo, 100. 📍 Atendemos de segunda a sábado, das 9h às 20h. Deseja que eu reserve um horário para você?';
     return $this->out($msgs,[['📅 Agendar horário','agendar'],['Voltar ao menu','menu']],$st,'apontar'); }
   if(preg_match('/que horas|horário de funcionamento|abre|fecha|funciona/',$txt) && !preg_match('/agendar|marcar/',$txt)){
     $msgs[]='Funcionamos de segunda a sábado, das 9h às 20h. 🕘 Domingo é dia de descansar a tesoura. Quer agendar?';
     return $this->out($msgs,[['📅 Agendar horário','agendar'],['Voltar ao menu','menu']],$st,'apontar'); }
   if(preg_match('/obrigado|valeu|brigado/',$txt)){
     $msgs[]='É um prazer ajudar, '.($st['name']??'cliente Dominus').'. Estou à disposição sempre que precisar.'; $st['step']='menu';
     return $this->out($msgs,$menuOpts,$st,'joinha'); }
   if(preg_match('/tchau|até mais|fui/',$txt)){
     $msgs[]='Até breve, '.($st['name']??'cliente Dominus').'. Será um prazer receber você novamente na Dominus.'; 
     return $this->out($msgs,[['Voltar ao menu','menu']],$st,'acenar'); }
   if(preg_match('/você é (um )?robô|voce e robo|é ia|inteligência artificial/',$txt)){
     $msgs[]='Sou o Dom, concierge digital da Dominus. Posso auxiliar com agendamentos, recomendações de cortes e informações sobre a casa.';
     $st['step']='menu'; return $this->out($msgs,$menuOpts,$st,'pensar'); }
   if(preg_match('/remarcar|reagendar|trocar (o )?hor[aá]rio/',$txt)){ $msgs[]='Certamente. Informe o código do agendamento (ex.: DOM-AB12CD34EF).'; $st['step']='reschedule_code'; return $this->out($msgs,[['Voltar ao menu','menu']],$st,'pensar'); }
   if(preg_match('/cancelar/',$txt)){ $msgs[]='Certamente. Informe o código do agendamento (ex.: DOM-AB12CD34EF) e providenciarei o cancelamento.'; $st['step']='cancel_code'; return $this->out($msgs,[['Voltar ao menu','menu']],$st,'pensar'); }
   if(preg_match('/indeciso|qual corte|melhor corte|quiz|recomenda|\bindique\b|\bindica\b|n[aã]o sei/',$txt)){ return $this->quizStart($st); }
   $cut=$this->findCut($txt);
   if($cut && preg_match('/quero|agendar|cortar|corte|s[aá]bado|amanh[aã]|hoje|manh[aã]|tarde/',$txt)){
     $st=$this->applyCut($st,$cut);
     $st=$this->parseWhen($st,$ntxt);
     $msgs[]='Excelente escolha, '.($st['name']??'cliente Dominus').'! ✂️ '.$cut['name'].' — R$ '.number_format($cut['price'],0,',','.').', aproximadamente '.$cut['duration'].' min'.(!empty($st['date'])?', em '.date('d/m',strtotime($st['date'])):'').'. Vamos prosseguir com a reserva.';
     $st['step']='barber'; $msgs[]=$this->say('barbeiro',$st);
     return $this->out($msgs,$this->barberOpts(),$st,'apontar');
   }
   if(preg_match('/cortar|corte|barba|agendar|marcar|reservar|hor[aá]rio/',$txt)){
     $st['service_id']=str_contains($txt,'barba')&&!str_contains($txt,'cort')?2:1;
     if(str_contains($txt,'combo')||(str_contains($txt,'barba')&&str_contains($txt,'cort'))) $st['service_id']=3;
     $st['service_name']=$this->serviceName($st['service_id']);
     $st=$this->parseWhen($st,$ntxt);
     $msgs[]='Perfeito, '.($st['name']??'cliente Dominus').'! '.$st['service_name'].(!empty($st['date'])?' em '.date('d/m',strtotime($st['date'])):'').(!empty($st['pref'])?' de '.($st['pref']==='manha'?'manhã':'tarde'):'').'. Vamos prosseguir com a reserva.';
     $step='barber'; $st['step']='barber'; $msgs[]=$this->say('barbeiro',$st);
     return $this->out($msgs,$this->barberOpts(),$st,'apontar');
   }
   if($custom=$this->customNodeFor($input)){ $st['step']='menu'; $this->hit($custom['slug']);
    return $this->out([$this->render($custom['message'],$st)],array_map(fn($o)=>['label'=>$o[0],'value'=>$o[1]],$custom['options']),$st,'joinha'); }
   if(preg_match('/produto|loja|comprar|pomada|óleo|oleo/',$txt)){ $choice='loja'; }
   elseif(preg_match('/clube|assinatura/',$txt)){ $choice='clube'; }
   elseif(preg_match('/humano|atendente|gerente/',$txt)){ $choice='humano'; }
   elseif(preg_match('/preço|preco|valor|quanto/',$txt)){
    $parts=[]; foreach($this->p->query('SELECT name,price FROM services ORDER BY id')->fetchAll() as $sv)
     $parts[]=$sv['name'].' R$ '.number_format((float)$sv['price'],2,',','.');
    $msgs[]=implode(' · ',$parts).'. Quer agendar?';
    return $this->out($msgs,[['📅 Agendar','agendar'],['Voltar ao menu','menu']],$st,'joinha'); }
   elseif($input!==''&&!in_array($step,['phone','intro_phone','verify_code','verify_phone_input','cancel_code','reschedule_code','referral_code','rating_comment'],true)){ $st['step']='menu'; $msgs[]='Para atender você com excelência, '.($st['name']??'cliente Dominus').', selecione uma opção abaixo ou escreva sua solicitação, por exemplo: "quero cortar sábado de manhã", "tem horário hoje?" ou "atendimento para criança neurodivergente".';
    return $this->out($msgs,[['📅 Agendar horário','agendar'],['✂️ Catálogo de cortes','cortes'],
     ['🧩 Atendimento neurodivergente','acessibilidade'],['🥤 Bebidas da casa','bebidas'],
     ['🙋 Falar com humano','humano'],['Ver menu','menu']],$st,'pensar'); }
  }
  if($choice!=='' && ($step==='start'||str_starts_with($choice,'cut:')||$choice==='quiz'||$choice==='cortes')) return $this->choice($st,$choice,$step);
  switch($step){
   case 'start':
     $this->hit('inicio');
     if(empty($st['name'])&&empty($st['intro_done'])) return $this->introNameOut($st);
     $msgs[]=$this->say('boasvindas',$st); $msgs[]=$this->say('promo',$st); $st['step']='menu';
     return $this->out($msgs,$this->opts('menu'),$st,'acenar');
   case 'name':
     // nome + WhatsApp na mesma mensagem: guarda os dois e conclui
     $digits=$this->normalizePhone($input);
     if($this->validPhone($digits)){
      $rest=trim((string)preg_replace('/[\d()+.\-\s]+/',' ',$input));
      if($nm=$this->extractName($rest)) $st['name']=$nm;
      $st['phone']=$digits; $st=$this->ensureClient($st);
      return $this->introDoneOut($st,true); }
     $name=$this->extractName($input);
     if($name===null){ $st['step']='menu'; $st['intro_done']=1; unset($st['intro']);
      return $this->out(['Sem problema. Como posso ajudar você? Pode pedir um horário ou escolher uma opção abaixo.'],
       $this->opts('menu'),$st,'acenar'); }
     $st['name']=$name;
     if(!empty($st['cut_id'])){ $st['step']='barber'; $st['intro_done']=1; unset($st['intro']);
      return $this->out(['É um prazer, '.$st['name'].'. Você selecionou '.$st['cut_name'].'. ✂️ '.$this->say('barbeiro',$st)],
       $this->barberOpts(),$st,'apontar'); }
     return $this->introPhoneOut($st,'Prazer, '.$st['name'].'.');
   case 'intro_phone':
     $phone=$this->normalizePhone($input);
     if(!$this->validPhone($phone)){
      // número inválido não vira exigência: corrigir ou pular, à escolha
      return $this->out(['Não reconheci esse WhatsApp'.(!empty($st['name'])?', '.$st['name']:'')
       .'. Se desejar, informe DDD e número (ex.: 81999990001) — ou pule, sem problema.'],
       [['Prefiro não informar','intro_skip_phone'],['📅 Agendar horário','agendar'],['Ver menu','menu']],$st,'pensar'); }
     $st['phone']=$phone;
     // memoriza para a próxima visita sem expor nem sobrescrever cadastro alheio
     $st=$this->ensureClient($st);
     return $this->introDoneOut($st,true);
   case 'phone':
     $st['phone']=$this->normalizePhone($input);
     if(!$this->validPhone($st['phone'])){
      $st['step']='phone';
      return $this->out(['O WhatsApp informado não parece válido. Informe DDD e número, apenas com dígitos (ex.: 81999990001).'],[],$st,'pensar'); }
     $pending=$st['pending_after_verify']??'menu';
     if($pending==='confirm_booking'){ unset($st['pending_after_verify']);
      $st=$this->ensureClient($st);
      return $this->choice($st,'time:'.($st['time']??''),'time'); }
     return $this->proceedAfterPhone($st,$pending,[$this->say('boasvindas',$st)]);
   case 'verify_phone_input':
     $st['phone']=$this->normalizePhone($input);
     if(!$this->validPhone($st['phone'])){
      return $this->out(['WhatsApp inválido. Informe DDD e número, apenas com dígitos.'],[],$st,'pensar'); }
     return $this->proceedAfterPhone($st,$st['pending_after_verify']??'menu');
   case 'verify_code':
     // sessão antiga aguardando código: não pede mais, segue o fluxo
     return $this->proceedAfterPhone($st,$st['pending_after_verify']??'menu');
   case 'cancel_code':
     $code=strtoupper(trim($input));
     $st['code_attempts']=(int)($st['code_attempts']??0)+1;
     if($st['code_attempts']>5){ $st['step']='menu';
      return $this->out(['Limite de tentativas atingido nesta sessão. 🔒 Por segurança, retome pelo menu.'],$this->opts('menu'),$st,'pensar'); }
     $aq=$this->p->prepare("SELECT * FROM appointments WHERE code=? AND status='confirmado'");
     $aq->execute([$code]);$appt=$aq->fetch();
     if(!$appt){ $st['step']='menu';
      return $this->out(['Não localizei agendamento ativo com esse código. Poderia conferir e informar novamente?'],$this->opts('menu'),$st,'pensar'); }
     if($this->normalizePhone((string)($st['phone']??''))===$this->normalizePhone((string)$appt['phone'])) return $this->doCancel($st,$code);
     if($this->validPhone($this->normalizePhone((string)($st['phone']??'')))) return $this->doCancel($st,$code);
     $st['pending_code']=$code;$st['pending_after_verify']='cancel';$st['step']='verify_phone_input';
     return $this->out(['Para cancelar, confirme o WhatsApp utilizado no agendamento (DDD e número).'],[],$st,'pensar');
   case 'reschedule_code':
     $code=strtoupper(trim($input));
     $st['code_attempts']=(int)($st['code_attempts']??0)+1;
     if($st['code_attempts']>5){ $st['step']='menu';
      return $this->out(['Limite de tentativas atingido nesta sessão. 🔒 Por segurança, retome pelo menu.'],$this->opts('menu'),$st,'pensar'); }
     $aq=$this->p->prepare("SELECT * FROM appointments WHERE code=? AND status='confirmado'");
     $aq->execute([$code]);$appt=$aq->fetch();
     if(!$appt){ $st['step']='menu';
      return $this->out(['Não localizei agendamento ativo com esse código. Poderia conferir e informar novamente?'],$this->opts('menu'),$st,'pensar'); }
     if($this->normalizePhone((string)($st['phone']??''))===$this->normalizePhone((string)$appt['phone'])) return $this->doRescheduleStart($st,$code);
     if($this->validPhone($this->normalizePhone((string)($st['phone']??'')))) return $this->doRescheduleStart($st,$code);
     $st['pending_code']=$code;$st['pending_after_verify']='reschedule';$st['step']='verify_phone_input';
     return $this->out(['Para remarcar, confirme o WhatsApp utilizado no agendamento (DDD e número).'],[],$st,'pensar');
   case 'referral_code':
     $code=strtoupper(trim($input));
     $err=$this->referralError($st,$code);
     if($err){ $st['step']='menu'; return $this->out([$err],$this->opts('menu'),$st,'pensar'); }
     $st['referral_code']=$code; $st['step']='menu';
     return $this->out(['Código '.$code.' validado. 🎁 Você receberá 15% de desconto no próximo agendamento. Quem indicou você receberá 1 crédito após a confirmação.'],
      [['📅 Agendar com desconto','agendar'],['Voltar ao menu','menu']],$st,'comemorar');
   case 'rating_comment':
     $this->p->prepare('INSERT INTO ratings(name,stars,comment,created_at) VALUES(?,?,?,?)')->execute([$st['name']??'Cliente',$st['stars']??5,$input,date('c')]);
     $msgs[]='Agradecemos sua avaliação, '.($st['name']??'cliente Dominus').'. Sua opinião contribui para aprimorarmos continuamente a experiência Dominus.';
     $st['step']='menu'; return $this->out($msgs,$this->opts('menu'),$st,'comemorar');
  }
  // escolhas por botão
  if($choice!=='' || in_array($step,['service','barber','day','time','confirm','shop','club','rating'],true)){
   return $this->choice($st,$choice,$step);
  }
  $st['step']='menu'; return $this->out([$this->say('menu',$st)],$this->opts('menu'),$st,'apontar');
 }
 private function referralError(array $st,string $code): ?string {
  if(!preg_match('/^DOM-[A-Z0-9]{3,12}$/',$code)) return 'Esse código não corresponde ao formato de indicação. Confira o formato DOM-XXXX, por gentileza.';
  $owner=$this->p->prepare('SELECT * FROM clients WHERE referral_code=?');$owner->execute([$code]);$owner=$owner->fetch();
  $ref=$this->p->prepare('SELECT * FROM referrals WHERE code=? ORDER BY id DESC');$ref->execute([$code]);$ref=$ref->fetch();
  if(!$owner&&!$ref) return 'Não localizei esse código de indicação. Poderia conferir e informar novamente?';
  if(!empty($st['phone'])&&(($owner&&$owner['phone']===$st['phone'])||($ref&&($ref['from_phone']??'')===$st['phone'])))
   return 'Este é o seu próprio código. A indicação é válida para um novo convidado.';
  if($ref&&($ref['status']??'')==='usado') return 'Esse código já foi usado. Cada indicação vale uma vez.';
  if(!empty($st['phone'])){
   $used=$this->p->prepare("SELECT COUNT(*) FROM referrals WHERE to_phone=? AND status='usado'");
   $used->execute([$st['phone']]);
   if((int)$used->fetchColumn()>0) return 'Você já utilizou um código de indicação anteriormente. O benefício é válido apenas no primeiro agendamento.'; }
  return null; }
 private function serviceName(int $id): string { $s=$this->p->prepare('SELECT name FROM services WHERE id=?');$s->execute([$id]);return (string)$s->fetchColumn(); }
 private function barberOpts(): array { return array_map(fn($b)=>['label'=>'💈 '.$b['name'].' ⭐'.$b['rating'],'value'=>'barber:'.$b['id']],$this->barbers()); }
 private function out(array $msgs,array $options,array $st,string $pose,array $actions=[]): array {
  $options=array_map(fn($o)=>is_array($o)&&isset($o['label'])?$o:['label'=>$o[0],'value'=>$o[1]],$options);
  return ['messages'=>$msgs,'options'=>$options,'state'=>$st,'pose'=>$pose,'visited'=>$this->visited,'actions'=>$actions];
 }
 /* Resumo WhatsApp click-to-chat: montado no backend, a partir do agendamento
    gravado (nunca de valores do navegador). Número só do config.php central;
    NÃO é envio automático nem WhatsApp Cloud API — o cliente ainda pressiona
    enviar no WhatsApp. Retorna null se o número configurado for inválido. */
 public function whatsappSummaryAction(int $appointmentId): ?array {
  $q=$this->p->prepare("SELECT a.code,a.client_name,a.date,a.time,a.price,
    s.name service_name,ct.name cut_name,b.name barber_name
    FROM appointments a JOIN services s ON s.id=a.service_id
    LEFT JOIN cuts ct ON ct.id=a.cut_id JOIN barbers b ON b.id=a.barber_id
    WHERE a.id=? AND a.status='confirmado'");
  $q->execute([$appointmentId]); $a=$q->fetch(); if(!$a) return null;
  $cfg=require dirname(__DIR__,2).'/config.php';
  $number=preg_replace('/\D/','',(string)($cfg['whatsapp']??''));
  if(!preg_match('/^[1-9][0-9]{9,14}$/',$number)) return null;
  $weekday=$this->weekday(strtotime($a['date']));
  $lines=['Olá! Acabei de agendar na Barbearia Dominus pelo Dom. 💈','',
   'Nome: '.$a['client_name'],
   'Serviço: '.$a['service_name']];
  if(!empty($a['cut_name'])) $lines[]='Corte: '.$a['cut_name'];
  $lines[]='Barbeiro: '.$a['barber_name'];
  $lines[]='Data: '.ucfirst($weekday).', '.date('d/m/Y',strtotime($a['date']));
  $lines[]='Horário: '.$a['time'];
  $lines[]='Valor: R$ '.number_format((float)$a['price'],2,',','.');
  $lines[]='Código do agendamento: '.$a['code'];
  $text=implode("\n",$lines);
  return ['type'=>'whatsapp','label'=>'ENVIAR RESUMO PELO WHATSAPP',
   'url'=>'https://wa.me/'.$number.'?text='.rawurlencode($text),
   'summary'=>$text,'code'=>$a['code']];
 }
 private function choice(array $st,string $choice,string $step): array {
  $msgs=[];
  if($choice==='node:humano') $choice='humano';
  if(str_starts_with($choice,'node:')){ $slug=substr($choice,5);
    $q=$this->p->prepare('SELECT * FROM flow_nodes WHERE slug=?');$q->execute([$slug]);$n=$q->fetch();
    if(!$n) return $this->out(['Esse bloco não foi localizado.'],[['Menu','menu']],$st,'pensar');
    $st['step']='menu'; $this->hit($slug);
    return $this->out([$this->render($n['message'],$st)],$this->opts($slug),$st,'joinha'); }
  if($choice==='menu'||$choice===''){ if($step==='menu'||$choice==='menu'){ $st['step']='menu'; return $this->out([$this->say('menu',$st)],$this->opts('menu'),$st,'apontar'); } }
  if($choice==='cortes'){ $st['step']='cortes'; $opts=[];
    foreach($this->cuts() as $c)$opts[]=['label'=>'✂️ '.$c['name'].' — R$ '.number_format($c['price'],0,',','.'),'value'=>'cut:'.$c['slug']];
    $opts[]=['label'=>'🤔 Fazer o quiz','value'=>'quiz']; $opts[]=['label'=>'Voltar ao menu','value'=>'menu'];
    return $this->out(['Catálogo Dominus: 15 cortes, '.($st['name']??'cliente Dominus').'. Selecione uma opção para prosseguir com o agendamento:'],$opts,$st,'apontar'); }
  if(str_starts_with($choice,'cut:')){ $cut=$this->cutBySlug(substr($choice,4));
    if(!$cut) return $this->out(['Esse corte não foi localizado no catálogo.'],[['✂️ Ver cortes','cortes'],['Menu','menu']],$st,'pensar');
    $st=$this->applyCut($st,$cut);
    $st['step']='barber'; return $this->out(['Excelente escolha. ✂️ '.$cut['name'].' — R$ '.number_format($cut['price'],0,',','.').'. '.$this->say('barbeiro',$st)],$this->barberOpts(),$st,'apontar'); }
  if($choice==='quiz') return $this->quizStart($st);
  if(str_starts_with($choice,'quiz_len:')){ $st['quiz_len']=substr($choice,9); $st['step']='quiz2';
    return $this->out(['Quanto à manutenção, qual nível de cuidado diário você prefere?'],
     [['🧘 Quase zero','quiz_maint:baixa'],['🪮 Normal, arrumo em casa','quiz_maint:media'],['🔥 Cuido todos os dias','quiz_maint:alta']],$st,'pensar'); }
  if(str_starts_with($choice,'quiz_maint:')){ $st['quiz_maint']=substr($choice,11); $st['step']='quiz3';
    return $this->out(['Por fim: qual estilo combina mais com você?'],
     [['👔 Clássica e alinhada','quiz_style:classico'],['😎 Moderna','quiz_style:moderno'],['🤘 Ousada e marcante','quiz_style:ousado']],$st,'pensar'); }
  if(str_starts_with($choice,'quiz_style:')){ $st['quiz_style']=substr($choice,11); $rec=$this->quizRecommend($st);
    $top=$rec[0]['cut']; $second=$rec[1]['cut']; $st['step']='quiz_done';
    return $this->out(['Após analisar suas preferências, '.($st['name']??'cliente Dominus').'. Minha recomendação para você é: '.$top['name'].' — '.$top['descr'].' R$ '.number_format($top['price'],0,',','.').', manutenção '.$top['maintenance'].'. Segunda opção: '.$second['name'].'.'],
     [['✂️ Agendar '.$top['name'],'cut:'.$top['slug']],['✂️ Prefiro '.$second['name'],'cut:'.$second['slug']],['Ver o catálogo completo','cortes']],$st,'comemorar'); }
  if($choice==='agendar'){ $this->hit('menu','📅 Agendar horário');
    if(!empty($st['access_context'])&&!empty($st['child_name'])){
     $st['service_id']=6; $st['service_name']=$this->serviceName(6);
     if(empty($st['pref'])) $st['pref']='manha';
     $st['step']='barber';
     return $this->out(['Perfeito, '.($st['name']??'cliente Dominus').'. Corte Infantil em atendimento exclusivo para o '.$st['child_name']
      .(!empty($st['sensory_notes'])?' ('.$st['sensory_notes'].')':'')
      .', preferencialmente no início da manhã. '.$this->say('barbeiro',$st)],$this->barberOpts(),$st,'apontar'); }
    $st['step']='service'; $msgs[]=$this->say('agendar',$st);
    $opts=array_map(fn($s)=>['label'=>$s['name'].' — R$ '.number_format($s['price'],0,',','.'),'value'=>'service:'.$s['id']],$this->services());
    return $this->out($msgs,$opts,$st,'apontar'); }
  if(str_starts_with($choice,'service:')){ $st['service_id']=(int)substr($choice,8); $st['service_name']=$this->serviceName($st['service_id']);
    if($st['service_name']==='') return $this->out(['Esse serviço não foi localizado.'],[['Menu','menu']],$st,'pensar');
    unset($st['cut_id'],$st['cut_name'],$st['cut_slug'],$st['price']);
    if($st['service_id']===1){ $st['step']='combo'; $msgs[]=$this->say('combo',$st);
      return $this->out($msgs,[['🔥 Agendar o combo','service:3'],['Somente o corte','barber_step']],$st,'joinha'); }
    $st['step']='barber'; $msgs[]=$this->say('barbeiro',$st); return $this->out($msgs,$this->barberOpts(),$st,'apontar'); }
  if($choice==='barber_step'){ $st['step']='barber'; return $this->out([$this->say('barbeiro',$st)],$this->barberOpts(),$st,'apontar'); }
  if(str_starts_with($choice,'barber:')){ $st['barber_id']=(int)substr($choice,7); $st['barber_name']='';
    foreach($this->barbers() as $b) if($b['id']==$st['barber_id'])$st['barber_name']=$b['name'];
    if($st['barber_name']==='') return $this->out(['Esse barbeiro não foi localizado.'],[['Menu','menu']],$st,'pensar');
    if(!empty($st['date'])) return $this->times($st);
    $st['step']='day'; $msgs[]=$this->say('dia',$st); $opts=[];
    for($i=0;$i<7;$i++){ $d=strtotime("+$i days"); if(date('w',$d)==='0')continue; $opts[]=['label'=>ucfirst($this->weekday($d)).' '.date('d/m',$d),'value'=>'day:'.date('Y-m-d',$d)]; }
    return $this->out($msgs,$opts,$st,'apontar'); }
  if(str_starts_with($choice,'day:')){ $st['date']=substr($choice,4);
    if(!$this->validDate($st['date'])) return $this->out(['Esse dia não está disponível, '.($st['name']??'cliente Dominus').'. A casa não abre aos domingos. Selecione outra data:'],[['Ver dias','day_back'],['Menu','menu']],$st,'pensar');
    return $this->times($st); }
  if($choice==='fila'){
    if($gate=$this->requirePhone($st,'fila','Para entrar na fila de espera e receber o aviso de vaga, informe seu WhatsApp (DDD e número).')) return $gate;
    $this->hit('fila');
    $dup=$this->p->prepare("SELECT COUNT(*) FROM waitlist WHERE phone=? AND barber_id=? AND date=? AND COALESCE(status,'aguardando')='aguardando'");
    $dup->execute([$st['phone']??'',$st['barber_id']??1,$st['date']??date('Y-m-d')]);
    if(!(int)$dup->fetchColumn())
     $this->p->prepare("INSERT INTO waitlist(name,phone,service_id,barber_id,date,created_at,status) VALUES(?,?,?,?,?,?,'aguardando')")
      ->execute([$st['name']??'Cliente',$st['phone']??'',$st['service_id']??1,$st['barber_id']??1,$st['date']??date('Y-m-d'),date('c')]);
    $st['step']='menu';
    return $this->out([$this->say('fila',$st).' Se surgir uma vaga nesse dia, o aviso ficará registrado no sistema e será apresentado quando você retornar com seu telefone. 🔔'],
     $this->opts('menu'),$st,'joinha'); }
  if(str_starts_with($choice,'time:')){ $st['time']=substr($choice,5);
    if(!in_array($st['time'],['09:00','10:00','11:00','13:00','14:00','15:00','16:00','17:00','18:00','19:00'],true)
       ||empty($st['date'])||!$this->validDate($st['date']))
     return $this->out(['Horário inválido. Selecione uma opção da lista:'],[['Ver dias','day_back'],['Menu','menu']],$st,'pensar'); $st['when']=date('d/m',strtotime($st['date'])).' às '.$st['time'];
    $st['step']='confirm';
    if(!empty($st['reschedule_id']))
     return $this->out(['Remarcar para '.date('d/m',strtotime($st['date'])).' às '.$st['time'].' com '.$st['barber_name'].'? O valor previamente confirmado permanecerá o mesmo.'],
      [['✅ Confirmar remarcação','confirm_yes'],['Trocar horário','day_back']],$st,'pensar');
    $quote=$this->priceQuote($st,$st['time']);
    $opts=[['✅ Confirmar','confirm_yes'],['Trocar horário','day_back']];
    $have=$quote['client']?(int)$quote['client']['credits']:0;
    if($have>0&&empty($st['use_credit']))
     array_splice($opts,1,0,[['👑 Usar 1 crédito (−até R$ 45)','club_use_booking']]);
    if(!empty($st['use_credit'])) array_splice($opts,1,0,[['Não usar crédito','club_no_credit']]);
    return $this->out([$this->say('confirmar',$st),
     'Valor confirmado: R$ '.number_format($quote['price'],2,',','.')
     .($quote['labels']?' ('.implode(' · ',$quote['labels']).')':'').'.'],$opts,$st,'pensar'); }
  if($choice==='club_use_booking'||$choice==='club_no_credit'){
    $st['use_credit']=$choice==='club_use_booking'?1:0;
    return $this->choice($st,'time:'.($st['time']??''),'time'); }
  if($choice==='cancelar_menu'){ $st['step']='menu';
    return $this->out(['Deseja cancelar ou remarcar? Selecione uma opção e solicitarei o código do agendamento.'],
     [['🗓️ Remarcar','remarcar_menu'],['❌ Cancelar','cancelar_so'],['Voltar','menu']],$st,'pensar'); }
  if($choice==='remarcar_menu'){ $st['step']='reschedule_code';
    return $this->out(['Informe o código do agendamento (ex.: DOM-AB12CD34EF), por gentileza.'],[['Voltar ao menu','menu']],$st,'pensar'); }
  if($choice==='cancelar_so'){ $st['step']='cancel_code';
    return $this->out(['Informe o código do agendamento (ex.: DOM-AB12CD34EF), por gentileza.'],[['Voltar ao menu','menu']],$st,'pensar'); }
  if($choice==='indicacao_usar'){ $st['step']='referral_code';
    return $this->out(['Informe o código recebido (ex.: DOM-CARLOS) para validarmos e aplicarmos 15% ao seu próximo agendamento. 🎁'],
     [['Voltar ao menu','menu']],$st,'pensar'); }
  if($choice==='day_back'||$choice==='dia'){ $st['step']='day'; $opts=[]; for($i=0;$i<7;$i++){$d=strtotime("+$i days");if(date('w',$d)==='0')continue;$opts[]=['label'=>ucfirst($this->weekday($d)).' '.date('d/m',$d),'value'=>'day:'.date('Y-m-d',$d)];}
    return $this->out([$this->say('dia',$st)],$opts,$st,'apontar'); }
  if($choice==='confirm_yes'){
    if(empty($st['reschedule_id'])&&$this->validDate((string)($st['date']??''))
     &&in_array((string)($st['time']??''),['09:00','10:00','11:00','13:00','14:00','15:00','16:00','17:00','18:00','19:00'],true)
     &&!(($st['date']??'')===date('Y-m-d')&&($st['time']??'')<=date('H:i'))
     &&!$this->validPhone($this->normalizePhone((string)($st['phone']??'')))){
     $st['pending_after_verify']='confirm_booking'; $st['step']='phone';
     return $this->out(['Para confirmar a reserva, informe seu WhatsApp (DDD e número). O nome é opcional.'],[],$st,'pensar'); }
    return $this->book($st); }
  if($choice==='bebidas'){ $st['step']='menu';
    return $this->out([$this->say('bebidas',$st)],$this->opts('bebidas'),$st,'joinha'); }
  if($choice==='bebidas_cardapio'){ $st['step']='bebidas';
    $lines=[]; foreach($this->drinks() as $d)
     $lines[]=$d['emoji'].' '.$d['name'].' — '.((float)$d['price']>0?'R$ '.number_format($d['price'],2,',','.'):'cortesia da casa')
      .((int)$d['stock']<=0?' (esgotou)':'');
    return $this->out([$this->say('bebidas-cardapio',$st),implode("\n",$lines)],$this->drinkOpts(),$st,'apontar'); }
  if(str_starts_with($choice,'drink:')){ $id=(int)substr($choice,6);
    $q=$this->p->prepare('SELECT * FROM drinks WHERE id=?');$q->execute([$id]);$d=$q->fetch();
    if(!$d||(int)$d['stock']<=0) return $this->out(['Essa bebida está esgotada no momento. Deseja escolher outra do cardápio?'],
     [['🥤 Ver cardápio','bebidas_cardapio'],['Menu','menu']],$st,'pensar');
    if($d['category']==='alcool') $age=' (exclusivamente para maiores de 18 anos)'; else $age='';
    $code=Extras::uniqueCode($this->p,'BEB-','orders');
    $this->p->exec('BEGIN IMMEDIATE');
    try{ $u=$this->p->prepare('UPDATE drinks SET stock=stock-1 WHERE id=? AND stock>0');$u->execute([$id]);
     if($u->rowCount()===0){ $this->p->exec('ROLLBACK');
      return $this->out(['Essa bebida está esgotada no momento. Deseja escolher outra?'],[['🥤 Ver cardápio','bebidas_cardapio'],['Menu','menu']],$st,'pensar'); }
     $this->p->prepare('INSERT INTO orders(code,client_name,phone,items,total,created_at) VALUES(?,?,?,?,?,?)')
      ->execute([$code,mb_substr($st['name']??'Cliente',0,60),preg_replace('/\D/','',$st['phone']??''),
       json_encode([['id'=>$id,'name'=>$d['name'],'qty'=>1,'price'=>$d['price'],'drink'=>true]],JSON_UNESCAPED_UNICODE),$d['price'],date('c')]);
     $this->p->exec('COMMIT');
    }catch(\Throwable $e){ $this->p->exec('ROLLBACK'); throw $e; }
    $st['drink_name']=$d['name']; $st['step']='menu';
    return $this->out([$this->say('bebida-anotada',$st).$age],$this->opts('bebida-anotada'),$st,'comemorar'); }
  if(in_array($choice,['acessibilidade','crianca_neuro','horario_calmo','pagamento','estacionamento','wifi','acompanhante','atraso','primeira_vez','alergia','crianca_corte','fila_info','horarios_livres','catalogo_oferta'],true)){
    $slug=str_replace('_','-',$choice); $st['step']='menu';
    return $this->out([$this->directAnswer($this->say($slug,$st),$st,$step)],$this->opts($slug),$st,'joinha'); }
  if($choice==='lembrete'){
    if($gate=$this->requirePhone($st,'lembrete','Certamente. 🔔 Para registrar o lembrete, informe seu WhatsApp (DDD e número).')) return $gate;
    $next=$this->isVerified($st)?$this->nextAppointment($this->normalizePhone((string)$st['phone'])):null;
    $msgs=[$this->say('lembrete',$st)];
    if($next) $msgs[]='Seu próximo horário: '.date('d/m',strtotime($next['date'])).' às '.$next['time'].' (código '.$next['code'].').';
    else $msgs[]='Registrarei sua preferência e o lembrete será aplicado à sua reserva.';
    $st['step']='menu'; return $this->out($msgs,$this->opts('lembrete'),$st,'pensar'); }
  if(str_starts_with($choice,'lembrete:')){ $min=(int)substr($choice,9);
    if(!in_array($min,[15,30,60,120,1440],true)) return $this->out(['Antecedência inválida. Selecione uma opção da lista:'],
     $this->opts('lembrete'),$st,'pensar');
    if($gate=$this->requirePhone($st,'lembrete:'.$min,'Perfeito. 🔔 Informe seu WhatsApp (DDD e número) para registrarmos o lembrete.')) return $gate;
    $phone=$this->normalizePhone((string)$st['phone']);
    $next=$this->nextAppointment($phone);
    // PARAM_INT: parâmetro em texto não casa com o INTEGER no SQLite e o DELETE falhava em silêncio
    $del=$this->p->prepare("DELETE FROM reminders WHERE phone=? AND status='pendente' AND COALESCE(appointment_id,0)=?");
    $del->bindValue(1,$phone,PDO::PARAM_STR);
    $del->bindValue(2,(int)($next['id']??0),PDO::PARAM_INT);
    $del->execute();
    $this->p->prepare('INSERT INTO reminders(phone,name,appointment_id,minutes_before,status,created_at) VALUES(?,?,?,?,?,?)')
     ->execute([$phone,mb_substr($st['name']??'Cliente',0,60),$next['id']??null,$min,'pendente',date('c')]);
    $st['reminder_minutes']=$min; $st['reminder_label']=$this->reminderLabel($min); $st['reminder_phone']=$phone; $st['step']='menu';
    $msgs=[$this->say('lembrete-confirmado',$st)];
    if($next&&$this->isVerified($st)) $msgs[]='O lembrete será aplicado ao seu horário de '.date('d/m',strtotime($next['date'])).' às '.$next['time'].'.';
    return $this->out($msgs,$this->opts('lembrete-confirmado'),$st,'comemorar'); }
  if($choice==='loja'){ $this->hit('menu','🛍️ Loja Dominus'); $st['step']='shop'; $msgs[]=$this->say('loja',$st); $opts=[];
    foreach($this->products() as $pr){ if($pr['stock']>0)$opts[]=['label'=>$pr['emoji'].' '.$pr['name'].' — R$ '.number_format($pr['price'],2,',','.'),'value'=>'product:'.$pr['id']]; }
    $opts[]=['label'=>'Voltar ao menu','value'=>'menu']; return $this->out($msgs,$opts,$st,'apontar'); }
  if(str_starts_with($choice,'product:')){ $id=(int)substr($choice,8); $s=$this->p->prepare('SELECT * FROM products WHERE id=?');$s->execute([$id]);$pr=$s->fetch();
    if(!$pr||$pr['stock']<=0){ return $this->out(['Esse produto está esgotado no momento. Deseja escolher outro?'],[['🛍️ Ver loja','loja'],['Menu','menu']],$st,'pensar'); }
    $code=Extras::uniqueCode($this->p,'PED-','orders'); $st['code']=$code; $st['total']=(float)$pr['price'];
    $this->p->exec('BEGIN IMMEDIATE');
    try{ $u=$this->p->prepare('UPDATE products SET stock=stock-1 WHERE id=? AND stock>0');$u->execute([$id]);
     if($u->rowCount()===0){ $this->p->exec('ROLLBACK');
      return $this->out(['Esse produto está esgotado no momento. Deseja escolher outro?'],[['🛍️ Ver loja','loja'],['Menu','menu']],$st,'pensar'); }
     $this->p->prepare('INSERT INTO orders(code,client_name,phone,items,total,created_at) VALUES(?,?,?,?,?,?)')
       ->execute([$code,mb_substr($st['name']??'Cliente',0,60),preg_replace('/\D/','',$st['phone']??''),json_encode([['id'=>$id,'name'=>$pr['name'],'qty'=>1,'price'=>$pr['price']]],JSON_UNESCAPED_UNICODE),$pr['price'],date('c')]);
     $this->p->exec('COMMIT');
    }catch(\Throwable $e){ $this->p->exec('ROLLBACK'); throw $e; }
    $this->tag($st,'comprador'); $st['step']='menu';
    return $this->out([$this->say('pedido',$st)],$this->opts('menu'),$st,'comemorar'); }
  if($choice==='clube'){ $this->hit('menu','👑 Clube Dominus'); $st['step']='club';
    $vc=$this->verifiedClient($st);
    $lvl=Extras::level($vc?(int)($vc['club_points']??0):0);
    $lvlMsg=$vc?'Seu nível: '.$lvl['icon'].' '.$lvl['name'].' · '.$lvl['points'].' pts'.($lvl['next']?' · restam '.($lvl['next']-$lvl['points']).' para o próximo nível':' · nível máximo!').' Benefício: '.$lvl['benefit'].'.'
     :'Níveis do Clube: Bronze, Ouro e Dominus, com créditos e prioridade na agenda.';
    return $this->out([$this->say('clube',$st),$lvlMsg],
     [['👑 Assinar o Clube','club_join'],['Usar 1 crédito','club_use'],['Voltar','menu']],$st,'joinha'); }
  if($choice==='club_join'){
    if($gate=$this->requirePhone($st,'club_join','Para aderir ao Clube e liberar seus créditos, informe seu WhatsApp (DDD e número).')) return $gate;
    $st=$this->ensureClient($st);
    $cli=$this->claimedClient($st);
    if($cli&&(int)$cli['club']===1){ $st['step']='menu';
     return $this->out(['Você já é membro do Clube, '.($st['name']??'cliente Dominus').'! 👑 Os 4 créditos de adesão são concedidos uma única vez. Deseja agendar utilizando um deles?'],
      [['📅 Agendar','agendar'],['Menu','menu']],$st,'joinha'); }
    $u=$this->p->prepare('UPDATE clients SET club=1,credits=credits+4,club_joined_at=? WHERE phone=? AND COALESCE(club,0)=0');
    $u->execute([date('c'),$this->normalizePhone((string)$st['phone'])]);
    $this->tag($st,'clube'); $st['step']='menu';
    return $this->out(['Sua adesão ao Clube Dominus foi confirmada, '.($st['name']??'cliente Dominus')
     .'! 👑 4 créditos na conta (cada um abate até R$ 45 num agendamento) e prioridade na agenda.'],
     $this->opts('menu'),$st,'comemorar'); }
  if($choice==='club_use'){
    if($gate=$this->requirePhone($st,'club_use','Para utilizar um crédito, informe seu WhatsApp (DDD e número).')) return $gate;
    $cli=$this->claimedClient($st);
    $have=$cli?(int)$cli['credits']:0;
    if($have>0){ $st['use_credit']=1;
     $m='Perfeito. 👑 Um crédito foi reservado para o próximo agendamento, com abatimento de até R$ 45. Ele será debitado somente após a confirmação. Deseja agendar agora?'; }
    else $m='Você ainda não possui créditos. Ao aderir ao Clube, liberaremos 4 créditos imediatamente. 👑';
    $st['step']='menu'; return $this->out([$m],[['📅 Agendar','agendar'],['Menu','menu']],$st,'joinha'); }
  if($choice==='indicacao'){
    if($gate=$this->requirePhone($st,'indicacao','Para gerar seu código de indicação, informe seu WhatsApp (DDD e número).')) return $gate;
    $st=$this->ensureClient($st);
    $cli=$this->claimedClient($st);
    $code=$cli['referral_code']??'';
    if(!$code){ $code='DOM-'.strtoupper(substr(preg_replace('/[^a-z]/i','',$st['name']??'AMIGO'),0,6));
     if(!empty($st['phone'])){
      $other=$this->p->prepare('SELECT COUNT(*) FROM clients WHERE referral_code=? AND phone<>?');
      $other->execute([$code,$st['phone']]);
      if((int)$other->fetchColumn()>0) $code.='-'.substr($st['phone'],-4);
      $this->p->prepare('UPDATE clients SET referral_code=? WHERE phone=?')->execute([$code,$st['phone']]); } }
    $st['code']=$code;
    $exists=$this->p->prepare("SELECT COUNT(*) FROM referrals WHERE code=?");
    $exists->execute([$code]);
    if(!(int)$exists->fetchColumn())
     $this->p->prepare("INSERT INTO referrals(code,from_name,to_name,created_at,status,from_phone) VALUES(?,?,?,?,'pendente',?)")
      ->execute([$code,$st['name']??'','',date('c'),$st['phone']??null]);
    $st['step']='menu';
    return $this->out([$this->say('indicacao',$st),
     'Seu convidado deverá selecionar “Tenho código de indicação” no menu e informar '.$code
     .' para receber 15% de desconto. Após a confirmação do agendamento, 1 crédito será adicionado à sua conta.'],
     $this->opts('menu'),$st,'comemorar'); }
  if($choice==='avaliacao'){ $st['step']='rating'; return $this->out([$this->say('avaliacao',$st)],
    [['⭐⭐⭐⭐⭐','stars:5'],['⭐⭐⭐⭐','stars:4'],['⭐⭐⭐','stars:3'],['⭐⭐','stars:2'],['⭐','stars:1']],$st,'pensar'); }
  if(str_starts_with($choice,'stars:')){ $st['stars']=max(1,min(5,(int)substr($choice,6)));
    if($st['stars']<=2){ $this->p->prepare('INSERT INTO alerts(type,message,created_at) VALUES(?,?,?)')->execute(['avaliacao_baixa',($st['name']??'Cliente').' avaliou com '.$st['stars'].' estrela(s)',date('c')]);
      $st['step']='menu'; return $this->out([$this->say('gerente',$st)],$this->opts('menu'),$st,'pensar'); }
    $st['step']='rating_comment'; return $this->out(['Agradecemos a nota. ⭐ Conte-nos o que você mais apreciou no atendimento:'],[],$st,'comemorar'); }
  if($choice==='humano'){ $this->p->prepare('INSERT INTO alerts(type,message,created_at) VALUES(?,?,?)')->execute(['humano',($st['name']??'Cliente').' pediu atendimento humano',date('c')]);
    return $this->humanOut($st,[$this->say('humano',$st).' Pode escrever sua mensagem aqui no campo abaixo.']); }
  $st['step']='menu'; return $this->out([$this->say('menu',$st)],$this->opts('menu'),$st,'apontar');
 }
 private function quizStart(array $st): array { $st['step']='quiz1';
  return $this->out(['Vamos identificar o corte ideal para você, '.($st['name']??'cliente Dominus').'. São apenas três perguntas. Primeira: qual comprimento você prefere?'],
   [['✂️ Curto, bem prático','quiz_len:curto'],['💈 Médio, equilibrado','quiz_len:medio'],['🦁 Longo, com presença','quiz_len:longo']],$st,'pensar'); }
 private function times(array $st): array {
  $dur=$this->durationFor($st);
  $free=$this->freeTimes((int)$st['barber_id'],$st['date'],$dur,(int)($st['reschedule_id']??0));
  if(!empty($st['pref'])){
   $f=array_values(array_filter($free,fn($t)=>$st['pref']==='manha'?$t<'12:00':$t>='13:00'));
   if(!$f){ $st['step']='menu'; $periodo=$st['pref']==='manha'?'de manhã':'à tarde';
    return $this->out(['Nesse dia, não há horário '.$periodo.' disponível para este serviço ('.$dur.' min), '
     .($st['name']??'cliente Dominus').'. Você pode entrar na fila de espera ou selecionar outro dia.'],
     [['⏳ Entrar na fila de espera','fila'],['Escolher outro dia','day_back'],['Menu','menu']],$st,'pensar'); }
   $free=$f; }
  if(!$free){ $st['step']='menu'; return $this->out([$this->say('lotado',$st)],$this->opts('lotado'),$st,'pensar'); }
  $st['step']='time';
  $opts=array_map(function($t)use($st){ $q=$this->priceQuote($st,$t);
   return ['label'=>'🕐 '.$t.' · R$ '.number_format($q['price'],2,',','.')
    .($q['labels']?' ('.implode(' · ',$q['labels']).')':''),'value'=>'time:'.$t];},$free);
  return $this->out([$this->say('horario',$st).' (serviço de '.$dur.' min, sem sobrepor ninguém)'],$opts,$st,'apontar'); }
 private function book(array $st): array {
  $barberId=(int)($st['barber_id']??0); $serviceId=(int)($st['service_id']??1);
  $date=(string)($st['date']??''); $time=(string)($st['time']??'');
  $allowed=['09:00','10:00','11:00','13:00','14:00','15:00','16:00','17:00','18:00','19:00'];
  $bq=$this->p->prepare('SELECT name FROM barbers WHERE id=?');$bq->execute([$barberId]);$barberName=$bq->fetchColumn();
  $sq=$this->p->prepare('SELECT name,price,duration FROM services WHERE id=?');$sq->execute([$serviceId]);$service=$sq->fetch();
  if(!$barberName||!$service||!$this->validDate($date)||!in_array($time,$allowed,true)
     ||($date===date('Y-m-d')&&$time<=date('H:i'))){
   return $this->out(['Esse dia ou horário não está disponível, '.($st['name']??'cliente Dominus').'. A casa não abre aos domingos e horários passados não podem ser reservados. Selecione outro dia:'],
    [['Ver dias','day_back'],['Menu','menu']],$st,'pensar'); }
  $st['barber_name']=$barberName;
  $duration=$this->durationFor($st);
  // remarcação pelo Dom: mesmo agendamento, novo intervalo validado por duração
  if(!empty($st['reschedule_id'])){
   $id=(int)$st['reschedule_id'];
   $aq=$this->p->prepare("SELECT * FROM appointments WHERE id=? AND status='confirmado'");$aq->execute([$id]);$old=$aq->fetch();
   if(!$old){ $st['step']='menu'; return $this->out(['Esse agendamento não está mais ativo.'],$this->opts('menu'),$st,'pensar'); }
   if(!$this->isVerified($st)||$this->normalizePhone((string)$old['phone'])!==$st['verified_phone']){
    $st['step']='menu';
    return $this->out(['Esse agendamento não corresponde ao telefone informado. Remarcação recusada. 🔒'],
     $this->opts('menu'),$st,'pensar'); }
   $this->p->exec('BEGIN IMMEDIATE');
   try{
    if(Extras::overlaps($this->p,$barberId,$date,$time,$duration,$id)){ $this->p->exec('ROLLBACK');
     return $this->out(['Esse horário coincide com outro atendimento ('.$duration.' min). Selecione outra opção:'],
      [['Ver horários','day:'.$date]],$st,'pensar'); }
    $this->p->prepare('UPDATE appointments SET date=?,time=?,duration=? WHERE id=?')
     ->execute([$date,$time,$duration,$id]);
    $this->p->exec('COMMIT');
   }catch(\Throwable $e){ $this->p->exec('ROLLBACK'); throw $e; }
   $notified=($old['date']!==$date||$old['time']!==$time)
    ?Extras::notifyWaitlist($this->p,(int)$old['barber_id'],$old['date'],$old['time']):null;
   $st['code']=$old['code'];$st['when']=date('d/m',strtotime($date)).' às '.$time;
   unset($st['reschedule_id'],$st['reschedule_code']); $st['step']='menu';
   $msgs=['Agendamento remarcado, '.($st['name']??'cliente Dominus').'! ✅ '.$st['service_name'].' com '.$barberName.', '
    .$st['when'].'. Código continua '.$old['code'].'.'];
   if($notified) $msgs[]='O horário anterior foi comunicado a '.$notified['name'].', da fila de espera. 🔔';
   $wa=$this->whatsappSummaryAction($id); $actions=[];
   if($wa){ $actions[]=$wa;
    $msgs[]='Deseja enviar o resumo à barbearia? Selecione ENVIAR RESUMO PELO WHATSAPP: o aplicativo abrirá com a mensagem preparada para envio.'; }
   return $this->out($msgs,$this->opts('menu'),$st,'comemorar',$actions); }
  $cutId=null;
  if(!empty($st['cut_id'])){ $cq=$this->p->prepare('SELECT id,name FROM cuts WHERE id=?');$cq->execute([(int)$st['cut_id']]);$cut=$cq->fetch();
   if($cut){ $cutId=(int)$cut['id']; $st['cut_name']=$cut['name']; $st['service_name']='Corte '.$cut['name']; } }
  if(empty($st['service_name'])) $st['service_name']=$service['name'];
  $referralCode=!empty($st['referral_code'])?strtoupper((string)$st['referral_code']):null;
  if($referralCode&&$this->referralError($st,$referralCode)){ $referralCode=null; unset($st['referral_code']); }
  // preço SEMPRE do banco + benefícios reais (crédito/aniversário/retorno/indicação)
  $quote=$this->priceQuote($st,$time); $price=$quote['price'];
  $phone=preg_replace('/\D/','',$st['phone']??'');
  $code=Extras::uniqueCode($this->p,'DOM-','appointments'); $st['code']=$code;
  $this->p->exec('BEGIN IMMEDIATE');
  try{
   if(Extras::overlaps($this->p,$barberId,$date,$time,$duration)){ $this->p->exec('ROLLBACK');
    return $this->out(['Esse horário já está ocupado (coincide com outro atendimento de '.$duration.' min. Selecione outra opção:'],
     [['Ver horários','day:'.$date]],$st,'pensar'); }
   $creditUsed=0;
   if($quote['credit']>0&&$phone!==''){
    $u=$this->p->prepare('UPDATE clients SET credits=credits-1 WHERE phone=? AND credits>0');
    $u->execute([$phone]); $creditUsed=$u->rowCount()>0?1:0;
    if(!$creditUsed){ $price=round($price+$quote['credit'],2); } }
   elseif($quote['credit']>0){ $price=round($price+$quote['credit'],2); }
   foreach($quote['claims'] as [$kind,$ref])
    $this->p->prepare('INSERT OR IGNORE INTO benefit_claims(phone,kind,ref,created_at) VALUES(?,?,?,?)')
     ->execute([$phone,$kind,$ref,date('c')]);
   $benefits=implode(' · ',$quote['labels']);
   $notes=!empty($st['access_context'])?trim('Atendimento exclusivo'.(!empty($st['child_name'])?' — criança: '.$st['child_name']:'').(!empty($st['sensory_notes'])?'; '.$st['sensory_notes']:'')):'';
   $this->p->prepare('INSERT INTO appointments(code,client_name,phone,service_id,barber_id,date,time,price,created_at,cut_id,duration,benefits,credit_used,referral_code,notes)
    VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
    ->execute([$code,mb_substr($st['name']??'Cliente',0,60),$phone,$serviceId,$barberId,$date,$time,$price,
     date('c'),$cutId,$duration,$benefits,$creditUsed,$referralCode,$notes]);
   $apptId=(int)$this->p->lastInsertId();
   if($notes!=='') $this->p->prepare('INSERT INTO alerts(type,message,created_at) VALUES(?,?,?)')
    ->execute(['acessibilidade','🧩 '.$notes.' — agendamento '.$code.' em '.date('d/m',strtotime($date)).' às '.$time,date('c')]);
   if(!empty($st['reminder_minutes'])&&($this->isVerified($st)||($st['reminder_phone']??'')===$phone))
    $this->p->prepare('INSERT INTO reminders(phone,name,appointment_id,minutes_before,status,created_at) VALUES(?,?,?,?,?,?)')
     ->execute([$phone,mb_substr($st['name']??'Cliente',0,60),$apptId,(int)$st['reminder_minutes'],'pendente',date('c')]);
   if($referralCode){
    $rq=$this->p->prepare("SELECT * FROM referrals WHERE code=? AND COALESCE(status,'pendente')='pendente' ORDER BY id DESC");
    $rq->execute([$referralCode]); $ref=$rq->fetch();
    $transitioned=false;
    if($ref){ $ru=$this->p->prepare("UPDATE referrals SET status='usado',to_name=?,to_phone=?,used_at=? WHERE id=? AND COALESCE(status,'pendente')='pendente'");
      $ru->execute([mb_substr($st['name']??'Cliente',0,60),$phone,date('c'),$ref['id']]);
      $transitioned=$ru->rowCount()>0; }
    else{ $this->p->prepare("INSERT INTO referrals(code,from_name,to_name,created_at,status,to_phone,used_at)
      VALUES(?,?,?,?, 'usado',?,?)")
      ->execute([$referralCode,'',mb_substr($st['name']??'Cliente',0,60),date('c'),$phone,date('c')]);
      $transitioned=true; }
    // crédito pra quem indicou: só na transição pendente->usado, nunca duplicado
    $owner=$this->p->prepare('SELECT name,phone FROM clients WHERE referral_code=?');
    $owner->execute([$referralCode]); $owner=$owner->fetch();
    if($transitioned&&$owner&&$owner['phone']!==$phone)
     $this->p->prepare('UPDATE clients SET credits=credits+1 WHERE referral_code=? AND phone<>?')
      ->execute([$referralCode,$phone]);
    if($transitioned&&$owner&&$owner['phone']&&$owner['phone']!==$phone)
     $this->p->prepare('INSERT INTO notifications(phone,name,type,message,created_at) VALUES(?,?,?,?,?)')
      ->execute([$owner['phone'],$owner['name'],'indicacao',
       '🎁 Sua indicação foi confirmada. '.($st['name']??'Seu convidado').' agendou com seu código e 1 crédito foi adicionado à sua conta.',date('c')]);
   }
   $this->p->exec('COMMIT');
  }catch(\Throwable $e){ $this->p->exec('ROLLBACK'); throw $e; }
  // histórico/pontos do cliente só mudam com telefone verificado: agendar
  // digitando o número de outro não pode mexer no cadastro dele
  if($this->isVerified($st)) $this->p->prepare('UPDATE clients SET barber_id=?,last_service=?,last_visit=?,last_cut_slug=COALESCE(?,last_cut_slug),club_points=club_points+10 WHERE phone=?')
   ->execute([$barberId,$st['service_name'],date('Y-m-d'),$st['cut_slug']??null,$st['verified_phone']]);
  $this->tag($st,'agendou'); $st['step']='menu';
  unset($st['use_credit'],$st['referral_code']);
  
  $prod=Extras::recommendProduct($this->p,$st['cut_slug']??null);
  $msgs=[$this->say('confirmado',$st)];
  $msgs[]='Valor confirmado: R$ '.number_format($price,2,',','.')
   .($quote['labels']?' ('.implode(' · ',$quote['labels']).')':'')
   .'. Serviço de '.$duration.' min, horário reservado com exclusividade.';
  $opts=[['🔔 Lembrar-me antes do horário','lembrete'],['🥤 Bebida para a visita','bebidas'],['Voltar ao menu','menu']];
  if($prod){ $msgs[]='Para preservar o acabamento do '.($st['cut_name']??'corte').' , recomendamos '.$prod['name'].' por R$ '.number_format($prod['price'],2,',','.').'. Podemos reservar para retirada no dia do atendimento.';
   array_unshift($opts,['🛍️ Quero '.$prod['name'],'product:'.$prod['id']]); }
  $wa=$this->whatsappSummaryAction((int)$apptId); $actions=[];
  if($wa){ $actions[]=$wa;
   $msgs[]='Deseja enviar o resumo à barbearia? Selecione ENVIAR RESUMO PELO WHATSAPP: o aplicativo abrirá com a mensagem preparada para envio.'; }
  return $this->out($msgs,$opts,$st,'comemorar',$actions); }
 private function tag(array $st,string $tag): void { if(!$this->isVerified($st))return;
  $c=$this->clientByPhone($st['phone']); if(!$c)return; $tags=array_filter(explode(',',$c['tags'])); if(!in_array($tag,$tags))$tags[]=$tag;
  $this->p->prepare('UPDATE clients SET tags=? WHERE phone=?')->execute([implode(',',$tags),$st['phone']]); }
 private function weekday(int $ts): string { return ['domingo','segunda','terça','quarta','quinta','sexta','sábado'][(int)date('w',$ts)]; }
}
