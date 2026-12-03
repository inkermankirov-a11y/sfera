import test from 'node:test';
import assert from 'node:assert/strict';
import {receiptItem,starter,addTransaction,purchaseBreakdown} from '../src/core.mjs';
test('receipt quantity, discounts and fractional weight',()=>{assert.equal(receiptItem('Булка','2','45',true,'75').amount,7500);assert.equal(receiptItem('Мясо','0,750','200').amount,15000);assert.throws(()=>receiptItem('Булка','2','45',true,'100'));const i=receiptItem('Булка','2','45',true,'75');const s=addTransaction(starter(),{id:'a',date:'2026-12-03',type:'expense',category:'groceries',value:'75',items:[i]});assert.deepEqual(s.transactions[0].items,[i]);assert.equal(purchaseBreakdown(s.transactions).total,7500)});
