/**
 * Turn a technical error into plain words: what happened, and what to do (Bangla first, simple English second).
 * Returns {code, bn, en, steps:[{bn,en}]}. Never contains the original technical text.
 */
const RULES=[
 {code:'wrong_password',re:/401|unauthori[sz]ed|authorization failed|authentication|forbidden|403/i,
  bn:'ক্যামেরার পাসওয়ার্ড ভুল মনে হচ্ছে।',en:'The camera password seems wrong.',
  steps:[{bn:'ক্যামেরার নিচে বা পিছনের স্টিকারে "Verification code" লেখা আছে — ওটাই পাসওয়ার্ড।',en:'Use the "Verification code" on the camera sticker.'},{bn:'বড়/ছোট হাতের অক্ষর মিলিয়ে আবার লিখে চেষ্টা করো।',en:'Type it again, same capital/small letters.'}]},
 {code:'no_path',re:/404|not found.*rtsp|method describe failed/i,
  bn:'ক্যামেরা পাওয়া গেছে, কিন্তু ছবির ঠিকানা মেলেনি।',en:'Camera found, but its picture address did not match.',
  steps:[{bn:'"ক্যামেরা আবার খুঁজি" চাপো — সফটওয়্যার নিজে অন্য ঠিকানা চেষ্টা করবে।',en:'Press "Find camera again".'}]},
 {code:'camera_off',re:/connection refused|econnrefused|no route to host|network is unreachable|ehostunreach|timed out|timeout|etimedout|could not reach the camera/i,
  bn:'ক্যামেরার সাথে যোগাযোগ হচ্ছে না।',en:'Cannot talk to the camera.',
  steps:[{bn:'ক্যামেরার লাইট জ্বলছে কি না দেখো। না জ্বললে প্লাগ খুলে আবার লাগাও।',en:'Check the camera light. If off, unplug and plug it again.'},{bn:'ক্যামেরা আর এই কম্পিউটার একই ওয়াইফাই/রাউটারে আছে কি না দেখো।',en:'The camera and this PC must be on the same router.'},{bn:'১ মিনিট পর আবার চেষ্টা করো।',en:'Wait 1 minute and try again.'}]},
 {code:'ffmpeg_missing',re:/was not found|enoent/i,
  bn:'ভিডিও পাঠানোর প্রোগ্রাম (ffmpeg) পাওয়া যাচ্ছে না।',en:'The video program (ffmpeg) is missing.',
  steps:[{bn:'এই জানালা বন্ধ করো, তারপর START.bat-এ ডাবল-ক্লিক করো। ইন্টারনেট চালু থাকলে ওটা নিজে নামিয়ে নেবে।',en:'Close this and double-click START.bat again (needs internet).'}]},
 {code:'youtube_key',re:/rtmps?:\/\/|broken pipe|connection reset|input\/output error|server returned 4|handshake|stream key|a\.rtmps?\.youtube/i,
  bn:'YouTube ভিডিও নিচ্ছে না। কী (key) ভুল হতে পারে, অথবা YouTube-এ লাইভ চালু করা নেই।',en:'YouTube is not accepting the video. The key may be wrong, or Live is not enabled on the channel.',
  steps:[{bn:'YouTube Studio → Go live → Stream key — নতুন করে কপি করে ধাপ ৩-এ বসাও।',en:'Copy the stream key again from YouTube Studio.'},{bn:'YouTube চ্যানেলে লাইভ চালু আছে কি না দেখো (নতুন চ্যানেলে ২৪ ঘণ্টা লাগে)।',en:'A new channel can need up to 24 hours before Live works.'}]},
 {code:'internet',re:/could not resolve|name or service not known|getaddrinfo|enotfound|network.*down/i,
  bn:'ইন্টারনেট নেই মনে হচ্ছে।',en:'No internet.',
  steps:[{bn:'রাউটারের ইন্টারনেট লাইট দেখো। দরকার হলে রাউটার বন্ধ করে ১০ সেকেন্ড পর চালু করো।',en:'Check the router. Restart it if needed.'}]},
 {code:'no_video',re:/invalid data|no video|does not contain|unsupported codec/i,
  bn:'ক্যামেরা থেকে ছবি পড়া যাচ্ছে না।',en:'Cannot read a picture from the camera.',
  steps:[{bn:'ক্যামেরার অ্যাপে (EZVIZ) ছবি আসছে কি না দেখো।',en:'Check the picture works in the EZVIZ app.'}]}
];
export function explainError(text){
  const t=String(text??'');
  for(const r of RULES)if(r.re.test(t))return {code:r.code,bn:r.bn,en:r.en,steps:r.steps};
  return {code:'unknown',bn:'কিছু একটা সমস্যা হয়েছে।',en:'Something went wrong.',steps:[{bn:'একটু পরে আবার চেষ্টা করো। না হলে মালিককে ফোন করে "লগ" দেখাও (সাহায্য পাতা)।',en:'Try again. If it stays, call the Owner and show the log (Help page).'}]};
}
