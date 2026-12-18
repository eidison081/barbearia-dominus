<?php
putenv('DOMINUS_DB='.sys_get_temp_dir().'/dominus-test-'.getmypid().'.sqlite');
spl_autoload_register(fn($c)=>file_exists($f=dirname(__DIR__).'/src/'.str_replace(['Dominus\\','\\'],['','/'],$c).'.php')?require $f:null);
use Dominus\Models\Db; use Dominus\Services\Flow; use Dominus\Services\Extras;
$pass=0;$fail=0;function ok($cond,$name){global $pass,$fail;if($cond){$pass++;echo "✓ $name\n";}else{$fail++;echo "✗ $name\n";}}
$p=Db::pdo();$f=new Flow();
// fluxo básico + memória
$r=$f->handle([],'','');ok(str_contains($r['messages'][0],'Dom'),'boas-vindas pede nome');
$r=$f->handle($r['state'],'Eidison Teste','');ok($r['state']['step']==='phone','pede telefone');
$r=$f->handle($r['state'],'81988887777','');ok(count($r['options'])>=5,'menu com opções');
$st=$r['state'];
// texto livre
$r=$f->handle($st,'quero cortar sábado de manhã','');ok(($r['state']['service_id']??0)===1&&!empty($r['state']['date']),'texto livre entende corte sábado');
$r=$f->handle($r['state'],'','barber:1');ok(count($r['options'])>0,'horários livres reais');
$time=$r['options'][0]['value'];$r=$f->handle($r['state'],'',$time);ok(str_contains($r['messages'][0],'Confere'),'confirmação com variáveis');
$r=$f->handle($r['state'],'','confirm_yes');ok(str_contains(implode(' ',$r['messages']),'DOM-'),'agendamento com código');
ok((int)$p->query("SELECT COUNT(*) FROM appointments WHERE status='confirmado' AND code NOT LIKE 'HIST-%'")->fetchColumn()===1,'agendamento persistiu');
// choque de horário
$st2=['name'=>'Outro','phone'=>'81977776666','step'=>'confirm','service_id'=>1,'service_name'=>'Corte Dominus','barber_id'=>1,'barber_name'=>'Rafael','date'=>$r['state']['date'],'time'=>$r['state']['time'],'when'=>'x'];
$r2=$f->handle($st2,'','confirm_yes');ok(str_contains(implode(' ',$r2['messages']),'ocupado'),'sem choque de horário');
// cancelar
$code=$p->query("SELECT code FROM appointments LIMIT 1")->fetchColumn();
$r=$f->handle(['name'=>'E','step'=>'menu'],'cancelar meu horário','');$r=$f->handle($r['state'],$code,'');
ok(str_contains($r['messages'][0],'cancelado'),'cancelamento pelo fluxo');
// loja no fluxo baixa estoque
$before=(int)$p->query('SELECT stock FROM products WHERE id=1')->fetchColumn();
$r=$f->handle(['name'=>'E','phone'=>'81988887777','step'=>'menu'],'','loja');ok(count($r['options'])>3,'loja no fluxo');
$r=$f->handle($r['state'],'','product:1');ok(str_contains(implode(' ',$r['messages']),'PED-'),'pedido com código');
ok((int)$p->query('SELECT stock FROM products WHERE id=1')->fetchColumn()===$before-1,'estoque baixou');
// clube + indicação + avaliação baixa gera alerta
$r=$f->handle(['name'=>'E','phone'=>'81988887777','step'=>'menu'],'','clube');$r=$f->handle($r['state'],'','club_join');
ok(($r['state']['credits']??0)>=4,'clube libera créditos');
$r=$f->handle(['name'=>'Eidison','step'=>'menu'],'','indicacao');ok(str_contains($r['messages'][0],'DOM-EIDISO'),'código de indicação');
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
ok(str_contains(implode(' ',$r['messages']),'lotou'),'condição lotado desvia pra fila');
$r=$f->handle($r['state'],'','fila');ok((int)$p->query('SELECT COUNT(*) FROM waitlist')->fetchColumn()===1,'fila de espera persiste');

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
$r=$f->handle([],'','cut:jaca');ok(($r['state']['cut_slug']??'')==='jaca'&&$r['state']['step']==='name','botão agendar esse corte guarda escolha');
$r=$f->handle($r['state'],'Novo Cliente','');$r=$f->handle($r['state'],'81955554444','');
ok(($r['state']['step']??'')==='barber','após telefone vai pro barbeiro com corte');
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
ok(str_contains($eng,'dom-body')&&str_contains($eng,'t.body.animate')&&!str_contains($eng,'t.img.animate'),'movimento no palco, camadas juntas');
ok(str_contains($css,'object-fit:contain')&&str_contains($css,'.dom-body'),'pequenos sem recorte + corpo no css');
ok(str_contains($eng,'acordar')&&str_contains($eng,"state.mode='sleep'"),'ciclo dormir/acordar completo');
ok(str_contains($eng,"state.mode==='idle'"),'idle só em repouso');
// vida corporal: hierarquia real + gestos coordenados (17/12 15:43)
ok(str_contains($eng,'PARENT=')&&str_contains($eng,"'cabeca':'pescoco'")&&str_contains($eng,"'mao-dir':'antebraco-dir'"),'hierarquia tronco>pescoco>cabeca e braco>antebraco>mao');
ok(str_contains($eng,"'canela-esq':'coxa-esq'")&&str_contains($eng,"'pe-dir':'canela-dir'"),'hierarquia coxa>canela>pe');
ok(str_contains($eng,'rigSnapshot')&&str_contains($eng,'rigFrom[name]'),'transição suave a partir da pose atual');
ok(str_contains($eng,'Math.random()*0.2')&&str_contains($eng,'rigIdleMove'),'variação aleatória + idle vivo');
ok(str_contains($css,'hierarquia'),'css documenta wrappers aninhados');

