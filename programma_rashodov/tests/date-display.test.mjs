import test from 'node:test';
import assert from 'node:assert/strict';
import {formatDate} from '../src/core.mjs';
test('Russian display dates without changing ISO storage',()=>{assert.equal(formatDate('2026-12-03'),'03.12.2026');assert.equal(formatDate('2026-12'),'12.2026 (без точной даты)');assert.equal(formatDate('2026-02-31'),'Без точной даты')});
