import test from 'node:test';import assert from 'node:assert/strict';import {readFileSync} from 'node:fs';import {estimate,settlement} from '../calculators/sloy-core.mjs';
test('личные расходы не меняют выплату по доле выручки',()=>{const x={revenue:1050000,myCost:60000,rate:50,qty:1000,myQty:1000};const r=settlement(x);assert.equal(r.mine,525000);assert.equal(r.myProfit,465000);assert.equal(r.partnerProfit,525000);assert.equal(r.due,525000);assert.equal(settlement({...x,myCost:120000}).due,525000)});
test('фиксированная ставка, контрольный пример',()=>{const r=settlement({revenue:150,myCost:40,rate:100,myQty:1,qty:1,mode:'unit'});assert.equal(r.myProfit,60);assert.equal(r.partnerProfit,50);assert.equal(r.due,100)});
test('моделирование добавляет цену и срок; неизвестные ставки не выдумываются',()=>{const x={qty:100,grams:40,kg:1000,plate:10,plateHours:3,printRate:30,daily:8,markup:25,model:'new',designHours:4,designRate:500};const r=estimate(x);assert.equal(r.material,4000);assert.equal(r.printing,900);assert.equal(r.modeling,2000);assert.equal(r.suggested,8125);assert.equal(r.days,5);assert.equal(estimate({...x,designRate:''}).suggested,null);assert.equal(estimate({...x,model:'ready'}).suggested,6125)});
test('CRM имеет отдельную приватную базу, проверку партнёра и разрешения вложений',()=>{const p=readFileSync(new URL('../../hosting/index.php',import.meta.url),'utf8');const [prefix,json]=p.split('__halt_compiler();');const b=JSON.parse(json);assert(prefix.includes('function sloyCRM'));assert(prefix.includes(".'/sloy'"));assert(prefix.includes("($x['partnerUid']??'')!==$uid"));assert(prefix.includes("!empty($f['shared'])"));assert(prefix.includes('move_uploaded_file'));assert(b.html.includes('__SLOY_NAV__'));assert.equal(b.assets['src/sloy-core.mjs'],readFileSync(new URL('../calculators/sloy-core.mjs',import.meta.url),'utf8'))});

import {personalEstimate,jointEstimate} from '../calculators/sloy-core.mjs';
test('личный быстрый расчёт без партнёра',()=>{const r=personalEstimate({qty:1000,price:1050,grams:60,kg:1000});assert.equal(r.revenue,1050000);assert.equal(r.plastic,60000);assert.equal(r.profit,990000);assert.equal(personalEstimate({qty:1,price:'',grams:60,kg:1000}),null)});
test('совместный расчёт: контрольный пример и раздельные затраты',()=>{const x={qty:1000,myQty:1000,price:1050,plate:1,mode:'revenue',rate:50,receiver:'partner'};const r=jointEstimate(x,[{grams:60,kg:1000,payer:'me'}]);assert.equal(r.due,525000);assert.equal(r.myProfit,465000);assert.equal(r.partnerProfit,525000);assert.equal(jointEstimate(x,[{grams:60,kg:2000,payer:'me'}]).due,525000);const split=jointEstimate({...x,qty:10,myQty:7,price:100,plate:4,minutes:60,myRate:10,partnerRate:20},[{grams:20,kg:1000,waste:5,payer:'own'},{grams:10,kg:2000,waste:0,payer:'half'}]);assert.equal(split.myPlates,2);assert.equal(split.partnerPlates,1);assert.equal(split.myPlastic,250);assert.equal(split.partnerPlastic,165);assert.equal(split.myPrinting,20);assert.equal(split.partnerPrinting,20);assert.equal(split.totalCost,455);assert.equal(split.due,500)});

