import test from 'node:test';
import assert from 'node:assert/strict';
import {CASH_TOLERANCE,cashDirection,dayFigures,openingCashFor,cashExpectedFor,countTotal,cashVerdict,saveCashCheck,checksFor,addCashMove,setOpeningCash,dailyReport,DENOMS} from '../domain.js';
const D='2026-12-01',NEXT='2026-12-02';
const at=(d,t)=>new Date(Date.parse(`${d}T${t}+06:00`)).toISOString();
const NOW=Date.parse('2026-12-01T22:00:00+06:00');
const bk=(id,date,total,pays,extra={})=>({id,name:'T'+id,mobile:'01712345678',date,slot:5,base:total,discount:0,total,due:total-pays.reduce((n,p)=>n+p.amount,0),advance:pays[0].amount,method:pays[0].method,created:pays[0].at,payments:pays,sms:{count:1},...extra});
const mk=()=>({bookings:[
  bk('A',D,1800,[{amount:500,method:'Cash',at:at(D,'10:00')},{amount:300,method:'bKash',at:at(D,'15:00')}]),
  bk('B',D,2200,[{amount:1000,method:'Cash',at:at(D,'11:00')}],{status:'Voided',void:{at:at(D,'12:00'),reason:'x',by:'Staff',refund:{amount:400,method:'Cash'}}}),
  bk('C',NEXT,1800,[{amount:700,method:'Cash',at:at(D,'23:30')},{amount:100,method:'Cash',at:at(NEXT,'00:30')}])], // booked for tomorrow, paid partly today and partly after midnight
  sales:[{id:'S1',date:D,at:at(D,'13:00'),total:200,method:'Cash',items:[]},{id:'S2',date:D,at:at(D,'14:00'),total:150,method:'Card',items:[]}],
  expenses:[{name:'Cleaning',amount:60,method:'Cash',date:D},{name:'Water',amount:40,method:'bKash',date:D},{name:'Old',amount:99,method:'Cash',date:'2026-11-30'}],
  cashChecks:[],cashMoves:[],cashOpenings:{}});

