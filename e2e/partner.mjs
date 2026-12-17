// Real-browser check of the Managing partner role (R78): rename the Owner account, add a partner, the partner signs in, nobody can switch a partner off.
// Usage: BASE_URL=http://127.0.0.1:8000 OWNER_LOGIN=... OWNER_PASSWORD=... node e2e/partner.mjs
import {chromium} from '@playwright/test';
import assert from 'node:assert/strict';

const BASE=process.env.BASE_URL||'http://127.0.0.1:8000';
const LOGIN=process.env.OWNER_LOGIN,PASS=process.env.OWNER_PASSWORD;
assert.ok(LOGIN&&PASS,'set OWNER_LOGIN and OWNER_PASSWORD');
const browser=await chromium.launch({...(process.env.CHROMIUM_PATH?{executablePath:process.env.CHROMIUM_PATH}:{}),headless:true,args:['--no-sandbox']});
const errors=[];
const login=async(l,pw)=>{const c=await browser.newContext({viewport:{width:1100,height:900}});const p=await c.newPage();p.on('pageerror',e=>errors.push(e.message));await p.goto(BASE+'/login');await p.fill('#login',l);await p.fill('#password',pw);await p.click('button.btn');await p.waitForURL('**/dashboard');return p;};
try{
  const o=await login(LOGIN,PASS);
  // the Owner account gets the business name
  await o.goto(BASE+'/profile');await o.fill('#name','Khulna Turf');await o.getByRole('button',{name:'Save name'}).click();await o.getByText('Your name was saved.').waitFor();
  assert.equal(await o.locator('#name').inputValue(),'Khulna Turf');
  // add a Managing partner
  await o.goto(BASE+'/staff');
  await o.fill('#name','Partner One');await o.fill('#login','01733333301');await o.selectOption('#role','partner');await o.fill('#password','partner-password-1');
  assert.equal(await o.locator('form[action$="/staff"] [data-ticks]').isHidden(),true,'no tick list for a partner');
  await o.getByRole('button',{name:'Add',exact:true}).click();await o.getByText('The person was added.').waitFor();
  const card=o.locator('.card',{hasText:'Partner One'}).last();
  assert.equal(await card.getByText('Managing partner').count()>0,true);
  assert.equal(await card.locator('button',{hasText:/Switch off/i}).count(),0,'a partner has no switch-off button');
  // the partner signs in and sees the owner pages, but cannot set the PIN
  const p=await login('01733333301','partner-password-1');
  for(const u of ['/settings','/staff','/prices','/admin/health']){const r=await p.goto(BASE+u);assert.equal(r.status(),200,'partner can open '+u);}
  await p.goto(BASE+'/staff');
  assert.equal(await p.locator('.card',{hasText:'Khulna Turf'}).locator('button',{hasText:/Switch off/i}).count(),0,'the Owner cannot be switched off by a partner');
  await p.goto(BASE+'/settings');
  const token=await p.locator('input[name=_token]').first().inputValue();
  const pin=await p.request.post(BASE+'/settings/pin',{form:{_token:token,pin:'123456',pin_confirmation:'123456'}});
  assert.equal(pin.status(),403,'a partner cannot set the void PIN');
  assert.deepEqual(errors,[],'no page errors');
  console.log('partner OK');
}finally{await browser.close();}
