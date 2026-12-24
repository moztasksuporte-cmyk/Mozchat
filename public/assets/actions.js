const reload = () => open(conv, $('title').textContent);
const btn = (label, fn) => { const b = el('button', label); b.onclick = run(fn); return b; };

$('msgs').onclick = e => {
  const li = e.target.closest('li[data-id]');
  if (!li || e.target.closest('button') || li.querySelector('.menu')) return;
  const id = Number(li.dataset.id), menu = el('div', ''); menu.className = 'menu';
  const flag = (f, label) => btn(label, async () => { await api('messages.flag', { id, flag: f }); menu.remove(); });
  menu.append(
    btn('Responder', async () => { replyTo = id; $('text').placeholder = 'A responder…'; $('text').focus(); menu.remove(); }),
    btn('Reagir', async () => { const emoji = ask('Emoji', '👍'); if (emoji) { await api('messages.react', { id, emoji }); reload(); } }),
    btn('Copiar', async () => { await navigator.clipboard.writeText(li.dataset.text); menu.remove(); }),
    btn('Reencaminhar', async () => {
      const list = [...await api('conversations'), ...await api('groups')];
      const n = ask(list.map((c, i) => `${i + 1}. ${c.name}`).join('\n') + '\nNúmero:'), c = list[n - 1];
      if (c) { await sendText(Number(c.conversation_id), li.dataset.text); alert('Reencaminhada'); } }),
    flag('saved', 'Guardar'), flag('pinned', 'Fixar'),
    ...(li.dataset.mine === '1' ? [
      btn('Editar', async () => { if (li.dataset.enc) throw new Error('Mensagens cifradas não podem ser editadas'); const content = ask('Novo texto', li.dataset.text); if (content) { await api('messages.edit', { id, content }); reload(); } }),
      btn('Apagar', async () => { if (confirm('Apagar para todos?')) { await api('messages.delete', { id }); reload(); } })] : []),
    btn('Fechar', async () => menu.remove()));
  li.append(menu);
};

async function manage() {
  const groups = await api('groups'), g = groups.find(x => Number(x.conversation_id) === conv), current = conv, title = $('title').textContent;
  const actions = [
    ['Voltar', async () => open(current, title)],
    ['Arquivar', async () => { await api('conversations.flags', { conversation_id: current, archived: 1 }); await loadList(); }],
    ['Favorita', async () => { await api('conversations.flags', { conversation_id: current, favorite: 1 }); await loadList(); }],
    ['Silenciar 8 h', async () => { await api('conversations.flags', { conversation_id: current, mute_hours: 8 }); }]];
  if (!g) { actions.push(['Código de segurança', async () => alert(await safetyNumber(current))]); return show(title, actions, []); }
  const id = g.id, members = await api('groups.members&group_id=' + id);
  const admin = members.some(m => Number(m.user_id) === me && m.role === 'admin');
  const post = (route, data) => async () => { await api(route, { group_id: id, ...data }); alert('Feito'); };
  if (admin) actions.push(
    ['Adicionar membro', async () => { const q = ask('Utilizador'); if (!q) return; const [u] = await api('users.find&q=' + encodeURIComponent(q)); if (u) await post('groups.add', { user_id: u.id })(); }],
    ['Editar grupo', async () => { const name = ask('Nome', g.name); if (name) await post('groups.update', { name, description: ask('Descrição') || '', approval: confirm('Exigir aprovação para entrar?') ? 1 : 0 })(); await loadList(); }],
    ['Criar convite', async () => { const r = await api('groups.invite', { group_id: id }); prompt('Código de convite (7 dias)', r.token); }],
    ['Pedidos', async () => { for (const p of await api('groups.requests&group_id=' + id)) await post('groups.approve', { user_id: p.user_id, accept: confirm('Aceitar o utilizador #' + p.user_id + '?') ? 1 : 0 })(); }],
    ['Foto', sendFile('groups.photo', { group_id: id }, async () => alert('Foto actualizada'))]);
  actions.push(
    ['Histórico', async () => alert((await api('groups.history&group_id=' + id)).map(h => `${h.created_at} #${h.user_id} ${h.action}`).join('\n') || 'Vazio')],
    ['Sair do grupo', async () => { if (confirm('Sair?')) { await post('groups.remove', { user_id: me })(); location.reload(); } }]);
  const photo = await fetch('api.php?r=groups.photo.get&group_id=' + id);
  show(title, actions, members.map(m => row(`${m.name} (${m.role})`, admin && Number(m.user_id) !== me ? [
    [m.role === 'admin' ? 'Retirar admin' : 'Tornar admin', post('groups.role', { user_id: m.user_id, admin: m.role === 'admin' ? 0 : 1 })],
    ['Remover', post('groups.remove', { user_id: m.user_id })]] : [])));
  if (photo.ok) { const img = document.createElement('img'); img.src = URL.createObjectURL(await photo.blob()); img.alt = 'Foto do grupo'; img.width = 96; $('msgs').prepend(img); }
}
$('manage').onclick = run(async () => { if (conv) await manage(); });
$('join').onclick = run(async () => {
  const token = ask('Código de convite'); if (!token) return;
  const r = await api('groups.join', { token }); alert(r.estado === 'pendente' ? 'Pedido enviado' : 'Entrou no grupo'); await loadList();
});
