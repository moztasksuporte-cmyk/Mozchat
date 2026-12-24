const idb = new Promise((ok, no) => {
  const r = indexedDB.open('mozchat', 1);
  r.onupgradeneeded = () => r.result.createObjectStore('c'); r.onsuccess = () => ok(r.result); r.onerror = () => no(r.error);
});
async function store(mode, fn) {
  const s = (await idb).transaction('c', mode).objectStore('c'), r = fn(s);
  return new Promise((ok, no) => { r.onsuccess = () => ok(r.result); r.onerror = () => no(r.error); });
}
const online = api;
api = async (route, data) => {
  const msg = /^messages&conversation_id=(\d+)&after=(\d+)$/.exec(route);
  const key = msg ? 'm' + msg[1] : ['me', 'conversations', 'groups'].includes(route) ? route : null;
  try {
    const out = await online(route, data);
    if (route === 'logout') await store('readwrite', s => s.clear());
    if (key && !msg) await store('readwrite', s => s.put(out, key));
    if (msg && out.length) {
      const old = await store('readonly', s => s.get(key)) || [];
      const all = new Map([...old, ...out.filter(m => !m.expires_at)].map(m => [m.id, m]));
      await store('readwrite', s => s.put([...all.values()].slice(-200), key));
    }
    return out;
  } catch (e) {
    if (!(e instanceof TypeError) || !key) throw e;
    const saved = await store('readonly', s => s.get(key)); if (saved === undefined) throw e;
    return msg ? saved.filter(m => Number(m.id) > Number(msg[2])) : saved;
  }
};
if ('serviceWorker' in navigator) navigator.serviceWorker.register('sw.js');
