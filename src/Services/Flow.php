<?php
namespace Dominus\Services;
use Dominus\Models\Db; use PDO;
class Flow {
 private PDO $p; public array $visited=[];
 function __construct(){ $this->p=Db::pdo(); }
 function node(string $slug): array { $s=$this->p->prepare('SELECT * FROM flow_nodes WHERE slug=?');$s->execute([$slug]);$n=$s->fetch(); if(!$n) throw new \Exception("bloco $slug"); $n['options']=json_decode($n['options'],true)?:[]; return $n; }
 function hit(string $slug,string $click=''): void { $this->visited[]=$slug; $this->p->prepare('UPDATE flow_nodes SET passes=passes+1 WHERE slug=?')->execute([$slug]);
  if($click!==''){ $n=$this->node($slug); $c=json_decode($n['clicks'],true)?:[]; $c[$click]=($c[$click]??0)+1; $this->p->prepare('UPDATE flow_nodes SET clicks=? WHERE slug=?')->execute([json_encode($c,JSON_UNESCAPED_UNICODE),$slug]); } }
 function render(string $msg,array $st): string { $map=['{nome}'=>$st['name']??'campeão','{servico}'=>$st['service_name']??'','{barbeiro}'=>$st['barber_name']??'','{horario}'=>$st['when']??'','{codigo}'=>$st['code']??'','{total}'=>isset($st['total'])?'R$ '.number_format($st['total'],2,',','.'):'','{creditos}'=>$st['credits']??0];
  return strtr($msg,$map); }
 function say(string $slug,array $st): string { $n=$this->node($slug); $this->hit($slug); return $this->render($n['message'],$st); }
 function opts(string $slug): array { $o=array_map(fn($o)=>['label'=>$o[0],'value'=>$o[1]],$this->node($slug)['options']);
  if($slug==='menu'){ $vals=array_column($o,'value');
   if(!in_array('cortes',$vals)) array_splice($o,1,0,[['label'=>'✂️ Catálogo de cortes','value'=>'cortes'],['label'=>'🤔 Não sei qual corte (quiz)','value'=>'quiz']]); }
  return $o; }
 function services(): array { return $this->p->query('SELECT * FROM services')->fetchAll(); }
 function barbers(): array { return $this->p->query('SELECT * FROM barbers')->fetchAll(); }
 function products(): array { return $this->p->query('SELECT * FROM products')->fetchAll(); }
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
 function freeTimes(int $barber,string $date): array { $all=['09:00','10:00','11:00','13:00','14:00','15:00','16:00','17:00','18:00','19:00'];
  $s=$this->p->prepare("SELECT time FROM appointments WHERE barber_id=? AND date=? AND status='confirmado'");$s->execute([$barber,$date]);$busy=array_column($s->fetchAll(),'time');
  $bl=$this->p->prepare('SELECT time FROM barber_blocks WHERE barber_id=? AND date=?');$bl->execute([$barber,$date]);
  $busy=array_merge($busy,array_column($bl->fetchAll(),'time'));
  if($date===date('Y-m-d')) $all=array_values(array_filter($all,fn($t)=>$t>date('H:i')));
  return array_values(array_diff($all,$busy)); }
 function clientByPhone(string $phone): ?array { $s=$this->p->prepare('SELECT * FROM clients WHERE phone=?');$s->execute([$phone]);return $s->fetch()?:null; }

