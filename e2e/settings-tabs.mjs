// Real-browser check of the Settings tabs (R75): which card shows where, that a save returns to its own tab, and that a phone does not scroll sideways.
// Usage: BASE_URL=http://127.0.0.1:8000 OWNER_LOGIN=... OWNER_PASSWORD=... node e2e/settings-tabs.mjs
import {chromium} from '@playwright/test';
import assert from 'node:assert/strict';

const BASE=process.env.BASE_URL||'http://127.0.0.1:8000';
const LOGIN=process.env.OWNER_LOGIN,PASS=process.env.OWNER_PASSWORD;
assert.ok(LOGIN&&PASS,'set OWNER_LOGIN and OWNER_PASSWORD');
const browser=await chromium.launch({...(process.env.CHROMIUM_PATH?{executablePath:process.env.CHROMIUM_PATH}:{}),headless:true,args:['--no-sandbox']});
const errors=[];
const shown=async p=>p.evaluate(()=>[...document.querySelectorAll('form.card[data-tab]')].filter(f=>f.offsetParent).map(f=>f.id||f.getAttribute('action').split('/').pop()));
try{
  // one sign-in for the whole run (the login box allows only a few tries a minute)
  let STATE;{const bc=await browser.newContext();const bp=await bc.newPage();await bp.goto(BASE+'/login');await bp.fill('#login',LOGIN);await bp.fill('#password',PASS);await bp.click('button.btn');await bp.waitForURL('**/dashboard');STATE=await bc.storageState();await bc.close();}
  for(const [name,opts] of [['computer',{viewport:{width:1280,height:900}}],['phone',{viewport:{width:390,height:800},isMobile:true,hasTouch:true}]]){
    const ctx=await browser.newContext({...opts,storageState:STATE});const p=await ctx.newPage();p.on('pageerror',e=>errors.push(e.message));
    await p.goto(BASE+'/settings');
    const labels=await p.locator('#settabs .settab').allInnerTexts();
    assert.deepEqual(labels,['General','Public site','Online payment','SMS','Email','Prices','Offers'],name+': the tabs');
    // General is the first tab: its two cards (settings + void PIN), nothing else
    assert.deepEqual(await shown(p),['general','pin'],name+': General shows its own cards only');
    assert.equal(await p.locator('#settabs .settab[aria-selected=true]').innerText(),'General');
    // each tab shows its own cards
    for(const [tab,expect] of [['Public site',['public','offer','seo-card']],['Online payment',['payment-gateway']],['SMS',['sms-provider','sms-test']],['Email',['mail-server','register-email','register-send']]]){
      await p.locator('#settabs .settab',{hasText:tab}).click();
      assert.deepEqual(await shown(p),expect,`${name}: the ${tab} tab`);
    }
    assert.match(p.url(),/#tab-email$/,name+': the address names the tab');
    if(name==='phone')assert.equal(await p.evaluate(()=>document.documentElement.scrollWidth<=390+1),true,name+': no sideways scroll on the Settings page');
    // a link to a card opens its tab
    await p.goto(BASE+'/settings#sms-test');assert.deepEqual(await shown(p),['sms-provider','sms-test'],name+': #sms-test opens the SMS tab');
    // a save returns to its own tab and shows its message there
    await p.locator('#settabs .settab',{hasText:'Online payment'}).click();
    await p.getByRole('button',{name:'Save online payment'}).click();
    await p.waitForURL('**/settings#payment-gateway');
    assert.deepEqual(await shown(p),['payment-gateway'],name+': back on the Online payment tab after saving');
    // a refused entry reopens its tab too (a wrong mobile number in the test SMS)
    await p.locator('#settabs .settab',{hasText:'SMS'}).click();
    await p.fill('#test_mobile','12345');
    await p.evaluate(()=>{document.querySelector('#test_mobile').removeAttribute('required');});
    await p.getByRole('button',{name:'Send test SMS'}).click();
    await p.locator('#sms-test .flash.bad').waitFor();
    assert.deepEqual(await shown(p),['sms-provider','sms-test'],name+': the SMS tab is open after a refused entry');
    // General save keeps working (the old e2e flows depend on it)
    await p.goto(BASE+'/settings');
    await p.getByRole('button',{name:'Save settings'}).click();
    await p.getByText('Settings saved.').waitFor();
    assert.deepEqual(await shown(p),['general','pin'],name+': General again after saving');
    await ctx.close();
  }
  assert.deepEqual(errors,[],'no page errors');
  console.log('settings tabs OK');
}finally{await browser.close();}
