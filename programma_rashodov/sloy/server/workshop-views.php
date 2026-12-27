<?php
function workshopHeading(string $title,string $url,string $label):string{return '<div class="workshop-head"><h1>'.e($title).'</h1><a class="button pink" href="'.e($url).'">'.e($label).'</a></div>';}
function workshopForm(array $db,string $op,string $view,string $id='',string $item=''):string{return '<form method="post" action="'.e(workshopUrl($view,$id)).'">'.sloyHidden($op,(string)$db['revision']).'<input type="hidden" name="item_id" value="'.e($item).'">';}
// Display-only grouping: actual spool IDs and stock ledger are never changed.
function workshopColor(string $name):array{
 $palette=[
  ['~ч[её]рн|black|graphite|графит~iu','#20242b',0],
  ['~бел|white~iu','#ffffff',1],
  ['~серебр|silver~iu','#b8bec7',3],
  ['~сер[ыо]|gray|grey~iu','#838a92',2],
  ['~телес|beige|беж|skin~iu','#e9bc9c',4],
  ['~коричнев|brown~iu','#825338',5],
  ['~красн|red~iu','#d93040',6],
  ['~оранж|orange~iu','#f17b20',7],
  ['~золот|gold~iu','#d8a52c',8],
  ['~ж[её]лт|yellow~iu','#f3d13b',9],
  ['~салатов|lime~iu','#9cd948',10],
  ['~зел[её]н|green~iu','#29a35a',11],
  ['~бирюз|turquoise|teal~iu','#27b8b2',12],
  ['~голуб|light blue|cyan~iu','#61bde8',13],
  ['~син[ийе]|blue~iu','#2864cc',14],
  ['~фиолет|purple|violet~iu','#8452b5',15],
  ['~розов|pink~iu','#e98ab4',16],
  ['~медн|copper~iu','#b97448',17],
  ['~прозрач|transparent|clear~iu','#e6edf2',18]
 ];
 $hits=[];$rank=99;
 foreach(preg_split('~[,/;]+~u',$name)?:[] as $part){
  if(preg_match('~^\s*#([a-f0-9]{6})\s*$~i',$part,$m)){$hits[]='#'.$m[1];continue;}
  foreach($palette as [$pattern,$hex,$r])if(preg_match($pattern,$part)){$hits[]=$hex;$rank=min($rank,$r);break;}
 }
 $hits=array_values(array_unique($hits));$count=count($hits);
 if(!$count)return ['background'=>'repeating-linear-gradient(45deg,#e1e5eb 0 5px,#fafafa 5px 10px)','rank'=>99];
 if($count===1)return ['background'=>$hits[0],'rank'=>$rank];
 $stops=[];foreach($hits as $i=>$hex)$stops[]=$hex.' '.round(100*$i/$count,2).'% '.round(100*($i+1)/$count,2).'%';
 return ['background'=>'linear-gradient(135deg,'.implode(',',$stops).')','rank'=>50+$rank];
}
function workshopStockGroups(array $rows):array{
 $groups=[];
 foreach($rows as $id=>$v){
  $key=json_encode([$v['warehouse']??'',trim($v['material']),trim($v['brand']),trim($v['color'])],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
  if(!isset($groups[$key]))$groups[$key]=['warehouse'=>$v['warehouse']??'','material'=>$v['material'],'brand'=>$v['brand'],'color'=>$v['color'],'swatch'=>workshopColor($v['color']),'items'=>[],'grams'=>0,'known'=>0,'unknown'=>0,'full'=>0,'low'=>0,'prices'=>[],'purchase'=>0,'purchaseKnown'=>0];
  $g=&$groups[$key];$g['items'][$id]=$v;
  if($v['remaining']===null)$g['unknown']++;else{$g['known']++;$g['grams']+=$v['remaining'];if($v['weight']!==null&&$v['weight']===$v['remaining'])$g['full']++;if($v['remaining']<=$v['minimum'])$g['low']++;}
  $g['prices'][$v['price']===null?'unknown':(string)$v['price']]=$v['price'];
  $purchase=$v['purchase']??($v['price']!==null&&$v['weight']!==null?(int)round($v['price']*$v['weight']/100000):null);
  if($purchase!==null){$g['purchase']+=$purchase;$g['purchaseKnown']++;}unset($g);
 }
 $groups=array_values($groups);$warehouses=['home'=>0,'work'=>1,''=>2];
 usort($groups,fn($a,$b)=>[($warehouses[$a['warehouse']]??3),strtolower($a['material']),strtolower($a['brand']),$a['swatch']['rank'],$a['color']]<=>[($warehouses[$b['warehouse']]??3),strtolower($b['material']),strtolower($b['brand']),$b['swatch']['rank'],$b['color']]);
 return $groups;
}
function workshopMass(int $hundredths):string{
 if($hundredths>=100000&&$hundredths%100===0)return rtrim(rtrim(number_format($hundredths/100000,3,',',''),'0'),',').' кг';
 return rtrim(rtrim(number_format($hundredths/100,2,',',' '),'0'),',').' г';
}
function workshopStockGroupView(array $g):string{
 $count=count($g['items']);$rest=$g['known']?workshopMass($g['grams']):'—';
 $price=count($g['prices'])===1?reset($g['prices']):null;
 $priceText=$price!==null?farmMoney($price).' / кг':(count($g['prices'])>1?'Разные цены':'Цена не указана');
 $s='<details class="stock-group"><summary><span class="stock-swatch" aria-hidden="true" style="background:'.e($g['swatch']['background']).'"></span><span class="stock-group-name"><strong>'.e($g['color']).'</strong><small>'.e(implode(' · ',array_filter([$g['material'],$g['brand']],fn($value)=>$value!==''))).'</small></span><span class="stock-count"><strong>'.$count.'</strong><small>шт.</small></span><span class="stock-rest"><strong>'.e($rest).'</strong>'.($g['unknown']?'<small>'.$g['unknown'].' без веса</small>':'').($g['low']?'<small>'.$g['low'].' мало</small>':'').'</span><span class="stock-price">'.e($priceText).'</span><span class="stock-chevron" aria-hidden="true">⌄</span></summary><div class="stock-items">';
 $n=0;foreach($g['items'] as $id=>$v){$n++;$itemRest=$v['remaining']===null?'Вес не уточнён':workshopMass($v['remaining']);$meta=trim(implode(' · ',array_filter([$v['location'],$v['slot'],$v['date'],$v['note']??''],fn($value)=>$value!=='')));
  $s.='<div class="stock-item"><div><strong>Катушка '.$n.'</strong>'.($meta!==''?'<small>'.e($meta).'</small>':'').'</div><span>'.e($itemRest).'</span><span>'.e($v['price']===null?'—':farmMoney($v['price']).' / кг').'</span><a class="button secondary" href="'.e(workshopUrl('stock',$id)).'">Изменить</a></div>';
 }
 return $s.'</div></details>';
}
function workshopStockView(array $db,string $id):string{
 if($id!==''){
  if($id!=='new'&&!isset($db['spools'][$id]))fail(404,'Spool not found');$x=$db['spools'][$id]??[];
  $x['unknown_remaining']=$id!=='new'&&$x['remaining']===null;
  foreach(['weight','price','purchase','remaining','minimum'] as $k)$x[$k]=farmNumber($x[$k]??null);
  return '<a href="'.e(workshopUrl('stock')).'">← Склад</a><h1>'.($id==='new'?'Новая катушка':'Редактировать катушку').'</h1><section class="panel">'.workshopForm($db,'spool_save','stock',$id,$id==='new'?'':$id).'<div class="grid">'.sloyField($x,'material','Материал').sloyField($x,'color','Цвет').sloyField($x,'brand','Производитель').sloySelect($x,'warehouse','Склад',[''=>'Не указан','home'=>'Дом','work'=>'Работа']).sloyField($x,'location','Место хранения').sloyField($x,'slot','Слот AMS').sloyField($x,'date','Дата покупки','date').sloyField($x,'supplier','Поставщик').sloyField($x,'document','Накладная').farmNumberField($x,'weight','Полный вес пластика, г').farmNumberField($x,'remaining','Фактический остаток, г').sloyCheck($x,'unknown_remaining','Остаток пока неизвестен').farmNumberField($x,'purchase','Стоимость катушки, ₽').farmNumberField($x,'price','Цена за кг, ₽').farmNumberField($x,'minimum','Порог остатка, г').sloyField($x,'note','Комментарий').'</div><p class="fieldnote">Для новой полной катушки можно оставить остаток пустым; для неизвестного остатка отметьте поле выше. Перед списанием уточните вес.</p><button>Сохранить</button></form></section>';
 }
 $filter=$_GET['warehouse']??'';if(!is_string($filter)||!in_array($filter,['','home','work','unknown'],true))$filter='';
 $rows=array_filter($db['spools'],fn($v)=>$filter===''||($filter==='unknown'?($v['warehouse']??'')==='':($v['warehouse']??'')===$filter));
 $s=workshopHeading('Склад',workshopUrl('stock','new'),'+ Катушка').'<div class="workshop-actions">';foreach([''=>'Все','home'=>'Дом','work'=>'Работа','unknown'=>'Не указан'] as $k=>$label)$s.='<a class="button '.($filter===$k?'':'secondary').'" href="'.e(workshopUrl('stock').($k!==''?'&warehouse='.$k:'')).'">'.e($label).'</a>';$s.='</div>';
 $grams=0;$low=0;$unknown=0;$purchase=0;$value=0;$valueUnknown=0;$full=0;
 foreach($rows as $v){if($v['remaining']===null)$unknown++;else{$grams+=$v['remaining'];if($v['remaining']<=$v['minimum'])$low++;if($v['weight']!==null&&$v['remaining']===$v['weight'])$full++;}$purchase+=$v['purchase']??(($v['price']!==null&&$v['weight']!==null)?(int)round($v['price']*$v['weight']/100000):0);if($v['price']!==null&&$v['remaining']!==null)$value+=(int)round($v['price']*$v['remaining']/100000);else $valueUnknown++;}
 $groups=workshopStockGroups($rows);
 $s.='<section class="panel stock-summary"><div>'.farmMetric('Катушки',(string)count($rows)).'</div><div>'.farmMetric('Материалы / цвета',(string)count($groups)).'</div><div>'.farmMetric('Известный остаток',workshopMass($grams)).'</div><div>'.farmMetric('Известная стоимость закупок',farmMoney($purchase)).'</div><div class="stock-summary-note">Полные: '.$full.' · Заканчиваются: '.$low.' · Без веса: '.$unknown.' · Стоимость известного остатка: '.e(farmMoney($value)).($valueUnknown?' ('.$valueUnknown.' без оценки)':'').'</div></section><section class="panel stock-list">';
 $last=null;foreach($groups as $g){if($last!==$g['warehouse']){$last=$g['warehouse'];if($filter==='')$s.='<h2 class="stock-warehouse">'.e(workshopWarehouse($g)).'</h2>';}
  $s.=workshopStockGroupView($g);
 }
 if(!$rows)$s.='<p class="muted">На выбранном складе пока нет катушек.</p>';
 return $s.'</section><details class="panel"><summary>Импорт партии</summary>'.workshopForm($db,'spool_import','stock').sloyField([],'batch','Уникальное название партии').'<label>Список катушек (JSON)<textarea name="import" maxlength="100000" required></textarea></label><p class="fieldnote">Импорт добавляет отдельные катушки, не заменяя имеющиеся. Повторный импорт той же партии блокируется.</p><button>Импортировать</button></form></details>';
}
function workshopModelsView(array $db,array $orders,string $id):string{
 $models=workshopCatalog($db,$orders);
 if($id===''){
  $s='<h1>Модели</h1><p class="muted">Изделия из заказов — файлы появляются автоматически.</p><section class="panel stock-list">';
  foreach($models as $key=>$m){$files=workshopModelFiles($m);$s.='<div class="order"><div><a href="'.e(workshopUrl('models',$key)).'"><strong>'.e($m['name']).'</strong></a><br><small>'.e($m['material']).' · '.count($files).' файлов · '.count($m['source_orders']).' заказов</small></div><div class="order-list-meta"><strong>'.e(farmMoney($m['price'])).'</strong><a class="button secondary" href="'.e(sloyUrl().'&new=1&modelid='.$key).'">Повторить</a></div></div>';}
  return $s.(!$models?'<p class="muted">Создайте первый заказ.</p>':'').'</section>';
 }
 if($id==='new'&&sloyId($_GET['source_order']??null)&&isset($orders[$_GET['source_order']]))$id=workshopModelForOrder($models,$_GET['source_order']);
 if($id!=='new'&&!isset($models[$id]))fail(404,'Model not found');$x=$models[$id]??[];
 $x['price']=farmNumber($x['price']??null);
 $s='<a href="'.e(workshopUrl('models')).'">← Модели</a><h1>'.e($x['name']??'Новая модель').'</h1>';
 if($id!=='new'){$s.='<div class="workshop-actions"><a class="button pink" href="'.e(sloyUrl().'&new=1&modelid='.$id).'">Повторить заказ</a></div>';if(!empty($x['source_orders'])){$s.='<section class="panel"><h2>Заказы</h2>';foreach($x['source_orders'] as $oid)$s.='<div class="order"><a href="'.e(sloyUrl($oid)).'">'.e($orders[$oid]['title']).'</a><small>'.e(substr($orders[$oid]['created']??'',0,10)).'</small></div>';$s.='</section>';}}
 $s.='<details class="panel"'.($id==='new'?' open':'').'><summary>Характеристики и настройки</summary>'.workshopForm($db,'model_save','models',$id,$id==='new'?'':$id).'<div class="grid">'.sloyField($x,'name','Название').sloyField($x,'material','Материалы').farmNumberField($x,'price','Цена заказа, ₽').sloyArea($x,'description','Описание').sloyArea($x,'settings','Настройки печати').'</div><button>Сохранить</button></form></details>';
 if($id==='new')return $s;
 $s.='<section class="panel"><h2>Файлы и версии · '.count($x['files']).'</h2>';
 foreach($x['files'] as $f){$url=workshopUrl('models',$id).'&model_file='.$f['id'];$s.='<div class="order"><div><a href="'.e($url).'">'.e($f['name']).'</a><br><small>'.e($f['version']).' · '.e(number_format($f['size']/1048576,2,',',' ')).' МБ · '.(!empty($f['active'])?'Активен':'Архив').'</small></div>'.workshopForm($db,'model_toggle','models',$id,$id).'<input type="hidden" name="file_id" value="'.e($f['id']).'"><button class="secondary">'.(!empty($f['active'])?'В архив':'Восстановить').'</button></form></div>';}
 return $s.'<details><summary>Добавить файлы модели</summary><form method="post" enctype="multipart/form-data" action="'.e(workshopUrl('models',$id)).'">'.sloyHidden('model_upload',(string)$db['revision']).'<input type="hidden" name="item_id" value="'.e($id).'"><div class="grid">'.sloyField([],'version','Версия / название редакции').'<label>Файл (до 50 МБ)<input type="file" name="model_attachment" required></label></div><button>Загрузить</button></form></details></section>';
}
function workshopUsageRow(array $db):string{
 $s='<div class="workshop-usage-row" data-workshop-row><label>Катушка<select name="spool[]"><option value="">Выберите</option>';foreach($db['spools'] as $id=>$v)$s.='<option value="'.e($id).'">'.e(workshopSpoolName($v).' · '.workshopWarehouse($v).' · '.($v['remaining']===null?'вес не уточнён':farmNumber($v['remaining']).' г')).'</option>';
 return $s.'</select></label>'.farmNumberField([],'grams[]','Фактический расход, г').'<button type="button" class="secondary" data-workshop-remove>Удалить</button></div>';
}
function workshopJournalView(array $db,array $farm,array $order,bool $full=false,string $modelId=''):string{
 $id=$order['id'];$t=workshopOrderTotals($db,$id);$a=$farm['allocations'][$id]??null;$share=($order['shareMode']??'')==='split'?(int)($order['ownerShare']??50):100;$own=$a?(int)round($a['revenue']*max(0,min(100,$share))/100):null;
 $s=$full?'<section class="panel"><h2>Добавить печать</h2>':'<details class="panel"><summary>Журнал печати · '.$t['count'].'</summary>';
 if($full){$printers=[''=>'Выберите принтер'];foreach($farm['printers'] as $k=>$p)$printers[$k]=$p['name'];$s.=workshopForm($db,'job_add','printlog',$id).'<input type="hidden" name="order_id" value="'.e($id).'"><div class="grid">'.sloySelect([],'printer_id','Принтер',$printers).sloyField(['part'=>$order['title']],'part','Деталь / изделие','text','list="workshop-parts"').'<datalist id="workshop-parts">';foreach($order['parts']??[] as $part)$s.='<option value="'.e($part['name']).'">';$s.='</datalist>'.sloyField(['date'=>date('Y-m-d')],'date','Дата','date').farmNumberField([],'hours','Время печати, ч').sloySelect(['result'=>'success'],'result','Результат',['success'=>'Успешно','failed'=>'Брак']).sloyField([],'note','Комментарий / причина брака').'</div><h3>Фактический расход пластика</h3><div data-workshop-usage>'.workshopUsageRow($db).'</div><template data-workshop-template>'.workshopUsageRow($db).'</template><button type="button" class="secondary" data-workshop-add>+ Катушка / цвет</button>'.(!$db['spools']?'<p><a href="'.e(workshopUrl('stock','new')).'">Добавить катушку на склад</a></p>':'').'<p class="fieldnote">Укажите весь расход, включая поддержки, башню и отходы.</p><div class="grid">'.farmNumberField([],'energy','Электричество, ₽').farmNumberField([],'other_cost','Прочие расходы, ₽').'</div><p class="fieldnote">0 — нет расходов; пустое поле — сумма пока неизвестна.</p><button>Записать печать</button></form></section><section class="panel"><h2>История печати</h2>';}
 $s.='<div class="farm-metrics">'.farmMetric('Печать',farmNumber($t['hours']).' ч').farmMetric('Пластик',farmNumber($t['grams']).' г').farmMetric('Известные расходы',farmMoney($t['cost'])).farmMetric('Брак — расходы',farmMoney($t['failedCost'])).'</div>';
 if($t['count']&&$own!==null)$s.='<p>Моя доля полученной оплаты: <strong>'.e(farmMoney($own)).'</strong> · После известных расходов: <strong>'.e(farmMoney($own-$t['cost'])).'</strong></p>';
 if(!$t['count']||!$t['known'])$s.='<p class="muted">Фактические расходы учтены не полностью.</p>';
 if(!$full)return $s.'<div class="workshop-actions"><a class="button secondary" href="'.e(workshopUrl('printlog',$id)).'">Открыть журнал / добавить печать</a><a class="button secondary" href="'.e(workshopUrl('models',$modelId?:$id)).'">Открыть модель</a></div></details>';
 foreach(array_reverse($db['jobs'],true) as $key=>$j){if($j['order']!==$id)continue;$c=workshopJobCost($j);$s.='<div class="workshop-job"><strong>'.e($j['part']).'</strong> · '.e($j['date']).' · '.e($farm['printers'][$j['printer']]['name']??'Принтер').' · '.($j['void']?'Отменена':($j['result']==='failed'?'Брак':'Успешно')).'<p>'.e(farmNumber($j['hours'])).' ч · '.e(farmMoney($c['cost'])).($c['known']?'':' (неполные расходы)').'</p>';foreach($j['usage'] as $u)$s.='<small>'.e($u['name'].' — '.farmNumber($u['grams']).' г').'</small><br>';if($j['note']!=='')$s.='<p>'.e($j['note']).'</p>';if(!$j['void'])$s.=workshopForm($db,'job_void','printlog',$id,$key).'<input type="hidden" name="order_id" value="'.e($id).'"><label class="check"><input type="checkbox" required> Вернуть расход на склад и отменить запись</label><button class="secondary">Отменить запись</button></form>';$s.='</div>';}
 return $s.'</section>';
}
function workshopStatsView(array $db,array $farm,array $orders):string{
 $month=$_GET['month']??'';if(!is_string($month)||($month!==''&&!preg_match('/\A\d{4}-(0[1-9]|1[0-2])\z/',$month)))fail(400,'Invalid month');$r=workshopStatistics($db,$farm,$orders,$month);
 $s='<h1>Статистика</h1><section class="panel"><form method="get" action="/finance/"><input type="hidden" name="sloy" value="1"><input type="hidden" name="view" value="stats"><div class="workshop-actions">'.sloyField(['month'=>$month],'month','Период','month').'<button>Показать</button><a class="button secondary" href="'.e(workshopUrl('stats')).'">За всё время</a></div></form></section><section class="panel"><h2>Печать за период</h2><div class="farm-metrics">'.farmMetric('Запусков',(string)$r['jobs']).farmMetric('Брак',(string)$r['failed']).farmMetric('Наработка',farmNumber($r['hours']).' ч').farmMetric('Пластик',farmNumber($r['grams']).' г').farmMetric('Известные расходы',farmMoney($r['cost'])).farmMetric('Расходы на брак',farmMoney($r['failedCost'])).farmMetric('Филамент',farmMoney($r['plastic'])).farmMetric('Электричество',farmMoney($r['energy'])).farmMetric('Прочие расходы',farmMoney($r['other'])).'</div><p class="muted">Запусков с неполными расходами: '.$r['unknown'].'</p></section><section class="panel"><h2>Заказы'.($month!==''?' созданные в выбранном месяце':'').'</h2><div class="farm-metrics">'.farmMetric('Заказов',(string)$r['orders']).farmMetric('Согласованная стоимость',farmMoney($r['quoted'])).farmMetric('Получено (учтено)',farmMoney($r['received'])).farmMetric('Моя доля',farmMoney($r['own'])).farmMetric('Известные расходы по заказам',farmMoney($r['cohortCost'])).farmMetric('Выплачено исполнителям',farmMoney($r['delegatePaid'])).farmMetric('После известных расходов',farmMoney($r['own']-$r['cohortCost']-$r['delegatePaid'])).'</div><p class="muted">Оплата накопительная, не оборот за месяц. Без учтённой оплаты: '.$r['unrecorded'].'; без полного учёта расходов: '.$r['cohortUnknown'].'. Плановые отдельные расходы из делегирования здесь не вычитаются повторно. Это не чистая прибыль.</p></section><section class="panel"><h2>Принтеры</h2>';
 foreach($farm['printers'] as $id=>$p){$t=farmTotals($farm,$id);$s.='<div class="order"><a href="'.e(farmUrl($id)).'">'.e($p['name']).'</a><div><strong>'.e(farmNumber($r['byPrinter'][$id]??0)).' ч</strong><br><small>Возвращено за всё время: '.e(farmMoney($t['recovered'])).'</small></div></div>';}
 return $s.'</section>';
}
