// Cifra de ponta a ponta (conversas privadas). Só usa a Web Crypto do navegador:
// ECDH P-256 -> HKDF-SHA-256 -> AES-256-GCM, com a conversa como dados autenticados.
const TE = new TextEncoder(), TD = new TextDecoder();
const toB64 = u => btoa(String.fromCharCode(...new Uint8Array(u)));
const fromB64 = s => Uint8Array.from(atob(s), c => c.charCodeAt(0));
const keyDb = new Promise((ok, no) => { const r = indexedDB.open('mozchat-keys', 1); r.onupgradeneeded = () => r.result.createObjectStore('k'); r.onsuccess = () => ok(r.result); r.onerror = () => no(r.error); });
const kv = async (mode, fn) => { const r = fn((await keyDb).transaction('k', mode).objectStore('k')); return new Promise((ok, no) => { r.onsuccess = () => ok(r.result); r.onerror = () => no(r.error); }); };
const CURVE = { name: 'ECDH', namedCurve: 'P-256' };
const peerOfConv = new Map(), peerKeys = new Map(), sharedKeys = new Map();
let mine = null;

async function pbkdf(pass, salt) {
  const base = await crypto.subtle.importKey('raw', TE.encode(pass), 'PBKDF2', false, ['deriveKey']);
  return crypto.subtle.deriveKey({ name: 'PBKDF2', hash: 'SHA-256', salt, iterations: 600000 }, base, { name: 'AES-GCM', length: 256 }, false, ['encrypt', 'decrypt']);
}
async function saveBackup(pass) {
  const salt = crypto.getRandomValues(new Uint8Array(16)), iv = crypto.getRandomValues(new Uint8Array(12));
  const pkcs8 = await crypto.subtle.exportKey('pkcs8', mine.privateKey);
  const data = await crypto.subtle.encrypt({ name: 'AES-GCM', iv }, await pbkdf(pass, salt), pkcs8);
  await api('keys.backup.put', { blob: JSON.stringify({ v: 1, salt: toB64(salt), iv: toB64(iv), data: toB64(data), pub: mine.raw }) });
}
async function restoreBackup(pass) {
  const { blob } = await api('keys.backup.get'); if (!blob) throw new Error('Não existe cópia das chaves');
  const b = JSON.parse(blob);
  let pkcs8; try { pkcs8 = await crypto.subtle.decrypt({ name: 'AES-GCM', iv: fromB64(b.iv) }, await pbkdf(pass, fromB64(b.salt)), fromB64(b.data)); } catch { throw new Error('Palavra-passe das chaves incorrecta'); }
  mine = { privateKey: await crypto.subtle.importKey('pkcs8', pkcs8, CURVE, true, ['deriveBits']), raw: b.pub };
  await kv('readwrite', s => s.put(mine, 'me-' + me));
}
async function ensureKeys() {
  mine = await kv('readonly', s => s.get('me-' + me)) || null; if (mine) return true;
  const remote = await api('keys.get&user_id=' + me);
  if (remote.public_key) {
    const pass = prompt('Para ler as conversas antigas neste aparelho, escreva a palavra-passe da cópia das chaves.\\nCancelar = começar de novo (as mensagens cifradas antigas ficarão ilegíveis).');
    if (pass) { await restoreBackup(pass); return true; }
    const pw = confirm('Criar chaves novas?') && prompt('Palavra-passe da conta (fica visível)'); if (!pw) return false;
    await api('keys.reset', { password: pw });
  }
  const pair = await crypto.subtle.generateKey(CURVE, true, ['deriveBits']);
  mine = { privateKey: pair.privateKey, raw: toB64(await crypto.subtle.exportKey('raw', pair.publicKey)) };
  await api('keys.publish', { public_key: mine.raw }); await kv('readwrite', s => s.put(mine, 'me-' + me));
  const pass = prompt('Crie uma palavra-passe para a CÓPIA DAS CHAVES (diferente da da conta). Sem ela, não poderá ler as conversas antigas noutro aparelho.');
  if (pass) await saveBackup(pass).catch(e => alert(e.message));
  return true;
}
async function sharedKey(peer) {
  if (sharedKeys.has(peer)) return sharedKeys.get(peer);
  if (!peerKeys.has(peer)) { const r = await api('keys.get&user_id=' + peer); if (!r.public_key) throw new Error('O destinatário ainda não activou a cifra'); peerKeys.set(peer, r.public_key); }
  const pub = await crypto.subtle.importKey('raw', fromB64(peerKeys.get(peer)), CURVE, false, []);
  const bits = await crypto.subtle.deriveBits({ name: 'ECDH', public: pub }, mine.privateKey, 256);
  const hk = await crypto.subtle.importKey('raw', bits, 'HKDF', false, ['deriveKey']);
  const key = await crypto.subtle.deriveKey({ name: 'HKDF', hash: 'SHA-256', salt: TE.encode('mozchat-v1'), info: TE.encode('dm') }, hk, { name: 'AES-GCM', length: 256 }, false, ['encrypt', 'decrypt']);
  sharedKeys.set(peer, key); return key;
}
async function encryptFor(convId, text) {
  if (!mine) throw new Error('A cifra não está configurada neste aparelho');
  const key = await sharedKey(peerOfConv.get(convId)), iv = crypto.getRandomValues(new Uint8Array(12));
  const ct = new Uint8Array(await crypto.subtle.encrypt({ name: 'AES-GCM', iv, additionalData: TE.encode('mozchat-conv-' + convId) }, key, TE.encode(text)));
  const out = new Uint8Array(12 + ct.length); out.set(iv); out.set(ct, 12); return toB64(out);
}
async function decryptText(content, convId) {
  try {
    const raw = fromB64(content), key = await sharedKey(peerOfConv.get(convId));
    return TD.decode(await crypto.subtle.decrypt({ name: 'AES-GCM', iv: raw.slice(0, 12), additionalData: TE.encode('mozchat-conv-' + convId) }, key, raw.slice(12)));
  } catch { return '🔒 Mensagem cifrada que não foi possível abrir neste aparelho'; }
}
const decryptMsg = m => decryptText(m.content, Number(m.conversation_id || conv));
async function sendText(convId, text, extra = {}) {
  let content = text, enc = 0;
  if (peerOfConv.has(convId)) {
    try { content = await encryptFor(convId, text); enc = 1; }
    catch (e) { if (!confirm(e.message + '.\\nEnviar SEM cifra?')) throw new Error('Envio cancelado'); }
  }
  return api('messages.send', { conversation_id: convId, client_uuid: uuid(), content, enc, ...extra });
}
async function safetyNumber(convId) {
  const peer = peerOfConv.get(convId); await sharedKey(peer);
  const a = fromB64(mine.raw), b = fromB64(peerKeys.get(peer)), first = toB64(a) < toB64(b) ? [a, b] : [b, a];
  const all = new Uint8Array(130); all.set(first[0]); all.set(first[1], 65);
  const hex = [...new Uint8Array(await crypto.subtle.digest('SHA-256', all))].map(x => x.toString(16).padStart(2, '0')).join('');
  return hex.slice(0, 40).match(/.{5}/g).join(' ') + '\\n\\nCompare este código com o da outra pessoa (pessoalmente ou por chamada). Se for igual, ninguém está a interceptar.';
}
views['Segurança'] = async () => {
  show('Segurança e cifra', [
    ['Criar / actualizar cópia das chaves', async () => { if (!mine) throw new Error('Sem chaves neste aparelho'); const p = ask('Palavra-passe da cópia (fica visível)'); if (p) { await saveBackup(p); alert('Cópia guardada'); } }]
  ], [row('As conversas privadas são cifradas de ponta a ponta. Os grupos, os ficheiros e os estados ainda não são cifrados.')]);
};
{ const b = el('button', 'Segurança'); b.onclick = run(views['Segurança']); $('nav').append(b); }
