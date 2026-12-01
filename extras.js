// Demo of the features added after the first demo (R37): online booking with a payment gateway, Owner prices with a lock,
// Feed (stories 24 h, news 15 days + Keep), the public Store, finding a booking by mobile. Pure functions on the demo state.
// The real software does the same on a server with a real database and the SSLCommerz gateway; here everything is simulated.
import {slots,basePrice,isActive,publicSlots} from './domain.js';
import {calendarDate,addDays,isEnded,maxStaffDate} from './clock.js';

export const HOUR=3600e3,DAY=24*HOUR,STORY_MS=24*HOUR,NEWS_MS=15*DAY,UNLOCK_MS=15*60e3,HOLD_MS=5*60e3;
export const DEMO_PASSWORD='owner';
export const WEEKDAYS=[['Sun',0],['Mon',1],['Tue',2],['Wed',3],['Thu',4],['Fri',5],['Sat',6]];
const iso=ms=>new Date(ms).toISOString();
const needOwner=role=>{if(role!=='Owner')throw Error('Only the Owner can do this.');};

export function ensureExtras(state){
  let changed=false;const put=(k,v)=>{if(state[k]===undefined){state[k]=v;changed=true;}};
  put('prices',{matrix:{},exceptions:[],hot:{12:true,13:true,14:true,15:true},unlockedUntil:0});
  put('stories',[]);put('checkouts',[]);put('refundDues',[]);
  put('online',{enabled:true,minAdvance:500});
  return changed;
}

// ───────────── Prices ─────────────
/** The price of a slot on a date: an exception for that date and slot, else the weekday table, else the starting price. */
export function extrasPrice(state,date,id){
  const p=state.prices;if(!p)return undefined;
  const ex=p.exceptions.find(e=>e.date===date&&e.slot===id);if(ex)return ex.price;
  const day=new Date(date+'T12:00:00').getDay(),v=p.matrix[day]?.[id];
  return Number.isInteger(v)?v:undefined;
}
export const weekdayPrice=(state,day,id)=>{const v=state.prices.matrix[day]?.[id];if(Number.isInteger(v))return v;const sample=new Date(Date.UTC(2026,0,4+day));return basePrice(sample.toISOString().slice(0,10),id);};
export const isUnlocked=(state,now=Date.now())=>state.prices.unlockedUntil>now;
export function unlockPrices(state,{password,role,now=Date.now()}){
  needOwner(role);
  if(String(password||'')!==DEMO_PASSWORD)throw Error('The password is not correct. (Demo password: owner)');
  state.prices.unlockedUntil=now+UNLOCK_MS;return state.prices.unlockedUntil;
}
export const lockPrices=state=>{state.prices.unlockedUntil=0;};
const needUnlocked=(state,role,now)=>{needOwner(role);if(!isUnlocked(state,now))throw Error('Prices are locked. Unlock them with your password first.');};
const checkPrice=v=>{if(!Number.isInteger(v)||v<1||v>1_000_000)throw Error('A price is a whole number of taka, at least ৳1.');return v;};
/** cells: {day:{slot:price}}. Only prices that really changed are saved; saving locks again. Returns how many changed. */
export function savePrices(state,{cells,role,now=Date.now()}){
  needUnlocked(state,role,now);let n=0;
  for(const [day,row] of Object.entries(cells))for(const [slot,raw] of Object.entries(row)){
    const v=checkPrice(Number(raw)),d=Number(day),s=Number(slot);if(!(d>=0&&d<=6&&s>=0&&s<=15))throw Error('Choose a weekday and a slot.');
    if(weekdayPrice(state,d,s)!==v){(state.prices.matrix[d]||(state.prices.matrix[d]={}))[s]=v;n++;}
  }
  lockPrices(state);return n;
}
export function addException(state,{date,slotIds,price,reason,role,now=Date.now()}){
  needUnlocked(state,role,now);const v=checkPrice(Number(price)),today=calendarDate(now);
  if(!/^\d{4}-\d{2}-\d{2}$/.test(String(date))||date<today||date>addDays(today,400))throw Error('Choose a date from today up to 400 days ahead.');
  if(!slotIds?.length)throw Error('Choose at least one slot.');
  const r=String(reason||'').trim();if(!r||r.length>150)throw Error('Write the reason (for example "Eid day").');
  for(const id of slotIds){state.prices.exceptions=state.prices.exceptions.filter(e=>!(e.date===date&&e.slot===id));state.prices.exceptions.push({date,slot:id,price:v,reason:r});}
  lockPrices(state);
}
export function removeException(state,{date,slot,role,now=Date.now()}){
  needUnlocked(state,role,now);state.prices.exceptions=state.prices.exceptions.filter(e=>!(e.date===date&&e.slot===slot));lockPrices(state);
}
export const comingExceptions=(state,now=Date.now())=>state.prices.exceptions.filter(e=>e.date>=calendarDate(now)).sort((a,b)=>a.date.localeCompare(b.date)||a.slot-b.slot);
/** HOT is only a label on a slot. It never changes a price. No password needed. */
export function setHotSlots(state,ids,{role}){needOwner(role);state.prices.hot=Object.fromEntries(ids.map(i=>[i,true]));}
export const isHot=(state,id)=>!!state.prices?.hot?.[id];

