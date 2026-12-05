import {assertCanBook,calendarDate,addDays,isEnded,maxStaffDate} from './clock.js';
// 16 slots of 90 minutes covering the regular day: slot index 0 = 00:00–01:30 … index 15 = 22:30–24:00 (R20).
export const fmt12=m=>{const h=Math.floor(m/60)%24,mm=String(m%60).padStart(2,'0');return `${h%12===0?12:h%12}:${mm} ${h<12?'am':'pm'}`;}; // 12-hour clock for people (R46): 0 = 12:00 am, 1440 = 12:00 am
export const slots=Array.from({length:16},(_,i)=>{const n=i*90;const time=m=>m===1440?'24:00':`${String(Math.floor(m/60)).padStart(2,'0')}:${String(m%60).padStart(2,'0')}`;return {id:i,start:fmt12(n),end:fmt12(n+90),start24:time(n),end24:time(n+90)};});
// Weekday = Sun–Thu, weekend = Fri–Sat (by the booking's calendar date). Evening premium = 18:00–24:00 (indices 12–15).
export const basePrice=(date,id)=>{const day=new Date(date+'T12:00:00').getDay();return (day===5||day===6?2200:1800)+(id>=12&&id<=15?400:0);};
// The Owner's price table, date exceptions and lock (extras.js) plug in here; without it the starting prices apply.
let priceResolver=null;export const setPriceResolver=f=>{priceResolver=f;};
export const price=(date,id)=>{const v=priceResolver?priceResolver(date,id):undefined;return Number.isInteger(v)&&v>0?v:basePrice(date,id);};
export const money=n=>'৳'+Number(n).toLocaleString('en-BD');
export const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
export function totals(base,discount,advance){
  if(!Number.isFinite(discount)||discount<0||discount>base)throw Error('Discount must be between zero and the slot price.');
  const total=base-discount;
  if(total<=0)throw Error('Booking total must be greater than zero.');
  if(!Number.isFinite(advance)||advance<=0)throw Error('Advance payment must be greater than zero.');
  if(advance>total)throw Error('Advance cannot exceed the booking total.');
  return {total,due:total-advance};
}
export function checkout(products,cart){if(!cart.length)throw Error('Add a product first.');return cart.reduce((sum,c)=>{const p=products.find(p=>p.id===c.id);if(!p||!Number.isInteger(c.qty)||c.qty<1||c.qty>p.stock)throw Error('Insufficient stock.');return sum+p.price*c.qty;},0);}
export function confirmBooking(state,hold,input,now=Date.now()){
  if(!hold||hold.until<=now)throw Error('Your hold expired. Select an available slot.');
  assertCanBook(input.role,hold.date,hold.slot,now);
  if(state.bookings.some(b=>isActive(b)&&b.date===hold.date&&b.slot===hold.slot))throw Error('Slot is no longer available.');
  if(!/^01[3-9]\d{8}$/.test(input.mobile))throw Error('Enter an 11-digit Bangladesh mobile number (01…).');
  if(!input.name.trim())throw Error('Enter a customer name.');
  const base=price(hold.date,hold.slot);
  const {total,due}=totals(base,input.discount,input.advance);
  return {...input,name:input.name.trim(),id:'KT-'+now.toString(36).toUpperCase(),date:hold.date,slot:hold.slot,base,total,due,created:new Date(now).toISOString(),sms:{simulated:true,sentAt:new Date(now).toISOString(),count:1}};
}
const YT_HOSTS=['youtube.com','www.youtube.com','m.youtube.com','youtu.be','www.youtu.be'];
const YT_ID=/^[A-Za-z0-9_-]{11}$/;
/** Validates a YouTube URL. Returns {href, id}; id is null when no video id can be found (e.g. a channel link). */
export function parseStreamUrl(input){
  let u;try{u=new URL(String(input).trim());}catch{throw Error('Use an HTTPS YouTube URL.');}
  if(u.protocol!=='https:'||!YT_HOSTS.includes(u.hostname))throw Error('Use an HTTPS YouTube URL.');
  let id=null;
  if(u.hostname.endsWith('youtu.be'))id=u.pathname.split('/')[1];
  else if(u.pathname==='/watch')id=u.searchParams.get('v');
  else{const m=u.pathname.match(/^\/(?:live|embed|shorts)\/([^/]+)/);if(m)id=m[1];}
  return {href:u.href,id:YT_ID.test(id||'')?id:null};
}
/** Privacy-enhanced embed URL (youtube-nocookie.com). Throws on an invalid video id. */
export function embedUrl(id){if(!YT_ID.test(id||''))throw Error('Invalid YouTube video id.');return `https://www.youtube-nocookie.com/embed/${id}`;}

