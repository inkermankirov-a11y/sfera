export const HOME_PREFS_KEY='finance.rashodov.home-prefs.v1';
export function readHomePrefs(storage){try{const p=JSON.parse(storage.getItem(HOME_PREFS_KEY)||'{}');return {expense:p?.expense!==false,income:p?.income!==false}}catch{return {expense:true,income:true}}}
export function amountsHidden(storage){try{return JSON.parse(storage.getItem(HOME_PREFS_KEY)||'{}')?.amountsHidden===true}catch{return false}}
export function toggleAmountsHidden(storage){const next=!amountsHidden(storage);storage.setItem(HOME_PREFS_KEY,JSON.stringify({...readHomePrefs(storage),amountsHidden:next}));return next}
export function toggleHomePref(storage,prefs,type){if(!['expense','income'].includes(type))throw Error('Неизвестный показатель');const next={...prefs,[type]:!prefs[type]};storage.setItem(HOME_PREFS_KEY,JSON.stringify({...next,amountsHidden:amountsHidden(storage)}));return next}