// ───────────── Feed: stories (24 h) and news (15 days unless kept) ─────────────
const cleanPhoto=p=>{const s=String(p||'');if(!s)return '';if(!/^data:image\/(jpeg|png|webp);base64,/.test(s))throw Error('Choose a JPG, PNG or WebP picture.');if(s.length>900_000)throw Error('The picture is too big for this demo. Use a smaller one.');return s;};
export function addStory(state,{photo,role,now=Date.now()}){
  needOwner(role);const p=cleanPhoto(photo);if(!p)throw Error('Choose a picture for the story.');
  const s={id:'S'+now.toString(36)+state.stories.length,photo:p,at:iso(now),expiresAt:iso(now+STORY_MS)};state.stories.push(s);return s;
}
export const activeStories=(state,now=Date.now())=>state.stories.filter(s=>Date.parse(s.expiresAt)>now).sort((a,b)=>b.at.localeCompare(a.at));
export function addFeedPost(state,{title,body,photo,keep,role,now=Date.now()}){
  needOwner(role);const t=String(title||'').trim(),b=String(body||'').trim();
  if(!t||t.length>100)throw Error('Enter a title (up to 100 characters).');if(!b||b.length>2000)throw Error('Enter the text (up to 2000 characters).');
  const n={id:'N'+now.toString(36).toUpperCase()+(state.news||[]).length,title:t,body:b,image:'',photo:cleanPhoto(photo),published:true,keep:!!keep,expiresAt:keep?null:iso(now+NEWS_MS),at:iso(now),updatedAt:iso(now),by:'Owner'};
  (state.news||(state.news=[])).push(n);return n;
}
/** Keep a post for good, or let the clock run again: 15 days from NOW (not from the first posting). */
export function setKeep(state,id,keep,{role,now=Date.now()}){
  needOwner(role);const n=(state.news||[]).find(x=>x.id===id);if(!n)throw Error('Post not found.');
  if(!!n.keep===!!keep)return n;n.keep=!!keep;n.expiresAt=keep?null:iso(now+NEWS_MS);n.updatedAt=iso(now);return n;
}
export function deletePost(state,id,{role}){needOwner(role);const k=(state.news||[]).length;state.news=(state.news||[]).filter(n=>n.id!==id);if(state.news.length===k)throw Error('Post not found.');}
export function deleteStory(state,id,{role}){needOwner(role);state.stories=state.stories.filter(s=>s.id!==id);}
/** What the public sees. Posts written before this feature have no date and stay for ever. */
export const publicFeed=(state,now=Date.now())=>(state.news||[]).filter(n=>n.published&&(!n.expiresAt||Date.parse(n.expiresAt)>now)).sort((a,b)=>b.at.localeCompare(a.at)).map(n=>({...n,picture:n.photo||n.image||''}));
/** The clean-up the real software runs every minute: expired stories and news are deleted for good. */
export function purgeFeed(state,now=Date.now()){
  const s0=state.stories.length,n0=(state.news||[]).length;
  state.stories=state.stories.filter(s=>Date.parse(s.expiresAt)>now);
  state.news=(state.news||[]).filter(n=>n.keep||!n.expiresAt||Date.parse(n.expiresAt)>now);
  return {stories:s0-state.stories.length,news:n0-state.news.length};
}
/** Demo only: move the clock of the Feed forward so the client can watch things disappear. */
export function ageFeed(state,ms){
  for(const s of state.stories){s.at=iso(Date.parse(s.at)-ms);s.expiresAt=iso(Date.parse(s.expiresAt)-ms);}
  for(const n of state.news||[])if(n.expiresAt){n.at=iso(Date.parse(n.at)-ms);n.expiresAt=iso(Date.parse(n.expiresAt)-ms);}
}

