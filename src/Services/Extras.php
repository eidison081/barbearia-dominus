<?php
namespace Dominus\Services;
use PDO;
/* Módulos Dominus Completo (17/12/2026): fila, clube, preço dinâmico,
   previsão, relatório e recomendação do Dom vendedor. */
class Extras {
 /* Código único com 10 caracteres aleatórios + checagem no banco. */
 public static function uniqueCode(PDO $p,string $prefix,string $table): string {
  $table=in_array($table,['appointments','orders'],true)?$table:'orders';
  $chars='ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
  for($i=0;$i<20;$i++){ $rand=''; for($j=0;$j<10;$j++)$rand.=$chars[random_int(0,strlen($chars)-1)];
   $code=$prefix.$rand;
   $q=$p->prepare("SELECT COUNT(*) FROM $table WHERE code=?"); $q->execute([$code]);
   if((int)$q->fetchColumn()===0) return $code; }
  return $prefix.strtoupper(bin2hex(random_bytes(5))); }
 public static function sameOrigin(?string $origin,string $host,string $scheme='http'): bool {
  if(!$origin) return true;
  return rtrim($origin,'/')===$scheme.'://'.$host; }
 public static function level(int $points): array {
  if($points>=500) return ['name'=>'Dominus','icon'=>'♛','points'=>$points,'next'=>null,'progress'=>100,
   'benefit'=>'Corte grátis no aniversário, prioridade máxima e 20% na loja'];
  if($points>=200) return ['name'=>'Ouro','icon'=>'🥇','points'=>$points,'next'=>500,
   'progress'=>min(100,round(100*($points-200)/300)),
   'benefit'=>'Barba grátis 1x/mês, prioridade na agenda e 10% na loja'];
  return ['name'=>'Bronze','icon'=>'🥉','points'=>$points,'next'=>200,
   'progress'=>min(100,round(100*$points/200)),
   'benefit'=>'Créditos a cada corte e desconto fora de pico'];
 }
 /* Horário nobre 17h–19h: +10% (selo). Fora de pico (9h–11h, 13h–15h):
    membro do Clube paga 15% menos. Demonstrativo e transparente. */
 public static function dynamicPrice(float $base,string $time,bool $club): array {
  $h=(int)substr($time,0,2);
  if($h>=17&&$h<=19) return ['price'=>round($base*1.10,2),'label'=>'🔥 horário nobre +10%','kind'=>'nobre'];
  if($club&&(($h>=9&&$h<=11)||($h>=13&&$h<=15)))
   return ['price'=>round($base*0.85,2),'label'=>'👑 Clube fora de pico −15%','kind'=>'clube'];
  return ['price'=>$base,'label'=>'','kind'=>'normal'];
 }
 public static function queue(PDO $p): array {
  $rows=$p->query("SELECT q.id,q.name,q.barber_id,q.service,q.status,q.created_at,b.name barber FROM queue_entries q LEFT JOIN barbers b ON b.id=q.barber_id
   WHERE q.status IN('aguardando','chamado','na-cadeira') ORDER BY q.id")->fetchAll();
  $dur=[]; foreach($p->query('SELECT name,duration FROM services')->fetchAll() as $r)$dur[$r['name']]=(int)$r['duration'];
  foreach($p->query('SELECT name,duration FROM cuts')->fetchAll() as $r)$dur[$r['name']]=(int)$r['duration'];
  $eta=0;
  foreach($rows as $i=>&$r){ $r['position']=$i+1; $r['eta_min']=$eta; $r['duration']=$dur[$r['service']]??40;
   $eta+=$r['duration'];
   $r['alert']=$i===1?'Falta apenas um cliente antes do seu atendimento. ✂️':($i===0?'É a sua vez!':''); }
  unset($r);
  return $rows;
 }
 /* Intervalos [início,fim): duração real do serviço/corte, almoço 12–13h e fechamento 20h. */
 public static function minutes(string $t): int { return (int)substr($t,0,2)*60+(int)substr($t,3,2); }
 public static function overlaps(PDO $p,int $barber,string $date,string $time,int $duration,int $excludeId=0): bool {
  $start=self::minutes($time); $end=$start+max(1,$duration);
  if($end>20*60) return true;
  if($start<13*60&&$end>12*60) return true; // almoço
  $s=$p->prepare("SELECT a.id,a.time,COALESCE(a.duration,ct.duration,sv.duration,40) dur FROM appointments a
   LEFT JOIN services sv ON sv.id=a.service_id LEFT JOIN cuts ct ON ct.id=a.cut_id
   WHERE a.barber_id=? AND a.date=? AND a.status='confirmado' AND a.id<>?");
  $s->execute([$barber,$date,$excludeId]);
  foreach($s->fetchAll() as $a){ $as=self::minutes($a['time']); $ae=$as+max(1,(int)$a['dur']);
   if($start<$ae&&$as<$end) return true; }
  $bl=$p->prepare('SELECT time FROM barber_blocks WHERE barber_id=? AND date=?');$bl->execute([$barber,$date]);
  foreach($bl->fetchAll() as $b){ $bs=self::minutes($b['time']); if($start<$bs+60&&$bs<$end) return true; }
  return false;
 }
 /* Vaga liberada: avisa o primeiro da fila de espera que cabe no intervalo. */
 public static function notifyWaitlist(PDO $p,int $barber,string $date,string $time): ?array {
  $w=$p->prepare("SELECT * FROM waitlist WHERE barber_id=? AND date=? AND COALESCE(status,'aguardando')='aguardando' ORDER BY id");
  $w->execute([$barber,$date]);
  foreach($w->fetchAll() as $row){
   $d=$p->prepare('SELECT duration FROM services WHERE id=?');$d->execute([(int)$row['service_id']]);
   $dur=(int)($d->fetchColumn()?:40);
   if(self::overlaps($p,$barber,$date,$time,$dur)) continue;
   $bq=$p->prepare('SELECT name FROM barbers WHERE id=?');$bq->execute([$barber]);
   $msg='🔔 Abriu vaga, '.$row['name'].'! '.date('d/m',strtotime($date)).' às '.$time.' com '.$bq->fetchColumn()
     .'. Fale com o Dom para concluir a reserva. (aviso demonstrativo no sistema)';
   $p->prepare("UPDATE waitlist SET status='avisado',notified_at=?,notified_message=? WHERE id=?")
     ->execute([date('c'),$msg,$row['id']]);
   $p->prepare('INSERT INTO notifications(phone,name,type,message,created_at) VALUES(?,?,?,?,?)')
     ->execute([$row['phone'],$row['name'],'fila_espera',$msg,date('c')]);
   $p->prepare('INSERT INTO alerts(type,message,created_at) VALUES(?,?,?)')
     ->execute(['fila_espera','Vaga avisada na fila de espera: '.$row['name'].' '.date('d/m',strtotime($date)).' '.$time,date('c')]);
   return ['id'=>(int)$row['id'],'name'=>$row['name'],'message'=>$msg]; // sem telefone no retorno/JSON
  }
  return null;
 }
 public static function recommendProduct(PDO $p,?string $cutSlug): ?array {
  $map=['degrade'=>2,'taper-fade'=>2,'texturizado'=>2,'pompadour'=>2,'undercut'=>2,'social'=>5,
   'americano'=>5,'razor-part'=>5,'samurai'=>1,'surfista'=>1,'mullet'=>1,'jaca'=>2,'moicano'=>2,
   'buzz-cut'=>3,'militar'=>3];
  $id=$map[$cutSlug??'']??2;
  $s=$p->prepare('SELECT * FROM products WHERE id=? AND stock>0');$s->execute([$id]);
  return $s->fetch()?:null;
 }
 /* Previsão: média histórica por dia da semana x faixa, com sugestão. */
 public static function todayRecife(): string {
  return (new \DateTimeImmutable('now',new \DateTimeZone('America/Recife')))->format('Y-m-d'); }
 public static function forecast(PDO $p,?string $today=null): array {
  $today=$today?:self::todayRecife();
  $q=$p->prepare("SELECT date,time FROM appointments WHERE status='confirmado' AND date<?");
  $q->execute([$today]); $rows=$q->fetchAll();
  $grid=[];$days=['Dom','Seg','Ter','Qua','Qui','Sex','Sáb'];
  foreach($rows as $r){ $d=(int)date('w',strtotime($r['date']));$h=(int)substr($r['time'],0,2);
   $band=$h<12?'manhã':($h<17?'tarde':'noite'); $grid[$d][$band]=($grid[$d][$band]??0)+1; }
  $max=1;foreach($grid as $g)foreach($g as $v)$max=max($max,$v);
  $peak=null;$weak=null;
  foreach($grid as $d=>$g)foreach($g as $band=>$v){
   if(!$peak||$v>$peak['v'])$peak=['day'=>$days[$d],'band'=>$band,'v'=>$v];
   if($d>0&&(!$weak||$v<$weak['v']))$weak=['day'=>$days[$d],'band'=>$band,'v'=>$v]; }
  return ['grid'=>$grid,'days'=>$days,'max'=>$max,'peak'=>$peak,'weak'=>$weak,
   'suggestion'=>$weak?'Condição especial '.$weak['day'].' de '.$weak['band'].': Clube com −15% fora dos horários de maior procura.':''];
 }
 /* Lembretes da vaga: vencidos viram aviso registrado no sistema
    (demo). Em produção, o mesmo disparo vai por WhatsApp/SMS. */
 public static function dueReminders(PDO $p,?int $now=null): array {
  $now=$now?:time(); $out=[];
  $rows=$p->query("SELECT r.*,a.code,a.date,a.time,a.barber_id FROM reminders r
   LEFT JOIN appointments a ON a.id=r.appointment_id
   WHERE r.status='pendente' ORDER BY r.id")->fetchAll();
  foreach($rows as $r){ if(empty($r['date'])) continue;
   $when=strtotime($r['date'].' '.$r['time']); if($when===false) continue;
   if($now>=$when-(int)$r['minutes_before']*60&&$now<$when) $out[]=$r; }
  return $out; }
 public static function dispatchReminders(PDO $p,?int $now=null): int {
  $n=0;
  foreach(self::dueReminders($p,$now) as $r){
   $bq=$p->prepare('SELECT name FROM barbers WHERE id=?');$bq->execute([(int)$r['barber_id']]);
   $msg='🔔 Lembrete Dominus, '.$r['name'].'! Faltam cerca de '.$r['minutes_before']
    .' minutos para o seu horário: hoje às '.$r['time'].' com '.$bq->fetchColumn()
    .' (código '.$r['code'].'). Recomendamos chegar cinco minutos antes; o café é cortesia da casa. ☕ (aviso demonstrativo no sistema)';
   $p->prepare('INSERT INTO notifications(phone,name,type,message,created_at) VALUES(?,?,?,?,?)')
    ->execute([$r['phone'],$r['name'],'lembrete',$msg,date('c')]);
   $p->prepare("UPDATE reminders SET status='enviado',sent_at=? WHERE id=? AND status='pendente'")
    ->execute([date('c'),$r['id']]);
   $n++; }
  return $n; }
 public static function report(PDO $p,?string $today=null): array {
  $today=$today?:self::todayRecife();
  $since=date('Y-m-d',strtotime($today.' -13 days'));
  $rev=(float)$p->query("SELECT COALESCE(SUM(price),0) FROM appointments WHERE status='confirmado'")->fetchColumn();
  $sales=(float)$p->query('SELECT COALESCE(SUM(total),0) FROM orders')->fetchColumn();
  $n=(int)$p->query("SELECT COUNT(*) FROM appointments WHERE status='confirmado'")->fetchColumn();
  $bd=$p->prepare("SELECT date,COALESCE(SUM(price),0) v,COUNT(*) c FROM appointments
   WHERE status='confirmado' AND date>=? AND date<=? GROUP BY date ORDER BY date");
  $bd->execute([$since,$today]); $byDay=$bd->fetchAll();
  $topBarber=$p->query("SELECT b.name,COUNT(a.id) c,COALESCE(SUM(a.price),0) v FROM barbers b
   LEFT JOIN appointments a ON a.barber_id=b.id AND a.status='confirmado' GROUP BY b.id ORDER BY v DESC LIMIT 1")->fetch();
  $topService=$p->query("SELECT COALESCE('Corte '||ct.name,s.name) name,COUNT(*) c FROM appointments a
   JOIN services s ON s.id=a.service_id LEFT JOIN cuts ct ON ct.id=a.cut_id
   WHERE a.status='confirmado' GROUP BY 1 ORDER BY c DESC LIMIT 1")->fetch();
  $tq=$p->prepare("SELECT COALESCE(SUM(price),0) FROM appointments WHERE status='confirmado' AND date=?");
  $tq->execute([$today]); $todayRev=(float)$tq->fetchColumn();
  return ['revenue'=>$rev,'sales'=>$sales,'total'=>$rev+$sales,'appointments'=>$n,
   'ticket'=>$n?round($rev/$n,2):0,'byDay'=>$byDay,'topBarber'=>$topBarber,
   'topService'=>$topService,'today'=>$todayRev,'todayDate'=>$today,'commissionToday'=>round($todayRev*0.40,2)];
 }

 public static function parseMoneyCents($v): ?int {
  if(is_int($v)||is_float($v)){ $c=(int)round($v*100); return ($c>=0&&$c<=10000000)?$c:null; }
  $s=trim((string)$v); if($s===''||preg_match('/^-/',$s)) return null;
  $s=str_replace(['R$',' '],'',$s);
  if(preg_match('/^\d+$/',$s)) $c=(int)$s*100;
  elseif(preg_match('/^\d+,\d{1,2}$/',$s)){ [$a,$b]=explode(',',$s); $c=(int)$a*100+(int)str_pad($b,2,'0'); }
  elseif(preg_match('/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/',$s)){ $s=str_replace('.','',$s); [$a,$b]=array_pad(explode(',',$s),2,'0'); $c=(int)$a*100+(int)str_pad($b,2,'0'); }
  elseif(preg_match('/^\d+\.\d{1,2}$/',$s)){ [$a,$b]=explode('.',$s); $c=(int)$a*100+(int)str_pad($b,2,'0'); }
  else return null;
  return ($c>=0&&$c<=10000000)?$c:null; }
 public static function rateLimit(PDO $p,string $bucket,int $limit,int $window=60,?int $now=null): bool {
  $now=$now?:time(); $key=hash('sha256',$bucket);
  $p->exec('BEGIN IMMEDIATE');
  try{ $q=$p->prepare('SELECT hits,window_start FROM rate_limits WHERE bucket=?');$q->execute([$key]);$r=$q->fetch();
   if(!$r||$now-(int)$r['window_start']>=$window){ $p->prepare('INSERT INTO rate_limits(bucket,hits,window_start) VALUES(?,1,?) ON CONFLICT(bucket) DO UPDATE SET hits=1,window_start=excluded.window_start')->execute([$key,$now]); $ok=true; }
   elseif((int)$r['hits']>=$limit){ $ok=false; }
   else{ $p->prepare('UPDATE rate_limits SET hits=hits+1 WHERE bucket=?')->execute([$key]); $ok=true; }
   $p->exec('COMMIT'); return $ok;
  }catch(\Throwable $e){ $p->exec('ROLLBACK'); throw $e; } }
 public static function stripImageMetadata(string $bin,string $mime): string {
  if($mime==='image/jpeg'&&str_starts_with($bin,"\xFF\xD8")){
   $out="\xFF\xD8"; $i=2; $len=strlen($bin);
   while($i+4<=$len){ if($bin[$i]!=="\xFF"){ return $bin; } $marker=ord($bin[$i+1]);
    if($marker===0xDA){ return $out.substr($bin,$i); }
    $segLen=(ord($bin[$i+2])<<8)+ord($bin[$i+3]); if($segLen<2||$i+2+$segLen>$len) return $bin;
    // APP1..APP15 (EXIF/XMP) e COM saem; APP0/JFIF fica
    if(!(($marker>=0xE1&&$marker<=0xEF)||$marker===0xFE)) $out.=substr($bin,$i,2+$segLen);
    $i+=2+$segLen; }
   return $out; }
  if($mime==='image/png'&&str_starts_with($bin,"\x89PNG\r\n\x1a\n")){
   $out=substr($bin,0,8); $i=8; $len=strlen($bin);
   while($i+12<=$len){ $n=unpack('N',substr($bin,$i,4))[1]; $type=substr($bin,$i+4,4);
    if($i+12+$n>$len) return $bin;
    if(!in_array($type,['eXIf','tEXt','iTXt','zTXt','tIME'],true)) $out.=substr($bin,$i,12+$n);
    $i+=12+$n; if($type==='IEND') break; }
   return $out; }
  if($mime==='image/webp'&&str_starts_with($bin,'RIFF')&&substr($bin,8,4)==='WEBP'){
   $chunks=''; $i=12; $len=strlen($bin);
   while($i+8<=$len){ $type=substr($bin,$i,4); $n=unpack('V',substr($bin,$i+4,4))[1]; $total=8+$n+($n%2);
    if($i+$total>$len) return $bin;
    if(!in_array($type,['EXIF','XMP '],true)) $chunks.=substr($bin,$i,$total);
    $i+=$total; }
   return 'RIFF'.pack('V',4+strlen($chunks)).'WEBP'.$chunks; }
  return $bin; }
}
