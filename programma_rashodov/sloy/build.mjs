// Synchronize Sloy PHP and assets in the existing single-file Finance deployment.
// Keep the surrounding Finance PHP, HTML, other assets, and public URLs unchanged.
import { readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { resolve } from 'node:path';

const marker = '__halt_compiler();';
const sourceImport = "'../calculators/sloy-core.mjs'";
const hostedImport = "'./index.php?asset=src/sloy-core.mjs'";
const read = (path) => readFileSync(new URL(path, import.meta.url), 'utf8');

const serverStart = '/* Sloy CRM: deliberately isolated from personal-finance state.json. */';
const serverEnd = 'function bundle()';
const serverFiles = ['support.php', 'views.php', 'farm.php', 'farm-views.php', 'workshop.php', 'workshop-views.php', 'crm.php'];

function buildServer(prefix) {
  const start = prefix.indexOf(serverStart);
  const end = prefix.indexOf(serverEnd);
  if (start < 0 || end <= start ||
      prefix.indexOf(serverStart, start + 1) !== -1 ||
      prefix.indexOf(serverEnd, end + 1) !== -1) {
    throw new Error('Expected exactly one Sloy PHP block in Finance');
  }
  const server = serverFiles.map(name => {
    const source = read('./server/' + name);
    if (!source.startsWith('<?php\n') || !source.endsWith('\n')) {
      throw new Error('Invalid PHP source: ' + name);
    }
    return source.slice('<?php\n'.length);
  }).join('');
  if (!server.startsWith(serverStart)) throw new Error('Sloy PHP start marker is missing');
  return prefix.slice(0, start) + server + prefix.slice(end);
}

export function buildSloyBundle(original) {
  const offset = original.indexOf(marker);
  if (offset < 0) throw new Error('Finance bundle marker is missing');
  const end = offset + marker.length;
  const prefix = buildServer(original.slice(0, end));
  const bundle = JSON.parse(original.slice(end));
  if (!bundle.assets || typeof bundle.assets !== 'object') {
    throw new Error('Finance asset map is missing');
  }
  const frontend = read('./frontend/sloy.mjs');
  if (frontend.split(sourceImport).length !== 2) {
    throw new Error('Expected exactly one Sloy calculator import');
  }
  const assets = {
    'src/sloy-core.mjs': read('./calculators/sloy-core.mjs'),
    'src/sloy.mjs': frontend.replace(sourceImport, hostedImport),
    'src/sloy.css': read('./frontend/sloy.css'),
  };
  for (const [name, content] of Object.entries(assets)) {
    if (!Object.hasOwn(bundle.assets, name)) {
      throw new Error('Missing existing hosted asset: ' + name);
    }
    bundle.assets[name] = content;
  }
  return prefix + JSON.stringify(bundle);
}

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
  const options = process.argv.slice(2);
  if (options.length > 1 || (options.length === 1 && options[0] !== '--check')) {
    throw new Error('Usage: node sloy/build.mjs [--check]');
  }
  const target = new URL('../hosting/index.php', import.meta.url);
  const original = readFileSync(target, 'utf8');
  const result = buildSloyBundle(original);
  if (original === result) {
    console.log('Sloy bundle is synchronized');
  } else if (options[0] === '--check') {
    console.error('Sloy bundle is out of sync. Run node sloy/build.mjs');
    process.exitCode = 1;
  } else {
    writeFileSync(target, result);
    console.log('Sloy PHP and assets updated in hosting/index.php');
  }
}