// ───────────── Store ─────────────
export const publicStore=(state)=>state.products.filter(p=>p.site===true).map(p=>({id:p.id,name:p.name,category:p.category,price:p.price,icon:p.icon,photo:p.photo||'',available:p.stock>0}));
export function setSite(state,id,{show,photo,removePhoto,role}){
  needOwner(role);const p=state.products.find(x=>x.id===id);if(!p)throw Error('Product not found.');
  p.site=!!show;if(photo)p.photo=cleanPhoto(photo);if(removePhoto)delete p.photo;return p;
}

// ───────────── Online booking ─────────────
export const onlineOpen=state=>!!state.online?.enabled;
export function quoteOnline(state,date,slot,now=Date.now()){
  const list=publicSlots(state,date,now),row=list.find(x=>x.id===slot);
  if(!row)throw Error('Choose a valid slot.');if(row.status==='Ended')throw Error('This slot has already ended.');if(row.status!=='Available')throw Error('This slot is not available.');
  return {date,slot,start:row.start,end:row.end,price:row.price,min:Math.min(row.price,Math.max(1,state.online.minAdvance)),hot:isHot(state,slot)};
}
const hourAgo=now=>now-HOUR;
/** Pressing Pay: only now is the slot held (5 minutes) and the customer goes to the payment page. */
export function startOnline(state,{date,slot,name,mobile,amount},{ip='demo',now=Date.now()}={}){
  if(!onlineOpen(state))throw Error('Online booking is closed right now. Please call the turf.');
  const nm=String(name||'').trim();if(!nm||nm.length>100)throw Error('Enter your name.');
  const m=String(mobile||'').trim();if(!/^01[3-9]\d{8}$/.test(m))throw Error('Enter a valid mobile number (01XXXXXXXXX).');
  const q=quoteOnline(state,date,slot,now),a=Number(amount);
  if(!Number.isInteger(a)||a<q.min||a>q.price)throw Error(`Pay at least ৳${q.min} and at most ৳${q.price}.`);
  const mine=c=>c.mobile===m||c.ip===ip;
  if(state.checkouts.some(c=>mine(c)&&c.status==='pending'&&c.expiresAt>now))throw Error('You already have a payment open. Finish it, or wait a few minutes and try again.');
  if(state.checkouts.filter(c=>mine(c)&&c.startedAt>=hourAgo(now)).length>=3)throw Error('Too many tries. Please wait a while, or call the turf.');
  const token='H'+now.toString(36)+Math.random().toString(36).slice(2,8);
  state.holds=(state.holds||[]).filter(h=>h.until>now);
  state.holds.push({token,date,slot,until:now+HOLD_MS,online:true});
  const c={id:'C'+now.toString(36).toUpperCase()+state.checkouts.length,token,tran:'KT'+now.toString(36).toUpperCase(),name:nm,mobile:m,ip,date,slot,total:q.price,amount:a,status:'pending',startedAt:now,expiresAt:now+HOLD_MS,bookingId:null,ticket:'T'+Math.random().toString(36).slice(2)+now.toString(36)};
  state.checkouts.push(c);return c;
}
const releaseHold=(state,c)=>{state.holds=(state.holds||[]).filter(h=>h.token!==c.token);};
/**
 * What the payment page sends back. success | fail | cancel | late (money taken but the hold ran out and the slot was lost).
 * The booking is made only on success, once; the same answer twice changes nothing.
 */
