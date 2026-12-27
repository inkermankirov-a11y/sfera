import {estimate,orderMaterialEstimate,orderShareEstimate,settlement,personalEstimate,jointEstimate,delegationEstimate} from '../calculators/sloy-core.mjs';
const form=document.querySelector('[data-estimate]'),money=n=>n===null||!Number.isFinite(n)?'—':new Intl.NumberFormat('ru-RU',{style:'currency',currency:'RUB',maximumFractionDigits:2}).format(n);
if(form){
 const list=form.querySelector('[data-material-list]'),template=form.querySelector('[data-material-template]'),mode=form.elements.materials_mode;
 const rows=()=>mode?.value==='rows'?[...list.querySelectorAll('[data-material-row]')].map(row=>Object.fromEntries(['type','color','grams','kg','waste'].map(key=>[key,row.querySelector('[name="material_'+key+'[]"]').value]))):null;
 const update=()=>{const x=Object.fromEntries(new FormData(form)),r=rows(),v=estimate(x,r);
  for(const [k,val] of Object.entries(v)){for(const el of form.querySelectorAll('[data-result="'+k+'"]'))el.textContent=k==='missing'?(val.length?'Уточните: '+val.join(', '):'Исходные данные заполнены'):['days','plates','printHours'].includes(k)?val===null?'—':String(Math.round(val*100)/100):money(val)}
  if(r){const t=orderMaterialEstimate(r,Number(x.qty),v.plates),out=form.querySelector('[data-material-total]');out.textContent=t.grams===null?'Укажите расход каждого материала':('Вес изделия: '+t.grams.toLocaleString('ru-RU')+' г'+(t.totalGrams===null?'':' · На весь тираж с отходами: '+t.totalGrams.toLocaleString('ru-RU')+' г'));}
  const share=form.querySelector('[data-order-share]');
  if(share){const invalidMaterial=v.missing.includes('масса изделия')||v.missing.includes('цена пластика')||v.missing.includes('расход материалов')||v.missing.includes('цены материалов');const q=orderShareEstimate(x,invalidMaterial?null:v.material);for(const el of share.querySelectorAll('[data-order-share-value]'))el.textContent=money(q[el.dataset.orderShareValue]);share.querySelector('[data-order-own-rate]').textContent=q.rate===null?'—':q.rate+' %';share.querySelector('[data-order-partner-rate]').textContent=q.rate===null?'—':(100-q.rate)+' %';form.elements.ownerShare.style.setProperty('--own',(q.rate??100)+'%');}
  updateDelegation(x);
  const unit=form.querySelector('[data-order-unit]');if(unit)unit.textContent=x.quote!==''&&Number(x.qty)>0?money(Number(x.quote)/Number(x.qty)):'—';const d=form.querySelector('[data-design]');if(d)d.hidden=x.model==='ready';const p=form.querySelector('[data-quote-apply]');if(p)p.disabled=v.suggested===null;
  const add=form.querySelector('[data-add-material]');if(add)add.disabled=list.children.length>=40;
 };
 const delegation=form.querySelector('[data-delegation]'), delegateList=delegation?.querySelector('[data-delegate-list]'), delegateTemplate=delegation?.querySelector('[data-delegate-template]');
 function updateDelegation(x){
  if(!delegation)return;
  const nodes=[...delegateList.querySelectorAll('[data-delegate-row]')];
  const rows=nodes.map(row=>Object.fromEntries(['partner','task','deadline','status','mode','fee','paid'].map(k=>[k,row.querySelector('[name="delegate_'+k+'[]"]').value])));
  const r=delegationEstimate(x,rows,delegation.querySelector('[data-delegate-received]').dataset.delegateReceived);
  nodes.forEach((row,i)=>{row.querySelector('[data-delegate-due]').textContent=money(r.items[i]);row.querySelector('[name="delegate_fee[]"]').max=rows[i].mode==='percent'?'100':'999999999';});
  for(const el of delegation.querySelectorAll('[data-delegate-result]')){const k=el.dataset.delegateResult;el.textContent=k==='margin'?(r.margin===null?'—':r.margin.toLocaleString('ru-RU',{maximumFractionDigits:2})+' %'):money(r[k]);}
  const min=x.delegation_margin===''?null:Number(x.delegation_margin);const warning=delegation.querySelector('[data-delegate-warning]');
  warning.textContent=r.left!==null&&r.left<0?'Расходы превышают вашу долю.':r.margin!==null&&min!==null&&r.margin<min?'Маржа ниже выбранного минимума.':'';
 }
 delegation?.querySelector('[data-add-delegate]')?.addEventListener('click',()=>{if(delegateList.children.length<25){delegateList.append(delegateTemplate.content.cloneNode(true));delegateList.lastElementChild.querySelector('select').focus();update();}});
 delegateList?.addEventListener('click',event=>{const btn=event.target.closest('[data-remove-delegate]');if(!btn)return;const row=btn.closest('[data-delegate-row]');const paid=Number(row.querySelector('[name="delegate_paid[]"]').value)||0;if(paid>0&&!window.confirm('Удалить назначение и сведения о выплаченной сумме?'))return;row.remove();update();});
 form.querySelector('[data-add-material]')?.addEventListener('click',()=>{if(list.children.length<40){list.append(template.content.cloneNode(true));list.lastElementChild.querySelector('select').focus();update()}});
 list?.addEventListener('click',event=>{const btn=event.target.closest('[data-remove-material]');if(btn){btn.closest('[data-material-row]').remove();if(!list.children.length)list.append(template.content.cloneNode(true));update()}});
 form.querySelector('[data-convert-materials]')?.addEventListener('click',()=>{const row=list.firstElementChild;for(const key of ['type','color','grams','kg','waste']){const field=key==='type'?'material':key==='color'?'colors':key;row.querySelector('[name="material_'+key+'[]"]').value=form.elements[field].value;}mode.value='rows';form.querySelector('[data-legacy-materials]').hidden=true;form.querySelector('[data-structured-materials]').hidden=false;configure();update()});
 // Reveal collapsed invalid fields before native validation attempts to focus them.
 form.addEventListener('invalid',event=>{for(let node=event.target;node&&node!==form;node=node.parentElement)if(node.tagName==='DETAILS')node.open=true;},true);
 function configure(){const legacy=mode?.value==='legacy';for(const el of form.querySelectorAll('[data-legacy-materials] input,[data-legacy-materials] select'))el.disabled=!legacy;for(const el of list?.querySelectorAll('input,select')??[])el.disabled=legacy;}
 form.elements.ownerShare?.addEventListener('input',()=>{form.elements.shareMode.value=form.elements.ownerShare.value==='100'?'solo':'split';update()});
 form.addEventListener('input',update);form.addEventListener('change',update);form.addEventListener('click',()=>configure());form.querySelector('[data-quote-apply]')?.addEventListener('click',()=>{const v=estimate(Object.fromEntries(new FormData(form)),rows());if(v.suggested!==null){form.elements.quote.value=String(Math.round(v.suggested*100)/100);update()}});configure();update()
}
const f=document.querySelector('[data-settlement]');if(f){const run=()=>{const o=Object.fromEntries(new FormData(f)),n=k=>Number(o[k])||0,qty=n('qty'),myQty=n('myQty');const ok=qty>0&&myQty>=0&&myQty<=qty&&n('revenue')>=0&&n('rate')>=0&&(o.mode==='unit'||n('rate')<=100);const r=ok?settlement({revenue:n('revenue'),myCost:n('myCost'),partnerCost:n('partnerCost'),myQty,qty,mode:o.mode,rate:n('rate'),receiver:o.receiver,transferred:(o.receiver==='partner'?1:-1)*n('transferred')}):null;for(const k of ['mine','partner','myProfit','partnerProfit','due','remaining']){const el=document.querySelector('[data-settle="'+k+'"]');if(el)el.textContent=!r?'Проверьте параметры':k==='due'||k==='remaining'?(r[k]>=0?'Партнёр → я: ':'Я → партнёр: ')+money(Math.abs(r[k])):money(r[k])}const b=document.querySelector('.calc-share span');if(b)b.style.width=(r&&n('revenue')>0?Math.min(100,Math.max(0,r.mine/n('revenue')*100)):0)+'%'};f.addEventListener('input',run);f.addEventListener('change',run);run()}