/** A booking occupies its slot unless it has been voided. Voided bookings are kept for the record. */
export const isActive=b=>b.status!=='Voided';
/**
 * Void PIN: a separate 6-digit PIN used only to authorise voids. It is NOT a login password (docs/04 §6: PIN is separate from the password).
 * Demo only: it is stored as plain text in localStorage and starts as DEMO_PIN until the Owner changes it. Production stores a hash.
 */
export const DEMO_PIN='123456';
export const PIN_MAX_FAILS=5,PIN_LOCK_MS=15*60000;
export const voidPinOf=state=>state.voidPin||DEMO_PIN;
export const isDefaultVoidPin=state=>!state.voidPin;
function checkPin(state,pin,now){
  const guard=state.pin||(state.pin={fails:0,lockedUntil:0});
  if(guard.lockedUntil>now)throw Error(`Too many wrong PINs. Try again in ${Math.ceil((guard.lockedUntil-now)/60000)} minute(s).`);
  if(String(pin??'')!==voidPinOf(state)){guard.fails+=1;if(guard.fails>=PIN_MAX_FAILS){guard.fails=0;guard.lockedUntil=now+PIN_LOCK_MS;throw Error('Too many wrong PINs. Locked for 15 minutes.');}throw Error(`Wrong void PIN. ${PIN_MAX_FAILS-guard.fails} tries left.`);}
  guard.fails=0;
}
/** Only the Owner can change the void PIN; the current PIN is required and the new one must be 6 different digits. */
export function setVoidPin(state,{role,current,next,now=Date.now()}){
  if(role!=='Owner')throw Error('Only the Owner can change the void PIN.');
  checkPin(state,current,now);
  if(!/^\d{6}$/.test(String(next??'')))throw Error('The new PIN must be exactly 6 digits.');
  if(next===voidPinOf(state))throw Error('The new PIN must be different from the current PIN.');
  state.voidPin=String(next);
}
/**
 * Void a booking (docs/01 §3.10, Owner decision R18). Staff and Owner both need a reason + the void PIN.
 * The refund decision is made once, here: `refund` is null/omitted (no refund, the paid money is kept) or
 * {amount, method, reference} with 1 <= amount <= paid (full or partial is the Staff/Owner's business call).
 * No instalments and no later refund. The booking is never deleted; its slot becomes free.
 * 5 wrong PINs lock voiding for 15 minutes.
 */