// Dominus Completo: 12 módulos (17/12/2026)
$q=Extras::queue($p);ok(count($q)>=4&&$q[0]['position']===1&&$q[1]['eta_min']===35,'fila ao vivo posição e ETA');
ok(str_contains($q[1]['alert'],'Falta 1'),'fila avisa falta 1');
$r=$f->handle(['step'=>'phone'],'81999990001','');
ok(str_contains(implode(' ',$r['messages']),'corte de sempre'),'Dom lembra corte de sempre pelo telefone');
ok(str_contains(implode(' ',$r['messages']),'Dominus'),'Dom reconhece nível do Clube');
ok(Extras::level(90)['name']==='Bronze'&&Extras::level(260)['name']==='Ouro'&&Extras::level(620)['name']==='Dominus','níveis Bronze/Ouro/Dominus');
ok(Extras::dynamicPrice(50,'18:00',false)['price']==55.0,'horário nobre +10%');
ok(Extras::dynamicPrice(50,'10:00',true)['price']==42.5,'Clube fora de pico -15%');
$prod=Extras::recommendProduct($p,'degrade');ok($prod&&$prod['id']==2,'Dom vendedor recomenda pomada pro degradê');
$fc=Extras::forecast($p);ok(!empty($fc['peak'])&&str_contains($fc['suggestion'],'Promoção'),'previsão de movimento com sugestão');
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
ok(!str_contains($nav,'/painel')&&!str_contains($nav,'/teia')&&!str_contains($nav,'/tv'),'F1 menu cliente sem Painel/Teia/TV');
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
ok($rowT&&preg_match('/^DOM-\d{6}$/',$rowT['code']),'F2 código de agendamento com 6 dígitos');
// domingo não agenda
$sunday=date('Y-m-d',strtotime('next sunday'));
$rS=$f->handle(['name'=>'Dom','step'=>'confirm','service_id'=>1,'service_name'=>'Corte','barber_id'=>3,
 'date'=>$sunday,'time'=>'10:00'],'','confirm_yes');
ok(str_contains(implode(' ',$rS['messages']),'Domingo'),'F2 domingo bloqueado no servidor');
ok((int)$p->query("SELECT COUNT(*) FROM appointments WHERE client_name='Dom'")->fetchColumn()===0,'F2 domingo não persistiu');
echo "\n$pass passaram, $fail falharam\n";exit($fail?1:0);
