<?php
/* Sloy CRM: deliberately isolated from personal-finance state.json. */
function sloyEsc($v):string{return e(is_scalar($v)?$v:'');}
function sloyId($x):bool{return is_string($x)&&preg_match('/\A[a-f0-9]{32}\z/D',$x)===1;}
function sloyText(string $key,int $max=1000):string{$v=$_POST[$key]??'';if(!is_string($v)||strlen($v)>$max)throw new InvalidArgumentException('Проверьте поле: '.$key);return trim($v);}
function sloyNumber(string $key,float $max=1000000000):string{$v=sloyText($key,32);if($v==='')return '';if(!is_numeric($v)||!is_finite((float)$v)||(float)$v<0||(float)$v>$max)throw new InvalidArgumentException('Недопустимое число: '.$key);return $v;}
function sloyUrl(string $id='',string $owner=''):string{return '/finance/?sloy=1'.($owner!==''?'&owner='.rawurlencode($owner):'').($id!==''?'&order='.rawurlencode($id):'');}
function sloyRoot(string $private,string $owner,bool $create=false):string{if(!sloyId($owner))fail(404,'Not found');$dir=$private.'/user-'.$owner.'/sloy';if($create&&!is_dir($dir)&&!mkdir($dir,0700,true)&&!is_dir($dir))throw new RuntimeException('CRM directory unavailable');if(is_link($dir)||is_link(dirname($dir)))throw new RuntimeException('Unsafe CRM directory');return $dir;}
function sloyStatuses():array{return ['new'=>'Новая заявка','brief'=>'Уточнение ТЗ','quote'=>'Расчёт','agreed'=>'Согласован','modeling'=>'Моделирование','printing'=>'Печать','ready'=>'Готов к выдаче','done'=>'Завершён','cancelled'=>'Отменён'];}
function sloyModel():array{return ['unknown'=>'Не выяснено','ready'=>'Готовая модель, проверка','revise'=>'Доработка существующей модели','new'=>'Моделирование с нуля'];}

// A conversation belongs to one assignment, not simply to a partner's account.
// Legacy comments have no trustworthy assignment; keep them owner-only.
function sloyPartnerScope(array $x):string{
 return sloyId($x['partnerUid']??null)&&sloyId($x['partnerScope']??null)?$x['partnerScope']:'';
}
function sloySetPartner(array &$x,string $partnerUid):void{
 if(($x['partnerUid']??'')!==$partnerUid){
  foreach($x['files']??[] as $i=>$f)$x['files'][$i]['shared']=false;
  unset($x['partnerProgress'],$x['partnerScope']);
 }
 $x['partnerUid']=$partnerUid;
 if($partnerUid==='')unset($x['partnerScope']);
 elseif(sloyPartnerScope($x)==='')$x['partnerScope']=bin2hex(random_bytes(16));
}
function sloyVisibleComments(array $x,bool $partner=false):array{
 $comments=$x['comments']??[];
 if(!$partner)return $comments;
 $scope=sloyPartnerScope($x);
 if($scope==='')return [];
 return array_values(array_filter($comments,fn($c)=>($c['partnerScope']??null)===$scope));
}
function sloyAddComment(array &$x,bool $isOwn,string $text):void{
 if(count($x['comments']??[])>=500)throw new InvalidArgumentException('Достигнут лимит сообщений.');
 if(sloyId($x['partnerUid']??null))sloySetPartner($x,$x['partnerUid']);
 $comment=['who'=>$isOwn?'Владелец':'Партнёр','text'=>$text,'date'=>gmdate('Y-m-d H:i').' UTC'];
 $scope=sloyPartnerScope($x);
 if($scope!=='')$comment['partnerScope']=$scope;
 $x['comments'][]=$comment;
}

