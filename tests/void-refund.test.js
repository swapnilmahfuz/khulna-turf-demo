import test from 'node:test';
import assert from 'node:assert/strict';
import {confirmBooking,voidBooking,isActive,paidOn,refundOf,keptOf,receiptText,DEMO_PIN} from '../domain.js';
const NOW=Date.parse('2026-12-01T00:00:00+06:00');
const input={name:'Team A',mobile:'01712345678',discount:250,advance:500,method:'Cash',role:'Staff'}; // total 1550, paid 500
const mk=()=>{const st={bookings:[],expenses:[]};st.bookings.push(confirmBooking(st,{date:'2026-12-01',slot:5,until:NOW+3e5},input,NOW));return st;};
const V=(st,extra={})=>voidBooking(st,st.bookings[0].id,{pin:DEMO_PIN,reason:'Customer cancelled',role:'Staff',now:NOW,...extra});

test('void without refund: paid money is kept, nothing refunded',()=>{
  for(const refund of [undefined,null,{amount:0}]){const st=mk();const b=V(st,{refund});
    assert.equal(b.void.refund,null);assert.equal(refundOf(b),0);assert.equal(keptOf(b),500);assert.equal(paidOn(b),500);}
});
test('void with full refund: refunded = paid, kept = 0',()=>{
  const st=mk();const b=V(st,{refund:{amount:500,method:'Cash'}});
  assert.deepEqual(b.void.refund,{amount:500,method:'Cash'});assert.equal(refundOf(b),500);assert.equal(keptOf(b),0);assert.equal(isActive(b),false);
});
test('partial refund is the Staff/Owner business call: any amount from ৳1 to paid',()=>{
  for(const amt of [1,100,499,500]){const st=mk();const b=V(st,{role:amt%2?'Staff':'Owner',refund:{amount:amt,method:'Cash'}});assert.equal(refundOf(b),amt);assert.equal(keptOf(b),500-amt);assert.equal(b.void.by,amt%2?'Staff':'Owner');}
});
test('refund cannot exceed what was paid, must be whole taka',()=>{
  const st=mk();
  assert.throws(()=>V(st,{refund:{amount:501,method:'Cash'}}),/cannot be more than ৳500/);
  for(const a of [-5,2.5,NaN])assert.throws(()=>V(st,{refund:{amount:a,method:'Cash'}}),/whole number|at least/,String(a));
  assert.equal(isActive(st.bookings[0]),true); // nothing changed
});
test('refund method must be valid; non-cash needs a reference; reference is trimmed',()=>{
  const st=mk();
  assert.throws(()=>V(st,{refund:{amount:100,method:'Gold'}}),/refund payment method/);
  assert.throws(()=>V(st,{refund:{amount:100,method:'bKash',reference:'  '}}),/reference/);
  assert.equal(isActive(st.bookings[0]),true);
  const b=V(st,{refund:{amount:100,method:'bKash',reference:' TX9 '}});assert.deepEqual(b.void.refund,{amount:100,method:'bKash',reference:'TX9'});
});
test('the void PIN is required for the void (and so for its refund); a refund input error does not use up a PIN try',()=>{
  const st=mk();
  assert.throws(()=>V(st,{pin:'000000',refund:{amount:100,method:'Cash'}}),/Wrong void PIN. 4 tries left/);
  assert.equal(isActive(st.bookings[0]),true);assert.equal(st.bookings[0].void,undefined);
  assert.throws(()=>V(st,{refund:{amount:9999,method:'Cash'}}),/cannot be more/);   // input error: no PIN attempt consumed
  assert.throws(()=>V(st,{pin:'000000'}),/3 tries left/);
});
test('refund is recorded only inside the void: no expense rows, no later refund, no second void',()=>{
  const st=mk();V(st,{refund:{amount:200,method:'bKash',reference:'T1'}});
  assert.equal(st.expenses.length,0);
  assert.throws(()=>V(st,{refund:{amount:100,method:'Cash'}}),/already voided/); // no instalments / second refund
  assert.equal(refundOf(st.bookings[0]),200);
});
test('a booking with nothing paid has nothing to refund',()=>{
  const st=mk();st.bookings[0].due=st.bookings[0].total; // legacy booking with no payment
  assert.throws(()=>V(st,{refund:{amount:1,method:'Cash'}}),/cannot be more than ৳0/);
  assert.ok(V(st));
});
test('share text shows the refund result',()=>{
  const a=mk();V(a,{refund:{amount:400,method:'Cash'}});assert.match(receiptText(a.bookings[0]),/VOIDED · Refunded ৳400/);
  const b=mk();V(b);assert.match(receiptText(b.bookings[0]),/VOIDED · No refund/);
});