export function voidBooking(state,id,{pin,reason,role,refund=null,now=Date.now()}){
  const guard=state.pin||(state.pin={fails:0,lockedUntil:0});
  if(guard.lockedUntil>now)throw Error(`Too many wrong PINs. Try again in ${Math.ceil((guard.lockedUntil-now)/60000)} minute(s).`);
  const b=state.bookings.find(x=>x.id===id);
  if(!b)throw Error('Booking not found.');
  if(!isActive(b))throw Error('This booking is already voided.');
  if(!String(reason??'').trim())throw Error('Enter a reason for the void.');
  let r=null;
  if(refund&&refund.amount!==undefined&&refund.amount!==null&&refund.amount!==0){
    const paid=paidOn(b);
    if(!Number.isInteger(refund.amount)||refund.amount<1)throw Error('Refund must be a whole number of taka, at least ৳1.');
    if(refund.amount>paid)throw Error(`Refund cannot be more than ${money(paid)}, the amount paid.`);
    if(!METHODS.includes(refund.method))throw Error('Choose a refund payment method.');
    const ref=String(refund.reference??'').trim();
    if(refund.method!=='Cash'&&!ref)throw Error('Enter a reference for a non-cash refund.');
    r={amount:refund.amount,method:refund.method,...(ref?{reference:ref}:{})};
  }
  checkPin(state,pin,now);
  b.status='Voided';b.void={reason:String(reason).trim(),by:role==='Owner'?'Owner':'Staff',at:new Date(now).toISOString(),refund:r};
  return b;
}
/** Plain-text receipt (used for the WhatsApp/share message). */
export function receiptText(b){
  const t=slots[b.slot];const paid=b.total-b.due;
  return [`Khulna Turf — Booking ${b.id}`,`${b.date} ${t.start}–${t.end}`,`Total ${money(b.total)} · Paid ${money(paid)} · Due ${money(b.due)}`,isActive(b)?'Status: Confirmed':`Status: VOIDED${refundOf(b)?` · Refunded ${money(refundOf(b))}`:' · No refund'}`].join('\n');
}

export const METHODS=['Cash','bKash','Nagad','Card','Other'];
/** Retail order totals. Fixed-taka discount; whole taka only; the final total must stay above zero. */
export function retailTotals(subtotal,discount=0){
  if(!Number.isInteger(discount)||discount<0)throw Error('Discount must be a whole number of taka (0 or more).');
  if(discount>=subtotal)throw Error('Discount must be less than the order total.');
  return {subtotal,discount,total:subtotal-discount};
}
function cleanProduct({name,category,price,stock}){
  const n=String(name??'').trim();
  if(!n||n.length>60)throw Error('Enter a product name (up to 60 characters).');
  if(!Number.isInteger(price)||price<1)throw Error('Price must be a whole number of taka, at least ৳1.');
  if(!Number.isInteger(stock)||stock<0)throw Error('Stock must be a whole number, 0 or more.');
  return {name:n,category:String(category??'').trim().slice(0,30)||'Other',price,stock};
}
/** Add a product to the shop (Owner action in the UI). */
export function addProduct(state,input){
  const v=cleanProduct(input);
  if(state.products.some(p=>p.name.toLowerCase()===v.name.toLowerCase()))throw Error('A product with this name already exists.');
  const p={id:Math.max(0,...state.products.map(p=>p.id))+1,...v,icon:'▣'};
  state.products.push(p);return p;
}
/** Change price and/or stock of an existing product. */
export function updateProduct(state,id,{price,stock}){
  const p=state.products.find(p=>p.id===id);if(!p)throw Error('Product not found.');
  const v=cleanProduct({name:p.name,category:p.category,price,stock});
  p.price=v.price;p.stock=v.stock;return p;
}
/**
 * Complete a retail sale: validates stock and discount first, then deducts stock and records an immutable
 * snapshot (name + unit price per line). Nothing changes if anything fails.
 */
export function completeSale(state,cart,{discount=0,method,now=Date.now()}){
  const subtotal=checkout(state.products,cart);
  const t=retailTotals(subtotal,discount);
  if(!METHODS.includes(method))throw Error('Choose a payment method.');
  let id='SALE-'+now.toString(36).toUpperCase();
  while(state.sales.some(x=>x.id===id))id+='X';
  const items=cart.map(c=>{const p=state.products.find(p=>p.id===c.id);return {id:p.id,name:p.name,price:p.price,qty:c.qty,line:p.price*c.qty};});
  cart.forEach(c=>{state.products.find(p=>p.id===c.id).stock-=c.qty;});
  const sale={id,date:calendarDate(now),at:new Date(now).toISOString(),subtotal:t.subtotal,discount:t.discount,total:t.total,method,items};
  state.sales.push(sale);return sale;
}
/** Plain-text retail receipt (share message). */
export function saleReceiptText(sale){
  return [`Khulna Turf shop — ${sale.id}`,...sale.items.map(i=>`${i.name} × ${i.qty}${i.line!=null?' = '+money(i.line):''}`),...(sale.discount?[`Discount −${money(sale.discount)}`]:[]),`Total ${money(sale.total)} · ${sale.method}`].join('\n');
}

