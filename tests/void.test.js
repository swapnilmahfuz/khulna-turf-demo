import test from 'node:test';
import assert from 'node:assert/strict';
import {confirmBooking,voidBooking,isActive,receiptText,DEMO_PIN,PIN_LOCK_MS} from '../domain.js';
const NOW=Date.parse('2026-12-01T00:00:00Z');
const hold={date:'2026-12-01',slot:4,until:NOW+300000};
const input={name:'Team A',mobile:'01712345678',discount:0,advance:500,method:'Cash',role:'Staff'};
const mk=()=>{const state={bookings:[]};state.bookings.push(confirmBooking(state,hold,input,NOW));return state;};

test('void needs a reason and the Owner PIN; works for Staff and Owner',()=>{
  for(const role of ['Staff','Owner']){
    const st=mk(),id=st.bookings[0].id;
    assert.throws(()=>voidBooking(st,id,{pin:DEMO_PIN,reason:'  ',role,now:NOW}),/reason/);
    assert.throws(()=>voidBooking(st,id,{pin:'000000',reason:'x',role,now:NOW}),/Wrong Owner PIN/);
    assert.throws(()=>voidBooking(st,id,{pin:'',reason:'x',role,now:NOW}),/Wrong Owner PIN/);
    assert.equal(isActive(st.bookings[0]),true);
    const b=voidBooking(st,id,{pin:DEMO_PIN,reason:' Customer cancelled ',role,now:NOW});
    assert.equal(b.status,'Voided');assert.equal(b.void.reason,'Customer cancelled');assert.equal(b.void.by,role);
  }
});
test('a voided booking is kept (never deleted) and cannot be voided twice',()=>{
  const st=mk();voidBooking(st,st.bookings[0].id,{pin:DEMO_PIN,reason:'x',role:'Staff',now:NOW});
  assert.equal(st.bookings.length,1);assert.throws(()=>voidBooking(st,st.bookings[0].id,{pin:DEMO_PIN,reason:'x',role:'Owner',now:NOW}),/already voided/);
  assert.throws(()=>voidBooking(st,'nope',{pin:DEMO_PIN,reason:'x',role:'Owner',now:NOW}),/not found/);
});
test('after a void the same slot can be booked again; before it, it cannot',()=>{
  const st=mk();
  assert.throws(()=>confirmBooking(st,hold,input,NOW+1000),/no longer available/);
  voidBooking(st,st.bookings[0].id,{pin:DEMO_PIN,reason:'x',role:'Staff',now:NOW});
  const again=confirmBooking(st,hold,input,NOW+2000);
  assert.ok(again);assert.notEqual(again.id,st.bookings[0].id);
});
test('5 wrong PINs lock voiding for 15 minutes, then it works again; a right PIN resets the count',()=>{
  const st=mk(),id=st.bookings[0].id;
  for(let i=0;i<3;i++)assert.throws(()=>voidBooking(st,id,{pin:'111111',reason:'x',role:'Staff',now:NOW}),/Wrong/);
  for(let i=3;i<4;i++)assert.throws(()=>voidBooking(st,id,{pin:'111111',reason:'x',role:'Staff',now:NOW}),/1 tries left/);
  assert.throws(()=>voidBooking(st,id,{pin:'111111',reason:'x',role:'Staff',now:NOW}),/locked for 15 minutes/);
  assert.throws(()=>voidBooking(st,id,{pin:DEMO_PIN,reason:'x',role:'Staff',now:NOW+60000}),/Try again in 14 minute/); // even the right PIN is refused while locked
  assert.equal(isActive(st.bookings[0]),true);
  assert.ok(voidBooking(st,id,{pin:DEMO_PIN,reason:'x',role:'Staff',now:NOW+PIN_LOCK_MS+1}));
});
test('a correct PIN resets the wrong-PIN counter',()=>{
  const st={bookings:[]};const a=confirmBooking(st,hold,input,NOW);st.bookings.push(a);
  const h2={...hold,slot:5};const b=confirmBooking(st,h2,input,NOW+5);st.bookings.push(b); // different ms → different id
  for(let i=0;i<4;i++)assert.throws(()=>voidBooking(st,a.id,{pin:'1',reason:'x',role:'Staff',now:NOW}));
  voidBooking(st,a.id,{pin:DEMO_PIN,reason:'x',role:'Staff',now:NOW});
  for(let i=0;i<4;i++)assert.throws(()=>voidBooking(st,b.id,{pin:'1',reason:'x',role:'Staff',now:NOW}),/Wrong/); // not locked yet: counter restarted
});
test('receipt text for sharing shows code, slot, amounts and void status',()=>{
  const st=mk(),b=st.bookings[0];const t=receiptText(b);
  assert.match(t,new RegExp(b.id));assert.match(t,/2026-12-01 12:00–13:30/);assert.match(t,/Paid ৳500/);assert.match(t,/Confirmed/);
  voidBooking(st,b.id,{pin:DEMO_PIN,reason:'x',role:'Owner',now:NOW});assert.match(receiptText(b),/VOIDED/);
  assert.doesNotMatch(receiptText(b),/01712345678|Team A/); // share text carries no name or mobile
});
