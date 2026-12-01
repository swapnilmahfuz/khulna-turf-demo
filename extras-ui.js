// Screens for the features added after the first demo (see extras.js). Everything here is simulated in the browser.
import * as X from './extras.js';
import {slots,money,esc} from './domain.js';
import {calendarDate,addDays,maxStaffDate} from './clock.js';

let C=null;                              // the app's helpers: {state,save,render,toast,role,logoUrl,oldNewsView,contactBtn,longDate}
export const init=ctx=>{C=ctx;};
const S=()=>C.state(),owner=()=>C.role()==='Owner';
const when=iso=>new Date(iso).toLocaleString('en-GB',{timeZone:'Asia/Dhaka',day:'numeric',month:'short',hour:'2-digit',minute:'2-digit'});
const ownerNote=()=>owner()?'':'<p class="notice">Only the Owner can change this. Role selection is a demo convenience, not authentication.</p>';
const run=(fn,ok)=>{try{const r=fn();C.save();C.render();if(ok)C.toast(typeof ok==='function'?ok(r):ok);}catch(e){C.toast(e.message);}};

// ───────────── routes of the public pages ─────────────
export const pubTab=hash=>{const h=hash.replace(/\/$/,'');
  if(h==='#/public/news')return 'news';if(h==='#/public/store')return 'store';if(h==='#/public/live')return 'live';
  if(/^#\/public\/book\/\d{4}-\d{2}-\d{2}\/\d{1,2}$/.test(h))return 'book';if(/^#\/public\/pay\/[\w-]+$/.test(h))return 'pay';
  if(/^#\/public\/result\/[\w-]+$/.test(h))return 'result';if(/^#\/public\/ticket\/[\w-]+$/.test(h))return 'ticket';return 'slots';};
export const navKey=t=>['book','pay','result','ticket'].includes(t)?'slots':t;
const last=()=>location.hash.replace(/\/$/,'').split('/').pop();
export const bookHref=(date,slot)=>`#/public/book/${date}/${slot}`;
export const cron=state=>{const a=X.purgeFeed(state),b=X.expireCheckouts(state);return a.stories+a.news+b>0;};

// ───────────── public: Feed and Store ─────────────
export function feedView(){
  const st=X.activeStories(S());
  const rail=st.length?`<div class="pub-stories" id="stories" aria-label="Stories (they disappear after 24 hours)">${st.map((s,i)=>`<button type="button" class="pub-story" data-story="${i}" aria-label="Open story ${i+1}"><img src="${s.photo}" alt="" width="72" height="72"></button>`).join('')}</div>
<div class="pub-storyview" id="storyview" hidden role="dialog" aria-modal="true" aria-label="Story"><div class="bars" id="storybars"></div><img id="storyimg" alt="Story"><button type="button" class="x" id="storyclose" aria-label="Close">×</button><button type="button" class="nx prev" id="storyprev" aria-label="Previous">‹</button><button type="button" class="nx next" id="storynext" aria-label="Next">›</button></div>`:'';
  return C.oldNewsView().replace(/(<p class="pub-lead">[\s\S]*?<\/p>)/,m=>m+rail).replace('NEWS &amp; STORIES','FEED');
}
export function storeView(){
  const all=X.publicStore(S()),cats=[...new Set(all.map(p=>p.category).filter(Boolean))],cat=storeCat&&cats.includes(storeCat)?storeCat:'';
  const items=all.filter(p=>!cat||p.category===cat);
  return `<section class="pub-section pub-store"><div class="pub-eyebrow"><i></i>STORE</div><h1 class="pub-h1 small"><span>Gear from the</span><span class="lime">turf shop.</span></h1><p class="pub-lead">Balls, drinks and match-day gear. Visit the turf to buy; this page shows what we have and the price.</p>
${cats.length>1?`<nav class="pub-chips" aria-label="Categories"><a href="#/public/store" data-store-cat="" class="${cat===''?'on':''}">All</a>${cats.map(c=>`<a href="#/public/store" data-store-cat="${esc(c)}" class="${cat===c?'on':''}">${esc(c)}</a>`).join('')}</nav>`:''}
${items.length?`<div class="pub-storegrid">${items.map(p=>`<article class="store-card${p.available?'':' soldout'}">${p.photo?`<img class="store-img" src="${p.photo}" alt="${esc(p.name)}" loading="lazy">`:`<div class="store-img store-noimg" aria-hidden="true">${esc(p.icon||'⚽')}</div>`}<div class="store-text"><small>${esc(p.category)}</small><h3 class="disp">${esc(p.name)}</h3><div class="store-row"><b class="disp">${money(p.price)}</b><span class="pill ${p.available?'available':'ended'}">${p.available?'Available':'Sold out'}</span></div></div></article>`).join('')}</div>`:'<div class="pub-empty"><span>🛒</span><h3 class="disp">The store is getting ready</h3><p>Check back soon, or visit the turf shop.</p></div>'}
<div class="pub-cta" style="margin-top:28px"><div><h2 class="disp">Want something?</h2><p>Ask at the turf shop. Buying on the website comes later.</p></div>${C.contactBtn()}</div></section>`;
}
let storeCat='';

// ───────────── public: book, pay (fake SSLCommerz page), result, ticket ─────────────
const fld='style="width:100%;min-height:48px;margin:6px 0 14px;font-size:20px;padding:0 14px;border-radius:12px;border:1.5px solid #2B5A3F;background:#0B1B13;color:#F3F8F1;box-sizing:border-box"';
export function bookView(){
  const [,,,date,slot]=location.hash.split('/');let q;
  try{if(!X.onlineOpen(S()))throw Error('Online booking is closed right now. Please call the turf.');q=X.quoteOnline(S(),date,Number(slot));}catch(e){return `<section class="pub-section"><div class="pub-eyebrow"><i></i>BOOK ONLINE</div><h1 class="pub-h1 small" style="margin-bottom:48px"><span>Not</span><span class="lime">available.</span></h1><div class="pub-side"><p>${esc(e.message)}</p><a class="pub-btn" href="#/public">Back to slots</a></div></section>`;}
  return `<section class="pub-section"><div class="pub-eyebrow"><i></i>BOOK ONLINE</div><h1 class="pub-h1 small" style="margin-bottom:48px"><span>Book your</span><span class="lime">slot.</span></h1>
<form class="pub-side" id="book-form" style="max-width:480px"><input type="hidden" name="date" value="${q.date}"><input type="hidden" name="slot" value="${q.slot}">
<p style="font-size:22px"><b>${C.longDate(q.date)}</b><br>${q.start} – ${q.end} ${q.hot?'<span class="prime" style="position:static">HOT</span>':''}<br><span class="lime">${money(q.price)}</span> per slot</p>
<p class="muted">The slot is not held while you fill this form. It is held for 5 minutes only when you press Pay.</p><p class="form-error" id="book-error" role="alert" style="color:#FF8A8A"></p>
<label for="b-name">Your name</label><input id="b-name" name="name" maxlength="100" required autocomplete="name" ${fld}>
<label for="b-mobile">Mobile number (your ticket and SMS go here)</label><input id="b-mobile" name="mobile" inputmode="numeric" maxlength="11" placeholder="01XXXXXXXXX" required autocomplete="tel" ${fld}>
<label for="b-amount">Pay now (${money(q.min)} to ${money(q.price)})</label><input id="b-amount" name="amount" type="number" inputmode="numeric" min="${q.min}" max="${q.price}" value="${q.min}" required ${fld}>
<p class="muted">The rest is paid at the turf. Pay the full price to get your live-watch login at once.</p><button class="pub-btn" type="submit">Pay securely</button>
<p class="muted" style="margin-top:10px">bKash, Nagad, Rocket, cards and net banking on the secure payment page. We never see your card or PIN.</p></form></section>`;
}
export function payView(){
  const c=X.checkoutByToken(S(),last());if(!c)return notFound();
  if(c.status!=='pending')return resultView();
  return `<div class="gw"><p class="gw-warn">DEMO payment page: this pretends to be the SSLCommerz page. No real money moves.</p>
<div class="gw-card"><div class="gw-head"><b>SSLCommerz</b><span>sandbox demo</span></div>
<p class="gw-merchant">Khulna Turf · order ${esc(c.tran)}</p><p class="gw-amount">${money(c.amount)}</p>
<p class="gw-hold">Your slot is held for <b id="gw-timer" data-until="${c.expiresAt}">5:00</b></p>
<div class="gw-methods" role="radiogroup" aria-label="Payment method">${['bKash','Nagad','Rocket','Visa / Mastercard','Net banking'].map((m,i)=>`<label class="gw-m"><input type="radio" name="gwm" ${i===0?'checked':''}> ${m}</label>`).join('')}</div>
<button class="gw-pay" data-gw="success">Pay ${money(c.amount)}</button>
<div class="gw-others"><button data-gw="fail">Payment fails</button><button data-gw="cancel">Cancel</button><button data-gw="late" title="The money is taken, but the slot was lost meanwhile">Pay, but the slot is gone (test)</button></div></div></div>`;
}
export function resultView(){
  const c=X.checkoutByToken(S(),last());if(!c)return notFound();
  const msg={pending:['Checking your','payment.','We are waiting for the payment service to confirm.'],refund_due:['Slot not','available.','Your payment reached us, but this slot could not be kept for you. <b>Your money will be paid back by the turf.</b> Please call us with your mobile number.'],cancelled:['Payment','cancelled.','Nothing was charged. The slot was let go.'],expired:['Payment','expired.','The 5 minutes ran out and the slot was let go. You can try again.'],paid:['Booking','confirmed.','Opening your ticket…']}[c.status]||['Payment','not done.','The payment did not go through, so nothing was charged and the slot was let go. You can try again.'];
  return `<section class="pub-section"><div class="pub-eyebrow"><i></i>PAYMENT</div><h1 class="pub-h1 small" style="margin-bottom:48px"><span>${msg[0]}</span><span class="lime">${msg[1]}</span></h1><div class="pub-side" style="max-width:520px"><p>${msg[2]}</p><p><a class="pub-btn" href="#/public">See slots</a></p>${C.contactBtn()}</div></section>`;
}
export function ticketView(){
  const c=X.checkoutByTicket(S(),last());if(!c)return notFound();
  return `<section class="pub-section"><div class="pub-eyebrow"><i></i>BOOKING CONFIRMED</div><h1 class="pub-h1 small" style="margin-bottom:48px"><span>Your</span><span class="lime">ticket.</span></h1>
<div class="pub-side" style="max-width:520px"><p>Show this ticket at the turf. Keep this page private: anyone with the link can see your name and mobile number. <small>(Demo: the real link is a long secret that only this customer has.)</small></p>
<div id="ticket-box" class="ticket-box"><p class="muted">Making your ticket…</p></div>
<div class="no-print"><button type="button" class="pub-btn" id="save-ticket">Save as picture</button> <button type="button" class="pub-btn static" id="print-ticket">Print / save as PDF</button><p class="muted">We also sent you an SMS (simulated).</p></div></div></section>`;
}
const notFound=()=>'<section class="pub-section"><div class="pub-side"><p>This page was not found.</p><a class="pub-btn" href="#/public">Back to slots</a></div></section>';
async function ticketSvg(b){
  const QR=await import('qrcode');const qr=await QR.toDataURL(location.href.split('#')[0]+'#verify='+encodeURIComponent(b.id),{width:276,margin:1});
  const l=slots[b.slot],due=b.status==='Voided'?0:b.due,e=esc,tk=n=>'Tk '+Number(n).toLocaleString('en-US');
  return `<svg xmlns="http://www.w3.org/2000/svg" width="720" height="1000" viewBox="0 0 720 1000" font-family="Arial, Helvetica, sans-serif"><rect width="720" height="1000" rx="36" fill="#0B1B13"/><rect x="18" y="18" width="684" height="964" rx="26" fill="#0F2A1B" stroke="#3BE07F" stroke-width="3"/><text x="360" y="92" text-anchor="middle" font-size="40" font-weight="800" fill="#C8FF2E" letter-spacing="3">KHULNA TURF</text><text x="360" y="130" text-anchor="middle" font-size="20" fill="#B7C9BE" letter-spacing="4">BOOKING TICKET</text><text x="360" y="230" text-anchor="middle" font-size="76" font-weight="800" fill="#FFFFFF">${e(l.start)} – ${e(l.end)}</text><text x="360" y="285" text-anchor="middle" font-size="30" fill="#C8FF2E">${e(C.longDate(b.date))}</text><rect x="210" y="320" width="300" height="300" rx="18" fill="#FFFFFF"/><image x="222" y="332" width="276" height="276" href="${qr}"/><text x="360" y="672" text-anchor="middle" font-size="46" font-weight="800" fill="#FFFFFF" letter-spacing="2">${e(b.id)}</text><text x="360" y="725" text-anchor="middle" font-size="30" fill="#F3F8F1">${e(b.name)}</text><text x="360" y="765" text-anchor="middle" font-size="26" fill="#B7C9BE">${e(b.mobile)}</text><line x1="60" y1="805" x2="660" y2="805" stroke="#2B5A3F" stroke-width="2"/><text x="60" y="855" font-size="26" fill="#B7C9BE">Total</text><text x="660" y="855" text-anchor="end" font-size="30" font-weight="700" fill="#FFFFFF">${tk(b.total)}</text><text x="60" y="898" font-size="26" fill="#B7C9BE">Paid</text><text x="660" y="898" text-anchor="end" font-size="30" font-weight="700" fill="#FFFFFF">${tk(b.total-due)}</text><text x="60" y="941" font-size="26" fill="#B7C9BE">Due at the turf</text><text x="660" y="941" text-anchor="end" font-size="30" font-weight="700" fill="#${due===0?'3BE07F':'FFB347'}">${tk(due)}</text><text x="360" y="975" text-anchor="middle" font-size="20" font-weight="700" fill="#C8FF2E" letter-spacing="3">${due===0?'FULLY PAID':'BALANCE DUE'}</text></svg>`;
}
let timer=null;
export function bindPublic(){
  clearInterval(timer);timer=null;
  document.querySelectorAll('[data-store-cat]').forEach(a=>a.onclick=e=>{e.preventDefault();storeCat=a.dataset.storeCat;C.render();});
  const f=document.getElementById('book-form');
  if(f)f.onsubmit=e=>{e.preventDefault();const v=Object.fromEntries(new FormData(f));try{const c=X.startOnline(S(),{...v,slot:Number(v.slot),amount:Number(v.amount)});C.save();location.hash='#/public/pay/'+c.token;}catch(err){document.getElementById('book-error').textContent=err.message;}};
  document.querySelectorAll('[data-gw]').forEach(b=>b.onclick=()=>{const t=last();try{X.gatewayResult(S(),t,b.dataset.gw);C.save();location.hash='#/public/result/'+t;C.render();}catch(err){C.toast(err.message);}});
  const gt=document.getElementById('gw-timer');
  if(gt){const upd=()=>{const left=Math.max(0,Math.ceil((Number(gt.dataset.until)-Date.now())/1000));gt.textContent=`${Math.floor(left/60)}:${String(left%60).padStart(2,'0')}`;};upd();timer=setInterval(upd,1000);}
  const rc=X.checkoutByToken(S(),last());
  if(document.querySelector('.pub-side')&&/^#\/public\/result\//.test(location.hash)&&rc?.status==='paid')setTimeout(()=>{location.hash='#/public/ticket/'+rc.ticket;},700);
  const box=document.getElementById('ticket-box');
  if(box){const c=X.checkoutByTicket(S(),last()),b=c&&S().bookings.find(x=>x.id===c.bookingId);if(b)ticketSvg(b).then(svg=>{const url='data:image/svg+xml;charset=utf-8,'+encodeURIComponent(svg);box.innerHTML=`<img id="ticket-img" src="${url}" alt="Booking ticket with QR code" width="360" height="500" style="width:100%;max-width:360px;height:auto;border-radius:18px;display:block;margin:0 auto 14px">`;
    document.getElementById('save-ticket').onclick=()=>{const im=new Image();im.onload=()=>{const cv=document.createElement('canvas');cv.width=1080;cv.height=1500;cv.getContext('2d').drawImage(im,0,0,1080,1500);cv.toBlob(bl=>{const a=document.createElement('a');a.href=URL.createObjectURL(bl);a.download='khulna-turf-ticket.png';a.click();URL.revokeObjectURL(a.href);},'image/png');};im.src=url;};
    document.getElementById('print-ticket').onclick=()=>window.print();});}
  // stories
  const items=[...document.querySelectorAll('.pub-story')],view=document.getElementById('storyview');
  if(items.length&&view){let idx=0,tm=null;const img=document.getElementById('storyimg'),bars=document.getElementById('storybars'),close=()=>{clearTimeout(tm);view.hidden=true;document.body.style.overflow='';};
    const show=i=>{idx=(i+items.length)%items.length;img.src=items[idx].querySelector('img').src;bars.innerHTML=items.map((_,k)=>`<i class="${k<idx?'done':k===idx?'now':''}"></i>`).join('');clearTimeout(tm);tm=setTimeout(()=>idx+1<items.length?show(idx+1):close(),5000);};
    items.forEach((b,i)=>b.onclick=()=>{view.hidden=false;document.body.style.overflow='hidden';show(i);});
    document.getElementById('storyclose').onclick=close;document.getElementById('storyprev').onclick=()=>show(idx-1);document.getElementById('storynext').onclick=()=>idx+1<items.length?show(idx+1):close();}
}

// ───────────── staff / Owner screens ─────────────
let findF={q:'',status:'all',source:'all',from:'',to:''};
export function findView(){
  const list=X.findBookings(S(),findF),sel=(n,opts)=>`<select name="${n}" aria-label="${n}">${opts.map(([k,v])=>`<option value="${k}" ${findF[n]===k?'selected':''}>${v}</option>`).join('')}</select>`;
  return `<section class="panel"><div class="section-title"><div><h3>Find a booking</h3><p class="muted">Type any part of the mobile number, the name or the booking code. Open a booking to collect the rest of the money or print the receipt.</p></div></div>
<form id="find-form" class="inline-form" role="search"><label>Mobile, name or code<input name="q" value="${esc(findF.q)}" placeholder="01711111111 · last digits work too" maxlength="60" autofocus></label><label>Money${sel('status',[['all','All'],['due','Balance due'],['paid','Fully paid'],['void','Voided']])}</label><label>Booked${sel('source',[['all','Everywhere'],['staff','At the turf'],['online','Online']])}</label><label>Date from<input type="date" name="from" value="${findF.from}"></label><label>to<input type="date" name="to" value="${findF.to}"></label><button class="primary">Search</button> <button type="button" class="secondary" id="find-clear">Clear</button></form>
<p class="muted">${list.length} booking${list.length===1?'':'s'} found.</p>
<div class="table-wrap"><table><tr><th>Date · slot</th><th>Customer</th><th>Code</th><th>Total</th><th>Paid</th><th>Due</th><th>Status</th><th></th></tr>${list.length?list.map(b=>{const voided=b.status==='Voided';return `<tr><td>${C.longDate(b.date)}<small>${slots[b.slot].start}–${slots[b.slot].end}</small></td><td><b>${esc(b.name)}</b><small>${esc(b.mobile)}</small></td><td><button class="link" data-receipt="${esc(b.id)}">${esc(b.id)}</button>${b.source==='online'?' <span class="badge">Online</span>':''}</td><td>${money(b.total)}</td><td>${money(b.total-(voided?0:b.due))}</td><td><b>${money(voided?0:b.due)}</b></td><td>${voided?'Void':b.due>0?'Balance due':'Fully paid'}</td><td>${!voided&&b.due>0?`<button class="primary" data-collect="${esc(b.id)}">Collect ${money(b.due)}</button>`:''}</td></tr>`;}).join(''):'<tr><td colspan="8" class="muted">No booking matches. Try fewer digits of the mobile number.</td></tr>'}</table></div></section>`;
}
export function onlineView(){
  const st=S(),dues=st.refundDues.slice().reverse(),pending=dues.filter(d=>d.status==='pending').length,rows=st.checkouts.slice().reverse().slice(0,40);
  return `<section class="panel"><div class="section-title"><div><h3>Online booking settings</h3><p class="muted">Customers book and pay on the public site. The Owner decides the least a customer pays now; the rest is paid at the turf.</p></div></div>${ownerNote()}
${owner()?`<form id="online-form" class="inline-form"><label class="check"><input type="checkbox" name="enabled" ${st.online.enabled?'checked':''}> Customers can book and pay online</label><label>The least a customer pays online (৳)<input name="minAdvance" type="number" min="1" max="100000" value="${st.online.minAdvance}" required></label><button class="secondary">Save</button></form>`:`<p>Online booking is <b>${st.online.enabled?'on':'off'}</b>; the least a customer pays is ${money(st.online.minAdvance)}.</p>`}</section>
<section class="panel"><div class="section-title"><div><h3>Money to pay back ${pending?`<span class="badge">${pending}</span>`:''}</h3><p class="muted">Pay these back from the payment gateway panel, then write the refund reference here. All refunds are done by hand by the Owner.</p></div></div>
<div class="table-wrap"><table><tr><th>When</th><th>Customer</th><th>Amount</th><th>Why</th><th>Gateway transaction</th><th>Status</th></tr>${dues.length?dues.map(d=>`<tr><td>${when(d.at)}</td><td>${esc(d.name)}<small>${esc(d.mobile)}</small></td><td>${money(d.amount)}</td><td>${esc(d.reason)}</td><td>${esc(d.ref)}</td><td>${d.status==='done'?`<span class="status available">Paid back</span><small>${esc(d.reference)}</small>`:owner()?`<form class="inline-form dues-form" data-due="${esc(d.id)}"><input name="reference" placeholder="Refund reference" maxlength="100" required><button class="secondary">Paid back</button></form>`:'<span class="status ended">To pay back</span>'}</td></tr>`).join(''):'<tr><td colspan="6" class="muted">Nothing to pay back.</td></tr>'}</table></div></section>
<section class="panel"><div class="section-title"><h3>Latest online payments</h3></div><div class="table-wrap"><table><tr><th>When</th><th>Customer</th><th>Slot</th><th>Pay now</th><th>Status</th><th>Booking</th></tr>${rows.length?rows.map(c=>`<tr><td>${when(new Date(c.startedAt).toISOString())}</td><td>${esc(c.name)}<small>${esc(c.mobile)}</small></td><td>${c.date} · ${slots[c.slot].start}</td><td>${money(c.amount)} / ${money(c.total)}</td><td>${esc(c.status.replace('_',' '))}</td><td>${c.bookingId?`<button class="link" data-receipt="${esc(c.bookingId)}">${esc(c.bookingId)}</button>`:''}</td></tr>`).join(''):'<tr><td colspan="6" class="muted">No online bookings yet. Open the public site and book a slot to see it here.</td></tr>'}</table></div></section>`;
}
export function pricesView(){
  const st=S(),open=X.isUnlocked(st),dis=open&&owner()?'':'disabled',cal=calendarDate();
  const days=X.WEEKDAYS;
  return `<section class="panel"><div class="section-title"><div><h3>Slot prices</h3><p class="muted">Whole taka. A new price applies to new bookings only; bookings already made keep their price. The price of a date is: a special price for that date, otherwise the price of that weekday.</p></div></div>${ownerNote()}
${open?`<div class="lock-note open"><b>Prices are open</b> for 15 minutes. They lock again when you save. <button type="button" class="secondary" id="lock-now">Lock now</button></div>`:`<form id="unlock-form" class="lock-note"><b>Prices are locked.</b> To change a price, type your password. <small>(Demo password: <code>owner</code>)</small> <label>Your password<input name="password" type="password" autocomplete="off" required></label> <button class="primary">Unlock</button></form>`}</section>
<section class="panel"><form id="price-form"><div class="section-title"><h3>Price for every weekday and slot</h3></div><div class="table-wrap"><table class="pricegrid"><tr><th>Slot</th><th>Time</th>${days.map(([n])=>`<th>${n} ৳</th>`).join('')}</tr>${slots.map(s=>`<tr><td>${s.id+1}${X.isHot(st,s.id)?' <span class="hot-tag">HOT</span>':''}</td><td>${s.start} – ${s.end}</td>${days.map(([n,d])=>`<td><input name="p-${d}-${s.id}" type="number" min="1" max="1000000" value="${X.weekdayPrice(st,d,s.id)}" ${dis} aria-label="${n} price slot ${s.id+1}" required></td>`).join('')}</tr>`).join('')}</table></div><button class="primary" ${dis}>Save prices</button></form></section>
<section class="panel"><div class="section-title"><div><h3>Special price for one date (event, Eid...)</h3></div></div>
<form id="ex-form" class="inline-form"><label>Date<input name="date" type="date" min="${cal}" max="${addDays(cal,400)}" required ${dis}></label><label>Price ৳<input name="price" type="number" min="1" required ${dis}></label><label>Reason<input name="reason" maxlength="150" placeholder="Eid day" required ${dis}></label><fieldset ${dis}><legend>Slots</legend>${slots.map(s=>`<label class="check inl"><input type="checkbox" name="slot" value="${s.id}"> ${s.start}</label>`).join('')}</fieldset><button class="secondary" ${dis}>Save special price</button></form>
<h4>Coming special prices</h4>${X.comingExceptions(st).length?`<div class="table-wrap"><table>${X.comingExceptions(st).map(e=>`<tr><td><b>${C.longDate(e.date)}</b></td><td>${slots[e.slot].start}–${slots[e.slot].end}</td><td>${money(e.price)}</td><td class="muted">${esc(e.reason)}</td><td><button class="secondary" data-ex-del="${e.date}:${e.slot}" ${dis}>Remove</button></td></tr>`).join('')}</table></div>`:'<p class="empty-line">None.</p>'}</section>
<section class="panel"><form id="hot-form"><div class="section-title"><div><h3>HOT slots</h3><p class="muted">A HOT label shows on the calendar and the public page. It does not change the price. No password needed.</p></div></div>${slots.map(s=>`<label class="check inl"><input type="checkbox" name="hot" value="${s.id}" ${X.isHot(st,s.id)?'checked':''} ${owner()?'':'disabled'}> ${s.start}</label>`).join('')}<div><button class="secondary" ${owner()?'':'disabled'}>Save HOT labels</button></div></form></section>`;
}
export function feedAdminView(){
  const st=S(),stories=X.activeStories(st),posts=(st.news||[]).slice().sort((a,b)=>b.at.localeCompare(a.at));
  return `<section class="panel"><div class="section-title"><div><h3>Feed</h3><p class="muted">A <b>story</b> is one picture that disappears after 24 hours. A <b>news post</b> is deleted after 15 days unless you tick <b>Keep</b>. When time is up, the post and its picture are deleted from the hosting for good.</p></div></div>${ownerNote()}
<div class="demo-time"><b>Demo only:</b> watch things disappear. <button class="secondary" id="age-day">Skip 25 hours</button> <button class="secondary" id="age-15">Skip 16 days</button></div></section>
<section class="panel"><div class="section-title"><h3>Add a story</h3></div>${owner()?`<form id="story-form" class="inline-form"><label>Picture (JPG, PNG or WebP)<input type="file" name="photo" accept="image/jpeg,image/png,image/webp" required></label><button class="primary">Post story</button></form>`:''}
${stories.length?`<div class="story-admin">${stories.map(s=>`<div><img src="${s.photo}" alt="Story" width="96" height="128"><small>until ${when(s.expiresAt)}</small>${owner()?`<button class="secondary" data-story-del="${esc(s.id)}">Delete now</button>`:''}</div>`).join('')}</div>`:'<p class="empty-line">No story is live right now.</p>'}</section>
<section class="panel"><div class="section-title"><h3>Write a news post</h3></div>${owner()?`<form id="post-form"><label>Title (up to 100 characters)<input name="title" maxlength="100" required></label><label>Text (up to 2000 characters)<textarea name="body" rows="4" maxlength="2000" required></textarea></label><label>Picture (optional)<input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label><label class="check"><input type="checkbox" name="keep"> Keep this post (do not delete it after 15 days)</label><p class="form-error" id="post-error" role="alert"></p><button class="primary">Publish</button></form>`:''}</section>
<section class="panel"><div class="section-title"><h3>Posts</h3></div>${posts.length?`<div class="table-wrap"><table><tr><th>Post</th><th>Deletion</th><th></th></tr>${posts.map(n=>`<tr><td><b>${esc(n.title)}</b><small>${when(n.at)} · ${n.published?'visible':'hidden'}</small></td><td>${n.keep?'<span class="status available">Kept</span>':n.expiresAt?`<span class="status booked">Deleted for good on ${when(n.expiresAt)}</span>`:'<span class="status available">Old post, no deletion date</span>'}</td><td class="row-actions">${owner()?`<label class="check inl"><input type="checkbox" data-keep="${esc(n.id)}" ${n.keep?'checked':''}> Keep</label> <button class="secondary" data-post-del="${esc(n.id)}">Delete now</button>`:''}</td></tr>`).join('')}</table></div>`:'<p class="empty-line">No posts yet.</p>'}</section>`;
}
export function storeAdminView(){
  const st=S();
  return `<section class="panel"><div class="section-title"><div><h3>Store on the website</h3><p class="muted">Tick the products that should show on the public Store, with a photo. The public sees the name, price, photo and Available / Sold out only. It uses the same stock as the shop register. Nothing shows until you tick it.</p></div></div>${ownerNote()}
<div class="table-wrap"><table><tr><th>Product</th><th>Price</th><th>Stock</th><th>On the website</th><th>Photo</th></tr>${st.products.map(p=>`<tr><td><b>${esc(p.name)}</b><small>${esc(p.category)}</small></td><td>${money(p.price)}</td><td>${p.stock}</td><td><label class="check inl"><input type="checkbox" data-site="${p.id}" ${p.site?'checked':''} ${owner()?'':'disabled'}> Show</label></td><td>${p.photo?`<img src="${p.photo}" alt="" width="56" height="56" style="object-fit:cover;border-radius:10px"> `:''}${owner()?`<input type="file" accept="image/jpeg,image/png,image/webp" data-photo="${p.id}" aria-label="Photo of ${esc(p.name)}">${p.photo?` <button class="secondary" data-photo-del="${p.id}">Remove</button>`:''}`:''}</td></tr>`).join('')}</table></div></section>`;
}
export const adminViews={'Find booking':findView,'Online payments':onlineView,'Prices':pricesView,'Feed':feedAdminView,'Store listing':storeAdminView};
export const adminNav=[['Find booking','⌕'],['Online payments','◈'],['Prices','৳'],['Feed','✎'],['Store listing','▤']];
export const adminSub={'Find booking':'Search every booking by mobile number.','Online payments':'Payments from the public site and money to pay back.',Prices:'Owner-controlled prices with a password lock.',Feed:'Stories (24 hours) and news (15 days, or Keep).','Store listing':'Choose what the public Store shows.'};

// A picture from the computer, made small so it fits in the browser's storage.
const photoOf=file=>new Promise((res,rej)=>{if(!file||!file.size)return res('');const fr=new FileReader();fr.onerror=()=>rej(Error('The picture could not be read.'));fr.onload=()=>{const im=new Image();im.onerror=()=>rej(Error('Choose a JPG, PNG or WebP picture.'));im.onload=()=>{const m=640,r=Math.min(1,m/Math.max(im.width,im.height)),cv=document.createElement('canvas');cv.width=Math.max(1,Math.round(im.width*r));cv.height=Math.max(1,Math.round(im.height*r));cv.getContext('2d').drawImage(im,0,0,cv.width,cv.height);res(cv.toDataURL('image/jpeg',0.8));};im.src=fr.result;};fr.readAsDataURL(file);});
export function bindAdmin(tab){
  const $=s=>document.querySelector(s),role=C.role(),st=S();
  if(tab==='Find booking'&&$('#find-form')){$('#find-form').onsubmit=e=>{e.preventDefault();findF=Object.fromEntries(new FormData(e.target));C.render();};$('#find-clear').onclick=()=>{findF={q:'',status:'all',source:'all',from:'',to:''};C.render();};}
  if(tab==='Online payments'){
    if($('#online-form'))$('#online-form').onsubmit=e=>{e.preventDefault();const f=new FormData(e.target),m=Number(f.get('minAdvance'));if(!Number.isInteger(m)||m<1)return C.toast('Enter a whole number of taka.');st.online.enabled=f.get('enabled')==='on';st.online.minAdvance=m;C.save();C.render();C.toast('Online booking settings saved');};
    document.querySelectorAll('.dues-form').forEach(f=>f.onsubmit=e=>{e.preventDefault();run(()=>X.markPaidBack(st,f.dataset.due,new FormData(f).get('reference'),{role}),'Marked as paid back');});}
  if(tab==='Prices'){
    if($('#unlock-form'))$('#unlock-form').onsubmit=e=>{e.preventDefault();run(()=>X.unlockPrices(st,{password:new FormData(e.target).get('password'),role}),'Prices are open for 15 minutes (or until you save).');};
    if($('#lock-now'))$('#lock-now').onclick=()=>{X.lockPrices(st);C.save();C.render();C.toast('Prices are locked.');};
    if($('#price-form'))$('#price-form').onsubmit=e=>{e.preventDefault();const cells={};for(const [k,v] of new FormData(e.target)){const m=/^p-(\d)-(\d+)$/.exec(k);if(m)(cells[m[1]]||(cells[m[1]]={}))[m[2]]=v;}run(()=>X.savePrices(st,{cells,role}),n=>n?`${n} price(s) changed and locked again. Bookings already made keep their old price.`:'No price was different. Locked again.');};
    if($('#ex-form'))$('#ex-form').onsubmit=e=>{e.preventDefault();const f=new FormData(e.target);run(()=>X.addException(st,{date:f.get('date'),slotIds:f.getAll('slot').map(Number),price:f.get('price'),reason:f.get('reason'),role}),'Special price saved and locked again.');};
    document.querySelectorAll('[data-ex-del]').forEach(b=>b.onclick=()=>{const [date,slot]=b.dataset.exDel.split(':');run(()=>X.removeException(st,{date,slot:Number(slot),role}),'Special price removed and locked again.');});
    if($('#hot-form'))$('#hot-form').onsubmit=e=>{e.preventDefault();run(()=>X.setHotSlots(st,new FormData(e.target).getAll('hot').map(Number),{role}),'HOT labels saved.');};}
  if(tab==='Feed'){
    if($('#age-day'))$('#age-day').onclick=()=>{X.ageFeed(st,25*X.HOUR);const r=X.purgeFeed(st);C.save();C.render();C.toast(`25 hours later: ${r.stories} story deleted, ${r.news} news deleted.`);};
    if($('#age-15'))$('#age-15').onclick=()=>{X.ageFeed(st,16*X.DAY);const r=X.purgeFeed(st);C.save();C.render();C.toast(`16 days later: ${r.stories} stories and ${r.news} news deleted. Kept posts stay.`);};
    if($('#story-form'))$('#story-form').onsubmit=async e=>{e.preventDefault();try{const photo=await photoOf(e.target.photo.files[0]);X.addStory(st,{photo,role});C.save();C.render();C.toast('The story is live for 24 hours.');}catch(err){C.toast(err.message);}};
    if($('#post-form'))$('#post-form').onsubmit=async e=>{e.preventDefault();try{const f=new FormData(e.target),photo=await photoOf(e.target.photo.files[0]);X.addFeedPost(st,{title:f.get('title'),body:f.get('body'),photo,keep:f.get('keep')==='on',role});C.save();C.render();C.toast('The post was published.');}catch(err){const el=$('#post-error');if(el)el.textContent=err.message;else C.toast(err.message);}};
    document.querySelectorAll('[data-story-del]').forEach(b=>b.onclick=()=>run(()=>X.deleteStory(st,b.dataset.storyDel,{role}),'The story was deleted.'));
    document.querySelectorAll('[data-post-del]').forEach(b=>b.onclick=()=>run(()=>X.deletePost(st,b.dataset.postDel,{role}),'The post was deleted for good.'));
    document.querySelectorAll('[data-keep]').forEach(c=>c.onchange=()=>run(()=>X.setKeep(st,c.dataset.keep,c.checked,{role}),c.checked?'Kept: it will not be deleted.':'Not kept: it will be deleted in 15 days.'));}
  if(tab==='Store listing'){
    document.querySelectorAll('[data-site]').forEach(c=>c.onchange=()=>run(()=>X.setSite(st,Number(c.dataset.site),{show:c.checked,role}),c.checked?'Now on the website.':'Hidden from the website.'));
    document.querySelectorAll('[data-photo]').forEach(i=>i.onchange=async()=>{try{const photo=await photoOf(i.files[0]);X.setSite(st,Number(i.dataset.photo),{show:st.products.find(p=>p.id===Number(i.dataset.photo)).site,photo,role});C.save();C.render();C.toast('Photo saved.');}catch(err){C.toast(err.message);}});
    document.querySelectorAll('[data-photo-del]').forEach(b=>b.onclick=()=>{const p=st.products.find(x=>x.id===Number(b.dataset.photoDel));run(()=>X.setSite(st,p.id,{show:p.site,removePhoto:true,role}),'Photo removed.');});}
}
