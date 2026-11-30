import test from 'node:test';
import assert from 'node:assert/strict';
import {confirmBooking,voidBooking,addRefundExpense,refundable,refundableBookings,paidOn,DEMO_PIN,setVoidPin} from '../domain.js';
const NOW=Date.parse('2026-12-01T00:00:00Z');
const input={name:'Team A',mobile:'01712345678',discount:250,advance:500,method:'Cash',role:'Staff'};
const mk=()=>{const st={bookings:[],expenses:[]};const a=confirmBooking(st,{date:'2026-12-01',slot:5,until:NOW+3e5},input,NOW);st.bookings.push(a);
  const b=confirmBooking(st,{date:'2026-12-01',slot:6,until:NOW+3e5},{...input,name:'Team B'},NOW+7);st.bookings.push(b);return st;};
const void_=(st,i)=>voidBooking(st,st.bookings[i].id,{pin:DEMO_PIN,reason:'x',role:'Staff',now:NOW});

test('only voided bookings with money paid appear in the refund list',()=>{
  const st=mk();assert.deepEqual(refundableBookings(st),[]);                       // nothing voided yet
  void_(st,0);assert.deepEqual(refundableBookings(st).map(b=>b.name),['Team A']);   // Team B still active
  assert.equal(paidOn(st.bookings[0]),500);assert.equal(refundable(st,st.bookings[0]),500);assert.equal(refundable(st,st.bookings[1]),0);
});
test('refunding an active booking is rejected; unknown booking is rejected',()=>{
  const st=mk();
  assert.throws(()=>addRefundExpense(st,{bookingId:st.bookings[0].id,amount:100,method:'Cash',role:'Owner',pin:DEMO_PIN,now:NOW}),/Only voided/);
  assert.throws(()=>addRefundExpense(st,{bookingId:'nope',amount:100,method:'Cash',role:'Owner',pin:DEMO_PIN,now:NOW}),/Choose a voided/);
  assert.equal(st.expenses.length,0);
});
test('Owner refund (with PIN): category Refund, linked to the booking, dated by operational date',()=>{
  const st=mk();void_(st,0);
  const e=addRefundExpense(st,{bookingId:st.bookings[0].id,amount:400,method:'Cash',role:'Owner',pin:DEMO_PIN,now:Date.parse('2026-12-02T20:00:00Z')});
  assert.equal(e.category,'Refund');assert.equal(e.bookingId,st.bookings[0].id);assert.equal(e.amount,400);assert.equal(e.method,'Cash');assert.equal(e.date,'2026-12-02');assert.match(e.name,/Refund · KT-.* · Team A/);
  assert.equal(st.expenses.length,1);assert.equal(refundable(st,st.bookings[0]),100);
});
test('refund can be split but never exceeds what was paid',()=>{
  const st=mk();void_(st,0);const id=st.bookings[0].id;
  addRefundExpense(st,{bookingId:id,amount:300,method:'Cash',role:'Owner',pin:DEMO_PIN,now:NOW});
  assert.throws(()=>addRefundExpense(st,{bookingId:id,amount:201,method:'Cash',role:'Owner',pin:DEMO_PIN,now:NOW}),/at most ৳200/);
  addRefundExpense(st,{bookingId:id,amount:200,method:'Cash',role:'Owner',pin:DEMO_PIN,now:NOW});
  assert.equal(refundable(st,st.bookings[0]),0);assert.deepEqual(refundableBookings(st),[]);
  assert.throws(()=>addRefundExpense(st,{bookingId:id,amount:1,method:'Cash',role:'Owner',pin:DEMO_PIN,now:NOW}),/Nothing left/);
  assert.equal(st.expenses.length,2);
});
test('amount must be a whole taka ≥ 1; method valid; non-cash needs a reference',()=>{
  const st=mk();void_(st,0);const id=st.bookings[0].id;
  for(const a of [0,-5,2.5,NaN])assert.throws(()=>addRefundExpense(st,{bookingId:id,amount:a,method:'Cash',role:'Owner',pin:DEMO_PIN,now:NOW}),/whole number/,String(a));
  assert.throws(()=>addRefundExpense(st,{bookingId:id,amount:100,method:'Gold',role:'Owner',pin:DEMO_PIN,now:NOW}),/payment method/);
  assert.throws(()=>addRefundExpense(st,{bookingId:id,amount:100,method:'bKash',reference:'  ',role:'Owner',pin:DEMO_PIN,now:NOW}),/reference/);
  const e=addRefundExpense(st,{bookingId:id,amount:100,method:'bKash',reference:' TX123 ',role:'Owner',pin:DEMO_PIN,now:NOW});assert.equal(e.reference,'TX123');
});
test('Staff AND Owner must enter the void PIN to refund; wrong or missing PIN records nothing and counts towards the lockout',()=>{
  const st=mk();void_(st,0);const id=st.bookings[0].id;
  assert.throws(()=>addRefundExpense(st,{bookingId:id,amount:100,method:'Cash',role:'Staff',now:NOW}),/Wrong void PIN/);
  assert.throws(()=>addRefundExpense(st,{bookingId:id,amount:100,method:'Cash',role:'Staff',pin:'000000',now:NOW}),/Wrong void PIN/);
  assert.equal(st.expenses.length,0);
  assert.ok(addRefundExpense(st,{bookingId:id,amount:100,method:'Cash',role:'Staff',pin:DEMO_PIN,now:NOW}));
  assert.throws(()=>addRefundExpense(st,{bookingId:id,amount:100,method:'Cash',role:'Owner',now:NOW}),/Wrong void PIN/);
  assert.throws(()=>addRefundExpense(st,{bookingId:id,amount:100,method:'Cash',role:'Owner',pin:'000000',now:NOW}),/Wrong void PIN/);
  assert.ok(addRefundExpense(st,{bookingId:id,amount:100,method:'Cash',role:'Owner',pin:DEMO_PIN,now:NOW}));
  // the changed PIN is the one Staff need
  setVoidPin(st,{role:'Owner',current:DEMO_PIN,next:'482913',now:NOW});
  assert.throws(()=>addRefundExpense(st,{bookingId:id,amount:50,method:'Cash',role:'Staff',pin:DEMO_PIN,now:NOW}),/Wrong void PIN/);
  assert.ok(addRefundExpense(st,{bookingId:id,amount:50,method:'Cash',role:'Staff',pin:'482913',now:NOW}));
});
test('voiding does not create any refund or expense by itself',()=>{const st=mk();void_(st,0);assert.equal(st.expenses.length,0);assert.equal(st.bookings[0].status,'Voided');});
