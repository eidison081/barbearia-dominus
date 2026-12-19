<?php
putenv('DOMINUS_DB='.sys_get_temp_dir().'/dominus-test-'.getmypid().'.sqlite');
spl_autoload_register(fn($c)=>file_exists($f=dirname(__DIR__).'/src/'.str_replace(['Dominus\\','\\'],['','/'],$c).'.php')?require $f:null);
use Dominus\Models\Db; use Dominus\Services\Flow; use Dominus\Services\Extras;
$pass=0;$fail=0;function ok($cond,$name){global $pass,$fail;if($cond){$pass++;echo "✓ $name\n";}else{$fail++;echo "✗ $name\n";}}
$p=Db::pdo();$f=new Flow();
function verifyState($f,$name,$phone){ // sem código: só telefone
 return $f->handle(['name'=>$name,'step'=>'phone'],$phone,''); }
// fluxo básico + memória
$r=$f->handle([],'','');ok(str_contains($r['messages'][0],'Dom'),'boas-vindas pede nome');
$r=$f->handle($r['state'],'Eidison Teste','');ok($r['state']['step']==='intro_phone','nome aceito e WhatsApp opcional pedido');
$r=$f->handle($r['state'],'','intro_skip_phone');
ok($r['state']['step']==='menu'&&str_contains(implode(' ',$r['messages']),'menu ou prefere perguntar'),'pular WhatsApp conclui abertura');
$r=$f->handle($r['state'],'','menu');ok(count($r['options'])>=5,'menu com opções');
$st=$r['state'];
// texto livre
$r=$f->handle($st,'quero cortar sábado de manhã','');ok(($r['state']['service_id']??0)===1&&!empty($r['state']['date']),'texto livre entende corte sábado');
$r=$f->handle($r['state'],'','barber:1');ok(count($r['options'])>0,'horários livres reais');
$time=$r['options'][0]['value'];$r=$f->handle($r['state'],'',$time);ok(str_contains($r['messages'][0],'confirme os detalhes'),'confirmação com variáveis');
$r=$f->handle($r['state'],'','confirm_yes');ok(($r['state']['step']??'')==='phone','telefone só pedido na confirmação da reserva');
$r=$f->handle($r['state'],'81988887777','');ok(($r['state']['step']??'')==='confirm','após telefone volta à confirmação sem código');
$r=$f->handle($r['state'],'','confirm_yes');ok(str_contains(implode(' ',$r['messages']),'DOM-'),'agendamento com código');
ok((int)$p->query("SELECT COUNT(*) FROM appointments WHERE status='confirmado' AND code NOT LIKE 'HIST-%'")->fetchColumn()===1,'agendamento persistiu');
// choque de horário
$st2=['name'=>'Outro','phone'=>'81977776666','step'=>'confirm','service_id'=>1,'service_name'=>'Corte Dominus','barber_id'=>1,'barber_name'=>'Rafael','date'=>$r['state']['date'],'time'=>$r['state']['time'],'when'=>'x'];
$r2=$f->handle($st2,'','confirm_yes');ok(str_contains(implode(' ',$r2['messages']),'ocupado'),'sem choque de horário');
// cancelar
$code=$p->query("SELECT code FROM appointments LIMIT 1")->fetchColumn();
$vr=verifyState($f,'Eidison Teste','81988887777');
$r=$f->handle(array_merge($vr['state'],['step'=>'menu']),'cancelar meu horário','');$r=$f->handle($r['state'],$code,'');
ok(str_contains($r['messages'][0],'cancelado'),'cancelamento pelo fluxo');
// loja no fluxo baixa estoque
$before=(int)$p->query('SELECT stock FROM products WHERE id=1')->fetchColumn();
$r=$f->handle(['name'=>'E','phone'=>'81988887777','step'=>'menu'],'','loja');ok(count($r['options'])>3,'loja no fluxo');
$r=$f->handle($r['state'],'','product:1');ok(str_contains(implode(' ',$r['messages']),'PED-'),'pedido com código');
ok((int)$p->query('SELECT stock FROM products WHERE id=1')->fetchColumn()===$before-1,'estoque baixou');
// clube + indicação + avaliação baixa gera alerta
$vr=verifyState($f,'E','81988887777');
$r=$f->handle(array_merge($vr['state'],['step'=>'menu']),'','clube');$r=$f->handle($r['state'],'','club_join');
ok((int)$p->query("SELECT credits FROM clients WHERE phone='81988887777'")->fetchColumn()>=4,'clube libera créditos');
$vr=verifyState($f,'Eidison','81988887777');
$r=$f->handle(array_merge($vr['state'],['step'=>'menu']),'','indicacao');ok(str_contains($r['messages'][0],'DOM-EIDISO'),'código de indicação');
$r=$f->handle(['name'=>'E','step'=>'menu'],'','avaliacao');$r=$f->handle($r['state'],'','stars:1');
ok((int)$p->query("SELECT COUNT(*) FROM alerts WHERE type='avaliacao_baixa'")->fetchColumn()>=1,'nota baixa chama gerente/alerta');
// teia: edição obedece + estatística
$p->prepare("UPDATE flow_nodes SET message='Mensagem editada na teia, {nome}!' WHERE slug='boasvindas'")->execute();
$r=$f->handle(['name'=>'Zé','phone'=>'81966665555','step'=>'phone'],'81966665555','');
ok(str_contains(implode(' ',$r['messages']),'Mensagem editada na teia'),'fluxo obedece edição da teia');
ok((int)$p->query("SELECT passes FROM flow_nodes WHERE slug='menu'")->fetchColumn()>390,'estatística por bloco sobe');
// fila de espera: lota um dia
$date=date('Y-m-d',strtotime('+2 days')); if(date('w',strtotime($date))==='0')$date=date('Y-m-d',strtotime('+3 days')); // domingo fecha
foreach(['09:00','10:00','11:00','13:00','14:00','15:00','16:00','17:00','18:00','19:00'] as $i=>$t)
 $p->prepare("INSERT INTO appointments(code,client_name,service_id,barber_id,date,time,price,created_at) VALUES(?,?,?,?,?,?,?,?)")
  ->execute(['DOM-9'.$i,'X',1,2,$date,$t,45,date('c')]);
$r=$f->handle(['name'=>'E','step'=>'day','service_id'=>1,'service_name'=>'Corte','barber_id'=>2,'barber_name'=>'Thiago'],'','day:'.$date);
ok(str_contains(implode(' ',$r['messages']),'Não há horários disponíveis'),'condição lotado desvia pra fila');
$p->prepare("INSERT OR IGNORE INTO clients(name,phone,tags) VALUES('E','81966660001','')")->execute();
$vrF=verifyState($f,'E','81966660001');
$r=$f->handle(array_merge($vrF['state'],$r['state'],['step'=>'menu']),'','fila');
ok((int)$p->query('SELECT COUNT(*) FROM waitlist')->fetchColumn()===1,'fila de espera persiste (telefone verificado)');

// catálogo de cortes
ok((int)$p->query('SELECT COUNT(*) FROM cuts')->fetchColumn()===15,'catálogo tem 15 cortes');
ok($p->query("SELECT name FROM cuts WHERE slug='texturizado'")->fetchColumn()==='Texturizado Moderno','nome corrigido Texturizado Moderno');
$cls=array_filter($f->cuts(),fn($c)=>str_contains($c['tags'],'classico'));
ok(count($cls)>=3&&count($cls)<15,'filtro clássico separa cortes');
$curtos=array_filter($f->cuts(),fn($c)=>$c['length']==='curto');
ok(count($curtos)>=4,'filtro curto funciona');
// fluxo reconhece corte no texto livre
$r=$f->handle(['name'=>'Eidison','phone'=>'81988887777','step'=>'menu'],'quero um taper fade sábado','');
ok(($r['state']['cut_slug']??'')==='taper-fade'&&($r['state']['step']??'')==='barber','texto livre reconhece taper fade');
$r=$f->handle($r['state'],'','barber:1');ok(count($r['options'])>0,'horários após corte escolhido');
$r=$f->handle($r['state'],'',$r['options'][0]['value']);
ok(str_contains($r['messages'][0],'Taper Fade'),'confirmação mostra o corte');
$r=$f->handle($r['state'],'','confirm_yes');
$row=$p->query("SELECT a.cut_id,c.name FROM appointments a JOIN cuts c ON c.id=a.cut_id ORDER BY a.id DESC LIMIT 1")->fetch();
ok($row&&$row['name']==='Taper Fade','agendamento persiste o corte');
// botão do catálogo sem nome ainda
$r=$f->handle([],'','cut:jaca');ok(($r['state']['cut_slug']??'')==='jaca'&&$r['state']['step']==='barber','botão agendar esse corte guarda escolha sem pedir nome');
// quiz recomenda
$r=$f->handle(['name'=>'E','step'=>'menu'],'não sei qual corte','');ok(($r['state']['step']??'')==='quiz1','quiz começa');
$r=$f->handle($r['state'],'','quiz_len:curto');$r=$f->handle($r['state'],'','quiz_maint:baixa');
$r=$f->handle($r['state'],'','quiz_style:classico');
ok(str_contains($r['messages'][0],'recomendação')&&count($r['options'])>=2,'quiz recomenda corte');
ok(str_starts_with($r['options'][0]['value'],'cut:'),'recomendação agenda direto');
// menu tem catálogo e quiz
$vals=array_column($f->opts('menu'),'value');
ok(in_array('cortes',$vals)&&in_array('quiz',$vals),'menu com catálogo e quiz');
// motor de animação do Dom
$eng=file_get_contents(dirname(__DIR__).'/public/assets/js/dom-animation.js');
$chat=file_get_contents(dirname(__DIR__).'/public/assets/js/chat.js');
$css=file_get_contents(dirname(__DIR__).'/public/assets/css/site.css');
$lay=file_get_contents(dirname(__DIR__).'/views/layout.php');
ok(str_contains($eng,'window.DomAnim')&&str_contains($eng,'prefers-reduced-motion'),'motor único com reduced-motion');
ok(str_contains($chat,'DomAnim.react')&&!str_contains($chat,'pose-anim'),'chat só pede reação ao motor');
ok(!str_contains($css,'dom-alive')&&!str_contains($css,'pose-anim')&&!str_contains($css,'react-'),'css sem animações conflitantes');
ok(str_contains($lay,'dom-animation.js')&&str_contains($lay,'chat.js'),'layout inclui motor+chat inline');
ok(str_contains($eng,'dom-big-img')&&str_contains($eng,'chat-dom')&&str_contains($eng,'dom-fab-img'),'três apresentações sincronizadas');
// motor v2: auditoria 17/12 15:09
ok(str_contains($eng,'token!==state.token')&&str_contains($eng,'t.fade.cancel'),'crossfade cancelável com token');
ok(str_contains($eng,'dom-body')&&str_contains($eng,'t.body.animate(smooth('),'movimento no palco, camadas juntas, easing por segmento');
ok(str_contains($eng,"cubic-bezier(.37,0,.63,1)")&&!str_contains($eng,'1.25'),'fluidez senoidal sem overshoot/tranco');
ok(str_contains($eng,'hero-dom-over')&&str_contains($eng,'duration:700'),'hero troca de pose em crossfade longo');
ok(str_contains($css,'object-fit:contain')&&str_contains($css,'.dom-body'),'pequenos sem recorte + corpo no css');
ok(str_contains($eng,'acordar')&&str_contains($eng,"state.mode='sleep'"),'ciclo dormir/acordar completo');
ok(str_contains($eng,"state.mode==='idle'"),'idle só em repouso');
// vida corporal: hierarquia real + gestos coordenados (17/12 15:43)
ok(str_contains($eng,'PARENT=')&&str_contains($eng,"'cabeca':'pescoco'")&&str_contains($eng,"'mao-dir':'antebraco-dir'"),'hierarquia tronco>pescoco>cabeca e braco>antebraco>mao');
ok(str_contains($eng,"'canela-esq':'coxa-esq'")&&str_contains($eng,"'pe-dir':'canela-dir'"),'hierarquia coxa>canela>pe');
ok(str_contains($eng,'rigSnapshot')&&str_contains($eng,'rigFrom[name]'),'transição suave a partir da pose atual');
ok(str_contains($eng,'Math.random()*0.12')&&str_contains($eng,'rigIdleMove'),'variação aleatória + idle vivo');
ok(str_contains($css,'hierarquia'),'css documenta wrappers aninhados');

// Dominus Completo: 12 módulos (17/12/2026)
$q=Extras::queue($p);ok(count($q)>=4&&$q[0]['position']===1&&$q[1]['eta_min']===45,'fila ao vivo posição e ETA pela duração do serviço');
ok(str_contains($q[1]['alert'],'Falta apenas um cliente'),'fila avisa falta 1');
$r=$f->handle(['step'=>'phone'],'81999990001','');
ok(!str_contains(implode(' ',$r['messages']),'corte de sempre')
 &&!str_contains(implode(' ',$r['messages']),'6 dígitos')
 &&($r['state']['step']??'')==='menu','telefone sozinho não revela histórico nem pede código');