/** Money already paid on a booking (before any refund). */
export const paidOn=b=>b.total-b.due;
/** Refund given to the customer when the booking was voided (0 if none). */
export const refundOf=b=>b.void?.refund?.amount||0;
/** Money kept from a voided booking: paid − refunded. 0 for active bookings. */
export const keptOf=b=>isActive(b)?0:paidOn(b)-refundOf(b);

/**
 * Money actually received on a regular calendar day in Asia/Dhaka, 00:00–24:00 (Owner decision R19; docs/01 §3.12 keeps
 * collections apart from sales value). bookings = every booking payment made that day (including bookings voided later,
 * the money was received); retail = shop sales that day; refunds = refunds given that day at void time;
 * net = bookings + retail − refunds. Older data without timestamps falls back to the booking time / the sale's date.
 */
export function collectionOn(state,date){
  const day=t=>calendarDate(Date.parse(t));
  const bookings=state.bookings.reduce((n,b)=>n+(b.payments||[{amount:b.advance||0,at:b.created}]).filter(p=>day(p.at||b.created)===date).reduce((a,p)=>a+p.amount,0),0);
  const retail=state.sales.filter(x=>(x.at?day(x.at):x.date)===date).reduce((n,x)=>n+x.total,0);
  const refunds=state.bookings.filter(b=>b.void?.refund&&day(b.void.at)===date).reduce((n,b)=>n+b.void.refund.amount,0);
  return {bookings,retail,refunds,net:bookings+retail-refunds};
}

/**
 * One-time migration of data saved before R20. Old slot index 0–11 (06:00–24:00) keeps its date and becomes index 4–15;
 * old index 12–15 (00:00–06:00 of the NEXT calendar day, stored under the previous date) moves to date + 1 and becomes index 0–3.
 * Safe to call on every load: it only runs when state.v < 2.
 */
export function migrateState(state){
  if(state&&state.v>=2)return false;
  const map=(date,i)=>i<12?{date,slot:i+4}:{date:addDays(date,1),slot:i-12};
  (state.bookings||[]).forEach(b=>{const m=map(b.date,b.slot);b.date=m.date;b.slot=m.slot;});
  (state.holds||[]).forEach(h=>{const m=map(h.date,h.slot);h.date=m.date;h.slot=m.slot;});
  state.blocked=(state.blocked||[]).map(k=>{const [d,i]=k.split(':');const m=map(d,Number(i));return `${m.date}:${m.slot}`;});
  state.v=2;return true;
}

// ───────────── Daily cash check + daily report (Owner request 2026-11-30, R21) ─────────────
export const DENOMS=[1000,500,200,100,50,20,10,5];
const dayOfTs=t=>calendarDate(Date.parse(t));
const byMethod=()=>Object.fromEntries(METHODS.map(m=>[m,0]));
const sumOf=o=>Object.values(o).reduce((a,b)=>a+b,0);
/** Payments of a booking, with defaults for data saved before payments were dated/typed. */
const paymentsOf=b=>(b.payments||[{amount:b.advance||0,method:b.method,at:b.created}]).map(p=>({amount:p.amount,method:p.method||b.method||'Cash',at:p.at||b.created}));

/**
 * Everything that happened on one calendar day (Asia/Dhaka, 00:00–24:00), per payment method (docs/01 §3.12).
 * Collections are counted on the day the money was received (including bookings voided later); booking sales value
 * on the booking's date (voided bookings excluded); refunds on the void day; expenses on their date.
 */
