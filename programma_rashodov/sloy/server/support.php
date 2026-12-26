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
