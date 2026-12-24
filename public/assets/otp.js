// Ecrãs de entrada por número de telefone e código de 6 dígitos
const cells = [...document.querySelectorAll('.cell')];
for (const c of COUNTRIES) $('cc').append(Object.assign(document.createElement('option'), { value: c.dial, textContent: `${flag(c.iso)}  ${c.name} (${c.dial})` }));
let phoneE164 = '', left = 0, wait = 0, tick = null, listener = null, verifying = false;
const pad = n => String(n).padStart(2, '0');
const stage = name => { for (const id of ['auth', 'otp', 'legacy']) $(id).hidden = id !== name; };
const readCode = () => cells.map(c => c.value).join('');
function validNational(dial, n) { return dial === '+258' ? /^8[2-7]\d{7}$/.test(n) : n.length >= 6 && dial.length - 1 + n.length <= 15; }
function paint() {
  $('timer').textContent = left > 0 ? `Expira em ${pad(Math.floor(left / 60))}:${pad(left % 60)}` : 'Código expirado. Pede um novo.';
  $('again').disabled = wait > 0; $('again').textContent = wait > 0 ? `Reenviar código (${wait}s)` : 'Reenviar código';
}
function clock() { clearInterval(tick); tick = setInterval(() => { if (left > 0) left--; if (wait > 0) wait--; paint(); }, 1000); paint(); }
function fill(text) {
  const m = String(text).match(/(?<!\d)\d{6}(?!\d)/), digits = (m ? m[0] : String(text).replace(/\D/g, '')).slice(0, 6);
  cells.forEach((c, i) => { c.value = digits[i] || ''; });
  cells[Math.min(digits.length, 5)].focus();
  if (digits.length === 6) verifyOtp();
}
async function verifyOtp() {
  if (verifying || readCode().length < 6) return;
  verifying = true; $('otperr').textContent = '';
  try {
    await api('otp.verify', { phone: phoneE164, code: readCode(), device: navigator.userAgent.slice(0, 60), web: true });
    token = '1'; sessionStorage.setItem('mz', '1'); listener?.abort(); clearInterval(tick); await start();
  } catch (e) { $('otperr').textContent = e.message; cells.forEach(c => { c.value = ''; }); cells[0].focus(); }
  finally { verifying = false; }
}
// Preenchimento automático no Chrome para Android (só funciona se o SMS terminar com "@domínio #código")
function listen() {
  if (!('OTPCredential' in window)) return;
  listener?.abort(); listener = new AbortController();
  navigator.credentials.get({ otp: { transport: ['sms'] }, signal: listener.signal }).then(o => o && fill(o.code)).catch(() => {});
}
async function requestOtp() {
  const out = await api('otp.request', { phone: phoneE164, client: 'web' });
  left = out.expires_in; wait = out.resend_in; $('otpPhone').textContent = out.phone; clock(); listen();
}
cells.forEach((c, i) => {
  c.addEventListener('input', () => {
    const v = c.value.replace(/\D/g, ''); if (v.length > 1) return fill(v);
    c.value = v; if (v && i < 5) cells[i + 1].focus(); if (readCode().length === 6) verifyOtp();
  });
  c.addEventListener('keydown', e => { if (e.key === 'Backspace' && !c.value && i > 0) cells[i - 1].focus(); });
  c.addEventListener('paste', e => { e.preventDefault(); fill(e.clipboardData.getData('text')); });
});
$('next').onclick = async () => {
  $('autherr').textContent = '';
  const national = $('tel').value.replace(/\D/g, '').replace(/^0+/, ''), dial = $('cc').value;
  if (!validNational(dial, national)) { $('autherr').textContent = dial === '+258' ? 'Número inválido. Em Moçambique tem 9 dígitos e começa por 82 a 87.' : 'Número de telefone inválido.'; return; }
  phoneE164 = dial + national; $('next').disabled = true;
  try { await requestOtp(); cells.forEach(c => { c.value = ''; }); stage('otp'); cells[0].focus(); }
  catch (e) { $('autherr').textContent = e.message; } finally { $('next').disabled = false; }
};
$('tel').onkeydown = e => { if (e.key === 'Enter') $('next').click(); };
$('again').onclick = async () => { try { $('otperr').textContent = ''; cells.forEach(c => { c.value = ''; }); await requestOtp(); cells[0].focus(); } catch (e) { $('otperr').textContent = e.message; } };
$('wrong').onclick = () => { clearInterval(tick); listener?.abort(); stage('auth'); };
$('toLegacy').onclick = () => stage('legacy');
$('toPhone').onclick = () => stage('auth');
