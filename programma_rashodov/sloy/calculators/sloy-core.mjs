// Sloy: estimates are based only on supplied inputs; unknown prices are not invented.
export function estimate(x,rows=null){
 const n=k=>{const v=x[k];return v===''||v===null||v===undefined?null:Number.isFinite(Number(v))&&Number(v)>=0?Number(v):null};
 const qty=n('qty'), grams=n('grams'), kg=n('kg'), waste=n('waste')??0, plate=n('plate')||1, plateHours=n('plateHours'), printRate=n('printRate'), extra=n('extra')??0, markup=n('markup')??0, design=x.model==='ready'?0:n('designHours'), rate=x.model==='ready'?0:n('designRate'), daily=n('daily')||8;
 const plates=qty>0?Math.ceil(qty/plate):null;
 let material=plates!==null&&grams!==null&&kg!==null?(qty*grams+plates*waste)*kg/1000:null;
 const printHours=plates!==null&&plateHours!==null?plates*plateHours:null;
 const printing=printHours!==null&&printRate!==null?printHours*printRate:null;
 const modeling=design!==null&&rate!==null?design*rate:null;
 const missing=[];if(!(qty>0))missing.push('тираж');
 if(Array.isArray(rows)){
  const r=orderMaterialEstimate(rows,qty,plates);material=r.cost;
  if(r.grams===null||r.grams===0)missing.push('расход материалов');
  if(!r.priced)missing.push('цены материалов');
 }else{if(grams===null||grams===0)missing.push('масса изделия');if(kg===null||kg===0)missing.push('цена пластика');}if(plateHours===null||plateHours===0)missing.push('время печати стола');if(printRate===null)missing.push('ставка печати');if(x.model!=='ready'&&(design===null||rate===null))missing.push('часы и ставка моделирования');
 const complete=missing.length===0;const production=material===null||printing===null?null:material+printing+extra;const cost=complete?production+modeling:null;const suggested=cost===null?null:production*(1+markup/100)+modeling;const quote=n('quote');const final=quote!==null?quote:suggested;
 return {plates,material,printHours,printing,modeling,cost,suggested,final,unit:final!==null&&qty>0?final/qty:null,days:printHours!==null&&design!==null?Math.ceil((printHours+design)/daily):null,missing};
}
// Each row is per item; purge/support waste is per build plate.
export function orderMaterialEstimate(rows,qty,plates){
 const num=(v,empty=null)=>v===''||v===undefined||v===null?empty:Number.isFinite(Number(v))&&Number(v)>=0?Number(v):null;
 const active=rows.filter(r=>r.type!=='Не определён'||r.color||r.grams!==''||r.kg!==''||r.waste!=='');
 let grams=0,cost=0,waste=0,priced=active.length>0,valid=active.length>0;
 for(const r of active){const g=num(r.grams),k=num(r.kg),w=num(r.waste,0);
  if(g===null||w===null){valid=false;continue;}
  grams+=g;waste+=w;
  if(k===null||k===0)priced=false;else if(qty>0&&plates>0)cost+=(qty*g+plates*w)*k/1000;
 }
 return {grams:valid?grams:null,totalGrams:valid&&qty>0&&plates>0?qty*grams+plates*waste:null,priced,cost:valid&&priced&&qty>0&&plates>0?cost:null};
}
// Split the agreed gross price, keeping the total exact at kopeck precision.
export function orderShareEstimate(x,material=null){
 const hasQuote=x.quote!==''&&x.quote!==null&&x.quote!==undefined&&Number.isFinite(Number(x.quote))&&Number(x.quote)>=0&&Number(x.quote)<=1e9;
 const rate=x.shareMode==='solo'?100:x.shareMode==='split'&&x.ownerShare!==''&&x.ownerShare!==null&&x.ownerShare!==undefined&&Number.isInteger(Number(x.ownerShare))&&Number(x.ownerShare)>=0&&Number(x.ownerShare)<=100?Number(x.ownerShare):null;
 const total=hasQuote?Math.round(Number(x.quote)*100):null;
 const mine=total!==null&&rate!==null?Math.round(total*rate/100):null;
 const m=material!==null&&Number.isFinite(material)&&material>=0?Math.round(material*100):null;
 return {rate,mine:mine===null?null:mine/100,partner:mine===null?null:(total-mine)/100,material:m===null?null:m/100,afterMaterial:mine===null||m===null?null:(mine-m)/100};
}
export function settlement({revenue,myCost=0,partnerCost=0,myQty=0,qty=1,mode='revenue',rate=50,receiver='partner',transferred=0}){
 let mine=mode==='production'?revenue/qty*myQty:mode==='unit'?myQty*rate:mode==='ownPercent'?revenue/qty*myQty*rate/100:mode==='profit'?myCost+(revenue-myCost-partnerCost)*rate/100:revenue*rate/100;
 const partner=revenue-mine;const due=receiver==='partner'?mine:-partner;return {mine,partner,myProfit:mine-myCost,partnerProfit:partner-partnerCost,due,remaining:due-transferred};
}

