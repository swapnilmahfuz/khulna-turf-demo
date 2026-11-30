import {assertCanBook} from './clock.js';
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
  if(state.bookings.some(b=>b.date===hold.date&&b.slot===hold.slot))throw Error('Slot is no longer available.');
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
