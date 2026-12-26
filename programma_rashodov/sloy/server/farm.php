<?php
// Owner-only farm ledger. Monetary values are integer kopecks in storage.
function farmUrl(string $printer='',string $order=''):string{
 return '/finance/?sloy=1&view=farm'.($printer!==''?'&printer='.rawurlencode($printer):'').($order!==''?'&allocation='.rawurlencode($order):'');
}
function farmEmpty():array{return ['revision'=>0,'printers'=>[],'events'=>[],'allocations'=>[]];}
function farmText(array $input,string $key,int $max=1000):string{
 $v=$input[$key]??'';if(!is_string($v)||strlen($v)>$max)throw new InvalidArgumentException('Проверьте поле: '.$key);return trim($v);
}
function farmDecimal($value,int $scale=2,bool $optional=false):?int{
 if(!is_string($value)&&!is_int($value)&&!is_float($value))throw new InvalidArgumentException('Некорректное число.');
 $v=trim((string)$value);if($optional&&$v==='')return null;
 if(!preg_match('/\A\d{1,9}(?:[.,]\d{1,2})?\z/D',$v))throw new InvalidArgumentException('Укажите неотрицательное число (до двух знаков после запятой).');
 $n=explode('.',str_replace(',','.',$v));$whole=(int)$n[0];$fraction=(int)str_pad($n[1]??'',2,'0');
 return $whole*100+$fraction;
}
function farmNumber(?int $value):string{return $value===null?'':number_format($value/100,2,'.','');}
function farmDate(array $input,string $key,bool $optional=true):string{
 $v=farmText($input,$key,10);if($v===''&&$optional)return '';
 $date=DateTimeImmutable::createFromFormat('!Y-m-d',$v);
 if(!$date||$date->format('Y-m-d')!==$v)throw new InvalidArgumentException('Укажите корректную дату.');
 return $v;
}
function farmStatuses():array{return ['active'=>'Работает','idle'=>'Простаивает','service'=>'На обслуживании','broken'=>'Неисправен','archived'=>'В архиве'];}
function farmPrinter(array $input,string $id):array{
 $v=['id'=>$id];foreach(['name'=>200,'model'=>240,'serial'=>200,'location'=>500,'seller'=>500,'purchase_note'=>500,'condition'=>500,'description'=>12000,'loan_note'=>1000] as $k=>$max)$v[$k]=farmText($input,$k,$max);
 if($v['name']===''||$v['model']==='')throw new InvalidArgumentException('Укажите название и модель.');
 $v['status']=farmText($input,'status',40)?:'active';if(!isset(farmStatuses()[$v['status']]))throw new InvalidArgumentException('Неизвестный статус.');
 $v['funding']=farmText($input,'funding',20)?:'own';if(!in_array($v['funding'],['own','credit','mixed'],true))throw new InvalidArgumentException('Неизвестный источник средств.');
 $v['purchase_date']=farmDate($input,'purchase_date');$v['loan_start']=farmDate($input,'loan_start');
 foreach(['purchase','capital','recovered','initial_hours','loan_amount','loan_total','loan_monthly','loan_paid_before'] as $k)$v[$k]=farmDecimal($input[$k]??'',2,true);
 $months=farmText($input,'loan_months',4);if($months!==''&&(!ctype_digit($months)||(int)$months<1||(int)$months>600))throw new InvalidArgumentException('Некорректный срок кредита.');
 $v['loan_months']=$months===''?null:(int)$months;
 if($v['loan_amount']!==null&&$v['loan_total']!==null&&$v['loan_total']<$v['loan_amount'])throw new InvalidArgumentException('Сумма по договору не может быть меньше суммы кредита.');
 return $v;
}
function farmTotals(array $db,string $id):array{
 $p=$db['printers'][$id];$invested=$p['purchase']===null?null:$p['purchase']+($p['capital']??0);
 $recovered=$p['recovered']??0;$hours=$p['initial_hours'];$loggedHours=$db['workshopHours'][$id]??0;$paid=$p['loan_paid_before']??0;$maintenance=0;$orders=0;
 foreach($db['allocations'] as $a){$n=$a['shares'][$id]??0;if($n>0){$recovered+=$n;$orders++;}}
 foreach($db['events'] as $event){if($event['printer']!==$id)continue;if($event['type']==='hours')$loggedHours+=$event['amount'];elseif($event['type']==='payment')$paid+=$event['amount'];elseif($event['type']==='maintenance')$maintenance+=$event['amount'];}
 return ['invested'=>$invested,'recovered'=>$recovered,'remaining'=>$invested===null?null:max(0,$invested-$recovered),'percent'=>$invested!==null&&$invested>0?min(100,100*$recovered/$invested):null,'hours'=>$hours===null?null:$hours+$loggedHours,'loggedHours'=>$loggedHours,'paid'=>$paid,'loanRemaining'=>$p['loan_total']===null?null:max(0,$p['loan_total']-$paid),'maintenance'=>$maintenance,'orders'=>$orders];
}
function farmAllocation(array $db,array $input,array $order):array{
 if(($order['status']??'')!=='done')throw new InvalidArgumentException('Распределять можно прибыль только завершённого заказа.');
 $revenue=farmDecimal($input['revenue']??'');$cost=farmDecimal($input['cost']??'');
 $profit=$revenue-$cost;$available=max(0,$profit);$mode=farmText($input,'mode',20);
 if(!in_array($mode,['rub','percent'],true))throw new InvalidArgumentException('Выберите способ распределения.');
 $raw=$input['shares']??[];if(!is_array($raw))throw new InvalidArgumentException('Проверьте распределение.');
 $shares=[];$total=0;$sum=0;
 foreach($raw as $id=>$v){
  if(!is_string($id)||!isset($db['printers'][$id]))throw new InvalidArgumentException('Неизвестный принтер.');
  $n=farmDecimal($v,2,true)??0;$sum+=$n;
  if($mode==='percent'&&$sum>10000)throw new InvalidArgumentException('Сумма долей не может быть больше 100%.');
  $amount=$mode==='percent'?intdiv($available*$n,10000):$n;
  if($amount>0)$shares[$id]=$amount;$total+=$amount;
 }
 if($total>$available)throw new InvalidArgumentException('Распределение превышает фактическую прибыль заказа.');
 return ['order'=>$order['id'],'title'=>$order['title'],'revenue'=>$revenue,'cost'=>$cost,'shares'=>$shares,'updated'=>gmdate('c')];
}
// Cash received and explicitly earmarked for equipment, not estimated profit.
function farmPayment(array $db,array $input,array $order):array{
 $received=farmDecimal($input['revenue']??'');
 $raw=$input['shares']??[];if(!is_array($raw))throw new InvalidArgumentException('Проверьте суммы для принтеров.');
 $shares=[];$total=0;
 foreach($raw as $id=>$value){
  if(!is_string($id)||!isset($db['printers'][$id]))throw new InvalidArgumentException('Неизвестный принтер.');
  $amount=farmDecimal($value,2,true)??0;if($amount>0)$shares[$id]=$amount;$total+=$amount;
 }
 if($total>$received)throw new InvalidArgumentException('На принтеры нельзя направить больше фактически полученной оплаты.');
 $old=$db['allocations'][$order['id']]??[];
 return array_merge($old,['order'=>$order['id'],'title'=>$order['title'],'revenue'=>$received,'shares'=>$shares,'basis'=>'cash','updated'=>gmdate('c')]);
}
function farmQuote(array $order):?int{
 $value=$order['quote']??'';return is_numeric($value)&&is_finite((float)$value)&&(float)$value>=0?(int)round((float)$value*100):null;
}
function farmPaymentInfo(array $db,array $order):array{
 $a=$db['allocations'][$order['id']??'']??null;$quote=farmQuote($order);
 $paid=$a===null?null:(int)$a['revenue'];
 return ['paid'=>$paid,'due'=>$quote===null||$paid===null?null:max(0,$quote-$paid),'over'=>$quote===null||$paid===null?0:max(0,$paid-$quote),'allocated'=>$a===null?0:array_sum($a['shares']??[])];
}
function farmLedger(string $root):array{
 $path=$root.'/farm.json';if(is_link($path)||is_link($path.'.lock'))throw new RuntimeException('Unsafe farm storage');
 $db=readj($path,farmEmpty());$db['workshopHours']=[];foreach(workshopRead($root)['jobs'] as $j)if(!$j['void'])$db['workshopHours'][$j['printer']]=($db['workshopHours'][$j['printer']]??0)+$j['hours'];return $db;
}
function farmEvent(array $input,string $printer):array{
 $type=farmText($input,'type',30);
 if(!in_array($type,['hours','payment','maintenance'],true))throw new InvalidArgumentException('Неизвестный тип записи.');
 $amount=farmDecimal($input['amount']??'',2,$type==='maintenance')??0;
 if($type!=='maintenance'&&$amount<=0)throw new InvalidArgumentException('Укажите значение больше нуля.');
 $note=farmText($input,'note',2000);if($type==='maintenance'&&$note==='')throw new InvalidArgumentException('Опишите обслуживание.');
 return ['printer'=>$printer,'type'=>$type,'amount'=>$amount,'date'=>farmDate($input,'date',false),'note'=>$note];
}
function farmReadImport(string $raw):array{
 if(strlen($raw)>100000)throw new InvalidArgumentException('Слишком большой импорт.');
 try{$rows=json_decode($raw,true,32,JSON_THROW_ON_ERROR);}catch(JsonException $ex){throw new InvalidArgumentException('Некорректный JSON.');}
 if(!is_array($rows)||!sloyIsList($rows)||!count($rows)||count($rows)>100)throw new InvalidArgumentException('Ожидается список принтеров (1–100).');
 $result=[];foreach($rows as $row){if(!is_array($row))throw new InvalidArgumentException('Некорректная карточка.');$id=bin2hex(random_bytes(16));$result[$id]=farmPrinter($row,$id);}
 return $result;
}
function farmOrders(string $root):array{
 $out=[];foreach(glob($root.'/order-*.json')?:[] as $path){if(is_link($path))continue;$r=readj($path);if(is_array($r)&&sloyId($r['id']??null))$out[$r['id']]=$r;}
 return $out;
}
function farmChange(array $db,array $input,array $orders):array{
 if((string)$db['revision']!==farmText($input,'revision',20))throw new InvalidArgumentException('Данные изменились в другой вкладке. Обновите страницу.');
 $op=farmText($input,'sloy_op',40);$id=farmText($input,'printer_id',32);
 if($op==='farm_save'){
  if($id===''){if(count($db['printers'])>=100)throw new InvalidArgumentException('Лимит 100 принтеров.');$id=bin2hex(random_bytes(16));}
  elseif(!isset($db['printers'][$id]))throw new InvalidArgumentException('Принтер не найден.');
  $db['printers'][$id]=farmPrinter($input,$id);
 }elseif($op==='farm_import'){
  if($db['printers'])throw new InvalidArgumentException('Начальный импорт доступен только для пустой фермы.');
  $db['printers']=farmReadImport(farmText($input,'import',100000));
 }elseif($op==='farm_event'){
  if(!isset($db['printers'][$id]))throw new InvalidArgumentException('Принтер не найден.');
  if(count($db['events'])>=10000)throw new InvalidArgumentException('Лимит записей.');
  $db['events'][bin2hex(random_bytes(16))]=farmEvent($input,$id);
 }elseif($op==='farm_remove_event'){
  $eid=farmText($input,'event_id',32);if(!isset($db['events'][$eid])||$db['events'][$eid]['printer']!==$id)throw new InvalidArgumentException('Запись не найдена.');
  unset($db['events'][$eid]);
 }elseif(in_array($op,['farm_alloc','farm_payment'],true)){
  $oid=farmText($input,'order_id',32);if(!isset($orders[$oid]))throw new InvalidArgumentException('Заказ не найден.');
  if(!isset($db['allocations'][$oid])&&count($db['allocations'])>=10000)throw new InvalidArgumentException('Лимит распределений.');
  $db['allocations'][$oid]=$op==='farm_payment'?farmPayment($db,$input,$orders[$oid]):farmAllocation($db,$input,$orders[$oid]);
 }else throw new InvalidArgumentException('Неизвестное действие.');
 $db['revision']++;
 return $db;
}
function sloyFarm(string $root):void{
 $path=$root.'/farm.json';if(is_link($path)||is_link($path.'.lock'))throw new RuntimeException('Unsafe farm storage');
 $orders=farmOrders($root);$error='';$db=farmLedger($root);
 if($_SERVER['REQUEST_METHOD']==='POST'){
  checkcsrf($_POST['sloy_csrf']??null);
  try{
   $input=$_POST;
   if(($input['sloy_op']??'')==='farm_import'&&isset($_FILES['import_file'])&&($_FILES['import_file']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){
    $up=$_FILES['import_file'];if(($up['error']??-1)!==UPLOAD_ERR_OK||($up['size']??0)>100000||!is_uploaded_file($up['tmp_name']))throw new InvalidArgumentException('Не удалось загрузить JSON (максимум 100 КБ).');
    if(trim((string)($input['import']??''))!=='')throw new InvalidArgumentException('Выберите один способ импорта.');
    $input['import']=file_get_contents($up['tmp_name']);if(!is_string($input['import']))throw new InvalidArgumentException('Не удалось прочитать файл.');
   }
   locked($path,function()use($path,$root,$input){$current=readj($path,farmEmpty());$next=farmChange($current,$input,farmOrders($root));writej($path,$next);});
   $printer=farmText($_POST,'printer_id',32);$order=farmText($_POST,'order_id',32);
   header('Location: '.(($input['sloy_op']??'')==='farm_payment'?sloyUrl($order):farmUrl($printer,$order)).'&saved=1',true,303);exit;
  }catch(InvalidArgumentException $ex){$error='<p class="error">'.e($ex->getMessage()).'</p>';$db=readj($path,farmEmpty());}
 }
 $printer=$_GET['printer']??'';$order=$_GET['allocation']??'';
 if(!is_string($printer)||!is_string($order)||($printer!==''&&$printer!=='new'&&!isset($db['printers'][$printer]))||($order!==''&&!isset($orders[$order])))fail(404,'Farm item not found');
 sloyPage(sloyTabs('farm').(isset($_GET['saved'])?'<p class="notice">Изменения сохранены.</p>':'').$error.farmView($db,$orders,$printer,$order));
}

