// Secrets (camera password, YouTube stream key, device token) must never appear in logs or screens.
const esc=s=>s.replace(/[.*+?^${}()|[\]\\]/g,'\\$&');
/** Replace every secret string, and any user:password@ part of a URL, with ***. */
export function maskSecrets(text,secrets=[]){
  let t=String(text??'');
  for(const s of secrets){if(s&&String(s).length>=4)t=t.replace(new RegExp(esc(String(s)),'g'),'***');}
  return t.replace(/(\b[a-z][a-z0-9+.-]*:\/\/)([^\s/@:]+):([^\s/@]*)@/gi,'$1$2:***@');
}
/** The secrets of a config: stream key, device token, and the password inside the camera URL. */
export function secretsOf(cfg){
  const out=[cfg.streamKey,cfg.deviceToken];
  try{const u=new URL(cfg.cameraUrl);if(u.password)out.push(decodeURIComponent(u.password),u.password);if(u.username&&u.password)out.push(u.username+':'+u.password);}catch{}
  return out.filter(Boolean);
}