ok(Extras::level(90)['name']==='Bronze'&&Extras::level(260)['name']==='Ouro'&&Extras::level(620)['name']==='Dominus','níveis Bronze/Ouro/Dominus');
ok(Extras::dynamicPrice(50,'18:00',false)['price']==55.0,'horário nobre +10%');
ok(Extras::dynamicPrice(50,'10:00',true)['price']==42.5,'Clube fora de pico -15%');
$prod=Extras::recommendProduct($p,'degrade');ok($prod&&$prod['id']==2,'Dom vendedor recomenda pomada pro degradê');
$fc=Extras::forecast($p);ok(!empty($fc['peak'])&&str_contains($fc['suggestion'],'Condição especial'),'previsão de movimento com sugestão');
$rep=Extras::report($p);ok($rep['ticket']>0&&$rep['topBarber']&&count($rep['byDay'])>0,'relatório dono ticket/top/gráfico');
ok((int)$p->query("SELECT COUNT(*) FROM ratings WHERE photo IS NOT NULL")->fetchColumn()>=6,'galeria avaliações com foto semeada');
$idx=file_get_contents(dirname(__DIR__).'/public/index.php');
foreach(['/api/fila','/api/painel/mover','/api/painel/folga','/api/avaliar','/tv','/simulador','/avaliacoes','draggable','requestFullscreen','toDataURL'] as $needle)
 ok(str_contains($idx,$needle),"rota/recurso $needle");
ok(in_array('13:00',array_diff(['09:00','13:00'],$f->freeTimes(2,date('Y-m-d',strtotime('+1 day'))))),'folga bloqueia horário no fluxo');
// ===== F1+F2 (diagnóstico 18/12/2026) =====
ok($p->query("SELECT name FROM barbers WHERE id=1")->fetchColumn()==='Rafael “Navalha”','F1 Rafael sem barras');
$lay2=file_get_contents(dirname(__DIR__).'/views/layout.php');
$nav=substr($lay2,strpos($lay2,'<nav'),strpos($lay2,'</nav>')-strpos($lay2,'<nav'));
ok(str_contains($nav,'href="/teia">Teia de fluxo')&&str_contains($nav,'href="/painel">Painel')&&!str_contains($nav,'/tv'),'menu principal com Teia de fluxo e Painel visíveis pro professor (19/12)');
ok(str_contains($lay2,'demo-links')&&str_contains($lay2,'/painel'),'F1 acesso demo no rodapé (professor)');
ok(str_contains($lay2,'menu-toggle')&&str_contains($css,'.top nav.open'),'F1 menu hambúrguer mobile');
ok(!str_contains($idx,'Chamar próximo (dono)')&&str_contains($idx,'Chamar próximo da fila'),'F1 chamar próximo só no painel');
ok(!str_contains($idx,'4,9★')&&str_contains($idx,'depoimento demonstrativo'),'F1 nota/depoimentos honestos');
$q2=Extras::queue($p);ok($q2&&!array_key_exists('phone',$q2[0]),'F2 fila pública sem telefone');
ok(str_contains($idx,'X-CSRF-Token')||str_contains($lay2,'X-CSRF-Token'),'F2 CSRF automático sem senha');
ok(str_contains($idx,'Content-Security-Policy')&&str_contains($idx,'nosniff'),'F2 headers de segurança');
$ht=file_get_contents(dirname(__DIR__).'/.htaccess');
ok(str_contains($ht,'sqlite')&&str_contains($ht,'database|storage'),'F2 .htaccess bloqueia dev/dados');
ok(str_contains($idx,'getimagesizefromstring'),'F2 upload valida imagem de verdade');
// preço adulterado no state é ignorado (servidor manda)
$nextSat=date('Y-m-d',strtotime('next saturday'));
$stT=['name'=>'Tamper','phone'=>'81944443333','step'=>'confirm','service_id'=>1,'service_name'=>'Corte Taper Fade',
 'cut_id'=>12,'cut_name'=>'Taper Fade','cut_slug'=>'taper-fade','price'=>0.01,
 'barber_id'=>3,'barber_name'=>'Lucas','date'=>$nextSat,'time'=>'14:00','when'=>'x'];
$rT=$f->handle($stT,'','confirm_yes');
$rowT=$p->query("SELECT price,code FROM appointments WHERE client_name='Tamper' ORDER BY id DESC LIMIT 1")->fetch();
ok($rowT&&(float)$rowT['price']===50.0,'F2 preço vem do banco, não do navegador');
ok($rowT&&preg_match('/^DOM-[A-Z0-9]{10}$/',$rowT['code']),'código de agendamento com 10 caracteres');
// domingo não agenda
$sunday=date('Y-m-d',strtotime('next sunday'));
$rS=$f->handle(['name'=>'Dom','step'=>'confirm','service_id'=>1,'service_name'=>'Corte','barber_id'=>3,
 'date'=>$sunday,'time'=>'10:00'],'','confirm_yes');
ok(str_contains(implode(' ',$rS['messages']),'domingos'),'F2 domingo bloqueado no servidor');
ok((int)$p->query("SELECT COUNT(*) FROM appointments WHERE client_name='Dom'")->fetchColumn()===0,'F2 domingo não persistiu');

// ===== Auditoria 18/12: sobreposição, Clube, indicação, fila de espera =====
$dayX=date('Y-m-d',strtotime('+5 days')); if(date('w',strtotime($dayX))==='0')$dayX=date('Y-m-d',strtotime('+6 days'));
// combo 70min às 10h bloqueia 11h (sobreposição) mas libera 13h
$r=$f->handle(['name'=>'Combo','phone'=>'81911112222','step'=>'confirm','service_id'=>3,'service_name'=>'Combo Corte + Barba',
 'barber_id'=>1,'barber_name'=>'Rafael','date'=>$dayX,'time'=>'10:00'],'','confirm_yes');
ok(str_contains(implode(' ',$r['messages']),'70 min'),'combo confirma com duração 70min');
$free=$f->freeTimes(1,$dayX,40);
ok(!in_array('11:00',$free)&&in_array('13:00',$free),'sobreposição: 11h bloqueado pelo combo das 10h, 13h livre');
ok(Extras::overlaps($p,1,$dayX,'11:00',40),'overlaps detecta intervalo, não só hora exata');
$r=$f->handle(['name'=>'Outro','phone'=>'81911113333','step'=>'confirm','service_id'=>1,'service_name'=>'Corte',
 'barber_id'=>1,'barber_name'=>'Rafael','date'=>$dayX,'time'=>'11:00'],'','confirm_yes');
ok(str_contains(implode(' ',$r['messages']),'coincide com outro atendimento'),'validação final barra sobreposição');
ok((int)$p->query("SELECT COUNT(*) FROM appointments WHERE client_name='Outro' AND date='$dayX'")->fetchColumn()===0,'sobreposto não persistiu');
// preferência de período respeitada
foreach(['09:00','10:00','11:00'] as $i=>$t)
 $p->prepare("INSERT INTO appointments(code,client_name,service_id,barber_id,date,time,price,created_at,duration) VALUES(?,?,?,?,?,?,?,?,?)")
  ->execute(['DOM-8'.$i,'X',3,3,$dayX,$t,70,date('c'),70]);
$r=$f->handle(['name'=>'Pref','step'=>'barber','service_id'=>1,'service_name'=>'Corte','date'=>$dayX,'pref'=>'manha'],'','barber:3');
ok(str_contains(implode(' ',$r['messages']),'fila de espera ou selecionar outro dia'),'preferência manhã não oferece tarde');
// telefone inválido
$r=$f->handle(['name'=>'Tel','step'=>'phone'],'123','');
ok($r['state']['step']==='phone'&&str_contains($r['messages'][0],'não parece válido'),'telefone inválido pede de novo');
// Clube: sem farmar, crédito abate
$p->prepare("INSERT OR IGNORE INTO clients(name,phone,credits,club,referral_code,tags) VALUES('Cluber','81922223333',0,0,'DOM-CLUBER','')")->execute();
$vr=verifyState($f,'Cluber','81922223333'); $stC=array_merge($vr['state'],['step'=>'menu']);
$r=$f->handle($stC,'','club_join');$r=$f->handle($r['state'],'','club_join');
ok((int)$p->query("SELECT credits FROM clients WHERE phone='81922223333'")->fetchColumn()===4,'assinar 2x não farma créditos');
$r=$f->handle(array_merge($stC,['step'=>'menu']),'','club_use');
ok(!empty($r['state']['use_credit']),'usar crédito reserva pro agendamento');
$dayC=date('Y-m-d',strtotime('+7 days')); if(date('w',strtotime($dayC))==='0')$dayC=date('Y-m-d',strtotime('+8 days'));
$stBook=array_merge($r['state'],['step'=>'confirm','service_id'=>3,'service_name'=>'Combo Corte + Barba',
 'barber_id'=>2,'barber_name'=>'Thiago','date'=>$dayC,'time'=>'14:00']);
$r=$f->handle($stBook,'','confirm_yes');
$rowC=$p->query("SELECT price,credit_used,benefits FROM appointments WHERE client_name='Cluber' ORDER BY id DESC LIMIT 1")->fetch();
ok($rowC&&(float)$rowC['price']===14.5&&(int)$rowC['credit_used']===1,'crédito abate R$45 após Clube fora de pico (70→59,50→14,50)');
ok((int)$p->query("SELECT credits FROM clients WHERE phone='81922223333'")->fetchColumn()===3,'crédito sai da conta ao confirmar');
// aniversário 20% uma vez/ano + retorno 15%
$p->prepare("INSERT OR IGNORE INTO clients(name,phone,credits,club,birthday,last_visit,referral_code,tags) VALUES('Aniv','81933334444',0,0,?,?,'DOM-ANIV','')")
 ->execute([date('m-d',strtotime($dayC)),date('Y-m-d',strtotime('-5 days'))]);
$vr=verifyState($f,'Aniv','81933334444');
$r=$f->handle(array_merge($vr['state'],['name'=>'Aniv','step'=>'confirm','service_id'=>1,'service_name'=>'Corte',
 'barber_id'=>3,'barber_name'=>'Lucas','date'=>$dayC,'time'=>'15:00']),'','confirm_yes');
$rowA=$p->query("SELECT price,benefits FROM appointments WHERE client_name='Aniv' ORDER BY id DESC LIMIT 1")->fetch();
ok($rowA&&(float)$rowA['price']===36.0&&str_contains($rowA['benefits'],'aniversário'),'aniversário aplica 20% no preço (45→36)');
$p->prepare("INSERT OR IGNORE INTO clients(name,phone,credits,club,birthday,last_visit,referral_code,tags) VALUES('Sumido','81944445555',0,0,'01-01',?,'DOM-SUMIDO','')")
 ->execute([date('Y-m-d',strtotime('-45 days'))]);
$vr=verifyState($f,'Sumido','81944445555');
$r=$f->handle(array_merge($vr['state'],['name'=>'Sumido','step'=>'confirm','service_id'=>1,'service_name'=>'Corte',
 'barber_id'=>3,'barber_name'=>'Lucas','date'=>$dayC,'time'=>'16:00']),'','confirm_yes');
$rowS=$p->query("SELECT price,benefits FROM appointments WHERE client_name='Sumido' ORDER BY id DESC LIMIT 1")->fetch();
ok($rowS&&(float)$rowS['price']===38.25&&str_contains($rowS['benefits'],'retorno'),'retorno +30d aplica 15% (45→38,25)');
// indicação completa: amigo valida, ganha 15%, indicador ganha crédito, anti-reuso
$beforeRef=(int)$p->query("SELECT credits FROM clients WHERE phone='81922223333'")->fetchColumn();
$r=$f->handle(['name'=>'Amigo','phone'=>'81955556666','step'=>'menu'],'','indicacao_usar');
ok($r['state']['step']==='referral_code','menu pede código de indicação');
$r=$f->handle($r['state'],'DOM-CLUBER','');
ok(($r['state']['referral_code']??'')==='DOM-CLUBER','código de indicação validado');
$dayR=date('Y-m-d',strtotime('+9 days')); if(date('w',strtotime($dayR))==='0')$dayR=date('Y-m-d',strtotime('+10 days'));
$r=$f->handle(array_merge($r['state'],['step'=>'confirm','service_id'=>1,'service_name'=>'Corte',
 'barber_id'=>1,'barber_name'=>'Rafael','date'=>$dayR,'time'=>'09:00']),'','confirm_yes');
$rowR=$p->query("SELECT price,referral_code FROM appointments WHERE client_name='Amigo' ORDER BY id DESC LIMIT 1")->fetch();
ok($rowR&&(float)$rowR['price']===38.25&&$rowR['referral_code']==='DOM-CLUBER','amigo ganha 15% da indicação');
ok((int)$p->query("SELECT credits FROM clients WHERE phone='81922223333'")->fetchColumn()===$beforeRef+1,'indicador ganha 1 crédito');
ok($p->query("SELECT status FROM referrals WHERE code='DOM-CLUBER' ORDER BY id DESC LIMIT 1")->fetchColumn()==='usado','indicação marcada usada');
$r=$f->handle(['name'=>'OutroAmigo','phone'=>'81966667777','step'=>'referral_code'],'DOM-CLUBER','');
ok(str_contains(implode(' ',$r['messages']),'já foi usado'),'código usado não reutiliza');
$r=$f->handle(['name'=>'Cluber','phone'=>'81922223333','step'=>'referral_code'],'DOM-CLUBER','');
ok(str_contains(implode(' ',$r['messages']),'próprio código'),'não usa o próprio código');
// fila de espera: cancelar avisa o primeiro da fila
$p->prepare("INSERT INTO waitlist(name,phone,service_id,barber_id,date,created_at,status) VALUES('Esperando','81977778888',1,1,?,?,'aguardando')")
 ->execute([$dayX,date('c')]);