const personal=document.querySelector('[data-personal-form]'),joint=document.querySelector('[data-joint-form]');
if(personal&&joint){
 const values=f=>Object.fromEntries(new FormData(f)),number=v=>v===null||!Number.isFinite(v)?'—':v.toLocaleString('ru-RU',{maximumFractionDigits:2}),write=(root,attr,vals,plain=[])=>{for(const el of root.querySelectorAll('['+attr+']')){const key=el.getAttribute(attr),v=vals?.[key];el.textContent=v===undefined||v===null?'—':plain.includes(key)?number(v):key==='margin'?number(v)+' %':key==='due'||key==='remaining'?(Math.abs(v)<.005?'Расчёт закрыт':(v>0?'Партнёр → я: ':'Я → партнёр: ')+money(Math.abs(v))):money(v)}};
 let seeded=false,side='me';
 const paintPersonal=()=>write(personal,'data-personal',personalEstimate(values(personal)),['hours']);
 personal.addEventListener('input',paintPersonal);paintPersonal();
 const colorList=joint.querySelector('[data-colors]'),make=(tag,cls,txt)=>{const e=document.createElement(tag);if(cls)e.className=cls;if(txt)e.textContent=txt;return e};
 function addColor(name='',g='',kg='',w=''){
 const row=make('div','calc-color'),field=(label,key,value,type='number')=>{const l=make('label','',label),i=make('input');i.type=type;i.value=value;i.dataset.color=key;if(type==='number'){i.min='0';i.step='0.01';i.inputMode='decimal'}l.append(i);return l};
 const title=field('Цвет','name',name,'text'),grams=field('г/шт.','grams',g),waste=field('г/стол','waste',w),price=field('₽/кг','kg',kg),payer=make('label','','Кто платит'),sel=make('select');sel.dataset.color='payer';for(const [v,t] of [['own','Каждый своим'],['me','Я'],['partner','Партнёр'],['half','Поровну'],['split','По долям']]){const opt=make('option','',t);opt.value=v;sel.append(opt)}payer.append(sel);const share=field('Моя доля оплаты, %','share','50');share.hidden=true;share.querySelector('input').max='100';const del=make('button','secondary calc-remove','×');del.type='button';del.setAttribute('aria-label','Удалить цвет');del.addEventListener('click',()=>{if(colorList.children.length>1){row.remove();paintJoint()}});row.append(title,grams,waste,price,payer,del,share);sel.addEventListener('change',()=>{share.hidden=sel.value!=='split';paintJoint()});colorList.append(row);
 }
 const qty=joint.elements.qty,myQty=joint.elements.myQty,qtySlider=joint.querySelector('[data-qty-slider]'),rateSlider=joint.querySelector('[data-rate-slider]'),rate=joint.elements.rate;
 const readColors=()=>[...colorList.children].map(row=>Object.fromEntries([...row.querySelectorAll('[data-color]')].map(e=>[e.dataset.color,e.value])));
 function paintJoint(){const x=values(joint);qtySlider.max=String(Math.max(0,Number(x.qty)||0));qtySlider.value=String(Math.min(Number(qtySlider.max),Math.max(0,Number(x.myQty)||0)));const proportional=x.mode==='production',fixed=x.mode==='unit',share=Number(x.qty)>0?100*Number(x.myQty)/Number(x.qty):0;rateSlider.hidden=fixed||proportional;rate.closest('label').hidden=proportional;rateSlider.value=String(Math.min(100,Math.max(0,proportional?share:Number(x.rate)||0)));joint.querySelector('[data-rate-label]').textContent=proportional?number(share)+' %':(x.rate||'—')+(fixed?' ₽/шт.':' %');joint.querySelector('[data-share-rule]').textContent=proportional?'Выручка автоматически делится пропорционально тиражу.':x.mode==='revenue'?'Фиксированные доли выручки не зависят от тиража.':x.mode==='unit'?'Моя выплата = мой тираж × договорная ставка.':x.mode==='ownPercent'?'Моя выплата = стоимость моих изделий × договорный процент.':'Сначала покрываются расходы, затем делится прибыль.';for(const key of ['me','partner']){const name=x[key]||(key==='me'?'Я':'Партнёр');for(const el of joint.querySelectorAll('[data-joint-name="'+key+'"],[data-side="'+key+'"]'))el.textContent=name}
 const r=jointEstimate(x,readColors());write(joint,'data-joint',r,['partnerQty','grams','allGrams']);const pre=side==='me'?'my':'partner';const d=r?{share:r[side==='me'?'mine':'partner'],plastic:r[pre+'Plastic'],printing:r[pre+'Printing'],design:r[pre+'Design'],other:r[pre+'Other'],cost:r[pre+'Cost'],hours:r[pre+'Hours'],plates:r[pre+'Plates'],profit:r[pre+'Profit']}:null;write(joint,'data-side-result',d,['hours','plates']);joint.querySelector('.calc-share span').style.width=(r&&r.revenue>0?Math.min(100,Math.max(0,100*r.mine/r.revenue)):0)+'%';
 }
 joint.addEventListener('input',e=>{if(e.target===qtySlider)myQty.value=qtySlider.value;else if(e.target===qty){myQty.value=String(Math.max(0,Math.min(Number(qty.value)||0,Number(myQty.value)||0)))}else if(e.target===rateSlider)rate.value=rateSlider.value;paintJoint()});
 joint.addEventListener('change',paintJoint);joint.querySelector('[data-half="qty"]').addEventListener('click',()=>{myQty.value=String(Math.ceil((Number(qty.value)||0)/2));paintJoint()});joint.querySelector('[data-add-color]').addEventListener('click',()=>{if(colorList.children.length<30)addColor();paintJoint()});
 for(const b of joint.querySelectorAll('[data-side]'))b.addEventListener('click',()=>{side=b.dataset.side;for(const c of joint.querySelectorAll('[data-side]'))c.setAttribute('aria-pressed',String(c===b));paintJoint()});
 addColor('Основной');paintJoint();
 for(const b of document.querySelectorAll('[data-calc-mode]'))b.addEventListener('click',()=>{const mode=b.dataset.calcMode;if(mode==='joint'&&!seeded){const x=values(personal);joint.elements.qty.value=x.qty||'1';joint.elements.myQty.value=x.qty||'1';joint.elements.price.value=x.price;const c=colorList.firstElementChild;c.querySelector('[data-color="grams"]').value=x.grams;c.querySelector('[data-color="kg"]').value=x.kg;seeded=true;paintJoint()}for(const el of document.querySelectorAll('[data-calc-panel]'))el.hidden=el.dataset.calcPanel!==mode;for(const c of document.querySelectorAll('[data-calc-mode]'))c.setAttribute('aria-pressed',String(c===b))});
 for(const f of [personal,joint])f.addEventListener('submit',e=>e.preventDefault());
}

