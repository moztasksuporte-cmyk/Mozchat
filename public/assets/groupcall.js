let room = null;
const tiles = $('tiles');
function leave() { const r = room; room = null; r?.disconnect(); tiles.replaceChildren(); $('gbox').hidden = true; }
$('gcall').onclick = run(async () => {
  if (!conv || room) return;
  if (!window.LivekitClient) throw new Error('Biblioteca de chamadas não carregada (precisa de Internet)');
  const { url, token: ticket } = await api('calls.group', { conversation_id: conv });
  const { Room, RoomEvent } = window.LivekitClient;
  room = new Room({ adaptiveStream: true, dynacast: true });
  room.on(RoomEvent.TrackSubscribed, track => tiles.append(track.attach()));
  room.on(RoomEvent.TrackUnsubscribed, track => track.detach().forEach(n => n.remove()));
  room.on(RoomEvent.LocalTrackPublished, pub => { if (pub.track.kind === 'video') { const v = pub.track.attach(); v.muted = true; tiles.prepend(v); } });
  room.on(RoomEvent.Reconnecting, () => { $('ginfo').textContent = 'A religar…'; });
  room.on(RoomEvent.Reconnected, () => { $('ginfo').textContent = 'Em chamada'; });
  room.on(RoomEvent.Disconnected, leave);
  $('gbox').hidden = false; $('ginfo').textContent = 'A ligar…';
  try {
    await room.connect(url, ticket); await room.localParticipant.enableCameraAndMicrophone(); $('ginfo').textContent = 'Em chamada';
  } catch (e) { leave(); throw e; }
});
$('gmic').onclick = run(async () => { const p = room?.localParticipant; if (p) await p.setMicrophoneEnabled(!p.isMicrophoneEnabled); });
$('gcam').onclick = run(async () => { const p = room?.localParticipant; if (p) await p.setCameraEnabled(!p.isCameraEnabled); });
$('gleave').onclick = leave;