export function gatewayResult(state,token,outcome,now=Date.now()){
  const c=state.checkouts.find(x=>x.token===token);if(!c)throw Error('Payment not found.');
  if(c.status==='paid'||c.status==='refund_due')return c;
  if(outcome==='fail'||outcome==='cancel'){if(c.status==='pending'){c.status=outcome==='fail'?'failed':'cancelled';releaseHold(state,c);}return c;}
  const taken=state.bookings.some(b=>isActive(b)&&b.date===c.date&&b.slot===c.slot)||outcome==='late'||isEnded(c.date,c.slot,now);
  if(taken){
    c.status='refund_due';releaseHold(state,c);
    state.refundDues.push({id:'R'+now.toString(36).toUpperCase()+state.refundDues.length,checkout:c.id,mobile:c.mobile,name:c.name,amount:c.amount,reason:'Paid, but the slot was gone',ref:c.tran,status:'pending',at:iso(now)});return c;
  }
  const due=c.total-c.amount,at=iso(now);
  const b={id:'KT-'+now.toString(36).toUpperCase(),name:c.name,mobile:c.mobile,date:c.date,slot:c.slot,base:c.total,discount:0,total:c.total,advance:c.amount,due,method:'Online',role:'Online',created:at,payments:[{amount:c.amount,method:'Online (SSLCommerz)',reference:'BANK'+c.tran,at}],sms:{simulated:true,sentAt:at,count:1},source:'online'};
  state.bookings.push(b);c.status='paid';c.bookingId=b.id;releaseHold(state,c);return c;
}
export const checkoutByToken=(state,t)=>state.checkouts.find(c=>c.token===t);
export const checkoutByTicket=(state,t)=>state.checkouts.find(c=>c.ticket===t&&c.status==='paid');
export function markPaidBack(state,id,reference,{role,now=Date.now()}){
  needOwner(role);const d=state.refundDues.find(x=>x.id===id);if(!d)throw Error('Not found.');
  const r=String(reference||'').trim();if(!r||r.length>100)throw Error('Write the refund reference from the gateway panel.');
  d.status='done';d.reference=r;d.doneAt=iso(now);return d;
}
/** The cron of the real software: a payment page nobody finished stops being "pending". */
export function expireCheckouts(state,now=Date.now()){let n=0;for(const c of state.checkouts)if(c.status==='pending'&&c.expiresAt<=now){c.status='expired';releaseHold(state,c);n++;}return n;}

