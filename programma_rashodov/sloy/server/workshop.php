<?php
// One private, atomic ledger for spools, print runs and reusable model records.
// Grams and hours use hundredths; money uses integer kopecks.
function workshopEmpty():array{return ['revision'=>0,'spools'=>[],'jobs'=>[],'models'=>[],'adjustments'=>[]];}
function workshopPath(string $root):string{$p=$root.'/workshop.json';if(is_link($p)||is_link($p.'.lock'))throw new RuntimeException('Unsafe workshop storage');return $p;}
function workshopRead(string $root):array{return readj(workshopPath($root),workshopEmpty());}
function workshopUrl(string $view,string $id=''):string{return '/finance/?sloy=1&view='.rawurlencode($view).($id!==''?'&item='.rawurlencode($id):'');}
function workshopNumber(array $in,string $key,bool $optional=false):?int{return farmDecimal($in[$key]??'',2,$optional);}
function workshopSpoolName(array $s):string{return implode(' · ',array_filter([$s['material'],$s['color'],$s['brand']],fn($v)=>$v!==''));}
function workshopSpool(array $in,?array $old):array{
 $v=[];foreach(['brand'=>200,'material'=>100,'color'=>200,'location'=>200,'slot'=>100,'warehouse'=>20,'supplier'=>300,'document'=>200,'note'=>1000] as $k=>$max)$v[$k]=farmText($in,$k,$max);
 if($v['material']===''||$v['color']==='')throw new InvalidArgumentException('Укажите материал и цвет.');
 if(!in_array($v['warehouse'],['','home','work'],true))throw new InvalidArgumentException('Выберите склад.');
 $v['date']=farmDate($in,'date');$v['weight']=workshopNumber($in,'weight',true);$v['price']=workshopNumber($in,'price',true);$v['purchase']=workshopNumber($in,'purchase',true);
 $v['remaining']=!empty($in['unknown_remaining'])?null:(workshopNumber($in,'remaining',true)??($old?($old['remaining']??null):$v['weight']));
 $v['minimum']=workshopNumber($in,'minimum',true)??10000;
 if(($v['weight']!==null&&$v['weight']<=0)||($v['remaining']!==null&&$v['weight']!==null&&$v['remaining']>$v['weight']))throw new InvalidArgumentException('Остаток не может превышать вес полной катушки.');
 if($v['purchase']===null&&$v['price']!==null&&$v['weight']!==null)$v['purchase']=(int)round($v['price']*$v['weight']/100000);
 if($v['price']===null&&$v['purchase']!==null&&$v['weight']!==null)$v['price']=(int)round($v['purchase']*100000/$v['weight']);
 $v['batch']=$old['batch']??'';
 return $v;
}
function workshopWarehouse(array $s):string{return ['home'=>'Дом','work'=>'Работа'][$s['warehouse']??'']??'Не указан';}
function workshopImport(array $db,array $in):array{
 $batch=farmText($in,'batch',200);if($batch==='')throw new InvalidArgumentException('Укажите уникальное название партии.');
 foreach($db['spools'] as $s)if(($s['batch']??'')===$batch)throw new InvalidArgumentException('Эта партия уже добавлена.');
 try{$rows=json_decode(farmText($in,'import',100000),true,32,JSON_THROW_ON_ERROR);}catch(JsonException $e){throw new InvalidArgumentException('Проверьте формат JSON.');}
 if(!is_array($rows)||!sloyIsList($rows)||!count($rows)||count($rows)>100)throw new InvalidArgumentException('Ожидается список из 1–100 позиций.');
 $new=[];foreach($rows as $row){if(!is_array($row))throw new InvalidArgumentException('Некорректная позиция.');$qty=$row['quantity']??1;if(!is_int($qty)||$qty<1||$qty>100||count($db['spools'])+count($new)+$qty>1000)throw new InvalidArgumentException('Некорректное количество катушек.');$v=workshopSpool($row,null);$v['batch']=$batch;for($i=0;$i<$qty;$i++)$new[bin2hex(random_bytes(16))]=$v;}
 $db['spools']+=$new;return $db;
}
function workshopJob(array &$db,array $in,array $farm,array $orders):array{
 $order=farmText($in,'order_id',32);$printer=farmText($in,'printer_id',32);
 if(!isset($orders[$order])||!isset($farm['printers'][$printer]))throw new InvalidArgumentException('Выберите существующий заказ и принтер.');
 $result=farmText($in,'result',20);if(!in_array($result,['success','failed'],true))throw new InvalidArgumentException('Выберите результат печати.');
 $part=farmText($in,'part',300);if($part==='')throw new InvalidArgumentException('Укажите деталь или изделие.');
 $hours=workshopNumber($in,'hours');if($hours<=0)throw new InvalidArgumentException('Укажите время печати больше нуля.');
 $date=farmDate($in,'date',false);$note=farmText($in,'note',2000);if($result==='failed'&&$note==='')throw new InvalidArgumentException('Укажите причину брака.');
 $energy=workshopNumber($in,'energy',true);$other=workshopNumber($in,'other_cost',true);
 $raw=$in['spool']??[];$grams=$in['grams']??[];
 if(!is_array($raw)||!is_array($grams)||!sloyIsList($raw)||!sloyIsList($grams)||count($raw)!==count($grams)||count($raw)>40)throw new InvalidArgumentException('Проверьте строки расхода.');
 $totals=[];foreach($raw as $i=>$sid){if(!is_string($sid)||!is_string($grams[$i]))throw new InvalidArgumentException('Проверьте расход.');if($sid===''&&$grams[$i]==='')continue;if(!isset($db['spools'][$sid]))throw new InvalidArgumentException('Выберите катушку.');$n=farmDecimal($grams[$i]);if($n<=0)throw new InvalidArgumentException('Укажите расход больше нуля.');$totals[$sid]=($totals[$sid]??0)+$n;}
 // No partial stock write: validate all rows before deducting.
 $usage=[];foreach($totals as $sid=>$n){$s=$db['spools'][$sid];if($s['remaining']===null)throw new InvalidArgumentException('Сначала уточните остаток: '.workshopSpoolName($s));if($n>$s['remaining'])throw new InvalidArgumentException('Недостаточно материала: '.workshopSpoolName($s));$cost=$s['price']===null?null:(int)round($s['price']*($n/100000));$usage[$sid]=['grams'=>$n,'cost'=>$cost,'name'=>workshopSpoolName($s)];}
 foreach($totals as $sid=>$n)$db['spools'][$sid]['remaining']-=$n;
 return ['order'=>$order,'printer'=>$printer,'part'=>$part,'hours'=>$hours,'date'=>$date,'result'=>$result,'note'=>$note,'energy'=>$energy,'other'=>$other,'usage'=>$usage,'void'=>false];
}
function workshopJobCost(array $j):array{
 $plastic=0;$energy=$j['energy']??0;$other=$j['other']??0;$cost=$energy+$other;$known=$j['energy']!==null&&$j['other']!==null&&count($j['usage'])>0;$grams=0;
 foreach($j['usage'] as $u){$cost+=$u['cost']??0;$plastic+=$u['cost']??0;$grams+=$u['grams'];if($u['cost']===null)$known=false;}
 return ['cost'=>$cost,'grams'=>$grams,'known'=>$known,'plastic'=>$plastic,'energy'=>$energy,'other'=>$other];
}
// A catalogue is a read-only projection of orders plus optional independent model edits.
function workshopCatalog(array $db,array $orders):array{
 $models=$db['models']??[];$sourceMap=[];
 foreach($models as $key=>&$m){$m['source_orders']=[];$src=$m['source_order']??'';if(isset($orders[$src])&&!isset($sourceMap[$src]))$sourceMap[$src]=$key;}unset($m);
 // Materialize original order identities before attaching repeats.
 foreach($orders as $oid=>$o){
  if(isset($sourceMap[$oid]))continue;
  $ref=$o['model_source']??'';
  if(sloyId($ref)&&($ref!==$oid)&&(isset($models[$ref])||isset($orders[$ref])))continue;
  if(!isset($models[$oid])){
   $materials=[];foreach($o['materials']??[] as $r){$label=trim(($r['type']??'').' '.($r['color']??''));if($label!=='')$materials[]=$label;}
   $models[$oid]=['name'=>$o['title'],'material'=>$materials?implode(', ',array_unique($materials)):($o['material']??''),'description'=>$o['brief']??'','settings'=>'','price'=>farmQuote($o),'files'=>[],'source_order'=>$oid,'source_orders'=>[]];
  }
  $sourceMap[$oid]=$oid;
 }
 foreach($orders as $oid=>$o){
  $ref=$o['model_source']??'';$mid=$sourceMap[$oid]??($sourceMap[$ref]??$ref);
  if(!isset($models[$mid])){ // Broken legacy reference: never hide an actual order.
   $mid=$oid;$models[$mid]=['name'=>$o['title'],'material'=>$o['material']??'','description'=>$o['brief']??'','settings'=>'','price'=>farmQuote($o),'files'=>[],'source_order'=>$oid,'source_orders'=>[]];
  }
  $models[$mid]['source_orders'][]=$oid;
  $seen=[];foreach($models[$mid]['files']??[] as $f)$seen[$f['id']]=true;
  foreach($o['files']??[] as $f){if(!sloyId($f['id']??null)||isset($seen[$f['id']]))continue;$f['shared']=false;$f['version']='Из заказа';$f['active']=true;$models[$mid]['files'][]=$f;$seen[$f['id']]=true;}
 }
 return $models;
}
function workshopModelForOrder(array $catalog,string $oid):string{foreach($catalog as $id=>$m)if(in_array($oid,$m['source_orders']??[],true))return $id;return $oid;}
function workshopStoredModel(array $m):array{unset($m['source_orders']);return $m;}
function workshopModel(array $in,?array $old,array $orders):array{
 $v=[];foreach(['name'=>600,'material'=>500,'description'=>12000,'settings'=>6000] as $k=>$max)$v[$k]=farmText($in,$k,$max);
 if($v['name']==='')throw new InvalidArgumentException('Укажите название модели.');
 $v['price']=workshopNumber($in,'price',true);$v['files']=$old['files']??[];
 $source=$old['source_order']??farmText($in,'source_order',32);
 if($source!==''){if(!$old&&!isset($orders[$source]))throw new InvalidArgumentException('Заказ не найден.');$v['source_order']=$source;}
 return $v;
}
function workshopChange(array $db,array $in,array $farm,array $orders):array{
 if((string)$db['revision']!==farmText($in,'revision',20))throw new InvalidArgumentException('Данные изменились. Обновите страницу.');
 $op=farmText($in,'sloy_op',40);$id=farmText($in,'item_id',32);
 if($op==='spool_save'){
  if($id!==''&&!isset($db['spools'][$id]))throw new InvalidArgumentException('Катушка не найдена.');
  if($id===''){if(count($db['spools'])>=1000)throw new InvalidArgumentException('Лимит катушек.');$id=bin2hex(random_bytes(16));}
  $old=$db['spools'][$id]??null;$v=workshopSpool($in,$old);
  if($old&&$old['remaining']!==$v['remaining'])$db['adjustments'][]=['spool'=>$id,'delta'=>($v['remaining']===null||$old['remaining']===null?null:$v['remaining']-$old['remaining']),'date'=>gmdate('c')];
  $db['spools'][$id]=$v;
 }elseif($op==='spool_import'){
  $db=workshopImport($db,$in);
 }elseif($op==='job_add'){
  if(count($db['jobs'])>=20000)throw new InvalidArgumentException('Лимит записей печати.');
  $j=workshopJob($db,$in,$farm,$orders);$db['jobs'][bin2hex(random_bytes(16))]=$j;
 }elseif($op==='job_void'){
  if(!isset($db['jobs'][$id])||$db['jobs'][$id]['void']||$db['jobs'][$id]['order']!==farmText($in,'order_id',32))throw new InvalidArgumentException('Запись не найдена или уже отменена.');
  foreach($db['jobs'][$id]['usage'] as $sid=>$u)if($db['spools'][$sid]['remaining']===null||($db['spools'][$sid]['weight']!==null&&$db['spools'][$sid]['remaining']+$u['grams']>$db['spools'][$sid]['weight']))throw new InvalidArgumentException('Возврат превышает ёмкость катушки. Сверьте её остаток перед отменой записи.');
  foreach($db['jobs'][$id]['usage'] as $sid=>$u)$db['spools'][$sid]['remaining']+=$u['grams'];
  $db['jobs'][$id]['void']=true;$db['jobs'][$id]['voided']=gmdate('c');
 }elseif($op==='model_save'){
  $catalog=workshopCatalog($db,$orders);$source=farmText($in,'source_order',32);
  if($id===''&&$source!==''){if(!isset($orders[$source]))throw new InvalidArgumentException('Заказ не найден.');$id=workshopModelForOrder($catalog,$source);}
  if($id!==''&&!isset($catalog[$id]))throw new InvalidArgumentException('Модель не найдена.');
  if($id===''){if(count($db['models'])>=1000)throw new InvalidArgumentException('Лимит моделей.');$id=bin2hex(random_bytes(16));}
  $db['models'][$id]=workshopModel($in,$catalog[$id]??null,$orders);
 }elseif($op==='model_toggle'){
  $fid=farmText($in,'file_id',32);$catalog=workshopCatalog($db,$orders);if(!isset($catalog[$id]))throw new InvalidArgumentException('Модель не найдена.');$model=$catalog[$id];
  $found=false;foreach($model['files'] as &$f)if($f['id']===$fid){$f['active']=empty($f['active']);$found=true;break;}unset($f);if(!$found)throw new InvalidArgumentException('Файл не найден.');
  $db['models'][$id]=workshopStoredModel($model);
 }else throw new InvalidArgumentException('Неизвестное действие.');
 $db['revision']++;return $db;
}
function workshopOrderTotals(array $db,string $id):array{
 $r=['cost'=>0,'grams'=>0,'hours'=>0,'failedCost'=>0,'failedGrams'=>0,'count'=>0,'known'=>true];foreach($db['jobs'] as $j){if($j['void']||$j['order']!==$id)continue;$c=workshopJobCost($j);$r['cost']+=$c['cost'];$r['grams']+=$c['grams'];$r['hours']+=$j['hours'];$r['count']++;$r['known']=$r['known']&&$c['known'];if($j['result']==='failed'){$r['failedCost']+=$c['cost'];$r['failedGrams']+=$c['grams'];}}
 return $r;
}
function workshopStatistics(array $db,array $farm,array $orders,string $month):array{
 $r=['jobs'=>0,'failed'=>0,'hours'=>0,'grams'=>0,'cost'=>0,'failedCost'=>0,'plastic'=>0,'energy'=>0,'other'=>0,'unknown'=>0,'orders'=>0,'quoted'=>0,'received'=>0,'own'=>0,'unrecorded'=>0,'cohortCost'=>0,'cohortUnknown'=>0,'delegatePaid'=>0,'byPrinter'=>[]];
 foreach($db['jobs'] as $j){if($j['void']||($month!==''&&substr($j['date'],0,7)!==$month))continue;$c=workshopJobCost($j);$r['jobs']++;$r['hours']+=$j['hours'];$r['grams']+=$c['grams'];$r['cost']+=$c['cost'];foreach(['plastic','energy','other'] as $k)$r[$k]+=$c[$k];if(!$c['known'])$r['unknown']++;if($j['result']==='failed'){$r['failed']++;$r['failedCost']+=$c['cost'];}$r['byPrinter'][$j['printer']]=($r['byPrinter'][$j['printer']]??0)+$j['hours'];}
 foreach($orders as $id=>$o){if($month!==''&&substr($o['created']??'',0,7)!==$month)continue;$r['orders']++;$r['quoted']+=farmQuote($o)??0;$a=$farm['allocations'][$id]??null;if(!$a)$r['unrecorded']++;else{$r['received']+=$a['revenue'];$share=($o['shareMode']??'')==='split'?(int)($o['ownerShare']??50):100;$r['own']+=(int)round($a['revenue']*max(0,min(100,$share))/100);}$r['delegatePaid']+=sloyDelegationTotals($o)['paid'];$t=workshopOrderTotals($db,$id);$r['cohortCost']+=$t['cost'];if(!$t['count']||!$t['known'])$r['cohortUnknown']++;}
 return $r;
}
function workshopModelFiles(array $model):array{
 $files=[];foreach($model['files']??[] as $f)if(!empty($f['active'])){$f['shared']=false;$files[]=$f;}return $files;
}
function workshopUpload(string $root,array $in):void{
 $p=workshopPath($root);$up=$_FILES['model_attachment']??null;if(!$up||($up['error']??-1)!==UPLOAD_ERR_OK||!is_uploaded_file($up['tmp_name'])||$up['size']<=0||$up['size']>52428800)throw new InvalidArgumentException('Не удалось загрузить файл, максимум 50 МБ.');
 $name=preg_replace('/[\x00-\x1f\x7f]/u','',basename(str_replace(chr(92),'/',$up['name'])));$ext=strtolower(pathinfo($name,PATHINFO_EXTENSION));if(!in_array($ext,['jpg','jpeg','png','webp','heic','stl','3mf','step','stp','f3d','f3z','blend','obj','igs','iges','sldprt','pdf','zip','txt','gcode'],true)||strlen($name)>240)throw new InvalidArgumentException('Неподдерживаемый тип файла.');
 $id=farmText($in,'item_id',32);$version=farmText($in,'version',100)?:'1';
 locked($root.'/upload-quota',function()use($root,$p,$up,$name,$id,$version,$in){$sum=0;foreach(glob($root.'/file-*')?:[] as $f)if(is_file($f))$sum+=filesize($f);if($sum+$up['size']>536870912)throw new InvalidArgumentException('Достигнут общий лимит файлов 512 МБ.');
  locked($p,function()use($root,$p,$up,$name,$id,$version,$in){$db=workshopRead($root);$catalog=workshopCatalog($db,farmOrders($root));if((string)$db['revision']!==farmText($in,'revision',20)||!isset($catalog[$id]))throw new InvalidArgumentException('Модель изменилась, обновите страницу.');$db['models'][$id]=workshopStoredModel($catalog[$id]);if(count($db['models'][$id]['files'])>=100)throw new InvalidArgumentException('Лимит 100 файлов модели.');
   $fid=bin2hex(random_bytes(16));$dest=$root.'/file-'.$fid;if(!move_uploaded_file($up['tmp_name'],$dest))throw new RuntimeException('Upload failed');chmod($dest,0600);
   try{$db['models'][$id]['files'][]=['id'=>$fid,'name'=>$name,'size'=>(int)$up['size'],'kind'=>'Модель','shared'=>false,'created'=>gmdate('c'),'version'=>$version,'active'=>true];$db['revision']++;writej($p,$db);}catch(Throwable $e){unlink($dest);throw $e;}
  });
 });
}
function workshopController(string $root,string $view):void{
 $p=workshopPath($root);$db=workshopRead($root);$farm=farmLedger($root);$orders=farmOrders($root);$id=$_GET['item']??'';if(!is_string($id)||($id!==''&&$id!=='new'&&!sloyId($id)))fail(404,'Not found');
 if(isset($_GET['model_file'])&&$view==='models'){
  $fid=$_GET['model_file'];$catalog=workshopCatalog($db,$orders);if(!sloyId($fid)||!isset($catalog[$id]))fail(404,'Not found');foreach($catalog[$id]['files'] as $f)if($f['id']===$fid){$file=$root.'/file-'.$fid;if(!is_file($file)||is_link($file))fail(404,'Not found');session_write_close();header('Content-Type: application/octet-stream');header('Content-Disposition: attachment; filename="download"; filename*=UTF-8'.chr(39).chr(39).rawurlencode($f['name']));header('Content-Length: '.filesize($file));readfile($file);exit;}fail(404,'Not found');
 }
 $error='';if($_SERVER['REQUEST_METHOD']==='POST'){checkcsrf($_POST['sloy_csrf']??null);try{
  $op=farmText($_POST,'sloy_op',40);
  if($op==='model_upload')workshopUpload($root,$_POST);else locked($p,function()use($root,$p){$current=workshopRead($root);$next=workshopChange($current,$_POST,farmLedger($root),farmOrders($root));writej($p,$next);});
  $url=in_array($op,['job_add','job_void'],true)?sloyUrl(farmText($_POST,'order_id',32)):workshopUrl($view,$id==='new'?'':$id);
  header('Location: '.$url.'&saved=1',true,303);exit;
 }catch(InvalidArgumentException $e){$error='<p class="error">'.e($e->getMessage()).'</p>';$db=workshopRead($root);}}
 $body=sloyTabs().(isset($_GET['saved'])?'<p class="notice">Изменения сохранены.</p>':'').$error;
 if($view==='stock')$body.=workshopStockView($db,$id);
 elseif($view==='models')$body.=workshopModelsView($db,$orders,$id);
 elseif($view==='stats')$body.=workshopStatsView($db,$farm,$orders);
 elseif($view==='printlog'){if(!isset($orders[$id]))fail(404,'Order not found');$body.='<a href="'.e(sloyUrl($id)).'">← К заказу</a><h1>'.e($orders[$id]['title']).'</h1>'.workshopJournalView($db,$farm,$orders[$id],true);}
 else fail(404,'Not found');sloyPage($body);
}