$comboCode=$p->query("SELECT code FROM appointments WHERE client_name='Combo' ORDER BY id DESC LIMIT 1")->fetchColumn();
$p->prepare("INSERT OR IGNORE INTO clients(name,phone,tags) VALUES('Combo','81911112222','')")->execute();
$vr=verifyState($f,'Combo','81911112222');
$r=$f->handle(array_merge($vr['state'],['name'=>'Combo','step'=>'cancel_code']),$comboCode,'');
ok(str_contains(implode(' ',$r['messages']),'comunicado a Esperando'),'cancelar avisa fila de espera');
ok($p->query("SELECT status FROM waitlist WHERE phone='81977778888'")->fetchColumn()==='avisado','waitlist marcada avisado');
ok((int)$p->query("SELECT COUNT(*) FROM notifications WHERE phone='81977778888' AND type='fila_espera'")->fetchColumn()===1,'notificação demonstrativa registrada');
$r=verifyState($f,'Esperando','81977778888');
ok(!str_contains(implode(' ',$r['messages']),'Abriu vaga'),'telefone sozinho não expõe avisos do cliente');
// remarcar pelo Dom
$codeR=$p->query("SELECT code FROM appointments WHERE client_name='Amigo' ORDER BY id DESC LIMIT 1")->fetchColumn();
$p->prepare("INSERT OR IGNORE INTO clients(name,phone,tags) VALUES('Amigo','81955556666','')")->execute();
$vr=verifyState($f,'Amigo','81955556666');
$r=$f->handle(array_merge($vr['state'],['name'=>'Amigo','step'=>'menu']),'quero remarcar meu horário','');
ok($r['state']['step']==='reschedule_code','texto livre remarcar pede código');
$r=$f->handle($r['state'],$codeR,'');
ok(!empty($r['state']['reschedule_id']),'remarcar acha agendamento pelo código');
$dayNew=date('Y-m-d',strtotime('+11 days')); if(date('w',strtotime($dayNew))==='0')$dayNew=date('Y-m-d',strtotime('+12 days'));
$r=$f->handle($r['state'],'','day:'.$dayNew);
$r=$f->handle($r['state'],'','time:10:00');
$r=$f->handle($r['state'],'','confirm_yes');
ok(str_contains(implode(' ',$r['messages']),'Agendamento remarcado'),'remarcação pelo Dom conclui');
ok($p->query("SELECT date FROM appointments WHERE code='$codeR'")->fetchColumn()===$dayNew,'remarcação persistiu nova data');
// indicadores simulados marcados
ok(str_contains($idx,'dados simulados')&&str_contains($idx,'/api/avisos'),'painel marca simulado + api de avisos');


// ===== Auditoria 10 blocos: comportamento a–f =====
// (a) crédito/clube/indicação forjados no navegador não reduzem preço
$qFake=$f->priceQuote(['service_id'=>1,'use_credit'=>1,'credits'=>99,'club'=>1,
 'referral_code'=>'DOM-INEXISTENTE'],'14:00');
ok($qFake['price']===45.0&&$qFake['credit']===0,'(a) credits=99 sem telefone não reduz preço');
// (b) cancelar com telefone verificado errado é recusado
$codeWrong=$p->query("SELECT code FROM appointments WHERE client_name='Amigo' ORDER BY id DESC LIMIT 1")->fetchColumn();
$vrWrong=verifyState($f,'Cluber','81922223333');
$r=$f->handle(array_merge($vrWrong['state'],['step'=>'cancel_code']),$codeWrong,'');
ok(str_contains(implode(' ',$r['messages']),'recusado')
 &&$p->query("SELECT status FROM appointments WHERE code='$codeWrong'")->fetchColumn()==='confirmado',
 '(b) cancelar com telefone errado é recusado');
// (c) Origin com porta
ok(Extras::sameOrigin('http://localhost:8091','localhost:8091','http')
 &&!Extras::sameOrigin('http://evil.example:8091','localhost:8091','http'),
 '(c) Origin com porta passa, outro domínio não');
// (d) edição da Teia no bloco clube persiste após nova migração/requisição
$p->prepare("UPDATE flow_nodes SET message='Clube editado na Teia {creditos}' WHERE slug='clube'")->execute();
Db::migrate($p);
ok($p->query("SELECT message FROM flow_nodes WHERE slug='clube'")->fetchColumn()==='Clube editado na Teia {creditos}',
 '(d) edição da Teia (clube) persiste');
// (e) Hoje usa data de Recife
$todayRecife=Extras::todayRecife();
$p->prepare("INSERT INTO appointments(code,client_name,phone,service_id,barber_id,date,time,price,created_at) VALUES('DOM-HOJE1234','Hoje','',1,1,?,'09:00',77,?)")
 ->execute([$todayRecife,date('c')]);
$repHoje=Extras::report($p);
ok($repHoje['todayDate']===$todayRecife&&$repHoje['today']>=77,'(e) Hoje usa a data de Recife');
// (f) mover/notifyWaitlist não retorna telefone
$dayF=date('Y-m-d',strtotime('+13 days')); if(date('w',strtotime($dayF))==='0')$dayF=date('Y-m-d',strtotime('+14 days'));
$p->prepare("INSERT INTO waitlist(name,phone,service_id,barber_id,date,created_at,status) VALUES('FilaF','81900001111',1,1,?,?,'aguardando')")
 ->execute([$dayF,date('c')]);
$notifiedF=Extras::notifyWaitlist($p,1,$dayF,'09:00');
ok($notifiedF&&!array_key_exists('phone',$notifiedF),'(f) /api/painel/mover não retorna telefone');
// avisos sem verificação: endpoint exige sessão verificada
ok(str_contains($idx,"SESSION['verified_phone']")&&str_contains($idx,'Verificação de telefone necessária'),
 'avisos sem verificação são recusados');

// ===== Teia grande 19/12/2026: saudação, bebidas, acessibilidade, lembrete =====
ok((int)$p->query('SELECT COUNT(*) FROM flow_nodes')->fetchColumn()>=40,'teia grande: 40+ blocos');
ok((int)$p->query('SELECT COUNT(*) FROM drinks')->fetchColumn()===8,'cardápio de bebidas com 8 itens');
$menuVals=array_column($f->opts('menu'),'value');
ok(in_array('bebidas',$menuVals)&&in_array('acessibilidade',$menuVals)&&in_array('lembrete',$menuVals),
 'menu tem bebidas, acessibilidade e lembrete');
$r=$f->handle(['name'=>'Eidison','phone'=>'81988887777','step'=>'menu'],'oi','');
ok(str_contains($r['messages'][0],'Olá, Eidison')&&str_contains($r['messages'][0],'Como posso ajudar você')
 &&str_contains($r['messages'][0],'neurodivergentes')&&str_contains($r['messages'][0],'atendimento exclusivo')
 &&!str_contains($r['messages'][0],'beleza')&&!str_contains($r['messages'][0],'campeão')
 &&in_array('acessibilidade',array_column($r['options'],'value')),
 'Dom responde em tom formal e anuncia atendimento exclusivo neurodivergente');
$r=$f->handle(['name'=>'Eidison','step'=>'menu'],'você tem horário disponível?','');
ok(str_contains(implode(' ',$r['messages']),'Temos disponibilidade')
 &&str_contains(implode(' ',$r['messages']),'catálogo'),'tem horário? oferece catálogo');
$r=$f->handle(['name'=>'Eidison','step'=>'menu'],'tem algum café ou bebida disponível na barbearia?','');
$msgB=implode(' ',$r['messages']);
ok(str_contains($msgB,'café')||str_contains($msgB,'Café'),'bebidas: cita café');
ok(str_contains($msgB,'cappuccino')&&str_contains($msgB,'cerveja')&&str_contains($msgB,'cardápio'),
 'bebidas: lista completa e oferece cardápio');
$r=$f->handle(['name'=>'Eidison','step'=>'menu'],'manda o cardápio de bebidas com preço','');
ok(str_contains(implode(' ',$r['messages']),'Cappuccino')
 &&str_contains(implode(' ',$r['messages']),'R$'),'cardápio de bebidas com preços');
$stockB=(int)$p->query('SELECT stock FROM drinks WHERE id=2')->fetchColumn();
$r=$f->handle(['name'=>'Eidison','phone'=>'81988887777','step'=>'bebidas'],'','drink:2');
ok(str_contains(implode(' ',$r['messages']),'Registrado')
 &&(int)$p->query('SELECT stock FROM drinks WHERE id=2')->fetchColumn()===$stockB-1,
 'bebida anotada baixa estoque');
$r=$f->handle(['name'=>'Eidison','step'=>'menu'],'meu filho é autista, vocês atendem criança neurodivergente?','');
$msgA=implode(' ',$r['messages']);
ok(str_contains($msgA,'treinada')&&str_contains($msgA,'neurodivergentes')
 &&str_contains($msgA,'atendimento exclusivo')&&!str_contains($msgA,'bem-vindo'),
 'acessibilidade: treinamento neurodivergente sem repetir boas-vindas');
$r=$f->handle($r['state'],'','crianca_neuro');
ok(str_contains(implode(' ',$r['messages']),'tranquilidade')
 &&str_contains(implode(' ',$r['messages']),'ritmo')||str_contains(implode(' ',$r['messages']),'confortável'),
 'criança neuro: atendimento no ritmo dela');
ok(str_contains($idx,'access-badge access-badge-hero')&&str_contains($idx,'neurodivergentes')
 &&strpos($idx,'access-badge-hero')>strpos($idx,'<div class="hero-in">')
 &&str_contains($lay2,'foot-access'),'laço 🧩 de acessibilidade em pílula discreta no hero e no rodapé');
$signPath=__DIR__.'/../public/assets/img/laco-neurodivergente.webp';
$sign=@file_get_contents($signPath); $signInfo=@getimagesize($signPath);
ok($sign!==false&&str_starts_with($sign,'RIFF')&&str_contains(substr($sign,0,16),'WEBP')
 &&$signInfo!==false&&$signInfo[0]===640&&$signInfo[1]===992
 &&substr_count($idx,'laco-neurodivergente.webp')>=2
 &&str_contains($lay2,'laco-neurodivergente.webp')
 &&str_contains($idx,'access-sign-big')
 &&!str_contains($idx,'sinal-neurodivergente.svg')&&!str_contains($lay2,'sinal-neurodivergente.svg'),
 'laço quebra-cabeça neurodivergente WebP no hero, seção e rodapé, sem o sinal infinito');
$css=file_get_contents(__DIR__.'/../public/assets/css/site.css');
ok(str_contains($css,'.access-badge-hero{position:static;width:fit-content')
 &&str_contains($css,'.access-badge-hero .access-sign-sm{width:30px}')&&str_contains($css,'min(270px,70vw)')
 &&str_contains($css,'.access-sign-foot{width:52px}')
 &&str_contains($css,'min(235px,66vw)'),'laço discreto no hero simplificado, grande na seção e presente no rodapé');
// hero simplificado 19/12: foto da equipe, sem selo circular nem WhatsApp duplicado
$heroSeg=substr($idx,strpos($idx,'<section class="hero">'),strpos($idx,'<div class="marquee"')-strpos($idx,'<section class="hero">'));
ok(str_contains($css,".hero-photo{background:url('/assets/img/equipe-dominus.webp') center 24%/cover")
 &&str_contains($css,"background-image:url('/assets/img/equipe-dominus-960.webp');background-size:185% auto")
 &&str_contains($lay2,'href="/assets/img/equipe-dominus.webp" imagesrcset="/assets/img/equipe-dominus-960.webp 1280w')
 &&is_file(__DIR__.'/../public/assets/img/equipe-dominus.webp')
 &&is_file(__DIR__.'/../public/assets/img/equipe-dominus-960.webp')
 &&!str_contains($heroSeg,'class="seal"')&&!str_contains($heroSeg,'wa.me')
 &&str_contains($heroSeg,'Estou à disposição')&&str_contains($heroSeg,'conduzido com excelência</strong>.')
 &&str_contains($heroSeg,'Agendar com o Dom')&&str_contains($heroSeg,'Loja Dominus')
 &&str_contains($css,'.hero-dom{top:1rem;right:1.2rem;bottom:auto;width:104px}')
 &&str_contains($css,'.hero-stats{grid-template-columns:repeat(4,1fr)}'),
 'hero limpo: equipe ao fundo, Dom no canto sem cobrir o S, só Agendar/Loja');
ok(str_contains($css,'animation:pole-girar 1.6s linear infinite')&&str_contains($css,'@keyframes pole-girar{to{background-position:0 34px}}')&&str_contains($css,'@media(prefers-reduced-motion:reduce){*{animation:none!important')&&str_contains($lay2,'site.css?v=pole-girando'),'poste de barbearia do topo gira continuamente e para no reduced-motion');
$dbSrc=file_get_contents(__DIR__.'/../src/Models/Db.php');
ok(str_contains($dbSrc,'atendimento exclusivo a crianças neurodivergentes')
 &&str_contains($dbSrc,"'seed_version','6'"),
 'boas-vindas do Dom anunciam atendimento exclusivo neurodivergente (seed+migração v6)');