test('day figures keep methods separate and count each thing on its own day',()=>{
  const f=dayFigures(mk(),D);
  assert.equal(f.collected.Cash,500+1000+700);assert.equal(f.collected.bKash,300);               // voided booking B: money WAS received; C: only before midnight
  assert.equal(f.shop.Cash,200);assert.equal(f.shop.Card,150);
  assert.equal(f.refunded.Cash,400);assert.equal(f.spent.Cash,60);assert.equal(f.spent.bKash,40);
  assert.deepEqual(f.bookingSales,{count:1,value:1800}); // only A is active and dated D (B voided, C is tomorrow)
  assert.equal(f.outstanding,1800-800);assert.equal(f.voidedCount,1);assert.equal(f.shopCount,2);
  const g=dayFigures(mk(),NEXT);assert.equal(g.collected.Cash,100);assert.deepEqual(g.bookingSales,{count:1,value:1800});
});
test('expected cash = opening + cash in − cash expenses − cash refunds − removed + added; non-cash never counts',()=>{
  const st=mk();addCashMove(st,{date:D,type:'removed',amount:1000,reason:'Owner transfer',role:'Owner',now:NOW});addCashMove(st,{date:D,type:'added',amount:200,reason:'Float',role:'Owner',now:NOW});
  setOpeningCash(st,{date:D,amount:1460,role:'Owner',now:NOW});
  const e=cashExpectedFor(st,D);
  assert.equal(e.opening,1460);assert.equal(e.cashIn,2200+200);assert.equal(e.cashExpenses,60);assert.equal(e.cashRefunds,400);assert.equal(e.removed,1000);assert.equal(e.added,200);
  assert.equal(e.expected,1460+2400-60-400-1000+200);
});
test('opening cash: Owner override, else the last counted cash before the date, else 0',()=>{
  const st=mk();assert.deepEqual(openingCashFor(st,D),{amount:0,source:'No earlier count'});
  saveCashCheck(st,{date:'2026-11-29',denoms:{1000:1},others:50,role:'Staff',now:NOW});
  saveCashCheck(st,{date:'2026-11-30',denoms:{500:2},role:'Staff',now:NOW});
  assert.equal(openingCashFor(st,D).amount,1000);assert.match(openingCashFor(st,D).source,/2026-11-30/);   // the most recent earlier count
  assert.equal(openingCashFor(st,'2026-11-30').amount,1050);                                                // 29 Nov's count
  setOpeningCash(st,{date:D,amount:777,role:'Owner',now:NOW});assert.deepEqual(openingCashFor(st,D),{amount:777,source:'Set by Owner'});
});
test('counting: note value × quantity + others; whole numbers only',()=>{
  assert.equal(countTotal({1000:2,500:1,200:3,100:4,50:5,20:6,10:7,5:8},35),2000+500+600+400+250+120+70+40+35);
  assert.equal(countTotal({},0),0);assert.equal(DENOMS.length,8);
  for(const bad of [{1000:-1},{500:1.5},{100:NaN}])assert.throws(()=>countTotal(bad,0),/whole number/);
  assert.throws(()=>countTotal({},-5),/Others/);assert.throws(()=>countTotal({},2.5),/Others/);
});
test('verdict: 0 = Match (green); within ±৳100 = Tolerance (orange); more than ±৳100 = Mismatch (red); direction shows Short or Over',()=>{
  assert.equal(CASH_TOLERANCE,100);
  for(const [d,v,dir] of [[0,'Match',''],[1,'Tolerance','Over'],[-1,'Tolerance','Short'],[100,'Tolerance','Over'],[-100,'Tolerance','Short'],[101,'Mismatch','Over'],[-101,'Mismatch','Short'],[-3580,'Mismatch','Short'],[260,'Mismatch','Over']]){
    assert.equal(cashVerdict(d),v,String(d));assert.equal(cashDirection(d),dir,String(d));}
});
test('saving a count records expected, counted, difference, verdict, who and when; every save is kept',()=>{
  const st=mk();const e=cashExpectedFor(st,D).expected; // 0 + 2400 − 60 − 400 = 1940
  const r=saveCashCheck(st,{date:D,denoms:{1000:1,500:1,200:2,20:2},others:0,role:'Staff',now:NOW});
  assert.equal(e,1940);assert.equal(r.counted,1940);assert.equal(r.difference,0);assert.equal(r.verdict,'Match');assert.equal(r.by,'Staff');assert.equal(r.at,new Date(NOW).toISOString());
  const r2=saveCashCheck(st,{date:D,denoms:{1000:1},others:0,role:'Owner',now:NOW+60000});
  assert.equal(r2.difference,1000-1940);assert.equal(r2.verdict,'Mismatch');assert.equal(r2.direction,'Short');assert.equal(r2.by,'Owner');
  assert.equal(checksFor(st,D).length,2);assert.equal(r.denoms[1000],1);assert.equal(r.denoms[5],0);
  const over=saveCashCheck(st,{date:D,denoms:{1000:2},others:0,role:'Staff',now:NOW});assert.equal(over.verdict,'Tolerance');assert.equal(over.direction,'Over');assert.equal(over.difference,60);
  const edge=saveCashCheck(st,{date:D,denoms:{1000:2,100:1},others:0,role:'Staff',now:NOW});assert.equal(edge.difference,160);assert.equal(edge.verdict,'Mismatch'); // 160 over is beyond ±100
  const exact=saveCashCheck(st,{date:D,denoms:{1000:1,500:1,200:2,5:2},others:30,role:'Staff',now:NOW});assert.equal(exact.difference,0);assert.equal(exact.direction,'');
});
test('a bad count saves nothing; future dates are refused',()=>{
  const st=mk();
  assert.throws(()=>saveCashCheck(st,{date:D,denoms:{500:-2},role:'Staff',now:NOW}),/whole number/);
  assert.throws(()=>saveCashCheck(st,{date:'2026-12-02',denoms:{},role:'Staff',now:NOW}),/future/);
  assert.throws(()=>saveCashCheck(st,{date:'nope',denoms:{},role:'Staff',now:NOW}),/valid date/);
  assert.equal(st.cashChecks.length,0);
});
test('manual adjustments and the starting-cash override can be done by Staff AND Owner (R22); validation still applies; append-only',()=>{
  const st=mk();
  for(const bad of [0,-1,2.5,NaN])assert.throws(()=>addCashMove(st,{date:D,type:'removed',amount:bad,reason:'x',role:'Staff',now:NOW}),/whole number/);
  assert.throws(()=>addCashMove(st,{date:D,type:'removed',amount:100,reason:'  ',role:'Staff',now:NOW}),/reason/i);
  assert.throws(()=>addCashMove(st,{date:D,type:'oops',amount:100,reason:'x',role:'Owner',now:NOW}),/taken out or added/);
  assert.throws(()=>addCashMove(st,{date:'2026-12-02',type:'removed',amount:100,reason:'x',role:'Staff',now:NOW}),/future/);
  assert.throws(()=>setOpeningCash(st,{date:D,amount:-5,role:'Staff',now:NOW}),/Starting cash/);
  assert.equal(st.cashMoves.length,0);
  const m1=addCashMove(st,{date:D,type:'removed',amount:100,reason:'Savings',role:'Staff',now:NOW}),m2=addCashMove(st,{date:D,type:'added',amount:50,reason:'Float',role:'Owner',now:NOW});
  assert.equal(m1.by,'Staff');assert.equal(m2.by,'Owner');assert.notEqual(m1.id,m2.id);assert.equal(st.cashMoves.length,2);
  const o=setOpeningCash(st,{date:D,amount:300,role:'Staff',now:NOW});assert.equal(o.by,'Staff');assert.deepEqual(openingCashFor(st,D),{amount:300,source:'Set by Staff'});
  assert.equal(cashExpectedFor(st,D).expected,300+2400-60-400-100+50);
});
test('daily report: the PRD figures kept apart, digital totals per method, cash section and the latest saved check',()=>{
  const st=mk();saveCashCheck(st,{date:D,denoms:{1000:1,500:1,200:2,20:2},role:'Staff',now:NOW});
  const r=dailyReport(st,D,{role:'Owner',now:NOW});
  assert.equal(r.bookingSales,1800);assert.equal(r.bookingSalesCount,1);assert.equal(r.bookingCollections,2500);assert.equal(r.bookingOutstanding,1000);
  assert.equal(r.retailSales,350);assert.equal(r.retailCollections,350);assert.equal(r.refunds,400);assert.equal(r.expenses,100);assert.equal(r.voidedCount,1);
  assert.deepEqual(r.expenseList,[{name:'Cleaning',amount:60,method:'Cash'},{name:'Water',amount:40,method:'bKash'}]);assert.equal(r.cash.expected,1940);assert.equal(r.check.verdict,'Match');assert.equal(r.check.by,'Staff');assert.equal(r.checkStale,false);assert.equal(r.generatedBy,'Owner');
  const bk=r.digital.find(x=>x.method==='bKash'),cd=r.digital.find(x=>x.method==='Card');
  assert.deepEqual([bk.collected,bk.spent,bk.net],[300,40,260]);assert.deepEqual([cd.shop,cd.net],[150,150]);assert.equal(r.digital.some(x=>x.method==='Cash'),false);
  // a cash sale after the count makes the saved count stale
  st.sales.push({id:'S3',date:D,at:at(D,'20:00'),total:50,method:'Cash',items:[]});assert.equal(dailyReport(st,D,{now:NOW}).checkStale,true);
});
test('daily report without any count, and for a quiet day',()=>{
  const r=dailyReport({bookings:[],sales:[],expenses:[]},D,{now:NOW});
  assert.equal(r.check,null);assert.equal(r.cash.expected,0);assert.equal(r.bookingSales,0);assert.equal(r.checkCount,0);
  assert.throws(()=>dailyReport(mk(),'2026-12-02',{now:NOW}),/future/);
});

