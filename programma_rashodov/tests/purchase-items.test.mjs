import test from 'node:test';
import assert from 'node:assert/strict';
import {starter,addTransaction,purchaseBreakdown,summary} from '../src/core.mjs';
import {workbookRows} from '../src/xlsx-export.mjs';
const add=(s,id,items)=>addTransaction(s,{id,type:'expense',date:'2026-12-03',category:'groceries',value:'100',note:'булки и молоко',items});
test('item totals reconcile without duplicating spending; unknown remains unknown',()=>{let s=add(starter(),'a',[{name:'Молоко',amount:4000},{name:'Булка',amount:3000}]);s=add(s,'b',[{name:' молоко ',amount:5000}]);s=add(s,'c');const r=purchaseBreakdown(s.transactions);assert.equal(r.total,30000);assert.equal(r.unspecified,18000);assert.deepEqual(r.items.map(i=>[i.name,i.total]),[['Молоко',9000],['Булка',3000]]);assert.equal(summary(s,'2026-12').expense,30000);assert.equal(workbookRows(s,'2026-12').at(-1).rows.slice(1).reduce((a,r)=>a+r[4],0),300)});
test('reject over-allocation, preserve details when unrelated edit, allow explicit removal',()=>{let s=add(starter(),'a',[{name:'Булка',amount:3000}]);assert.throws(()=>add(s,'a',[{name:'Булка',amount:10001}]));s=add(s,'a');assert.equal(s.transactions[0].items[0].amount,3000);s=add(s,'a',[]);assert.equal(s.transactions[0].items,undefined);assert.throws(()=>add(s,'b',[{name:'',amount:100}]))});