ok(str_contains($idx,'data-choice')&&str_contains($chat,'dataset.choice'),
 'botões do site abrem o Dom já no assunto');
// lembrete: pede, confirma, persiste, dispara quando vence
$dayL=date('Y-m-d',strtotime('+1 day')); if(date('w',strtotime($dayL))==='0')$dayL=date('Y-m-d',strtotime('+2 days'));
$p->prepare("INSERT INTO appointments(code,client_name,phone,service_id,barber_id,date,time,price,created_at) VALUES('DOM-LEMBRETE1','Lembrado','81933332222',1,1,?,'10:00',45,?)")
 ->execute([$dayL,date('c')]);
$p->prepare("INSERT OR IGNORE INTO clients(name,phone,tags) VALUES('Lembrado','81933332222','')")->execute();
$vrL=verifyState($f,'Lembrado','81933332222');
$r=$f->handle(array_merge($vrL['state'],['step'=>'menu']),
 'tem como avisar quando estiver faltando pouco pra minha vaga?','');
ok(str_contains(implode(' ',$r['messages']),'Certamente')
 &&in_array('lembrete:30',array_column($r['options'],'value')),'lembrete: Dom confirma e pergunta antecedência');
$r=$f->handle($r['state'],'','lembrete:30');
ok(str_contains(implode(' ',$r['messages']),'lembrete foi registrado'),'lembrete confirmado pelo Dom');
ok((int)$p->query("SELECT COUNT(*) FROM reminders WHERE phone='81933332222' AND minutes_before=30 AND status='pendente'")->fetchColumn()===1,
 'lembrete persiste ligado à vaga');
$whenL=strtotime($dayL.' 10:00');
ok(Extras::dispatchReminders($p,$whenL-20*60)===1,'lembrete dispara quando falta pouco');
ok((int)$p->query("SELECT COUNT(*) FROM notifications WHERE phone='81933332222' AND type='lembrete'")->fetchColumn()===1,
 'aviso do lembrete registrado');
ok(Extras::dispatchReminders($p,$whenL-10*60)===0,'lembrete não dispara duas vezes');
// preferência sem agendamento vale no próximo booking
$p->prepare("INSERT OR IGNORE INTO clients(name,phone,tags) VALUES('PrefL','81922221111','')")->execute();
$vrP=verifyState($f,'PrefL','81922221111');
$r=$f->handle(array_merge($vrP['state'],['step'=>'menu']),'','lembrete:60');
ok(!empty($r['state']['reminder_minutes']),'preferência de lembrete guardada');
$dayP=date('Y-m-d',strtotime('+4 days')); if(date('w',strtotime($dayP))==='0')$dayP=date('Y-m-d',strtotime('+5 days'));
$r=$f->handle(array_merge($r['state'],['step'=>'confirm','service_id'=>1,'service_name'=>'Corte',
 'barber_id'=>2,'barber_name'=>'Thiago','date'=>$dayP,'time'=>'14:00']),'','confirm_yes');
ok((int)$p->query("SELECT COUNT(*) FROM reminders WHERE phone='81922221111' AND appointment_id IS NOT NULL")->fetchColumn()===1,
 'lembrete liga sozinho no agendamento novo');
ok(in_array('lembrete',array_column($r['options'],'value')),'pós-agendamento oferece lembrete');
// papo do dia a dia da teia
foreach([['aceita pix?','Pix'],['tem estacionamento?','estacionamento'],['tem wifi?','Wi-Fi'],
 ['posso levar acompanhante?','Acompanhantes são bem-vindos'],['vou atrasar um pouco','10 minutos'],
 ['é minha primeira vez','primeira vez'],['tenho alergia a produto','hipoalergênicos']] as [$q,$needle]){
 $r=$f->handle(['name'=>'E','step'=>'menu'],$q,'');
 ok(str_contains(implode(' ',$r['messages']),$needle),"teia responde: $q"); }
// edição da teia nos blocos novos obedece + migração não sobrescreve
$p->prepare("UPDATE flow_nodes SET message='Bebida editada na teia, {nome}!' WHERE slug='bebidas'")->execute();
Db::migrate($p);
$r=$f->handle(['name'=>'Zé','step'=>'menu'],'tem bebida?','');
ok(str_contains(implode(' ',$r['messages']),'Bebida editada na teia'),'bloco novo obedece edição da teia');
ok($p->query("SELECT value FROM meta WHERE key='seed_version'")->fetchColumn()==='9','migração v9 registrada (base de conhecimento + enquadrar teia)');
ok(str_contains($idx,'/api/lembretes/disparar')&&str_contains($idx,'Lembretes da vaga'),
 'painel mostra e dispara lembretes');

// Evolução profissional: Dom sem acento, bloco personalizado, admin/checkout/teia APIs, segurança
$r=$f->handle(['name'=>'E','step'=>'menu'],'voces tem horario disponivel?','');
ok(str_contains(implode(' ',$r['messages']),'catálogo')||count($r['options'])>0,'Dom entende horário sem acentos');
$r=$f->handle(['name'=>'E','step'=>'menu'],'quero marcar um corte amanha','');
ok(($r['state']['step']??'')==='barber','Dom entende marcar como agendar');
$p->prepare("INSERT INTO flow_nodes(slug,type,title,message,options,x,y,keywords,custom) VALUES('aniversario','conversa','Aniversário','Festa na Dominus, {nome}! 🎂',?,10,10,'aniversario,festa',1)")
 ->execute([json_encode([['Agendar','agendar'],['Menu','menu']])]);
$r=$f->handle(['name'=>'Ana','step'=>'menu'],'vai ter festa de aniversário aí?','');
ok(str_contains(implode(' ',$r['messages']),'Festa na Dominus'),'bloco personalizado da Teia responde por palavra-gatilho');
$r=$f->handle(['name'=>'Ana','step'=>'menu'],'','node:aniversario');
ok(str_contains(implode(' ',$r['messages']),'Festa na Dominus'),'conexão node:slug executa bloco personalizado');
ok(Extras::parseMoneyCents('1.500,50')===150050&&Extras::parseMoneyCents('45,9')===4590
 &&Extras::parseMoneyCents('-1')===null&&Extras::parseMoneyCents('abc')===null,'preço brasileiro vira centavos e rejeita inválido');
ok(Extras::rateLimit($p,'teste|local',2,60,1000)&&Extras::rateLimit($p,'teste|local',2,60,1001)
 &&!Extras::rateLimit($p,'teste|local',2,60,1002)&&Extras::rateLimit($p,'teste|local',2,60,1061),'rate limit bloqueia e renova janela');
$jpg="\xFF\xD8\xFF\xE1".pack('n',12)."Exif\0\0abcd"."\xFF\xDA\x00\x08scan\xFF\xD9";
ok(!str_contains(Extras::stripImageMetadata($jpg,'image/jpeg'),'Exif'),'upload remove EXIF do JPEG');
$idx=file_get_contents(__DIR__.'/../public/index.php');$chat=file_get_contents(__DIR__.'/../public/assets/js/chat.js');
ok(str_contains($idx,'/api/teia/create')&&str_contains($idx,'/api/teia/delete')&&str_contains($idx,'ed-options')
 &&str_contains($idx,'allEdges'),'Teia cria, exclui e edita conexões');
ok(str_contains($idx,'/api/painel/produto')&&str_contains($idx,'/api/painel/servico')
 &&str_contains($idx,'/api/painel/pedido')&&str_contains($idx,'/api/painel/alerta'),'painel gerencia produto, serviço, pedido e alerta');
ok(str_contains($idx,'checkout_key')&&str_contains($idx,'changeQty')&&str_contains($idx,'buyer-phone'),'carrinho altera quantidade e checkout é idempotente');
ok(str_contains($idx,'rateLimit')&&str_contains($idx,'cookie_secure')&&str_contains($idx,'stripImageMetadata'),'segurança: rate limit, cookie seguro e foto sem metadados');
ok(str_contains($chat,'sending')&&str_contains($chat,'Escape')&&str_contains($chat,'aria-expanded'),'chat sem envio duplicado e acessível por teclado');

// WhatsApp click-to-chat: resumo só após agendamento real, dados do banco
$cfgWa=require __DIR__.'/../config.php';
$cutWa=$p->query("SELECT * FROM cuts WHERE slug='taper-fade'")->fetch();
$barberWa=$p->query("SELECT * FROM barbers WHERE id=3")->fetch();
$dayWa=null;$timeWa=null;
for($i=1;$i<=20&&!$dayWa;$i++){ $d=date('Y-m-d',strtotime("+$i days"));
 if(date('w',strtotime($d))==='0')continue;
 foreach(['09:00','10:00','11:00','13:00','14:00','15:00','16:00','17:00','18:00','19:00'] as $t)
  if(!Extras::overlaps($p,3,$d,$t,(int)$cutWa['duration'])){$dayWa=$d;$timeWa=$t;break;} }
$stWa=['name'=>'Ana & Bia','phone'=>'81955554444','step'=>'confirm','service_id'=>1,
 'service_name'=>'Corte '.$cutWa['name'],'cut_id'=>(int)$cutWa['id'],'cut_name'=>$cutWa['name'],
 'cut_slug'=>$cutWa['slug'],'barber_id'=>3,'barber_name'=>$barberWa['name'],'date'=>$dayWa,'time'=>$timeWa];
$r=$f->handle(array_merge($stWa,['step'=>'time']),'','time:'.$timeWa);
ok(empty($r['actions']),'WhatsApp: resumo não aparece antes de confirmar');
$countWa=(int)$p->query('SELECT COUNT(*) FROM appointments')->fetchColumn();
$r=$f->handle($stWa,'','confirm_yes');
$wa=$r['actions'][0]??null;
ok($wa&&($wa['label']??'')==='ENVIAR RESUMO PELO WHATSAPP','WhatsApp: botão após agendamento válido');
$rowWa=$p->prepare('SELECT * FROM appointments WHERE code=?');$rowWa->execute([$wa['code']??'']);$rowWa=$rowWa->fetch();
ok($rowWa&&$rowWa['client_name']==='Ana & Bia'&&$rowWa['date']===$dayWa&&$rowWa['time']===$timeWa
 &&(int)$rowWa['cut_id']===(int)$cutWa['id']&&(int)$rowWa['barber_id']===3,'WhatsApp: código corresponde ao agendamento gravado');
parse_str((string)parse_url($wa['url']??'',PHP_URL_QUERY),$qsWa); $txtWa=$qsWa['text']??'';
ok(str_contains($txtWa,'Nome: Ana & Bia')&&str_contains($txtWa,'Serviço: Corte')
 &&str_contains($txtWa,'Corte: '.$cutWa['name'])&&str_contains($txtWa,'Barbeiro: '.$barberWa['name'])
 &&str_contains($txtWa,date('d/m/Y',strtotime($dayWa)))&&str_contains($txtWa,'Horário: '.$timeWa)
 &&str_contains($txtWa,'Valor: R$ '.number_format((float)$rowWa['price'],2,',','.'))
 &&str_contains($txtWa,'Código do agendamento: '.$rowWa['code']),'WhatsApp: resumo com serviço, corte, barbeiro, data, hora e valor do banco');
ok(str_starts_with($wa['url']??'','https://wa.me/'.$cfgWa['whatsapp'].'?text=')
 &&str_contains($wa['url'],'%0A')&&str_contains($wa['url'],'%26')&&!str_contains($wa['url'],' '),
 'WhatsApp: número do config.php e mensagem codificada');
ok(str_contains(implode(' ',$r['messages']),'mensagem preparada para envio'),'WhatsApp: avisa que cliente ainda pressiona enviar');
$rDup=$f->handle($stWa,'','confirm_yes');
ok(empty($rDup['actions'])&&(int)$p->query('SELECT COUNT(*) FROM appointments')->fetchColumn()===$countWa+1,
 'WhatsApp: repetir confirmação não duplica reserva nem gera resumo');
$sundayWa=date('Y-m-d',strtotime('next sunday'));
$rBad=$f->handle(array_merge($stWa,['date'=>$sundayWa,'time'=>'10:00']),'','confirm_yes');
ok(empty($rBad['actions']),'WhatsApp: agendamento recusado não gera link');
$flowSrc=file_get_contents(__DIR__.'/../src/Services/Flow.php');
ok(!str_contains($flowSrc,$cfgWa['whatsapp'])&&str_contains($flowSrc,"require dirname(__DIR__,2).'/config.php'"),
 'WhatsApp: número centralizado, sem número espalhado no Flow');
ok(str_contains($chat,'whatsapp-summary')&&str_contains($chat,"link.target='_blank'")
 &&str_contains($chat,"link.rel='noopener noreferrer'"),'WhatsApp: chat abre nova aba com rel seguro');
// Teia: bloco excluído não executa mais
$p->prepare("INSERT INTO flow_nodes(slug,type,title,message,options,x,y,keywords,custom) VALUES('promo-relampago','conversa','Promo','Promo relâmpago ativa!',?,10,10,'promo relampago dominus',1)")
 ->execute([json_encode([['Menu','menu']])]);
