import test from 'node:test';
import assert from 'node:assert/strict';
import {empty,starter,validate,cents,dateOK,summary,addTransaction,removeTransaction,setGroup,setCategory,removeCategory,removeGroup,dayHistory} from '../src/core.mjs';
const add=(s,x={})=>addTransaction(s,{id:'t1',type:'expense',date:'2026-12-03',value:'125,50',category:'groceries',note:'Еда',...x});
test('точное преобразование суммы',()=>{assert.equal(cents('1 234,56'),123456);assert.equal(cents('0.01'),1);for(const x of ['-2','1.234','2e5','NaN',''])assert.throws(()=>cents(x))});
test('валидные даты',()=>{assert(dateOK('2024-02-29'));assert(!dateOK('2026-02-29'));assert(!dateOK('2026-13-01'))});
test('чистый старт',()=>assert.deepEqual(validate(empty()).transactions,[]));
test('суммы месяца и разбивка',()=>{let s=add(starter());s=add(s,{id:'t2',type:'income',category:'salary',value:'1000'});s=add(s,{id:'t3',date:'2027-01-01',value:'50'});const r=summary(s,'2026-12');assert.equal(r.income,100000);assert.equal(r.expense,12550);assert.equal(r.balance,87450);assert.equal(r.groups[0].name,'Продукты');assert.equal(r.categories[0].total,12550);assert.equal(r.rows.length,2)});
test('изменение не создаёт дубликат',()=>{const s=add(add(starter()),{value:'50'});assert.equal(s.transactions.length,1);assert.equal(s.transactions[0].amount,5000)});
test('удаление операции',()=>assert.equal(removeTransaction(add(starter()),'t1').transactions.length,0));
test('отклонение нуля, неверной категории и типа',()=>{for(const x of [{value:'0'},{category:'invalid'},{category:'salary'},{date:'2026-02-31'}])assert.throws(()=>add(starter(),x))});
test('группа и категория с нуля',()=>{let s=setGroup(empty(),{id:'g',name:'Мои расходы',type:'expense'});s=setCategory(s,{id:'c',group:'g',name:'Покупки'});assert.equal(add(s,{category:'c'}).transactions.length,1)});
test('переименование и перенос сохраняют историю',()=>{let s=add(starter());s=setGroup(s,{id:'food',name:'Еда',type:'expense'});assert.equal(summary(s,'2026-12').groups[0].name,'Еда');s=setCategory(s,{id:'groceries',group:'extra',name:'Магазин'});assert.equal(summary(s,'2026-12').groups[0].name,'Прочее')});
test('защита связанной истории',()=>{const s=add(starter());assert.throws(()=>removeCategory(s,'groceries'));assert.throws(()=>removeGroup(s,'food'));assert.throws(()=>setGroup(s,{id:'food',name:'Еда',type:'income'}))});
test('резервная копия и проверка целостности',()=>{const s=add(starter());assert.deepEqual(validate(JSON.parse(JSON.stringify(s))),s);assert.throws(()=>validate({...s,transactions:[...s.transactions,...s.transactions]}));assert.throws(()=>validate({...s,goals:{'2026-12':-1}}))});

test('произвольные ID не ломают группировку',()=>{let s=setGroup(empty(),{id:'__proto__',type:'expense',name:'Группа'});s=setCategory(s,{id:'constructor',group:'__proto__',name:'Категория'});s=add(s,{category:'constructor'});assert.equal(summary(s,'2026-12').groups[0].total,12550);assert.equal(summary(s,'2026-12').categories[0].total,12550)});

test('остаток переносится, накопления не считаются расходами',()=>{let s=add(starter());s.opening={'2026-12':50000};s.saved={'2026-12':10000};let r=summary(s,'2026-12');assert.equal(r.balance,27450);assert.equal(r.income,0);assert.equal(r.expense,12550);assert.equal(summary(s,'2027-01').opening,27450)});

test('история внутри дня сохраняет порядок внесения, даже если идентификаторы обратные',()=>{let s=add(starter(),{id:'z'});s=add(s,{id:'a',type:'income',category:'salary',value:'50'});s=add(s,{id:'m'});s=add(s,{id:'old',date:'2026-12-02'});assert.deepEqual(summary(s,'2026-12').rows.map(t=>t.id),['z','a','m','old']);assert.deepEqual(dayHistory(s,'2026-12-03').rows.map(t=>t.id),['z','a','m']);assert.equal(dayHistory(s,'2026-12-03').income,5000);assert.equal(dayHistory(s,'2026-12-03').expense,25100);s=add(s,{id:'z',value:'1'});assert.deepEqual(dayHistory(s,'2026-12-03').rows.map(t=>t.id),['z','a','m']);assert.deepEqual(dayHistory(s,'2026-12-04').rows,[])});
