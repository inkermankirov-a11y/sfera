<?php
function farmMoney(?int $v):string{return $v===null?'Не указано':number_format($v/100,2,',',' ').' ₽';}
function farmHours(?int $v):string{return $v===null?'Не указано':number_format($v/100,2,',',' ').' ч';}
function farmProgress(?float $pct):string{return $pct===null?'<p class="muted">Укажите стоимость для расчёта окупаемости.</p>':'<div class="farm-meter" role="progressbar" aria-label="Окупаемость" aria-valuenow="'.e(round($pct)).'" aria-valuemin="0" aria-valuemax="100"><span style="width:'.e($pct).'%"></span></div><small>'.e(number_format($pct,1,',',' ')).'% окуплено</small>';}
function farmMetric(string $label,string $value):string{return '<div class="farm-metric"><small>'.e($label).'</small><strong>'.e($value).'</strong></div>';}
function farmForm(array $db,string $op,string $id='',string $order=''):string{
 return '<form method="post"'.($op==='farm_import'?' enctype="multipart/form-data"':'').' action="'.e(farmUrl($id,$order)).'">'.sloyHidden($op,(string)$db['revision']).'<input type="hidden" name="printer_id" value="'.e($id==='new'?'':$id).'">';
}
function farmNumberField(array $x,string $key,string $label):string{return sloyField($x,$key,$label,'number','min="0" step="0.01" inputmode="decimal" max="999999999.99"');}
function farmPrinterForm(array $db,string $id):string{
 $p=$db['printers'][$id]??['status'=>'active','funding'=>'own'];$x=$p;
 foreach(['purchase','capital','recovered','initial_hours','loan_amount','loan_total','loan_monthly','loan_paid_before'] as $k)$x[$k]=farmNumber($p[$k]??null);
 return farmForm($db,'farm_save',$id).'<section class="panel"><h2>Паспорт принтера</h2><div class="grid">'.
 sloyField($x,'name','Название','text','required maxlength="200"').sloyField($x,'model','Модель','text','required maxlength="240"').
 sloyField($x,'serial','Серийный номер').sloyField($x,'location','Размещение').sloySelect($x,'status','Состояние',farmStatuses()).
 sloyArea($x,'description','Характеристики и модификации').'</div></section><section class="panel"><h2>Покупка и вложения</h2><div class="grid">'.
 sloyField($x,'purchase_date','Дата покупки','date').sloyField($x,'purchase_note','Уточнение даты / цены').sloyField($x,'seller','Продавец').
 sloyField($x,'condition','Состояние при покупке').farmNumberField($x,'purchase','Стоимость, ₽').farmNumberField($x,'capital','Дополнительные капитальные вложения, ₽').
 farmNumberField($x,'initial_hours','Наработка при покупке, ч').farmNumberField($x,'recovered','Возвращено до начала учёта, ₽').
 sloySelect($x,'funding','Источник средств',['own'=>'Собственные','credit'=>'Кредит','mixed'=>'Смешанный']).'</div><p class="muted">Неизвестные значения можно оставить пустыми. Начальный возврат не должен включать уже распределённые заказы.</p></section>'.
 '<section class="panel"><h2>Кредит</h2><div class="grid">'.farmNumberField($x,'loan_amount','Получено в кредит, ₽').farmNumberField($x,'loan_total','Общая сумма выплат по договору, ₽').
 sloyField($x,'loan_start','Дата начала','date').sloyField($x,'loan_months','Срок, месяцев','number','min="1" max="600" step="1"').
 farmNumberField($x,'loan_monthly','Платёж по графику, ₽').farmNumberField($x,'loan_paid_before','Выплачено до начала учёта, ₽').sloyArea($x,'loan_note','Примечание к кредиту').'</div><p class="muted">Окупаемость оборудования и платежи по кредиту учитываются отдельно.</p></section><button>Сохранить принтер</button></form>';
}
// Catalogue photos are selected by model, not by private printer IDs or account data.
function farmPhotoKey(string $model):string{
 $key=strtolower(preg_replace('/[^a-z0-9]/i','',$model));
 if(in_array($key,['kingroonklp1230','kingroonklp1','klp1230','klp1'],true))return 'kingroon';
 if(in_array($key,['bambulabp1scombo','bambup1scombo','p1scombo'],true))return 'bambu-combo';
 return '';
}
function farmPhoto(array $p):string{
 $key=farmPhotoKey($p['model']);
 return $key!==''?'<div class="farm-photo farm-photo-'.e($key).'" role="img" aria-label="'.e('Фото модели '.$p['model']).'"></div>':'<div class="farm-photo farm-photo-empty" aria-hidden="true">Нет фото</div>';
}
function farmCard(array $db,string $id,bool $detail=false):string{
 $p=$db['printers'][$id];$t=farmTotals($db,$id);
 return '<article class="panel farm-card'.($detail?' farm-detail':'').'">'.farmPhoto($p).'<div class="farm-card-body"><div class="farm-card-title"><div><h2><a href="'.e(farmUrl($id)).'">'.e($p['name']).'</a></h2>'.($p['name']!==$p['model']?'<small>'.e($p['model']).'</small>':'').'</div><span class="tag">'.e(farmStatuses()[$p['status']]).'</span></div>'.
 ($p['location']!==''?'<p class="muted">'.e($p['location']).'</p>':'').'<div class="farm-metrics">'.farmMetric('Вложено',farmMoney($t['invested'])).farmMetric('Возвращено',farmMoney($t['recovered'])).farmMetric('Осталось вернуть',farmMoney($t['remaining'])).farmMetric('Наработка',$t['hours']===null?farmHours($t['loggedHours']).' учтено':farmHours($t['hours'])).'</div>'.
 farmProgress($t['percent']).($p['funding']!=='own'?'<div class="farm-credit"><strong>Кредит</strong><div class="farm-metrics">'.farmMetric('Выплачено',farmMoney($t['paid'])).farmMetric('Остаток по договору',farmMoney($t['loanRemaining'])).farmMetric('Ежемесячный платёж',farmMoney($p['loan_monthly'])).farmMetric('Срок',$p['loan_months']===null?'Не указан':$p['loan_months'].' мес.').'</div>'.($p['loan_total']!==null&&$p['loan_total']>0?'<div class="farm-meter" role="progressbar" aria-label="Кредит" aria-valuenow="'.e(round(min(100,100*$t['paid']/$p['loan_total']))).'" aria-valuemin="0" aria-valuemax="100"><span style="width:'.e(min(100,100*$t['paid']/$p['loan_total'])).'%"></span></div>':'').'</div>':'').
 ($detail?'':'<a class="button secondary farm-open" href="'.e(farmUrl($id)).'">Открыть</a>').'</div></article>';
}
function farmEventForms(array $db,string $id):string{
 $labels=['hours'=>['Наработка','Часы печати'],'maintenance'=>['Обслуживание','Стоимость, ₽'],'payment'=>['Платёж по кредиту','Сумма, ₽']];
 $s='<section class="panel"><h2>Добавить запись</h2><div class="farm-event-grid">';
 foreach($labels as $type=>$label){$s.='<details><summary>'.e($label[0]).'</summary>'.farmForm($db,'farm_event',$id).'<input type="hidden" name="type" value="'.e($type).'">'.sloyField(['date'=>date('Y-m-d')],'date','Дата','date','required').farmNumberField([],'amount',$label[1]).sloyArea([],'note','Комментарий / работы').'<button>Записать</button></form></details>';}
 return $s.'</div></section>';
}
function farmEventHistory(array $db,string $id):string{
 $events=array_filter($db['events'],fn($v)=>$v['printer']===$id);uasort($events,fn($a,$b)=>strcmp($b['date'],$a['date']));
 $labels=['hours'=>'Наработка','payment'=>'Платёж','maintenance'=>'Обслуживание'];$s='<section class="panel"><h2>Журнал наработки, обслуживания и платежей</h2>';
 foreach($events as $eid=>$v){$s.='<div class="farm-entry"><div><strong>'.e($labels[$v['type']]).'</strong><small>'.e($v['date']).'</small><p class="pre">'.e($v['note']).'</p></div><div><strong>'.e($v['type']==='hours'?farmHours($v['amount']):farmMoney($v['amount'])).'</strong><details><summary>Исправить</summary>'.farmForm($db,'farm_remove_event',$id).'<input type="hidden" name="event_id" value="'.e($eid).'"><button class="secondary">Удалить ошибочную запись</button></form></details></div></div>';}
 return $s.(!$events?'<p class="muted">Пока нет записей.</p>':'').'</section>';
}
function farmAllocationHistory(array $db,string $id):string{
 $s='<section class="panel"><h2>Возврат вложений по заказам</h2>';$count=0;
 foreach(array_reverse($db['allocations'],true) as $a){$n=$a['shares'][$id]??0;if(!$n)continue;$count++;
 $s.='<div class="farm-entry"><div><a href="'.e(sloyUrl($a['order'])).'">'.e($a['title']).'</a><small>'.e(substr($a['updated'],0,10)).'</small></div><strong>'.e(farmMoney($n)).'</strong></div>';}
 return $s.(!$count?'<p class="muted">Пока нет распределений.</p>':'').'</section>';
}
function farmPaymentStatus(array $db,array $order):string{
 $t=farmPaymentInfo($db,$order);
 if($t['paid']===null)return 'Оплата не указана';
 if($t['over']>0)return 'Переплата: '.farmMoney($t['over']);
 if($t['paid']===0&&$t['due']!==0)return 'Не оплачено';
 if($t['due']===0)return 'Оплачено полностью';
 return 'Оплачено: '.farmMoney($t['paid']);
}
function farmOrderPaymentSummary(array $db,array $order):string{
 $t=farmPaymentInfo($db,$order);
 return '<div class="order-payment-summary"><div><small>Получено</small><strong>'.e($t['paid']===null?'Не указано':farmMoney($t['paid'])).'</strong></div>'.
 '<div><small>'.($t['over']>0?'Переплата':'Осталось оплатить').'</small><strong>'.e($t['over']>0?farmMoney($t['over']):($t['due']===null?'—':farmMoney($t['due']))).'</strong></div>'.
 '<div><small>На окупаемость</small><strong>'.e(farmMoney($t['allocated'])).'</strong></div><a class="button secondary" href="'.e(farmUrl('',$order['id'])).'">Указать оплату</a></div>';
}
function farmAllocationForm(array $db,array $order):string{
 $a=$db['allocations'][$order['id']]??null;$x=['revenue'=>$a?farmNumber($a['revenue']):''];
 $s='<a href="'.e(sloyUrl($order['id'])).'">← К заказу</a><h1>Оплата заказа</h1><section class="panel"><h2>'.e($order['title']).'</h2><p class="muted">Стоимость заказа: '.e(sloyOrderPrice($order)).'</p>'.
 farmForm($db,'farm_payment','',$order['id']).'<input type="hidden" name="order_id" value="'.e($order['id']).'"><div data-farm-quote="'.e(farmQuote($order)??'').'">'.
 sloyField($x,'revenue','Получено от заказчика всего, ₽','number','required min="0" step="0.01" inputmode="decimal" max="999999999.99"').'</div>';
 if(!$a&&($order['advance']??'')!=='')$s.='<p class="fieldnote">Ранее указан аванс: '.e($order['advance']).' ₽. Подтвердите фактически полученную сумму.</p>';
 $s.='<h2 class="farm-payment-title">На окупаемость принтеров</h2><div class="grid">';
 foreach($db['printers'] as $id=>$p){$value=$a?farmNumber($a['shares'][$id]??0):'';$s.='<label>'.e($p['name']).', ₽<input type="number" min="0" step="0.01" max="999999999.99" inputmode="decimal" name="shares['.e($id).']" value="'.e($value).'" data-farm-share></label>';}
 $s.='</div>'.(!$db['printers']?'<p class="muted">Принтеры можно добавить в ферме.</p>':'').'<div class="farm-preview" data-farm-preview aria-live="polite"></div><p class="fieldnote">Указывайте общую полученную сумму и общую сумму, направленную на каждый принтер, включая предоплату. Это возврат вложений, не расчёт чистой прибыли или платёж по кредиту.</p><button>Сохранить оплату</button></form></section>';
 return $s;
}
function farmView(array $db,array $orders,string $id='',string $oid=''):string{
 if($oid!=='')return farmAllocationForm($db,$orders[$oid]);
 if($id==='new')return '<a href="'.e(farmUrl()).'">← Ферма</a><h1>Новый принтер</h1>'.farmPrinterForm($db,$id);
 if($id!==''){$t=farmTotals($db,$id);return '<a href="'.e(farmUrl()).'">← Ферма</a><h1>'.e($db['printers'][$id]['name']).'</h1>'.farmCard($db,$id,true).'<section class="panel"><div class="farm-metrics">'.farmMetric('Обслуживание',farmMoney($t['maintenance'])).farmMetric('Учтено заказов',(string)$t['orders']).'</div></section>'.farmEventForms($db,$id).farmEventHistory($db,$id).farmAllocationHistory($db,$id).'<details class="panel"><summary>Редактировать паспорт и кредит</summary>'.farmPrinterForm($db,$id).'</details>';}
 $invested=0;$recovered=0;$unknown=0;foreach($db['printers'] as $pid=>$p){$t=farmTotals($db,$pid);if($t['invested']===null)$unknown++;else $invested+=$t['invested'];$recovered+=$t['recovered'];}
 $s='<div class="farm-heading"><h1>Моя ферма</h1><a class="button pink" href="'.e(farmUrl('new')).'">+ Принтер</a></div><section class="panel summary"><div class="farm-metrics">'.farmMetric('Принтеров',(string)count($db['printers'])).farmMetric('Вложено (известно)',farmMoney($invested)).farmMetric('Возвращено',farmMoney($recovered)).'</div>'.($unknown?'<p>Стоимость не указана у '.e($unknown).' принтеров.</p>':'').'</section><div class="farm-layout-controls" role="group" aria-label="Вид фермы">'.
 '<button type="button" class="secondary" data-farm-layout="list" aria-pressed="false">Список</button><button type="button" class="secondary" data-farm-layout="tiles" aria-pressed="false">Плитка</button><button type="button" class="secondary" data-farm-layout="cards" aria-pressed="true">Карточки</button></div><div class="farm-cards" data-farm-gallery="cards">';
 foreach($db['printers'] as $pid=>$p)$s.=farmCard($db,$pid);
 $s.='</div>';
 if(!$db['printers']){$s.='<section class="panel"><h2>Первое заполнение</h2><p class="muted">Добавьте принтер вручную или вставьте подготовленный приватный JSON. Импорт доступен только для пустой фермы.</p>'.farmForm($db,'farm_import').'<label>Загрузить приватный JSON<input type="file" name="import_file" accept=".json,application/json"></label><label>Или вставить JSON с карточками<textarea name="import" maxlength="100000" rows="8" placeholder="[]"></textarea></label><button>Импортировать</button></form></section>';}
 $s.='<section class="panel"><h2>Оплата и окупаемость заказов</h2>';
 $visible=0;foreach($orders as $oid=>$order){$a=$db['allocations'][$oid]??null;if(!$a&&($order['status']??'')!=='done')continue;$visible++;$s.='<div class="farm-entry"><div><a href="'.e(sloyUrl($oid)).'">'.e($order['title']).'</a><small>'.e(farmPaymentStatus($db,$order)).($a?' · На окупаемость: '.e(farmMoney(array_sum($a['shares']))):'').'</small></div><a class="button secondary" href="'.e(farmUrl('',$oid)).'">'.($a?'Изменить':'Указать оплату').'</a></div>';}
 return $s.(!$visible?'<p class="muted">Здесь появятся заказы с учтённой оплатой. Указать предоплату можно в любом заказе.</p>':'').'</section>';
}