$r=$f->handle(['name'=>'Ana','step'=>'menu'],'tem promo relampago dominus?','');
ok(str_contains(implode(' ',$r['messages']),'Promo relâmpago ativa'),'Teia: bloco personalizado executa por gatilho sem acento');
$p->prepare("DELETE FROM flow_nodes WHERE slug='promo-relampago' AND custom=1")->execute();
$r=$f->handle(['name'=>'Ana','step'=>'menu'],'tem promo relampago dominus?','');
ok(!str_contains(implode(' ',$r['messages']),'Promo relâmpago ativa'),'Teia: bloco excluído não executa mais');



// ===== Hardening Flow 19/12: telefone verificado, gatilhos, preços, código =====
// lembrete sem verificação não vaza próximo agendamento nem código, não grava
$dayS=date('Y-m-d',strtotime('+3 days')); if(date('w',strtotime($dayS))==='0')$dayS=date('Y-m-d',strtotime('+4 days'));
$p->prepare("INSERT OR IGNORE INTO clients(name,phone,tags) VALUES('Secreto','81912121212','')")->execute();
$p->prepare("INSERT INTO appointments(code,client_name,phone,service_id,barber_id,date,time,price,created_at) VALUES('DOM-SECRETO1','Secreto','81912121212',1,1,?,'11:00',45,?)")
 ->execute([$dayS,date('c')]);
$r=$f->handle(['name'=>'Impostor','phone'=>'81912121212','step'=>'menu'],'','lembrete');
ok(!str_contains(implode(' ',$r['messages']),'DOM-SECRETO1')
 &&!str_contains(implode(' ',$r['messages']),'6 dígitos'),'lembrete sem código não vaza código da vaga');
$r=$f->handle(['name'=>'Impostor','phone'=>'81912121212','step'=>'menu'],'','lembrete:30');
ok(!str_contains(implode(' ',$r['messages']),'DOM-SECRETO1'),
 'lembrete:30 sem código não vaza código da vaga');
// fila sem verificação não grava
$wlBefore=(int)$p->query('SELECT COUNT(*) FROM waitlist')->fetchColumn();
$p->prepare("INSERT OR IGNORE INTO clients(name,phone,tags) VALUES('Filante','81915151515','')")->execute();
$r=$f->handle(['name'=>'Impostor','phone'=>'81915151515','step'=>'menu','barber_id'=>1,'date'=>$dayS],'','fila');
ok((int)$p->query('SELECT COUNT(*) FROM waitlist')->fetchColumn()===$wlBefore+1
 &&!str_contains(implode(' ',$r['messages']),'6 dígitos'),'fila entra só com telefone, sem código');