// Cash received and earmarked: server validates the same integer amounts.
const farmPreview=document.querySelector('[data-farm-preview]');
if(farmPreview){
 const farmForm=farmPreview.closest('form'),moneyFarm=n=>money(n/100);
 const cents=v=>{if(v==='')return 0;if(!/^\d{1,9}(?:[.,]\d{1,2})?$/.test(v))return null;const [a,b='']=v.replace(',','.').split('.');return Number(a)*100+Number(b.padEnd(2,'0'))};
 const quote=farmForm.querySelector('[data-farm-quote]').dataset.farmQuote;
 const updateFarm=()=>{
  const received=cents(farmForm.elements.revenue.value);
  const values=[...farmForm.querySelectorAll('[data-farm-share]')].map(el=>cents(el.value));
  if(received===null||values.includes(null)){farmPreview.textContent='Проверьте введённые числа.';farmPreview.dataset.invalid='1';return}
  const distributed=values.reduce((a,b)=>a+b,0),invalid=distributed>received;
  farmPreview.dataset.invalid=invalid?'1':'0';
  if(invalid){farmPreview.textContent='На принтеры нельзя направить больше полученной оплаты.';return}
  const balance=quote===''?'':Number(quote)<received?'Переплата: '+moneyFarm(received-Number(quote))+' · ':'Осталось оплатить: '+moneyFarm(Number(quote)-received)+' · ';
  farmPreview.textContent=balance+'На окупаемость: '+moneyFarm(distributed)+' · Не распределено: '+moneyFarm(received-distributed);
 };
 farmForm.addEventListener('input',updateFarm);farmForm.addEventListener('change',updateFarm);updateFarm();
}

