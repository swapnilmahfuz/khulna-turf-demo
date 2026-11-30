import test from 'node:test';
import assert from 'node:assert/strict';
import {esc,parseStreamUrl,embedUrl} from '../domain.js';

// Fix 5: YouTube embed
test('video id is found in watch, youtu.be, live, embed and shorts links',()=>{
  const id='jfKfPfyJRdk';
  for(const u of [`https://www.youtube.com/watch?v=${id}`,`https://youtube.com/watch?v=${id}&t=5`,`https://m.youtube.com/watch?v=${id}`,`https://youtu.be/${id}`,`https://youtu.be/${id}?si=abc`,`https://www.youtube.com/live/${id}`,`https://www.youtube.com/embed/${id}`,`https://www.youtube.com/shorts/${id}`])
    assert.equal(parseStreamUrl(u).id,id,u);
});
test('links without a video id are accepted but not embeddable',()=>{
  assert.equal(parseStreamUrl('https://www.youtube.com/@khulnaturf/live').id,null);
  assert.equal(parseStreamUrl('https://www.youtube.com/watch?v=short').id,null);
  assert.equal(parseStreamUrl('https://www.youtube.com/watch').id,null);
});
test('non-YouTube, non-HTTPS and malformed URLs are rejected',()=>{
  for(const u of ['http://www.youtube.com/watch?v=jfKfPfyJRdk','https://evil.com/watch?v=jfKfPfyJRdk','https://youtube.com.evil.com/watch?v=jfKfPfyJRdk','javascript:alert(1)','not a url',''])
    assert.throws(()=>parseStreamUrl(u),/HTTPS YouTube/,u);
});
test('embed url uses youtube-nocookie.com and refuses unsafe ids',()=>{
  assert.equal(embedUrl('jfKfPfyJRdk'),'https://www.youtube-nocookie.com/embed/jfKfPfyJRdk');
  for(const bad of ['','abc','"><script>alert(1)</script>','jfKfPfyJRdk/../x',null,undefined])assert.throws(()=>embedUrl(bad),/Invalid/);
});

// Fix 6: HTML escaping
test('esc neutralises HTML in product names',()=>{
  assert.equal(esc('<img src=x onerror=alert(1)>'),'&lt;img src=x onerror=alert(1)&gt;');
  assert.equal(esc('"quoted" & \'single\''),'&quot;quoted&quot; &amp; &#39;single&#39;');
  assert.equal(esc(null),'');assert.equal(esc(undefined),'');assert.equal(esc(42),'42');
});
