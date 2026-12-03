import {validate} from './core.mjs';
// Stable storage keys: never change these just because the application version changes.
export const KEY='finance.rashodov.v1';
export const BACKUP_KEY=KEY+'.previous';
export function readState(raw){if(raw===null)throw Error('База не найдена');return validate(JSON.parse(raw))}
export function loadState(storage){const raw=storage.getItem(KEY);if(raw===null&&storage.getItem(BACKUP_KEY)!==null)throw Error('Основная база отсутствует. Восстановите предыдущую копию.');return {raw,state:raw===null?null:readState(raw)}}
export function writeState(storage,next,expected,{restore=false}={}){validate(next);const current=storage.getItem(KEY);if(current!==expected)throw Error('Данные изменились в другой вкладке. Обновите страницу.');const serialized=JSON.stringify(next);if(current===serialized)return serialized;if(current!==null){let valid=false;try{readState(current);valid=true}catch(e){if(!restore)throw e}if(valid)storage.setItem(BACKUP_KEY,current)}storage.setItem(KEY,serialized);return serialized}
