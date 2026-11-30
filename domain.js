import {assertCanBook,operationalDate} from './clock.js';
export const slots=Array.from({length:16},(_,i)=>{const n=360+i*90;const time=m=>`${String(Math.floor(m/60)%24).padStart(2,'0')}:${String(m%60).padStart(2,'0')}`;return {id:i,start:time(n),end:time(n+90),next:n+90>=1440};});
export const price=(date,id)=>{const day=new Date(date+'T12:00:00').getDay();return (day===5||day===6?2200:1800)+(id>=8&&id<=11?400:0);};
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
 * Void a booking (docs/01 §3.10): reason + void PIN required for Staff and Owner.
 * The booking is never deleted; its slot becomes free. 5 wrong PINs lock voiding for 15 minutes.
 */
export function voidBooking(state,id,{pin,reason,role,now=Date.now()}){
  const guard=state.pin||(state.pin={fails:0,lockedUntil:0});
  if(guard.lockedUntil>now)throw Error(`Too many wrong PINs. Try again in ${Math.ceil((guard.lockedUntil-now)/60000)} minute(s).`);
  const b=state.bookings.find(x=>x.id===id);
  if(!b)throw Error('Booking not found.');
  if(!isActive(b))throw Error('This booking is already voided.');
  if(!String(reason??'').trim())throw Error('Enter a reason for the void.');
  checkPin(state,pin,now);
  b.status='Voided';b.void={reason:String(reason).trim(),by:role==='Owner'?'Owner':'Staff',at:new Date(now).toISOString()};
  return b;
}
/** Plain-text receipt (used for the WhatsApp/share message). */
export function receiptText(b){
  const t=slots[b.slot];const paid=b.total-b.due;
  return [`Khulna Turf — Booking ${b.id}`,`${b.date} ${t.start}–${t.end}${t.next?' (ends next day)':''}`,`Total ${money(b.total)} · Paid ${money(paid)} · Due ${money(b.due)}`,isActive(b)?'Status: Confirmed':'Status: VOIDED'].join('\n');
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
  const sale={id,date:operationalDate(now),at:new Date(now).toISOString(),subtotal:t.subtotal,discount:t.discount,total:t.total,method,items};
  state.sales.push(sale);return sale;
}
/** Plain-text retail receipt (share message). */
export function saleReceiptText(sale){
  return [`Khulna Turf shop — ${sale.id}`,...sale.items.map(i=>`${i.name} × ${i.qty}${i.line!=null?' = '+money(i.line):''}`),...(sale.discount?[`Discount −${money(sale.discount)}`]:[]),`Total ${money(sale.total)} · ${sale.method}`].join('\n');
}

/** Money already paid on a booking (cash received, before any refund). */
export const paidOn=b=>b.total-b.due;
/** Sum of Refund-category expenses recorded against a booking. */
export const refundedOn=(state,b)=>state.expenses.filter(e=>e.category==='Refund'&&e.bookingId===b.id).reduce((n,e)=>n+e.amount,0);
/** What can still be refunded for a voided booking: paid − already refunded. Active bookings can't be refunded. */
export const refundable=(state,b)=>isActive(b)?0:Math.max(0,paidOn(b)-refundedOn(state,b));
/** Voided bookings that still have money to refund (the Refund dropdown). */
export const refundableBookings=state=>state.bookings.filter(b=>refundable(state,b)>0);
/**
 * Record a refund as an expense with category "Refund" linked to a voided booking.
 * Rules: only voided bookings; whole taka; never more than paid − already refunded; reference needed for non-cash;
 * No PIN: a refund is a regular expense entry for Staff and Owner (Owner decision R18); only voiding needs the void PIN. Nothing is deleted or edited.
 */
export function addRefundExpense(state,{bookingId,amount,method,reference,role,now=Date.now()}){
  const b=state.bookings.find(x=>x.id===bookingId);
  if(!b)throw Error('Choose a voided booking.');
  if(isActive(b))throw Error('Only voided bookings can be refunded. Void the booking first.');
  if(!Number.isInteger(amount)||amount<1)throw Error('Refund amount must be a whole number of taka, at least ৳1.');
  const left=refundable(state,b);
  if(amount>left)throw Error(left?`You can refund at most ${money(left)} for this booking.`:'Nothing left to refund for this booking.');
  if(!METHODS.includes(method))throw Error('Choose a payment method.');
  const ref=String(reference??'').trim();
  if(method!=='Cash'&&!ref)throw Error('Enter a reference for a non-cash refund.');
  const e={name:`Refund · ${b.id} · ${b.name}`,amount,method,reference:ref||undefined,date:operationalDate(now),at:new Date(now).toISOString(),category:'Refund',bookingId:b.id,by:role==='Owner'?'Owner':'Staff'};
  state.expenses.push(e);return e;
}
