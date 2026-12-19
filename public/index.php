<?php
if(PHP_SAPI==='cli-server'){ $f=__DIR__.parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH); if(is_file($f)&&basename($f)!=='index.php') return false; }
spl_autoload_register(fn($c)=>file_exists($f=dirname(__DIR__).'/src/'.str_replace(['Dominus\\','\\'],['','/'],$c).'.php')?require $f:null);
use Dominus\Models\Db; use Dominus\Services\Flow; use Dominus\Services\Extras;
$cfg=require dirname(__DIR__).'/config.php'; date_default_timezone_set($cfg['timezone']);
/* F2: headers de segurança (CSP libera inline porque o host dá 403 em .js externo) */
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; img-src 'self' data: blob:; connect-src 'self'; frame-ancestors 'self'; base-uri 'self'; form-action 'self'");
/* F2: CSRF sem barreira — token nasce na sessão e vai automático nas chamadas
   da própria página; professor não digita senha nem código. */
if(session_status()!==PHP_SESSION_ACTIVE){
 $sp=session_save_path(); if(!$sp||!is_dir($sp)||!is_writable($sp)) session_save_path(sys_get_temp_dir());
 ini_set('session.use_strict_mode','1');
 session_start(['cookie_httponly'=>true,'cookie_samesite'=>'Lax','cookie_path'=>'/',
  'cookie_secure'=>!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off']); }
if(empty($_SESSION['csrf'])) $_SESSION['csrf']=bin2hex(random_bytes(32));
$GLOBALS['csrf']=$_SESSION['csrf'];
require dirname(__DIR__).'/views/layout.php';
$p=Db::pdo(); $uri=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)??'/';
$method=$_SERVER['REQUEST_METHOD']??'GET';
$json=function($d,$code=200){http_response_code($code);header('Content-Type: application/json; charset=utf-8');echo json_encode($d,JSON_UNESCAPED_UNICODE);};
$raw=file_get_contents('php://input');
if(strlen($raw)>4000000){ $json(['ok'=>false,'error'=>'Pedido grande demais.'],413); exit; }
$body=json_decode($raw,true);
if($body===null&&trim($raw)!==''&&trim($raw)!=='null'&&str_starts_with($uri,'/api/')){
 $json(['ok'=>false,'error'=>'JSON inválido.'],400); exit; }
$body=is_array($body)?$body:[];
$money=fn($v)=>'R$ '.number_format((float)$v,2,',','.');
$e=fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
$csrfOk=hash_equals($_SESSION['csrf'],$_SERVER['HTTP_X_CSRF_TOKEN']??'');
$sameOrigin=true;
if(!empty($_SERVER['HTTP_ORIGIN'])){
 $scheme=(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')?'https':'http';
 $sameOrigin=Extras::sameOrigin($_SERVER['HTTP_ORIGIN'],$_SERVER['HTTP_HOST']??'',$scheme); }
if(str_starts_with($uri,'/api/')&&$method==='POST'&&(!$csrfOk||!$sameOrigin)){
 $json(['ok'=>false,'error'=>'Sessão expirada. Recarrega a página e tenta de novo.'],403); exit; }
if(str_starts_with($uri,'/api/')&&$method==='POST'){
 $bucket=$uri.'|'.($_SERVER['REMOTE_ADDR']??'local');
 $limit=in_array($uri,['/api/teia/restore','/api/teia/delete'],true)?10
  :(str_starts_with($uri,'/api/painel/')||str_starts_with($uri,'/api/teia/')
    ||in_array($uri,['/api/fila/avancar','/api/lembretes/disparar'],true)?60
  :(in_array($uri,['/api/checkout','/api/avaliar','/api/fila'],true)?30:180));
 if(!Extras::rateLimit($p,$bucket,$limit,60)){ $json(['ok'=>false,'error'=>'Muitas tentativas seguidas. Respira 1 minutinho e tenta de novo.'],429); exit; } }
/* demo_open_access=false fecha Painel/Teia/TV e APIs administrativas.
   Com true (avaliação do professor) tudo segue aberto, sem senha, com
   dados fictícios — limitação documentada no README, não é produção. */
$adminApi=str_starts_with($uri,'/api/teia')||str_starts_with($uri,'/api/painel/')
 ||in_array($uri,['/api/fila/avancar','/api/lembretes/disparar'],true);
if(empty($cfg['demo_open_access'])&&$adminApi){
 $json(['ok'=>false,'error'=>'Demonstração pública desativada: área administrativa fechada.'],403); exit; }
if(empty($cfg['demo_open_access'])&&in_array($uri,['/painel','/teia','/tv'],true)){
 http_response_code(403); head('Demonstração desativada');
 echo '<section class="blk"><h2>Área de demonstração desativada</h2><p>O Painel, a Teia e o Modo TV só ficam abertos com <code>demo_open_access</code> ativo em <code>config.php</code>.</p></section>';
 foot($cfg); exit; }
$timesAll=['09:00','10:00','11:00','13:00','14:00','15:00','16:00','17:00','18:00','19:00'];
$validDate=function($date){ if(!is_string($date))return false;
 $d=DateTime::createFromFormat('Y-m-d',$date);
 return $d&&$d->format('Y-m-d')===$date&&$date>=date('Y-m-d')&&$date<=date('Y-m-d',strtotime('+'.Flow::MAX_BOOKING_DAYS.' days')); };

if($uri==='/api/flow'){ if($method!=='POST'){$json(['ok'=>false],405);exit;}
 /* estado do navegador é entrada não confiável: só chaves conhecidas,
    valores escalares e tamanhos limitados entram no fluxo */
 $state=[];
 if(is_array($body['state']??null)){
  $allowedState=['step','name','phone','verified_phone','verified_token','service_id','service_name',
   'cut_id','cut_name','cut_slug','barber_id','barber_name','date','time','when','pref','price','total',
   'code','credits','use_credit','referral_code','pending_after_verify','pending_code','code_attempts',
   'reschedule_id','reschedule_code','quiz_len','quiz_maint','quiz_style','stars','drink_name',
   'reminder_minutes','reminder_label','reminder_phone','access_context','child_name','sensory_notes',
   'intro','intro_done'];
  foreach($allowedState as $k){ $v=$body['state'][$k]??null;
   if(is_string($v)) $state[$k]=mb_substr($v,0,300);
   elseif(is_int($v)||is_float($v)||is_bool($v)) $state[$k]=$v; } }
 $flow=new Flow();
 try{
  $result=$flow->handle($state,mb_substr(trim((string)($body['input']??'')),0,500),
   mb_substr((string)($body['choice']??''),0,80));
 }catch(Throwable $ex){
  error_log('Dominus /api/flow: '.$ex->getMessage());
  $json(['messages'=>['Pedimos desculpas: ocorreu uma instabilidade momentânea. Selecione uma opção para continuarmos.'],
   'options'=>[['label'=>'Voltar ao menu','value'=>'menu']],'state'=>['step'=>'menu'],
   'pose'=>'pensar','visited'=>[],'actions'=>[]],500); exit; }
 if($flow->isVerified($result['state'])) $_SESSION['verified_phone']=$result['state']['verified_phone'];
 $json($result); exit; }
if($uri==='/api/teia'){ if($method!=='GET'){$json(['ok'=>false],405);exit;} $nodes=$p->query('SELECT slug,type,title,message,options,x,y,passes,clicks,COALESCE(keywords,"") keywords,COALESCE(custom,0) custom FROM flow_nodes')->fetchAll();
 $json(['nodes'=>$nodes,'validation'=>Extras::validateTeia($nodes),
 'versions'=>$p->query('SELECT id,label,created_at FROM flow_versions ORDER BY id DESC LIMIT 20')->fetchAll()]); exit; }
if($uri==='/api/teia/save'||$uri==='/api/teia/create'||$uri==='/api/teia/delete'){
 if($method!=='POST'){$json(['ok'=>false],405);exit;}
 $slug=mb_strtolower(trim((string)($body['slug']??'')));
 if($uri==='/api/teia/delete'){
  $q=$p->prepare('SELECT custom FROM flow_nodes WHERE slug=?');$q->execute([$slug]);$row=$q->fetch();
  if(!$row||!(int)$row['custom']){$json(['ok'=>false,'error'=>'Somente blocos criados por você podem ser excluídos; os blocos da casa são permanentes.'],422);exit;}
  $nodes=$p->query('SELECT * FROM flow_nodes')->fetchAll();
  $p->exec('BEGIN IMMEDIATE');
  try{
   $p->prepare('INSERT INTO flow_versions(label,snapshot,created_at) VALUES(?,?,?)')->execute(['Antes de excluir '.$slug,json_encode($nodes,JSON_UNESCAPED_UNICODE),date('c')]);
   /* nenhuma opção pode apontar para bloco excluído: volta ao menu */
   foreach($nodes as $n){ if($n['slug']===$slug) continue;
    $opts=json_decode((string)$n['options'],true)?:[]; $changed=false;
    foreach($opts as &$o) if(($o[1]??'')==='node:'.$slug){ $o[1]='menu'; $changed=true; }
    unset($o);
    if($changed) $p->prepare('UPDATE flow_nodes SET options=? WHERE slug=?')
     ->execute([json_encode($opts,JSON_UNESCAPED_UNICODE),$n['slug']]); }
   $p->prepare('DELETE FROM flow_nodes WHERE slug=? AND custom=1')->execute([$slug]);
   $p->exec('COMMIT');
  }catch(Throwable $ex){ $p->exec('ROLLBACK'); $json(['ok'=>false,'error'=>'Não foi possível excluir agora.'],500); exit; }
  $json(['ok'=>true]);exit; }
 $msg=trim((string)($body['message']??'')); $title=mb_substr(trim((string)($body['title']??'')),0,80);
 $keywords=mb_substr(trim((string)($body['keywords']??'')),0,300);
 $optionsRaw=$body['options']??null; $options=null;
 if(is_string($optionsRaw)){ $options=[];
  foreach(preg_split('/\R/',$optionsRaw) as $line){ $line=trim($line); if($line==='')continue;
   $parts=array_map('trim',explode('|',$line,2));
   if(count($parts)!==2||$parts[0]===''||mb_strlen($parts[0])>80||!preg_match('/^[a-z0-9_:\/-]{1,80}$/i',$parts[1])){
    $json(['ok'=>false,'error'=>'Opção inválida. Usa uma por linha: Rótulo | destino'],422);exit; }
   if($parts[1]==='node:'.$slug){
    $json(['ok'=>false,'error'=>'Opção não pode apontar para o próprio bloco (ciclo sem saída).'],422);exit; }
   if(str_starts_with($parts[1],'node:')){ $tq=$p->prepare('SELECT COUNT(*) FROM flow_nodes WHERE slug=?');$tq->execute([substr($parts[1],5)]);
    if(!(int)$tq->fetchColumn()){$json(['ok'=>false,'error'=>'Destino de bloco não existe: '.$parts[1]],422);exit;} }
   elseif(!Extras::teiaKnownAction($parts[1])){
    $json(['ok'=>false,'error'=>'Destino que o Dom não sabe executar: '.$parts[1]],422);exit; }
   $options[]=[$parts[0],$parts[1]]; }
  if(count($options)>12){$json(['ok'=>false,'error'=>'Máximo 12 opções por bloco.'],422);exit;} }
 if($msg===''||mb_strlen($msg)>1000){$json(['ok'=>false,'error'=>'Mensagem inválida (não salva vazio).'],422);exit;}
 /* gatilho duplicado entre blocos criados torna a conversa ambígua */
 if($keywords!==''){
  $mine=array_map(fn($k)=>Flow::normalizeText($k),array_filter(array_map('trim',explode(',',$keywords))));
  foreach($mine as $k) if(mb_strlen($k)<4){
   $json(['ok'=>false,'error'=>'Palavra-gatilho curta demais (mín. 4 letras): '.$k],422);exit; }
  $others=$p->prepare("SELECT slug,keywords FROM flow_nodes WHERE custom=1 AND slug<>? AND COALESCE(keywords,'')<>''");
  $others->execute([$slug]);
  foreach($others->fetchAll() as $o)
   foreach(array_filter(array_map('trim',explode(',',(string)$o['keywords']))) as $kw)
    if(in_array(Flow::normalizeText($kw),$mine,true)){
     $json(['ok'=>false,'error'=>'Gatilho "'.$kw.'" já usado pelo bloco '.$o['slug'].'.'],422);exit; } }
 $nodes=$p->query('SELECT * FROM flow_nodes')->fetchAll();
 if($uri==='/api/teia/create'){
  if(!preg_match('/^[a-z0-9-]{3,50}$/',$slug)||$title===''||$keywords===''){
   $json(['ok'=>false,'error'=>'Novo bloco precisa slug (a-z,0-9,-), título e palavras-gatilho.'],422);exit; }
  $exists=$p->prepare('SELECT COUNT(*) FROM flow_nodes WHERE slug=?');$exists->execute([$slug]);
  if((int)$exists->fetchColumn()){$json(['ok'=>false,'error'=>'Já existe bloco com esse slug.'],422);exit;}
  $p->prepare('INSERT INTO flow_versions(label,snapshot,created_at) VALUES(?,?,?)')->execute(['Antes de criar '.$slug,json_encode($nodes,JSON_UNESCAPED_UNICODE),date('c')]);
  $p->prepare('INSERT INTO flow_nodes(slug,type,title,message,options,x,y,keywords,custom) VALUES(?,?,?,?,?,?,?,?,1)')
   ->execute([$slug,'conversa',$title,$msg,json_encode($options?:[['Voltar ao menu','menu']],JSON_UNESCAPED_UNICODE),120,120,$keywords]);
  $json(['ok'=>true,'slug'=>$slug]);exit; }
 $exists=$p->prepare('SELECT * FROM flow_nodes WHERE slug=?');$exists->execute([$slug]);$cur=$exists->fetch();
 if(!$cur){$json(['ok'=>false,'error'=>'Bloco não encontrado.'],422);exit;}
 $p->prepare('INSERT INTO flow_versions(label,snapshot,created_at) VALUES(?,?,?)')->execute(['Antes de editar '.$slug,json_encode($nodes,JSON_UNESCAPED_UNICODE),date('c')]);
 $p->prepare('UPDATE flow_nodes SET message=?,title=?,keywords=?,options=? WHERE slug=?')
  ->execute([$msg,$title!==''?$title:$cur['title'],$keywords,
   $options===null?$cur['options']:json_encode($options,JSON_UNESCAPED_UNICODE),$slug]);
 $json(['ok'=>true]); exit; }
if($uri==='/api/teia/pos'){ $slug=(string)($body['slug']??'');
 if($method!=='POST'||!is_numeric($body['x']??null)||!is_numeric($body['y']??null)){$json(['ok'=>false],422);exit;}
 $p->prepare('UPDATE flow_nodes SET x=?,y=? WHERE slug=?')
  ->execute([max(-200,min(3000,(float)$body['x'])),max(-200,min(2600,(float)$body['y'])),$slug]);
 $json(['ok'=>true]); exit; }
if($uri==='/api/teia/restore'){
 if($method!=='POST'){$json(['ok'=>false],405);exit;}
 $versionId=$body['id']??null;
 if(!is_numeric($versionId)||(int)$versionId!=$versionId||(int)$versionId<=0){
  $json(['ok'=>false,'error'=>'Versão inválida.'],422);exit; }
 $s=$p->prepare('SELECT snapshot FROM flow_versions WHERE id=?');$s->execute([(int)$versionId]);
 $rawSnap=$s->fetchColumn();
 if($rawSnap===false){$json(['ok'=>false,'error'=>'Versão não encontrada.'],404);exit;}
 try{
  $result=Extras::restoreTeiaSnapshot($p,json_decode((string)$rawSnap,true),
   'Antes de restaurar versão '.(int)$versionId);
 }catch(InvalidArgumentException $ex){
  $json(['ok'=>false,'error'=>'Snapshot inválido, nada foi alterado: '.$ex->getMessage()],422);exit;
 }catch(Throwable $ex){ error_log('Dominus restore: '.$ex->getMessage());
  $json(['ok'=>false,'error'=>'Não foi possível restaurar agora; a Teia ficou como estava.'],500);exit; }
 $json(['ok'=>true]+$result); exit; }
if($uri==='/api/checkout'){ if($method!=='POST'){$json(['ok'=>false],405);exit;}
 $items=is_array($body['items']??null)?$body['items']:[];
 if(!$items||count($items)>20){$json(['ok'=>false,'error'=>'Carrinho vazio ou grande demais.'],422);exit;}
 $want=[]; foreach($items as $it){ $id=(int)($it['id']??0); $qty=$it['qty']??null;
  if($id<=0||!is_numeric($qty)||(int)$qty!=$qty||(int)$qty<1||(int)$qty>10){
   $json(['ok'=>false,'error'=>'Quantidade inválida (1 a 10 por produto).'],422);exit;}
  $want[$id]=($want[$id]??0)+(int)$qty; if($want[$id]>10){$json(['ok'=>false,'error'=>'Máximo 10 por produto.'],422);exit;} }
 $name=mb_substr(trim((string)($body['name']??'Cliente')),0,60)?:'Cliente';
 $phone=preg_replace('/\D/','',(string)($body['phone']??''));
 if($phone!==''&&(strlen($phone)<10||strlen($phone)>13)){$json(['ok'=>false,'error'=>'WhatsApp inválido (DDD + número).'],422);exit;}
 $checkoutKey=trim((string)($body['checkout_key']??''));
 if($checkoutKey!==''&&!preg_match('/^[A-Za-z0-9-]{16,80}$/',$checkoutKey)){$json(['ok'=>false,'error'=>'Chave do pedido inválida.'],422);exit;}
 if($checkoutKey!==''){ $eq=$p->prepare('SELECT code,total FROM orders WHERE checkout_key=?');$eq->execute([$checkoutKey]);$existing=$eq->fetch();
  if($existing){$json(['ok'=>true,'code'=>$existing['code'],'total'=>(float)$existing['total'],'duplicate'=>true]);exit;} }
 $totalCents=0;$lines=[];$code=Extras::uniqueCode($p,'PED-','orders');
 $p->exec('BEGIN IMMEDIATE');
 try{
  foreach($want as $id=>$qty){ $q=$p->prepare('SELECT * FROM products WHERE id=?');$q->execute([$id]);$pr=$q->fetch();
   if(!$pr){$p->exec('ROLLBACK');$json(['ok'=>false,'error'=>'Produto não encontrado.'],422);exit;}
   $u=$p->prepare('UPDATE products SET stock=stock-? WHERE id=? AND stock>=?');$u->execute([$qty,$id,$qty]);
   if($u->rowCount()===0){$p->exec('ROLLBACK');$json(['ok'=>false,'error'=>'Estoque insuficiente: '.$pr['name']],422);exit;}
   $totalCents+=(int)round((float)$pr['price']*100)*$qty;
   $lines[]=['id'=>(int)$pr['id'],'name'=>$pr['name'],'qty'=>$qty,'price'=>(float)$pr['price']]; }
  $total=$totalCents/100;
  $p->prepare('INSERT INTO orders(code,client_name,phone,items,total,created_at,checkout_key) VALUES(?,?,?,?,?,?,?)')
   ->execute([$code,$name,$phone,json_encode($lines,JSON_UNESCAPED_UNICODE),$total,date('c'),$checkoutKey!==''?$checkoutKey:null]);
  $p->exec('COMMIT');
 }catch(Throwable $ex){ $p->exec('ROLLBACK'); $json(['ok'=>false,'error'=>'Não foi possível concluir agora. Tente novamente.'],500); exit; }
 $json(['ok'=>true,'code'=>$code,'total'=>$total]); exit; }


if(str_starts_with($uri,'/api/painel/')&&in_array($uri,['/api/painel/produto','/api/painel/servico','/api/painel/pedido','/api/painel/alerta'],true)){
 if($method!=='POST'){$json(['ok'=>false],405);exit;}
 if($uri==='/api/painel/produto'){ $id=(int)($body['id']??0); $cents=Extras::parseMoneyCents($body['price']??'');
  $stock=$body['stock']??null;
  if($id<=0||$cents===null||$cents<=0||!is_numeric($stock)||(int)$stock!=$stock||(int)$stock<0||(int)$stock>9999){
   $json(['ok'=>false,'error'=>'Produto: preço ou estoque inválido.'],422);exit; }
  $u=$p->prepare('UPDATE products SET price=?,stock=? WHERE id=?');$u->execute([$cents/100,(int)$stock,$id]);
  if(!$u->rowCount()){$json(['ok'=>false,'error'=>'Produto não encontrado.'],404);exit;}
  $json(['ok'=>true]);exit; }
 if($uri==='/api/painel/servico'){ $id=(int)($body['id']??0); $cents=Extras::parseMoneyCents($body['price']??'');
  $duration=$body['duration']??null;
  if($id<=0||$cents===null||$cents<=0||!is_numeric($duration)||(int)$duration!=$duration||(int)$duration<10||(int)$duration>240){
   $json(['ok'=>false,'error'=>'Serviço: preço ou duração inválida (10–240 min).'],422);exit; }
  $u=$p->prepare('UPDATE services SET price=?,duration=? WHERE id=?');$u->execute([$cents/100,(int)$duration,$id]);
  if(!$u->rowCount()){$json(['ok'=>false,'error'=>'Serviço não encontrado.'],404);exit;}
  $json(['ok'=>true]);exit; }
 if($uri==='/api/painel/pedido'){ $id=(int)($body['id']??0); $status=(string)($body['status']??'');
  $allowed=['separando'=>['pronto','cancelado'],'pronto'=>['entregue','cancelado'],'entregue'=>[],'cancelado'=>[]];
  $q=$p->prepare('SELECT * FROM orders WHERE id=?');$q->execute([$id]);$order=$q->fetch();
  if(!$order){$json(['ok'=>false,'error'=>'Pedido não encontrado.'],404);exit;}
  if(!in_array($status,$allowed[$order['status']]??[],true)){
   $json(['ok'=>false,'error'=>'Transição de pedido inválida: '.$order['status'].' → '.$status],422);exit; }
  $p->exec('BEGIN IMMEDIATE');
  try{ $u=$p->prepare('UPDATE orders SET status=? WHERE id=? AND status=?');$u->execute([$status,$id,$order['status']]);
   if($u->rowCount()===0) throw new RuntimeException('status mudou');
   if($status==='cancelado'){ foreach(json_decode($order['items'],true)?:[] as $it){
     if(!empty($it['drink'])) $p->prepare('UPDATE drinks SET stock=stock+? WHERE id=?')->execute([(int)$it['qty'],(int)$it['id']]);
     else $p->prepare('UPDATE products SET stock=stock+? WHERE id=?')->execute([(int)$it['qty'],(int)$it['id']]); } }
   $p->exec('COMMIT');
  }catch(Throwable $ex){ $p->exec('ROLLBACK'); $json(['ok'=>false,'error'=>'Não foi possível atualizar o pedido.'],409);exit; }
  $json(['ok'=>true]);exit; }
 $id=(int)($body['id']??0);
 $u=$p->prepare('UPDATE alerts SET resolved=1 WHERE id=? AND resolved=0');$u->execute([$id]);
 $json(['ok'=>true,'resolved'=>$u->rowCount()>0]);exit; }

if($uri==='/api/avisos'){ if($method!=='GET'){$json(['ok'=>false],405);exit;} $phone=preg_replace('/\D/','',(string)($_GET['phone']??''));
 if(strlen($phone)<10){$json(['ok'=>false,'error'=>'Telefone inválido'],422);exit;}
 if(($_SESSION['verified_phone']??'')!==$phone){
  $json(['ok'=>false,'error'=>'Verificação de telefone necessária.'],403);exit;}
 $q=$p->prepare('SELECT type,message,created_at,seen FROM notifications WHERE phone=? ORDER BY id DESC LIMIT 20');
 $q->execute([$phone]); $json(['ok'=>true,'avisos'=>$q->fetchAll()]); exit; }
if($uri==='/api/lembretes/disparar'){ if($method!=='POST'){$json(['ok'=>false],405);exit;}
 $json(['ok'=>true,'enviados'=>Extras::dispatchReminders($p)]); exit; }
if($uri==='/api/fila'){
 if(!in_array($method,['GET','POST'],true)){$json(['ok'=>false],405);exit;}
 if($method==='POST'){
  $name=mb_substr(trim((string)($body['name']??'')),0,60);
  $phone=preg_replace('/\D/','',(string)($body['phone']??''));
  $barberId=(int)($body['barber_id']??1); $service=mb_substr(trim((string)($body['service']??'Corte')),0,60);
  $bq=$p->prepare('SELECT COUNT(*) FROM barbers WHERE id=?');$bq->execute([$barberId]);
  $sq=$p->prepare('SELECT COUNT(*) FROM services WHERE name=?');$sq->execute([$service]);
  $cq=$p->prepare('SELECT COUNT(*) FROM cuts WHERE name=?');$cq->execute([$service]);
  if(mb_strlen($name)<2){$json(['ok'=>false,'error'=>'Informe seu nome para entrar na fila.'],422);exit;}
  if($phone!==''&&(strlen($phone)<8||strlen($phone)>15)){$json(['ok'=>false,'error'=>'WhatsApp inválido.'],422);exit;}
  if(!(int)$bq->fetchColumn()||(!(int)$sq->fetchColumn()&&!(int)$cq->fetchColumn())){
   $json(['ok'=>false,'error'=>'Barbeiro ou serviço inválido.'],422);exit;}
  $p->prepare('INSERT INTO queue_entries(name,phone,barber_id,service,status,created_at) VALUES(?,?,?,?,?,?)')
   ->execute([$name,$phone,$barberId,$service,'aguardando',date('c')]);
  $id=(int)$p->lastInsertId(); $q=Extras::queue($p); $me=null; foreach($q as $r) if((int)$r['id']===$id)$me=$r;
  $json(['ok'=>true,'me'=>$me,'queue'=>$q]); exit; }
 $json(['queue'=>Extras::queue($p)]); exit; }
if($uri==='/api/fila/avancar'){ if($method!=='POST'){$json(['ok'=>false],405);exit;}
 $p->exec('BEGIN IMMEDIATE');
 try{
  $cur=$p->query("SELECT id FROM queue_entries WHERE status='na-cadeira' ORDER BY id LIMIT 1")->fetchColumn();
  if($cur)$p->prepare("UPDATE queue_entries SET status='atendido' WHERE id=?")->execute([$cur]);
  $next=$p->query("SELECT id FROM queue_entries WHERE status='aguardando' ORDER BY id LIMIT 1")->fetchColumn();
  if($next)$p->prepare("UPDATE queue_entries SET status='na-cadeira' WHERE id=?")->execute([$next]);
  $p->exec('COMMIT');
 }catch(Throwable $ex){ $p->exec('ROLLBACK'); $json(['ok'=>false,'error'=>'Não foi possível avançar a fila.'],500); exit; }
 $json(['ok'=>true,'queue'=>Extras::queue($p)]); exit; }
if($uri==='/api/painel/mover'){ if($method!=='POST'){$json(['ok'=>false],405);exit;}
 $id=(int)($body['id']??0);$time=(string)($body['time']??'');
 if(!in_array($time,$timesAll,true)){$json(['ok'=>false,'error'=>'Horário inválido'],422);exit;}
 $a=$p->prepare('SELECT * FROM appointments WHERE id=?');$a->execute([$id]);$a=$a->fetch();
 if(!$a){$json(['ok'=>false,'error'=>'Agendamento não encontrado'],404);exit;}
 if($a['date']<date('Y-m-d')||(int)date('w',strtotime($a['date']))===0){
  $json(['ok'=>false,'error'=>'Data passada ou domingo: não remarca.'],422);exit;}
 $dq=$p->prepare('SELECT COALESCE(?,ct.duration,sv.duration,40) FROM appointments a
  LEFT JOIN services sv ON sv.id=a.service_id LEFT JOIN cuts ct ON ct.id=a.cut_id WHERE a.id=?');
 $dq->execute([$a['duration']??null,$id]); $duration=(int)$dq->fetchColumn();
 if(Extras::overlaps($p,(int)$a['barber_id'],$a['date'],$time,$duration,$id)){
  $json(['ok'=>false,'error'=>'Horário sobrepõe outro atendimento ('.$duration.' min) ou está bloqueado'],422);exit;}
 $oldTime=$a['time'];
 $p->prepare('UPDATE appointments SET time=?,duration=? WHERE id=?')->execute([$time,$duration,$id]);
 $notified=$oldTime!==$time?Extras::notifyWaitlist($p,(int)$a['barber_id'],$a['date'],$oldTime):null;
 $json(['ok'=>true,'notified'=>$notified]); exit; }
if($uri==='/api/painel/folga'){ if($method!=='POST'){$json(['ok'=>false],405);exit;}
 $barberId=(int)($body['barber_id']??0);$date=(string)($body['date']??'');$time=(string)($body['time']??'');
 $bq=$p->prepare('SELECT COUNT(*) FROM barbers WHERE id=?');$bq->execute([$barberId]);
 if(!(int)$bq->fetchColumn()||!$validDate($date)||(int)date('w',strtotime($date))===0||!in_array($time,$timesAll,true)){
  $json(['ok'=>false,'error'=>'Folga inválida (confere barbeiro, data e horário).'],422);exit;}
 $dup=$p->prepare('SELECT COUNT(*) FROM barber_blocks WHERE barber_id=? AND date=? AND time=?');
 $dup->execute([$barberId,$date,$time]);
 if(!(int)$dup->fetchColumn())
  $p->prepare('INSERT INTO barber_blocks(barber_id,date,time,reason,created_at) VALUES(?,?,?,?,?)')
   ->execute([$barberId,$date,$time,mb_substr(trim((string)($body['reason']??'Folga')),0,80)?:'Folga',date('c')]);
 $json(['ok'=>true]); exit; }
if($uri==='/api/avaliar'){ if($method!=='POST'){$json(['ok'=>false],405);exit;}
 $stars=max(1,min(5,(int)($body['stars']??5)));$photo=null;
 $name=mb_substr(trim((string)($body['name']??'Cliente')),0,60)?:'Cliente';
 $comment=mb_substr(trim((string)($body['comment']??'')),0,500);
 $cutName=mb_substr(trim((string)($body['cut_name']??'')),0,60);
 if($cutName!==''){ $cq=$p->prepare('SELECT COUNT(*) FROM cuts WHERE name=?');$cq->execute([$cutName]);
  if(!(int)$cq->fetchColumn()) $cutName=''; }
 if(!empty($body['photo'])){
  if(!is_string($body['photo'])||!preg_match('#^data:image/(jpeg|png|webp);base64,#',$body['photo'],$m)){
   $json(['ok'=>false,'error'=>'Foto inválida: envie um arquivo JPG, PNG ou WebP.'],422);exit;}
  $bin=base64_decode(substr($body['photo'],strpos($body['photo'],',')+1),true);
  $info=$bin?@getimagesizefromstring($bin):false;
  $mimeOk=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
  if(!$bin||strlen($bin)>2000000||!$info||!isset($mimeOk[$info['mime']])
     ||$info['mime']!=='image/'.$m[1]||$info[0]>4000||$info[1]>4000){
   $json(['ok'=>false,'error'=>'Foto inválida ou grande demais (máx. 2 MB).'],422);exit;}
  $dir=dirname(__DIR__).'/storage/uploads';@mkdir($dir,0775,true);
  $fn='aval-'.date('YmdHis').'-'.bin2hex(random_bytes(6)).'.'.$mimeOk[$info['mime']];
  $bin=Extras::stripImageMetadata($bin,$info['mime']);
  if(file_put_contents($dir.'/'.$fn,$bin)===false){$json(['ok'=>false,'error'=>'Não foi possível salvar a foto agora.'],500);exit;}
  $photo='/uploads/'.$fn; }
 $p->prepare('INSERT INTO ratings(name,stars,comment,created_at,photo,cut_name) VALUES(?,?,?,?,?,?)')
  ->execute([$name,$stars,$comment,date('c'),$photo,$cutName]);
 if($stars<=2)$p->prepare('INSERT INTO alerts(type,message,created_at) VALUES(?,?,?)')
  ->execute(['avaliacao_baixa',$name.' avaliou com '.$stars.' estrela(s)',date('c')]);
 $json(['ok'=>true,'photo'=>$photo]); exit; }
if(str_starts_with($uri,'/api/')){$json(['ok'=>false,'error'=>'Rota de API não encontrada.'],404);exit;}
if(str_starts_with($uri,'/uploads/')){ $fn=basename($uri);
 if(!preg_match('/^aval-[A-Za-z0-9-]+\.(jpg|png|webp)$/',$fn)){http_response_code(404);exit;}
 $f=dirname(__DIR__).'/storage/uploads/'.$fn;
 if(is_file($f)){ $mime=['jpg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp'][pathinfo($fn,PATHINFO_EXTENSION)];
  header('Content-Type: '.$mime);header('X-Content-Type-Options: nosniff');readfile($f);exit;}
 http_response_code(404);exit; }
if($uri==='/avaliacoes'){ head('Avaliações com foto'); ?>
<section class="blk"><h2>Avaliações <em>com foto</em> ⭐</h2>
<form class="card" id="rate-form"><h3>Conte como foi sua experiência</h3>
<p><input name="name" required placeholder="Seu nome" aria-label="Seu nome">
<select name="stars" aria-label="Nota"><option value="5">⭐⭐⭐⭐⭐</option><option value="4">⭐⭐⭐⭐</option>
<option value="3">⭐⭐⭐</option><option value="2">⭐⭐</option><option value="1">⭐</option></select>
<select name="cut_name" aria-label="Corte"><?php $cutsAll=$p->query('SELECT name FROM cuts ORDER BY popularity DESC')->fetchAll();
foreach($cutsAll as $c):?><option><?=$e($c['name'])?></option><?php endforeach;?></select></p>
<p><input name="comment" placeholder="O que você mais apreciou?" aria-label="Comentário" class="full-input"></p>
<p><label>📸 Foto do corte <input type="file" id="rate-photo" accept="image/*"></label></p>
<button class="btn gold" type="submit">Publicar avaliação</button><p id="rate-msg" role="status"></p></form>
<div class="gallery-grid" id="gallery"><?php $gal=$p->query("SELECT * FROM ratings WHERE photo IS NOT NULL ORDER BY id DESC LIMIT 12")->fetchAll();
foreach($gal as $g):?><figure class="gallery-card"><img src="<?=$e($g['photo'])?>" alt="Foto do corte <?=$e($g['cut_name'])?>" loading="lazy" decoding="async" width="800" height="600">
<figcaption><strong><?=htmlspecialchars($g['name'])?></strong> <?=str_repeat('⭐',(int)$g['stars'])?><br>
<?=htmlspecialchars($g['comment'])?><br><small><?=$e($g['cut_name'])?></small></figcaption></figure><?php endforeach;?></div></section>
<script>
let photoData='';
document.querySelector('#rate-photo').addEventListener('change',e=>{const f=e.target.files[0];if(!f)return;
 const img=new Image();img.onload=()=>{const c=document.createElement('canvas');const sc=Math.min(1,800/img.width);
 c.width=img.width*sc;c.height=img.height*sc;c.getContext('2d').drawImage(img,0,0,c.width,c.height);
 photoData=c.toDataURL('image/jpeg',.82);};img.src=URL.createObjectURL(f);});
document.querySelector('#rate-form').addEventListener('submit',async e=>{e.preventDefault();
 const d=Object.fromEntries(new FormData(e.target));d.photo=photoData;
 const r=await(await fetch('/api/avaliar',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(d)})).json();
 document.querySelector('#rate-msg').textContent=r.ok?'✅ Avaliação publicada! Recarregando a galeria…':'⚠️ Erro ao publicar';
 if(r.ok)setTimeout(()=>location.reload(),700);});
</script>
<?php foot($cfg); exit; }

if($uri==='/simulador'){ head('Simulador de estilo'); ?>
<section class="blk"><h2>Simulador <em>de estilo</em> 🪞</h2>
<p>Envie sua foto, selecione o corte e baixe a moldura Dominus para compartilhar. A foto permanece no seu aparelho.</p>
<div class="sim-grid"><div class="card">
<p><label>📸 Sua foto <input type="file" id="sim-photo" accept="image/*"></label></p>
<p><label>Corte <select id="sim-cut"><?php $cutsAll=$p->query('SELECT * FROM cuts ORDER BY popularity DESC')->fetchAll();
foreach($cutsAll as $c):?><option value="<?=$e($c['name'])?>" data-img="/assets/img/cortes/<?=$e($c['img'])?>"><?=$e($c['name'])?></option><?php endforeach;?></select></label></p>
<p><button class="btn gold" id="sim-download" type="button">⬇️ Baixar imagem</button>
<button class="btn ghost" id="sim-share" type="button">📤 Compartilhar</button></p>
<p id="sim-msg" role="status"></p></div>
<canvas id="sim-canvas" width="800" height="1000" aria-label="Prévia do simulador"></canvas></div></section>
<script>
const cv=document.querySelector('#sim-canvas'),g=cv.getContext('2d');let userImg=null,cutImg=new Image();
function drawCover(img,focusY){ /* cover: preenche 800x760 sem distorcer (antes o corte era forcado a 800x760 e esticava) */
 const sc=Math.max(800/img.width,760/img.height),w=img.width*sc,h=img.height*sc;
 g.save();g.beginPath();g.rect(0,0,800,760);g.clip();
 g.drawImage(img,(800-w)/2,(760-h)*focusY,w,h);g.restore();}
function drawSim(){g.fillStyle='#0a0a0a';g.fillRect(0,0,800,1000);
 if(userImg&&userImg.width)drawCover(userImg,0.15);
 else if(cutImg.complete&&cutImg.width){ /* foto do corte inteira (contain) sobre fundo desfocado: sem esticar nem cortar o rosto */
  g.save();g.beginPath();g.rect(0,0,800,760);g.clip();
  try{g.filter='blur(30px) brightness(.65)';}catch(e){}
  const bs=Math.max(800/cutImg.width,760/cutImg.height);
  g.drawImage(cutImg,(800-cutImg.width*bs)/2,(760-cutImg.height*bs)*0.12,cutImg.width*bs,cutImg.height*bs);
  try{g.filter='none';}catch(e){}
  const fs=Math.min(800/cutImg.width,760/cutImg.height);
  g.drawImage(cutImg,(800-cutImg.width*fs)/2,(760-cutImg.height*fs)/2,cutImg.width*fs,cutImg.height*fs);
  g.restore();}
 g.strokeStyle='#d4a72c';g.lineWidth=14;g.strokeRect(14,14,772,972);
 g.fillStyle='#0a0a0a';g.fillRect(0,760,800,240);
 g.fillStyle='#f3c94f';g.font='700 54px Oswald, sans-serif';g.textAlign='center';
 g.fillText(document.querySelector('#sim-cut').value.toUpperCase(),400,845);
 g.fillStyle='#fff';g.font='600 34px Archivo, sans-serif';
 g.fillText('♛ BARBEARIA DOMINUS',400,905);
 g.fillStyle='#d4a72c';g.font='400 26px Archivo, sans-serif';
 g.fillText('Meu próximo estilo Dominus.',400,950);}
function loadCut(){const o=document.querySelector('#sim-cut').selectedOptions[0];
 cutImg=new Image();cutImg.onload=drawSim;cutImg.src=o.dataset.img;}
document.querySelector('#sim-cut').addEventListener('change',()=>{loadCut();drawSim();});
document.querySelector('#sim-photo').addEventListener('change',e=>{const f=e.target.files[0];if(!f)return;
 userImg=new Image();userImg.onload=drawSim;userImg.src=URL.createObjectURL(f);});
document.querySelector('#sim-download').onclick=()=>{const a=document.createElement('a');
 a.download='meu-estilo-dominus.png';a.href=cv.toDataURL('image/png');a.click();};
document.querySelector('#sim-share').onclick=async()=>{try{
 const blob=await new Promise(r=>cv.toBlob(r,'image/png'));
 const file=new File([blob],'meu-estilo-dominus.png',{type:'image/png'});
 if(navigator.canShare&&navigator.canShare({files:[file]}))
  await navigator.share({files:[file],title:'Meu estilo Dominus',text:'Meu próximo corte na Barbearia Dominus ♛'});
 else document.querySelector('#sim-msg').textContent='Compartilhamento indisponível neste dispositivo. Baixe a imagem para compartilhar.';
 }catch(e){}};
loadCut();drawSim();
</script>
<?php foot($cfg); exit; }

if($uri==='/tv'){ head('Modo TV'); $q=Extras::queue($p); $next=$q[1]??$q[0]??null; ?>
<section class="tv-screen"><p class="eyebrow">♛ Barbearia Dominus · ao vivo</p>
<h2 class="display giant">Fila da <em>casa</em></h2>
<div class="tv-grid"><div class="card"><h3>💈 Na cadeira / próximo</h3>
<p class="tv-next"><?=$next?htmlspecialchars($next['name']).' · '.htmlspecialchars($next['service']):'Cadeira disponível.'?></p>
<div id="tv-queue"><?php foreach($q as $r):?><p class="queue-row"><b><?=$e($r['position'])?>º</b>
<?=htmlspecialchars($r['name'])?> · <?=htmlspecialchars($r['service'])?>
<span><?=$r['status']==='na-cadeira'?'na cadeira':'≈ '.$r['eta_min'].' min'?></span></p><?php endforeach;?></div></div>
<div class="card tv-promo"><h3 id="tv-promo-title">👑 Clube Dominus</h3><p id="tv-promo-text">4 cortes por mês e prioridade total na agenda.</p></div></div>
<p><button class="btn gold big" onclick="document.documentElement.requestFullscreen&&document.documentElement.requestFullscreen()">⛶ Tela cheia</button></p></section>
<script>
const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const promos=[['👑 Clube Dominus','4 cortes por mês e prioridade total na agenda.'],
['🔥 Fora de pico','Membro do Clube paga 15% menos de manhã e no começo da tarde.'],
['🛍️ Loja Dominus','Pomada matte, óleo de barba e kit ritual na vitrine.'],
['🎁 Indique um amigo','Seu convidado recebe desconto e você ganha crédito no Clube.']];let pi=0;
setInterval(()=>{pi=(pi+1)%promos.length;
 document.querySelector('#tv-promo-title').textContent=promos[pi][0];
 document.querySelector('#tv-promo-text').textContent=promos[pi][1];},6000);
setInterval(async()=>{const d=await(await fetch('/api/fila')).json();
 document.querySelector('#tv-queue').innerHTML=(d.queue||[]).map(r=>
 `<p class="queue-row"><b>${r.position}º</b> ${esc(r.name)} · ${esc(r.service)}
 <span>${r.status==='na-cadeira'?'na cadeira':'≈ '+r.eta_min+' min'}</span></p>`).join('');},15000);
</script>
<?php foot($cfg); exit; }

$services=$p->query('SELECT * FROM services')->fetchAll();$barbers=$p->query('SELECT * FROM barbers')->fetchAll();$products=$p->query('SELECT * FROM products')->fetchAll();
if($uri==='/fluxo-whatsapp'||$uri==='/fluxo'){ fluxo_page($cfg); exit; }
if($uri==='/'){ head('Início'); ?>
<section class="hero">
 <div class="hero-photo" aria-hidden="true"></div>
 <div class="hero-shade" aria-hidden="true"></div>
 <button class="hero-dom" data-open-flow aria-label="Conversar com o Dom, mascote da Dominus">
  <img src="/assets/img/dom-acenar-livre.webp" width="360" height="405" fetchpriority="high" decoding="async" alt="Dom, mascote da Dominus acenando">
  <span class="dom-bubble">Estou à disposição</span></button>
 <div class="hero-in">
  <h1>DOMINUS</h1>
  <p class="hero-sub">Seu estilo, <strong>conduzido com excelência</strong>.</p>
  <p class="access-badge access-badge-hero"><img class="access-sign access-sign-sm" src="/assets/img/laco-neurodivergente.webp" width="640" height="992" alt="Laço de quebra-cabeça colorido, símbolo de atendimento a crianças neurodivergentes"> <span><strong>Atendemos crianças neurodivergentes</strong><small>atendimento exclusivo</small></span></p>
  <div class="cta"><button class="btn gold big" data-open-flow>💈 Agendar com o Dom</button>
  <a class="btn ghost big" href="/loja">Loja Dominus</a></div>
 </div>
 <div class="hero-stats"><div><b>15</b><span>cortes</span></div><div><b>3</b><span>barbeiros</span></div><div><b>1 min</b><span>para agendar</span></div><div><b>Clube</b><span>4 cortes/mês</span></div></div>
</section>
<div class="marquee" aria-hidden="true"><div class="marquee-track"><?php for($i=0;$i<2;$i++):?><span>CORTE ✂ BARBA RITUAL ♛ NAVALHA ✂ PIGMENTAÇÃO ♛ CLUBE DOMINUS ✂ LOJA PRÓPRIA ♛ </span><?php endfor;?></div></div>

<section class="band gold-band" id="servicos"><span class="ghost-num" aria-hidden="true">01</span>
 <div class="wrap"><p class="eyebrow dark">Quadro da casa</p><h2 class="display dark">Serviços <em>&amp; preços</em></h2>
 <div class="price-board"><?php foreach($services as $n=>$s):?>
  <article class="price-row"><span class="pr-num"><?=str_pad($n+1,2,'0',STR_PAD_LEFT)?></span>
   <div class="pr-main"><h3><?=htmlspecialchars($s['name'])?></h3><p><?=htmlspecialchars($s['descr'])?> · <?=$e($s['duration'])?> min</p></div>
   <span class="pr-dots" aria-hidden="true"></span><span class="pr-price"><?=$money($s['price'])?></span>
   <button class="btn dark-btn" data-open-flow>Agendar</button></article><?php endforeach;?></div></div></section>

<section class="band cuts-band" id="cortes"><span class="ghost-num light" aria-hidden="true">✂</span>
 <div class="wrap"><p class="eyebrow">Catálogo da casa · 15 cortes</p><h2 class="display">Escolha seu <em>corte</em></h2>
 <div class="cuts-strip"><?php $topCuts=$p->query('SELECT * FROM cuts ORDER BY popularity DESC LIMIT 4')->fetchAll(); foreach($topCuts as $n=>$c):?>
  <article class="cut-card tilt-<?=$n%2?'r':'l'?>"><a href="/cortes/<?=$e($c['slug'])?>"><img src="/assets/img/cortes/<?=$e($c['img'])?>" alt="Corte <?=$e($c['name'])?>" loading="lazy" decoding="async" width="720" height="1280"></a>
   <h3><?=$e($c['name'])?></h3><p class="cut-meta"><?=$money($c['price'])?> · <?=$e($c['duration'])?> min · manutenção <?=$e($c['maintenance'])?></p>
   <button class="btn gold" data-open-flow data-cut="<?=$e($c['slug'])?>">Agendar este corte</button></article><?php endforeach;?></div>
 <p class="cuts-more"><a class="btn ghost big" href="/cortes">Ver os 15 cortes ✂️</a>
 <button class="btn ghost big" data-open-flow data-quiz="1">🤔 Não sei qual corte</button></p></div></section>

<section class="band barbers-band"><span class="ghost-num light" aria-hidden="true">02</span>
 <div class="wrap mosaic">
  <figure class="mosaic-main"><img src="/assets/img/barbearia.webp" width="1600" height="900" loading="lazy" decoding="async" alt="Interior da Barbearia Dominus em preto e dourado, com cadeiras e espelhos iluminados"><figcaption>Precisão na cadeira. Excelência em cada detalhe.</figcaption></figure>
  <div class="mosaic-side"><p class="eyebrow">Quem comanda a navalha</p><h2 class="display">Barbeiros <em>mestres</em></h2>
  <?php foreach($barbers as $n=>$b):?><article class="barber-card tilt-<?=$n%2?'r':'l'?>"><span class="bc-num">0<?=$n+1?></span>
   <div><h3><?=htmlspecialchars($b['name'])?></h3><p><?=htmlspecialchars($b['specialty'])?></p></div><span class="bc-rate">⭐ <?=$e($b['rating'])?></span></article><?php endforeach;?>
  <blockquote class="quote tilt-r">“O agendamento foi rápido e o acabamento, impecável.”<cite>— Carlos M. ⭐⭐⭐⭐⭐ <small>(depoimento demonstrativo)</small></cite></blockquote>
  <blockquote class="quote tilt-l">“O Clube Dominus oferece prioridade e uma experiência consistentemente superior.”<cite>— Rafael T. ⭐⭐⭐⭐⭐ <small>(depoimento demonstrativo)</small></cite></blockquote>
  </div></div></section>

<section class="band access-band" id="acessibilidade"><span class="ghost-num light" aria-hidden="true">🧩</span>
 <div class="wrap access-grid">
  <figure class="access-sign-wrap"><img class="access-sign access-sign-big" src="/assets/img/laco-neurodivergente.webp" width="640" height="992" loading="lazy" decoding="async" alt="Laço de quebra-cabeça colorido, símbolo de atendimento a crianças neurodivergentes"><figcaption>Atendimento<br>neurodivergente</figcaption></figure>
  <div><p class="eyebrow">Acessibilidade · todos são bem-vindos</p><h2 class="display">Corte no ritmo <em>da criança</em></h2>
   <p>Nossa equipe tem <strong>treinamento para atender crianças neurodivergentes</strong> e clientes com
   necessidades sensoriais: conversa prévia, apresentação tranquila das ferramentas e pausas quando necessárias
   e <strong>atendimento exclusivo em horário reservado</strong>, no início da manhã ou da tarde, com ambiente mais tranquilo.
   Se for necessário interromper, o atendimento será pausado sem estresse e sem cobrança adicional pelo tempo.</p>
   <div class="cta"><button class="btn gold big" data-open-flow data-choice="acessibilidade">💙 Conversar com o Dom</button>
   <button class="btn ghost big" data-open-flow data-choice="crianca_neuro">Como é o atendimento?</button></div></div>
 </div></section>

<section class="band club-band" id="clube"><span class="ghost-num light" aria-hidden="true">03</span>
 <div class="wrap club-grid">
  <div class="club-copy"><p class="eyebrow">Assinatura da casa</p><h2 class="display">Clube <em>Dominus</em></h2>
   <ul class="club-list"><li>4 cortes inclusos por mês</li><li>Barba com desconto</li><li>Prioridade total na agenda</li><li>Crédito indicando amigos</li></ul>
   <button class="btn gold big" data-open-flow>Aderir ao Clube 👑</button></div>
  <div class="club-card" aria-label="Cartão do Clube Dominus"><div class="cc-top"><span>♛ DOMINUS</span><span>CLUBE</span></div>
   <div class="cc-chip" aria-hidden="true"></div><p class="cc-num">DOM •••• 0001</p>
   <div class="cc-bottom"><span>MEMBRO PREMIUM</span><span>4 CORTES / MÊS</span></div></div>
 </div></section>

<section class="band shop-band"><span class="ghost-num light" aria-hidden="true">04</span>
 <div class="wrap"><p class="eyebrow">Vitrine da casa</p><h2 class="display">Loja <em>Dominus</em></h2>
  <div class="shelf"><?php foreach(array_slice($products,0,3) as $n=>$pr):?>
   <article class="shelf-card tilt-<?=$n%2?'r':'l'?>"><?php if($n===0):?><span class="shelf-flag">★ Produto do mês</span><?php endif;?>
    <span class="shelf-emoji" aria-hidden="true"><?=$e($pr['emoji'])?></span><h3><?=htmlspecialchars($pr['name'])?></h3>
    <p><?=htmlspecialchars($pr['descr'])?></p><p class="price"><?=$money($pr['price'])?></p>
    <a class="btn gold" href="/loja">Comprar</a></article><?php endforeach;?></div>
  <p class="visit">📍 Rua do Estilo, 100 — Centro · Seg a Sáb, 9h às 20h · Estacionamento no local</p></div></section>

<section class="band queue-band" id="fila"><span class="ghost-num light" aria-hidden="true">05</span>
 <div class="wrap"><p class="eyebrow">Sem senha · ao vivo</p><h2 class="display">Fila <em>ao vivo</em></h2>
 <p>Entre na fila e acompanhe sua posição e o tempo estimado de espera em tempo real.</p>
 <div class="queue-grid"><div class="card"><h3>⏳ Agora na casa</h3><div id="queue-live" role="status">Carregando fila…</div>
</div>
 <form class="card" id="queue-form"><h3>Entrar na fila</h3>
 <p><input name="name" required placeholder="Seu nome" aria-label="Seu nome"></p>
 <p><input name="phone" placeholder="WhatsApp (só números)" aria-label="WhatsApp"></p>
 <p><select name="barber_id" aria-label="Barbeiro"><?php foreach($barbers as $b):?><option value="<?=$e($b['id'])?>"><?=$e($b['name'])?></option><?php endforeach;?></select>
 <select name="service" aria-label="Serviço"><?php foreach($services as $sv):?><option><?=$e($sv['name'])?></option><?php endforeach;?></select></p>
 <button class="btn gold" type="submit">Entrar na fila ✂️</button><p id="queue-msg" role="status"></p></form></div></div></section>
<script>
const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
let myQueueId=localStorage.getItem('dominus-queue-id');
async function loadQueue(){try{const d=await(await fetch('/api/fila')).json();const q=d.queue||[];
 document.querySelector('#queue-live').innerHTML=q.length?q.map(r=>{
  const mine=String(r.id)===String(myQueueId);
  return `<p class="queue-row${mine?' mine':''}"><b>${r.position}º</b> ${esc(r.name)} · ${esc(r.service)} com ${esc(r.barber||'')}
  <span>${r.status==='na-cadeira'?'💈 na cadeira':'≈ '+r.eta_min+' min'}</span>${mine&&r.alert?`<strong class="queue-alert">${esc(r.alert)}</strong>`:''}</p>`;}).join('')
  :'Não há clientes aguardando no momento.';}catch(e){}}
document.querySelector('#queue-form').addEventListener('submit',async e=>{e.preventDefault();
 const f=new FormData(e.target);const d=await(await fetch('/api/fila',{method:'POST',headers:{'Content-Type':'application/json'},
 body:JSON.stringify(Object.fromEntries(f))})).json();
 if(d.ok&&d.me){myQueueId=d.me.id;localStorage.setItem('dominus-queue-id',myQueueId);
  document.querySelector('#queue-msg').textContent='✅ Você ocupa a posição '+d.me.position+' na fila, com espera estimada de '+d.me.eta_min+' min. '+(d.me.alert||'');}
 loadQueue();});
loadQueue();setInterval(loadQueue,15000);
</script>

<section class="band levels-band"><span class="ghost-num light" aria-hidden="true">06</span>
 <div class="wrap"><p class="eyebrow">Clube Dominus</p><h2 class="display">Níveis do <em>Clube</em></h2>
 <div class="levels-grid"><?php foreach([['Bronze','🥉',90],['Ouro','🥇',260],['Dominus','♛',620]] as [$nm,$ic,$pts]):
  $lv=Extras::level($pts);?>
  <article class="card level-card"><h3><?=$e($ic)?> <?=$e($nm)?></h3><p><?=$e($lv['benefit'])?></p>
  <div class="progress" role="progressbar" aria-valuenow="<?=$e($lv['progress'])?>" aria-valuemin="0" aria-valuemax="100">
  <span style="width:<?=$e($lv['progress'])?>%"></span></div>
  <p><small><?=$e($pts)?> pts de exemplo · <?=$lv['next']?'restam '.($lv['next']-$pts).' para o próximo nível':'nível máximo 👑'?></small></p></article><?php endforeach;?></div>
 <p class="visit">Preço transparente: 🔥 horário nobre (17h–19h) +10% · 👑 Clube fora de pico −15%. O Dom apresenta o valor final antes da confirmação.</p>
 </div></section>

<section class="band gallery-band"><span class="ghost-num light" aria-hidden="true">07</span>
 <div class="wrap"><p class="eyebrow">Experiências de clientes · avaliações demonstrativas</p><h2 class="display">Avaliações <em>com foto</em></h2>
 <div class="gallery-grid"><?php $gal=$p->query("SELECT * FROM ratings WHERE photo IS NOT NULL ORDER BY id DESC LIMIT 6")->fetchAll();
  foreach($gal as $g):?><figure class="gallery-card"><img src="<?=$e($g['photo'])?>" alt="Foto do corte <?=$e($g['cut_name'])?>" loading="lazy" decoding="async" width="800" height="600">
  <figcaption><strong><?=htmlspecialchars($g['name'])?></strong> <?=str_repeat('⭐',(int)$g['stars'])?><br>
  <?=htmlspecialchars($g['comment'])?><br><small><?=$e($g['cut_name'])?></small></figcaption></figure><?php endforeach;?></div>
 <p><a class="btn gold big" href="/avaliacoes">⭐ Avaliar com foto</a>
 <a class="btn ghost big" href="/simulador">🪞 Simulador de estilo</a>
</p></div></section>
<?php foot($cfg); exit; }

if($uri==='/cortes'||str_starts_with($uri,'/cortes/')){
 $slug=trim(substr($uri,8),'/');
 if($slug!==''){ $q=$p->prepare('SELECT * FROM cuts WHERE slug=?');$q->execute([$slug]);$c=$q->fetch();
  if(!$c){ http_response_code(404); head('Corte não encontrado'); echo '<section class="blk"><h2>Corte não encontrado</h2><p><a href="/cortes">Ver catálogo</a></p></section>'; foot($cfg); exit; }
  head($c['name']); ?>
<section class="cut-detail"><div class="wrap cut-detail-grid">
 <figure class="cut-detail-photo tilt-l"><img src="/assets/img/cortes/<?=$e($c['img'])?>" width="720" height="1280" fetchpriority="high" decoding="async" alt="Homem com corte <?=$e($c['name'])?>"></figure>
 <div><p class="eyebrow">Catálogo Dominus</p><h2 class="display giant"><?=$e($c['name'])?></h2>
 <p class="cut-desc"><?=$e($c['descr'])?></p>
 <ul class="cut-facts"><li>💰 <?=$money($c['price'])?></li><li>⏱️ <?=$e($c['duration'])?> minutos</li>
 <li>🪮 Manutenção <?=$e($c['maintenance'])?></li><li>📏 Comprimento <?=$e($c['length'])?></li>
 <li>🏷️ <?=$e(str_replace(',',', ',$c['tags']))?></li></ul>
 <div class="cta"><button class="btn gold big" data-open-flow data-cut="<?=$e($c['slug'])?>">✂️ Agendar este corte</button>
 <a class="btn ghost big" href="/cortes">Voltar ao catálogo</a></div></div></div></section>
<?php foot($cfg); exit; }
 $cat=$_GET['cat']??'todos'; $q=trim($_GET['q']??''); $sort=$_GET['sort']??'pop';
 $cuts=$p->query('SELECT * FROM cuts')->fetchAll();
 $norm=fn($t)=>strtr(mb_strtolower($t),['á'=>'a','à'=>'a','â'=>'a','ã'=>'a','é'=>'e','ê'=>'e','í'=>'i','ó'=>'o','ô'=>'o','õ'=>'o','ú'=>'u','ç'=>'c']);
 if($cat!=='todos') $cuts=array_values(array_filter($cuts,fn($c)=>str_contains($c['tags'],$cat)||$c['length']===$cat));
 if($q!=='') $cuts=array_values(array_filter($cuts,fn($c)=>str_contains($norm($c['name'].' '.$c['descr']),$norm($q))));
 usort($cuts,match($sort){'preco-asc'=>fn($a,$b)=>$a['price']<=>$b['price'],'preco-desc'=>fn($a,$b)=>$b['price']<=>$a['price'],
  'tempo'=>fn($a,$b)=>$a['duration']<=>$b['duration'],'nome'=>fn($a,$b)=>strcmp($a['name'],$b['name']),
  default=>fn($a,$b)=>$b['popularity']<=>$a['popularity']});
 head('Catálogo de cortes'); ?>
<section class="shop-hero cuts-hero"><div class="wrap"><p class="eyebrow">15 cortes · foto real de cada um</p>
<h2 class="display giant">Catálogo de <em>cortes</em></h2>
<p>Selecione o corte desejado e prossiga para o agendamento. Em caso de dúvida, responda ao quiz de três perguntas e receba uma recomendação personalizada.</p>
<button class="btn gold big" data-open-flow data-quiz="1">🤔 Fazer o quiz com o Dom</button></div></section>
<section class="blk"><form class="cuts-filter" method="get" action="/cortes" role="search">
 <label>Buscar <input type="search" name="q" value="<?=htmlspecialchars($q)?>" placeholder="ex.: fade, franja…"></label>
 <label>Estilo <select name="cat"><?php foreach(['todos'=>'Todos','classico'=>'Clássico','moderno'=>'Moderno','curto'=>'Curto','medio'=>'Médio','longo'=>'Longo'] as $v=>$l):?>
  <option value="<?=$e($v)?>" <?=$cat===$v?'selected':''?>><?=$e($l)?></option><?php endforeach;?></select></label>
 <label>Ordenar <select name="sort"><?php foreach(['pop'=>'Mais pedidos','preco-asc'=>'Menor preço','preco-desc'=>'Maior preço','tempo'=>'Mais rápido','nome'=>'Nome'] as $v=>$l):?>
  <option value="<?=$e($v)?>" <?=$sort===$v?'selected':''?>><?=$e($l)?></option><?php endforeach;?></select></label>
 <button class="btn gold" type="submit">Filtrar</button></form>
 <p role="status"><?=count($cuts)?> corte(s) encontrado(s)</p>
 <div class="cuts-grid"><?php foreach($cuts as $n=>$c):?>
  <article class="cut-card tilt-<?=$n%2?'r':'l'?>"><a href="/cortes/<?=$e($c['slug'])?>"><img src="/assets/img/cortes/<?=$e($c['img'])?>" alt="Corte <?=$e($c['name'])?>" loading="lazy" decoding="async" width="720" height="1280"></a>
   <span class="cut-tag"><?=$e(explode(',',$c['tags'])[0])?></span><h3><?=$e($c['name'])?></h3><p><?=$e($c['descr'])?></p>
   <p class="cut-meta"><?=$money($c['price'])?> · <?=$e($c['duration'])?> min · manutenção <?=$e($c['maintenance'])?></p>
   <div class="cta"><button class="btn gold" data-open-flow data-cut="<?=$e($c['slug'])?>">Agendar este corte</button>
   <a class="btn ghost" href="/cortes/<?=$e($c['slug'])?>">Detalhes</a></div></article><?php endforeach;?></div>
 <?php if(!$cuts):?><p>Nenhum corte com esse filtro. <a href="/cortes">Limpar</a></p><?php endif;?>
</section>
<?php foot($cfg); exit; }
if($uri==='/loja'){ head('Loja'); ?><section class="shop-hero"><div class="wrap"><p class="eyebrow">Vitrine escura · retirada na casa</p>
<h2 class="display giant">Loja <em>Dominus</em></h2><p>Produtos selecionados e utilizados em nossos atendimentos. Adquira aqui ou solicite ao Dom durante a conversa.</p></div></section>
<section class="blk shop-page"><div class="split shop-split"><img class="shop-photo tilt-l" src="/assets/img/loja.webp" srcset="/assets/img/loja-960.webp 960w, /assets/img/loja.webp 1400w" sizes="(max-width:900px) 100vw, 50vw" width="1400" height="788" loading="lazy" decoding="async" alt="Prateleira de produtos Dominus">
<div>
<div class="card"><h3>🛒 Carrinho</h3><div id="cart">Vazio por enquanto.</div>
<p><input id="buyer" placeholder="Seu nome" aria-label="Seu nome" autocomplete="name"></p><p><input id="buyer-phone" placeholder="WhatsApp (opcional)" aria-label="WhatsApp opcional" inputmode="tel" autocomplete="tel"></p>
<button class="btn gold" id="checkout">Fechar pedido</button><p id="cart-msg" role="status"></p></div></div></div>
<div class="shelf shelf-all"><?php foreach($products as $n=>$pr):?><article class="shelf-card tilt-<?=$n%2?'r':'l'?>"><h3><?=$e($pr['emoji'])?> <?=htmlspecialchars($pr['name'])?></h3>
<p><?=htmlspecialchars($pr['descr'])?></p><p class="price"><?=$money($pr['price'])?></p>
<p><?=$pr['stock']>0?($pr['stock']<=3?'<span class="badge">🔥 últimas '.$pr['stock'].' unidades</span>':'Em estoque'):'<span class="badge">Esgotado</span>'?></p>
<?php if($pr['stock']>0):?><button class="btn" data-stock="<?=(int)$pr['stock']?>" onclick="addCart(<?=(int)$pr['id']?>,<?=htmlspecialchars(json_encode($pr['name'],JSON_UNESCAPED_UNICODE),ENT_QUOTES)?>,<?=(float)$pr['price']?>)">Adicionar</button><?php endif;?>
</article><?php endforeach;?></div>
<h3 class="drinks-title">🥤 Bebidas da casa</h3>
<p>Café, suco, água com e sem gás, energético, cappuccino e cerveja com e sem álcool — solicite ao Dom e deixaremos registrado para a sua visita.</p>
<div class="shelf shelf-all"><?php $drinks=$p->query('SELECT * FROM drinks ORDER BY category,id')->fetchAll();
foreach($drinks as $n=>$d):?><article class="shelf-card tilt-<?=$n%2?'r':'l'?>">
<h3><?=$e($d['emoji'])?> <?=htmlspecialchars($d['name'])?></h3><p><?=htmlspecialchars($d['descr'])?></p>
<p class="price"><?=(float)$d['price']>0?$money($d['price']):'Cortesia da casa'?></p>
<p><?=$d['stock']>0?'Em estoque':'<span class="badge">Esgotou</span>'?></p>
<button class="btn" data-open-flow data-choice="drink:<?=(int)$d['id']?>">Solicitar ao Dom</button></article><?php endforeach;?></div></section>
<script>const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
let cart={},checkoutKey='';
function newCheckoutKey(){checkoutKey='chk-'+Date.now()+'-'+Math.random().toString(16).slice(2,14);}
function addCart(id,name,price){const btn=event.currentTarget,stock=+btn.dataset.stock||10;
 cart[id]=cart[id]||{id,name,price,qty:0,stock}; if(cart[id].qty>=Math.min(10,stock)){document.querySelector('#cart-msg').textContent='⚠️ Limite do estoque atingido.';return;}
 cart[id].qty++; if(!checkoutKey)newCheckoutKey(); render();}
function changeQty(id,delta){if(!cart[id])return;cart[id].qty+=delta;
 if(cart[id].qty<=0)delete cart[id]; else cart[id].qty=Math.min(cart[id].qty,10,cart[id].stock||10);
 if(!Object.keys(cart).length)checkoutKey=''; render();}
function render(){const items=Object.values(cart);document.querySelector('#cart').innerHTML=items.length?
 items.map(i=>`<div class="cart-row"><span>${esc(i.name)}<br><small>R$ ${(i.qty*i.price).toFixed(2).replace('.',',')}</small></span><span class="qty-controls"><button type="button" aria-label="Diminuir ${esc(i.name)}" onclick="changeQty(${i.id},-1)">−</button><strong>${i.qty}</strong><button type="button" aria-label="Aumentar ${esc(i.name)}" onclick="changeQty(${i.id},1)">+</button><button type="button" aria-label="Remover ${esc(i.name)}" onclick="changeQty(${i.id},-99)">✕</button></span></div>`).join('')+
 `<hr><strong>Total: R$ ${items.reduce((a,i)=>a+i.qty*i.price,0).toFixed(2).replace('.',',')}</strong>`:'Vazio por enquanto.';}
document.querySelector('#checkout').onclick=async e=>{const items=Object.values(cart);if(!items.length)return;
 const btn=e.currentTarget;btn.disabled=true;btn.textContent='Fechando…';
 try{const r=await fetch('/api/checkout',{method:'POST',headers:{'Content-Type':'application/json'},
 body:JSON.stringify({items,name:document.querySelector('#buyer').value||'Cliente',phone:document.querySelector('#buyer-phone').value,checkout_key:checkoutKey})});
 const d=await r.json();
 document.querySelector('#cart-msg').textContent=d.ok?`✅ Pedido ${d.code} confirmado. Total: R$ ${d.total.toFixed(2).replace('.',',')}. Retirada na Dominus.`:'⚠️ '+d.error;
 if(d.ok){cart={};checkoutKey='';render();}
 }catch(err){document.querySelector('#cart-msg').textContent='⚠️ Não foi possível concluir a conexão. Tente novamente; o pedido não será duplicado.';}
 finally{btn.disabled=false;btn.textContent='Fechar pedido';}};
</script>
<?php foot($cfg); exit; }
if($uri==='/painel'){ head('Painel do dono');
 $today=date('Y-m-d');$apps=$p->prepare("SELECT a.*,COALESCE('Corte '||ct.name,s.name) sn,b.name bn FROM appointments a JOIN services s ON s.id=a.service_id LEFT JOIN cuts ct ON ct.id=a.cut_id JOIN barbers b ON b.id=a.barber_id WHERE a.date>=? ORDER BY a.date,a.time");$apps->execute([$today]);$apps=$apps->fetchAll();
 $rev=(float)$p->query("SELECT COALESCE(SUM(price),0) FROM appointments WHERE status='confirmado'")->fetchColumn();
 $sales=(float)$p->query("SELECT COALESCE(SUM(total),0) FROM orders")->fetchColumn();
 $orders=$p->query('SELECT * FROM orders ORDER BY id DESC LIMIT 10')->fetchAll();
 $alerts=$p->query('SELECT * FROM alerts WHERE resolved=0 ORDER BY id DESC')->fetchAll();
 $clients=$p->query('SELECT * FROM clients ORDER BY id DESC LIMIT 12')->fetchAll();
 $byBarber=$p->query("SELECT b.name,COUNT(*) c,COALESCE(SUM(a.price),0) v FROM barbers b LEFT JOIN appointments a ON a.barber_id=b.id AND a.status='confirmado' GROUP BY b.id")->fetchAll();
 $max=max(1,...array_map(fn($r)=>(float)$r['v'],$byBarber)); ?>
<section class="blk"><h2>Painel <em>do dono</em> 👑</h2><p>Demonstração aberta, sem senha. <strong>Indicadores com dados simulados</strong> (inclui histórico fictício HIST-* gerado para demonstração).</p>
<div class="grid"><div class="card"><h3>💈 Serviços</h3><p class="price"><?=$money($rev)?></p></div>
<div class="card"><h3>🛍️ Loja</h3><p class="price"><?=$money($sales)?></p></div>
<div class="card"><h3>📅 Agendamentos ativos</h3><p class="price"><?=count($apps)?></p></div>
<div class="card"><h3>🚨 Alertas</h3><p class="price"><?=count($alerts)?></p></div></div>
<?php foreach($alerts as $a):?><div class="alert">🚨 <?=htmlspecialchars($a['message'])?> <small><?=htmlspecialchars(substr($a['created_at'],0,16))?></small> <button class="btn resolve-alert" type="button" data-id="<?=(int)$a['id']?>">Resolver</button></div><?php endforeach;?>
<h3>Faturamento por barbeiro <small>(simulado)</small></h3><?php foreach($byBarber as $r):?><p><?=htmlspecialchars($r['name'])?> — <?=$e($r['c'])?> cortes · <?=$money($r['v'])?></p>
<div class="bar-track"><div class="bar-fill" style="width:<?=round(100*$r['v']/$max)?>%"></div></div><?php endforeach;?>
<h3>✂️ Cortes mais pedidos</h3><?php $topCuts=$p->query("SELECT c.name,c.popularity+COUNT(a.id) total FROM cuts c LEFT JOIN appointments a ON a.cut_id=c.id AND a.status='confirmado' GROUP BY c.id ORDER BY total DESC LIMIT 5")->fetchAll();
 $maxCut=max(1,...array_map(fn($r)=>(int)$r['total'],$topCuts)); foreach($topCuts as $r):?>
<p><?=htmlspecialchars($r['name'])?> — <?=$e($r['total'])?> pedidos</p>
<div class="bar-track"><div class="bar-fill" style="width:<?=round(100*$r['total']/$maxCut)?>%"></div></div><?php endforeach;?>
<h3>Agenda</h3><div class="table-scroll"><table><tr><th>Código</th><th>Cliente</th><th>Serviço</th><th>Barbeiro</th><th>Quando</th><th>Valor</th></tr>
<?php foreach($apps as $a):?><tr><td><?=$e($a['code'])?></td><td><?=htmlspecialchars($a['client_name'])?></td><td><?=$e($a['sn'])?></td><td><?=$e($a['bn'])?></td><td><?=date('d/m',strtotime($a['date']))?> <?=$e($a['time'])?></td><td><?=$money($a['price'])?></td></tr><?php endforeach;?></table></div>
<h3>✂️ Serviços — preço e duração</h3><div class="table-scroll"><table><tr><th>Serviço</th><th>Preço (R$)</th><th>Duração (min)</th><th></th></tr>
<?php foreach($services as $sv):?><tr><td><?=htmlspecialchars($sv['name'])?></td>
<td><input class="admin-price" data-service-price="<?=(int)$sv['id']?>" value="<?=number_format((float)$sv['price'],2,',','.')?>" inputmode="decimal" aria-label="Preço de <?=htmlspecialchars($sv['name'])?>"></td>
<td><input type="number" min="10" max="240" data-service-duration="<?=(int)$sv['id']?>" value="<?=(int)$sv['duration']?>" aria-label="Duração de <?=htmlspecialchars($sv['name'])?>"></td>
<td><button class="btn save-service" type="button" data-id="<?=(int)$sv['id']?>">Salvar</button></td></tr><?php endforeach;?></table></div>
<p id="admin-msg" role="status"></p>
<h3>Estoque e preços da loja</h3><div class="table-scroll"><table><tr><th>Produto</th><th>Estoque</th><th>Preço (R$)</th><th></th></tr>
<?php foreach($products as $pr):?><tr><td><?=$e($pr['emoji'])?> <?=htmlspecialchars($pr['name'])?></td>
<td><input type="number" min="0" max="9999" data-product-stock="<?=(int)$pr['id']?>" value="<?=(int)$pr['stock']?>" aria-label="Estoque de <?=htmlspecialchars($pr['name'])?>"><?=$pr['stock']<=3?' <span class="badge">⚠️ baixo</span>':''?></td>
<td><input data-product-price="<?=(int)$pr['id']?>" value="<?=number_format((float)$pr['price'],2,',','.')?>" inputmode="decimal" aria-label="Preço de <?=htmlspecialchars($pr['name'])?>"></td>
<td><button class="btn save-product" type="button" data-id="<?=(int)$pr['id']?>">Salvar</button></td></tr><?php endforeach;?></table></div>
<h3>Pedidos da loja</h3><table><tr><th>Código</th><th>Cliente</th><th>Itens</th><th>Total</th><th>Status</th></tr>
<?php foreach($orders as $o):?><tr><td><?=$e($o['code'])?></td><td><?=htmlspecialchars($o['client_name'])?></td>
<td><?=htmlspecialchars(implode(', ',array_map(fn($i)=>$i['qty'].'× '.$i['name'],json_decode($o['items'],true)?:[])))?></td><td><?=$money($o['total'])?></td><td><select data-order-status="<?=(int)$o['id']?>" aria-label="Status do pedido <?=$e($o['code'])?>">
<?php foreach(['separando','pronto','entregue','cancelado'] as $st):?><option value="<?=$st?>" <?=$o['status']===$st?'selected':''?>><?=$st?></option><?php endforeach;?></select>
<button class="btn save-order" type="button" data-id="<?=(int)$o['id']?>">Atualizar</button></td></tr><?php endforeach;?></table>

<script>
async function adminPost(url,data,btn){btn.disabled=true;const msg=document.querySelector('#admin-msg');
 try{const r=await fetch(url,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(data)});const d=await r.json();
  msg.textContent=d.ok?'✅ Informações salvas. Atualize a página para visualizar os indicadores.':'⚠️ '+d.error; if(d.ok)setTimeout(()=>location.reload(),650);
 }catch(e){msg.textContent='⚠️ Conexão tropeçou. Nada foi confirmado.';}finally{btn.disabled=false;}}
document.querySelectorAll('.save-service').forEach(b=>b.onclick=()=>adminPost('/api/painel/servico',
 {id:b.dataset.id,price:document.querySelector(`[data-service-price="${b.dataset.id}"]`).value,
  duration:document.querySelector(`[data-service-duration="${b.dataset.id}"]`).value},b));
document.querySelectorAll('.save-product').forEach(b=>b.onclick=()=>adminPost('/api/painel/produto',
 {id:b.dataset.id,price:document.querySelector(`[data-product-price="${b.dataset.id}"]`).value,
  stock:document.querySelector(`[data-product-stock="${b.dataset.id}"]`).value},b));
document.querySelectorAll('.save-order').forEach(b=>b.onclick=()=>adminPost('/api/painel/pedido',
 {id:b.dataset.id,status:document.querySelector(`[data-order-status="${b.dataset.id}"]`).value},b));
document.querySelectorAll('.resolve-alert').forEach(b=>b.onclick=()=>adminPost('/api/painel/alerta',{id:b.dataset.id},b));
</script>
<?php $rep=Extras::report($p);$fc=Extras::forecast($p); ?>
<h3>📊 Relatório do dono <small>(dados simulados)</small></h3>
<div class="grid"><div class="card"><h3>Total geral</h3><p class="price"><?=$money($rep['total'])?></p></div>
<div class="card"><h3>Ticket médio</h3><p class="price"><?=$money($rep['ticket'])?></p></div>
<div class="card"><h3>Hoje</h3><p class="price"><?=$money($rep['today'])?></p><p>Comissão da equipe (40%): <?=$money($rep['commissionToday'])?></p></div>
<div class="card"><h3>Top da casa</h3><p>💈 <?=$e($rep['topBarber']['name']??'—')?> · <?=$money($rep['topBarber']['v']??0)?></p>
<p>✂️ <?=$e($rep['topService']['name']??'—')?> · <?=$e($rep['topService']['c']??0)?> pedidos</p></div></div>
<canvas id="rev-chart" width="900" height="260" aria-label="Gráfico de faturamento dos últimos 14 dias"></canvas>
<script>
const byDay=<?=json_encode($rep['byDay'],JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT)?>;const c=document.querySelector('#rev-chart'),g=c.getContext('2d');
const max=Math.max(1,...byDay.map(d=>+d.v));g.fillStyle='#d4a72c';g.font='13px Archivo';
byDay.forEach((d,i)=>{const h=200*(+d.v)/max,x=30+i*62;g.fillRect(x,225-h,42,h);
 g.fillStyle='#fff';g.fillText(d.date.slice(8)+'/'+d.date.slice(5,7),x,245);g.fillStyle='#d4a72c';});
</script>
<h3>🔮 Previsão de movimento <small>(base simulada)</small></h3>
<p>Pico histórico: <strong><?=$e($fc['peak']['day'])?> de <?=$e($fc['peak']['band'])?></strong>.
Hora fraca: <strong><?=$e($fc['weak']['day'])?> de <?=$e($fc['weak']['band'])?></strong>.
Sugestão do Dom: <?=htmlspecialchars($fc['suggestion'])?></p>
<div class="table-scroll"><table><tr><th>Dia</th><th>Manhã</th><th>Tarde</th><th>Noite</th></tr>
<?php for($d=1;$d<=6;$d++):?><tr><td><?=$fc['days'][$d]?></td>
<?php foreach(['manhã','tarde','noite'] as $band):$v=$fc['grid'][$d][$band]??0;?>
<td><span class="heat" style="opacity:<?=0.25+0.75*$v/$fc['max']?>"><?=$e($v)?></span></td><?php endforeach;?></tr><?php endfor;?></table></div>
<h3>⏳ Fila ao vivo (dono)</h3><p><button class="btn gold" id="queue-next" type="button">▶ Chamar próximo da fila</button>
<span id="queue-next-msg" role="status"></span></p>
<script>document.querySelector('#queue-next').onclick=async()=>{
 const d=await(await fetch('/api/fila/avancar',{method:'POST'})).json();
 document.querySelector('#queue-next-msg').textContent=d.ok?' ✅ Fila avançou.':' ⚠️ Erro';};</script>
<h3>🗓️ Agenda de hoje — arraste para remarcar</h3>
<p>Arraste o cartão do cliente para outro horário disponível. Comissão diária por barbeiro: 40% do faturamento do dia.</p>
<?php $todayApps=$p->prepare("SELECT a.*,COALESCE('Corte '||ct.name,s.name) sn FROM appointments a JOIN services s ON s.id=a.service_id
 LEFT JOIN cuts ct ON ct.id=a.cut_id WHERE a.date=? AND a.status='confirmado'");$todayApps->execute([$today]);$todayApps=$todayApps->fetchAll();
$blocks=$p->prepare('SELECT * FROM barber_blocks WHERE date>=? ORDER BY date,time');$blocks->execute([$today]);$blocks=$blocks->fetchAll(); ?>
<div class="agenda-grid"><?php foreach($barbers as $b):
 $mine=array_filter($todayApps,fn($a)=>$a['barber_id']==$b['id']);
 $fat=array_sum(array_map(fn($a)=>(float)$a['price'],$mine)); ?>
 <div class="card"><h3>💈 <?=$e($b['name'])?></h3><p>Hoje: <?=$money($fat)?> · comissão <?=$money($fat*0.4)?></p>
 <?php foreach($timesAll as $t): $app=null;foreach($mine as $a)if($a['time']===$t)$app=$a;
  $blocked=array_filter($blocks,fn($x)=>$x['barber_id']==$b['id']&&$x['date']===$today&&$x['time']===$t); ?>
  <div class="slot" data-time="<?=$e($t)?>"><span><?=$e($t)?></span>
  <?php if($app):?><div class="appt" draggable="true" data-id="<?=$e($app['id'])?>"><?=$e($app['client_name'])?> · <?=$e($app['sn'])?> · <?=$money($app['price'])?></div>
  <?php elseif($blocked):?><span class="badge">🚫 folga</span><?php else:?><small>livre</small><?php endif;?></div>
 <?php endforeach;?></div><?php endforeach;?></div>
<form class="card" id="block-form"><h3>🚫 Bloquear folga</h3>
<select name="barber_id"><?php foreach($barbers as $b):?><option value="<?=$e($b['id'])?>"><?=$e($b['name'])?></option><?php endforeach;?></select>
<input type="date" name="date" required value="<?=date('Y-m-d',strtotime('+1 day'))?>">
<select name="time"><?php foreach($timesAll as $t):?><option><?=$e($t)?></option><?php endforeach;?></select>
<input name="reason" placeholder="Motivo (folga, médico…)">
<button class="btn gold" type="submit">Bloquear</button><span id="block-msg" role="status"></span></form>
<script>
let dragId=null;
document.querySelectorAll('.appt').forEach(el=>el.addEventListener('dragstart',()=>dragId=el.dataset.id));
document.querySelectorAll('.slot').forEach(el=>{
 el.addEventListener('dragover',e=>e.preventDefault());
 el.addEventListener('drop',async()=>{if(!dragId)return;
  const d=await(await fetch('/api/painel/mover',{method:'POST',headers:{'Content-Type':'application/json'},
  body:JSON.stringify({id:dragId,time:el.dataset.time})})).json();
  if(d.ok)location.reload();else alert('⚠️ '+d.error);});});
document.querySelector('#block-form').addEventListener('submit',async e=>{e.preventDefault();
 const d=await(await fetch('/api/painel/folga',{method:'POST',headers:{'Content-Type':'application/json'},
 body:JSON.stringify(Object.fromEntries(new FormData(e.target)))})).json();
 document.querySelector('#block-msg').textContent=d.ok?' ✅ Folga bloqueada, o Dom não agenda nesse horário.':' ⚠️ Erro';});
</script>
<h3>⏳ Fila de espera e avisos de vaga</h3>
<?php $wait=$p->query("SELECT w.*,b.name bn FROM waitlist w LEFT JOIN barbers b ON b.id=w.barber_id ORDER BY w.id DESC LIMIT 12")->fetchAll();
$notifs=$p->query('SELECT * FROM notifications ORDER BY id DESC LIMIT 8')->fetchAll(); ?>
<?php if($wait):?><table><tr><th>Cliente</th><th>Barbeiro</th><th>Dia</th><th>Status</th><th>Aviso</th></tr>
<?php foreach($wait as $w):?><tr><td><?=htmlspecialchars($w['name'])?></td><td><?=$e($w['bn'])?></td>
<td><?=date('d/m',strtotime($w['date']))?></td><td><span class="badge"><?=$e($w['status']??'aguardando')?></span></td>
<td><?=htmlspecialchars($w['notified_message']??'—')?></td></tr><?php endforeach;?></table>
<?php else:?><p>Ninguém na fila de espera agora. Quando um horário lotar, o Dom oferece a fila; ao cancelar/remarcar, o primeiro da fila é avisado aqui no sistema.</p><?php endif;?>
<?php foreach($notifs as $n):?><div class="alert">🔔 <?=htmlspecialchars($n['message'])?> <small><?=htmlspecialchars(substr($n['created_at'],0,16))?></small></div><?php endforeach;?>
<h3>🥤 Bebidas da casa</h3><table><tr><th>Bebida</th><th>Estoque</th><th>Preço</th></tr>
<?php foreach($p->query('SELECT * FROM drinks ORDER BY category,id')->fetchAll() as $d):?>
<tr><td><?=$e($d['emoji'])?> <?=htmlspecialchars($d['name'])?></td>
<td><?=$d['stock']<=3?'<span class="badge">⚠️ '.$e($d['stock']).'</span>':$e($d['stock'])?></td>
<td><?=(float)$d['price']>0?$money($d['price']):'grátis'?></td></tr><?php endforeach;?></table>
<h3>🔔 Lembretes da vaga</h3>
<p><button class="btn gold" id="reminders-fire" type="button">▶ Disparar lembretes vencidos</button>
<span id="reminders-msg" role="status"></span></p>
<?php $rems=$p->query("SELECT r.*,a.code,a.date,a.time FROM reminders r LEFT JOIN appointments a ON a.id=r.appointment_id ORDER BY r.id DESC LIMIT 12")->fetchAll(); ?>
<?php if($rems):?><table><tr><th>Cliente</th><th>Telefone</th><th>Vaga</th><th>Antecedência</th><th>Status</th></tr>
<?php foreach($rems as $r):?><tr><td><?=htmlspecialchars($r['name'])?></td>
<td><span class="masked-phone">****-<?=htmlspecialchars(substr(preg_replace('/\D/','',$r['phone']),-4))?></span></td>
<td><?=$r['code']?date('d/m',strtotime($r['date'])).' '.$e($r['time']).' · '.$e($r['code']):'preferência registrada'?></td>
<td><?=$e($r['minutes_before'])?> min</td><td><span class="badge"><?=$e($r['status'])?></span></td></tr><?php endforeach;?></table>
<?php else:?><p>Nenhum lembrete registrado. No fluxo, o cliente solicita um lembrete e o Dom registra a preferência aqui.</p><?php endif;?>
<script>document.querySelector('#reminders-fire').onclick=async()=>{
 const d=await(await fetch('/api/lembretes/disparar',{method:'POST'})).json();
 document.querySelector('#reminders-msg').textContent=d.ok?' ✅ '+d.enviados+' lembrete(s) disparado(s) (aviso registrado no sistema).':' ⚠️ Erro';};</script>
<h3>Clientes, etiquetas, aniversário e retorno</h3><table><tr><th>Nome</th><th>Etiquetas</th><th>Clube</th><th>Créditos</th><th>Última visita</th><th>Ação</th></tr>
<?php foreach($clients as $c): $sumido=$c['last_visit']&&strtotime($c['last_visit'])<strtotime('-30 days'); $aniv=$c['birthday']===date('m-d');?>
<tr><td><?=htmlspecialchars($c['name'])?></td><td><?=htmlspecialchars($c['tags'])?><?=$aniv?' <span class="badge">🎂 hoje</span>':''?><?=$sumido?' <span class="badge">sumido</span>':''?></td>
<td><?php $lv=Extras::level((int)($c['club_points']??0)); echo $c['club']?$lv['icon'].' '.$lv['name'].' ('.$lv['points'].' pts)':'—'; ?></td><td><?=$e($c['credits'])?></td><td><?=$c['last_visit']?date('d/m/Y',strtotime($c['last_visit'])):'—'?></td>
<td><span class="masked-phone">****-<?=htmlspecialchars(substr(preg_replace('/\D/','',$c['phone']),-4))?></span> <small>(número mascarado na demo)</small></td></tr><?php endforeach;?></table>
</section><?php foot($cfg); exit; }
if($uri==='/teia'){ head('Teia do fluxo'); ?>
<section class="teia-head"><h2>Teia <em>do fluxo</em> 🕸️</h2>
<p>Uma rede integrada de atendimento: <strong><?=count($p->query('SELECT slug FROM flow_nodes')->fetchAll())?> blocos</strong> ligados — saudação, agendamento, catálogo, bebidas, acessibilidade 🧩, lembrete da vaga, clube, loja e conversas do dia a dia. Arraste os blocos, selecione para editar a mensagem do Dom e salve: o fluxo real será atualizado imediatamente. A validação estrutural aponta destinos quebrados, órfãos e gatilhos duplicados. Teste na conversa do Dom e observe o caminho <strong>acender em dourado</strong>.</p>
<div class="teia-tools"><button class="btn gold" id="fit-all" title="Mostrar a teia inteira na tela">⛶ Enquadrar tudo</button><button class="btn" id="zoom-in">Zoom +</button><button class="btn" id="zoom-out">Zoom −</button>
<input id="search" placeholder="🔎 Buscar bloco" aria-label="Buscar bloco">
<select id="versions" aria-label="Versões"></select><button class="btn" id="restore">Restaurar versão</button>
<button class="btn gold" data-open-flow>▶ Testar com o Dom</button></div></section>
<div class="teia-wrap"><div id="teia-box"><svg id="teia-svg" aria-hidden="true"></svg><div id="teia-world"></div><canvas id="minimap" width="170" height="110" title="Minimapa: clique ou arraste para navegar" aria-label="Minimapa da teia, clique para navegar"></canvas></div>
<aside class="panel"><div id="teia-validation" role="status" aria-live="polite"></div>
<h3 id="ed-title">Selecione um bloco</h3><p id="ed-stats"></p>
<label>Título<br><input id="ed-name" class="full-input" maxlength="80"></label>
<label>Mensagem do Dom<br><textarea id="ed-msg" placeholder="Usa variáveis: {nome} {servico} {barbeiro} {horario} {codigo}"></textarea></label>
<label>Palavras-gatilho (bloco novo/personalizado, separadas por vírgula)<br>
<input id="ed-keywords" class="full-input" placeholder="ex.: aniversário, festa, presente"></label>
<label>Opções/conexões — uma por linha: Rótulo | destino<br>
<textarea id="ed-options" placeholder="Agendar | agendar&#10;Outro bloco | node:slug-do-bloco&#10;Menu | menu"></textarea></label>
<p>Variáveis: <code>{nome}</code> <code>{servico}</code> <code>{barbeiro}</code> <code>{horario}</code> <code>{codigo}</code> <code>{total}</code> <code>{creditos}</code></p>
<p><button class="btn gold" id="ed-save" type="button">Salvar e o Dom obedece</button>
<button class="btn" id="ed-delete" type="button">Excluir bloco criado</button></p>
<hr><h3>➕ Novo bloco</h3>
<label>Slug<br><input id="new-slug" class="full-input" placeholder="ex.: aniversario"></label>
<p><button class="btn gold" id="ed-create" type="button">Criar bloco com os campos acima</button></p>
<p id="ed-feedback" role="status"></p>
<p>Gatilhos: botão na página, texto livre, promoção do dia, retorno de cliente sumido e aniversário.</p></aside></div>
<script>
const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const box=document.querySelector('#teia-box'),world=document.querySelector('#teia-world'),svg=document.querySelector('#teia-svg');
let nodes=[],edges=[],scale=.62,panX=10,panY=10,sel=null,fitted=false,miniT=null;
const MIN_SCALE=.1,MAX_SCALE=1.6;
const EDGES=[['inicio','boasvindas'],['boasvindas','menu'],['menu','agendar'],['agendar','combo'],['combo','barbeiro'],['agendar','barbeiro'],['barbeiro','dia'],['dia','horario'],['horario','lotado'],['lotado','fila'],['horario','confirmar'],['confirmar','confirmado'],['menu','loja'],['loja','pedido'],['menu','clube'],['menu','indicacao'],['menu','avaliacao'],['avaliacao','gerente'],['menu','humano'],['promo','menu'],['confirmado','loja'],
['inicio','saudacao'],['saudacao','menu'],['saudacao','agendar'],['saudacao','bebidas'],['menu','horarios-livres'],['horarios-livres','catalogo-oferta'],['horarios-livres','agendar'],['catalogo-oferta','agendar'],['menu','bebidas'],['bebidas','bebidas-cardapio'],['bebidas-cardapio','bebida-anotada'],['bebida-anotada','agendar'],['bebida-anotada','menu'],['confirmado','bebidas'],['confirmado','lembrete'],
['menu','acessibilidade'],['acessibilidade','crianca-neuro'],['acessibilidade','horario-calmo'],['crianca-neuro','horario-calmo'],['crianca-neuro','agendar'],['crianca-neuro','humano'],['horario-calmo','agendar'],['menu','crianca-corte'],['crianca-corte','crianca-neuro'],['crianca-corte','agendar'],['menu','alergia'],['alergia','humano'],
['menu','lembrete'],['lembrete','lembrete-confirmado'],['lembrete-confirmado','agendar'],['lembrete-confirmado','menu'],['fila','lembrete'],['menu','pagamento'],['pagamento','agendar'],['menu','estacionamento'],['menu','wifi'],['menu','acompanhante'],['acompanhante','bebidas'],['menu','atraso'],['atraso','menu'],['menu','primeira-vez'],['primeira-vez','catalogo-oferta'],['primeira-vez','agendar'],['menu','fila-info'],['fila-info','fila'],['saudacao','primeira-vez'],['bebidas','acompanhante'],['acessibilidade','menu'],['horarios-livres','menu'],['acessibilidade','medo-espelho'],['acessibilidade','capa-corte'],['acessibilidade','colo-responsavel'],['acessibilidade','fone-abafador'],['acessibilidade','alergia-produto'],['acessibilidade','medo-secador'],['acessibilidade','agua-cabelo'],['acessibilidade','cabelo-pescoco'],['acessibilidade','tdah'],['acessibilidade','sindrome-down'],['acessibilidade','baixa-visao'],['acessibilidade','corte-incompleto'],['acessibilidade','garantia-corte'],['acessibilidade','contencao-nao'],['acessibilidade','cortar-dormindo'],['acessibilidade','video-tablet'],['acessibilidade','visita-previa'],['acessibilidade','comunicacao-figuras'],['acessibilidade','laudo-dispensado'],['acessibilidade','formacao-equipe']];
function allEdges(){const map={agendar:'agendar',menu:'menu',loja:'loja',clube:'clube',bebidas:'bebidas',acessibilidade:'acessibilidade',lembrete:'lembrete',cortes:'catalogo-oferta',quiz:'catalogo-oferta',humano:'humano',avaliacao:'avaliacao',indicacao:'indicacao'};
 const dyn=[];nodes.forEach(n=>{let opts=[];try{opts=JSON.parse(n.options||'[]')}catch(e){}
  opts.forEach(o=>{const v=String(o[1]||'');const to=v.startsWith('node:')?v.slice(5):map[v];if(to&&to!==n.slug)dyn.push([n.slug,to]);});});
 return [...EDGES,...dyn].filter((e,i,a)=>a.findIndex(x=>x[0]===e[0]&&x[1]===e[1])===i);}
let validation=[];
function renderValidation(){const box2=document.querySelector('#teia-validation');if(!box2)return;
 if(!validation.length){box2.innerHTML='<p class="teia-ok">✅ Teia íntegra: nenhum problema estrutural.</p>';return;}
 box2.innerHTML='<p class="teia-warn">⚠️ '+validation.length+' problema(s) estrutural(is) na Teia:</p><ul class="teia-issues">'
  +validation.map((v,i)=>'<li><button type="button" class="teia-issue" data-issue="'+i+'"><strong>'+esc(v.slug)+'</strong> — '+esc(v.message)+'</button></li>').join('')+'</ul>';
 box2.querySelectorAll('.teia-issue').forEach(b=>b.addEventListener('click',()=>{
  const v=validation[+b.dataset.issue];const n=nodes.find(x=>x.slug===v.slug);if(n){select(n);centerOn(n);}}));}
function centerOn(n){panX=box.clientWidth/2-(+n.x+95)*scale;panY=box.clientHeight/2-(+n.y+48)*scale;fitted=false;apply();}
async function load(fit=false){const r=await fetch('/api/teia');const d=await r.json();nodes=d.nodes;validation=d.validation||[];render();renderValidation();
 if(fit)fitToView();
 const v=document.querySelector('#versions');v.innerHTML=d.versions.map(x=>`<option value="${+x.id}">${esc(x.label)} · ${esc(String(x.created_at).slice(0,16).replace('T',' '))}</option>`).join('')||'<option value="">sem versões</option>';}
function apply(){world.style.transform=`translate(${panX}px,${panY}px) scale(${scale})`;drawEdges();drawMini();}
/* Limites reais da rede (posição + tamanho de cada bloco) */
function bounds(){let x1=Infinity,y1=Infinity,x2=-Infinity,y2=-Infinity;
 nodes.forEach(n=>{x1=Math.min(x1,+n.x);y1=Math.min(y1,+n.y);
  x2=Math.max(x2,+n.x+(n._w||190));y2=Math.max(y2,+n.y+(n._h||96));});
 return nodes.length?{x1,y1,x2,y2,w:x2-x1,h:y2-y1}:{x1:0,y1:0,x2:1,y2:1,w:1,h:1};}
/* Enquadra a teia inteira na caixa, centralizada */
function fitToView(){if(!nodes.length||!box.clientWidth)return;const b=bounds(),pad=26;
 scale=Math.max(MIN_SCALE,Math.min(1.1,(box.clientWidth-pad*2)/b.w,(box.clientHeight-pad*2)/b.h));
 panX=(box.clientWidth-b.w*scale)/2-b.x1*scale;
 panY=(box.clientHeight-b.h*scale)/2-b.y1*scale;
 fitted=true;apply();}
/* Zoom mantendo o ponto sob o cursor (ou o centro) parado na tela */
function zoomAt(cx,cy,factor){const ns=Math.max(MIN_SCALE,Math.min(MAX_SCALE,scale*factor));
 panX=cx-(cx-panX)*(ns/scale);panY=cy-(cy-panY)*(ns/scale);scale=ns;fitted=false;apply();}
function render(){world.querySelectorAll('.node').forEach(e=>e.remove());
 const max=Math.max(...nodes.map(n=>+n.passes),1);
 nodes.forEach(n=>{const el=document.createElement('div');el.className='node';el.dataset.slug=n.slug;el.dataset.type=n.type;
  el.style.left=n.x+'px';el.style.top=n.y+'px';el.style.boxShadow=`0 0 ${Math.round(22*(n.passes/max))}px rgba(212,167,44,${.15+.5*(n.passes/max)})`;
  const clicks=JSON.parse(n.clicks||'{}');const top=Object.entries(clicks).sort((a,b)=>b[1]-a[1])[0];
  const issues=validation.filter(v=>v.slug===n.slug).length;
  el.innerHTML=`<span class="tp">${esc(n.type)}</span>${issues?'<span class="node-badge" title="'+issues+' problema(s) estrutural(is)">⚠️ '+issues+'</span>':''}<h4>${esc(n.title)}</h4><small>${+n.passes} passagens${top?' · top: '+esc(top[0])+' ('+(+top[1])+')':''}</small>`;
  el.tabIndex=0;el.setAttribute('role','button');
  el.setAttribute('aria-label','Bloco '+n.title+' ('+n.slug+')'+(issues?', '+issues+' problema(s) estrutural(is)':''));
  el.addEventListener('keydown',e=>{if(e.key==='Enter'||e.key===' '){e.preventDefault();select(n);}});
  el.addEventListener('pointerdown',e=>startDrag(e,n,el));el.addEventListener('click',()=>select(n));
  world.appendChild(el);n._w=el.offsetWidth||190;n._h=el.offsetHeight||96;});
 apply();}
function center(slug){const n=nodes.find(x=>x.slug===slug);return n?[+n.x+(n._w||190)/2,+n.y+(n._h||96)/2]:[0,0];}
function drawEdges(){svg.setAttribute('viewBox',`0 0 ${box.clientWidth} ${box.clientHeight}`);svg.innerHTML='';
 allEdges().forEach(([a,b])=>{const [x1,y1]=center(a),[x2,y2]=center(b);const p=document.createElementNS('http://www.w3.org/2000/svg','path');
  p.setAttribute('d',`M ${x1*scale+panX} ${y1*scale+panY} C ${x1*scale+panX+70} ${y1*scale+panY}, ${x2*scale+panX-70} ${y2*scale+panY}, ${x2*scale+panX} ${y2*scale+panY}`);
  p.setAttribute('class','edge');p.dataset.from=a;p.dataset.to=b;svg.appendChild(p);});}
function drawMini(){const c=document.querySelector('#minimap');if(!c||!nodes.length)return;const g=c.getContext('2d');g.clearRect(0,0,170,110);
 const b=bounds(),pad=60,k=Math.min(170/(b.w+pad*2),110/(b.h+pad*2));
 const ox=(170-b.w*k)/2-b.x1*k,oy=(110-b.h*k)/2-b.y1*k;miniT={k,ox,oy};
 const mx=x=>x*k+ox,my=y=>y*k+oy;
 g.strokeStyle='rgba(138,109,47,.6)';allEdges().forEach(([a,bb])=>{const [x1,y1]=center(a),[x2,y2]=center(bb);g.beginPath();g.moveTo(mx(x1),my(y1));g.lineTo(mx(x2),my(y2));g.stroke();});
 nodes.forEach(n=>{g.fillStyle=n.slug===sel?'#f3c94f':'#d4a72c';g.fillRect(mx(+n.x),my(+n.y),Math.max(3,(n._w||190)*k),Math.max(2,(n._h||96)*k));});
 /* retângulo do que está visível na tela */
 g.strokeStyle='#f3c94f';g.lineWidth=1.5;
 g.strokeRect(mx(-panX/scale),my(-panY/scale),box.clientWidth/scale*k,box.clientHeight/scale*k);}
function startDrag(e,n,el){e.preventDefault();const sx=e.clientX,sy=e.clientY,ox=n.x,oy=n.y;let moved=false;
 const mv=ev=>{moved=true;fitted=false;n.x=ox+(ev.clientX-sx)/scale;n.y=oy+(ev.clientY-sy)/scale;el.style.left=n.x+'px';el.style.top=n.y+'px';drawEdges();drawMini();};
 const up=()=>{removeEventListener('pointermove',mv);removeEventListener('pointerup',up);if(moved)savePos(n);};
 addEventListener('pointermove',mv);addEventListener('pointerup',up);}
async function savePos(n){await fetch('/api/teia/pos',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({slug:n.slug,x:n.x,y:n.y})});}
function select(n){sel=n.slug;document.querySelectorAll('.node').forEach(e=>e.classList.toggle('sel',e.dataset.slug===sel));
 document.querySelector('#ed-title').textContent=n.title+' ('+n.type+')';
 document.querySelector('#ed-msg').value=n.message||'';
 document.querySelector('#ed-name').value=n.title||'';
 document.querySelector('#ed-keywords').value=n.keywords||'';
 let opts=[];try{opts=JSON.parse(n.options||'[]')}catch(e){}
 document.querySelector('#ed-options').value=opts.map(o=>o[0]+' | '+o[1]).join('\n');
 document.querySelector('#ed-delete').disabled=!+n.custom;
 document.querySelector('#ed-stats').textContent=n.passes+' passagens · cliques: '+(n.clicks||'{}');
 drawMini();}
function editorPayload(slug){return {slug,title:document.querySelector('#ed-name').value,
 message:document.querySelector('#ed-msg').value,keywords:document.querySelector('#ed-keywords').value,
 options:document.querySelector('#ed-options').value};}
async function teiaPost(url,data,okMsg){const fb=document.querySelector('#ed-feedback');fb.textContent='Salvando…';
 try{const r=await fetch(url,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(data)});
  const d=await r.json();fb.textContent=d.ok?okMsg:'⚠️ '+d.error;if(d.ok)await load();return d;
 }catch(e){fb.textContent='⚠️ Conexão tropeçou. Nada foi confirmado.';return {ok:false};}}
document.querySelector('#ed-save').addEventListener('click',async()=>{if(!sel){document.querySelector('#ed-feedback').textContent='Selecione um bloco primeiro.';return;}
 await teiaPost('/api/teia/save',editorPayload(sel),'✅ Salvo. O Dom já responde na nova versão. Teste na conversa. 👑');});
document.querySelector('#ed-create').addEventListener('click',async()=>{
 const slug=document.querySelector('#new-slug').value.trim().toLowerCase();
 const d=await teiaPost('/api/teia/create',editorPayload(slug),'✅ Bloco criado. Informe uma palavra-gatilho para testar com o Dom.');
 if(d.ok){const n=nodes.find(x=>x.slug===slug);if(n)select(n);}});
document.querySelector('#ed-delete').addEventListener('click',async()=>{if(!sel)return;
 if(!confirm('Excluir este bloco criado por você? A versão anterior fica salva.'))return;
 await teiaPost('/api/teia/delete',{slug:sel},'✅ Bloco excluído.');sel=null;});
document.querySelector('#restore').addEventListener('click',async()=>{const id=document.querySelector('#versions').value;if(!id)return;
 if(!confirm('Restaurar esta versão da Teia? Blocos criados depois dela serão removidos. O estado atual fica salvo como nova versão.'))return;
 const fb=document.querySelector('#ed-feedback');fb.textContent='Restaurando…';
 try{const r=await fetch('/api/teia/restore',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({id})});
  const d=await r.json();
  if(d.ok){fb.textContent='✅ Versão restaurada. O estado anterior também ficou salvo nas versões.';await load(true);}
  else fb.textContent='⚠️ '+(d.error||'Não foi possível restaurar.');
 }catch(e){fb.textContent='⚠️ Conexão tropeçou. Nada foi confirmado.';}});
document.querySelector('#fit-all').onclick=()=>fitToView();
document.querySelector('#zoom-in').onclick=()=>zoomAt(box.clientWidth/2,box.clientHeight/2,1.2);
document.querySelector('#zoom-out').onclick=()=>zoomAt(box.clientWidth/2,box.clientHeight/2,1/1.2);
document.querySelector('#search').addEventListener('input',e=>{const q=e.target.value.toLowerCase();
 document.querySelectorAll('.node').forEach(el=>{el.style.opacity=!q||el.textContent.toLowerCase().includes(q)?1:.25;});});
let panning=null;box.addEventListener('pointerdown',e=>{if(e.target===box||e.target===svg){panning=[e.clientX-panX,e.clientY-panY];fitted=false;}});
addEventListener('pointermove',e=>{if(panning){panX=e.clientX-panning[0];panY=e.clientY-panning[1];apply();}});
addEventListener('pointerup',()=>panning=null);
box.addEventListener('wheel',e=>{e.preventDefault();const r=box.getBoundingClientRect();
 zoomAt(e.clientX-r.left,e.clientY-r.top,e.deltaY<0?1.1:1/1.1);},{passive:false});
/* minimapa clicável/arrastável: leva a vista ao ponto tocado */
const mini=document.querySelector('#minimap');let miniDrag=false;
function miniGo(e){if(!miniT)return;const r=mini.getBoundingClientRect();
 const wx=((e.clientX-r.left)*(170/r.width)-miniT.ox)/miniT.k;
 const wy=((e.clientY-r.top)*(110/r.height)-miniT.oy)/miniT.k;
 panX=box.clientWidth/2-wx*scale;panY=box.clientHeight/2-wy*scale;fitted=false;apply();}
mini.addEventListener('pointerdown',e=>{e.preventDefault();e.stopPropagation();miniDrag=true;miniGo(e);});
addEventListener('pointermove',e=>{if(miniDrag)miniGo(e);});
addEventListener('pointerup',()=>miniDrag=false);
/* janela mudou de tamanho: se estava enquadrado, reenquadra */
addEventListener('resize',()=>{if(fitted)fitToView();else apply();});
window.__teiaLight=function(visited){document.querySelectorAll('.node.lit,.edge.lit').forEach(e=>e.classList.remove('lit'));
 visited.forEach((slug,i)=>{setTimeout(()=>{const el=document.querySelector(`.node[data-slug="${slug}"]`);if(el)el.classList.add('lit');
  document.querySelectorAll(`.edge[data-to="${slug}"]`).forEach(p=>p.classList.add('lit'));},i*450);});};
load(true).then(()=>{if(location.search.includes('demo'))setTimeout(()=>window.__teiaLight(['inicio','boasvindas','menu','agendar','barbeiro','dia','horario','confirmar','confirmado']),600);});

</script>
<?php foot($cfg); exit; }
http_response_code(404); head('Não encontrado'); echo '<section class="blk"><h2>Página não encontrada</h2><p><a href="/">Retornar à Dominus</a></p></section>'; foot($cfg);
