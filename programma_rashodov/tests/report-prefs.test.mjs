import test from 'node:test';
import assert from 'node:assert/strict';
import {REPORT_PREFS_KEY,readReportExpanded,writeReportExpanded} from '../src/report-prefs.mjs';
import {KEY} from '../src/storage.mjs';
test('по умолчанию скрыто, выбор восстанавливается после обновления',()=>{const m=new Map([[KEY,'existing-data']]);const storage={getItem:k=>m.get(k)??null,setItem:(k,v)=>m.set(k,v)};assert.equal(readReportExpanded(storage),false);assert.equal(writeReportExpanded(storage,true),true);assert.equal(readReportExpanded(storage),true);assert.equal(writeReportExpanded(storage,false),false);assert.equal(readReportExpanded(storage),false);assert.equal(m.get(KEY),'existing-data');m.set(REPORT_PREFS_KEY,'bad');assert.equal(readReportExpanded(storage),false)});
