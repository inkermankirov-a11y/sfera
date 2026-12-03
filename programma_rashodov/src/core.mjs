export const TYPES=['expense','income'];
export const uid=()=>globalThis.crypto.randomUUID();
export function today(d=new Date()){return [d.getFullYear(),String(d.getMonth()+1).padStart(2,'0'),String(d.getDate()).padStart(2,'0')].join('-')}
export function dateOK(s){if(typeof s!=='string'||!/^\d{4}-\d{2}-\d{2}$/.test(s)||s.slice(0,4)<'1900'||s.slice(0,4)>'9999')return false; const d=new Date(s+'T00:00:00Z');return !isNaN(+d)&&d.toISOString().slice(0,10)===s}
export function cents(value){const s=String(value).trim().replace(/\s/g,'').replace(',','.'); if(!/^\d{1,10}(\.\d{1,2})?$/.test(s))throw Error('Введите корректную сумму, до двух знаков после запятой');const [a,b='']=s.split('.');return Number(a)*100+Number(b.padEnd(2,'0'))}
export const empty=()=>({version:1,groups:[],categories:[],transactions:[],goals:{}});
export function starter(){return {...empty(),groups:[{id:'ess',type:'expense',name:'Обязательные расходы'},{id:'food',type:'expense',name:'Питание'},{id:'extra',type:'expense',name:'Дополнительные расходы'},{id:'inc',type:'income',name:'Доходы'}],categories:[{id:'rent',group:'ess',name:'ЖКХ'},{id:'net',group:'ess',name:'Связь и интернет'},{id:'groceries',group:'food',name:'Продукты'},{id:'cafe',group:'food',name:'Кафе и доставка'},{id:'other',group:'extra',name:'Прочее'},{id:'salary',group:'inc',name:'Зарплата'},{id:'work',group:'inc',name:'Дополнительный доход'}]}}
const str=(v,max=100)=>typeof v==='string'&&v.trim().length>0&&v.length<=max;
const amount=v=>Number.isSafeInteger(v)&&v>=0&&v<=999999999999;
function check(condition,message){if(!condition)throw Error(message)}
export function validate(s){check(s&&s.version===1&&Array.isArray(s.groups)&&Array.isArray(s.categories)&&Array.isArray(s.transactions)&&s.goals&&typeof s.goals==='object'&&!Array.isArray(s.goals),'Неподдерживаемый формат базы');
for(const list of [s.groups,s.categories,s.transactions])check(new Set(list.map(x=>x?.id)).size===list.length&&list.every(x=>x&&str(x.id,100)),'Повтор или отсутствие ID');
const g=new Map(s.groups.map(x=>[x.id,x])),c=new Map(s.categories.map(x=>[x.id,x]));
for(const x of s.groups)check(str(x.name)&&TYPES.includes(x.type),'Некорректная группа');
for(const x of s.categories)check(str(x.name)&&g.has(x.group),'Некорректная категория');
for(const x of s.transactions)check(dateOK(x.date)&&amount(x.amount)&&x.amount>0&&c.has(x.category)&&TYPES.includes(x.type)&&g.get(c.get(x.category).group).type===x.type&&typeof x.note==='string'&&x.note.length<=500,'Некорректная операция');
for(const [k,v] of Object.entries(s.goals))check(/^\d{4}-(0[1-9]|1[0-2])$/.test(k)&&amount(v),'Некорректная цель');
return s}
export function addTransaction(s,x){const t={id:x.id||uid(),date:x.date,type:x.type,amount:cents(x.value),category:x.category,note:String(x.note||'').trim()}; const next={...s,transactions:[...s.transactions.filter(v=>v.id!==t.id),t]};return validate(next)}
export function removeTransaction(s,id){return validate({...s,transactions:s.transactions.filter(x=>x.id!==id)})}
export function setGroup(s,x){const v={id:x.id||uid(),type:x.type,name:String(x.name||'').trim()};return validate({...s,groups:[...s.groups.filter(g=>g.id!==v.id),v]})}
export function setCategory(s,x){const v={id:x.id||uid(),group:x.group,name:String(x.name||'').trim()};return validate({...s,categories:[...s.categories.filter(c=>c.id!==v.id),v]})}
export function removeCategory(s,id){check(!s.transactions.some(x=>x.category===id),'Категория используется в операциях. Сначала перенесите эти операции.');return validate({...s,categories:s.categories.filter(x=>x.id!==id)})}
export function removeGroup(s,id){check(!s.categories.some(x=>x.group===id),'Сначала удалите или перенесите категории группы.');return validate({...s,groups:s.groups.filter(x=>x.id!==id)})}
export function summary(s,month){const rows=s.transactions.filter(x=>x.date.slice(0,7)===month).sort((a,b)=>b.date.localeCompare(a.date)||b.id.localeCompare(a.id));const groups=new Map(s.groups.map(x=>[x.id,x])),cats=new Map(s.categories.map(x=>[x.id,x]));let income=0,expense=0;const byGroup=Object.create(null),byCategory=Object.create(null);for(const x of rows){if(x.type==='income'){income+=x.amount;continue}expense+=x.amount;const cat=cats.get(x.category),group=groups.get(cat.group);byGroup[group.id]=(byGroup[group.id]||0)+x.amount;byCategory[cat.id]=(byCategory[cat.id]||0)+x.amount}return {rows,income,expense,balance:income-expense,goal:s.goals[month]||0,groups:Object.entries(byGroup).map(([id,total])=>({id,name:groups.get(id).name,total})).sort((a,b)=>b.total-a.total),categories:Object.entries(byCategory).map(([id,total])=>({id,name:cats.get(id).name,group:groups.get(cats.get(id).group).name,total})).sort((a,b)=>b.total-a.total)}}
