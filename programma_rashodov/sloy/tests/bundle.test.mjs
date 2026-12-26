import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, existsSync } from 'node:fs';
import { buildSloyBundle } from '../build.mjs';

const marker = '__halt_compiler();';
const path = new URL('../../hosting/index.php', import.meta.url);
const content = readFileSync(path, 'utf8');
const split = content.indexOf(marker) + marker.length;
const prefix = content.slice(0, split);
const payload = JSON.parse(content.slice(split));

test('Sloy sources and hosted bundle are synchronized byte for byte', () => {
  assert.equal(buildSloyBundle(content), content);
  for (const name of ['sloy.mjs', 'sloy-core.mjs', 'sloy.css']) {
    assert.equal(existsSync(new URL('../../src/' + name, import.meta.url)), false);
  }
  assert.equal(existsSync(new URL('../../tests/sloy.test.mjs', import.meta.url)), false);
});

test('Sloy builder repairs stale Sloy assets without touching Finance or public paths', () => {
  const before = structuredClone(payload);
  const names = ['src/sloy.mjs', 'src/sloy-core.mjs', 'src/sloy.css'];
  for (const name of names) before.assets[name] = 'obsolete';
  const repaired = buildSloyBundle(prefix + JSON.stringify(before));
  assert.equal(repaired, content);
  assert.equal(repaired.slice(0, split), prefix);
  assert.deepEqual(JSON.parse(repaired.slice(split)), payload);
  assert.match(payload.assets['src/sloy.mjs'], /\.\/index\.php\?asset=src\/sloy-core\.mjs/);
});

test('Sloy PHP sources exactly reproduce the hosted server block', () => {
  const start = prefix.indexOf('/* Sloy CRM:');
  const end = prefix.indexOf('function bundle()');
  assert.ok(start >= 0 && end > start);
  const names = ['support.php', 'views.php', 'farm.php', 'farm-views.php', 'workshop.php', 'workshop-views.php', 'crm.php'];
  const sources = names.map(name => readFileSync(new URL('../server/' + name, import.meta.url), 'utf8'));
  for (const source of sources) assert.ok(source.startsWith('<?php\n'));
  assert.equal(sources.map(source => source.slice(6)).join(''), prefix.slice(start, end));
  const stale = prefix.slice(0, start) + '/* Sloy CRM: deliberately isolated from personal-finance state.json. */\n// stale\n' + prefix.slice(end);
  assert.equal(buildSloyBundle(stale + JSON.stringify(payload)), content);
});