function sloyMaterialTypes():array{return ['Не определён'=>'Не определён','PLA'=>'PLA','PLA+'=>'PLA+','PETG'=>'PETG','ABS'=>'ABS','ASA'=>'ASA','TPU'=>'TPU','Другое'=>'Другое'];}
function sloyMaterialRows(array $post):array{
 $fields=['type','color','grams','kg','waste'];$columns=[];
 foreach($fields as $key){$col=$post['material_'.$key]??[];if(!is_array($col)||!sloyIsList($col)||count($col)>40)throw new InvalidArgumentException('Проверьте строки материалов (до 40).');$columns[$key]=$col;}
 $count=count($columns['type']);foreach($columns as $col)if(count($col)!==$count)throw new InvalidArgumentException('Строки материалов не совпадают.');
 $rows=[];for($i=0;$i<$count;$i++){$row=[];foreach($fields as $key){$value=$columns[$key][$i];if(!is_string($value)||strlen($value)>($key==='color'?500:100))throw new InvalidArgumentException('Проверьте поле материала.');$row[$key]=trim($value);}
 if(!array_key_exists($row['type'],sloyMaterialTypes()))throw new InvalidArgumentException('Выберите тип материала.');
 foreach(['grams','kg','waste'] as $key){$v=$row[$key];if($v!==''&&(!is_numeric($v)||!is_finite((float)$v)||(float)$v<0||(float)$v>1000000000))throw new InvalidArgumentException('Проверьте расход и цену материала.');}
 if($row['type']==='Не определён'&&$row['color']===''&&$row['grams']===''&&$row['kg']===''&&$row['waste']==='')continue;
 $rows[]=$row;}
 return $rows;
}
function sloyApplyMaterials(array &$x,array $rows):void{
 $x['materials']=$rows;$x['material']=implode(', ',array_unique(array_column($rows,'type')));$x['colors']=implode(', ',array_unique(array_filter(array_column($rows,'color'),fn($v)=>$v!=='')));
 $x['colorsCount']=(string)count(array_unique(array_filter(array_column($rows,'color'),fn($v)=>$v!=='')));
 // Legacy fields are summaries only for structured orders; no guessed blended price.
 $x['grams']=$rows&&count(array_filter($rows,fn($r)=>$r['grams']===''))===0?(string)array_sum(array_column($rows,'grams')):'';
 $x['kg']='';$x['waste']='';
}
function sloyOrderPrice(array $x):string{
 return ($x['quote']??'')!==''?number_format((float)$x['quote'],2,',',' ').' ₽':'Цена не согласована';
}

// Allocation of the customer's agreed price is an internal agreement, not a payment.
function sloyApplyOrderShare(array &$x,array $post):void{
 if(!array_key_exists('shareMode',$post)&&!array_key_exists('ownerShare',$post))return;
 $mode=$post['shareMode']??null;$rate=$post['ownerShare']??null;
 if(!is_string($mode)||!in_array($mode,['unset','solo','split'],true)||!is_string($rate)||!preg_match('/\A(?:100|[1-9]?[0-9])\z/D',$rate))throw new InvalidArgumentException('Проверьте распределение выручки (от 0 до 100 %).');
 $x['shareMode']=$mode;$x['ownerShare']=$rate;
}

// The hosting runtime may be PHP 8.0, before the built-in array_is_list.
function sloyIsList(array $v):bool{$i=0;foreach($v as $k=>$unused)if($k!==$i++)return false;return true;}

// Collection date is separate from manufacturing deadline. Parts are per assembly.
function sloyOrderExtras(array &$x,array $post):void{
 foreach(['pickup_date'=>10,'pickup_note'=>1000,'model_changes'=>10000] as $key=>$max){
  if(!array_key_exists($key,$post))continue;
  $v=$post[$key];if(!is_string($v)||strlen($v)>$max)throw new InvalidArgumentException('Проверьте поле: '.$key);
  $v=trim($v);
  if($key==='pickup_date'&&$v!==''){$d=DateTimeImmutable::createFromFormat('!Y-m-d',$v);if(!$d||$d->format('Y-m-d')!==$v)throw new InvalidArgumentException('Укажите корректную дату получения.');}
  $x[$key]=$v;
 }
 if(!array_key_exists('parts_mode',$post))return;
 if($post['parts_mode']!=='rows')throw new InvalidArgumentException('Проверьте детали заказа.');
 $limits=['name'=>300,'qty'=>12,'material'=>500,'spec'=>4000,'changes'=>6000];$columns=[];
 foreach($limits as $key=>$max){$col=$post['part_'.$key]??[];if(!is_array($col)||!sloyIsList($col)||count($col)>60)throw new InvalidArgumentException('Проверьте список деталей (до 60).');$columns[$key]=$col;}
 $count=count($columns['name']);foreach($columns as $col)if(count($col)!==$count)throw new InvalidArgumentException('Поля деталей не совпадают.');
 $rows=[];for($i=0;$i<$count;$i++){
  $row=[];foreach($limits as $key=>$max){$v=$columns[$key][$i];if(!is_string($v)||strlen($v)>$max)throw new InvalidArgumentException('Проверьте данные детали.');$row[$key]=trim($v);}
  if(!array_filter($row,fn($v)=>$v!==''))continue;
  if($row['name']==='')throw new InvalidArgumentException('Укажите название детали.');
  if($row['qty']!==''&&(!ctype_digit($row['qty'])||(int)$row['qty']<1||(int)$row['qty']>1000000))throw new InvalidArgumentException('Количество деталей должно быть целым положительным числом.');
  $rows[]=$row;
 }
 $x['parts']=$rows;
}