export function dayFigures(state,date){
  const collected=byMethod(),shop=byMethod(),refunded=byMethod(),spent=byMethod();
  state.bookings.forEach(b=>paymentsOf(b).filter(p=>dayOfTs(p.at)===date).forEach(p=>{collected[p.method]+=p.amount;}));
  const sales=state.sales.filter(x=>(x.at?dayOfTs(x.at):x.date)===date);sales.forEach(x=>{shop[x.method]+=x.total;});
  state.bookings.filter(b=>b.void?.refund&&dayOfTs(b.void.at)===date).forEach(b=>{refunded[b.void.refund.method]+=b.void.refund.amount;});
  (state.expenses||[]).filter(e=>e.date===date).forEach(e=>{spent[e.method]+=e.amount;});
  const day=state.bookings.filter(b=>b.date===date);const live=day.filter(isActive);
  return {date,collected,shop,refunded,spent,
    bookingSales:{count:live.length,value:live.reduce((n,b)=>n+b.total,0)},
    outstanding:live.reduce((n,b)=>n+b.due,0),
    voidedCount:day.length-live.length,
    shopCount:sales.length,
    totals:{collected:sumOf(collected),shop:sumOf(shop),refunded:sumOf(refunded),spent:sumOf(spent)}};
}

/** Cash the drawer should start the day with: Owner override for that date, else the last counted cash before it, else 0. */
export function openingCashFor(state,date){
  const o=state.cashOpenings?.[date];if(o)return {amount:o.amount,source:`Set by ${o.by||'Owner'}`};
  const prev=(state.cashChecks||[]).filter(c=>c.date<date).sort((a,b)=>a.date===b.date?a.at.localeCompare(b.at):a.date.localeCompare(b.date)).pop();
  return prev?{amount:prev.counted,source:`Counted cash of ${prev.date}`}:{amount:0,source:'No earlier count'};
}
/** Expected cash = Opening + cash in − cash expenses − cash refunds − cash removed + cash added (docs/01 §3.13). Only method Cash counts. */
export function cashExpectedFor(state,date){
  const f=dayFigures(state,date),op=openingCashFor(state,date);
  const moves=(state.cashMoves||[]).filter(m=>m.date===date);
  const removed=moves.filter(m=>m.type==='removed').reduce((n,m)=>n+m.amount,0),added=moves.filter(m=>m.type==='added').reduce((n,m)=>n+m.amount,0);
  const cashIn=f.collected.Cash+f.shop.Cash,cashExpenses=f.spent.Cash,cashRefunds=f.refunded.Cash;
  return {date,opening:op.amount,openingSource:op.source,bookingCash:f.collected.Cash,shopCash:f.shop.Cash,cashIn,cashExpenses,cashRefunds,removed,added,moves,
    expected:op.amount+cashIn-cashExpenses-cashRefunds-removed+added};
}
/** Counted cash from the drawer: Σ note value × quantity + others (loose change). Whole numbers only. */
export function countTotal(denoms={},others=0){
  let t=0;
  for(const d of DENOMS){const q=denoms[d]??0;if(!Number.isInteger(q)||q<0)throw Error(`Quantity of ৳${d} notes must be a whole number, 0 or more.`);t+=d*q;}
  if(!Number.isInteger(others)||others<0)throw Error('Others must be a whole number of taka, 0 or more.');
  return t+others;
}
/** Tolerance limit in taka, either side (Owner decision R22): a difference of ±৳100 or less is accepted with a warning. */
export const CASH_TOLERANCE=100;
/** Difference = Counted − Expected. 0 = Match (green); 1…±100 = Tolerance (orange); more than ±100 = Mismatch (red). */
export const cashVerdict=diff=>diff===0?'Match':Math.abs(diff)<=CASH_TOLERANCE?'Tolerance':'Mismatch';
/** Which way the drawer is off: Short (counted less than expected), Over (more), or '' when it matches. */
export const cashDirection=diff=>diff===0?'':diff<0?'Short':'Over';
const assertNotFuture=(date,now)=>{if(!/^\d{4}-\d{2}-\d{2}$/.test(String(date)))throw Error('Choose a valid date.');if(date>calendarDate(now))throw Error('You cannot record cash for a future date.');};
/** Save a cash count for a date (Staff or Owner). Every save is kept; the newest is the current one. */
export function saveCashCheck(state,{date,denoms,others=0,role,now=Date.now()}){
  assertNotFuture(date,now);
  const counted=countTotal(denoms,others),e=cashExpectedFor(state,date);
  const rec={date,at:new Date(now).toISOString(),by:role==='Owner'?'Owner':'Staff',opening:e.opening,expected:e.expected,counted,difference:counted-e.expected,verdict:cashVerdict(counted-e.expected),direction:cashDirection(counted-e.expected),
    denoms:Object.fromEntries(DENOMS.map(d=>[d,denoms?.[d]??0])),others,cashIn:e.cashIn,cashExpenses:e.cashExpenses,cashRefunds:e.cashRefunds,removed:e.removed,added:e.added};
  (state.cashChecks||(state.cashChecks=[])).push(rec);return rec;
}
export const checksFor=(state,date)=>(state.cashChecks||[]).filter(c=>c.date===date);
/** Manual adjustment of the drawer (savings, Owner transfer, bank deposit, float top-up). Staff and Owner may both do it (R22). Append-only; correct a mistake with the opposite entry. */
export function addCashMove(state,{date,type,amount,reason,role,now=Date.now()}){
  assertNotFuture(date,now);
  if(type!=='removed'&&type!=='added')throw Error('Choose whether cash was taken out or added.');
  if(!Number.isInteger(amount)||amount<1)throw Error('Amount must be a whole number of taka, at least ৳1.');
  const r=String(reason??'').trim();if(!r)throw Error('Enter a reason.');if(r.length>100)throw Error('Reason is too long (100 characters).');
  const m={id:'CM-'+now.toString(36).toUpperCase()+(state.cashMoves||[]).length,date,type,amount,reason:r,by:role==='Owner'?'Owner':'Staff',at:new Date(now).toISOString()};
  (state.cashMoves||(state.cashMoves=[])).push(m);return m;
}
/** Override of a day's starting cash, by Staff or Owner (R22), kept with who and when. */
export function setOpeningCash(state,{date,amount,role,now=Date.now()}){
  assertNotFuture(date,now);
  if(!Number.isInteger(amount)||amount<0)throw Error('Starting cash must be a whole number of taka, 0 or more.');
  (state.cashOpenings||(state.cashOpenings={}))[date]={amount,by:role==='Owner'?'Owner':'Staff',at:new Date(now).toISOString()};return state.cashOpenings[date];
}
/** The daily report for one date: the PRD §3.12 figures kept separate, plus the saved cash check. */
export function dailyReport(state,date,{role,now=Date.now()}={}){
  assertNotFuture(date,now);
  const f=dayFigures(state,date),e=cashExpectedFor(state,date),checks=checksFor(state,date),check=checks[checks.length-1]||null;
  const digital=METHODS.filter(m=>m!=='Cash').map(m=>({method:m,collected:f.collected[m],shop:f.shop[m],refunded:f.refunded[m],spent:f.spent[m],net:f.collected[m]+f.shop[m]-f.refunded[m]-f.spent[m]}));
  return {date,generatedAt:new Date(now).toISOString(),generatedBy:role==='Owner'?'Owner':'Staff',
    bookingSalesCount:f.bookingSales.count,bookingSales:f.bookingSales.value,bookingCollections:f.totals.collected,bookingOutstanding:f.outstanding,voidedCount:f.voidedCount,
    retailSalesCount:f.shopCount,retailSales:sumOf(f.shop),retailCollections:f.totals.shop,
    refunds:f.totals.refunded,expenses:f.totals.spent,
    cash:{opening:e.opening,openingSource:e.openingSource,bookingCash:e.bookingCash,shopCash:e.shopCash,expenses:e.cashExpenses,refunds:e.cashRefunds,removed:e.removed,added:e.added,expected:e.expected},
    expenseList:(state.expenses||[]).filter(e=>e.date===date).map(e=>({name:e.name,method:e.method,amount:e.amount})),
    digital,check,checkStale:!!check&&check.expected!==e.expected,checkCount:checks.length};
}