// Upload each dropped/selected file separately; keep unsaved order edits intact.
const uploadForm=document.querySelector('[data-order-upload]');
if(uploadForm&&form){
 const zone=uploadForm.querySelector('[data-file-drop]'),fileInput=uploadForm.elements.attachment,status=uploadForm.querySelector('[data-upload-status]'),fileList=document.querySelector('[data-file-list]'),save=form.querySelector('button:not([type=button])');let busy=false;
 fileInput.multiple=true;uploadForm.querySelector('[data-upload-fallback]').hidden=true;
 async function sendFiles(files){
  if(busy||!files.length)return;
  busy=true;zone.classList.add('uploading');fileInput.disabled=true;if(save)save.disabled=true;
  let sent=0;
  try{
   for(const file of files){
    status.textContent='Загрузка '+(sent+1)+' из '+files.length+': '+file.name;
    const data=new FormData();data.append('sloy_csrf',uploadForm.elements.sloy_csrf.value);data.append('sloy_op','upload');data.append('upload_ajax','1');data.append('upload_revision',form.elements.revision.value);data.append('attachment',file);
    const response=await fetch(uploadForm.action,{method:'POST',body:data,credentials:'same-origin'});let result;
    try{result=await response.json()}catch{throw new Error('Сервер не подтвердил загрузку. Проверьте список файлов после обновления.')}
    if(!response.ok||!result.ok)throw new Error(result.error||'Не удалось загрузить файл.');
    form.elements.revision.value=String(result.revision);fileList.innerHTML=result.html;sent++;
   }
   status.textContent='Загружено: '+sent+' из '+files.length+'.';
  }catch(err){status.textContent='Загружено '+sent+' из '+files.length+'. '+err.message;}
  finally{busy=false;zone.classList.remove('uploading');fileInput.disabled=false;fileInput.value='';if(save)save.disabled=false;}
 }
 zone.addEventListener('dragover',event=>{event.preventDefault();if(!busy)zone.classList.add('drag-active')});
 zone.addEventListener('dragleave',()=>zone.classList.remove('drag-active'));
 zone.addEventListener('drop',event=>{event.preventDefault();zone.classList.remove('drag-active');sendFiles([...event.dataTransfer.files])});
 fileInput.addEventListener('change',()=>sendFiles([...fileInput.files]));
 uploadForm.addEventListener('submit',event=>{event.preventDefault();sendFiles([...fileInput.files])});
}