// Existing orders already group by customer name. Keep that legacy identity until
// a stable explicit client ID is saved; profiles never require rewriting old orders.
function sloyClientId(array $order):string{
 return sloyId($order['clientId']??null)?$order['clientId']:substr(hash('sha256','sloy-client:'.trim((string)($order['customer']??''))),0,32);
}
function sloyClientUrl(string $id=''):string{return '/finance/?sloy=1&view=clients'.($id!==''?'&client='.rawurlencode($id):'');}
function sloyClientPath(string $root,string $id):string{
 if(!sloyId($id))fail(404,'Client not found');
 $p=$root.'/client-'.$id.'.json';if(is_link($p)||is_link($p.'.lock'))throw new RuntimeException('Unsafe client storage');return $p;
}
function sloyClientProfile(string $root,string $id):array{
 $v=readj(sloyClientPath($root,$id),[]);return is_array($v)?$v:[];
}
function sloyClients(string $root,array $orders):array{
 $groups=[];foreach($orders as $r){if(trim((string)($r['customer']??''))==='')continue;$id=sloyClientId($r);if(!isset($groups[$id])){$p=sloyClientProfile($root,$id);$groups[$id]=['profile'=>$p+['id'=>$id,'name'=>$r['customer'],'revision'=>0],'orders'=>[]];}$groups[$id]['orders'][]=$r;}
 return $groups;
}
function sloyResolveClient(string $root,array $old,string $name):string{
 if(($old['customer']??'')===$name)return sloyClientId($old);
 if(!empty($old['customer'])){$id=sloyClientId($old);if((sloyClientProfile($root,$id)['name']??'')===$name)return $id;}
 $matches=[];foreach(glob($root.'/client-*.json')?:[] as $path){if(is_link($path))continue;$id=substr(basename($path),7,-5);if(sloyId($id)&&(sloyClientProfile($root,$id)['name']??'')===$name)$matches[]=$id;}
 return count($matches)===1?$matches[0]:sloyClientId(['customer'=>$name]);
}
function sloyClientLink(string $value,string $kind):string{
 $value=trim($value);if($value==='')return '';
 if(preg_match('/[\x00-\x20\x7f]/',$value)||strpos($value,chr(92))!==false)throw new InvalidArgumentException('Укажите корректную ссылку.');
 if(strpos($value,'://')===false)$value='https://'.$value;
 $u=parse_url($value);$host=strtolower($u['host']??'');
 if(!is_array($u)||!in_array(strtolower($u['scheme']??''),['http','https'],true)||$host===''||isset($u['user'])||isset($u['pass'])||isset($u['port']))throw new InvalidArgumentException('Разрешены только обычные ссылки HTTP/HTTPS.');
 if($kind==='vk'&&!in_array($host,['vk.com','www.vk.com','m.vk.com','vk.ru','www.vk.ru'],true))throw new InvalidArgumentException('Укажите ссылку ВКонтакте.');
 if($kind==='telegram'&&!in_array($host,['t.me','telegram.me','www.t.me'],true))throw new InvalidArgumentException('Укажите ссылку Telegram.');
 if(!filter_var($value,FILTER_VALIDATE_URL))throw new InvalidArgumentException('Некорректная ссылка.');
 return $value;
}
function sloyClientInput(array $post):array{
 $p=[];foreach(['name'=>600,'phone'=>100,'vk'=>1000,'telegram'=>1000,'other'=>1000] as $key=>$max){$v=$post[$key]??'';if(!is_string($v)||strlen($v)>$max)throw new InvalidArgumentException('Проверьте контакты заказчика.');$p[$key]=trim($v);}
 if($p['name']==='')throw new InvalidArgumentException('Укажите имя заказчика.');
 if($p['phone']!==''&&(!preg_match('/\A[+0-9 ()-]+\z/D',$p['phone'])||strlen(preg_replace('/\D/','',$p['phone']))<3))throw new InvalidArgumentException('Укажите корректный телефон.');
 foreach(['vk','telegram','other'] as $key)$p[$key]=sloyClientLink($p[$key],$key);
 return $p;
}