// ───────────── Saved daily reports (Owner decision R23): generate many times a day, the last one per date is kept ─────────────
const clone=o=>JSON.parse(JSON.stringify(o));
/** Everything in a report except who/when it was generated; used to tell whether the figures changed since. */
export const reportSignature=r=>{const {generatedAt,generatedBy,...rest}=r;return JSON.stringify(rest);};
/**
 * Generate the daily report for a date and keep it as THE report of that date, replacing the previous one.
 * It can be generated any number of times a day by Staff or Owner; `count` says how many times.
 */
export function generateDailyReport(state,date,{role,now=Date.now()}={}){
  const r=dailyReport(state,date,{role,now}),prev=state.dailyReports?.[date];
  const rec={report:clone(r),generatedAt:r.generatedAt,generatedBy:r.generatedBy,count:(prev?.count||0)+1};
  (state.dailyReports||(state.dailyReports={}))[date]=rec;return rec;
}
/** The last saved report for a date, exactly as it was generated (never recomputed), or null. */
export const lastReport=(state,date)=>state.dailyReports?.[date]||null;
/** True when today's figures differ from the saved report (so the Owner can generate it again). */
export const reportIsOutdated=(state,date,now=Date.now())=>{const rec=lastReport(state,date);if(!rec)return false;return reportSignature(dailyReport(state,date,{now}))!==reportSignature(rec.report);};

