import test from 'node:test';
import assert from 'node:assert/strict';
import {calendarDate,slotStartMs,slotEndMs,isEnded,addDays,maxStaffDate,withinBookingLimit,assertCanBook} from '../clock.js';
const dhaka=(s)=>Date.parse(s+'+06:00');

// R20: the business day is the regular calendar day, 00:00–24:00 Asia/Dhaka
test('the day flips at Dhaka midnight, not at 06:00',()=>{
  assert.equal(calendarDate(dhaka('2026-12-01T23:59:59')),'2026-12-01');
  assert.equal(calendarDate(dhaka('2026-12-02T00:00:00')),'2026-12-02');
  assert.equal(calendarDate(dhaka('2026-12-02T05:59:59')),'2026-12-02'); // 05:59 is already the new day
  assert.equal(calendarDate(dhaka('2026-12-02T06:00:00')),'2026-12-02'); // 06:00 is not a boundary
});
test('the date does not depend on the machine timezone',()=>{
  assert.equal(calendarDate(Date.parse('2026-12-01T17:59:59Z')),'2026-12-01');
  assert.equal(calendarDate(Date.parse('2026-12-01T18:00:00Z')),'2026-12-02'); // 18:00 UTC = 00:00 Dhaka
});
test('slot times: slot 1 = 00:00–01:30, slot 5 = 06:00–07:30, slot 16 = 22:30–24:00, all on the same date',()=>{
  assert.equal(slotStartMs('2026-12-01',0),dhaka('2026-12-01T00:00:00'));
  assert.equal(slotEndMs('2026-12-01',0),dhaka('2026-12-01T01:30:00'));
  assert.equal(slotStartMs('2026-12-01',4),dhaka('2026-12-01T06:00:00'));
  assert.equal(slotStartMs('2026-12-01',15),dhaka('2026-12-01T22:30:00'));
  assert.equal(slotEndMs('2026-12-01',15),dhaka('2026-12-02T00:00:00'));
  for(let i=1;i<16;i++)assert.equal(slotStartMs('2026-12-01',i),slotEndMs('2026-12-01',i-1)); // contiguous, no gaps
});
test('a slot is ended exactly at its end time',()=>{
  assert.equal(isEnded('2026-12-01',0,dhaka('2026-12-01T01:29:59')),false);
  assert.equal(isEnded('2026-12-01',0,dhaka('2026-12-01T01:30:00')),true);
});
test('at 03:00 on 2 Dec: slots 1–2 (00:00–03:00) of 2 Dec have ended, slot 3 onward are open; 1 Dec is fully ended',()=>{
  const now=dhaka('2026-12-02T03:00:00');
  assert.equal(calendarDate(now),'2026-12-02');
  assert.equal(isEnded('2026-12-02',0,now),true);assert.equal(isEnded('2026-12-02',1,now),true);
  assert.equal(isEnded('2026-12-02',2,now),false);assert.equal(isEnded('2026-12-02',15,now),false);
  for(let i=0;i<16;i++)assert.equal(isEnded('2026-12-01',i,now),true);
  assert.throws(()=>assertCanBook('Staff','2026-12-02',1,now),/already ended/);
  assert.doesNotThrow(()=>assertCanBook('Staff','2026-12-02',2,now));
});
test('addDays crosses month and year ends',()=>{
  assert.equal(addDays('2026-12-31',1),'2027-01-01');assert.equal(addDays('2027-03-01',-1),'2027-02-28');
});

// Staff 60-day limit
test('maxStaffDate is today + 60 days',()=>{
  assert.equal(maxStaffDate('2026-12-01'),'2027-01-30');
  assert.equal(maxStaffDate('2026-12-31'),'2027-03-01');
  assert.equal(maxStaffDate('2027-01-01'),'2027-03-02');
});
test('Staff limit follows the calendar day (just after midnight already counts the new day)',()=>{
  const before=dhaka('2026-12-01T23:59:00'),after=dhaka('2026-12-02T00:00:00');
  assert.equal(withinBookingLimit('Staff','2027-01-30',before),true);
  assert.equal(withinBookingLimit('Staff','2027-01-31',before),false);
  assert.equal(withinBookingLimit('Staff','2027-01-31',after),true); // limit moved by one day at midnight
});
test('Owner has no booking limit; unknown roles are treated as Staff',()=>{
  const now=dhaka('2026-12-01T12:00:00');
  assert.equal(withinBookingLimit('Owner','2030-01-01',now),true);
  assert.equal(withinBookingLimit('Staff','2030-01-01',now),false);
  assert.equal(withinBookingLimit(undefined,'2030-01-01',now),false);
  assert.throws(()=>assertCanBook('Staff','2030-01-01',0,now),/60 days/);
  assert.doesNotThrow(()=>assertCanBook('Owner','2030-01-01',0,now));
});
test('invalid date strings are rejected',()=>{assert.throws(()=>assertCanBook('Owner','nope',0),/valid date/);});
