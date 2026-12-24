const $ = id => document.getElementById(id);
const csrf = () => (document.cookie.split('; ').find(c => c.startsWith('mz_csrf=')) || '').slice(8);
let token = sessionStorage.getItem('mz'), me = 0, conv = 0, last = 0, busy = false, started = false, gen = 0, replyTo = 0;

async function api(route, data) {
  const form = data instanceof FormData;
  const res = await fetch('api.php?r=' + route, {
    method: data ? 'POST' : 'GET',
    headers: { 'X-CSRF-Token': csrf(), ...(data && !form ? { 'Content-Type': 'application/json' } : {}) },
    body: data ? (form ? data : JSON.stringify(data)) : undefined
  });
  let out; const text = await res.text();
  try { out = JSON.parse(text); } catch { console.error('Resposta inválida do servidor', res.status, text.slice(0, 300)); throw new Error(`O servidor não respondeu como esperado (código ${res.status}). Tente novamente.`); }
  if (res.status === 401 && token && route !== 'login' && !route.startsWith('otp.')) { sessionStorage.clear(); location.reload(); }
  if (!res.ok) throw new Error(out.error);
  return out;
}
const run = fn => async () => { try { await fn(); } catch (e) { alert(e.message); } };
const uuid = () => [...crypto.getRandomValues(new Uint8Array(16))].map(b => b.toString(16).padStart(2, '0')).join('');
function el(tag, text) { const n = document.createElement(tag); n.textContent = text; return n; }

