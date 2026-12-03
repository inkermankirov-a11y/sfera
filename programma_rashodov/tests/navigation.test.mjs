import test from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
const html=readFileSync(new URL('../index.html',import.meta.url),'utf8');
const app=readFileSync(new URL('../src/app.mjs',import.meta.url),'utf8');
test('главная — только два показателя и две кнопки',()=>{const home=html.match(/<section id="home">([\s\S]*?)<\/section>/)[1];assert.match(home,/id="expense"/);assert.match(home,/id="income"/);assert.match(home,/id="quick-expense"/);assert.match(home,/id="quick-income"/);assert.equal((home.match(/<button\b/g)||[]).length,2);for(const id of ['opening','saved','calendar','groups-report','excel-import','goal-info','balance'])assert(!home.includes('id="'+id+'"'))});
test('все JS-идентификаторы существуют в HTML, нет дубликатов',()=>{const ids=[...html.matchAll(/\bid="([^"]+)"/g)].map(x=>x[1]);assert.equal(ids.length,new Set(ids).size);for(const m of app.matchAll(/\$\('([^']+)'\)/g))assert(ids.includes(m[1]),m[1]);for(const p of ['home','reports','calendar-page','history','settings'])assert(html.includes('data-page="'+p+'"'))});
test('отчётный месяц не влияет на главную и сохранён ключ базы',()=>{assert.match(app,/function renderHome\(\)\{const current=today\(\)\.slice\(0,7\),r=summary\(state,current\)/);assert.match(app,/KEY as key/);const storage=readFileSync(new URL('../src/storage.mjs',import.meta.url),'utf8');assert.match(storage,/KEY='finance\.rashodov\.v1'/);assert.match(app,/quickEntry\('expense'\)/);assert.match(app,/quickEntry\('income'\)/)});