// ───────────── Public site: slot availability, news, live (Owner decision R24) ─────────────
/**
 * What the public may see for a date: only time, status and the slot price. NEVER names, mobiles, booking codes or payment amounts.
 * Statuses: Available, Booked (a held slot also shows as Booked), Unavailable (maintenance block), Ended.
 * Dates: today … today + 60 days (the same window as Staff).
 */
export function publicSlots(state,date,now=Date.now()){
  const today=calendarDate(now);
  if(!/^\d{4}-\d{2}-\d{2}$/.test(String(date))||Number.isNaN(Date.parse(date+'T00:00:00Z')))throw Error('Choose a valid date.');
  if(date<today||date>maxStaffDate(today))throw Error('Slots can be viewed from today up to 60 days ahead.');
  return slots.map(s=>{
    const booked=state.bookings.some(b=>isActive(b)&&b.date===date&&b.slot===s.id)||(state.holds||[]).some(h=>h.date===date&&h.slot===s.id&&h.until>now);
    const blocked=(state.blocked||[]).includes(date+':'+s.id);
    const status=isEnded(date,s.id,now)?'Ended':booked?'Booked':blocked?'Unavailable':'Available';
    return {id:s.id,start:s.start,end:s.end,status,price:price(date,s.id)};
  });
}
const cleanUrl=u=>{const t=String(u??'').trim();if(!t)return '';let x;try{x=new URL(t);}catch{throw Error('Image link must be a full https:// address.');}if(x.protocol!=='https:'||t.length>300)throw Error('Image link must be a full https:// address (up to 300 characters).');return x.href;};
function cleanNews({title,body,image}){
  const t=String(title??'').trim(),b=String(body??'').trim();
  if(!t||t.length>100)throw Error('Enter a title (up to 100 characters).');
  if(!b||b.length>2000)throw Error('Enter the story text (up to 2000 characters).');
  return {title:t,body:b,image:cleanUrl(image)};
}
const needOwner=role=>{if(role!=='Owner')throw Error('Only the Owner can change the news.');};
/** Owner publishes a news/story post. Posts are never deleted (hide instead). */
export function addNews(state,{title,body,image,role,now=Date.now()}){
  needOwner(role);const v=cleanNews({title,body,image});
  const n={id:'N'+now.toString(36).toUpperCase()+(state.news||[]).length,...v,published:true,at:new Date(now).toISOString(),updatedAt:new Date(now).toISOString(),by:'Owner'};
  (state.news||(state.news=[])).push(n);return n;
}
export function updateNews(state,id,{title,body,image,role,now=Date.now()}){
  needOwner(role);const n=(state.news||[]).find(x=>x.id===id);if(!n)throw Error('Post not found.');
  Object.assign(n,cleanNews({title,body,image}),{updatedAt:new Date(now).toISOString()});return n;
}
/** Hide a post from the public or show it again. Nothing is deleted. */
export function setNewsPublished(state,id,published,{role,now=Date.now()}){
  needOwner(role);const n=(state.news||[]).find(x=>x.id===id);if(!n)throw Error('Post not found.');
  n.published=!!published;n.updatedAt=new Date(now).toISOString();return n;
}
/** Published posts only, newest first, as the public sees them (no internal fields). */
export const publicNews=(state,now=Date.now())=>(state.news||[]).filter(n=>n.published&&(!n.expiresAt||Date.parse(n.expiresAt)>now)).sort((a,b)=>b.at.localeCompare(a.at)).map(({id,title,body,image,photo,at})=>({id,title,body,image:photo||image,at}));
/**
 * Public live view: the video is shown only when the stream is running AND the Owner allowed the public to watch.
 * Otherwise the public learns nothing about the stream (no URL).
 */
