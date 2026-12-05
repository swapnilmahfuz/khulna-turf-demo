import test from 'node:test';
import assert from 'node:assert/strict';
import {publicSlots,addNews,updateNews,setNewsPublished,publicNews,publicStream,price} from '../domain.js';
const NOW=Date.parse('2026-12-01T10:00:00+06:00'); // Tuesday, 10:00 Dhaka
const TODAY='2026-12-01';
const base=()=>({bookings:[
  {id:'KT-SECRET1',name:'Secret Customer',mobile:'01711112222',date:TODAY,slot:14,base:1800,total:2200,due:1700,advance:500,method:'Cash',created:'2026-12-01T03:00:00Z',payments:[{amount:500,method:'Cash',at:'2026-12-01T03:00:00Z'}]},
  {id:'KT-VOID1',name:'Voided Person',mobile:'01733334444',date:TODAY,slot:15,status:'Voided',total:2200,due:2200,advance:0,void:{reason:'x',by:'Staff',at:'2026-12-01T04:00:00Z',refund:null}}],
  holds:[{date:TODAY,slot:13,until:NOW+120000,token:'t'},{date:TODAY,slot:12,until:NOW-1000,token:'old'}],
  blocked:[TODAY+':11'],news:[],stream:'',live:false,publicLive:false});

test('public slots show only time, status and price; held = Booked, maintenance = Unavailable, past = Ended, voided = Available',()=>{
  const r=publicSlots(base(),TODAY,NOW);assert.equal(r.length,16);
  const st=Object.fromEntries(r.map(x=>[x.id,x.status]));
  assert.equal(st[0],'Ended');assert.equal(st[3],'Ended');            // 00:00–06:00 is over at 10:00
  assert.equal(st[5],'Ended');                                        // 07:30–09:00 is over
  assert.equal(st[6],'Available');assert.equal(st[7],'Available');    // 09:00–10:30 is still running → can still be booked
  assert.equal(st[14],'Booked');assert.equal(st[13],'Booked');assert.equal(st[11],'Unavailable');
  assert.equal(st[15],'Available');assert.equal(st[12],'Available');  // voided booking frees its slot; an expired hold does not count
  assert.equal(r[14].price,price(TODAY,14));assert.equal(r[0].start,'12:00 am');
});
test('public slots never contain names, mobiles, codes or payment amounts',()=>{
  const r=publicSlots(base(),TODAY,NOW),j=JSON.stringify(r);
  for(const secret of ['Secret','01711112222','KT-SECRET1','Voided','01733334444','payments','advance','due'])assert.ok(!j.includes(secret),secret);
  for(const x of r)assert.deepEqual(Object.keys(x).sort(),['end','id','price','start','status']);
});
test('public date window = today … today + 60 days, same as Staff',()=>{
  assert.ok(publicSlots(base(),'2027-01-30',NOW));                       // exactly 60 days
  assert.throws(()=>publicSlots(base(),'2027-01-31',NOW),/60 days/);
  assert.throws(()=>publicSlots(base(),'2026-11-30',NOW),/from today/);   // yesterday
  for(const bad of ['nope','','2026-13-45',undefined])assert.throws(()=>publicSlots(base(),bad,NOW),/valid date|from today/);
  assert.equal(publicSlots(base(),'2026-12-02',NOW).every(x=>x.status==='Available'),true);
});
test('news: only the Owner can write; validation; hide/show, never delete',()=>{
  const st=base();
  assert.throws(()=>addNews(st,{title:'T',body:'B',role:'Staff',now:NOW}),/Only the Owner/);
  assert.throws(()=>addNews(st,{title:'',body:'B',role:'Owner',now:NOW}),/title/);
  assert.throws(()=>addNews(st,{title:'x'.repeat(101),body:'B',role:'Owner',now:NOW}),/title/);
  assert.throws(()=>addNews(st,{title:'T',body:'  ',role:'Owner',now:NOW}),/story text/);
  assert.throws(()=>addNews(st,{title:'T',body:'x'.repeat(2001),role:'Owner',now:NOW}),/story text/);
  for(const img of ['http://x.com/a.png','javascript:alert(1)','data:image/png;base64,AAAA','not a url','https://x.com/'+'a'.repeat(300)])assert.throws(()=>addNews(st,{title:'T',body:'B',image:img,role:'Owner',now:NOW}),/https/,img.slice(0,30));
  assert.equal(st.news.length,0);
  const n=addNews(st,{title:' Grand opening ',body:'Come play!',image:'https://example.com/a.jpg',role:'Owner',now:NOW});
  assert.equal(n.title,'Grand opening');assert.equal(n.image,'https://example.com/a.jpg');assert.equal(n.published,true);
  assert.equal(addNews(st,{title:'No image',body:'B',role:'Owner',now:NOW+1}).image,'');
  assert.throws(()=>updateNews(st,n.id,{title:'X',body:'Y',role:'Staff'}),/Only the Owner/);
  updateNews(st,n.id,{title:'Updated',body:'New text',image:'',role:'Owner',now:NOW+5000});assert.equal(st.news[0].title,'Updated');assert.equal(st.news[0].updatedAt,new Date(NOW+5000).toISOString());
  assert.throws(()=>setNewsPublished(st,n.id,false,{role:'Staff'}),/Only the Owner/);assert.throws(()=>setNewsPublished(st,'nope',false,{role:'Owner'}),/not found/);
  setNewsPublished(st,n.id,false,{role:'Owner',now:NOW});assert.equal(st.news.length,2); // still stored
  setNewsPublished(st,n.id,true,{role:'Owner',now:NOW});assert.equal(st.news[0].published,true);
});
test('the public sees published posts only, newest first, without internal fields',()=>{
  const st=base();const a=addNews(st,{title:'A',body:'a',role:'Owner',now:NOW}),b=addNews(st,{title:'B',body:'b',role:'Owner',now:NOW+1000}),c=addNews(st,{title:'C',body:'c',role:'Owner',now:NOW+2000});
  setNewsPublished(st,b.id,false,{role:'Owner',now:NOW+3000});
  const p=publicNews(st);assert.deepEqual(p.map(x=>x.title),['C','A']);
  for(const x of p)assert.deepEqual(Object.keys(x).sort(),['at','body','id','image','title']);
  assert.deepEqual(publicNews({}),[]);
});
test('public live: shown only when the stream runs AND the Owner allowed it; never leaks the URL otherwise',()=>{
  const st={stream:'https://www.youtube.com/watch?v=jfKfPfyJRdk',live:true,publicLive:false};
  assert.deepEqual(publicStream(st),{live:false,embed:null});                                  // running but not allowed
  st.publicLive=true;assert.deepEqual(publicStream(st),{live:true,embed:'https://www.youtube-nocookie.com/embed/jfKfPfyJRdk'});
  st.live=false;assert.deepEqual(publicStream(st),{live:false,embed:null});                    // allowed but stopped
  assert.deepEqual(publicStream({live:true,publicLive:true,stream:'https://www.youtube.com/@club/live'}),{live:false,embed:null}); // no video id
  assert.deepEqual(publicStream({}),{live:false,embed:null});
  assert.ok(!JSON.stringify(publicStream(st)).includes('watch?v='));
});

