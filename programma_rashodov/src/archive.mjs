// Workbook originals remain on this device. No network request is made.
const DB='finance.rashodov.files.v1', STORE='workbooks';
function open(){return new Promise((resolve,reject)=>{if(!globalThis.indexedDB){reject(Error('Браузер не поддерживает хранение Excel'));return}const r=indexedDB.open(DB,1);r.onupgradeneeded=()=>{if(!r.result.objectStoreNames.contains(STORE))r.result.createObjectStore(STORE,{keyPath:'month'})};r.onsuccess=()=>{r.result.onversionchange=()=>r.result.close();resolve(r.result)};r.onerror=()=>reject(r.error);r.onblocked=()=>reject(Error('Хранилище Excel занято другой вкладкой'))})}
async function request(mode,fn){const db=await open();try{return await new Promise((resolve,reject)=>{const tx=db.transaction(STORE,mode),r=fn(tx.objectStore(STORE));tx.oncomplete=()=>resolve(r.result);tx.onerror=()=>reject(tx.error||r.error);tx.onabort=()=>reject(tx.error||Error('Не удалось сохранить Excel'))})}finally{db.close()}}
export const listWorkbooks=()=>request('readonly',s=>s.getAll());
export const getWorkbook=month=>request('readonly',s=>s.get(month));
export function storeWorkbook(month,file){return request('readwrite',s=>s.put({month,name:file.name,blob:file,savedAt:new Date().toISOString()}))}