test('распределение выручки по тиражу меняет обе доли, фиксированный процент не меняется',()=>{const x={qty:1000,myQty:246,price:1050,plate:1,mode:'production',receiver:'partner'};const colors=[{grams:60,kg:1000,payer:'own'}];const r=jointEstimate(x,colors);assert.equal(r.revenue,1050000);assert.equal(r.mine,258300);assert.equal(r.partner,791700);assert.equal(r.myPlastic,14760);assert.equal(r.partnerPlastic,45240);assert.equal(r.due,258300);assert.equal(jointEstimate({...x,myQty:754},colors).mine,791700);assert.equal(jointEstimate({...x,mode:'revenue',rate:50},colors).mine,525000);assert.equal(jointEstimate({...x,myQty:0},colors).mine,0);assert.equal(jointEstimate({...x,myQty:1000},colors).partner,0)});

test('заказ: разные материалы и цвета, отходы на стол, согласованная цена отдельно',()=>{
 const rows=[{type:'PETG',color:'blue',grams:'30',kg:'1200',waste:'5'},{type:'PLA',color:'red',grams:'10',kg:'800',waste:'2'},{type:'PLA',color:'green',grams:'5',kg:'1000',waste:'0'}];
 const x={qty:2,plate:2,plateHours:3,printRate:30,model:'ready',quote:5500};
 const v=estimate(x,rows);assert.equal(v.material,105.6);assert.equal(v.final,5500);assert.equal(v.unit,2750);
 assert.equal(estimate(x,[...rows,{type:'PLA',color:'black',grams:'2',kg:'',waste:''}]).suggested,null);
 assert.equal(estimate({qty:2,plate:2,grams:45,kg:1000,model:'ready',plateHours:3,printRate:30}).material,90);
});

import {orderShareEstimate} from '../calculators/sloy-core.mjs';
test('доли выручки заказа не зависят от личных расходов, копейки сохраняются',()=>{
 const x={quote:'5500',shareMode:'split',ownerShare:'50'};
 assert.deepEqual(orderShareEstimate(x,400),{rate:50,mine:2750,partner:2750,material:400,afterMaterial:2350});
 assert.equal(orderShareEstimate({...x,ownerShare:'70'},120).mine,3850);
 assert.equal(orderShareEstimate({...x,shareMode:'solo'},400).mine,5500);
 assert.equal(orderShareEstimate({...x,shareMode:'unset'},400).mine,null);
 assert.equal(orderShareEstimate({...x,quote:''},400).mine,null);
 assert.equal(orderShareEstimate(x,null).afterMaterial,null);
 assert.equal(orderShareEstimate({...x,quote:'1.01'},0).mine,0.51);
 assert.equal(orderShareEstimate({...x,quote:'1.01'},0).partner,0.5);
 assert.equal(orderShareEstimate({...x,ownerShare:'101'},400).mine,null);
 assert.equal(orderShareEstimate({...x,ownerShare:'0'},400).afterMaterial,-400);
});

import {delegationEstimate} from '../calculators/sloy-core.mjs';
test('делегирование оплачивается из своей доли, а не из полной цены',()=>{
 const x={quote:'40000',shareMode:'split',ownerShare:'50',delegation_cost:'2000'};
 const rows=[{mode:'fixed',fee:'6000',paid:'1000',status:'assigned'},{mode:'percent',fee:'10',paid:'500',status:'ready'}];
 assert.deepEqual(delegationEstimate(x,rows,'20000'),{planned:8000,paid:1500,due:6500,left:10000,margin:50,cash:8500,items:[5000,1500]});
 assert.equal(delegationEstimate({...x,delegation_cost:''},rows).left,12000);
 assert.equal(delegationEstimate({...x,quote:''},rows).left,null);
 assert.equal(delegationEstimate(x,[{...rows[0],status:'cancelled'},rows[1]]).planned,3000);
 assert.equal(delegationEstimate(x,[{mode:'fixed',fee:'1000',paid:'1500'}]).planned,1500);
 assert.equal(delegationEstimate(x,[{mode:'percent',fee:'101'}]).left,null);
 assert.equal(delegationEstimate(x,[{mode:'fixed',fee:'25000'}]).left,-7000);
});
