// Testes da cifra Web: executa o próprio public/assets/e2e.js com a Web Crypto do Node
import { readFileSync } from 'node:fs'; import vm from 'node:vm'; import { webcrypto } from 'node:crypto';
let ok = 0, bad = 0; const t = async (n, f) => { try { await f(); console.log('OK    ' + n); ok++; } catch (e) { console.log('FALHA ' + n + ' (' + e.message + ')'); bad++; } };
const assert = (c, m = 'falhou') => { if (!c) throw new Error(m); };
const nodeEl = () => ({ append() {}, set onclick(v) {} });
const keys = new Map();
const ctx = vm.createContext({ crypto: webcrypto, TextEncoder, TextDecoder, btoa, atob, Uint8Array, indexedDB: { open: () => ({}) }, console, prompt: () => null, confirm: () => false, alert() {},
  me: 1, conv: 0, uuid: () => 'u', views: {}, show() {}, row() {}, ask() {}, el: nodeEl, run: f => f, $: nodeEl, api: async r => ({ public_key: keys.get(Number(r.split('=').pop())) }) });
vm.runInContext(readFileSync(new URL('../public/assets/e2e.js', import.meta.url), 'utf8'), ctx);
const run = code => vm.runInContext(code, ctx);
const pair = async () => { const p = await webcrypto.subtle.generateKey({ name: 'ECDH', namedCurve: 'P-256' }, true, ['deriveBits']); return { privateKey: p.privateKey, raw: Buffer.from(await webcrypto.subtle.exportKey('raw', p.publicKey)).toString('base64') }; };
const A = await pair(), B = await pair(); keys.set(1, A.raw); keys.set(2, B.raw); ctx.A = A; ctx.B = B;
const asUser = (who, peer) => run(`mine = ${who}; peerKeys.clear(); sharedKeys.clear(); peerOfConv.set(7, ${peer});`);
await t('A cifra e B decifra', async () => { asUser('A', 2); ctx.msg = await run('encryptFor(7, "Olá, Moçambique ✓")'); asUser('B', 1); assert(await run('decryptText(msg, 7)') === 'Olá, Moçambique ✓'); });
await t('o texto cifrado não contém o original', () => assert(!Buffer.from(ctx.msg, 'base64').toString('latin1').includes('Moçambique')));
await t('duas cifras da mesma mensagem diferem (IV aleatório)', async () => { asUser('A', 2); assert(await run('encryptFor(7, "x")') !== await run('encryptFor(7, "x")')); });
await t('conversa diferente não decifra (dados autenticados)', async () => { asUser('B', 1); assert((await run('decryptText(msg, 8)')).startsWith('🔒')); });
await t('mensagem adulterada é recusada', async () => { const raw = Buffer.from(ctx.msg, 'base64'); raw[raw.length - 1] ^= 1; ctx.bad = raw.toString('base64'); asUser('B', 1); assert((await run('decryptText(bad, 7)')).startsWith('🔒')); });
await t('terceiro não decifra', async () => { const C = await pair(); ctx.C = C; asUser('C', 1); assert((await run('decryptText(msg, 7)')).startsWith('🔒')); });
await t('código de segurança igual nos dois lados', async () => { ctx.convPeers = 0; asUser('A', 2); const a = await run('safetyNumber(7)'); asUser('B', 1); const b = await run('safetyNumber(7)'); assert(a === b && a.length > 40); });
await t('cópia das chaves: cifra e decifra com palavra-passe', async () => {
  const pkcs8 = await webcrypto.subtle.exportKey('pkcs8', A.privateKey); ctx.pk = new Uint8Array(pkcs8); const salt = webcrypto.getRandomValues(new Uint8Array(16));
  ctx.salt = salt; const out = await run('(async () => { const k = await pbkdf("segredo", salt); const iv = new Uint8Array(12); const d = await crypto.subtle.encrypt({ name: "AES-GCM", iv }, k, pk); return new Uint8Array(await crypto.subtle.decrypt({ name: "AES-GCM", iv }, await pbkdf("segredo", salt), d)); })()');
  assert(Buffer.from(out).equals(Buffer.from(ctx.pk)));
});
console.log(`\nTotal: ${ok} OK, ${bad} falhas`); process.exit(bad ? 1 : 0);
