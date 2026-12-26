<?php
declare(strict_types=1);
$hosted=file_get_contents(__DIR__.'/../../hosting/index.php');
$boundary=strpos($hosted,'/* Sloy CRM:');
if($boundary===false)throw new RuntimeException('Missing server');
eval(substr($hosted,5,$boundary-5));
foreach(['support','views','farm','farm-views','workshop','workshop-views','crm'] as $name)require __DIR__.'/../server/'.$name.'.php';
if(($argv[1]??'')==='--fixture'){
 $q=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
 $_GET=$q['get'];$_POST=$q['post'];$_SERVER['REQUEST_METHOD']=$q['method'];$_SESSION=['csrf'=>str_repeat('c',64)];
 register_shutdown_function(function(){fwrite(STDERR,"HTTP ".(http_response_code()?:200)."\n");});
 sloyCRM($q['private'],$q['uid'],$q['admin'],$q['users']);exit;
}
function farmExpect(bool $condition,string $message):void{if(!$condition)throw new RuntimeException($message);}
function farmReject(callable $fn,string $message):void{try{$fn();}catch(InvalidArgumentException $e){return;}throw new RuntimeException($message);}
function farmFixture(string $private,array $users,string $owner,string $uid,array $get=[],?array $post=null):array{
 $q=['private'=>$private,'users'=>$users,'uid'=>$uid,'admin'=>$uid===$owner,'get'=>array_merge(['view'=>'farm','owner'=>$owner],$get),'post'=>$post??[],'method'=>$post===null?'GET':'POST'];
 if($post!==null&&!isset($q['post']['sloy_csrf']))$q['post']['sloy_csrf']=str_repeat('c',64);
 $proc=proc_open([PHP_BINARY,__FILE__,'--fixture'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
 if(!is_resource($proc))throw new RuntimeException('Cannot start fixture');
 fwrite($pipes[0],json_encode($q,JSON_THROW_ON_ERROR));fclose($pipes[0]);$body=stream_get_contents($pipes[1]);fclose($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[2]);$exit=proc_close($proc);
 farmExpect($exit===0&&preg_match('/\AHTTP (\d+)\s*\z/',$err,$m)===1,'Fixture failed: '.$err);
 return [(int)$m[1],$body];
}
function farmClean(string $p):void{foreach(scandir($p) as $entry){if($entry==='.'||$entry==='..')continue;$x=$p.'/'.$entry;if(is_dir($x)&&!is_link($x))farmClean($x);else unlink($x);}rmdir($p);}
$a=str_repeat('a',32);$b=str_repeat('b',32);$oid=str_repeat('d',32);
$owners=['owner'=>['id'=>$a,'role'=>'admin'],'partner'=>['id'=>$b]];
$private=sys_get_temp_dir().'/sloy-farm-fixture-'.bin2hex(random_bytes(8));mkdir($private,0700);
try{
 $root=sloyRoot($private,$a,true);$path=$root.'/farm.json';$orderPath=$root.'/order-'.$oid.'.json';
 writej($orderPath,array_merge(sloyDefaults(),['id'=>$oid,'title'=>'Test order','customer'=>'Fixture customer','created'=>gmdate('c'),'status'=>'done','partnerUid'=>$b,'quote'=>'600']));
 [$status,$html]=farmFixture($private,$owners,$a,$a);
 farmExpect($status===200&&str_contains($html,'Моя ферма')&&!file_exists($path),'Empty farm is read-only');
 [$status]=farmFixture($private,$owners,$a,$b);
 farmExpect($status===403,'Partner forbidden');
 $rows=[['name'=>'Printer A','model'=>'Example A','purchase'=>'1000','capital'=>'100','initial_hours'=>'20','recovered'=>'100'],['name'=>'Printer B','model'=>'Example B','purchase'=>'2000','funding'=>'credit','loan_amount'=>'2000','loan_total'=>'2200','loan_months'=>'12','loan_paid_before'=>'100']];
 $import=['sloy_op'=>'farm_import','revision'=>'0','import'=>json_encode($rows)];
 [$status]=farmFixture($private,$owners,$a,$a,[],$import+['sloy_csrf'=>'invalid']);
 farmExpect($status===403&&!file_exists($path),'CSRF denied');
 [$status]=farmFixture($private,$owners,$a,$a,[],$import);
 farmExpect($status===303&&is_file($path),'Private import saved');
 $db=readj($path);[$p1,$p2]=array_keys($db['printers']);
 farmExpect(count($db['printers'])===2&&$db['revision']===1,'Imported two cards');
 farmExpect(farmPhotoKey('Kingroon KL-P1 230')==='kingroon'&&farmPhotoKey('Bambu Lab P1S Combo')==='bambu-combo','Catalogue photos match models');
 farmExpect(farmPhotoKey('P1S')===''&&farmPhotoKey('Other model')==='','No incorrect model photo');
 farmExpect(str_contains(farmPhoto(['model'=>'Bambu Lab P1S Combo']),'farm-photo-bambu-combo'),'Photo included');
 [$status,$html]=farmFixture($private,$owners,$a,$a);
 farmExpect($status===200&&str_contains($html,'data-farm-gallery="cards"')&&str_contains($html,'data-farm-layout="list"')&&str_contains($html,'data-farm-layout="tiles"')&&str_contains($html,'data-farm-layout="cards"'),'Three modes rendered');
 farmExpect(str_contains($html,'farm-photo-empty')&&readj($path)===$db,'Unknown models use placeholder; gallery is read-only');
 farmExpect(sloyIsList([])&&sloyIsList(['a','b'])&&!sloyIsList([1=>'a']),'Compatibility list check');
 [$status]=farmFixture($private,$owners,$a,$a,[],['sloy_op'=>'farm_import','revision'=>'1','import'=>json_encode($rows)]);
 farmExpect($status===200&&readj($path)['revision']===1,'No repeated import');
 $alloc=['sloy_op'=>'farm_alloc','revision'=>'1','order_id'=>$oid,'revenue'=>'600','cost'=>'200','mode'=>'percent','shares'=>[$p1=>'25',$p2=>'75']];
 [$status]=farmFixture($private,$owners,$a,$a,['allocation'=>$oid],$alloc);
 $db=readj($path);farmExpect($status===303&&$db['allocations'][$oid]['shares'][$p1]===10000&&$db['allocations'][$oid]['shares'][$p2]===30000,'Exact percent allocation');
 farmExpect(farmTotals($db,$p1)['remaining']===90000,'Recovery and capital costs');
 $alloc['revision']='2';$alloc['mode']='rub';$alloc['shares']=[$p1=>'200',$p2=>'100'];
 [$status]=farmFixture($private,$owners,$a,$a,['allocation'=>$oid],$alloc);
 $db=readj($path);farmExpect($status===303&&count($db['allocations'])===1&&farmTotals($db,$p1)['recovered']===30000,'Allocation replaces not duplicates');
 $alloc['revision']='3';$alloc['shares']=[$p1=>'401'];
 [$status]=farmFixture($private,$owners,$a,$a,['allocation'=>$oid],$alloc);
 farmExpect($status===200&&readj($path)['revision']===3,'Overspend rejected');
 $alloc['revision']='2';$alloc['shares']=[$p1=>'5'];
 [$status]=farmFixture($private,$owners,$a,$a,['allocation'=>$oid],$alloc);
 farmExpect($status===200&&readj($path)['revision']===3,'Stale revision rejected');
 foreach([[$p1,'hours','2.5'],[$p1,'maintenance','30'],[$p2,'payment','200']] as [$pid,$type,$amount]){
  $db=readj($path);[$status]=farmFixture($private,$owners,$a,$a,['printer'=>$pid],['sloy_op'=>'farm_event','printer_id'=>$pid,'revision'=>(string)$db['revision'],'type'=>$type,'amount'=>$amount,'date'=>'2026-01-01','note'=>'Fixture record']);farmExpect($status===303,'Event saved: '.$type);
 }
 $db=readj($path);$t1=farmTotals($db,$p1);$t2=farmTotals($db,$p2);
 farmExpect($t1['hours']===2250&&$t1['maintenance']===3000&&$t1['invested']===110000,'Hours and service independent');
 farmExpect($t2['paid']===30000&&$t2['loanRemaining']===190000&&$t2['recovered']===10000,'Credit payment independent from recovery');
 [$status,$html]=farmFixture($private,$owners,$a,$a,['printer'=>$p1]);
 farmExpect($status===200&&str_contains($html,'Fixture record')&&str_contains($html,'Test order'),'Card and order history rendered');
 [$status]=farmFixture($private,$owners,$a,$b,['printer'=>$p1]);
 farmExpect($status===403,'Private detail not exposed');
 farmExpect(!file_exists($private.'/user-'.$a.'/state.json'),'Finance state untouched');
 farmReject(fn()=>farmAllocation($db,['revenue'=>'1','cost'=>'0','mode'=>'percent','shares'=>[$p1=>'60',$p2=>'41']],['id'=>$oid,'status'=>'done','title'=>'Test']),'Over 100 percent');
 farmReject(fn()=>farmAllocation($db,['revenue'=>'1','cost'=>'0','mode'=>'rub','shares'=>[]],['id'=>$oid,'status'=>'new','title'=>'Test']),'Active order cannot allocate');
 farmExpect(farmDecimal('1.23')===123,'Integer money');
 // Active order: actual cash, independent of status and the older profit ledger.
 $active=str_repeat('f',32);$activePath=$root.'/order-'.$active.'.json';
 $activeOrder=array_merge(sloyDefaults(),['id'=>$active,'title'=>'Active fixture','customer'=>'Fixture customer','created'=>gmdate('c'),'status'=>'printing','quote'=>'5500','partnerUid'=>$b,'revision'=>1]);
 writej($activePath,$activeOrder);
 $db=readj($path);$rev=(string)$db['revision'];$before=farmTotals($db,$p2)['recovered'];
 [$status,$html]=farmFixture($private,$owners,$a,$a,['allocation'=>$active]);
 farmExpect($status===200&&str_contains($html,'Получено от заказчика всего')&&str_contains($html,'name="sloy_op" value="farm_payment"'),'Active order payment form');
 $pay=['sloy_op'=>'farm_payment','revision'=>$rev,'order_id'=>$active,'revenue'=>'500','shares'=>[$p2=>'500']];
 [$status]=farmFixture($private,$owners,$a,$b,['allocation'=>$active],$pay);
 farmExpect($status===403&&readj($path)['revision']===$db['revision'],'Partner cannot record cash');
 [$status]=farmFixture($private,$owners,$a,$a,['allocation'=>$active],$pay);
 $db=readj($path);$info=farmPaymentInfo($db,$activeOrder);
 farmExpect($status===303&&$info===['paid'=>50000,'due'=>500000,'over'=>0,'allocated'=>50000],'Partial payment and remaining balance');
 farmExpect(farmTotals($db,$p2)['recovered']===$before+50000&&readj($activePath)===$activeOrder,'Immediate recovery, order untouched');
 $pay['revision']=(string)$db['revision'];
 [$status]=farmFixture($private,$owners,$a,$a,['allocation'=>$active],array_replace($pay,['shares'=>[$p2=>'501']]));
 farmExpect($status===200&&readj($path)===$db,'Cannot allocate more than received');
 [$status]=farmFixture($private,$owners,$a,$a,['allocation'=>$active],$pay);
 $db=readj($path);
 farmExpect($status===303&&farmTotals($db,$p2)['recovered']===$before+50000,'Repeated save does not duplicate recovery');
 $pay['revision']=(string)$db['revision'];$pay['revenue']='5500';$pay['shares']=[$p1=>'200',$p2=>'500'];
 [$status]=farmFixture($private,$owners,$a,$a,['allocation'=>$active],$pay);
 $db=readj($path);$info=farmPaymentInfo($db,$activeOrder);
 farmExpect($status===303&&$info['due']===0&&$info['paid']===550000&&$info['allocated']===70000,'Additional payment and two printers');
 farmExpect(farmPaymentStatus($db,$activeOrder)==='Оплачено полностью','Full payment status');
 farmExpect(farmPaymentInfo($db,['id'=>'missing','quote'=>'500'])['paid']===null,'Unknown not marked unpaid');
 farmExpect(farmPaymentInfo($db,$activeOrder)['paid']===550000&&$db['allocations'][$oid]['cost']===20000,'Existing allocation retained');
 // Read the same ledger as the order list and form, without mutating production data.
 $body=farmOrderPaymentSummary($db,$activeOrder);
 farmExpect(str_contains($body,'5 500,00 ₽')&&str_contains($body,'700,00 ₽'),'Order summary uses ledger');
 [$status,$html]=farmFixture($private,$owners,$a,$a,['view'=>'','order'=>$active]);
 farmExpect($status===200&&str_contains($html,'Указать оплату')&&str_contains($html,'700,00 ₽'),'Owner order exposes actual payment');
 [$status,$html]=farmFixture($private,$owners,$a,$a,['view'=>'']);
 farmExpect($status===200&&str_contains($html,'order-list-meta')&&str_contains($html,'Оплачено полностью'),'Order list aligned and payment displayed');
 [$status,$html]=farmFixture($private,$owners,$a,$b,['view'=>'','order'=>$active]);
 farmExpect($status===200&&!str_contains($html,'Указать оплату')&&!str_contains($html,'700,00 ₽'),'Partner does not see private payment data');


 // New workshop routes and private, atomic stock ledger.
 $workpath=$root.'/workshop.json';$farmBefore=readj($path);
 foreach(['stock','models','stats'] as $view){
  [$status,$html]=farmFixture($private,$owners,$a,$a,['view'=>$view]);farmExpect($status===200,'Workshop view '.$view);
  [$status]=farmFixture($private,$owners,$a,$b,['view'=>$view]);farmExpect($status===403,'Workshop privacy '.$view);
 }
 farmExpect(!file_exists($workpath),'Read-only workshop');
 $spool=['sloy_op'=>'spool_save','revision'=>'0','material'=>'PLA','color'=>'Black','weight'=>'1000','price'=>'1000'];
 [$status]=farmFixture($private,$owners,$a,$a,['view'=>'stock','item'=>'new'],$spool);
 farmExpect($status===303,'Create spool');$w=workshopRead($root);$sid=array_key_first($w['spools']);
 $spool['revision']='1';$spool['color']='Red';[$status]=farmFixture($private,$owners,$a,$a,['view'=>'stock','item'=>'new'],$spool);
 farmExpect($status===303,'Create second spool');$w=workshopRead($root);$sid2=array_keys($w['spools'])[1];
 $job=['sloy_op'=>'job_add','revision'=>'2','order_id'=>$active,'printer_id'=>$p1,'part'=>'Fixture','hours'=>'2.5','date'=>'2026-01-03','result'=>'failed','note'=>'Failed fixture','energy'=>'5','other_cost'=>'0','spool'=>[$sid,$sid2,$sid],'grams'=>['25','10','5']];
 [$status]=farmFixture($private,$owners,$a,$a,['view'=>'printlog','item'=>$active],array_replace($job,['grams'=>['1001','10','5']]));
 farmExpect($status===200&&workshopRead($root)===$w,'Overdraw atomic');
 [$status]=farmFixture($private,$owners,$a,$a,['view'=>'printlog','item'=>$active],$job);
 $w=workshopRead($root);$jid=array_key_first($w['jobs']);farmExpect($status===303&&$w['spools'][$sid]['remaining']===97000&&$w['spools'][$sid2]['remaining']===99000,'Multiple spool deduction');
 $t=workshopOrderTotals($w,$active);farmExpect($t['cost']===4500&&$t['failedCost']===4500&&$t['grams']===4000&&$t['hours']===250&&$t['known'],'Actual costs and failed print');
 farmExpect(farmLedger($root)['workshopHours'][$p1]===250,'Journal hours derived');
 [$status,$html]=farmFixture($private,$owners,$a,$a,['view'=>'printlog','item'=>$active]);farmExpect($status===200&&str_contains($html,'Failed fixture'),'Journal renders');
 [$status]=farmFixture($private,$owners,$a,$a,['view'=>'printlog','item'=>$active],$job);farmExpect($status===200&&workshopRead($root)===$w,'Stale job rejected');
 $r=workshopStatistics($w,farmLedger($root),farmOrders($root),'2026-01');farmExpect($r['jobs']===1&&$r['failed']===1&&$r['cost']===4500,'Monthly production statistics');
 [$status]=farmFixture($private,$owners,$a,$a,['view'=>'printlog','item'=>$active],['sloy_op'=>'job_void','revision'=>'3','order_id'=>$active,'item_id'=>$jid]);
 $w=workshopRead($root);farmExpect($status===303&&$w['jobs'][$jid]['void']&&$w['spools'][$sid]['remaining']===100000&&$w['spools'][$sid2]['remaining']===100000,'Void restores spool');
 [$status]=farmFixture($private,$owners,$a,$a,['view'=>'models','item'=>'new'],['sloy_op'=>'model_save','revision'=>'4','name'=>'Fixture model','source_order'=>$active,'price'=>'5500']);
 $w=workshopRead($root);$mid=array_key_first($w['models']);farmExpect($status===303&&$w['models'][$mid]['price']===550000,'Model saves');
 [$status,$html]=farmFixture($private,$owners,$a,$a,['view'=>'','new'=>'1','modelid'=>$mid]);farmExpect($status===200&&str_contains($html,'Fixture model')&&str_contains($html,'name="model_source"'),'Repeat order prefilled');
 farmExpect(readj($path)===$farmBefore&&readj($activePath)===$activeOrder,'Workshop did not change previous ledgers');
 // Multi-location stock, private bulk imports, unknown amounts and duplicate protection.
 $import=['sloy_op'=>'spool_import','revision'=>'5','batch'=>'Fixture delivery','import'=>json_encode([['material'=>'PLA','color'=>'Blue','warehouse'=>'home','weight'=>'1000','purchase'=>'600','quantity'=>2],['material'=>'PETG','color'=>'Green','warehouse'=>'work','unknown_remaining'=>true,'purchase'=>'500']])];
 [$status]=farmFixture($private,$owners,$a,$a,['view'=>'stock'],$import);
 $w=workshopRead($root);farmExpect($status===303&&count($w['spools'])===5,'Batch creates separate spools');
 $new=array_values(array_filter($w['spools'],fn($v)=>($v['batch']??'')==='Fixture delivery'));
 farmExpect($new[0]['remaining']===100000&&$new[0]['price']===60000&&$new[2]['remaining']===null&&$new[2]['weight']===null&&$new[2]['purchase']===50000,'Known and unknown inventory distinguished');
 [$status,$html]=farmFixture($private,$owners,$a,$a,['view'=>'stock','warehouse'=>'work']);farmExpect($status===200&&str_contains($html,'Green')&&!str_contains($html,'Blue')&&str_contains($html,'Вес не уточнён'),'Warehouse filter and unknown label');
 $import['revision']='6';[$status]=farmFixture($private,$owners,$a,$a,['view'=>'stock'],$import);farmExpect($status===200&&workshopRead($root)===$w,'Duplicate import blocked');
 $unknownId=array_keys($w['spools'])[4];$job['revision']='6';$job['spool']=[$unknownId];$job['grams']=['10'];
 [$status]=farmFixture($private,$owners,$a,$a,['view'=>'printlog','item'=>$active],$job);farmExpect($status===200&&workshopRead($root)===$w,'Unknown balance cannot be deducted');
 // The compact list is a projection; grouped spools keep their editable IDs.
 $before=workshopRead($root);$groups=workshopStockGroups($before['spools']);$blue=array_values(array_filter($groups,fn($g)=>$g['color']==='Blue'))[0];
 farmExpect(count($groups)===4&&count($blue['items'])===2&&$blue['grams']===200000&&$blue['full']===2,'Identical spools group without losing quantity');
 farmExpect(workshopColor('Чёрный')['background']==='#20242b'&&workshopColor('Белый')['background']==='#ffffff'&&workshopColor('Серебряный')['background']==='#b8bec7','Named filament swatches');
 farmExpect(str_contains(workshopColor('золотой, зелёный, синий')['background'],'linear-gradient')&&str_contains(workshopColor('unknown')['background'],'repeating-linear-gradient'),'Multi-color and unknown swatches');
 farmExpect(workshopMass(500000)==='5 кг'&&workshopMass(12345)==='123,45 г'&&workshopMass(0)==='0 г','Compact mass formatting');
 [$status,$html]=farmFixture($private,$owners,$a,$a,['view'=>'stock','warehouse'=>'home']);farmExpect($status===200&&substr_count($html,'class="stock-group"')===1&&substr_count($html,'class="stock-item"')===2&&str_contains($html,'2 кг'),'One collapsed group with two underlying entries');
 farmExpect(workshopRead($root)===$before,'Display grouping is read-only');
 // Orders appear automatically; source files are private references, not duplicate blobs.
 $fid=str_repeat('1',32);$first=readj($orderPath);$first['files']=[['id'=>$fid,'name'=>'fixture.stl','size'=>7,'kind'=>'Model','shared'=>true,'created'=>gmdate('c')]];writej($orderPath,$first);file_put_contents($root.'/file-'.$fid,'fixture');
 $before=workshopRead($root);$catalog=workshopCatalog($before,farmOrders($root));
 farmExpect(isset($catalog[$oid])&&count($catalog[$oid]['files'])===1&&!$catalog[$oid]['files'][0]['shared']&&workshopRead($root)===$before,'Automatic private model projection');
 [$status,$html]=farmFixture($private,$owners,$a,$a,['view'=>'models']);farmExpect($status===200&&str_contains($html,'Test order')&&str_contains($html,'Fixture model'),'Automatic and saved models listed');
 [$status,$html]=farmFixture($private,$owners,$a,$a,['view'=>'models','item'=>$oid]);farmExpect($status===200&&str_contains($html,'fixture.stl'),'Automatic source files visible');
 [$status,$html]=farmFixture($private,$owners,$a,$a,['view'=>'models','item'=>$oid,'model_file'=>$fid]);farmExpect($status===200&&$html==='fixture','Owner can download model reference');
 [$status]=farmFixture($private,$owners,$a,$b,['view'=>'models','item'=>$oid,'model_file'=>$fid]);farmExpect($status===403,'Partner cannot download library file');
 $prior=farmOrders($root);
 [$status]=farmFixture($private,$owners,$a,$a,['view'=>'','new'=>'1'],['sloy_op'=>'save','revision'=>'0','customer'=>'Repeat fixture','title'=>'Repeat order','status'=>'new','model'=>'ready','qty'=>'1','quote'=>'600','order_compact'=>'1','model_source'=>$oid]);
 $all=farmOrders($root);$repeat=array_values(array_diff_key($all,$prior))[0]??[];farmExpect($status===303&&($repeat['model_source']??'')===$oid&&count($repeat['files'])===1&&!$repeat['files'][0]['shared'],'Repeat order links to model and copies file references privately');
 $catalog=workshopCatalog(workshopRead($root),$all);farmExpect(count($catalog)===2&&count($catalog[$oid]['source_orders'])===2&&count($catalog[$oid]['files'])===1,'Repeat does not duplicate model or file');
 $revision=(string)workshopRead($root)['revision'];[$status]=farmFixture($private,$owners,$a,$a,['view'=>'models','item'=>$oid],['sloy_op'=>'model_save','revision'=>$revision,'item_id'=>$oid,'name'=>'Independent model','price'=>'650']);
 farmExpect($status===303&&readj($orderPath)===$first&&workshopCatalog(workshopRead($root),farmOrders($root))[$oid]['name']==='Independent model','Model edits do not change source order');
 $revision=(string)workshopRead($root)['revision'];[$status]=farmFixture($private,$owners,$a,$a,['view'=>'models','item'=>$oid],['sloy_op'=>'model_toggle','revision'=>$revision,'item_id'=>$oid,'file_id'=>$fid]);
 $catalog=workshopCatalog(workshopRead($root),farmOrders($root));farmExpect($status===303&&count(workshopModelFiles($catalog[$oid]))===0&&readj($orderPath)===$first,'Archive model reference only');
}finally{farmClean($private);}
echo "Sloy farm tests passed.\n";
