const CHUNK = 512 * 1024;
async function blobOf(id) {
  const res = await fetch('api.php?r=files.get&id=' + id);
  if (!res.ok) throw new Error('Ficheiro indisponível');
  return res.blob();
}
function attach(li, m) {
  const mime = m.attachment_mime || '', id = m.attachment_id, box = document.createElement('div');
  const play = tag => async () => {
    const node = document.createElement(tag); node.controls = true; node.src = URL.createObjectURL(await blobOf(id));
    if (tag === 'video') node.width = 240;
    box.replaceChildren(node);
  };
  if (mime.startsWith('image/')) blobOf(id).then(b => { const img = document.createElement('img'); img.src = URL.createObjectURL(b); img.alt = 'Fotografia'; img.width = 240; box.replaceChildren(img); }).catch(() => box.append(el('small', 'Imagem indisponível')));
  else if (mime.startsWith('audio/')) box.append(btn('▶ Ouvir', play('audio')));
  else if (mime.startsWith('video/')) box.append(btn('▶ Ver vídeo', play('video')));
  else box.append(btn('Descarregar ficheiro', () => download(id)));
  li.append(box);
}
async function sendBig(file) {
  const key = `mz-up-${conv}-${file.name}-${file.size}-${file.lastModified}`, wanted = localStorage.getItem(key) || uuid();
  localStorage.setItem(key, wanted);
  let { id, received } = await api('upload.init', { conversation_id: conv, client_uuid: wanted, size: file.size });
  let failures = 0;
  while (received < file.size) {
    $('text').placeholder = `A enviar ${Math.round(100 * received / file.size)}%…`;
    try {
      const res = await fetch(`api.php?r=upload.chunk&id=${id}&offset=${received}`, { method: 'POST', headers: { 'X-CSRF-Token': csrf(), 'Content-Type': 'application/octet-stream' }, body: file.slice(received, received + CHUNK) });
      const out = await res.json();
      if (res.status === 409 && out.received !== undefined) received = out.received;
      else if (!res.ok) throw new Error(out.error);
      else { received = out.received; failures = 0; }
    } catch (e) {
      if (e instanceof TypeError && ++failures < 6) { await new Promise(r => setTimeout(r, 1000 * failures)); continue; }
      $('text').placeholder = 'Mensagem';
      throw new Error(e instanceof TypeError ? 'Sem ligação. Escolha o mesmo ficheiro para continuar o envio' : e.message);
    }
  }
  $('text').placeholder = 'Mensagem';
  await api('upload.finish', { id }); localStorage.removeItem(key);
}
async function sendAttachment(file) {
  if (file.size <= 1024 * 1024) {
    const f = new FormData(); f.append('conversation_id', conv); f.append('client_uuid', uuid()); f.append('file', file);
    await api('files.send', f);
  } else await sendBig(file);
}
let recorder = null, pieces = [];
$('rec').onclick = run(async () => {
  if (!conv) return;
  if (recorder) { recorder.stop(); return; }
  const mic = localStorage.getItem('mz-mic');
  const stream = await navigator.mediaDevices.getUserMedia({ audio: mic ? { deviceId: { exact: mic } } : true });
  const target = conv; pieces = []; recorder = new MediaRecorder(stream);
  recorder.ondataavailable = e => pieces.push(e.data);
  recorder.onstop = async () => {
    stream.getTracks().forEach(t => t.stop()); const type = recorder.mimeType || 'audio/webm'; recorder = null; $('rec').textContent = '🎤';
    const keep = conv; conv = target;
    try { await sendAttachment(new File(pieces, 'voz.' + (type.includes('ogg') ? 'ogg' : 'webm'), { type })); await poll(); } catch (e) { alert(e.message); } finally { conv = keep; }
  };
  recorder.start(); $('rec').textContent = '⏹';
});
views['Dispositivos'] = async () => {
  await navigator.mediaDevices.getUserMedia({ audio: true }).then(s => s.getTracks().forEach(t => t.stop())).catch(() => {});
  const all = await navigator.mediaDevices.enumerateDevices();
  const choose = (kind, key, label) => async () => {
    const list = all.filter(d => d.kind === kind);
    if (!list.length) throw new Error('Nenhum dispositivo encontrado');
    const n = ask(label + ':\n' + list.map((d, i) => `${i + 1}. ${d.label || 'Dispositivo ' + (i + 1)}`).join('\n') + '\n(0 = predefinido)');
    if (n === undefined) return; localStorage.setItem('mz-' + key, n === '0' ? '' : (list[n - 1]?.deviceId || '')); alert('Guardado');
  };
  show('Dispositivos de áudio e vídeo', [['Microfone', choose('audioinput', 'mic', 'Microfone')], ['Câmara', choose('videoinput', 'cam', 'Câmara')], ['Altifalante', choose('audiooutput', 'spk', 'Altifalante')]], []);
};
{ const b = el('button', 'Dispositivos'); b.onclick = run(views['Dispositivos']); $('nav').append(b); }
