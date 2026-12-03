import test from 'node:test';
import assert from 'node:assert/strict';
import {empty,summary,daily} from '../src/core.mjs';
import {importTemplate,zipEntries} from '../src/excel.mjs';
function fixture(){const cells={};for(const [k,v] of Object.entries({A3:'ОБЯЗАТЕЛЬНЫЕ',D43:'ПРОДУКТЫ',D4:'Продукты',E4:'35',C45:'1',D45:'Хлеб',E45:'15',D46:'Молоко',E46:'20',J4:'Автобус',K4:'10',A28:'ЗП (10ое декабря)',A29:'ЗП (22ое декабря)',A30:'С прошлого месяца',B30:'100',B4:'5',B5:'2'}))cells[k]={value:v};return cells}
test('детализация продуктов без двойного учёта; перенос, зарплата, накопления',()=>{const s=importTemplate(empty(),fixture(),'2026-12'),r=summary(s,'2026-12');assert.equal(r.expense,4500);assert.equal(r.income,0);assert.equal(r.opening,9800);assert.equal(r.saved,500);assert.equal(r.balance,4800);assert.equal(s.transactions.length,3);assert.equal(daily(s,'2026-12').get(1).expense,3500);assert.deepEqual(s.paydays['2026-12'],[10,22]);assert.equal(s.transactions.filter(t=>t.date==='2026-12').length,1);assert.throws(()=>importTemplate(s,fixture(),'2026-12'))});
test('поступление зарплаты учитывается в нужный день, цель 10%',()=>{const c=fixture();c.B28={value:'500'};const s=importTemplate(empty(),c,'2026-12'),r=summary(s,'2026-12');assert.equal(r.income,50000);assert.equal(r.goal,5000);assert.equal(daily(s,'2026-12').get(10).salary,true)});
test('несовпадающий итог и ошибочный день отклоняются',()=>{const c=fixture();c.E4.value='36';assert.throws(()=>importTemplate(empty(),c,'2026-12'));c.E4.value='35';c.C45.value='32';assert.throws(()=>importTemplate(empty(),c,'2026-12'))});

test('контроль итогов Excel: доход, расход, остаток',()=>{const c=fixture();c.B37={value:'100'};c.B39={value:'52'};c.E27={value:'48'};assert.equal(summary(importTemplate(empty(),c,'2026-12'),'2026-12').balance,4800);c.E27.value='49';assert.throws(()=>importTemplate(empty(),c,'2026-12'))});
