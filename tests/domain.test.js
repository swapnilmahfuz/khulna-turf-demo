import test from 'node:test';
import assert from 'node:assert/strict';
import {slots,price,totals,checkout,confirmBooking} from '../domain.js';
test('16 ninety minute slots span 6 AM to next 6 AM',()=>{assert.equal(slots.length,16);assert.equal(slots[0].start,'06:00');assert.equal(slots[15].end,'06:00');assert.equal(slots[12].start,'00:00');});
test('weekday, weekend and evening prices',()=>{assert.equal(price('2026-11-22',0),1800);assert.equal(price('2026-11-21',0),2200);assert.equal(price('2026-11-21',8),2600);});
test('discount and advance boundaries',()=>{assert.deepEqual(totals(1800,200,500),{total:1600,due:1100});assert.throws(()=>totals(1800,2000,0));assert.throws(()=>totals(1800,0,2000));assert.throws(()=>totals(1800,-1,0));});
test('checkout rejects stock overflow and empty carts',()=>{const p=[{id:1,price:50,stock:2}];assert.equal(checkout(p,[{id:1,qty:2}]),100);assert.throws(()=>checkout(p,[{id:1,qty:3}]));assert.throws(()=>checkout(p,[]));});
test('confirmation requires current hold and mobile; one simulated SMS',()=>{const hold={date:'2026-11-22',slot:0,until:301000};const input={name:'Team A',mobile:'01712345678',discount:200,advance:500,method:'Cash'};const b=confirmBooking({bookings:[]},hold,input,1000);assert.equal(b.sms.count,1);assert.equal(b.due,1100);assert.throws(()=>confirmBooking({bookings:[b]},hold,input,1000));assert.throws(()=>confirmBooking({bookings:[]},hold,input,302000));assert.throws(()=>confirmBooking({bookings:[]},hold,{...input,mobile:''},1000));});
