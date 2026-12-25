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
