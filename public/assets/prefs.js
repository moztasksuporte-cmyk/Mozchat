const get = k => localStorage.getItem('mz-' + k) || '';
const set = (k, v) => localStorage.setItem('mz-' + k, v);
function applyPrefs() {
  document.documentElement.dataset.theme = get('theme');
  $('msgs').style.backgroundColor = get('wall');
}
const EN = { 'Entrar':'Sign in', 'Criar conta':'Create account', 'Esqueci a palavra-passe':'Forgot password', 'Sair':'Log out', 'Nova conversa':'New chat',
  'Novo grupo com esta pessoa':'New group with this person', 'Entrar com convite':'Join with invite', 'Enviar':'Send', 'Estados':'Status', 'Canais':'Channels',
  'Comunidades':'Communities', 'Contactos':'Contacts', 'Pesquisa':'Search', 'Avisos':'Alerts', 'Definições':'Settings', 'Chamadas':'Calls', 'Guardadas':'Saved',
  'Fixadas':'Pinned', 'Arquivadas':'Archived', 'Preferências':'Preferences', 'Opções':'Options', 'Voz':'Voice', 'Vídeo':'Video', 'Chamada de grupo':'Group call',
  'Responder':'Reply', 'Reagir':'React', 'Copiar':'Copy', 'Reencaminhar':'Forward', 'Guardar':'Save', 'Fixar':'Pin', 'Editar':'Edit', 'Apagar':'Delete', 'Fechar':'Close' };
function translate() {
  if (get('lang') !== 'en') return;
  document.querySelectorAll('button:not(#list button)').forEach(b => { if (EN[b.textContent]) b.textContent = EN[b.textContent]; });
}
new MutationObserver(translate).observe(document.body, { childList: true, subtree: true });
function beep() {
  if (get('mute')) return;
  const a = new AudioContext(), o = a.createOscillator(), g = a.createGain();
  g.gain.value = 0.08; o.connect(g).connect(a.destination); o.start(); o.stop(a.currentTime + 0.15); o.onended = () => a.close();
}
views['Preferências'] = async () => {
  const pick = (k, v) => async () => { set(k, v); if (k === 'lang') location.reload(); else applyPrefs(); };
  show('Preferências', [['Tema claro', pick('theme', 'light')], ['Tema escuro', pick('theme', 'dark')], ['Tema automático', pick('theme', '')],
    ['Fundo verde', pick('wall', 'rgba(18,138,90,.15)')], ['Fundo normal', pick('wall', '')], ['Português', pick('lang', 'pt')], ['English', pick('lang', 'en')],
    [get('mute') ? 'Ligar sons' : 'Desligar sons', async () => { set('mute', get('mute') ? '' : '1'); await views['Preferências'](); }],
    ['Activar notificações', async () => { await Notification.requestPermission(); }],
    ['Limpar dados locais', async () => { await store('readwrite', s => s.clear()); await caches.delete('mz-1'); alert('Limpo'); }]], []);
};
{ const b = el('button', 'Preferências'); b.onclick = run(views['Preferências']); $('nav').append(b); }
let seen = null;
setInterval(async () => {
  if (!token || !me) return;
  try {
    const list = await api('notifications'), top = Number(list[0]?.id || 0);
    if (seen === null) { seen = top; return; }
    const fresh = list.filter(n => Number(n.id) > seen); seen = Math.max(seen, top);
    if (!fresh.length) return;
    const chats = await api('conversations');
    for (const n of fresh) {
      const id = Number(JSON.parse(n.data || '{}').conversation_id || 0);
      const c = chats.find(x => Number(x.conversation_id) === id);
      if (c?.muted_until && new Date(c.muted_until.replace(' ', 'T')) > new Date()) continue;
      beep();
      if (document.hidden && window.Notification?.permission === 'granted') new Notification('MozChat', { body: n.type.includes('call') ? 'Chamada' : 'Nova actividade', icon: 'assets/logo.svg' });
      if (n.type === 'group_call' && !room && confirm('Chamada de grupo. Entrar?')) { open(id, 'Chamada de grupo'); $('gcall').click(); }
    }
  } catch (e) { console.warn(e.message); }
}, 5000);
applyPrefs(); translate();
setTimeout(() => $('splash')?.remove(), 900);
