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