// Assembly rows are independent of material price calculations.
const partsList=document.querySelector('[data-part-list]');
if(partsList){
 const template=document.querySelector('[data-part-template]'),add=document.querySelector('[data-add-part]'),count=document.querySelector('[data-parts-count]');
 const refresh=()=>{count.textContent=String(partsList.children.length);add.disabled=partsList.children.length>=60};
 add.addEventListener('click',()=>{if(partsList.children.length>=60)return;partsList.append(template.content.cloneNode(true));const row=partsList.lastElementChild;row.open=true;row.querySelector('[name="part_name[]"]').focus();refresh()});
 partsList.addEventListener('input',event=>{if(event.target.name==='part_name[]')event.target.closest('[data-part-row]').querySelector('[data-part-title]').textContent=event.target.value.trim()||'Новая деталь'});
 partsList.addEventListener('click',event=>{const btn=event.target.closest('[data-remove-part]');if(btn){btn.closest('[data-part-row]').remove();refresh()}});
 refresh();
}

// Actual material rows for print records.
const usage=document.querySelector('[data-workshop-usage]');
if(usage){
 const add=document.querySelector('[data-workshop-add]'),template=document.querySelector('[data-workshop-template]');
 add.addEventListener('click',()=>{if(usage.children.length<40){usage.append(template.content.cloneNode(true));add.disabled=usage.children.length>=40}});
 usage.addEventListener('click',event=>{const btn=event.target.closest('[data-workshop-remove]');if(btn){btn.closest('[data-workshop-row]').remove();add.disabled=false}});
}

// Farm view preference changes only presentation; no server or printer data writes.
const farmGallery=document.querySelector('[data-farm-gallery]');
if(farmGallery){
 const layouts=[...document.querySelectorAll('[data-farm-layout]')],valid=['list','tiles','cards'],key='sloy.farm.layout';
 function setFarmLayout(layout){
  if(!valid.includes(layout))layout='cards';
  farmGallery.dataset.farmGallery=layout;
  for(const button of layouts)button.setAttribute('aria-pressed',String(button.dataset.farmLayout===layout));
 }
 let saved='cards';
 try{saved=localStorage.getItem(key)||saved}catch{}
 setFarmLayout(saved);
 for(const button of layouts)button.addEventListener('click',()=>{
  setFarmLayout(button.dataset.farmLayout);
  try{localStorage.setItem(key,farmGallery.dataset.farmGallery)}catch{}
 });
}
