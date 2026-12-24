// Sloy: estimates are based only on supplied inputs; unknown prices are not invented.
export function estimate(x){
 const n=k=>{const v=x[k];return v===''||v===null||v===undefined?null:Number.isFinite(Number(v))&&Number(v)>=0?Number(v):null};
 const qty=n('qty'), grams=n('grams'), kg=n('kg'), waste=n('waste')??0, plate=n('plate')||1, plateHours=n('plateHours'), printRate=n('printRate'), extra=n('extra')??0, markup=n('markup')??0, design=x.model==='ready'?0:n('designHours'), rate=x.model==='ready'?0:n('designRate'), daily=n('daily')||8;
 const plates=qty>0?Math.ceil(qty/plate):null;
 const material=plates!==null&&grams!==null&&kg!==null?(qty*grams+plates*waste)*kg/1000:null;
 const printHours=plates!==null&&plateHours!==null?plates*plateHours:null;
 const printing=printHours!==null&&printRate!==null?printHours*printRate:null;
 const modeling=design!==null&&rate!==null?design*rate:null;
 const missing=[];if(!(qty>0))missing.push('тираж');if(grams===null||grams===0)missing.push('масса изделия');if(kg===null||kg===0)missing.push('цена пластика');if(plateHours===null||plateHours===0)missing.push('время печати стола');if(printRate===null)missing.push('ставка печати');if(x.model!=='ready'&&(design===null||rate===null))missing.push('часы и ставка моделирования');
 const complete=missing.length===0;const production=material===null||printing===null?null:material+printing+extra;const cost=complete?production+modeling:null;const suggested=cost===null?null:production*(1+markup/100)+modeling;const quote=n('quote');const final=quote!==null?quote:suggested;
 return {plates,material,printHours,printing,modeling,cost,suggested,final,unit:final!==null&&qty>0?final/qty:null,days:printHours!==null&&design!==null?Math.ceil((printHours+design)/daily):null,missing};
}
export function settlement({revenue,myCost=0,partnerCost=0,myQty=0,qty=1,mode='revenue',rate=50,receiver='partner',transferred=0}){
 let mine=mode==='unit'?myQty*rate:mode==='ownPercent'?revenue/qty*myQty*rate/100:mode==='profit'?myCost+(revenue-myCost-partnerCost)*rate/100:revenue*rate/100;
 const partner=revenue-mine;const due=receiver==='partner'?mine:-partner;return {mine,partner,myProfit:mine-myCost,partnerProfit:partner-partnerCost,due,remaining:due-transferred};
}