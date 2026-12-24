let pc, stream, callId = 0, camera = 'user', ringing = false;
const box = $('call');
function cleanup() {
  pc?.close(); stream?.getTracks().forEach(t => t.stop());
  pc = stream = null; callId = 0; box.hidden = true;
}
async function hangup() { const id = callId; cleanup(); if (id) await api('calls.end', { id }); }
async function prepare(video) {
  const mic = localStorage.getItem('mz-mic'), cam = localStorage.getItem('mz-cam');
  stream = await navigator.mediaDevices.getUserMedia({ audio: mic ? { deviceId: { exact: mic } } : true, video: video && (cam ? { deviceId: { exact: cam } } : true) });
  pc = new RTCPeerConnection(await api('rtc.config'));
  stream.getTracks().forEach(t => pc.addTrack(t, stream));
  pc.ontrack = e => { $('remote').srcObject = e.streams[0]; const spk = localStorage.getItem('mz-spk'); if (spk) $('remote').setSinkId?.(spk).catch(() => {}); };
  pc.onconnectionstatechange = () => { if (pc) $('callinfo').textContent = { connected: 'Em chamada', disconnected: 'A religar…', failed: 'Ligação falhou' }[pc.connectionState] || 'A ligar…'; };
  $('local').srcObject = stream; box.hidden = false; $('callinfo').textContent = 'A ligar…';
}
async function fullSdp(desc) {
  await pc.setLocalDescription(desc);
  await new Promise(done => {
    if (pc.iceGatheringState === 'complete') return done();
    pc.onicegatheringstatechange = () => pc.iceGatheringState === 'complete' && done();
    setTimeout(done, 3000);
  });
  return pc.localDescription.sdp;
}
async function startCall(type) {
  if (!conv || pc) return;
  try {
    await prepare(type === 'video');
    const sdp = await fullSdp(await pc.createOffer());
    callId = (await api('calls.start', { conversation_id: conv, type, sdp })).id;
  } catch (e) { cleanup(); throw e; }
}
setInterval(async () => {
  if (!token || !me || ringing) return;
  try {
    if (callId) {
      const s = await api('calls.state&id=' + callId);
      if (s.ended) return cleanup();
      if (s.answer && pc && !pc.currentRemoteDescription) await pc.setRemoteDescription({ type: 'answer', sdp: s.answer });
    } else if (!pc) {
      const [c] = await api('calls.incoming'); if (!c) return;
      ringing = true;
      if (!confirm(`${c.name}: chamada de ${c.type === 'video' ? 'vídeo' : 'voz'}. Atender?`)) await api('calls.end', { id: c.id });
      else {
        try {
          await prepare(c.type === 'video'); callId = Number(c.id);
          await pc.setRemoteDescription({ type: 'offer', sdp: c.offer });
          await api('calls.answer', { id: c.id, sdp: await fullSdp(await pc.createAnswer()) });
        } catch (e) { await hangup(); alert(e.message); }
      }
      ringing = false;
    }
  } catch (e) { ringing = false; console.warn(e.message); }
}, 2000);
$('voice').onclick = run(() => startCall('voice'));
$('video').onclick = run(() => startCall('video'));
$('hang').onclick = run(hangup);
const toggle = kind => () => stream?.getTracks().filter(t => t.kind === kind).forEach(t => { t.enabled = !t.enabled; });
$('mic').onclick = toggle('audio'); $('cam').onclick = toggle('video');
$('flip').onclick = run(async () => {
  const sender = pc?.getSenders().find(s => s.track?.kind === 'video'); if (!sender) return;
  camera = camera === 'user' ? 'environment' : 'user';
  const [track] = (await navigator.mediaDevices.getUserMedia({ video: { facingMode: camera } })).getVideoTracks();
  await sender.replaceTrack(track);
  const old = stream.getVideoTracks()[0]; old.stop(); stream.removeTrack(old); stream.addTrack(track);
});
Object.assign(views, {
  async Chamadas() { show('Chamadas', [], (await api('calls')).map(c => row(`${Number(c.caller_id) === me ? 'Efectuada' : 'Recebida'} · ${c.type === 'video' ? 'vídeo' : 'voz'} · ${c.created_at} · ${c.seconds === null ? 'não atendida' : c.seconds + ' s'}`))); },
  async Guardadas() { show('Guardadas', [], (await api('messages.flagged&flag=saved')).map(m => row(m.content || 'Ficheiro'))); },
  async Fixadas() { show('Fixadas', [], (await api('messages.flagged&flag=pinned')).map(m => row(m.content || 'Ficheiro'))); },
  async Arquivadas() {
    show('Arquivadas', [], (await api('conversations')).filter(c => Number(c.archived)).map(c => row(c.name, [['Desarquivar', async () => { await api('conversations.flags', { conversation_id: c.conversation_id }); await loadList(); await views.Arquivadas(); }]])));
  }
});
for (const name of ['Chamadas', 'Guardadas', 'Fixadas', 'Arquivadas']) { const b = el('button', name); b.onclick = run(views[name]); $('nav').append(b); }
