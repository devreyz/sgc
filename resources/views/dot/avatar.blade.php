<svg class="campo-orb" viewBox="0 0 100 100" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
   <defs>
    <linearGradient id="base" x1=".16" x2=".69" y1=".06" y2="1"><stop stop-color="var(--mid)"/><stop offset=".63" stop-color="var(--main)"/><stop offset="1" stop-color="var(--deep)"/></linearGradient>
    <radialGradient id="lit" cx="62%" cy="16%" r="65%"><stop stop-color="var(--top)"/><stop offset=".58" stop-color="var(--high)" stop-opacity=".8"/><stop offset="1" stop-color="var(--mid)" stop-opacity="0"/></radialGradient>
    <radialGradient id="reflex" cx="22%" cy="92%" r="55%"><stop stop-color="var(--glint)" stop-opacity=".66"/><stop offset="1" stop-color="var(--glint)" stop-opacity="0"/></radialGradient>
    <path id="crystal" d="M0-18C2-18 2-15 3.5-11Q5.5-5 12-3.4L17-2Q20.8 0 17 2L12 3.4Q5.5 5 3.5 11C2 15 2 18 0 18S-2 15-3.5 11Q-5.5 5-12 3.4L-17 2Q-20.8 0-17-2L-12-3.4Q-5.5-5-3.5-11C-2-15-2-18 0-18Z"/>
    <path id="petal" d="M50 4C64 4 67 15 79 21C94 28 101 43 92 60C85 71 90 82 77 91C67 98 60 94 50 94C39 94 28 99 18 89C8 80 13 70 6 56Q-3 31 21 21C33 15 35 4 50 4Z"/>
   </defs>
   <g id="shell"><use href="#petal" fill="url(#base)"/><use href="#petal" fill="url(#lit)"/><use href="#petal" fill="url(#reflex)"/></g>
   <g id="stars" fill="white"><use href="#crystal" x="49" y="52"/><use id="little" href="#crystal" transform="translate(66 36) scale(.36)"/></g>
   <g id="meter" opacity="0" stroke="#fff" stroke-width="5.4" stroke-linecap="round"><path d="M33 46v9"/><path d="M44 38v25"/><path d="M55 35v31"/><path d="M66 43v15"/></g>
  </svg>