import {generateDailyReport,lastReport,reportIsOutdated,reportSignature} from '../domain.js';
test('generating the report saves it as the report of that date; nothing saved before',()=>{
  const st=mk();assert.equal(lastReport(st,D),null);assert.equal(reportIsOutdated(st,D,NOW),false);
  const rec=generateDailyReport(st,D,{role:'Staff',now:NOW});
  assert.equal(rec.count,1);assert.equal(rec.generatedBy,'Staff');assert.equal(rec.report.date,D);assert.equal(rec.report.bookingCollections,2500);assert.equal(lastReport(st,D),rec);
  assert.equal(lastReport(st,NEXT),null); // other dates are separate
});
test('it can be generated many times a day: each run replaces the previous one and counts up; Staff and Owner are equal',()=>{
  const st=mk();
  generateDailyReport(st,D,{role:'Staff',now:NOW});
  st.sales.push({id:'S9',date:D,at:at(D,'20:00'),total:50,method:'Cash',items:[]});
  const second=generateDailyReport(st,D,{role:'Owner',now:NOW+3600000});
  assert.equal(second.count,2);assert.equal(second.generatedBy,'Owner');assert.equal(second.report.retailSales,400);               // 350 + the new ৳50 sale
  assert.equal(lastReport(st,D).report.cash.expected,cashExpectedFor(st,D).expected);assert.equal(Object.keys(st.dailyReports).length,1); // one report per date
  assert.equal(generateDailyReport(st,D,{role:'Staff',now:NOW+7200000}).count,3);
});
test('the saved report is a snapshot: later changes do not alter it until it is generated again; outdated is detected',()=>{
  const st=mk();const rec=generateDailyReport(st,D,{role:'Staff',now:NOW});const before=reportSignature(rec.report);
  assert.equal(reportIsOutdated(st,D,NOW),false);
  st.sales.push({id:'S9',date:D,at:at(D,'20:00'),total:50,method:'Cash',items:[]});
  addCashMove(st,{date:D,type:'removed',amount:10,reason:'x',role:'Staff',now:NOW});
  assert.equal(reportSignature(lastReport(st,D).report),before);                    // still exactly as generated
  assert.equal(lastReport(st,D).report.retailSales,350);assert.equal(reportIsOutdated(st,D,NOW),true);
  generateDailyReport(st,D,{role:'Staff',now:NOW});assert.equal(reportIsOutdated(st,D,NOW),false);assert.equal(lastReport(st,D).report.retailSales,400);
});
test('saved reports keep the cash check that existed at generation time and survive a JSON round-trip (browser storage)',()=>{
  const st=mk();saveCashCheck(st,{date:D,denoms:{1000:1,500:1,200:2,20:2},role:'Staff',now:NOW});
  generateDailyReport(st,D,{role:'Owner',now:NOW});
  saveCashCheck(st,{date:D,denoms:{1000:1},role:'Staff',now:NOW+1000}); // a newer count after the report
  const back=JSON.parse(JSON.stringify(st));
  assert.equal(lastReport(back,D).report.check.counted,1940);assert.equal(lastReport(back,D).report.check.verdict,'Match');assert.equal(reportIsOutdated(back,D,NOW),true);
});
test('a report cannot be generated for a future date',()=>{assert.throws(()=>generateDailyReport(mk(),NEXT,{role:'Staff',now:NOW}),/future/);});