 public function handle(array $st,string $input,string $choice): array {
  $msgs=[];$options=[];$pose='acenar';$step=$st['step']??'start';
  $txt=mb_strtolower(trim($input));
  // texto livre inteligente
  if($input!=='' && !in_array($step,['phone','rating_comment'],true) && !($step==='name' && !str_contains($input,'?') && mb_strlen(trim($input))<=30)){

   // conversa solta: o Dom responde perguntas do dia a dia
   $menuOpts=$this->opts('menu');
   if(preg_match('/qual (é |e )?seu nome|como você se chama|como vc se chama|quem é você|quem e voce|seu nome/',$txt)){
     $msgs[]='Eu sou o Dom! 💈 Mascote e atendente da Barbearia Dominus. E você, como se chama?';
     if(empty($st['name'])){ $st['step']='name'; return $this->out($msgs,[],$st,'acenar'); }
     return $this->out($msgs,$menuOpts,$st,'acenar'); }
   if(preg_match('/^(oi|olá|ola|eae|e aí|fala|bom dia|boa tarde|boa noite)\b/',$txt)){
     $msgs[]='Fala, '.($st['name']??'campeão').'! 👋 Que bom te ver na Dominus. Quer agendar um corte ou só dar uma olhada?';
     if(empty($st['name'])){ $msgs[]='Ah, e como você se chama?'; $st['step']='name'; return $this->out($msgs,[],$st,'acenar'); }
     $st['step']='menu'; return $this->out($msgs,$menuOpts,$st,'acenar'); }
   if(preg_match('/tudo bem|como você está|como vc ta|beleza\?/',$txt)){
     $msgs[]='Tô ótimo, tesoura afiada e café passado! ☕ E você, '.($st['name']??'campeão').'? Bora deixar esse visual na régua?';
     $st['step']='menu'; return $this->out($msgs,$menuOpts,$st,'joinha'); }
   if(preg_match('/onde|endereço|endereco|fica|localização|localizacao/',$txt)){
     $msgs[]='A gente fica na Rua do Estilo, 100. 📍 Seg a Sáb, das 9h às 20h. Quer que eu reserve um horário pra você?';
     return $this->out($msgs,[['📅 Agendar horário','agendar'],['Voltar ao menu','menu']],$st,'apontar'); }
   if(preg_match('/que horas|horário de funcionamento|abre|fecha|funciona/',$txt) && !preg_match('/agendar|marcar/',$txt)){
     $msgs[]='Funcionamos de segunda a sábado, das 9h às 20h. 🕘 Domingo é dia de descansar a tesoura. Quer agendar?';
     return $this->out($msgs,[['📅 Agendar horário','agendar'],['Voltar ao menu','menu']],$st,'apontar'); }
   if(preg_match('/obrigado|valeu|brigado/',$txt)){
     $msgs[]='Imagina, '.($st['name']??'campeão').'! 😎 Precisando, é só chamar o Dom.'; $st['step']='menu';
     return $this->out($msgs,$menuOpts,$st,'joinha'); }
   if(preg_match('/tchau|até mais|fui/',$txt)){
     $msgs[]='Até mais, '.($st['name']??'campeão').'! 👋 Volta logo pra manter o estilo na régua.'; 
     return $this->out($msgs,[['Voltar ao menu','menu']],$st,'acenar'); }
   if(preg_match('/você é (um )?robô|voce e robo|é ia|inteligência artificial/',$txt)){
     $msgs[]='Sou o Dom, mascote digital da Dominus. 🤖✂️ Não corto cabelo de verdade, mas agendo, recomendo corte e nunca deixo você na mão.';
     $st['step']='menu'; return $this->out($msgs,$menuOpts,$st,'pensar'); }
   if(preg_match('/cancelar|remarcar/',$txt)){ $msgs[]='Sem problema! Me passa o código do agendamento (ex.: DOM-1234) que eu cancelo/remarco.'; $st['step']='cancel_code'; return $this->out($msgs,[['Voltar ao menu','menu']],$st,'pensar'); }
   if(preg_match('/indeciso|qual corte|quiz|recomenda|n[aã]o sei/',$txt)){ return $this->quizStart($st); }
   $cut=$this->findCut($txt);
   if($cut && preg_match('/quero|agendar|cortar|corte|s[aá]bado|amanh[aã]|hoje|manh[aã]|tarde/',$txt)){
     $st=$this->applyCut($st,$cut);
     if(str_contains($txt,'sábado')||str_contains($txt,'sabado')) $st['date']=date('Y-m-d',strtotime('next saturday'));
     if(str_contains($txt,'amanhã')||str_contains($txt,'amanha')) $st['date']=date('Y-m-d',strtotime('+1 day'));
     if(str_contains($txt,'hoje')) $st['date']=date('Y-m-d');
     $st['pref']=str_contains($txt,'manhã')||str_contains($txt,'manha')?'manha':(str_contains($txt,'tarde')?'tarde':'');
     $msgs[]='Boa escolha, '.($st['name']??'campeão').'! ✂️ '.$cut['name'].' — R$ '.number_format($cut['price'],0,',','.').', uns '.$cut['duration'].' min'.($st['date']?', em '.date('d/m',strtotime($st['date'])):'').'. Bora fechar.';
     if(empty($st['name'])){ $st['step']='name'; $msgs[]='Como você se chama?'; return $this->out($msgs,[],$st,'acenar'); }
     $st['step']='barber'; $msgs[]=$this->say('barbeiro',$st);
     return $this->out($msgs,$this->barberOpts(),$st,'apontar');
   }
   if(preg_match('/cortar|corte|barba|agendar|hor[aá]rio/',$txt)){
     $st['service_id']=str_contains($txt,'barba')&&!str_contains($txt,'cort')?2:1;
     if(str_contains($txt,'combo')||(str_contains($txt,'barba')&&str_contains($txt,'cort'))) $st['service_id']=3;
     $st['service_name']=$this->serviceName($st['service_id']);
     if(str_contains($txt,'sábado')||str_contains($txt,'sabado')) $st['date']=date('Y-m-d',strtotime('next saturday'));
     if(str_contains($txt,'amanhã')||str_contains($txt,'amanha')) $st['date']=date('Y-m-d',strtotime('+1 day'));
     if(str_contains($txt,'hoje')) $st['date']=date('Y-m-d');
     $st['pref']=str_contains($txt,'manhã')||str_contains($txt,'manha')?'manha':(str_contains($txt,'tarde')?'tarde':'');
     $msgs[]='Entendi, '.($st['name']??'campeão').'! '.$st['service_name'].($st['date']?' em '.date('d/m',strtotime($st['date'])):'').($st['pref']?' de '.($st['pref']==='manha'?'manhã':'tarde'):'').'. Bora fechar isso. 💈';
     $step='barber'; $st['step']='barber'; $msgs[]=$this->say('barbeiro',$st);
     return $this->out($msgs,$this->barberOpts(),$st,'apontar');
   }
   if(preg_match('/produto|loja|comprar|pomada|óleo|oleo/',$txt)){ $choice='loja'; }
   elseif(preg_match('/clube|assinatura/',$txt)){ $choice='clube'; }
   elseif(preg_match('/humano|atendente|gerente/',$txt)){ $choice='humano'; }
   elseif(preg_match('/preço|preco|valor|quanto/',$txt)){ $msgs[]="Corte R$ 45, Barba Ritual R$ 35, Combo R$ 70. Quer agendar?"; return $this->out($msgs,[['📅 Agendar','agendar'],['Voltar ao menu','menu']],$st,'joinha'); }
   elseif($step==='menu' && $input!==''){ $msgs[]='Não peguei essa, mas eu aprendo rápido 😅 Escolhe uma opção aí embaixo ou digita "quero cortar sábado de manhã".'; return $this->out($msgs,$this->opts('menu'),$st,'pensar'); }
  }
  if($choice!=='' && ($step==='start'||str_starts_with($choice,'cut:')||$choice==='quiz'||$choice==='cortes')) return $this->choice($st,$choice,$step);
  switch($step){
   case 'start':
     $this->hit('inicio');
     if(empty($st['name'])){ $msgs[]='Fala! Eu sou o Dom, da Barbearia Dominus. ✂️ Como você se chama?'; $st['step']='name'; return $this->out($msgs,[],$st,'acenar'); }
     $msgs[]=$this->say('boasvindas',$st); $msgs[]=$this->say('promo',$st); $st['step']='menu';
     return $this->out($msgs,$this->opts('menu'),$st,'acenar');
   case 'name':
     $st['name']=ucwords(mb_strtolower(trim($input)))?:'Campeão'; $msgs[]='Prazer, '.$st['name'].'! Me passa seu WhatsApp (só números) pra eu lembrar de você nas próximas.';
     $st['step']='phone'; return $this->out($msgs,[],$st,'joinha');
   case 'phone':
     $st['phone']=preg_replace('/\D/','',$input); $cli=$this->clientByPhone($st['phone']);
     if($cli){ $st['name']=$cli['name']; $st['credits']=(int)$cli['credits']; $st['club']=(int)$cli['club'];
       $bname=''; foreach($this->barbers() as $b) if($b['id']==$cli['barber_id'])$bname=$b['name'];
       $lvl=Extras::level((int)($cli['club_points']??0)); $st['club_level']=$lvl['name'];$st['club_points']=$lvl['points'];
       $msgs[]='Te reconheci, '.$st['name'].'! 👑 Último serviço: '.$cli['last_service'].' com '.$bname.'. Clube '.$lvl['icon'].' '.$lvl['name'].' ('.$lvl['points'].' pts).';
       if(($cli['birthday']??'')===date('m-d')) $msgs[]='🎂 Feliz aniversário! Hoje o Dom libera um benefício: barba grátis no combo. Aproveita!';
       elseif(!empty($cli['last_visit'])&&strtotime($cli['last_visit'])<strtotime('-30 days'))
        $msgs[]='Sentimos sua falta! Faz mais de 30 dias. Volte hoje com 15% de desconto fora de pico. ✂️';
       if(!empty($cli['last_cut_slug'])&&empty($st['cut_id'])){
        $usual=$this->cutBySlug($cli['last_cut_slug']);
        if($usual){ $st['step']='menu';
         return $this->out(array_merge($msgs,['Seu corte de sempre é '.$usual['name'].'. Repete ele ou varia hoje?']),
          [['✂️ Repetir '.$usual['name'],'cut:'.$usual['slug']],['Ver catálogo','cortes'],['Menu','menu']],$st,'joinha'); } }
     } else { $code='DOM-'.strtoupper(substr(preg_replace('/[^a-z]/i','',$st['name']),0,6));
       $this->p->prepare('INSERT OR IGNORE INTO clients(name,phone,referral_code,tags) VALUES(?,?,?,?)')->execute([$st['name'],$st['phone'],$code,'novo']);
       $msgs[]=$this->say('boasvindas',$st); }
     if(!empty($st['cut_id'])){ $st['step']='barber'; $msgs[]='Você escolheu '.$st['cut_name'].'. ✂️ '.$this->say('barbeiro',$st);
       return $this->out($msgs,$this->barberOpts(),$st,'apontar'); }
     $msgs[]=$this->say('promo',$st); $st['step']='menu'; return $this->out($msgs,$this->opts('menu'),$st,'acenar');
   case 'cancel_code':
     $code=strtoupper(trim($input)); $s=$this->p->prepare("UPDATE appointments SET status='cancelado' WHERE code=? AND status='confirmado'");$s->execute([$code]);
     $msgs[]=$s->rowCount()?"Agendamento $code cancelado. Quando quiser, agenda de novo comigo. ✂️":"Não achei agendamento ativo com esse código. Confere aí?";
     $st['step']='menu'; return $this->out($msgs,$this->opts('menu'),$st,'joinha');
   case 'rating_comment':
     $this->p->prepare('INSERT INTO ratings(name,stars,comment,created_at) VALUES(?,?,?,?)')->execute([$st['name']??'Cliente',$st['stars']??5,$input,date('c')]);
     $msgs[]='Valeu pelo retorno, '.($st['name']??'campeão').'! Isso ajuda a Dominus a ficar cada vez melhor. 👑';
     $st['step']='menu'; return $this->out($msgs,$this->opts('menu'),$st,'comemorar');
  }
  // escolhas por botão
  if($choice!=='' || in_array($step,['service','barber','day','time','confirm','shop','club','rating'],true)){
   return $this->choice($st,$choice,$step);
  }
  $st['step']='menu'; return $this->out([$this->say('menu',$st)],$this->opts('menu'),$st,'apontar');
 }
 private function serviceName(int $id): string { $s=$this->p->prepare('SELECT name FROM services WHERE id=?');$s->execute([$id]);return (string)$s->fetchColumn(); }
 private function barberOpts(): array { return array_map(fn($b)=>['label'=>'💈 '.$b['name'].' ⭐'.$b['rating'],'value'=>'barber:'.$b['id']],$this->barbers()); }
 private function out(array $msgs,array $options,array $st,string $pose): array {
  $options=array_map(fn($o)=>is_array($o)&&isset($o['label'])?$o:['label'=>$o[0],'value'=>$o[1]],$options);
  return ['messages'=>$msgs,'options'=>$options,'state'=>$st,'pose'=>$pose,'visited'=>$this->visited];
 }
 private function choice(array $st,string $choice,string $step): array {
  $msgs=[];
  if($choice==='menu'||$choice===''){ if($step==='menu'||$choice==='menu'){ $st['step']='menu'; return $this->out([$this->say('menu',$st)],$this->opts('menu'),$st,'apontar'); } }
  if($choice==='cortes'){ $st['step']='cortes'; $opts=[];
    foreach($this->cuts() as $c)$opts[]=['label'=>'✂️ '.$c['name'].' — R$ '.number_format($c['price'],0,',','.'),'value'=>'cut:'.$c['slug']];
    $opts[]=['label'=>'🤔 Não sei, faz o quiz','value'=>'quiz']; $opts[]=['label'=>'Voltar ao menu','value'=>'menu'];
    return $this->out(['Catálogo Dominus: 15 cortes, '.($st['name']??'campeão').'. Escolhe um que eu já agendo com ele:'],$opts,$st,'apontar'); }
  if(str_starts_with($choice,'cut:')){ $cut=$this->cutBySlug(substr($choice,4));
    if(!$cut) return $this->out(['Esse corte não achei 😬'],[['✂️ Ver cortes','cortes'],['Menu','menu']],$st,'pensar');
    $st=$this->applyCut($st,$cut);
    if(empty($st['name'])){ $st['step']='name'; return $this->out(['Boa! ✂️ '.$cut['name'].' escolhido. Como você se chama?'],[],$st,'acenar'); }
    $st['step']='barber'; return $this->out(['Boa escolha! ✂️ '.$cut['name'].' — R$ '.number_format($cut['price'],0,',','.').'. '.$this->say('barbeiro',$st)],$this->barberOpts(),$st,'apontar'); }
  if($choice==='quiz') return $this->quizStart($st);
  if(str_starts_with($choice,'quiz_len:')){ $st['quiz_len']=substr($choice,9); $st['step']='quiz2';
    return $this->out(['E manutenção? Quanto trabalho você topa ter com o cabelo?'],
     [['🧘 Quase zero','quiz_maint:baixa'],['🪮 Normal, arrumo em casa','quiz_maint:media'],['🔥 Topo cuidar todo dia','quiz_maint:alta']],$st,'pensar'); }
  if(str_starts_with($choice,'quiz_maint:')){ $st['quiz_maint']=substr($choice,11); $st['step']='quiz3';
    return $this->out(['Última: qual é a sua vibe?'],
     [['👔 Clássica e alinhada','quiz_style:classico'],['😎 Moderna','quiz_style:moderno'],['🤘 Ousada, quero chamar atenção','quiz_style:ousado']],$st,'pensar'); }
  if(str_starts_with($choice,'quiz_style:')){ $st['quiz_style']=substr($choice,11); $rec=$this->quizRecommend($st);
    $top=$rec[0]['cut']; $second=$rec[1]['cut']; $st['step']='quiz_done';
    return $this->out(['Analisei aqui, '.($st['name']??'campeão').'. 🎯 Minha recomendação pra você: '.$top['name'].' — '.$top['descr'].' R$ '.number_format($top['price'],0,',','.').', manutenção '.$top['maintenance'].'. Segunda opção: '.$second['name'].'.'],
     [['✂️ Agendar '.$top['name'],'cut:'.$top['slug']],['✂️ Prefiro '.$second['name'],'cut:'.$second['slug']],['Ver catálogo todo','cortes']],$st,'comemorar'); }
  if($choice==='agendar'){ $this->hit('menu','📅 Agendar horário'); $st['step']='service'; $msgs[]=$this->say('agendar',$st);
    $opts=array_map(fn($s)=>['label'=>$s['name'].' — R$ '.number_format($s['price'],0,',','.'),'value'=>'service:'.$s['id']],$this->services());
    return $this->out($msgs,$opts,$st,'apontar'); }
  if(str_starts_with($choice,'service:')){ $st['service_id']=(int)substr($choice,8); $st['service_name']=$this->serviceName($st['service_id']);
    if($st['service_id']===1){ $st['step']='combo'; $msgs[]=$this->say('combo',$st);
      return $this->out($msgs,[['🔥 Quero o combo','service:3'],['Só o corte mesmo','barber_step']],$st,'joinha'); }
    $st['step']='barber'; $msgs[]=$this->say('barbeiro',$st); return $this->out($msgs,$this->barberOpts(),$st,'apontar'); }
  if($choice==='barber_step'){ $st['step']='barber'; return $this->out([$this->say('barbeiro',$st)],$this->barberOpts(),$st,'apontar'); }
  if(str_starts_with($choice,'barber:')){ $st['barber_id']=(int)substr($choice,7);
    foreach($this->barbers() as $b) if($b['id']==$st['barber_id'])$st['barber_name']=$b['name'];
    if(!empty($st['date'])) return $this->times($st);
    $st['step']='day'; $msgs[]=$this->say('dia',$st); $opts=[];
    for($i=0;$i<7;$i++){ $d=strtotime("+$i days"); if(date('w',$d)==='0')continue; $opts[]=['label'=>ucfirst($this->weekday($d)).' '.date('d/m',$d),'value'=>'day:'.date('Y-m-d',$d)]; }
    return $this->out($msgs,$opts,$st,'apontar'); }
  if(str_starts_with($choice,'day:')){ $st['date']=substr($choice,4); return $this->times($st); }
  if($choice==='fila'){ $this->hit('fila'); $this->p->prepare('INSERT INTO waitlist(name,phone,service_id,barber_id,date,created_at) VALUES(?,?,?,?,?,?)')
      ->execute([$st['name']??'Cliente',$st['phone']??'',$st['service_id']??1,$st['barber_id']??1,$st['date']??date('Y-m-d'),date('c')]);
    $st['step']='menu'; return $this->out([$this->say('fila',$st)],$this->opts('menu'),$st,'joinha'); }
  if(str_starts_with($choice,'time:')){ $st['time']=substr($choice,5); $st['when']=date('d/m',strtotime($st['date'])).' às '.$st['time'];
    $st['step']='confirm'; return $this->out([$this->say('confirmar',$st)],[['✅ Confirmar','confirm_yes'],['Trocar horário','day_back']],$st,'pensar'); }
  if($choice==='day_back'){ $st['step']='day'; $opts=[]; for($i=0;$i<7;$i++){$d=strtotime("+$i days");if(date('w',$d)==='0')continue;$opts[]=['label'=>ucfirst($this->weekday($d)).' '.date('d/m',$d),'value'=>'day:'.date('Y-m-d',$d)];}
    return $this->out([$this->say('dia',$st)],$opts,$st,'apontar'); }
  if($choice==='confirm_yes'){ return $this->book($st); }
  if($choice==='loja'){ $this->hit('menu','🛍️ Loja Dominus'); $st['step']='shop'; $msgs[]=$this->say('loja',$st); $opts=[];
    foreach($this->products() as $pr){ if($pr['stock']>0)$opts[]=['label'=>$pr['emoji'].' '.$pr['name'].' — R$ '.number_format($pr['price'],2,',','.'),'value'=>'product:'.$pr['id']]; }
    $opts[]=['label'=>'Voltar ao menu','value'=>'menu']; return $this->out($msgs,$opts,$st,'apontar'); }
  if(str_starts_with($choice,'product:')){ $id=(int)substr($choice,8); $s=$this->p->prepare('SELECT * FROM products WHERE id=?');$s->execute([$id]);$pr=$s->fetch();
    if(!$pr||$pr['stock']<=0){ return $this->out(['Esse acabou no estoque 😬 Quer outro?'],[['🛍️ Ver loja','loja'],['Menu','menu']],$st,'pensar'); }
    $code='PED-'.random_int(1000,9999); $st['code']=$code; $st['total']=(float)$pr['price'];
    $this->p->prepare('UPDATE products SET stock=stock-1 WHERE id=?')->execute([$id]);
    $this->p->prepare('INSERT INTO orders(code,client_name,phone,items,total,created_at) VALUES(?,?,?,?,?,?)')
      ->execute([$code,$st['name']??'Cliente',$st['phone']??'',json_encode([['id'=>$id,'name'=>$pr['name'],'qty'=>1,'price'=>$pr['price']]],JSON_UNESCAPED_UNICODE),$pr['price'],date('c')]);
    $this->tag($st,'comprador'); $st['step']='menu';
    return $this->out([$this->say('pedido',$st)],$this->opts('menu'),$st,'comemorar'); }
  if($choice==='clube'){ $this->hit('menu','👑 Clube Dominus'); $st['credits']=$st['credits']??0; $st['step']='club';
    $lvl=Extras::level((int)($st['club_points']??0));
    return $this->out([$this->say('clube',$st),'Seu nível: '.$lvl['icon'].' '.$lvl['name'].' · '.$lvl['points'].' pts'.($lvl['next']?' · faltam '.($lvl['next']-$lvl['points']).' pro próximo nível':' · nível máximo!').' Benefício: '.$lvl['benefit'].'.'],
     [['👑 Assinar o Clube','club_join'],['Usar 1 crédito','club_use'],['Voltar','menu']],$st,'joinha'); }
  if($choice==='club_join'){ $st['club']=1;$st['credits']=($st['credits']??0)+4;
    if(!empty($st['phone']))$this->p->prepare('UPDATE clients SET club=1,credits=credits+4 WHERE phone=?')->execute([$st['phone']]);
    $this->tag($st,'clube'); $st['step']='menu';
    return $this->out(['Bem-vindo ao Clube Dominus, '.($st['name']??'campeão').'! 👑 4 créditos na conta e prioridade na agenda.'],$this->opts('menu'),$st,'comemorar'); }
  if($choice==='club_use'){ if(($st['credits']??0)>0){$st['credits']--; if(!empty($st['phone']))$this->p->prepare('UPDATE clients SET credits=credits-1 WHERE phone=? AND credits>0')->execute([$st['phone']]);
      $m='Crédito usado! Restam '.$st['credits'].'. Bora agendar?';} else $m='Você ainda não tem créditos. Assina o Clube que eu libero 4 na hora. 👑';
    $st['step']='menu'; return $this->out([$m],[['📅 Agendar','agendar'],['Menu','menu']],$st,'joinha'); }
  if($choice==='indicacao'){ $st['code']='DOM-'.strtoupper(substr(preg_replace('/[^a-z]/i','',$st['name']??'AMIGO'),0,6));
    $this->p->prepare('INSERT INTO referrals(code,from_name,to_name,created_at) VALUES(?,?,?,?)')->execute([$st['code'],$st['name']??'','',date('c')]);
    $st['step']='menu'; return $this->out([$this->say('indicacao',$st)],$this->opts('menu'),$st,'comemorar'); }
  if($choice==='avaliacao'){ $st['step']='rating'; return $this->out([$this->say('avaliacao',$st)],
    [['⭐⭐⭐⭐⭐','stars:5'],['⭐⭐⭐⭐','stars:4'],['⭐⭐⭐','stars:3'],['⭐⭐','stars:2'],['⭐','stars:1']],$st,'pensar'); }
  if(str_starts_with($choice,'stars:')){ $st['stars']=(int)substr($choice,6);
    if($st['stars']<=2){ $this->p->prepare('INSERT INTO alerts(type,message,created_at) VALUES(?,?,?)')->execute(['avaliacao_baixa',($st['name']??'Cliente').' avaliou com '.$st['stars'].' estrela(s)',date('c')]);
      $st['step']='menu'; return $this->out([$this->say('gerente',$st)],$this->opts('menu'),$st,'pensar'); }
    $st['step']='rating_comment'; return $this->out(['Boa! ⭐ Conta rapidinho o que você mais curtiu:'],[],$st,'comemorar'); }
  if($choice==='humano'){ $this->p->prepare('INSERT INTO alerts(type,message,created_at) VALUES(?,?,?)')->execute(['humano',($st['name']??'Cliente').' pediu atendimento humano',date('c')]);
    $st['step']='menu'; return $this->out([$this->say('humano',$st)],$this->opts('menu'),$st,'acenar'); }
  $st['step']='menu'; return $this->out([$this->say('menu',$st)],$this->opts('menu'),$st,'apontar');
 }
 private function quizStart(array $st): array { $st['step']='quiz1';
  return $this->out(['Bora descobrir seu corte, '.($st['name']??'campeão').'. 🤔 3 perguntinhas rápidas. Primeira: comprimento que você curte?'],
   [['✂️ Curto, bem prático','quiz_len:curto'],['💈 Médio, equilibrado','quiz_len:medio'],['🦁 Longo, com presença','quiz_len:longo']],$st,'pensar'); }
 private function times(array $st): array { $free=$this->freeTimes((int)$st['barber_id'],$st['date']);
  if(!empty($st['pref'])){ $f=array_values(array_filter($free,fn($t)=>$st['pref']==='manha'?$t<'12:00':$t>='13:00')); if($f)$free=$f; }
  if(!$free){ $st['step']='menu'; return $this->out([$this->say('lotado',$st)],$this->opts('lotado'),$st,'pensar'); }
  $st['step']='time'; $base=!empty($st['cut_id'])?(float)$st['price']:45;
  $opts=array_map(function($t)use($base,$st){ $d=Extras::dynamicPrice($base,$t,!empty($st['club']));
   return ['label'=>'🕐 '.$t.($d['label']?' · '.$d['label'].' R$ '.number_format($d['price'],2,',','.') :''),'value'=>'time:'.$t];},$free);
  return $this->out([$this->say('horario',$st)],$opts,$st,'apontar'); }
 private function book(array $st): array {
  $s=$this->p->prepare("SELECT COUNT(*) FROM appointments WHERE barber_id=? AND date=? AND time=? AND status='confirmado'");
  $s->execute([$st['barber_id'],$st['date'],$st['time']]);
  if((int)$s->fetchColumn()>0){ return $this->out(['Ops, esse horário acabou de ser ocupado 😬 Escolhe outro:'],[['Ver horários','day:'.$st['date']]],$st,'pensar'); }
  $code='DOM-'.random_int(1000,9999); $st['code']=$code;
  $base=!empty($st['cut_id'])?(float)$st['price']:(float)$this->p->query('SELECT price FROM services WHERE id='.(int)$st['service_id'])->fetchColumn();
  $dyn=Extras::dynamicPrice($base,$st['time'],!empty($st['club'])); $price=$dyn['price'];
  $this->p->prepare('INSERT INTO appointments(code,client_name,phone,service_id,barber_id,date,time,price,created_at,cut_id) VALUES(?,?,?,?,?,?,?,?,?,?)')
   ->execute([$code,$st['name']??'Cliente',$st['phone']??'',$st['service_id'],$st['barber_id'],$st['date'],$st['time'],$price,date('c'),$st['cut_id']??null]);
  if(!empty($st['phone'])) $this->p->prepare('UPDATE clients SET barber_id=?,last_service=?,last_visit=?,last_cut_slug=COALESCE(?,last_cut_slug),club_points=club_points+10 WHERE phone=?')
   ->execute([$st['barber_id'],$st['service_name'],date('Y-m-d'),$st['cut_slug']??null,$st['phone']]);
  $this->tag($st,'agendou'); $st['step']='menu';
  $prod=Extras::recommendProduct($this->p,$st['cut_slug']??null);
  $msgs=[$this->say('confirmado',$st)];
  if($dyn['label']) $msgs[]='Preço fechado: R$ '.number_format($price,2,',','.').' ('.$dyn['label'].').';
  $opts=[['Voltar ao menu','menu']];
  if($prod){ $msgs[]='Dom vendedor aqui 😎 Pra manter esse '.($st['cut_name']??'corte').' na régua, leva '.$prod['name'].' por R$ '.number_format($prod['price'],2,',','.').'? Separo pra você retirar no dia.';
   array_unshift($opts,['🛍️ Quero '.$prod['name'],'product:'.$prod['id']]); }
  return $this->out($msgs,$opts,$st,'comemorar'); }
 private function tag(array $st,string $tag): void { if(empty($st['phone']))return;
  $c=$this->clientByPhone($st['phone']); if(!$c)return; $tags=array_filter(explode(',',$c['tags'])); if(!in_array($tag,$tags))$tags[]=$tag;
  $this->p->prepare('UPDATE clients SET tags=? WHERE phone=?')->execute([implode(',',$tags),$st['phone']]); }
 private function weekday(int $ts): string { return ['domingo','segunda','terça','quarta','quinta','sexta','sábado'][(int)date('w',$ts)]; }
}
