import test from 'node:test';
import assert from 'node:assert/strict';
import {daySummary} from '../domain.js';
const at=s=>Date.parse(s+'+06:00');
const bk=(id,date,slot,extra={})=>({id,date,slot,name:'A',mobile:'01712345678',total:1800,due:1800,advance:0,payments:[],...extra});

test('an empty day: every slot is available',()=>{
  assert.deepEqual(daySummary({bookings:[],holds:[],blocked:[]},'2026-12-05',at('2026-12-04T10:00:00')),{total:16,booked:0,blocked:0,ended:0,onHold:0,available:16});
});
test('counts add up to 16 and match the cards: booked, blocked, ended, on hold, available',()=>{
  const now=at('2026-12-05T10:00:00'); // 10:00: slots 0–5 (00:00–09:00) have ended; slot 6 (09:00–10:30) is running
  const st={bookings:[bk('K1','2026-12-05',2),bk('K2','2026-12-05',9),bk('K3','2026-12-06',9)],holds:[{date:'2026-12-05',slot:10,until:now+60000},{date:'2026-12-05',slot:11,until:now-1}],blocked:['2026-12-05:12']};
  const s=daySummary(st,'2026-12-05',now);
  assert.equal(s.booked,2,'a booking whose slot ended still counts as booked for the day');
  assert.equal(s.blocked,1);assert.equal(s.onHold,1,'an expired hold is not counted');
  assert.equal(s.ended,5,'slots 0,1,3,4,5 ended and are not booked'); // slot 2 is booked (ended but booked)
  assert.equal(s.available,16-2-1-1-5);
  assert.equal(s.booked+s.blocked+s.ended+s.onHold+s.available,s.total);
});
test('a voided booking frees its slot',()=>{
  const st={bookings:[bk('K1','2026-12-05',9,{voided:{at:'2026-12-05T01:00:00Z'},status:'Voided'})],holds:[],blocked:[]};
  const s=daySummary(st,'2026-12-05',at('2026-12-04T10:00:00'));
  assert.equal(s.booked,0);assert.equal(s.available,16);
});
