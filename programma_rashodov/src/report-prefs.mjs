export const REPORT_PREFS_KEY='finance.rashodov.report-prefs.v1';
export function readReportExpanded(storage){try{return storage.getItem(REPORT_PREFS_KEY)==='true'}catch{return false}}
export function writeReportExpanded(storage,expanded){if(typeof expanded!=='boolean')throw Error('Некорректная настройка видимости');storage.setItem(REPORT_PREFS_KEY,String(expanded));return expanded}
