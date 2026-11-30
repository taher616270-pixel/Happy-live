// WebAudio manager: 18 sounds from config.sounds, Sound ON/OFF + Music ON/OFF (remembered in localStorage).
export class AudioManager {
  constructor(CFG) {
    this.CFG = CFG; this.ctx = null; this.buf = {}; this.music = null; this.musicName = null;
    const get = (k, d) => { try { const v = localStorage.getItem(k); return v === null ? d : v === '1'; } catch (e) { return d; } };
    this.soundOn = get('pnc_sound', true); this.musicOn = get('pnc_music', true);
  }
  async load(onStep) {
    const AC = window.AudioContext || window.webkitAudioContext;
    const names = Object.keys(this.CFG.sounds);
    if (AC) {
      this.ctx = new AC();
      this.sfxGain = this.ctx.createGain(); this.sfxGain.connect(this.ctx.destination);
      this.musicGain = this.ctx.createGain(); this.musicGain.connect(this.ctx.destination);
      this._applyGain();
    }
    const v = this.CFG.assetVersion ? '?v=' + this.CFG.assetVersion : '';
    await Promise.all(names.map(async (n) => {
      try {
        if (!this.ctx) throw new Error('no WebAudio');
        const res = await fetch(this.CFG.sounds[n] + v); const ab = await res.arrayBuffer();
        this.buf[n] = await new Promise((ok, no) => this.ctx.decodeAudioData(ab, ok, no));   // callback form = works on old Safari too
      } catch (e) { console.warn('[PNC] sound failed:', n, e.message); }
      onStep && onStep();
    }));
  }
  _applyGain() {
    if (!this.ctx) return;
    this.sfxGain.gain.value = this.soundOn ? this.CFG.volume.sfx : 0;
    this.musicGain.gain.value = this.musicOn ? this.CFG.volume.music : 0;
  }
  unlock() { if (this.ctx && this.ctx.state === 'suspended') this.ctx.resume(); }
  play(name, opt = {}) {
    const b = this.buf[name]; if (!b || !this.ctx || !this.soundOn) return null;
    const s = this.ctx.createBufferSource(); s.buffer = b; s.playbackRate.value = opt.rate || 1;
    const g = this.ctx.createGain(); g.gain.value = opt.vol == null ? 1 : opt.vol;
    s.connect(g); g.connect(this.sfxGain); s.start(); return s;
  }
  playMusic(name) {
    this.musicName = name; this._stopMusicNode();
    const b = this.buf[name]; if (!b || !this.ctx) return;
    const s = this.ctx.createBufferSource(); s.buffer = b; s.loop = true;
    const g = this.ctx.createGain(); g.gain.value = 0; s.connect(g); g.connect(this.musicGain); s.start();
    g.gain.linearRampToValueAtTime(1, this.ctx.currentTime + 0.6);
    this.music = { s, g };
  }
  _stopMusicNode() {
    if (!this.music) return; const { s, g } = this.music, t = this.ctx.currentTime;
    try { g.gain.cancelScheduledValues(t); g.gain.setValueAtTime(g.gain.value, t); g.gain.linearRampToValueAtTime(0, t + 0.3); s.stop(t + 0.35); } catch (e) {}
    this.music = null;
  }
  setSound(on) { this.soundOn = on; try { localStorage.setItem('pnc_sound', on ? '1' : '0'); } catch (e) {} this._applyGain(); }
  setMusic(on) { this.musicOn = on; try { localStorage.setItem('pnc_music', on ? '1' : '0'); } catch (e) {} this._applyGain(); }
}
