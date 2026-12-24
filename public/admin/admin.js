const $ = id => document.getElementById(id);
const csrf = () => (document.cookie.split('; ').find(c => c.startsWith('mz_acsrf=')) || '').slice(9);
let refresh = null;
let token = sessionStorage.getItem('mza'), perms = [];
async function api(route, data) {
  const res = await fetch('../api.php?r=' + route, { method: data ? 'POST' : 'GET', headers: { 'X-CSRF-Token': csrf(), ...(data ? { 'Content-Type': 'application/json' } : {}) }, body: data ? JSON.stringify(data) : undefined });
  let out; const text = await res.text();
  try { out = JSON.parse(text); } catch { console.error('Resposta inválida do servidor', res.status, text.slice(0, 300)); throw new Error(`O servidor não respondeu como esperado (código ${res.status}). Tente novamente.`); }
  if (res.status === 401 && token && route !== 'admin.login') { sessionStorage.clear(); location.reload(); }
  if (!res.ok) throw new Error(out.error); return out;
}
const run = fn => async () => { try { await fn(); } catch (e) { alert(e.message); } };
function table(rows, actions = () => []) {
  const t = document.createElement('table');
  if (!rows.length) { t.textContent = 'Nada para mostrar.'; return t; }
  const head = t.insertRow(); for (const k of [...Object.keys(rows[0]), '']) head.append(Object.assign(document.createElement('th'), { textContent: k }));
  for (const r of rows) { const tr = t.insertRow(); for (const v of Object.values(r)) tr.insertCell().textContent = v ?? '';
    const c = tr.insertCell(); for (const [label, fn] of actions(r)) { const b = document.createElement('button'); b.textContent = label; b.onclick = run(fn); c.append(b, ' '); } }
  return t;
}
const tabs = {
  'Dashboard': async () => table(Object.entries(await api('admin.stats')).map(([Indicador, Valor]) => ({ Indicador, Valor }))),
  'Verificação de contas': async () => {
    const box = document.createElement('div'), holder = document.createElement('div'), mk = (tag, text) => Object.assign(document.createElement(tag), { textContent: text });
    const reveal = async (route, id) => {
      const c = await api(route, { id }), rid = c.id ?? id, panel = mk('div', ''), btn = (label, fn) => Object.assign(mk('button', label), { onclick: run(fn) });
      panel.className = 'otp'; const big = mk('div', c.code); big.className = 'bigcode';
      const logged = channel => api('admin.otp.shared', { id: rid, channel });
      panel.append(mk('h3', 'Código de verificação'), big, mk('p', `Número: ${c.phone}. Válido por 10 minutos. Partilhe-o apenas com o dono do número.`),
        btn('Partilhar código', async () => { if (!navigator.share) throw new Error('Este navegador não tem menu de partilha. Use Copiar.'); try { await navigator.share({ title: 'MozChat', text: c.message }); await logged('share'); } catch (e) { if (e.name !== 'AbortError') throw e; } }),
        btn('Copiar código', async () => { await navigator.clipboard.writeText(c.code); await logged('copy'); alert('Código copiado'); }),
        btn('Copiar mensagem', async () => { await navigator.clipboard.writeText(c.message); await logged('copymsg'); alert('Mensagem copiada'); }),
        btn('Abrir SMS', async () => { await logged('sms'); location.href = `sms:${c.phone}?body=${encodeURIComponent(c.message)}`; }),
        btn('Abrir WhatsApp', async () => { await logged('whatsapp'); window.open(`https://wa.me/${c.phone.replace(/\D/g, '')}?text=${encodeURIComponent(c.message)}`, '_blank', 'noopener'); }),
        btn('Fechar', async () => show('Verificação de contas')));
      holder.replaceChildren(panel);
    };
    const rows = await api('admin.otp');
    const list = table(rows.map(r => ({ ID: r.id, Número: r.phone, Data: r.created_at, Estado: r.estado, Conta: r.conta, 'Válido até': r.expires_at,
      Restante: ['pendente', 'aprovado'].includes(r.estado) ? `${Math.floor(r.segundos_restantes / 60)}:${String(r.segundos_restantes % 60).padStart(2, '0')}` : '', Tentativas: r.attempts })), r => {
      const reject = ['Rejeitar', async () => { if (confirm('Rejeitar o pedido de ' + r.Número + '?')) { await api('admin.otp.reject', { id: r.ID }); show('Verificação de contas'); } }];
      if (r.Estado === 'pendente') return [['Aprovar', () => reveal('admin.otp.approve', r.ID)], reject];
      if (r.Estado === 'aprovado') return [['Ver código', () => reveal('admin.otp.code', r.ID)], ['Novo código', () => reveal('admin.otp.regenerate', r.ID)], reject];
      if (['expirado', 'bloqueado'].includes(r.Estado)) return [['Novo código', () => reveal('admin.otp.regenerate', r.ID)]];
      return [];
    });
    box.append(mk('h2', 'VERIFICAÇÃO DE CONTAS'), mk('p', 'O MozChat não envia SMS. Aprove o pedido, consulte o código e partilhe-o manualmente com o dono do número.'), holder, list, mk('h3', 'Histórico de verificações'), table(await api('admin.otp.history')));
    refresh = setInterval(() => { if (!document.querySelector('.otp')) show('Verificação de contas'); }, 10000);
    return box;
  },
  'Utilizadores': async () => {
    const q = prompt('Pesquisar (vazio = todos)') ?? '';
    return table(await api('admin.users&q=' + encodeURIComponent(q)), u => u.status === 'deleted' ? [] : [[u.status === 'active' ? 'Suspender' : 'Reactivar', async () => { await api('admin.user.status', { id: u.id, status: u.status === 'active' ? 'suspended' : 'active' }); show('Utilizadores'); }]]);
  },
  'Denúncias': async () => { const r = await api('admin.reports'), box = document.createElement('div');
    box.append(Object.assign(document.createElement('h3'), { textContent: 'Utilizadores' }), table(r.utilizadores, x => [['Resolvida', async () => { await api('admin.report.resolve', { id: x.id, kind: 'utilizador' }); show('Denúncias'); }]]),
      Object.assign(document.createElement('h3'), { textContent: 'Canais' }), table(r.canais, x => [['Resolvida', async () => { await api('admin.report.resolve', { id: x.id, kind: 'canal' }); show('Denúncias'); }]])); return box; },
  'Administradores': async () => { const box = document.createElement('div'), b = document.createElement('button'); b.textContent = 'Criar administrador';
    b.onclick = run(async () => { const email = prompt('E-mail'), password = email && prompt('Palavra-passe (mín. 12, fica visível)'), role = password && prompt('Função: superadmin, moderator ou verifier (só verificação de contas)', 'verifier');
      if (role) { await api('admin.admin.create', { email, password, role }); show('Administradores'); } });
    box.append(b, table(await api('admin.admins'), a => [['Apagar', async () => { if (confirm('Apagar?')) { await api('admin.admin.delete', { id: a.id }); show('Administradores'); } }]])); return box; },
  'Auditoria': async () => table(await api('admin.audit')),
  'Configurações': async () => { const s = await api('admin.settings'), b = document.createElement('button'), open = s.registrations_open !== '0';
    b.textContent = open ? 'Fechar novos registos' : 'Abrir novos registos'; b.onclick = run(async () => { await api('admin.settings.set', { k: 'registrations_open', v: open ? '0' : '1' }); show('Configurações'); });
    const d = document.createElement('div'); d.append(`Novos registos: ${open ? 'abertos' : 'fechados'} `, b); return d; },
  'Monitorização': async () => table(Object.entries(await api('admin.monitor')).map(([Item, Valor]) => ({ Item, Valor })))
};
async function show(name) {
  clearInterval(refresh); $('box').replaceChildren(await tabs[name]().catch(e => Object.assign(document.createElement('p'), { textContent: e.message }))); }
async function start() {
  const me = await api('admin.me'); perms = me.permissions; $('login').hidden = true; $('panel').hidden = false;
  const need = { 'Dashboard': 'stats.view', 'Utilizadores': 'users.view', 'Denúncias': 'reports.view', 'Administradores': 'admins.manage', 'Auditoria': 'audit.view', 'Configurações': 'settings.manage', 'Monitorização': 'monitor.view', 'Verificação de contas': 'otp.view' };
  for (const name of Object.keys(tabs)) if (perms.includes(need[name])) { const b = document.createElement('button'); b.textContent = name; b.onclick = () => show(name); $('tabs').append(b); }
  const out = document.createElement('button'); out.textContent = 'Sair'; out.onclick = run(async () => { await api('admin.logout', {}); sessionStorage.clear(); location.reload(); }); $('tabs').append(out);
  if (perms.includes('stats.view')) show('Dashboard');
}
$('go').onclick = run(async () => { await api('admin.login', { email: $('em').value, password: $('pw').value, web: true }); token = '1'; sessionStorage.setItem('mza', '1'); await start(); });
if (token) start().catch(() => {});
