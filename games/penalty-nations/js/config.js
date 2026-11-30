/* =====================================================================
   PENALTY NATIONS CUP  -  js/config.js
   كل إعدادات اللعبة هنا. ما تحتاج تعدل أي ملف ثاني.
   This is the ONLY file you need to edit for RTP, multipliers, bets,
   sizes, artwork paths, sounds and the real-money API.
   Loaded as a plain <script> (not part of bundle.min.js), so changes
   apply on refresh - no rebuild needed.
   ===================================================================== */
window.GAME_CONFIG = {

  /* ------------------------------ GENERAL ---------------------------- */
  title: 'Penalty Nations Cup',
  mode: 'demo',               // 'demo' = fun-money, no server  |  'real' = uses the 3 endpoints in `api` below
  currency: '$',
  assetVersion: '1',          // bump this (e.g. '2') after replacing SVG/sound files so browsers reload them

  /* ------------------------------ RTP -------------------------------- */
  // RTP is the ONLY place to change the return-to-player.
  // Every multiplier below is computed as:  rtp * (15 / safeZones) ^ step
  // so the RTP stays exactly the same whenever the player cashes out.
  rtp: 0.96,

  /* ----------------------------- LADDER ------------------------------ */
  maxSteps: 15,               // goals in a row before auto-cashout at the top multiplier. (15 -> Hard reaches x13,774,950; set 5 for "auto-cash after 5 goals")

  /* --------------------------- DIFFICULTIES -------------------------- */
  // safeZones = how many of the 15 zones are a goal on every shot (chance = safeZones / 15).
  //   easy 11/15 (73%)  ->  step multiplier x1.31   | medium 8/15 (53%) -> x1.8 | hard 5/15 (33%) -> x2.88
  // multipliers: null = computed from rtp (recommended).
  //   Or give your own list for steps 1..maxSteps, e.g. [1.2, 1.5, 2, ...]. A manual list ignores `rtp`!
  difficulties: {
    easy:   { label: 'EASY',   safeZones: 11, multipliers: null },
    medium: { label: 'MEDIUM', safeZones: 8,  multipliers: null },
    hard:   { label: 'HARD',   safeZones: 5,  multipliers: null }
  },
  difficultyOrder: ['easy', 'medium', 'hard'],
  defaultDifficulty: 'easy',

  /* ------------------------------- BETS ------------------------------ */
  bets: [1, 2, 5, 10, 20, 50, 100, 200, 500, 1000, 2000, 5000, 10000],
  defaultBet: 100,
  maxWin: 0,                  // cap on a single payout. 0 = no cap

  /* ------------------------------- DEMO ------------------------------ */
  demo: {
    startBalance: 1000000,    // fun-money balance (saved in the browser's localStorage)
    storageKey: 'pnc_demo_balance',
    autoRefill: true          // when the balance is below the smallest bet, refill automatically
  },

  /* ------------------------ ARTWORK (swap by name) -------------------- */
  // Replace the SVG file with the same name and the look changes - no code edit.
  // Or point to a new path/filename here. PNG/WebP also work.
  keeper: {
    easy:   'assets/keeper/easy.svg',
    medium: 'assets/keeper/medium.svg',
    hard:   'assets/keeper/hard.svg'
  },
  // Optional diving pose (hands to the RIGHT, body horizontal; the game mirrors it for left dives).
  // Set an entry to null to make the game just rotate the standing keeper image instead.
  keeperDive: {
    easy:   'assets/keeper/easy_dive.svg',
    medium: 'assets/keeper/medium_dive.svg',
    hard:   'assets/keeper/hard_dive.svg'
  },
  ball: 'assets/ball/ball.svg',
  player: { enabled: false, src: 'assets/player/player.svg' },   // kicker (back view). Off by default, like the reference video
  coin: 'assets/ui/coin.svg',

  /* ------------------------------ SIZES ------------------------------ */
  // 1 = default. 1.2 = 20% bigger. Applies to every screen size.
  sizes: { keeper: 1, ball: 1, goal: 1, diveSprite: 1 },

  /* ------------------------------ LAYOUT ----------------------------- */
  layout: {
    goalAspect: 1.8,          // goal width / height
    goalMaxWidth: 0.9,        // max goal width as a share of the screen width
    goalMaxHeight: 0.4,       // max goal height as a share of free vertical space
    keeperHeight: 0.62        // keeper height as a share of goal height
  },

  /* ------------------------------ TIMING ----------------------------- */
  timing: { flightMs: 520, keeperReactMs: 90, resetMs: 750, betPopupMs: 1500, youWinMs: 2600, ladderWindow: 5 },

  /* ------------------------------ WIN SCREENS ------------------------ */
  // Highest matching `min` (x bet) wins. Each tier has its own title, picture and music.
  winTiers: [
    { id: 'legendary', min: 40, title: 'LEGENDARY WIN', image: 'assets/win/crown_gold.svg',  music: 'music_legendary' },
    { id: 'mega',      min: 30, title: 'MEGA WIN',      image: 'assets/win/trophy_gold.svg', music: 'music_mega' },
    { id: 'epic',      min: 20, title: 'EPIC WIN',      image: 'assets/win/boot_gold.svg',   music: 'music_epic' },
    { id: 'big',       min: 10, title: 'BIG WIN',       image: 'assets/win/ball_gold.svg',   music: 'music_big' }
  ],
  winScreen: { countMs: 3200, autoCloseMs: 0 },   // autoCloseMs 0 = wait for a tap

  /* ------------------------------ SOUNDS (18 files) ------------------ */
  sounds: {
    music_main: 'sounds/music_main.mp3',  music_big: 'sounds/music_big.mp3',   music_epic: 'sounds/music_epic.mp3',
    music_mega: 'sounds/music_mega.mp3',  music_legendary: 'sounds/music_legendary.mp3',
    kick: 'sounds/kick.mp3',      whoosh: 'sounds/whoosh.mp3',    net: 'sounds/net.mp3',        goal: 'sounds/goal.mp3',
    crowd: 'sounds/crowd.mp3',    save: 'sounds/save.mp3',        dive: 'sounds/dive.mp3',      click: 'sounds/click.mp3',
    bet_accept: 'sounds/bet_accept.mp3', claim: 'sounds/claim.mp3', coins_count: 'sounds/coins_count.mp3',
    lose: 'sounds/lose.mp3',      win_stinger: 'sounds/win_stinger.mp3'
  },
  volume: { music: 0.35, sfx: 0.9 },

  /* ------------------------------ TEXTS ------------------------------ */
  texts: {
    betAccepted: 'تم قبول رهانك',
    noFunds: 'الرصيد غير كافٍ',
    demoRefilled: 'تم إعادة تعبئة الرصيد التجريبي',
    error: 'حدث خطأ، حاول مرة أخرى',
    youWin: 'YOU WIN!',
    pressToContinue: 'PRESS ANYWAY TO CONTINUE'
  },

  /* ------------------------- REAL MONEY (3 endpoints) ---------------- */
  // Used only when mode = 'real'. All requests are POST + JSON, see README.md (section 5) for the exact contract.
  //   POST {baseUrl}{paths.start}   { bet, difficulty }        -> { roundId, balance }
  //   POST {baseUrl}{paths.shot}    { roundId, zone }          -> { result:'goal'|'save', step, multiplier, keeperZone, balance, roundOver, autoCashout?, win? }
  //   POST {baseUrl}{paths.settle}  { roundId }                -> { win, multiplier, balance }
  //   GET  {baseUrl}{paths.balance}                            -> { balance }          (optional, used once at startup)
  api: {
    baseUrl: '/api',
    paths: { start: '/round/start', shot: '/shot', settle: '/settle', balance: '/balance' },
    credentials: 'same-origin',
    // === SESSION HOOK: add your session / JWT here. Called before every request.
    headers: function () { return { /* 'Authorization': 'Bearer ' + window.PLAYER_TOKEN */ }; }
  },

  /* ------------------------------ PIXI LIBRARY ----------------------- */
  // For 100% offline hosting put pixi.min.js (v8) in /vendor and it is used first. Otherwise the CDN copy is used.
  pixiLocal: 'vendor/pixi.min.js',
  pixiCdn: 'https://cdn.jsdelivr.net/npm/pixi.js@8.6.6/dist/pixi.min.js'
};