export function publicStream(state){
  if(!state.live||!state.publicLive||!state.stream)return {live:false,embed:null};
  let id=null;try{id=parseStreamUrl(state.stream).id;}catch{}
  return id?{live:true,embed:embedUrl(id)}:{live:false,embed:null};
}

/**
 * Phone number shown on the public site's "Call to book" button. The Owner sets it (nothing is invented).
 * Digits, spaces, + ( ) - only; 6–20 characters. Empty = no number shown.
 */
export function setContactPhone(state,{phone,role}){
  if(role!=='Owner')throw Error('Only the Owner can change the phone number.');
  const p=String(phone??'').trim();
  if(p&&!/^[+0-9][0-9 +()-]{5,19}$/.test(p))throw Error('Enter a phone number with digits only (6 to 20 characters), for example 01712345678.');
  state.contactPhone=p;return p;
}
/** The number as the public sees it, plus a dialable form for a tel: link; null when none is set. */
export function publicContact(state){
  const p=String(state.contactPhone||'').trim();
  return p?{phone:p,tel:p.replace(/[^+0-9]/g,'')}:null;
}
/** The next free slots of today (not ended, not booked) for the Live page side list, max n. */
export function nextFreeSlots(state,now=Date.now(),n=3){
  return publicSlots(state,calendarDate(now),now).filter(x=>x.status==='Available').slice(0,n);
}

/**
 * Slot counts for one date, classified exactly like the cards on the Bookings page
 * (a booked slot counts as Booked even after it has ended; then Blocked, Ended, On Hold, Available).
 */
export function daySummary(state,date,now=Date.now()){
  const c={booked:0,blocked:0,ended:0,onHold:0,available:0};
  for(const s of slots){
    const booked=state.bookings.some(b=>isActive(b)&&b.date===date&&b.slot===s.id);
    const blocked=(state.blocked||[]).includes(date+':'+s.id);
    const held=(state.holds||[]).some(h=>h.date===date&&h.slot===s.id&&h.until>now);
    if(booked)c.booked++;else if(blocked)c.blocked++;else if(isEnded(date,s.id,now))c.ended++;else if(held)c.onHold++;else c.available++;
  }
  return {total:slots.length,...c};
}
