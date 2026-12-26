<?php
declare(strict_types=1);
$hosted=file_get_contents(__DIR__.'/../../hosting/index.php');
$boundary=strpos($hosted,'/* Sloy CRM:');
if($boundary===false)throw new RuntimeException('Missing server');
eval(substr($hosted,5,$boundary-5));
foreach(['support','views','farm','farm-views','crm'] as $name)require __DIR__.'/../server/'.$name.'.php';
if(($argv[1]??'')==='--fixture'){
 $q=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
 $_GET=$q['get'];$_POST=$q['post'];$_SERVER['REQUEST_METHOD']=$q['method'];$_SESSION=['csrf'=>str_repeat('c',64)];
 register_shutdown_function(function(){fwrite(STDERR,"HTTP ".(http_response_code()?:200)."\n");});
 sloyCRM($q['private'],$q['uid'],$q['admin'],$q['users']);exit;
}
function farmExpect(bool $condition,string $message):void{if(!$condition)throw new RuntimeException($message);}
function farmReject(callable $fn,string $message):void{try{$fn();}catch(InvalidArgumentException $e){return;}throw new RuntimeException($message);}
function farmFixture(string $private,array $users,string $owner,string $uid,array $get=[],?array $post=null):array{
 $q=['private'=>$private,'users'=>$users,'uid'=>$uid,'admin'=>$uid===$owner,'get'=>['view'=>'farm','owner'=>$owner]+$get,'post'=>$post??[],'method'=>$post===null?'GET':'POST'];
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
 writej($orderPath,['id'=>$oid,'title'=>'Test order','status'=>'done','partnerUid'=>$b,'quote'=>'600']);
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
}finally{farmClean($private);}
echo "Sloy farm tests passed.\n";