import {setContactPhone,publicContact,nextFreeSlots} from '../domain.js';
test('contact phone: Owner only, validated, shown to the public as given with a dialable form; empty = none',()=>{
  const st=base();
  assert.equal(publicContact(st),null);
  assert.throws(()=>setContactPhone(st,{phone:'01712345678',role:'Staff'}),/Only the Owner/);
  for(const bad of ['abc','12','<script>','01712345678; DROP','0171234567890123456789'])assert.throws(()=>setContactPhone(st,{phone:bad,role:'Owner'}),/digits only/,bad);
  assert.equal(st.contactPhone,undefined);
  assert.equal(setContactPhone(st,{phone:' 01712-345 678 ',role:'Owner'}),'01712-345 678');
  assert.deepEqual(publicContact(st),{phone:'01712-345 678',tel:'01712345678'});
  assert.deepEqual(publicContact({contactPhone:'+880 1712 345678'}),{phone:'+880 1712 345678',tel:'+8801712345678'});
  setContactPhone(st,{phone:'',role:'Owner'});assert.equal(publicContact(st),null);
});
test('next free slots for the Live page: today only, not ended, not booked, blocked or held',()=>{
  const st=base(); // booked 14, held 13, blocked 11, voided 15 is free; now = 10:00
  const r=nextFreeSlots(st,NOW,3);
  assert.deepEqual(r.map(x=>x.id),[6,7,8]);                       // 09:00–10:30 still running, then 10:30 and 12:00
  assert.deepEqual(nextFreeSlots(st,NOW,20).map(x=>x.id),[6,7,8,9,10,12,15]);
  assert.ok(r.every(x=>x.status==='Available')&&JSON.stringify(r).indexOf('Secret')<0);
});