// ───────────── Find a booking ─────────────
const norm=s=>String(s||'').replace(/[\s()-]/g,'').replace(/^\+?88(?=01)/,'');
export function findBookings(state,{q='',status='all',source='all',from='',to=''}={}){
  const t=String(q).trim(),digits=norm(t);
  return state.bookings.filter(b=>{
    if(t){const asNumber=/^[\d\s+()-]+$/.test(t)&&digits.replace(/\D/g,'').length>=3;
      if(asNumber){if(!String(b.mobile).includes(digits.replace(/\D/g,'')))return false;}
      else if(/^kt-?[0-9a-z]+$/i.test(t)){if(!b.id.toLowerCase().includes(t.toLowerCase().replace(/^kt-?/,'kt-')))return false;}
      else if(!b.name.toLowerCase().includes(t.toLowerCase()))return false;}
    const voided=!isActive(b);
    if(status==='void'&&!voided)return false;if(status==='due'&&(voided||!(b.due>0)))return false;if(status==='paid'&&(voided||b.due>0))return false;
    if(source==='online'&&b.source!=='online')return false;if(source==='staff'&&b.source==='online')return false;
    if(from&&b.date<from)return false;if(to&&b.date>to)return false;return true;
  }).sort((a,b)=>b.date.localeCompare(a.date)||b.slot-a.slot);
}
// ───────────── sample content, so the first look at the demo is not empty ─────────────
const art=(bg,mark)=>{const svg=`<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 360 640"><defs><pattern id="s" width="60" height="640" patternUnits="userSpaceOnUse"><rect width="30" height="640" fill="#fff" opacity=".07"/></pattern></defs><rect width="360" height="640" fill="${bg}"/><rect width="360" height="640" fill="url(#s)"/>${mark}</svg>`;return 'data:image/svg+xml;charset=utf-8,'+encodeURIComponent(svg);};
const MARKS={ball:'<circle cx="180" cy="320" r="92" fill="#fff"/><circle cx="180" cy="320" r="34" fill="#16221b"/><g fill="#16221b"><circle cx="180" cy="244" r="14"/><circle cx="252" cy="296" r="14"/><circle cx="224" cy="382" r="14"/><circle cx="136" cy="382" r="14"/><circle cx="108" cy="296" r="14"/></g>',goal:'<g fill="none" stroke="#fff" stroke-width="8"><rect x="50" y="200" width="260" height="190"/><path d="M95 200v190M140 200v190M185 200v190M230 200v190M275 200v190"/></g>',shirt:'<path d="M110 170h140l70 80-50 50-20-25v170H110V275l-20 25-50-50z" fill="#fff"/>'};
/** Fills the demo with believable content: a few stories, news, ticked store products, a special price, online bookings and one payback. */
export function sampleContent(state,now=Date.now()){
  if(state.sampleLoaded)return false;state.sampleLoaded=true;
  const today=calendarDate(now),d1=addDays(today,1),d2=addDays(today,2),at=iso(now);
  state.stories.push({id:'S-ball',photo:art('#0e5a33',MARKS.ball),at,expiresAt:iso(now+20*HOUR)},{id:'S-goal',photo:art('#1c4a7a',MARKS.goal),at,expiresAt:iso(now+12*HOUR)},{id:'S-shirt',photo:art('#7a2a22',MARKS.shirt),at,expiresAt:iso(now+5*HOUR)});
  const post=(id,title,body,keep,ageDays,bg,mark)=>({id,title,body,image:'',photo:art(bg,mark),published:true,keep,expiresAt:keep?null:iso(now+(15-ageDays)*DAY),at:iso(now-ageDays*DAY),updatedAt:iso(now-ageDays*DAY),by:'Owner'});
  state.news=(state.news||[]).concat([post('N-lights','New floodlights are on','Brighter, even light across the whole pitch. Evening matches now feel like match day. The evening slots are the first to go.',false,2,'#0e5a33',MARKS.goal),post('N-league','Friday night league starts next week','Eight teams, one trophy. Register your team at the turf office before Thursday. This post is kept.',true,9,'#1c4a7a',MARKS.ball),post('N-water','Free cold water at the gate','A refill station for all players, next to the entrance.',false,12,'#7a2a22',MARKS.shirt)]);
  state.products.forEach((p,i)=>{p.site=i<5;});if(state.products[2])state.products[2].stock=0;
  state.prices.exceptions.push({date:d2,slot:13,price:3200,reason:'Cup final night'},{date:d2,slot:14,price:3200,reason:'Cup final night'});
  const mk=(id,name,mobile,date,slot,total,paid,online)=>({id,name,mobile,date,slot,base:total,discount:0,total,advance:paid,due:total-paid,method:online?'Online':'Cash',role:online?'Online':'Staff',created:at,payments:[{amount:paid,method:online?'Online (SSLCommerz)':'Cash',...(online?{reference:'BANK'+id}:{}),at}],sms:{simulated:true,sentAt:at,count:1},...(online?{source:'online'}:{})});
  state.bookings.push(mk('KT-DEMO1','Imran Khan','01766666666',d1,15,2200,500,true),mk('KT-DEMO2','Mitu Rahman','01877777777',d1,10,1800,1800,true),mk('KT-DEMO3','Rahim Uddin','01711111111',d1,13,2200,1000,false));
  state.refundDues.push({id:'R-DEMO',checkout:'C-DEMO',mobile:'01988888888',name:'Late Payer',amount:700,reason:'Paid, but the slot was gone',ref:'KT-LATE-1',status:'pending',at});
  state.checkouts.push({id:'C-DEMO1',token:'demo1',tran:'KTDEMO1',name:'Imran Khan',mobile:'01766666666',ip:'demo',date:d1,slot:15,total:2200,amount:500,status:'paid',startedAt:now-3600e3,expiresAt:now-3300e3,bookingId:'KT-DEMO1',ticket:'demoticket1'},{id:'C-DEMO',token:'demo2',tran:'KTLATE1',name:'Late Payer',mobile:'01988888888',ip:'demo',date:d1,slot:15,total:2200,amount:700,status:'refund_due',startedAt:now-7200e3,expiresAt:now-6900e3,bookingId:null,ticket:'demoticket2'});
  return true;
}
export {slots,maxStaffDate};
