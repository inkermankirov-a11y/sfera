import test from 'node:test';
import assert from 'node:assert/strict';
import {HOME_PREFS_KEY,readHomePrefs,toggleHomePref,amountsHidden,toggleAmountsHidden} from '../src/home-prefs.mjs';
import {KEY} from '../src/storage.mjs';
import {starter,addTransaction,dayHistory,summary} from '../src/core.mjs';
function storage(){const m=new Map();return {getItem:k=>m.get(k)??null,setItem:(k,v)=>m.set(k,v)}}
test('видимость независима и сохраняется после повторного чтения',()=>{const s=storage();s.setItem(KEY,'financial-data');let p=readHomePrefs(s);assert.deepEqual(p,{expense:true,income:true});p=toggleHomePref(s,p,'expense');assert.deepEqual(readHomePrefs(s),{expense:false,income:true});p=toggleHomePref(s,readHomePrefs(s),'income');assert.deepEqual(readHomePrefs(s),{expense:false,income:false});toggleHomePref(s,p,'expense');assert.deepEqual(readHomePrefs(s),{expense:true,income:false});assert.equal(s.getItem(KEY),'financial-data')});
test('повреждённые настройки не мешают загрузке',()=>{const s=storage();for(const raw of ['bad','null','{"expense":false,"income":4}']){s.setItem(HOME_PREFS_KEY,raw);assert.equal(readHomePrefs(s).income,true)}});
test('за сегодня считаются только операции текущего дня',()=>{let s=starter();for(const [id,date,type,value,category] of [['1','2026-12-02','expense','50','groceries'],['2','2026-12-03','expense','100','groceries'],['3','2026-12-03','income','480','salary'],['4','2026-12','expense','10','groceries']])s=addTransaction(s,{id,date,type,value,category,note:''});const d=dayHistory(s,'2026-12-03');assert.equal(d.expense,10000);assert.equal(d.income,48000);assert.equal(summary(s,'2026-12').expense,16000)});

test('маска сумм сохраняется независимо от дневных переключателей и базы',()=>{const s=storage();s.setItem(KEY,'financial-data');assert.equal(amountsHidden(s),false);assert.equal(toggleAmountsHidden(s),true);assert.equal(amountsHidden(s),true);toggleHomePref(s,readHomePrefs(s),'expense');assert.equal(amountsHidden(s),true);assert.equal(readHomePrefs(s).expense,false);assert.equal(toggleAmountsHidden(s),false);assert.equal(readHomePrefs(s).expense,false);assert.equal(s.getItem(KEY),'financial-data')});