test('Sloy routing, authorization and navigation keep the existing contracts', () => {
  const crm = readFileSync(new URL('../server/crm.php', import.meta.url), 'utf8');
  const views = readFileSync(new URL('../server/views.php', import.meta.url), 'utf8');
  const support = readFileSync(new URL('../server/support.php', import.meta.url), 'utf8');
  const route = prefix.indexOf("if(isset($_GET['sloy']))sloyCRM($private,$uid,$admin,$users);");
  assert.ok(route > prefix.indexOf('if(!$currentUser||!accountAllowed($currentUser))'));
  assert.ok(route > prefix.indexOf('$admin=isOwner($currentUser)'));
  assert.ok(route < prefix.indexOf("$db=$dir.'/state.json'"));
  assert.match(prefix, /\$admin\?'<a class="sloy-nav" href="\/finance\/\?sloy=1"/);
  assert.ok(payload.html.includes('__SLOY_NAV__'));
  assert.ok(views.includes('href="/finance/"'));
  assert.ok(!views.includes('&view=partners'));
  for (const view of ['clients', 'calc', 'farm', 'stock', 'models', 'stats']) assert.ok(views.includes('&view=' + view));
  assert.ok(crm.includes('sloyUrl($id,$isOwn?\'\':$owner)'));
  assert.ok(crm.includes("checkcsrf($_POST['sloy_csrf']??null)"));
  assert.ok(crm.includes("($x['partnerUid']??'')!==$uid"));
  assert.ok(support.includes("'/user-'.$owner.'/sloy'"));
  assert.ok(views.includes('/finance/index.php?asset=src/sloy.css'));
  assert.ok(views.includes('/finance/index.php?asset=src/sloy.mjs'));
});

test('Farm is an owner-only route and uses independent storage', () => {
  const crm = readFileSync(new URL('../server/crm.php', import.meta.url), 'utf8');
  const farm = readFileSync(new URL('../server/farm.php', import.meta.url), 'utf8');
  const views = readFileSync(new URL('../server/farm-views.php', import.meta.url), 'utf8');
  assert.match(crm, /view'\]\?\?''\)==='farm'\)\{if\(!\$isOwn\)fail\(403/);
  assert.match(farm, /\$root\.'\/farm\.json'/);
  assert.match(farm, /checkcsrf\(\$_POST\['sloy_csrf'\]\?\?null\)/);
  assert.match(farm, /locked\(\$path/);
  assert.match(views, /data-farm-preview/);
  assert.match(payload.assets['src/sloy.mjs'], /data-farm-preview/);
  assert.match(payload.assets['src/sloy.css'], /\.farm-card/);
});

test('Farm photos are embedded locally and every display mode is styled', () => {
  const css = payload.assets['src/sloy.css'];
  assert.match(css, /\.farm-photo-kingroon\{background-image:url\("data:image\/jpeg;base64,[A-Za-z0-9+/=]+"/);
  assert.match(css, /\.farm-photo-bambu-combo\{background-image:url\("data:image\/png;base64,[A-Za-z0-9+/=]+"/);
  for (const mode of ['list','tiles','cards']) assert.ok(css.includes('data-farm-gallery='+mode));
});

test('Farm display preferences restore, switch and tolerate blocked storage', async () => {
  const {runInNewContext} = await import('node:vm');
  const js = payload.assets['src/sloy.mjs'];
  const start = js.indexOf('// Farm view preference changes only presentation;');
  assert.ok(start > 0);
  const simulate = (saved, blocked=false) => {
    const gallery = {dataset:{}};
    const buttons = ['list','tiles','cards'].map(farmLayout=>({
      dataset:{farmLayout},setAttribute(key,value){this[key]=value},
      addEventListener(event,callback){this[event]=callback}
    }));
    const store = {getItem(){if(blocked)throw Error('blocked');return saved},
      setItem(key,value){if(blocked)throw Error('blocked');this.saved=value}};
    runInNewContext(js.slice(start), {document:{querySelector:()=>gallery,querySelectorAll:()=>buttons},localStorage:store});
    return {gallery,buttons,store};
  };
  const x = simulate('tiles');
  assert.equal(x.gallery.dataset.farmGallery,'tiles');
  assert.equal(x.buttons[1]['aria-pressed'],'true');
  x.buttons[0].click();
  assert.equal(x.gallery.dataset.farmGallery,'list');
  assert.equal(x.store.saved,'list');
  assert.equal(x.buttons[1]['aria-pressed'],'false');
  assert.equal(simulate('invalid').gallery.dataset.farmGallery,'cards');
  const y=simulate(null,true);
  y.buttons[1].click();
  assert.equal(y.gallery.dataset.farmGallery,'tiles');
});

test('Payment preview handles partial payment, two printers and rejects over-allocation', async () => {
  const {runInNewContext}=await import('node:vm');
  const js=payload.assets['src/sloy.mjs'];
  const start=js.indexOf('// Cash received and earmarked:');
  const end=js.indexOf('// Upload each dropped',start);
  assert.ok(start>0&&end>start);
  const fields=[{value:'500'},{value:''}];
  const form={elements:{revenue:{value:'500'}},querySelector:()=>({dataset:{farmQuote:'550000'}}),querySelectorAll:()=>fields,addEventListener(key,fn){this[key]=fn}};
  const preview={dataset:{},closest:()=>form};
  runInNewContext(js.slice(start,end),{document:{querySelector:()=>preview},money:n=>String(n)});
  assert.equal(preview.dataset.invalid,'0');
  assert.match(preview.textContent,/Осталось оплатить: 5000.*На окупаемость: 500.*Не распределено: 0/);
  fields[1].value='1';form.input();
  assert.equal(preview.dataset.invalid,'1');
  form.elements.revenue.value='5500';form.input();
  assert.equal(preview.dataset.invalid,'0');
  assert.match(preview.textContent,/Осталось оплатить: 0.*На окупаемость: 501/);
});

test('Order extensions stay compact, and file total is returned with the refreshed list', () => {
  const view = readFileSync(new URL('../server/views.php',import.meta.url),'utf8');
  const crm = readFileSync(new URL('../server/crm.php',import.meta.url),'utf8');
  const js=payload.assets['src/sloy.mjs'];
  assert.match(view,/pickup_date/);
  assert.match(view,/data-part-list/);
  assert.match(view,/data-part-template/);
  assert.match(view,/МБ всего/);
  assert.match(crm,/sloyFileList\(\$uploaded,\$id\)/);
  assert.match(js,/fileList\.innerHTML=result\.html/);
  assert.match(view,/rel="noopener noreferrer"/);
});

test('Workshop routes remain owner-only and actual usage rows are repeatable', () => {
  const crm = readFileSync(new URL('../server/crm.php', import.meta.url), 'utf8');
  assert.match(crm, /if\(!\$isOwn\)fail\(403,'Workshop access denied'\)/);
  assert.match(payload.assets['src/sloy.mjs'], /data-workshop-add/);
  assert.match(payload.assets['src/sloy.mjs'], /usage.children.length<40/);
});
