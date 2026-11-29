// واجهة اللعبة: الطريق، الدجاجة، السيارات، الأزرار، النوافذ.
import { CAR_START_Y, CAR_END_Y, carRandom } from '../shared/traffic.mjs';
(function () {
  const C = CR_CONFIG, E = CR_Engine, Net = CR_Net, A = CR_CLIENT.ASSETS || {};
  const $ = (id) => document.getElementById(id);
  const S = { diff: 'easy', bet: 0, balance: 0, state: 'idle', step: 0, pos: 0, lock: false, music: true, first: true, tile: 80, side: 44, pendingJump: null };
  const motion = { chickenX: 0, chickenFromX: 0, chickenToX: 0, cameraX: 0, cameraFromX: 0, cameraToX: 0, chickenStart: 0, chickenDuration: 220, chickenMoving: false, cars: [], carIds: new Set(), schedule: new Map(), seed: '', roundStart: 0, serverOffset: 0, hasServerTime: false, viewHeight: 0, raf: 0 };
  const EMO_CARS = ['🚕', '🚗', '🚙', '🚌', '🏎️', '🚓', '🚚'];
  const fmt = (n) => Math.floor(n).toLocaleString('en-US');
  const SFX = {};
  function sfx(n) {                                                       // مؤثرات صوتية
    const u = (A.sfx || {})[n]; if (!S.music || !u) return;
    const a = (SFX[n] = SFX[n] || new Audio(u)).cloneNode(); a.volume = 0.6; a.play().catch(() => {});
  }
  function startMusic() {                                                  // تشتغل بعد أول لمسة (شرط المتصفح)
    if (!A.music) return;
    S.audio = S.audio || Object.assign(new Audio(A.music), { loop: true, volume: 0.35 });
    if (S.music) S.audio.play().catch(() => {});
  }
  document.addEventListener('pointerdown', startMusic, { once: true });
  const fmtM = (n) => (n >= 100 ? Math.round(n) : n.toFixed(2));   // مضاعف: خانتين، وبدون كسور فوق 100

  // ---------- الطريق ----------
  const view = $('view'), road = $('road'), tiles = [];
  const chicken = document.createElement('div'); chicken.id = 'chicken'; road.appendChild(chicken);
  for (let i = 0; i <= C.MAX_STEPS; i++) {
    const t = document.createElement('div');
    t.className = i === 0 ? 'tile side' : 'tile';
    if (i > 0) t.innerHTML = '<div class="m"><span></span></div>';
    road.appendChild(t); tiles.push(t);
  }
  const labels = () => tiles.forEach((t, i) => { if (i) t.querySelector('span').textContent = fmtM(E.multiplier(S.diff, i)) + 'X'; });
  function size() {
    S.tile = (view.clientWidth - S.side) / 3.4;
    road.style.setProperty('--tile', S.tile + 'px'); road.style.setProperty('--side', S.side + 'px');
    road.style.width = S.side + C.MAX_STEPS * S.tile + 'px'; motion.viewHeight = view.clientHeight; place(S.pos, true);
  }
  const cx = (i) => (i === 0 ? S.side * 0.5 : S.side + (i - 1) * S.tile + S.tile / 2);
  function place(i, instant) {
    S.pos = i;
    const nextX = cx(i) - 24, nextCameraX = -Math.max(0, i - 2) * S.tile;
    if (instant) {
      motion.chickenX = motion.chickenFromX = motion.chickenToX = nextX;
      motion.cameraX = motion.cameraFromX = motion.cameraToX = nextCameraX;
      motion.chickenMoving = false;
      chicken.style.transform = 'translate3d(' + nextX + 'px, 0, 0)';
      road.style.transform = 'translate3d(' + nextCameraX + 'px, 0, 0)';
    } else {
      motion.chickenFromX = motion.chickenX; motion.chickenToX = nextX;
      motion.cameraFromX = motion.cameraX; motion.cameraToX = nextCameraX;
      motion.chickenStart = performance.now(); motion.chickenDuration = 220;
      motion.chickenMoving = true; ensureFrameLoop();
    }
  }
  function skin(state) {                                                  // صورة أو إيموجي
    const url = state === 'dead' ? A.chickenDead || A.chicken : state === 'win' ? A.chickenWin || A.chicken : A.chicken;
    chicken.className = (url ? 'img ' : '') + (state === 'dead' ? 'hit' : '');
    if (url) { chicken.style.backgroundImage = `url(${url})`; chicken.textContent = ''; }
    else { chicken.style.backgroundImage = ''; chicken.textContent = state === 'dead' ? '💥' : state === 'win' ? '😎' : '🐔'; }
  }

  // ---------- السيارات والمحاكاة الحتمية ----------
  function ensureFrameLoop() {
    if (!motion.raf && !document.hidden && (motion.chickenMoving || motion.cars.length)) motion.raf = requestAnimationFrame(gameFrame);
  }
  function addScheduledCar(item) {
    const lane = Number(item.lane), spawnTime = Number(item.spawnTime), speed = Number(item.speed);
    if (motion.carIds.has(item.carId) || !Number.isInteger(lane) || lane < 1 || lane > C.MAX_STEPS ||
        !tiles[lane] || !Number.isFinite(spawnTime) || !Number.isFinite(speed) || speed <= 0) return;
    if (motion.hasServerTime) {
      const elapsed = (Date.now() + motion.serverOffset - spawnTime) / 1000;
      if (CAR_START_Y + elapsed * speed > CAR_END_Y) {
        motion.carIds.add(item.carId);
        return;
      }
    }
    const c = document.createElement('div'); c.className = 'car';
    const index = Math.abs(carRandom(motion.seed, Number(item.carId.split('-')[0]), Number(item.carId.split('-')[1]))) % Math.max(1, (A.cars || []).length);
    if (A.cars && A.cars.length) { c.classList.add('img'); c.style.backgroundImage = 'url(' + A.cars[index] + ')'; }
    else c.textContent = EMO_CARS[index % EMO_CARS.length];
    c.style.setProperty('--car-size', String(item.carSize || 1.5));
    tiles[lane].appendChild(c);
    motion.carIds.add(item.carId);
    motion.cars.push({ el: c, carId: item.carId, lane, spawnTime, speed });
    ensureFrameLoop();
  }
  function receiveSchedule(data) {
    if (!data || !Array.isArray(data.items) || !data.seed) return;
    motion.seed = data.seed; motion.roundStart = Number(data.roundStart) || 0;
    const serverNow = Number(data.serverNow);
    if (Number.isFinite(serverNow)) { motion.serverOffset = serverNow - Date.now(); motion.hasServerTime = true; }
    (data.items || []).forEach((item) => {
      if (!item || typeof item.carId !== 'string' || !Number.isFinite(Number(item.spawnTime)) ||
          !Number.isInteger(Number(item.lane)) || Number(item.lane) < 1 || Number(item.lane) > C.MAX_STEPS ||
          !Number.isFinite(Number(item.speed)) || Number(item.speed) <= 0) return;
      motion.schedule.set(item.carId, item);
      addScheduledCar(item);
    });
    ensureFrameLoop();
  }
  function gameFrame(now) {
    motion.raf = 0;
    if (document.hidden) { ensureFrameLoop(); return; }
    if (motion.chickenMoving) {
      const t = Math.min(1, (now - motion.chickenStart) / motion.chickenDuration);
      const eased = 1 - Math.pow(1 - t, 3);
      motion.chickenX = motion.chickenFromX + (motion.chickenToX - motion.chickenFromX) * eased;
      motion.cameraX = motion.cameraFromX + (motion.cameraToX - motion.cameraFromX) * eased;
      chicken.style.transform = 'translate3d(' + motion.chickenX + 'px, ' + (-Math.sin(Math.PI * t) * 11) + 'px, 0)';
      road.style.transform = 'translate3d(' + motion.cameraX + 'px, 0, 0)';
      if (t >= 1) {
        motion.chickenMoving = false; motion.chickenX = motion.chickenToX; motion.cameraX = motion.cameraToX;
        chicken.style.transform = 'translate3d(' + motion.chickenX + 'px, 0, 0)';
        road.style.transform = 'translate3d(' + motion.cameraX + 'px, 0, 0)';
        if (S.pendingJump && S.pendingJump.step === S.pos) {
          const pending = S.pendingJump;
          pending.visualDone = true;
          S.step = pending.step;
          if (pending.confirmed) { S.pendingJump = null; S.lock = false; }
          updateProgressUi();
        }
      }
    }
    const serverNow = Date.now() + motion.serverOffset, h = motion.viewHeight || view.clientHeight;
    for (let i = motion.cars.length - 1; i >= 0; i--) {
      const item = motion.cars[i], elapsed = (serverNow - item.spawnTime) / 1000;
      if (elapsed < 0) { item.el.style.visibility = 'hidden'; continue; }
      item.el.style.visibility = 'visible';
      const virtualY = CAR_START_Y + elapsed * item.speed;
      const y = virtualY * h / 1000;
      item.el.style.transform = 'translate3d(0, ' + y + 'px, 0) scale(' + (item.el.style.getPropertyValue('--car-size') || 1.5) + ')';
      if (virtualY > CAR_END_Y) {
        item.el.remove(); motion.cars.splice(i, 1); motion.schedule.delete(item.carId);
      }
    }
    ensureFrameLoop();
  }
  document.addEventListener('visibilitychange', () => { if (!document.hidden) ensureFrameLoop(); });
  ensureFrameLoop();
  function runOver(step) {
    place(step, true); skin('dead'); sfx('hit');
  }

  function spawnFeathers() {
    const rect = chicken.getBoundingClientRect();
    const vrect = view.getBoundingClientRect();
    const cx = rect.left - vrect.left + rect.width / 2;
    const cy = rect.top - vrect.top + rect.height / 2;
    for (let i = 0; i < 8; i++) {
      const p = document.createElement('div');
      p.className = 'feather';
      const angle = (i / 8) * 2 * Math.PI;
      const dist = 30 + Math.random() * 40;
      p.style.left = cx + 'px';
      p.style.top = cy + 'px';
      p.style.setProperty('--dx', Math.cos(angle) * dist + 'px');
      p.style.setProperty('--dy', Math.sin(angle) * dist + 'px');
      view.appendChild(p);
      setTimeout(() => p.remove(), 700);
    }
  }

  // ---------- واجهة ----------
  function toast(t, cls) { const e = $('toast'); e.textContent = t; e.className = cls || ''; e.hidden = false; clearTimeout(toast.t); toast.t = setTimeout(() => (e.hidden = true), 2200); }
  function ui() {
    const active = S.state === 'active';
    view.dataset.difficulty = S.diff;
    $('betv').textContent = fmt(S.bet);
    $('go').className = 'play' + (active ? ' cash' : '');
    $('go').textContent = active ? 'سحب ' + fmt(S.bet * E.multiplier(S.diff, S.step)) : 'لعب';
    $('go').disabled = S.lock || (active ? S.step < 1 : S.bet < C.MIN_BET || S.balance < S.bet);
    document.querySelectorAll('#diffs button').forEach((b) => { b.classList.toggle('on', b.dataset.d === S.diff); b.disabled = active; });
    document.querySelectorAll('#chips button,#clear').forEach((b) => (b.disabled = active));
    $('mult').textContent = (active && S.step ? fmtM(E.multiplier(S.diff, S.step)) : '0') + 'x';
    $('hint').hidden = !(active && S.step === 0 && S.first);
    $('busy').hidden = !S.lock;
    labels();
  }
  function updateProgressUi() {
    const active = S.state === 'active';
    view.dataset.difficulty = S.diff;
    $('go').className = 'play' + (active ? ' cash' : '');
    $('go').textContent = active ? 'سحب ' + fmt(S.bet * E.multiplier(S.diff, S.step)) : 'لعب';
    $('go').disabled = S.lock || !active || S.step < 1;
    $('mult').textContent = (active && S.step ? fmtM(E.multiplier(S.diff, S.step)) : '0') + 'x';
    $('hint').hidden = !(active && S.step === 0 && S.first);
    $('busy').hidden = !S.lock;
  }
  C.CHIPS.forEach((v) => {
    const b = document.createElement('button'); b.innerHTML = '<i class="coin"></i>' + v;
    b.onclick = () => { S.bet = v; ui(); }; $('chips').appendChild(b);
  });
  $('clear').onclick = () => { S.bet = 0; ui(); };
  Object.entries(C.DIFFICULTIES).reverse().forEach(([k, d]) => {          // صعب · عادي · سهل
    const b = document.createElement('button'); b.dataset.d = k; b.textContent = d.label;
    b.onclick = () => { S.diff = k; ui(); }; $('diffs').appendChild(b);
  });

  // ---------- اللعب ----------
  $('go').onclick = () => {
    if (S.lock) return;
    sfx('click');
    if (S.state === 'active') {
      if (S.step < 1) return;
      S.lock = true; ui();
      if (!Net.send({ t: 'cash' })) { S.lock = false; ui(); toast('تعذر إرسال طلب السحب', 'bad'); }
    } else {
      if (S.bet < C.MIN_BET) return toast('اختر مبلغ الرهان أولاً', 'bad');
      if (S.balance < S.bet) return toast('رصيدك أقل من مبلغ الرهان', 'bad');
      S.lock = true; ui();
      if (!Net.send({ t: 'play', amount: S.bet, diff: S.diff })) { S.lock = false; ui(); toast('الخادم غير متصل', 'bad'); }
    }
  };
  view.addEventListener('pointerdown', (event) => {
    if (S.state !== 'active' || S.lock || !Net.connected || S.pendingJump) return;
    event.preventDefault();
    const predictedStep = S.step + 1;
    if (predictedStep > C.MAX_STEPS) return;
    S.lock = true; S.first = false;
    const landingAt = Date.now() + motion.serverOffset + 220;
    const jumpId = predictedStep + '-' + Math.floor(landingAt);
    S.pendingJump = { jumpId, step: predictedStep, landingAt, visualDone: false, confirmed: false };
    place(predictedStep);
    updateProgressUi();
    if (!Net.send({ t: 'jump', jumpId, step: predictedStep, landingAt })) {
      clearTimeout(S.pendingJumpTimer); S.pendingJump = null; place(S.step, true); S.lock = false; skin('idle');
    }
  }, { passive: false });

  Net.on('init', (d) => {
    $('bal').textContent = fmt(d.balance);
    if (d.game) {
      Object.assign(S, { state: 'active', diff: d.game.diff, bet: d.game.amount, step: d.game.step });
      motion.seed = d.game.seed || ''; motion.roundStart = Number(d.game.startedAt) || 0;
      place(d.game.step, true);
    }
    ui(); ensureFrameLoop();
  });
  Net.on('carSchedule', receiveSchedule);
  Net.on('balance', (d) => { S.balance = Number(d.balance) || 0; $('bal').textContent = fmt(S.balance); ui(); });
  Net.on('error', (d) => { S.lock = false; ui(); toast(d.message, 'bad'); });
  Net.on('offline', () => { S.lock = false; ui(); toast('الخادم غير متصل', 'bad'); });
  Net.on('started', (d) => {
    chicken.classList.remove('squashed');
    view.classList.remove('crash-shake');
    document.querySelectorAll('.feather').forEach((el) => el.remove());
    Object.assign(S, { state: 'active', step: 0, bet: d.amount, diff: d.diff, pendingJump: null });
    motion.seed = d.seed || ''; motion.roundStart = Number(d.startedAt) || 0;
    motion.schedule.clear(); motion.carIds.clear(); motion.cars.forEach((x) => x.el.remove()); motion.cars = [];
    skin('idle'); place(0, true); ui(); ensureFrameLoop();
  });
  Net.on('step', (d) => {
    clearTimeout(S.pendingJumpTimer);
    const pending = S.pendingJump;
    sfx('hop');
    if (pending && pending.step === d.step) {
      // Keep the action locked until both the server confirmation and visual
      // interpolation have completed, whichever arrives last.
      pending.confirmed = true;
      if (pending.visualDone) { S.pendingJump = null; S.step = d.step; S.lock = false; }
    } else {
      S.step = d.step; S.pendingJump = null; S.lock = false; place(d.step, true);
    }
    updateProgressUi();
  });
  Net.on('jump_rejected', (d) => {
    clearTimeout(S.pendingJumpTimer); S.pendingJump = null; S.lock = false;
    if (Number.isInteger(d.step)) S.step = d.step;
    skin('idle'); place(S.step, true); updateProgressUi();
  });
  Net.on('dead', (d) => {
    const pending = S.pendingJump; clearTimeout(S.pendingJumpTimer);
    if (d.car) { motion.schedule.set(d.car.carId, d.car); addScheduledCar(d.car); }
    const landingAt = Number(d.landingAt) || (pending && pending.landingAt) || Date.now();
    const finish = () => {
      S.pendingJump = null; S.lock = false; S.state = 'over'; S.step = d.step;
      skin('dead');
      chicken.classList.add('squashed');
      view.classList.add('crash-shake');
      setTimeout(() => view.classList.remove('crash-shake'), 500);
      spawnFeathers();
      sfx('hit'); toast('دعستك سيارة 💥 خسرت ' + fmt(d.amount), 'bad'); ui();
    };
    const wait = Math.max(0, landingAt - (Date.now() + motion.serverOffset));
    if (wait) S.pendingJumpTimer = setTimeout(finish, wait); else finish();
  });
  Net.on('cashed', (d) => { S.lock = false; S.state = 'over'; skin('win'); sfx('win'); toast(`ربحت ${fmt(d.payout)} 🎉  (${fmtM(d.mult)}x)`, 'good'); ui(); });

  // ---------- النوافذ ----------
  function modal(title, html) { $('mtitle').textContent = title; $('mbody').innerHTML = html; $('modal').hidden = false; }
  $('mclose').onclick = () => ($('modal').hidden = true);
  $('bHelp').onclick = () => modal('القواعد', `<ol class="rules"><li>اختر مبلغ لعبك ومستوى الصعوبة المطلوب</li>
    <li>تحرك عبر المسارات، وتجنب الاصطدامات لزيادة معامل الربح الخاص بك</li><li>قرر متى تفوز بناء على مدى تحملك للمخاطر</li></ol>`);
  $('bMusic').onclick = () => {
    S.music = !S.music; $('bMusic').classList.toggle('off', !S.music);
    if (S.music) startMusic(); else if (S.audio) S.audio.pause();
  };
  $('bSync').onclick = () => Net.send({ t: 'sync' });
  $('bLog').onclick = () => { modal('سجل اللعبة', '<div class="tbl"><div class="th"><span>الوقت</span><span>الأرباح</span><span>فوز</span><span>لعب</span></div><div id="rows"></div></div>'); Net.send({ t: 'history' }); };
  Net.on('history', (d) => {
    const r = $('rows'); if (!r) return;
    r.innerHTML = d.rows.map((x) => { const t = new Date(x.ts);
      return `<div class="tr"><span>${String(t.getHours()).padStart(2, '0')}:${String(t.getMinutes()).padStart(2, '0')}</span>
        <span class="${x.win ? 'g' : 'r'}">${fmt(x.win ? x.payout - x.amount : -x.amount)}</span><span>${x.win ? '✔' : '✘'}</span><span>${fmt(x.amount)}</span></div>`; }).join('');
  });
  function openTop() {
    modal('الفائزون اليوم', '<div id="top"></div>');
    Net.send({ t: 'top', range: 'today' });
  }
  $('bTop').onclick = () => openTop();
  Net.on('top', (d) => {
    const t = $('top'); if (!t) return;
    const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (ch) => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    })[ch]);
    t.innerHTML = (d.rows || []).length ? d.rows.map((x) => {
      const name = esc(x.name || 'لاعب');
      const code = esc(x.userCode || '');
      const avatar = typeof x.avatar === 'string' && /^https:\/\//i.test(x.avatar)
        ? ' style="background-image:url(' + x.avatar.replace(/["\\]/g, '') + ')"' : '';
      return '<div class="rk r' + Math.min(Number(x.rank) || 4, 4) + '"><b class="no">' + esc(x.rank) +
        '</b><div class="av"' + avatar + '>' + (avatar ? '' : name.slice(0, 1)) +
        '</div><span class="nm">' + name + (code ? '<small class="user-code"> #' + code + '</small>' : '') +
        '</span><span class="cn">' + fmt(x.coins) + '<i class="coin"></i></span></div>';
    }).join('') : '<p class="empty">لا يوجد فائزون منذ الساعة 12:00 صباحاً</p>';
  });

  window.addEventListener('resize', size); size(); skin('idle'); place(0, true); ui(); Net.connect();
})();
