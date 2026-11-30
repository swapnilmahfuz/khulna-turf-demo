import {assertCanBook,calendarDate,addDays} from './clock.js';
// 16 slots of 90 minutes covering the regular day: slot index 0 = 00:00–01:30 … index 15 = 22:30–24:00 (R20).
export const slots=Array.from({length:16},(_,i)=>{const n=i*90;const time=m=>m===1440?'24:00':`${String(Math.floor(m/60)).padStart(2,'0')}:${String(m%60).padStart(2,'0')}`;return {id:i,start:time(n),end:time(n+90)};});
// Weekday = Sun–Thu, weekend = Fri–Sat (by the booking's calendar date). Evening premium = 18:00–24:00 (indices 12–15).
export const price=(date,id)=>{const day=new Date(date+'T12:00:00').getDay();return (day===5||day===6?2200:1800)+(id>=12&&id<=15?400:0);};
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
