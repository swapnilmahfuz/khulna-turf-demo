{{-- The hero: one floodlit field with a football story and a cricket story that take turns (public/js/hero.js). Decorative only. --}}
<div class="pub-pitch-wrap"><svg class="pub-pitch" viewBox="0 0 600 400" aria-hidden="true" focusable="false">
  <defs>
    <pattern id="pstripe" width="100" height="400" patternUnits="userSpaceOnUse"><rect width="50" height="400" fill="#1C8A4A"/><rect x="50" width="50" height="400" fill="#17773F"/></pattern>
    <radialGradient id="plight" cx="50%" cy="30%" r="70%"><stop offset="0" stop-color="#fff" stop-opacity=".28"/><stop offset="1" stop-color="#fff" stop-opacity="0"/></radialGradient>
    <symbol id="fb" viewBox="0 0 100 100"><defs><radialGradient id="pbG" cx="36%" cy="30%" r="80%"><stop offset="0" stop-color="#fff"/><stop offset=".55" stop-color="#EEF2EE"/><stop offset="1" stop-color="#9FAAA2"/></radialGradient><radialGradient id="pbS" cx="50%" cy="50%" r="50%"><stop offset=".62" stop-color="#000" stop-opacity="0"/><stop offset="1" stop-color="#000" stop-opacity=".42"/></radialGradient><clipPath id="pbC"><circle cx="50" cy="50" r="48"/></clipPath></defs><circle cx="50" cy="50" r="48" fill="url(#pbG)"/><g clip-path="url(#pbC)"><path d="M50.0 36.5L50.0 16.5M38.1 7.9L36.4 1.9M61.9 7.9L63.6 1.9M42.7 -6.1L74.1 16.8L105.6 39.6M62.8 45.8L81.9 39.6M86.4 25.7L91.6 22.2M93.7 48.3L100.0 48.0M101.1 25.7L89.1 62.7L77.0 99.7M57.9 60.9L69.7 77.1M84.4 77.1L89.3 81.0M65.1 91.1L67.3 96.9M88.9 91.1L50.0 91.1L11.1 91.1M42.1 60.9L30.3 77.1M34.9 91.1L32.7 96.9M15.6 77.1L10.7 81.0M23.0 99.7L10.9 62.7L-1.1 25.7M37.2 45.8L18.1 39.6M6.3 48.3L0.0 48.0M13.6 25.7L8.4 22.2M-5.6 39.6L25.9 16.8L57.3 -6.1" fill="none" stroke="#5B665F" stroke-width="1.3" stroke-linejoin="round" stroke-linecap="round"/><g fill="#0B1410" stroke="#0B1410" stroke-width="1" stroke-linejoin="round"><polygon points="50.0,36.5 62.8,45.8 57.9,60.9 42.1,60.9 37.2,45.8"/><polygon points="50.0,16.5 38.1,7.9 42.7,-6.1 57.3,-6.1 61.9,7.9"/><polygon points="81.9,39.6 86.4,25.7 101.1,25.7 105.6,39.6 93.7,48.3"/><polygon points="69.7,77.1 84.4,77.1 88.9,91.1 77.0,99.7 65.1,91.1"/><polygon points="30.3,77.1 34.9,91.1 23.0,99.7 11.1,91.1 15.6,77.1"/><polygon points="18.1,39.6 6.3,48.3 -5.6,39.6 -1.1,25.7 13.6,25.7"/></g></g><circle cx="50" cy="50" r="48" fill="url(#pbS)"/><ellipse cx="36" cy="27" rx="13" ry="7" fill="#fff" opacity=".45" transform="rotate(-30 36 27)"/><circle cx="50" cy="50" r="48" fill="none" stroke="#3A463F" stroke-width="1"/></symbol>
    <g id="lOut" fill="none"><rect pathLength="1" x="20" y="20" width="560" height="360"/></g>
    <g id="lIn" fill="none"><path pathLength="1" d="M300 20V380"/><circle pathLength="1" cx="300" cy="200" r="52"/><rect pathLength="1" x="20" y="110" width="96" height="180"/><rect pathLength="1" x="20" y="153" width="36" height="94"/><rect pathLength="1" x="484" y="110" width="96" height="180"/><rect pathLength="1" x="544" y="153" width="36" height="94"/></g>
  </defs>
  <rect width="600" height="400" fill="url(#pstripe)"/><rect width="600" height="400" fill="url(#plight)"/>

  <g fill="none" stroke-linecap="round" stroke-linejoin="round">
    <use href="#lOut" class="base" stroke="#F3F8F1" stroke-width="3" stroke-opacity=".7"/>
    <g class="fm"><use href="#lIn" class="base" stroke="#F3F8F1" stroke-width="3" stroke-opacity=".7"/></g>
    <use href="#lOut" class="tr trOut" stroke="#C8FF2E" stroke-width="4"/>
    <g class="fm"><use href="#lIn" class="tr trIn" stroke="#C8FF2E" stroke-width="3.5"/></g>
  </g>
  <circle class="fm" cx="300" cy="200" r="5" fill="#F3F8F1"/>

  <!-- ============ football story ============ -->
  <g id="scF" class="sc on">
    <g class="goal gl"><rect x="3" y="165" width="17" height="70" fill="rgba(255,255,255,.08)" stroke="#F3F8F1" stroke-width="2"/><path class="net" d="M3 177H20M3 189H20M3 201H20M3 213H20M3 225H20M9 165V235M15 165V235" stroke="#F3F8F1" stroke-opacity=".45"/></g>
    <g class="goal gr"><rect x="580" y="165" width="17" height="70" fill="rgba(255,255,255,.08)" stroke="#F3F8F1" stroke-width="2"/><path class="net" d="M580 177H597M580 189H597M580 201H597M580 213H597M580 225H597M585 165V235M591 165V235" stroke="#F3F8F1" stroke-opacity=".45"/></g>
    <g fill="none" stroke="#C8FF2E" stroke-width="2.5" stroke-linecap="round" stroke-dasharray="1" stroke-dashoffset="1">
      <path class="pass" pathLength="1" style="--d:.57s;--t:1.05s" d="M300 200L360 130"/>
      <path class="pass" pathLength="1" style="--d:2.0s;--t:1.05s" d="M360 130L440 260"/>
      <path class="pass" pathLength="1" style="--d:3.42s;--t:1.05s" d="M440 260L500 170"/>
      <path class="pass shot" pathLength="1" style="--d:4.94s;--t:.8s" d="M500 170L588 196"/>
    </g>
    <g class="players" stroke="#07140E" stroke-width="2">
      <circle class="pl a" cx="360" cy="130" r="9" fill="#C8FF2E" style="--d:1.6s"/>
      <circle class="pl a" cx="440" cy="260" r="9" fill="#C8FF2E" style="--d:3.03s"/>
      <circle class="pl a" cx="500" cy="170" r="9" fill="#C8FF2E" style="--d:4.46s"/>
      <circle class="pl a" cx="250" cy="150" r="9" fill="#C8FF2E"/>
      <circle class="pl d" cx="330" cy="212" r="9" fill="#F3F8F1"/>
      <circle class="pl d" cx="418" cy="190" r="9" fill="#F3F8F1" style="--k:1"/>
      <circle class="pl d" cx="470" cy="228" r="9" fill="#F3F8F1" style="--k:2"/>
      <circle class="pl gk" cx="571" cy="200" r="9" fill="#FFB020"/>
      <circle class="pl gkl" cx="29" cy="200" r="9" fill="#FFB020"/>
    </g>
    <g class="ring"><circle cx="588" cy="196" r="6" fill="none" stroke="#C8FF2E" stroke-width="3"/></g>
    <text class="goaltxt" x="410" y="104" text-anchor="middle">GOAL!</text>
    <g class="fpos"><ellipse cx="3" cy="10" rx="10" ry="4" fill="rgba(0,0,0,.35)"/><g class="frot"><use href="#fb" x="-12" y="-12" width="24" height="24"/></g></g>
  </g>

  <!-- ============ cricket story ============ -->
  <g id="scC" class="sc">
    <ellipse class="ropebase" pathLength="1" cx="300" cy="200" rx="272" ry="172" fill="none" stroke="#F3F8F1" stroke-opacity=".85" stroke-width="3" stroke-linecap="round"/>
    <ellipse class="tr trRope" pathLength="1" cx="300" cy="200" rx="272" ry="172" fill="none" stroke="#C8FF2E" stroke-width="3.5" stroke-linecap="round"/>
    <ellipse class="rope" pathLength="1" cx="300" cy="200" rx="272" ry="172" fill="none" stroke="#C8FF2E" stroke-width="4" stroke-linecap="round" stroke-dasharray="1" stroke-dashoffset="1"/>
    <g class="strip">
      <rect class="stripfill" x="182" y="184" width="236" height="32" rx="3" fill="#C9B27A"/>
      <rect class="stripline" pathLength="1" x="182" y="184" width="236" height="32" rx="3" fill="none" stroke="#F3F8F1" stroke-width="2.5" stroke-dasharray="1" stroke-dashoffset="1"/>
      <path d="M206 178V222M394 178V222" stroke="#F3F8F1" stroke-width="2" stroke-opacity=".9"/>
      <g fill="#F3F8F1"><circle cx="190" cy="194" r="2.4"/><circle cx="190" cy="200" r="2.4"/><circle cx="190" cy="206" r="2.4"/><circle cx="410" cy="194" r="2.4"/><circle cx="410" cy="200" r="2.4"/><circle cx="410" cy="206" r="2.4"/></g>
    </g>
    <g class="fld" fill="#F3F8F1" stroke="#07140E" stroke-width="1.5"><circle cx="110" cy="120" r="6"/><circle cx="130" cy="300" r="6"/><circle cx="500" cy="110" r="6"/><circle cx="505" cy="305" r="6"/><circle cx="300" cy="62" r="6"/></g>
    <path class="trail" pathLength="1" d="M356 200Q230 36 80 56" fill="none" stroke="#C8FF2E" stroke-width="3" stroke-linecap="round" stroke-dasharray="1" stroke-dashoffset="1"/>
    <circle class="bowler" cx="150" cy="200" r="8" fill="#C8FF2E" stroke="#07140E" stroke-width="2"/>
    <g class="batter"><ellipse cx="392" cy="218" rx="9" ry="13" fill="#F3F8F1" stroke="#07140E" stroke-width="2"/><circle cx="392" cy="218" r="6" fill="#FFB020" stroke="#07140E" stroke-width="1.5"/>
      <g class="bat"><rect x="0" y="-2" width="14" height="4" rx="2" fill="#6B4A2A"/><rect x="12" y="-5.5" width="40" height="11" rx="4" fill="#E2B76B" stroke="#7A5527" stroke-width="1.5"/></g></g>
    <text class="sixtxt" x="150" y="112" text-anchor="middle">SIX!</text>
    <g class="cpos"><ellipse cx="3" cy="9" rx="7" ry="3" fill="rgba(0,0,0,.35)"/><g class="crot"><circle r="6.5" fill="#C62828" stroke="#7E1414" stroke-width="1"/><path d="M-5.5 -1.5Q0 2 5.5 -1.5M-5 2Q0 5.5 5 2" fill="none" stroke="#fff" stroke-width="1" stroke-dasharray="1.6 1.4"/></g></g>
  </g>
</svg></div>
<span class="pub-hint" aria-hidden="true">TAP THE PITCH</span>
