const row = (text, actions = []) => {
  const li = el('li', text);
  for (const [label, fn] of actions) { const b = el('button', label); b.onclick = run(fn); li.append(' ', b); }
  return li;
};
const sendFile = (route, fields, done) => () => {
  const input = document.createElement('input'); input.type = 'file';
  input.onchange = run(async () => { const f = new FormData(); for (const [k, v] of Object.entries(fields)) f.append(k, v); f.append('file', input.files[0]); await api(route, f); await done(); });
  input.click();
};
const media = (kind, id) => async () => {
  const res = await fetch(`api.php?r=media&kind=${kind}&id=${id}`);
  if (!res.ok) throw new Error('Ficheiro indisponível');
  const a = el('a', ''); a.href = URL.createObjectURL(await res.blob()); a.download = `${kind}-${id}`; a.click(); URL.revokeObjectURL(a.href);
};
const ask = (label, value = '') => prompt(label, value)?.trim();
function show(title, actions, rows) {
  conv = 0; $('title').textContent = title; $('app').classList.add('open'); $('chat').classList.add('view');
  $('msgs').replaceChildren(row('', actions), ...(rows.length ? rows : [row('Nada para mostrar.')]));
}
const views = {
  async Estados() {
    const s = await api('status');
    show('Estados (24 horas)', [['Publicar', async () => { const text = ask('Texto do estado'); if (text) { await api('status.post', { text }); await views.Estados(); } }], ['Publicar ficheiro', sendFile('status.file', {}, views.Estados)]],
      s.map(x => row(x.body || 'Ficheiro', [
        ...(Number(x.user_id) === me ? [['Vistas', async () => alert((await api('status.views&id=' + x.id)).map(v => '#' + v.user_id + ' ' + (v.reaction || '')).join('\n') || 'Sem visualizações')]]
          : [['Marcar visto / reagir', async () => api('status.view', { id: x.id, reaction: ask('Reacção (opcional)') || '' })]]),
        ...(x.body ? [] : [['Descarregar', media('status', x.id)]]),
        ...(Number(x.user_id) === me ? [['Eliminar', async () => { await api('status.delete', { id: x.id }); await views.Estados(); }]] : [])])));
  },
  async Canais() {
    const list = await api('channels');
    show('Canais', [['Criar canal', async () => { const name = ask('Nome do canal'); if (name) { await api('channels.create', { name }); await views.Canais(); } }]],
      list.map(c => row(c.name, [
        ['Ver', async () => { const p = await api('channels.posts&id=' + c.id);
          show(c.name, c.role === 'admin' ? [['Publicar', async () => { const text = ask('Publicação'); if (text) await api('channels.post', { id: c.id, text }); }], ['Publicar ficheiro', sendFile('channels.file', { id: c.id }, async () => alert('Publicado'))]] : [],
            p.map(x => row(x.body || 'Ficheiro', [...(x.body ? [] : [['Descarregar', media('channel', x.id)]]),
              ['Reagir', async () => { const emoji = ask('Emoji', '👍'); if (emoji) await api('channels.react', { post_id: x.id, emoji }); }],
              ['Denunciar canal', async () => { const reason = ask('Motivo'); if (reason) await api('channels.report', { id: c.id, reason }); }]]))); }],
        ...(c.role === 'admin' ? [] : [[c.role ? 'Deixar de seguir' : 'Seguir', async () => { await api(c.role ? 'channels.unfollow' : 'channels.follow', { id: c.id }); await views.Canais(); }]])
      ])));
  },
  async Comunidades() {
    const list = await api('communities');
    show('Comunidades', [['Criar', async () => { const name = ask('Nome da comunidade'); if (name) { await api('communities.create', { name }); await views.Comunidades(); } }]],
      list.map(c => row(c.name, [['Avisos', async () => { const a = await api('communities.announcements&id=' + c.id);
        show(c.name, c.role === 'admin' ? [['Novo aviso', async () => { const text = ask('Aviso'); if (text) await api('communities.announce', { id: c.id, text }); }]] : [], a.map(x => row(x.body))); }]])));
  },
  async Contactos() {
    const list = await api('contacts');
    show('Contactos', [], list.map(u => row(`${u.name} (@${u.username})`, [
      ['Conversar', async () => { const c = await api('conversations.open', { user_id: u.id }); open(c.conversation_id, u.name); }],
      ['Eliminar', async () => { await api('contacts.remove', { user_id: u.id }); await views.Contactos(); }],
      ['Bloquear', async () => { if (confirm('Bloquear ' + u.name + '?')) await api('block', { user_id: u.id }); }]])));
  },
  async Pesquisa() {
    const t = ask('Pesquisar nas mensagens'); if (!t) return;
    show('Resultados', [], (await api('search&q=' + encodeURIComponent(t))).map(m => row(m.content)));
  },
  async Avisos() {
    const list = await api('notifications'), names = { message: 'Nova mensagem', channel: 'Publicação num canal' };
    show('Notificações', [], list.map(n => row(`${names[n.type] || n.type} · ${n.created_at}${n.read_at ? '' : ' (nova)'}`)));
    await api('notifications.read', {});
  },
  async Definições() {
    const [u, p, devices] = await Promise.all([api('me'), api('privacy'), api('devices')]);
    show('Definições', [
      ['Editar perfil', async () => { const name = ask('Nome', u.name); if (!name) return; await api('profile.update', { name, about: ask('Sobre', u.about || '') || '' }); await views.Definições(); }],
      [Number(p.read_receipts) ? 'Desligar vistos de leitura' : 'Ligar vistos de leitura', async () => { await api('privacy.update', { read_receipts: Number(p.read_receipts) ? 0 : 1 }); await views.Definições(); }],
      ['Reenviar código do e-mail', async () => { await api('email.resend', {}); alert('Código enviado'); }],
      ['Associar e-mail', async () => {
        const email = ask('E-mail'), password = email && ask('Palavra-passe actual (fica visível)'); if (!password) return;
        await api('email.set', { email, password }); const code = ask('Código recebido no e-mail');
        if (code) { await api('email.verify', { code }); alert('E-mail verificado'); } }],
      ['Mudar número', async () => {
        const phone = ask('Novo número'), password = phone && ask('Palavra-passe actual (fica visível)');
        if (password) { await api('phone.change', { phone, password }); await views.Definições(); } }],
      ['Mudar palavra-passe', async () => {
        const old = ask('Palavra-passe actual (fica visível)'), pass = old && ask('Nova palavra-passe (fica visível)');
        if (pass) { await api('password.change', { old, new: pass }); alert('Alterada'); } }]
    ], [row(`${u.name} · @${u.username} · ${u.phone}`), ...devices.map(d => row(`Sessão: ${d.name.slice(0, 40)} · ${d.created_at}`, [['Terminar', async () => { await api('devices.remove', { id: d.id }); await views.Definições(); }]]))]);
  }
};
for (const name of Object.keys(views)) { const b = el('button', name); b.onclick = run(views[name]); $('nav').append(b); }
