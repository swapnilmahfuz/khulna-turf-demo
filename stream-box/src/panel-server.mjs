import http from 'node:http';
import fs from 'node:fs';
import path from 'node:path';
import crypto from 'node:crypto';

const TYPES={'.html':'text/html; charset=utf-8','.css':'text/css; charset=utf-8','.js':'text/javascript; charset=utf-8','.woff2':'font/woff2','.svg':'image/svg+xml','.txt':'text/plain; charset=utf-8'};
const STATIC=/^\/(?:|index\.html|panel\.css|panel\.js|logo\.svg|fonts\/[\w.-]+\.(?:woff2|txt))$/;
const same=(a,b)=>{const x=Buffer.from(String(a||'')),y=Buffer.from(String(b));return x.length===y.length&&crypto.timingSafeEqual(x,y);};

/**
 * The control panel web server. Safety rules:
 *  - listens on 127.0.0.1 only (not on the Wi-Fi/LAN);
 *  - every /api call needs the secret token (new on every start);
 *  - the Host header must be 127.0.0.1 or localhost (blocks DNS-rebinding), and a browser Origin must match (blocks other websites);
 *  - only a fixed list of files is served; the .env file is never reachable.
 */
export function createPanelServer({runtime,panelDir,token=crypto.randomBytes(24).toString('hex'),port=0,onQuit=()=>{}}){
  let listenPort=0;
  const json=(res,code,obj)=>{const b=JSON.stringify(obj);res.writeHead(code,{'content-type':'application/json; charset=utf-8','cache-control':'no-store','x-content-type-options':'nosniff'});res.end(b);};
  const hostOk=h=>h===`127.0.0.1:${listenPort}`||h===`localhost:${listenPort}`;
  const originOk=o=>!o||o===`http://127.0.0.1:${listenPort}`||o===`http://localhost:${listenPort}`;
  const body=req=>new Promise((resolve,reject)=>{
    let n=0;const parts=[];
    req.on('data',c=>{n+=c.length;if(n>8192){reject(Object.assign(new Error('too big'),{status:413}));req.destroy();}else parts.push(c);});
    req.on('end',()=>{try{resolve(parts.length?JSON.parse(Buffer.concat(parts).toString('utf8')):{});}catch{reject(Object.assign(new Error('bad json'),{status:400}));}});
    req.on('error',reject);
  });

  const routes={
    'GET /api/state':async()=>runtime.state(),
    'POST /api/scan':async()=>runtime.scan(),
    'POST /api/camera':async b=>runtime.setCamera(b),
    'POST /api/key':async b=>runtime.setKey(b.key),
    'POST /api/speed':async b=>runtime.setSpeed(b.mbps),
    'POST /api/check':async()=>runtime.check(),
    'POST /api/start':async()=>runtime.start(),
    'POST /api/stop':async()=>runtime.stop(),
    'POST /api/autostart':async b=>runtime.setAutostart(!!b.on),
    'GET /api/log':async()=>({text:runtime.logTail(80)}),
    'POST /api/quit':async()=>{setTimeout(onQuit,200);return {ok:true};}
  };

  const server=http.createServer(async(req,res)=>{
    try{
      if(!hostOk(req.headers.host||''))return json(res,403,{ok:false,error:'bad host'});
      const url=new URL(req.url,'http://x');
      const key=`${req.method} ${url.pathname}`;
      if(url.pathname.startsWith('/api/')){
        if(!originOk(req.headers.origin))return json(res,403,{ok:false,error:'bad origin'});
        if(!same(req.headers['x-panel-token'],token))return json(res,401,{ok:false,error:'bad token'});
        if(req.method==='GET'&&url.pathname==='/api/snapshot.jpg'){
          try{const img=await runtime.snapshot();res.writeHead(200,{'content-type':'image/jpeg','cache-control':'no-store'});return res.end(img);}
          catch(e){return json(res,502,{ok:false,error:'no picture'});}
        }
        const h=routes[key];if(!h)return json(res,404,{ok:false,error:'not found'});
        if(req.method==='POST'&&!/^application\/json/i.test(req.headers['content-type']||''))return json(res,415,{ok:false,error:'json only'});
        const b=req.method==='POST'?await body(req):{};
        return json(res,200,await h(b));
      }
      if(req.method!=='GET'||!STATIC.test(url.pathname))return json(res,404,{ok:false,error:'not found'});
      const rel=url.pathname==='/'?'index.html':url.pathname.slice(1);
      const f=path.join(panelDir,rel);
      if(!f.startsWith(panelDir))return json(res,404,{ok:false});
      let data;try{data=fs.readFileSync(f);}catch{return json(res,404,{ok:false,error:'not found'});}
      res.writeHead(200,{'content-type':TYPES[path.extname(f)]||'application/octet-stream','cache-control':'no-store','x-content-type-options':'nosniff','content-security-policy':"default-src 'self'; img-src 'self' blob: data:; style-src 'self' 'unsafe-inline'; frame-ancestors 'none'"});
      res.end(data);
    }catch(e){
      if(!res.headersSent)json(res,e.status||500,{ok:false,error:e.status?String(e.message):'something went wrong'});else res.end();
    }
  });
  return {
    token,
    address:()=>server.address(),
    async listen(){
      await new Promise((resolve,reject)=>{server.once('error',reject);server.listen(port,'127.0.0.1',resolve);});
      listenPort=server.address().port;
      return {port:listenPort,url:`http://127.0.0.1:${listenPort}/#t=${token}`};
    },
    close:()=>new Promise(r=>{server.closeAllConnections?.();server.close(()=>r());})
  };
}