const calcNum=(v,fallback=null)=>v===''||v===null||v===undefined?fallback:Number.isFinite(Number(v))&&Number(v)>=0?Number(v):null;
export function personalEstimate(x){
 const q=calcNum(x.qty),price=calcNum(x.price),g=calcNum(x.grams),kg=calcNum(x.kg);
 if(!Number.isInteger(q)||q<1||price===null||g===null||kg===null)return null;
 const material=q*g*kg/1000,revenue=q*price;
 const hours=calcNum(x.printHours,0),printRate=calcNum(x.printRate,0),designHours=calcNum(x.designHours,0),designRate=calcNum(x.designRate,0),other=calcNum(x.other,0),waste=calcNum(x.waste,0);
 if([hours,printRate,designHours,designRate,other,waste].includes(null))return null;
 const plastic=material+waste*kg/1000,printing=hours*printRate,modeling=designHours*designRate,cost=plastic+printing+modeling+other,profit=revenue-cost;
 return {revenue,plastic,printing,modeling,other,cost,profit,unitCost:cost/q,unitProfit:profit/q,perGram:g>0?price/g:null,hours:hours+designHours,margin:revenue>0?profit/revenue*100:null};
}
export function jointEstimate(x,colors){
 const q=calcNum(x.qty),myQty=calcNum(x.myQty),price=calcNum(x.price),plate=calcNum(x.plate,1),reject=calcNum(x.reject,0),minutes=calcNum(x.minutes,0),myRate=calcNum(x.myRate,0),partnerRate=calcNum(x.partnerRate,0),myOther=calcNum(x.myOther,0),partnerOther=calcNum(x.partnerOther,0),myDesign=calcNum(x.myDesign,0),partnerDesign=calcNum(x.partnerDesign,0),rate=x.mode==='production'?0:calcNum(x.rate),transferred=calcNum(x.transferred,0);
 if(!Number.isInteger(q)||q<1||!Number.isInteger(myQty)||myQty<0||myQty>q||!Number.isInteger(plate)||plate<1||reject===null||reject>=100||[price,minutes,myRate,partnerRate,myOther,partnerOther,myDesign,partnerDesign,rate,transferred].includes(null)||!['production','revenue','unit','ownPercent','profit'].includes(x.mode)||x.mode!=='unit'&&rate>100)return null;
 const partnerQty=q-myQty,attempts=n=>Math.ceil(n/(1-reject/100)),myAttempts=attempts(myQty),partnerAttempts=attempts(partnerQty),myPlates=Math.ceil(myAttempts/plate),partnerPlates=Math.ceil(partnerAttempts/plate);
 let myPlastic=0,partnerPlastic=0,grams=0,allGrams=0;
 for(const c of colors){const g=calcNum(c.grams),kg=calcNum(c.kg),w=calcNum(c.waste,0),share=calcNum(c.share,50);if(g===null||kg===null||w===null||share===null||share>100)return null;
 const mg=myAttempts*g+myPlates*w,pg=partnerAttempts*g+partnerPlates*w,m=mg*kg/1000,p=pg*kg/1000,total=m+p;
 grams+=g;allGrams+=mg+pg;
 if(c.payer==='me')myPlastic+=total;else if(c.payer==='partner')partnerPlastic+=total;else if(c.payer==='half'){myPlastic+=total/2;partnerPlastic+=total/2}else if(c.payer==='split'){myPlastic+=total*share/100;partnerPlastic+=total*(1-share/100)}else{myPlastic+=m;partnerPlastic+=p}
 }
 const myHours=myPlates*minutes/60,partnerHours=partnerPlates*minutes/60,myPrinting=myHours*myRate,partnerPrinting=partnerHours*partnerRate,myCost=myPlastic+myPrinting+myOther+myDesign,partnerCost=partnerPlastic+partnerPrinting+partnerOther+partnerDesign,revenue=q*price;
 const r=settlement({revenue,myCost,partnerCost,myQty,qty:q,mode:x.mode,rate,receiver:x.receiver,transferred:(x.receiver==='partner'?1:-1)*transferred});
 return {...r,revenue,myQty,partnerQty,myPlastic,partnerPlastic,myPrinting,partnerPrinting,myCost,partnerCost,myOther,partnerOther,myDesign,partnerDesign,myHours,partnerHours,grams,allGrams,myPlates,partnerPlates,unitPrice:price,gramPrice:grams>0?price/grams:null,totalCost:myCost+partnerCost,totalProfit:revenue-myCost-partnerCost};
}

// Delegates are paid out of the owner's share, not the customer's full price.
export function delegationEstimate(x, rows=[], received=null){
 const numeric=v=>v!==null&&v!==undefined&&v!==''&&Number.isFinite(Number(v))&&Number(v)>=0?Number(v):null;
 const cents=v=>numeric(v)===null?null:Math.round((Number(v)+Number.EPSILON)*100);
 const quote=cents(x.quote), rate=x.shareMode==='split'?Math.min(100,Math.max(0,Number(x.ownerShare)||0)):100;
 const own=quote===null?null:Math.round(quote*rate/100);
 let planned=0,paid=0,due=0,known=true;
 const items=rows.map(r=>{
  const p=cents(r.paid)??0;paid+=p;
  const amount=cents(r.fee);const fee=r.status==='cancelled'?0:amount===null?null:r.mode==='percent'?(amount>10000||own===null?null:Math.round(own*amount/10000)):amount;
  if(fee===null){known=false;return null;}
  planned+=Math.max(fee,p);due+=Math.max(0,fee-p);return Math.max(0,fee-p)/100;
 });
 const cost=cents(x.delegation_cost)??0,left=own===null||!known?null:own-planned-cost;
 const margin=left!==null&&own>0?100*left/own:null, cash=cents(received);
 return {planned:known?planned/100:null,paid:paid/100,due:known?due/100:null,left:left===null?null:left/100,margin,cash:cash===null?null:(Math.round(cash*rate/100)-paid)/100,items};
}