// agendamento sem verificação não altera clients (nem pontos, nem reminder forjado)
$p->prepare("INSERT OR IGNORE INTO clients(name,phone,barber_id,last_service,last_visit,club_points,last_cut_slug,tags)
 VALUES('Vitima','81913131313',3,'Barba Ritual','2020-01-01',7,'social','')")->execute();
$slotV=null;
for($i=1;$i<=20&&!$slotV;$i++){ $d=date('Y-m-d',strtotime("+$i days"));
 if(date('w',strtotime($d))==='0')continue;
 foreach(['09:00','10:00','11:00','13:00','14:00','15:00','16:00','17:00','18:00','19:00'] as $t)
  if(!Extras::overlaps($p,1,$d,$t,40)){$slotV=[$d,$t];break;} }
$stV=['name'=>'Impostor','phone'=>'81913131313','step'=>'confirm','service_id'=>1,
 'service_name'=>'Corte Dominus','barber_id'=>1,'barber_name'=>'Rafael',
 'date'=>$slotV[0],'time'=>$slotV[1],'reminder_minutes'=>30];
$r=$f->handle($stV,'','confirm_yes');
$cliV=$p->query("SELECT * FROM clients WHERE phone='81913131313'")->fetch();
ok(str_contains(implode(' ',$r['messages']),'DOM-')
 &&(int)$cliV['barber_id']===3&&$cliV['last_service']==='Barba Ritual'
 &&$cliV['last_visit']==='2020-01-01'&&(int)$cliV['club_points']===7
 &&$cliV['last_cut_slug']==='social'
 &&(int)$p->query("SELECT COUNT(*) FROM reminders WHERE phone='81913131313'")->fetchColumn()===0,
 'agendamento sem verificação não altera clients nem pontos');
// dois lembretes pro mesmo agendamento = um só pendente (DELETE com PARAM_INT)
$vrL2=verifyState($f,'Lembrado','81933332222');
$r=$f->handle(array_merge($vrL2['state'],['step'=>'menu']),'','lembrete:30');
$r=$f->handle($r['state'],'','lembrete:60');
$pend=$p->query("SELECT minutes_before FROM reminders WHERE phone='81933332222' AND status='pendente'")->fetchAll();
ok(count($pend)===1&&(int)$pend[0]['minutes_before']===60,
 'dois lembretes do mesmo agendamento resultam em um só pendente');
// gatilho curto ou dentro de outra palavra não captura; nativo vence personalizado
$p->prepare("INSERT INTO flow_nodes(slug,type,title,message,options,x,y,keywords,custom) VALUES('gatilho-a','conversa','A','CAPTUROU-A',?,10,10,'a',1)")
 ->execute([json_encode([['Menu','menu']])]);
$r=$f->handle(['name'=>'Ana','step'=>'menu'],'a','');
ok(!str_contains(implode(' ',$r['messages']),'CAPTUROU-A'),'palavra-gatilho "a" não captura mensagens');
$r=$f->handle(['name'=>'Ana','step'=>'menu'],'que festanca boa','');
ok(!str_contains(implode(' ',$r['messages']),'Festa na Dominus'),'gatilho só casa palavra inteira');
$p->prepare("INSERT INTO flow_nodes(slug,type,title,message,options,x,y,keywords,custom) VALUES('gatilho-cancelar','conversa','C','CAPTUROU-CANCELAR',?,10,10,'cancelar',1)")
 ->execute([json_encode([['Menu','menu']])]);
$r=$f->handle(['name'=>'Ana','step'=>'menu'],'quero cancelar','');
ok(!str_contains(implode(' ',$r['messages']),'CAPTUROU-CANCELAR')
 &&($r['state']['step']??'')==='cancel_code','intenção nativa roda antes do bloco personalizado');
$p->prepare("DELETE FROM flow_nodes WHERE slug IN('gatilho-a','gatilho-cancelar') AND custom=1")->execute();
// preços do texto livre vêm da tabela services
$p->prepare('UPDATE services SET price=47.50 WHERE id=1')->execute();
$r=$f->handle(['name'=>'Ana','step'=>'menu'],'quanto custa?','');
ok(str_contains(implode(' ',$r['messages']),'Corte Dominus R$ 47,50'),'preços do Dom lidos da tabela services');
$p->prepare('UPDATE services SET price=45 WHERE id=1')->execute();
// sem código de verificação: clube entra só com telefone, sem farmar
$p->prepare("INSERT OR IGNORE INTO clients(name,phone,tags) VALUES('Codante','81914141414','')")->execute();
$r=$f->handle(['name'=>'Codante','phone'=>'81914141414','step'=>'menu'],'','club_join');
ok(!str_contains(implode(' ',$r['messages']),'6 dígitos')
 &&(int)$p->query("SELECT credits FROM clients WHERE phone='81914141414'")->fetchColumn()===4,
 'clube adere só com telefone, sem código de verificação');
$r=$f->handle(['name'=>'Codante','phone'=>'81914141414','step'=>'menu'],'','club_join');
ok((int)$p->query("SELECT credits FROM clients WHERE phone='81914141414'")->fetchColumn()===4,
 'repetir adesão sem código não farma créditos');

// nome: pergunta nova, frase/pedido não vira nome (print 19/12 04:47)
$r=$f->handle([],'','');
ok(str_contains(implode(' ',$r['messages']),'Olá, tudo bem? Eu me chamo Dom, assistente virtual da Barbearia Dominus')
 &&str_contains(implode(' ',$r['messages']),'Qual é o seu nome?')
 &&str_contains(implode(' ',$r['messages']),'é só pular')
 &&($r['state']['step']??'')==='name'
 &&in_array('intro_skip_name',array_column($r['options'],'value')),
 'abertura: Dom se apresenta e pede nome opcional');
$r=$f->handle(['step'=>'name'],'Me indique o melhor corte','');
ok(empty($r['state']['name'])&&($r['state']['step']??'')==='quiz1'
 &&!str_contains(implode(' ',$r['messages']),'Prazer, Me Indique'),
 'frase "me indique o melhor corte" não vira nome, cai no quiz');
$r=$f->handle(['step'=>'name'],'quero agendar sábado','');
ok(empty($r['state']['name'])&&($r['state']['step']??'')!=='phone',
 'pedido de agendamento na etapa do nome não vira nome');
$r=$f->handle(['step'=>'name'],'blá blá blá blá blá','');
ok(empty($r['state']['name'])&&($r['state']['step']??'')==='menu'
 &&!str_contains(implode(' ',$r['messages']),'Como devo chamar você?'),
 'frase sem intenção não grava nome nem volta a pedir');
$r=$f->handle(['step'=>'name'],'meu nome é Maria Clara','');
ok(($r['state']['name']??'')==='Maria Clara'&&($r['state']['step']??'')==='intro_phone'
 &&str_contains(implode(' ',$r['messages']),'Prazer, Maria Clara')
 &&str_contains(implode(' ',$r['messages']),'memorizar você na próxima visita')
 &&str_contains(implode(' ',$r['messages']),'É opcional'),
 'nome aceito e WhatsApp opcional pedido em seguida');
$r=$f->handle(['step'=>'name'],'Eidison','');
ok(($r['state']['name']??'')==='Eidison'&&($r['state']['step']??'')==='intro_phone','nome simples continua aceito');
// nome opcional: intenção na etapa do nome responde a intenção
$r=$f->handle([],'','');$r=$f->handle($r['state'],'tem horário disponível?','');
ok(empty($r['state']['name'])&&($r['state']['step']??'')==='menu'
 &&!str_contains(implode(' ',$r['messages']),'Qual é o seu nome?')
 &&count($r['options'])>0,'perguntar horário sem dar nome responde horário, sem voltar ao nome');
$r=$f->handle(['step'=>'name'],'quero agendar sábado de manhã','');
ok(empty($r['state']['name'])&&($r['state']['step']??'')==='barber'
 &&!str_contains(implode(' ',$r['messages']),'Qual é o seu nome?'),
 'agendar sem nome segue direto ao barbeiro');
// abertura v8: oi puro apresenta; pular nome e WhatsApp não trava
$r=$f->handle([],'oi','');
ok(($r['state']['step']??'')==='name'
 &&str_contains(implode(' ',$r['messages']),'assistente virtual da Barbearia Dominus')
 &&str_contains(implode(' ',$r['messages']),'Qual é o seu nome?'),'oi puro dispara apresentação do Dom');
$r=$f->handle($r['state'],'','intro_skip_name');
ok(($r['state']['step']??'')==='intro_phone'
 &&str_contains(implode(' ',$r['messages']),'Sem problema')
 &&str_contains(implode(' ',$r['messages']),'WhatsApp'),'pular nome vai ao WhatsApp opcional');
$r=$f->handle($r['state'],'prefiro não informar','');
ok(($r['state']['step']??'')==='menu'&&empty($r['state']['name'])&&empty($r['state']['phone'])
 &&str_contains(implode(' ',$r['messages']),'Deseja ver nosso menu ou prefere perguntar alguma coisa?'),
 'pular WhatsApp conclui sem exigir nada e oferece menu/pergunta');
$r=$f->handle($r['state'],'','intro_question');
ok(($r['state']['step']??'')==='menu'
 &&str_contains(implode(' ',$r['messages']),'Pode perguntar à vontade'),'botão fazer pergunta abre texto livre');
// nome + WhatsApp: memoriza cadastro novo e conclui com anotado
$r=$f->handle(['step'=>'name'],'Eidison','');
$r=$f->handle($r['state'],'81983220001','');
ok(($r['state']['step']??'')==='menu'&&($r['state']['phone']??'')==='81983220001'
 &&str_contains(implode(' ',$r['messages']),'Anotado, Eidison')
 &&str_contains(implode(' ',$r['messages']),'menu ou prefere perguntar')
 &&$p->query("SELECT name FROM clients WHERE phone='81983220001'")->fetchColumn()==='Eidison',
 'WhatsApp informado memoriza cliente para próxima visita');
// ignorar cadastro perguntando horário na etapa do WhatsApp responde direto
$r=$f->handle(['name'=>'Eidison','step'=>'intro_phone'],'tem horário disponível?','');
ok(($r['state']['step']??'')==='menu'
 &&!str_contains(implode(' ',$r['messages']),'memorizar você')
 &&count($r['options'])>0,'perguntar horário no WhatsApp opcional responde horário');
// clicar agendar na abertura sai do cadastro direto ao serviço
$r=$f->handle([],'','');$r=$f->handle($r['state'],'','agendar');
ok(($r['state']['step']??'')==='service','botão agendar na abertura não volta ao nome');
// WhatsApp inválido não prende: pode pular em seguida
$r=$f->handle(['name'=>'Eidison','step'=>'intro_phone'],'123','');
ok(($r['state']['step']??'')==='intro_phone'
 &&in_array('intro_skip_phone',array_column($r['options'],'value')),'WhatsApp inválido oferece pular');
$r=$f->handle($r['state'],'','intro_skip_phone');
ok(($r['state']['step']??'')==='menu','pular depois de número inválido conclui abertura');
// nome e WhatsApp juntos na mesma mensagem
$r=$f->handle(['step'=>'name'],'Maria Clara 81983220002','');
ok(($r['state']['name']??'')==='Maria Clara'&&($r['state']['phone']??'')==='81983220002'
 &&($r['state']['step']??'')==='menu'
 &&str_contains(implode(' ',$r['messages']),'Anotado, Maria Clara'),'nome+WhatsApp juntos concluem abertura');
// oi com pedido não vira cadastro
$r=$f->handle([],'oi, tem horário disponível?','');
ok(($r['state']['step']??'')==='menu'
 &&!str_contains(implode(' ',$r['messages']),'Qual é o seu nome?'),'oi com pergunta responde a pergunta');
// regressão print 19/12 18:11: conversa já iniciada não repete boas-vindas
$r=$f->handle([],'oi','');$r=$f->handle($r['state'],'','intro_skip_name');
$r=$f->handle($r['state'],'','intro_skip_phone');$r=$f->handle($r['state'],'','intro_question');
$r=$f->handle($r['state'],'tem atendimento para autista?','');
$msgPrint=implode(' ',$r['messages']);
ok(!str_contains($msgPrint,'bem-vindo')&&!str_contains($msgPrint,'bem-vindos')
 &&str_contains($msgPrint,'Temos sim')&&str_contains($msgPrint,'atendimento exclusivo')
 &&str_contains($msgPrint,'treinada')&&in_array('agendar',array_column($r['options'],'value')),
 'print: pergunta no meio da conversa responde direto, sem bem-vindo');
$r=$f->handle([],'tem atendimento para autista?','');
ok(str_contains(implode(' ',$r['messages']),'Seja muito bem-vindo à Dominus'),
 'primeiro contato mantém boas-vindas uma única vez');
$r=$f->handle(['name'=>'Eidison','step'=>'menu','intro_done'=>1],'meu filho tem tdah, vocês atendem?','');
ok(!str_contains(implode(' ',$r['messages']),'bem-vindos')
 &&str_contains(implode(' ',$r['messages']),'atendimento exclusivo'),
 'TDAH no meio da conversa sem repetir boas-vindas da Teia');
$r=$f->handle(['name'=>'Eidison','step'=>'menu','intro_done'=>1],'','acessibilidade');
ok(!str_contains(implode(' ',$r['messages']),'bem-vindos')
 &&str_contains(implode(' ',$r['messages']),'atendimento exclusivo'),
 'botão Acessibilidade no meio da conversa sem repetir boas-vindas');
// agendamento completo sem nome: telefone só na confirmação
$slotSemNome=null;
for($i=1;$i<=25&&!$slotSemNome;$i++){ $d=date('Y-m-d',strtotime("+$i days"));
 if(date('w',strtotime($d))==='0')continue;
 foreach(['09:00','10:00','11:00','13:00','14:00','15:00','16:00','17:00','18:00','19:00'] as $t)
  if(!Extras::overlaps($p,3,$d,$t,40)){$slotSemNome=[$d,$t];break;} }
$r=$f->handle(['step'=>'confirm','service_id'=>1,'service_name'=>'Corte Dominus',
 'barber_id'=>3,'barber_name'=>'Lucas','date'=>$slotSemNome[0],'time'=>$slotSemNome[1]],'','confirm_yes');
ok(($r['state']['step']??'')==='phone'&&str_contains(implode(' ',$r['messages']),'nome é opcional'),
 'confirmar sem telefone pede só WhatsApp, nome opcional');
$r=$f->handle($r['state'],'81966663333','');
ok(($r['state']['step']??'')==='confirm'&&!str_contains(implode(' ',$r['messages']),'6 dígitos'),
 'telefone informado volta à confirmação sem código');
$r=$f->handle($r['state'],'','confirm_yes');
$rowSN=$p->query("SELECT client_name,phone FROM appointments WHERE phone='81966663333' ORDER BY id DESC LIMIT 1")->fetch();
ok(str_contains(implode(' ',$r['messages']),'DOM-')&&$rowSN&&$rowSN['client_name']==='Cliente',
 'agendamento sem nome conclui só com telefone');
// sessão antiga em verify_code não pede código de novo
$r=$f->handle(['name'=>'Antigo','phone'=>'81966663333','step'=>'verify_code'],'123456','');
ok(($r['state']['step']??'')==='menu'&&!str_contains(implode(' ',$r['messages']),'6 dígitos'),
 'sessão antiga aguardando código segue sem código');
// WhatsApp demonstrativo zerado (99990000 existia de verdade)
$cfgZero=require dirname(__DIR__).'/config.php';
ok(($cfgZero['whatsapp']??'')==='5581000000000','WhatsApp demonstrativo é 81 000000000 (fictício)');


// tom formal de luxo: site, Dom e migração v6 do banco já publicado
$idxFormal=file_get_contents(__DIR__.'/../public/index.php');
$layFormal=file_get_contents(__DIR__.'/../views/layout.php');
ok(str_contains($idxFormal,'Seu estilo, <strong>conduzido com excelência</strong>')
 &&str_contains($idxFormal,'Estou à disposição')&&!str_contains($idxFormal,'Teu estilo')
 &&!str_contains($idxFormal,'no papo')&&str_contains($layFormal,'Conversar com o Dom'),
 'site em tom formal de luxo, sem tu/teu/no papo');
$r=$f->handle(['name'=>'Eidison','step'=>'menu'],'tudo bem?','');
ok(!str_contains(implode(' ',$r['messages']),'campeão')
 &&!str_contains(implode(' ',$r['messages']),'Bora')
 &&str_contains(implode(' ',$r['messages']),'Estou muito bem'),
 'Dom sem campeão/bora em conversa informal do cliente');
$p->prepare("UPDATE flow_nodes SET message='E aí, {nome}, beleza? 👋 Como é que eu posso te ajudar hoje? Ah, e aqui a gente atende crianças neurodivergentes 🧩 — equipe treinada, no ritmo da criança e com horário calmo.' WHERE slug='saudacao'")->execute();
$p->prepare("INSERT OR REPLACE INTO flow_nodes(slug,type,title,message,options,x,y,custom,keywords) VALUES('formal-custom','conversa','Custom','E aí, beleza?', '[]',0,0,1,'formalcustom')")->execute();
$p->prepare("INSERT OR REPLACE INTO meta(key,value) VALUES('seed_version','5')")->execute();
Db::migrate($p);
ok(str_contains((string)$p->query("SELECT message FROM flow_nodes WHERE slug='saudacao'")->fetchColumn(),'atendimento exclusivo')
 &&$p->query("SELECT message FROM flow_nodes WHERE slug='formal-custom'")->fetchColumn()==='E aí, beleza?'
 &&$p->query("SELECT value FROM meta WHERE key='seed_version'")->fetchColumn()==='9',
 'migração v6 formaliza padrão antigo e preserva bloco personalizado');


// ===== Teia máxima: contexto, sinônimos e intenções em qualquer etapa =====
// print 19/12 04:49: mensagem longa na etapa do WhatsApp não é "número inválido"
$r=$f->handle(['name'=>'Eidison','step'=>'phone'],
 'Oi, bom dia! Tenho Luan criança autista que odeia barulho de máquinas e não suporta que fique tocando nela. Mas vi que aqui tem pessoas treinadas pra isso, como faço para conseguir um bom horário?','');
$msgL=implode(' ',$r['messages']);
ok(str_contains($msgL,'Luan')&&str_contains($msgL,'barulho')&&str_contains($msgL,'toque')
 &&str_contains($msgL,'atendimento exclusivo')&&str_contains($msgL,'início da manhã')
 &&!str_contains($msgL,'não parece válido')&&!str_contains($msgL,'campeão')&&!str_contains($msgL,'horário calmo'),
 'contexto Luan: barulho+toque entendidos na etapa do WhatsApp, tom formal');
ok(($r['state']['child_name']??'')==='Luan'&&!empty($r['state']['access_context'])
 &&str_contains($r['state']['sensory_notes']??'','barulho')
 &&in_array('agendar',array_column($r['options'],'value')),
 'contexto guardado: criança, sensibilidade e opção de agendar exclusivo');
$r2=$f->handle($r['state'],'','agendar');
ok(($r2['state']['step']??'')==='barber'&&($r2['state']['service_id']??0)===6
 &&str_contains(implode(' ',$r2['messages']),'Luan'),
 'agendar exclusivo pré-seleciona Corte Infantil e vai ao barbeiro');
// sinônimos e dias da semana
foreach([['quero dar um tapa no visual sexta de manhã','barber'],
 ['consegue me atender amanhã?','barber'],
 ['preciso arrumar o cabelo','barber'],
 ['quero fazer a barba sábado','barber']] as [$q,$stepExp]){
 $r=$f->handle(['name'=>'E','step'=>'menu'],$q,'');
 ok(($r['state']['step']??'')===$stepExp,"sinônimo de agendar entende: $q"); }
$r=$f->handle(['name'=>'E','step'=>'menu'],'quero cortar sexta de manhã','');
ok(!empty($r['state']['date'])&&date('w',strtotime($r['state']['date']))==='5'
 &&($r['state']['pref']??'')==='manha','dia da semana + período entendidos');
// assuntos novos
foreach([['ele tem medo da máquina, pode ser só na tesoura?','tesoura'],
 ['e se ela chorar no meio do corte?','pausamos'],
 ['posso conhecer a barbearia antes com meu filho?','adaptação'],
 ['posso ficar do lado dele durante o corte?','ao lado'],
 ['vocês atendem cadeirante?','mobilidade'],
 ['atendem pessoa surda, tem libras?','se comunica com calma'],
 ['quanto tempo demora o corte?','40 minutos'],
 ['a navalha é descartável? e a higiene?','descartáveis'],
 ['meu cabelo é crespo, vocês cortam?','crespo'],
 ['de quanto em quanto tempo devo voltar?','15 dias'],
 ['posso mostrar uma foto de referência?','foto de referência'],
 ['vocês têm vale presente?','vale-presente'],
 ['abre no domingo e feriado?','segunda a sábado'],
 ['posso parcelar no cartão?','parcelamento'],
 ['posso levar meu cachorro?','sala de espera'],
 ['tem algum desconto ou promoção?','Condições especiais'],
 ['quero agendar para meu filho','outra pessoa'],
 ['qual o instagram de vocês?','WhatsApp'],
 ['não gostei do atendimento, quero reclamar','desculpas'],
 ['vocês estão contratando? mando currículo?','currículos'],
 ['quero um horário mais tranquilo, sem movimento','exclusivo'],
 ['minha filha tem 4 anos, vocês cortam?','todas as idades'],
 ['quero sempre o mesmo barbeiro paciente','mesmo profissional'],
 ['tem pomada matte? quanto custa?','Pomada']] as [$q,$needle]){
 $r=$f->handle(['name'=>'E','step'=>'menu'],$q,'');
 ok(str_contains(implode(' ',$r['messages']),$needle),"teia máxima responde: $q"); }
// frase desconhecida longa na etapa do telefone: acolhe e oferece caminho
$r=$f->handle(['name'=>'E','step'=>'phone'],'boa tarde, eu queria saber mais informações sobre a casa de vocês por favor','');
ok(!str_contains(implode(' ',$r['messages']),'não parece válido')
 &&count($r['options'])>=4,'frase longa no telefone não vira erro de número');
// blocos novos existem na teia e migração não sobrescreve edição
ok((int)$p->query('SELECT COUNT(*) FROM flow_nodes')->fetchColumn()>=63,'teia máxima: 63+ blocos');
$p->prepare("UPDATE flow_nodes SET message='Tesoura editada na teia, {nome}.' WHERE slug='so-tesoura'")->execute();
Db::migrate($p);
$r=$f->handle(['name'=>'E','step'=>'menu'],'pode ser só na tesoura?','');
ok(str_contains(implode(' ',$r['messages']),'Tesoura editada na teia'),'bloco da teia máxima obedece edição');
// notas sensoriais gravadas no agendamento + alerta pra equipe
$dayN=date('Y-m-d',strtotime('+3 days')); if(date('w',strtotime($dayN))==='0')$dayN=date('Y-m-d',strtotime('+4 days'));
$r=$f->handle(['name'=>'Pai do Luan','phone'=>'81977776666','step'=>'confirm','service_id'=>6,
 'service_name'=>'Corte Infantil','barber_id'=>3,'barber_name'=>'Lucas Ferreira','date'=>$dayN,'time'=>'09:00',
 'access_context'=>1,'child_name'=>'Luan','sensory_notes'=>'sensibilidade a barulho; sensibilidade ao toque'],'','confirm_yes');
$rowN=$p->prepare('SELECT notes FROM appointments WHERE code=?');$rowN->execute([$r['state']['code']??'']);
ok(str_contains((string)$rowN->fetchColumn(),'Luan')
 &&(int)$p->query("SELECT COUNT(*) FROM alerts WHERE type='acessibilidade'")->fetchColumn()>=1,
 'notas sensoriais no agendamento e alerta para a equipe');


// ===== Base de conhecimento do Dom: intenções sensoriais/acessibilidade =====
foreach([
 ['meu filho tem medo de espelho, vocês conseguem atender?','reduzir o contato visual com o espelho'],
 ['ele não aceita capa de corte de jeito nenhum','proteção alternativa'],
 ['ele só corta no meu colo, pode ser?','avaliado pela equipe quanto à segurança'],
 ['posso levar o fone abafador dele?','fone abafador'],
 ['minha filha tem alergia a produto, e agora?','hipoalergênicos'],
 ['ele tem medo do secador, precisa usar?','Não utilizamos o secador de surpresa'],
 ['ele não gosta de água no cabelo nem de borrifador','sem lavagem e sem borrifador'],
 ['o cabelo no pescoço incomoda muito ele','limpeza suave dos fios'],
 ['meu filho tem TDAH, vocês atendem?','etapas curtas e previsíveis'],
 ['minha filha tem síndrome de Down, pode cortar?','de forma individualizada'],
 ['meu filho tem baixa visão, como funciona?','orientação verbal clara'],
 ['se o corte ficar incompleto, pago o valor inteiro?','tempo de adaptação'],
 ['vocês garantem que ele vai sair com o cabelo cortado?','Não seria correto garantir'],
 ['posso segurar a cabeça dele para o barbeiro cortar?','Não seguramos a cabeça'],
 ['pode cortar enquanto ele estiver dormindo?','Não realizamos o corte com a criança dormindo'],
 ['posso levar um tablet com vídeo durante o corte?','posiciona o aparelho de forma segura'],
 ['podemos fazer uma visita prévia só para conhecer o ambiente e o barbeiro?','visita prévia'],
 ['minha filha não fala, mas usa figuras para escolher','figuras ou pictogramas'],
 ['precisa de laudo para ser atendido?','Não exigimos laudo'],
 ['vocês têm certificado de atendimento em autismo?','Não anunciamos certificações'],
 ['meu filho autista não aceita capa, tem horário sábado?','atendimento exclusivo a crianças neurodivergentes'],
] as [$q,$needle]){
 $r=$f->handle(['name'=>'E','step'=>'menu'],$q,'');
 ok(str_contains(implode(' ',$r['messages']),$needle)
  &&!str_contains(implode(' ',$r['messages']),'[PREENCHER')
  &&!str_contains(implode(' ',$r['messages']),'horário calmo'),"base de conhecimento responde: $q"); }
ok((int)$p->query('SELECT COUNT(*) FROM flow_nodes')->fetchColumn()>=83,'base de conhecimento: 83+ blocos na teia');
ok((int)$p->query("SELECT COUNT(*) FROM flow_nodes WHERE message LIKE '%[PREENCHER%' OR message LIKE '%certificado%'")->fetchColumn()===0,'sem campos em branco nem certificado inventado nos blocos');
$p->prepare("UPDATE flow_nodes SET message='Espelho editado na teia, {nome}.' WHERE slug='medo-espelho'")->execute();
Db::migrate($p);
$r=$f->handle(['name'=>'E','step'=>'menu'],'ele tem medo de espelho','');
ok(str_contains(implode(' ',$r['messages']),'Espelho editado na teia'),'bloco da base de conhecimento obedece edição e migração preserva');
ok($p->query("SELECT value FROM meta WHERE key='seed_version'")->fetchColumn()==='9','migração v9 registrada');
// enquadrar teia: grade larga cabe na tela + fit/minimapa no front
$idx=file_get_contents(__DIR__.'/../public/index.php');
ok(str_contains($idx,'id="fit-all"')&&str_contains($idx,'function fitToView()')&&str_contains($idx,'load(true)')
 &&str_contains($idx,'miniGo')&&str_contains($idx,'function zoomAt('),'teia: botão Enquadrar tudo, fit automático, zoom no cursor e minimapa clicável');
$bb=$p->query('SELECT MIN(x) x1,MAX(x) x2,MIN(y) y1,MAX(y) y2,COUNT(DISTINCT x) cols FROM flow_nodes WHERE COALESCE(custom,0)=0')->fetch();
ok($bb['cols']>=8&&($bb['y2']-$bb['y1'])<=1250&&($bb['x2']-$bb['x1'])>=1800,'teia redistribuída em grade larga (10 colunas, altura cabe no fit)');
// bloco arrastado pelo usuário não é movido pela reorganização
$p->prepare("UPDATE flow_nodes SET x=3333,y=4444 WHERE slug='menu'")->execute();
Db::reorganizarTeia($p);
$pos=$p->query("SELECT x,y FROM flow_nodes WHERE slug='menu'")->fetch();
ok((int)$pos['x']===3333&&(int)$pos['y']===4444,'reorganização preserva posição arrastada pelo usuário');

// ===== Handoff humano: sem catálogo empurrado depois de acionar a equipe =====
$humanAlertsBefore=(int)$p->query("SELECT COUNT(*) FROM alerts WHERE type='humano'")->fetchColumn();
$r=$f->handle(['name'=>'E','step'=>'cortes'],'','humano');
$humanVals=array_column($r['options'],'value');
ok(($r['state']['step']??'')==='humano'
 &&str_contains(implode(' ',$r['messages']),'equipe foi acionada')
 &&$humanVals===['agendar','menu']
 &&!in_array('cortes',$humanVals)&&!in_array('quiz',$humanVals)
 &&!array_filter($humanVals,fn($v)=>str_starts_with($v,'cut:')),
 'falar com humano: só confirmação + agendar/menu, sem lista de cortes');
ok((int)$p->query("SELECT COUNT(*) FROM alerts WHERE type='humano'")->fetchColumn()===$humanAlertsBefore+1,
 'falar com humano registra alerta para a equipe');
// texto livre no estado humano é recado ao atendente, não nova intenção do Dom
$rMsg=$f->handle($r['state'],'quero saber do degradê e do preço, por favor','');
ok(($rMsg['state']['step']??'')==='humano'
 &&array_column($rMsg['options'],'value')===['agendar','menu']
 &&str_contains(implode(' ',$rMsg['messages']),'Mensagem registrada para nossa equipe'),
 'texto livre com humano acionado não reabre catálogo nem preços');
ok((int)$p->query("SELECT COUNT(*) FROM alerts WHERE type='humano' AND message LIKE '%escreveu para o atendente:%degradê%'")->fetchColumn()>=1,
 'recado livre fica registrado no alerta da equipe');
// clique antigo da lista de cortes não tira do handoff
$rStale=$f->handle($rMsg['state'],'','cut:degrade');
ok(($rStale['state']['step']??'')==='humano'
 &&array_column($rStale['options'],'value')===['agendar','menu'],
 'clique antigo de corte não reabre catálogo durante handoff humano');
// saídas mínimas continuam funcionando
$rMenu=$f->handle($rStale['state'],'','menu');
ok(($rMenu['state']['step']??'')==='menu'&&in_array('cortes',array_column($rMenu['options'],'value'),true),
 'voltar ao menu sai do handoff humano');
$rBook=$f->handle($r['state'],'','agendar');
ok(($rBook['state']['step']??'')==='service'&&count($rBook['options'])>0,
 'agendar sai do handoff humano para o fluxo de reserva');
// pedido explícito por texto e conexão da Teia caem no mesmo estado mínimo
$rText=$f->handle(['name'=>'E','step'=>'cortes'],'quero falar com um humano sobre o corte','');
ok(($rText['state']['step']??'')==='humano'&&array_column($rText['options'],'value')===['agendar','menu'],
 'pedido de humano por texto não cai no catálogo');
$rNode=$f->handle(['name'=>'E','step'=>'menu'],'','node:humano');
ok(($rNode['state']['step']??'')==='humano'&&array_column($rNode['options'],'value')===['agendar','menu'],
 'conexão node:humano da Teia usa o mesmo handoff mínimo');

// ===== Fluxo WhatsApp separado: página própria só conversa =====
$idxF=file_get_contents(__DIR__.'/../public/index.php');
$layF=file_get_contents(__DIR__.'/../views/layout.php');
$cssF=file_get_contents(__DIR__.'/../public/assets/css/site.css');
$chatF=file_get_contents(__DIR__.'/../public/assets/js/chat.js');
ok(str_contains($idxF,"if(\$uri==='/fluxo-whatsapp'||\$uri==='/fluxo'){ fluxo_page(\$cfg); exit; }")
 &&str_contains($idxF,"if(\$uri==='/'){ head('Início');"),
 'rotas /fluxo-whatsapp e /fluxo separadas da home');
$GLOBALS['csrf']='token-teste-fluxo';
require_once __DIR__.'/../views/layout.php';
ob_start(); fluxo_page(['whatsapp'=>'5581000000000']); $fluxoHtml=ob_get_clean();
ok(str_contains($fluxoHtml,'class="fluxo-whatsapp-page"')
 &&str_contains($fluxoHtml,'id="chat" class="fluxo-chat"')
 &&str_contains($fluxoHtml,'Dom · Barbearia Dominus')
 &&str_contains($fluxoHtml,'id="chat-msgs"')&&str_contains($fluxoHtml,'id="chat-opts"')
 &&str_contains($fluxoHtml,'id="chat-form"')&&str_contains($fluxoHtml,'id="chat-input"'),
 'fluxo separado renderiza só a conversa do Dom');
ok(!str_contains($fluxoHtml,'id="menu-principal"')&&!str_contains($fluxoHtml,'<footer')
 &&!str_contains($fluxoHtml,'id="dom-fab"')&&!str_contains($fluxoHtml,'id="chat-close"')
 &&!str_contains($fluxoHtml,'hero-stats')&&!str_contains($fluxoHtml,'Loja Dominus'),
 'fluxo separado sem menu, rodapé, FAB nem site');
ok(str_contains($fluxoHtml,'class="pole"')&&str_contains($cssF,'animation:pole-girar 1.6s linear infinite')
 &&str_contains($fluxoHtml,'Atendimento')&&str_contains($fluxoHtml,'exclusivo a crianças neurodivergentes')
 &&str_contains($fluxoHtml,'laco-neurodivergente.webp'),
 'fluxo separado com poste girando e atendimento exclusivo');
ok(str_contains($fluxoHtml,'name="csrf-token" content="token-teste-fluxo"')
 &&str_contains($fluxoHtml,"indexOf('/api/')")&&str_contains($chatF,"fetch('/api/flow'"),
 'fluxo separado usa CSRF e o mesmo backend /api/flow (agendamento real)');
ok(str_contains($chatF,"location.pathname==='/fluxo-whatsapp'")
 &&str_contains($chatF,"classList.contains('fluxo-whatsapp-page')")
 &&str_contains($chatF,'if(standalone)return;'),
 'chat abre sozinho no fluxo separado e não fecha para tela vazia');
ok(str_contains($cssF,'body.fluxo-whatsapp-page{height:100dvh;overflow:hidden')
 &&str_contains($cssF,'#chat.fluxo-chat{position:relative')
 &&str_contains($cssF,'height:100dvh')&&str_contains($cssF,'env(safe-area-inset-bottom)'),
 'fluxo separado em tela cheia estilo WhatsApp (mobile com safe-area)');
ok(str_contains($fluxoHtml,'desejo agendar sábado pela manhã')
 &&!str_contains($fluxoHtml,'horário calmo'),
 'fluxo separado mantém tom formal de luxo');


// ===== Missão v5: validação da Teia, integridade e chat resiliente =====
$nodesOk=$p->query('SELECT slug,type,title,message,options,keywords,custom FROM flow_nodes WHERE COALESCE(custom,0)=0')->fetchAll();
ok(Extras::validateTeia($nodesOk)===[],'teia semeada (83 blocos) passa na validação estrutural');
$bad=[
 ['slug'=>'a','message'=>'oi','options'=>json_encode([['X','node:fantasma'],['Y','destino-inventado'],['Z','node:a']]),'keywords'=>'','custom'=>1],
 ['slug'=>'b','message'=>'','options'=>'[]','keywords'=>'festa, oi','custom'=>1],
 ['slug'=>'c','message'=>'oi','options'=>json_encode([['Menu','menu']]),'keywords'=>'festa','custom'=>1],
 ['slug'=>'d','message'=>'oi','options'=>json_encode([['Menu','menu']]),'keywords'=>'','custom'=>1],
];
$kinds=array_column(Extras::validateTeia($bad),'kind');
foreach(['destino-inexistente','destino-desconhecido','ciclo-proprio','mensagem-vazia','sem-saida','gatilho-curto','gatilho-duplicado','orfao'] as $k)
 ok(in_array($k,$kinds,true),'validação da teia detecta '.$k);
ok(Extras::teiaKnownAction('agendar')&&Extras::teiaKnownAction('node:menu')&&Extras::teiaKnownAction('cut:degrade')
 &&!Extras::teiaKnownAction('apagar-tudo'),'destinos conhecidos do Dom x destino inventado');
// opção 'dia' do bloco lotado escolhe outro dia (não cai no menu)
$r=$f->handle(['name'=>'E','step'=>'menu','service_id'=>1,'barber_id'=>1],'','dia');
ok(($r['state']['step']??'')==='day'&&count($r['options'])>0,'opção dia do lotado abre escolha de dia');
// relatório não conta pedido cancelado como venda
$p->prepare("INSERT INTO orders(code,client_name,phone,items,total,status,created_at) VALUES('PED-CANCEL1','X','','[]',999,'cancelado',?)")->execute([date('c')]);
$repAntes=Extras::report($p)['sales'];
$p->prepare("INSERT INTO orders(code,client_name,phone,items,total,status,created_at) VALUES('PED-CANCEL2','X','','[]',888,'cancelado',?)")->execute([date('c')]);
ok(Extras::report($p)['sales']===$repAntes,'relatório exclui pedidos cancelados das vendas');
// lembrete: reivindicação atômica não duplica aviso
$whenR=strtotime('+2 days 10:00');
$p->prepare("INSERT INTO appointments(code,client_name,phone,service_id,barber_id,date,time,price,created_at) VALUES('DOM-LEMBV5','L','81944443333',1,1,?,'10:00',45,?)")
 ->execute([date('Y-m-d',$whenR),date('c')]);
$apptR=(int)$p->lastInsertId();
$p->prepare("INSERT INTO reminders(phone,name,appointment_id,minutes_before,status,created_at) VALUES('81944443333','L',?,60,'pendente',?)")
 ->execute([$apptR,date('c')]);
ok(Extras::dispatchReminders($p,$whenR-30*60)>=1,'lembrete v5 dispara');
ok(Extras::dispatchReminders($p,$whenR-20*60)===0,'lembrete v5 não duplica no segundo disparo');
ok((int)$p->query("SELECT COUNT(*) FROM notifications WHERE phone='81944443333' AND type='lembrete'")->fetchColumn()===1,
 'um único aviso de lembrete registrado');
// busy_timeout contra "database is locked" em escrita concorrente
ok(str_contains(file_get_contents(__DIR__.'/../src/Models/Db.php'),'busy_timeout=5000'),'sqlite com busy_timeout');
// chat resiliente: retry reenvia o pedido, timeout, status e rolagem inteligente
ok(str_contains($chatF,'lastPayload')&&str_contains($chatF,'send(lastPayload.text,lastPayload.choice,true)'),
 'tentar novamente reenvia a mesma mensagem/escolha');
ok(str_contains($chatF,'AbortController')&&str_contains($chatF,'20000'),'chat com timeout de conexão');
ok(str_contains($chatF,'nearBottom')&&str_contains($chatF,'chat-new-msgs'),'rolagem inteligente com botão de novas mensagens');
ok(str_contains($chatF,"statusEl.textContent='digitando…'"),'status digitando no cabeçalho do chat');
ok(str_contains($chatF,"addEventListener('input'")&&str_contains($chatF,'armSleep'),
 'digitar mantém o Dom acordado');
// animação: reduced-motion ao vivo, pausa em aba oculta, idle sem loop eterno
$animF=file_get_contents(__DIR__.'/../public/assets/js/dom-animation.js');
ok(str_contains($animF,"mq.addEventListener('change'"),'Dom respeita reduced-motion alterado ao vivo');
ok(str_contains($animF,'visibilitychange'),'respiração do Dom pausa com aba oculta');
ok(!str_contains($animF,'speechSynthesis'),'sem voz do Dom (rejeitada pelo dono)');
// layout: sem anúncio duplicado, limite de mensagem
ok(!str_contains($layF,'id="dom-widget" aria-live'),'sem aria-live duplicado no widget do Dom');
ok(substr_count($layF,'maxlength="500"')===2,'campo do chat limitado a 500 caracteres (site e fluxo)');
// tom formal: sem restos informais no fluxo
$flowF=file_get_contents(__DIR__.'/../src/Services/Flow.php');
ok(!str_contains($flowF,'Confere aí')&&!str_contains($flowF,'Me passa o código')&&!str_contains($flowF,'Tu já usou'),
 'tom formal de luxo sem restos informais');
// index: estado saneado, validação exposta, exclusão/restauração seguras
ok(str_contains($idxF,'allowedState')&&str_contains($idxF,'entrada não confiável'),'estado do chat saneado por whitelist');
ok(str_contains($idxF,"'validation'=>Extras::validateTeia"),'api da teia expõe validação estrutural');
ok(str_contains($idxF,'nenhuma opção pode apontar para bloco excluído'),'excluir bloco reescreve referências para o menu');
ok(str_contains($idxF,'Antes de restaurar versão'),'restaurar versão salva o estado atual antes');
ok(str_contains($idxF,'teia-validation')&&str_contains($idxF,'renderValidation'),'painel de validação visível na Teia');
ok(str_contains($idxF,"el.tabIndex=0"),'blocos da Teia focáveis por teclado');



// ===== Auditoria final v6: restauração integral da Teia =====
$p->prepare("INSERT OR REPLACE INTO flow_nodes(slug,type,title,message,options,x,y,passes,clicks,drops,keywords,custom)
 VALUES('bloco-v6','conversa','Bloco V6','Mensagem original V6',?,111,222,7,?,2,'festa junina dominus',1)")
 ->execute([json_encode([['Voltar ao menu','menu']]),json_encode(['menu'=>3])]);
$snapV6=$p->query('SELECT * FROM flow_nodes')->fetchAll();
$boasSnap=null; foreach($snapV6 as $n) if($n['slug']==='boasvindas') $boasSnap=$n;
$versionsAntes=(int)$p->query('SELECT COUNT(*) FROM flow_versions')->fetchColumn();
// depois do snapshot: edita permanente, exclui custom, cria custom novo
$p->prepare("UPDATE flow_nodes SET message='Editada depois do snapshot',title='Título trocado',x=999,y=888,passes=12345 WHERE slug='boasvindas'")->execute();
$p->prepare("DELETE FROM flow_nodes WHERE slug='bloco-v6'")->execute();
$p->prepare("INSERT INTO flow_nodes(slug,type,title,message,options,x,y,keywords,custom)
 VALUES('bloco-depois','conversa','Depois','Criado depois do snapshot',?,10,10,'depois do snapshot',1)")
 ->execute([json_encode([['Voltar ao menu','menu']])]);
$resRestore=Extras::restoreTeiaSnapshot($p,$snapV6,'Antes de restaurar versão teste-v6');
$boas=$p->query("SELECT * FROM flow_nodes WHERE slug='boasvindas'")->fetch();
ok($boas['message']===$boasSnap['message']&&$boas['title']===$boasSnap['title']
 &&(float)$boas['x']===(float)$boasSnap['x']&&(float)$boas['y']===(float)$boasSnap['y']
 &&(int)$boas['passes']===(int)$boasSnap['passes'],
 'restore integral: bloco editado volta (mensagem/título/posição/estatística)');
$bv6=$p->query("SELECT * FROM flow_nodes WHERE slug='bloco-v6'")->fetch();
ok($bv6&&$bv6['title']==='Bloco V6'&&$bv6['message']==='Mensagem original V6'
 &&$bv6['keywords']==='festa junina dominus'&&(int)$bv6['custom']===1
 &&(float)$bv6['x']===111.0&&(float)$bv6['y']===222.0&&(int)$bv6['passes']===7
 &&json_decode($bv6['clicks'],true)===['menu'=>3]&&(int)$bv6['drops']===2
 &&json_decode($bv6['options'],true)===[['Voltar ao menu','menu']],
 'restore integral: custom excluído volta com todos os campos');
ok((int)$p->query("SELECT COUNT(*) FROM flow_nodes WHERE slug='bloco-depois'")->fetchColumn()===0
 &&($resRestore['removed_custom']??0)===1,
 'restore integral: bloco criado depois do snapshot desaparece');
ok((int)$p->query('SELECT COUNT(*) FROM flow_versions')->fetchColumn()===$versionsAntes+1
 &&(int)$p->query("SELECT COUNT(*) FROM flow_versions WHERE label='Antes de restaurar versão teste-v6'")->fetchColumn()===1,
 'restore integral: estado atual salvo como versão (reversível)');
// snapshot inválido: nada muda, nenhuma versão nova
$estadoAntes=$p->query('SELECT slug,message,title FROM flow_nodes ORDER BY slug')->fetchAll();
$versAntes2=(int)$p->query('SELECT COUNT(*) FROM flow_versions')->fetchColumn();
$snapRuim=$snapV6; $snapRuim[]=$snapV6[0]; // slug duplicado
$threw=false; try{ Extras::restoreTeiaSnapshot($p,$snapRuim,'não deve gravar'); }
catch(InvalidArgumentException $ex){ $threw=true; }
ok($threw,'snapshot com slug duplicado é recusado');
$snapRuim2=$snapV6; foreach($snapRuim2 as &$n) if($n['slug']==='bloco-v6')
 $n['options']=json_encode([['X','node:fantasma-v6']]); unset($n);
$threw=false; try{ Extras::restoreTeiaSnapshot($p,$snapRuim2,'não deve gravar'); }
catch(InvalidArgumentException $ex){ $threw=true; }
ok($threw,'snapshot apontando para bloco inexistente é recusado');
$threw=false; try{ Extras::restoreTeiaSnapshot($p,[['slug'=>'x']],'não deve gravar'); }
catch(InvalidArgumentException $ex){ $threw=true; }
ok($threw&&$p->query('SELECT slug,message,title FROM flow_nodes ORDER BY slug')->fetchAll()===$estadoAntes
 &&(int)$p->query('SELECT COUNT(*) FROM flow_versions')->fetchColumn()===$versAntes2,
 'snapshot inválido não deixa alteração parcial nem versão nova');
$threw=false; try{ Extras::normalizeTeiaSnapshot([]); }catch(InvalidArgumentException $ex){ $threw=true; }
ok($threw,'snapshot vazio é recusado');
// snapshot antigo (sem keywords/custom/estatísticas/tipo) continua restaurável
$snapAntigo=[]; foreach($snapV6 as $n){ if(!empty($n['custom'])) continue;
 $snapAntigo[]=['slug'=>$n['slug'],'title'=>$n['title'],'message'=>$n['message'],
  'options'=>$n['options'],'x'=>$n['x'],'y'=>$n['y']]; }
$resAntigo=Extras::restoreTeiaSnapshot($p,$snapAntigo,'Antes de restaurar snapshot antigo teste');
ok(($resAntigo['restored']??0)===count($snapAntigo)
 &&(int)$p->query("SELECT COUNT(*) FROM flow_nodes WHERE COALESCE(custom,0)=0")->fetchColumn()>=83,
 'snapshot antigo sem campos novos restaura sem corromper permanentes');
ok(Extras::validateTeia($p->query('SELECT slug,type,title,message,options,keywords,custom FROM flow_nodes WHERE COALESCE(custom,0)=0')->fetchAll())===[],
 'teia permanente íntegra após restaurações v6');
// segurança da demo + SEO (inspeção do código entregue)
ok(str_contains($idxF,"empty(\$cfg['demo_open_access'])")&&str_contains($idxF,'/api/fila/avancar')
 &&str_contains($idxF,'área administrativa fechada'),'demo_open_access=false fecha APIs administrativas');
ok(str_contains($idxF,"'Rota de API não encontrada.'")&&str_contains($idxF,"'JSON inválido.'"),
 'API desconhecida vira 404 JSON e JSON inválido vira 400');
ok(str_contains($idxF,"\$method!=='POST'){\$json(['ok'=>false],405)")
 &&str_contains($idxF,'Extras::restoreTeiaSnapshot'),'restore exige POST e usa restauração integral');
ok(str_contains($idxF,'Blocos criados depois dela serão removidos'),'confirmação explícita antes de restaurar');
ok(str_contains($layF,'og:title')&&str_contains($layF,'rel="canonical"')
 &&str_contains($layF,'noindex,nofollow')&&str_contains($layF,'Catálogo com 15 cortes'),
 'SEO: descrição por rota, Open Graph, canonical e noindex no admin');
$cfgV6=require __DIR__.'/../config.php';
ok(($cfgV6['demo_open_access']??null)===true&&($cfgV6['whatsapp']??'')==='5581000000000',
 'demo aberta p/ professor e WhatsApp demonstrativo fictício preservados');
$readmeV6=file_get_contents(__DIR__.'/../README.md');
ok(str_contains($readmeV6,'83 blocos')&&!str_contains($readmeV6,'40 blocos')
 &&!str_contains($readmeV6,'160 testes')&&str_contains($readmeV6,'barbearia-dominus-fluxo-v9.zip'),
 'README consolidado: 83 blocos, sem contagens antigas, ZIP v9');

// fechamento v7: pedir horário sem data/período não gera warning (pref/date ausentes)
$warnV7=[];set_error_handler(function($no,$str)use(&$warnV7){$warnV7[]=$str;return true;});
$rV7=$f->handle(['step'=>'name'],'tem horario?','');
$rV7b=$f->handle(['step'=>'menu'],'quero marcar um horario','');
restore_error_handler();
ok($warnV7===[], 'sem warning ao pedir horário sem data/período (pref/date)');
ok(str_contains(implode(' ',$rV7b['messages']),'Perfeito'),'agendar sem período segue ao barbeiro');

echo "\n$pass passaram, $fail falharam\n";exit($fail?1:0);
