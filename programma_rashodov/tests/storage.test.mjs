import test from 'node:test';
import assert from 'node:assert/strict';
import {empty,starter,addTransaction} from '../src/core.mjs';
import {KEY,BACKUP_KEY,loadState,writeState,readState} from '../src/storage.mjs';
class Storage{constructor(){this.map=new Map();this.fail=null}getItem(k){return this.map.get(k)??null}setItem(k,v){if(this.fail===k)throw Error('quota');this.map.set(k,v)}}
const existing=()=>addTransaction(starter(),{id:'one',date:'2026-12-03',type:'expense',value:'123',category:'groceries',note:'test'});
test('данные предыдущих версий читаются по старому ключу',()=>{const s=new Storage(),old=existing();delete old.opening;delete old.saved;delete old.paydays;delete old.imports;s.setItem(KEY,JSON.stringify(old));assert.deepEqual(loadState(s).state,old)});
test('изменение оставляет предыдущую полную базу',()=>{const s=new Storage(),old=existing(),raw=writeState(s,old,null);const next={...old,saved:{'2026-12':1000}};writeState(s,next,raw);assert.deepEqual(readState(s.getItem(BACKUP_KEY)),old);assert.deepEqual(loadState(s).state,next)});
test('ошибка основной записи не теряет прошлые данные',()=>{const s=new Storage(),old=existing(),raw=writeState(s,old,null);s.fail=KEY;assert.throws(()=>writeState(s,empty(),raw));assert.deepEqual(loadState(s).state,old);assert.deepEqual(readState(s.getItem(BACKUP_KEY)),old)});
test('если резервная копия не записалась, основная остаётся нетронутой',()=>{const s=new Storage(),old=existing(),raw=writeState(s,old,null);s.fail=BACKUP_KEY;assert.throws(()=>writeState(s,empty(),raw));assert.deepEqual(loadState(s).state,old)});
test('другая вкладка не может незаметно перезаписать новые операции',()=>{const s=new Storage(),old=existing(),raw=writeState(s,old,null);const next={...old,saved:{'2026-12':1000}};writeState(s,next,raw);assert.throws(()=>writeState(s,empty(),raw));assert.deepEqual(loadState(s).state,next)});
test('восстановление повреждённой базы не затирает валидную копию',()=>{const s=new Storage(),old=existing(),raw=JSON.stringify(old);s.setItem(KEY,'bad');s.setItem(BACKUP_KEY,raw);assert.throws(()=>loadState(s));writeState(s,old,'bad',{restore:true});assert.equal(s.getItem(BACKUP_KEY),raw);assert.deepEqual(loadState(s).state,old)});
test('отсутствие основной базы при наличии копии не создаёт пустую',()=>{const s=new Storage();s.setItem(BACKUP_KEY,JSON.stringify(existing()));assert.throws(()=>loadState(s));assert.equal(s.getItem(KEY),null)});
