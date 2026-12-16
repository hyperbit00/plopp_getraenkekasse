'use strict';
/* Getränkekasse – Plopp beim Anstreichen: spielt assets/plopp.mp3 (Web Audio, geringe Verzögerung).
   Ist die Datei nicht ladbar, wird ersatzweise ein Kronkorken-Plopp synthetisch erzeugt. */
let _ac = null, _buf = null, _loading = false;
const soundOn = () => !!(S.settings.sound_enabled && S.me && S.me.sound_on);
// Muss direkt beim Tippen aufgerufen werden (iPhone/Android erlauben Ton erst nach einer Nutzeraktion)
function unlockAudio() {
  try {
    if (!_ac) { const C = window.AudioContext || window.webkitAudioContext; if (!C) return; _ac = new C(); }
    if (_ac.state === 'suspended') _ac.resume();
    loadPlopp();
  } catch (e) { }
}
// Datei laden und dekodieren (einmal); so startet der Ton beim Tippen ohne Verzögerung
function loadPlopp() {
  if (_buf || _loading || !_ac) return; _loading = true;
  // Eigener Ton (assets/plopp-eigen.mp3, nicht im Git) hat Vorrang vor dem mitgelieferten Platzhalter assets/plopp.mp3
  fetch('assets/plopp-eigen.mp3').then(r => r.ok ? r : fetch('assets/plopp.mp3')).catch(() => fetch('assets/plopp.mp3'))
    .then(r => { if (!r.ok) throw new Error('plopp.mp3'); return r.arrayBuffer(); })
    .then(a => new Promise((ok, no) => _ac.decodeAudioData(a, ok, no)))
    .then(b => { _buf = b; }).catch(() => { }).finally(() => { _loading = false; });
}
// Beim App-Start vorbereiten (Kontext bleibt bis zum ersten Tippen stumm/gesperrt)
function preloadSound() {
  try { if (!soundOn()) return; if (!_ac) { const C = window.AudioContext || window.webkitAudioContext; if (!C) return; _ac = new C(); } loadPlopp(); } catch (e) { }
}
function playPop() {
  if (!soundOn() || !_ac) return;
  try {
    if (_buf) { const src = _ac.createBufferSource(); src.buffer = _buf; src.connect(_ac.destination); src.start(); return; }
    // Ersatz: synthetisch
    const t = _ac.currentTime, out = _ac.createGain(); out.gain.value = 0.9; out.connect(_ac.destination);
    // 1) kurzes metallisches "Tsch" des Kronkorkens: Rauschen + zwei helle Klingtöne
    const len = Math.floor(_ac.sampleRate * 0.06), buf = _ac.createBuffer(1, len, _ac.sampleRate), d = buf.getChannelData(0);
    for (let i = 0; i < len; i++) d[i] = (Math.random() * 2 - 1) * Math.pow(1 - i / len, 2);
    const noise = _ac.createBufferSource(); noise.buffer = buf;
    const hp = _ac.createBiquadFilter(); hp.type = 'highpass'; hp.frequency.value = 2500;
    const ng = _ac.createGain(); ng.gain.setValueAtTime(0.5, t); ng.gain.exponentialRampToValueAtTime(0.001, t + 0.07);
    noise.connect(hp); hp.connect(ng); ng.connect(out); noise.start(t);
    [4300, 5700].forEach((f, i) => {
      const o = _ac.createOscillator(), g = _ac.createGain(); o.type = 'sine'; o.frequency.value = f;
      g.gain.setValueAtTime(0.06, t); g.gain.exponentialRampToValueAtTime(0.0005, t + 0.14 + i * 0.03); o.connect(g); g.connect(out); o.start(t); o.stop(t + 0.25);
    });
    // 2) das "Plopp": Ton fällt schnell ab
    const p = _ac.createOscillator(), pg = _ac.createGain(); p.type = 'sine';
    p.frequency.setValueAtTime(620, t + 0.03); p.frequency.exponentialRampToValueAtTime(120, t + 0.17);
    pg.gain.setValueAtTime(0.0001, t + 0.03); pg.gain.exponentialRampToValueAtTime(0.9, t + 0.045); pg.gain.exponentialRampToValueAtTime(0.001, t + 0.22);
    p.connect(pg); pg.connect(out); p.start(t + 0.03); p.stop(t + 0.3);
  } catch (e) { }
}
async function toggleSound() {
  const on = S.me.sound_on ? 0 : 1;
  await api('set_sound', { on }); S.me.sound_on = on;
  if (on) { unlockAudio(); setTimeout(playPop, 250); }
  toast(on ? '🔊 Ton an' : '🔇 Ton aus'); route();
}