async function loadList() {
  const [people, groups] = await Promise.all([api('conversations'), api('groups')]);
  people.forEach(p => peerOfConv.set(Number(p.conversation_id), Number(p.user_id)));
  const items = [...people.filter(p => !Number(p.archived)).map(p => [p.conversation_id, (Number(p.favorite) ? '★ ' : '') + p.name, p.last_text, p.user_id]), ...groups.map(g => [g.conversation_id, '👥 ' + g.name, g.last_text])];
  $('list').replaceChildren(...items.map(([id, name, last, uid]) => {
    const li = el('li', ''), b = el('button', ''), av = el('span', name.replace(/^[^\p{L}\p{N}]+/u, '').charAt(0).toUpperCase()), box = el('span', '');
    av.className = 'av'; box.className = 'txt'; box.append(el('b', name), el('small', (last || '').slice(0, 50)));
    if (uid) face(uid, av); b.append(av, box); b.onclick = () => open(id, name); li.append(b); return li;
  }));
  filterList();
}
const filterList = () => { const q = $('find').value.trim().toLowerCase(); for (const li of $('list').children) li.hidden = !!q && !li.textContent.toLowerCase().includes(q); };
$('find').addEventListener('input', filterList);
$('file').addEventListener('change', () => { const f = $('file').files[0]; $('file').parentElement.classList.toggle('hasfile', !!f); $('text').placeholder = f ? f.name : 'Mensagem'; });
function open(id, name) {
  conv = Number(id); last = 0; gen++; replyTo = 0; $('text').placeholder = 'Mensagem'; $('chat').classList.remove('view'); $('title').textContent = name; $('msgs').replaceChildren(); $('app').classList.add('open'); poll();
}
async function download(id) {
  const res = await fetch('api.php?r=files.get&id=' + id);
  if (!res.ok) throw new Error('Ficheiro indisponível');
  const a = el('a', ''); a.href = URL.createObjectURL(await res.blob()); a.download = 'mozchat-' + id; a.click();
  URL.revokeObjectURL(a.href);
}
async function poll() {
  if (!conv || busy) return;
  busy = true; const current = conv, g = gen;
  try {
    const rows = await api(`messages&conversation_id=${current}&after=${last}`);
    if (current !== conv || g !== gen) return;
    for (const m of rows) {
      const content = m.type === 'e2e' && !Number(m.view_once) ? await decryptText(m.content, current) : m.content;
      const mine = Number(m.sender_id) === me, li = el('li', Number(m.view_once) ? 'Mensagem de visualização única' : content || '');
      if (Number(m.view_once) && !mine) { const v = el('button', 'Ver uma vez'); v.onclick = run(async () => { const o = await api('messages.open', { id: m.id }); alert(o.type === 'e2e' ? await decryptText(o.content, current) : o.content); }); li.append(v); }
      const day = String(m.created_at).slice(0, 10);
      if ([...$('msgs').querySelectorAll('li[data-day]')].pop()?.dataset.day !== day) { const d = el('li', day.split('-').reverse().join('/')); d.className = 'day'; $('msgs').append(d); }
      li.dataset.day = day; li.dataset.id = m.id; if (m.type === 'e2e') li.dataset.enc = 1; li.dataset.mine = mine ? 1 : 0; li.dataset.text = content || '';
      if (m.reply_to) li.prepend(el('small', '↪ ' + ($('msgs').querySelector(`li[data-id="${m.reply_to}"]`)?.dataset.text.slice(0, 60) || 'mensagem anterior')));
      if (m.reactions) li.append(el('small', m.reactions));
      if (mine) li.className = 'me'; else li.prepend(el('small', m.sender_name));
      if (m.attachment_id) attach(li, m);
      li.append(el('small', String(m.created_at).slice(11, 16) + (mine ? (Number(m.read_count) ? ' ✓✓' : Number(m.delivered_count) ? ' ✓✓' : ' ✓') : '')));
      li.lastChild.className = 'meta';
      if (mine && Number(m.read_count)) li.lastChild.className = 'meta read';
      $('msgs').append(li); last = Number(m.id);
    }
    if (rows.length) { $('msgs').scrollTop = $('msgs').scrollHeight; await api('messages.read', { conversation_id: current }); }
  } catch (e) { console.warn(e.message); } finally { busy = false; }
}
async function start() {
  const u = await api('me'); me = Number(u.id);
  const ok = Number(u.email_verified) || Number(u.phone_verified);
  for (const id of ['auth', 'otp', 'legacy']) $(id).hidden = true;
  $('verify').hidden = !!ok;
  $('setup').hidden = !ok || !!u.name;
  if (!ok || !u.name) return;
  $('app').hidden = false; await ensureKeys().catch(e => alert(e.message)); await loadList();
  if (started) return; started = true;
  setInterval(poll, 3000);
  const ws = new WebSocket(location.protocol === 'https:' ? `wss://${location.host}/ws` : `ws://${location.hostname}:8090`);
  ws.onmessage = async () => {
    const changed = await api('sync&since=' + Math.floor(Date.now() / 1000 - 5)).catch(() => []);
    if (changed.some(m => Number(m.conversation_id) === conv)) reload(); else poll();
  }; setInterval(() => loadList().catch(() => {}), 10000);
}
async function enter(route) {
  await api(route, { login: $('email').value || $('phone').value, phone: $('phone').value, email: $('email').value, password: $('password').value, web: true });
  token = '1'; sessionStorage.setItem('mz', '1'); $('password').value = ''; await start();
}
async function find() {
  const [u] = await api('users.find&q=' + encodeURIComponent($('find').value.trim()));
  if (!u) throw new Error('Utilizador não encontrado');
  return u;
}
$('login').onclick = run(() => enter('login'));
$('register').onclick = run(() => enter('register'));
const signOut = run(async () => { await api('logout', {}); sessionStorage.clear(); location.reload(); });
$('logout').onclick = signOut; $('vout').onclick = signOut;
$('verifyBtn').onclick = run(async () => { await api('email.verify', { code: $('vcode').value.trim() }); await start(); });
$('resend').onclick = run(async () => { await api('email.resend', {}); alert('Código enviado'); });
$('setupBtn').onclick = run(async () => {
  const name = $('pname').value.trim(); if (!name) throw new Error('Escreva o seu nome');
  await api('profile.update', { name, about: '' });
  const file = $('pfile').files[0];
  if (file) { const f = new FormData(); f.append('file', file); await api('profile.photo', f); }
  await start();
});
const faces = new Map();
function face(uid, holder) {
  if (!faces.has(uid)) faces.set(uid, fetch('api.php?r=photo&user_id=' + uid).then(r => r.ok ? r.blob() : null).then(b => b && URL.createObjectURL(b)).catch(() => null));
  faces.get(uid).then(url => { if (url) { const img = document.createElement('img'); img.src = url; img.alt = ''; holder.replaceChildren(img); } });
}
$('back').onclick = () => $('app').classList.remove('open');
$('start').onclick = run(async () => {
  const u = await find(); await api('contacts.add', { user_id: u.id });
  const c = await api('conversations.open', { user_id: u.id }); await loadList(); open(c.conversation_id, u.name);
});
$('group').onclick = run(async () => {
  const u = await find(), name = prompt('Nome do grupo'); if (!name) return;
  const g = await api('groups.create', { name, members: [Number(u.id)] }); await loadList(); open(g.conversation_id, '👥 ' + name);
});
$('send').onclick = run(async () => {
  if (!conv) return;
  const text = $('text').value.trim(), file = $('file').files[0];
  if (file) {
    await sendAttachment(file); $('file').value = ''; $('file').parentElement.classList.remove('hasfile'); $('text').placeholder = 'Mensagem';
  }
  if (text) { await sendText(conv, text, { reply_to: replyTo, view_once: $('mode').value === 'once', ttl: Number($('mode').value) || 0 }); $('text').value = ''; replyTo = 0; $('text').placeholder = 'Mensagem'; }
  await poll();
});
$('text').onkeydown = e => { if (e.key === 'Enter') $('send').click(); };
addEventListener('DOMContentLoaded', () => { if (token) start().catch(() => {}); });
$('forgot').onclick = run(async () => {
  const email = prompt('E-mail verificado da conta'); if (!email) return;
  await api('recover.request', { email });
  const code = prompt('Se o e-mail existir, receberá um código. Escreva-o aqui'); if (!code) return;
  const password = prompt('Nova palavra-passe (mín. 8, fica visível)'); if (!password) return;
  await api('recover.reset', { email, code, password }); alert('Palavra-passe alterada. Já pode entrar.');
});
