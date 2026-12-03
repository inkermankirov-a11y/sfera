import test from 'node:test';
import assert from 'node:assert/strict';
import {starter,addTransaction,workFood,empty,summary} from '../src/core.mjs';
import {buildXlsx,workbookRows,monthlyLayout} from '../src/xlsx-export.mjs';
const seed=()=>addTransaction(starter(),{id:'t',date:'2026-12-03',type:'expense',value:'123,45',category:'food-work-shop',note:'<test> & =1+1'});
test('выгрузка включает текущие расходы и новые подкатегории без дублей',()=>{const s=seed(),sheets=workbookRows(s,'2026-12');assert.equal(sheets[1].rows[1][4],'Магазинчик у работы');assert.equal(sheets[1].rows[1][5],123.45);assert.equal(sheets[0].rows[1][3].value,123.45);assert(sheets[3].rows.some(r=>r[2]==='Столовая у работы'));assert.equal(summary(s,'2026-12').expense,12345)});
test('добавление еды у работы не меняет операции и не дублирует категории',()=>{let s=seed();const before=JSON.stringify(s.transactions);s=workFood(s);const n=s.categories.length;s=workFood(s);assert.equal(s.categories.length,n);assert.equal(JSON.stringify(s.transactions),before);assert.equal(workFood(empty(),{create:true}).categories.length,2)});
test('XLSX — ZIP с корректными локальными и центральными заголовками, XML и формулами',()=>{const a=buildXlsx(seed(),'2026-12'),v=new DataView(a.buffer),e=a.length-22;assert.equal(v.getUint32(0,true),0x04034b50);assert.equal(v.getUint32(e,true),0x06054b50);assert.equal(v.getUint16(e+10,true),15);const txt=new TextDecoder().decode(a);for(const x of ['[Content_Types].xml','xl/workbook.xml','xl/worksheets/sheet5.xml','Магазинчик у работы','&lt;test&gt; &amp; =1+1','SUMIFS(','<f>'])assert(txt.includes(x),x);assert.equal(v.getUint32(v.getUint32(e+16,true),true),0x02014b50)});
test('суммы и исходные данные не изменяются при экспорте',()=>{const s=seed(),before=JSON.stringify(s);buildXlsx(s,'2026-12');assert.equal(JSON.stringify(s),before)});

test('категория Продукты включает все подкатегории',()=>{let s=seed();s=addTransaction(s,{id:'t2',date:'2026-12-03',type:'expense',value:'200',category:'food-work-canteen',note:''});const rows=workbookRows(s,'2026-12')[5].rows;assert.equal(rows.find(r=>r[2]==='Продукты')[3].value,323.45)});

test('original horizontal monthly layout reconciles totals',()=>{const s=seed(),m=monthlyLayout(s,'2026-12');assert.equal(m.name,'12.2026');assert.equal(m.rows[0][0],'ИТОГО');assert.equal(m.rows[2][0],'ОБЯЗАТЕЛЬНЫЕ');assert(m.merges.length>=2);const sum=m.rows[0].filter(v=>v&&typeof v==='object').reduce((n,v)=>n+v.value,0);assert.equal(sum,123.45);assert(m.rows.some(r=>r.includes('ПОДРОБНОСТИ ПОКУПОК')))});
