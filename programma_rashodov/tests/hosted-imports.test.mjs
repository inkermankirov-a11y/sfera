import test from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
test('hosted relative module imports resolve through PHP asset endpoint',()=>{const php=readFileSync(new URL('../hosting/index.php',import.meta.url),'utf8');const b=JSON.parse(php.split('__halt_compiler();')[1]);for(const [name,source] of Object.entries(b.assets)){if(!name.endsWith('.mjs'))continue;for(const m of source.matchAll(/\bfrom\s+['"](\.\/[^'"]+)['"]/g)){assert(m[1].startsWith('./index.php?asset='),name+': '+m[1]);assert(Object.hasOwn(b.assets,m[1].slice('./index.php?asset='.length)),m[1])}}});
