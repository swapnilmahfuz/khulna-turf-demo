import test from 'node:test';
import assert from 'node:assert/strict';
import {dayFigures,openingCashFor,cashExpectedFor,countTotal,cashVerdict,saveCashCheck,checksFor,addCashMove,setOpeningCash,dailyReport,DENOMS} from '../domain.js';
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
test('verdict: 0 = Match, negative = Short, positive = Over',()=>{assert.equal(cashVerdict(0),'Match');assert.equal(cashVerdict(-3580),'Short');assert.equal(cashVerdict(25),'Over');});
test('saving a count records expected, counted, difference, verdict, who and when; every save is kept',()=>{
  const st=mk();const e=cashExpectedFor(st,D).expected; // 0 + 2400 − 60 − 400 = 1940
  const r=saveCashCheck(st,{date:D,denoms:{1000:1,500:1,200:2,20:2},others:0,role:'Staff',now:NOW});
  assert.equal(e,1940);assert.equal(r.counted,1940);assert.equal(r.difference,0);assert.equal(r.verdict,'Match');assert.equal(r.by,'Staff');assert.equal(r.at,new Date(NOW).toISOString());
  const r2=saveCashCheck(st,{date:D,denoms:{1000:1},others:0,role:'Owner',now:NOW+60000});
  assert.equal(r2.difference,1000-1940);assert.equal(r2.verdict,'Short');assert.equal(r2.by,'Owner');
  assert.equal(checksFor(st,D).length,2);assert.equal(r.denoms[1000],1);assert.equal(r.denoms[5],0);
  const over=saveCashCheck(st,{date:D,denoms:{1000:2},others:0,role:'Staff',now:NOW});assert.equal(over.verdict,'Over');assert.equal(over.difference,60);
});
test('a bad count saves nothing; future dates are refused',()=>{
  const st=mk();
  assert.throws(()=>saveCashCheck(st,{date:D,denoms:{500:-2},role:'Staff',now:NOW}),/whole number/);
  assert.throws(()=>saveCashCheck(st,{date:'2026-12-02',denoms:{},role:'Staff',now:NOW}),/future/);
  assert.throws(()=>saveCashCheck(st,{date:'nope',denoms:{},role:'Staff',now:NOW}),/valid date/);
  assert.equal(st.cashChecks.length,0);
});
test('manual cash adjustments: Owner only, whole taka ≥ 1, reason required, append-only',()=>{
  const st=mk();
  assert.throws(()=>addCashMove(st,{date:D,type:'removed',amount:100,reason:'x',role:'Staff',now:NOW}),/Only the Owner/);
  assert.throws(()=>setOpeningCash(st,{date:D,amount:100,role:'Staff',now:NOW}),/Only the Owner/);
  for(const a of [0,-1,2.5,NaN])assert.throws(()=>addCashMove(st,{date:D,type:'removed',amount:a,reason:'x',role:'Owner',now:NOW}),/whole number/);
  assert.throws(()=>addCashMove(st,{date:D,type:'removed',amount:100,reason:'  ',role:'Owner',now:NOW}),/reason/i);
  assert.throws(()=>addCashMove(st,{date:D,type:'oops',amount:100,reason:'x',role:'Owner',now:NOW}),/taken out or added/);
  assert.throws(()=>addCashMove(st,{date:'2026-12-02',type:'removed',amount:100,reason:'x',role:'Owner',now:NOW}),/future/);
  assert.throws(()=>setOpeningCash(st,{date:D,amount:-5,role:'Owner',now:NOW}),/Starting cash/);
  assert.equal(st.cashMoves.length,0);
  const m1=addCashMove(st,{date:D,type:'removed',amount:100,reason:'Savings',role:'Owner',now:NOW}),m2=addCashMove(st,{date:D,type:'removed',amount:100,reason:'Savings',role:'Owner',now:NOW});
  assert.notEqual(m1.id,m2.id);assert.equal(st.cashMoves.length,2);
});
test('daily report: the PRD figures kept apart, digital totals per method, cash section and the latest saved check',()=>{
  const st=mk();saveCashCheck(st,{date:D,denoms:{1000:1,500:1,200:2,20:2},role:'Staff',now:NOW});
  const r=dailyReport(st,D,{role:'Owner',now:NOW});
  assert.equal(r.bookingSales,1800);assert.equal(r.bookingSalesCount,1);assert.equal(r.bookingCollections,2500);assert.equal(r.bookingOutstanding,1000);
  assert.equal(r.retailSales,350);assert.equal(r.retailCollections,350);assert.equal(r.refunds,400);assert.equal(r.expenses,100);assert.equal(r.voidedCount,1);
  assert.equal(r.cash.expected,1940);assert.equal(r.check.verdict,'Match');assert.equal(r.check.by,'Staff');assert.equal(r.checkStale,false);assert.equal(r.generatedBy,'Owner');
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
