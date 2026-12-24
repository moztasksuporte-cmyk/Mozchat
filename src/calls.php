<?php
const LIVE = "c.ended_at IS NULL AND (c.started_at IS NOT NULL OR c.created_at > NOW() - INTERVAL 45 SECOND)";
function call_of(int $id, int $me): array {
  return q('SELECT c.*,s.offer,s.answer FROM calls c JOIN call_signals s ON s.call_id=c.id JOIN conversation_members m ON m.conversation_id=c.conversation_id AND m.user_id=? WHERE c.id=?', [$me,$id])->fetch() ?: fail(404, 'Chamada não encontrada');
}
switch ($r) {
  case 'calls.start':
    $post(); $conv = $num('conversation_id'); member($conv,$me); can_send($conv,$me);
    // fecha chamadas abandonadas (browser fechado)
    q('UPDATE calls c JOIN call_signals s ON s.call_id=c.id SET c.ended_at=COALESCE(s.seen_at,c.started_at) WHERE c.ended_at IS NULL AND c.started_at IS NOT NULL AND COALESCE(s.seen_at,c.started_at) < NOW() - INTERVAL 120 SECOND');
    $other = (int) q("SELECT m.user_id FROM conversation_members m JOIN conversations v ON v.id=m.conversation_id AND v.type='private' WHERE v.id=? AND m.user_id<>?", [$conv,$me])->fetchColumn() ?: fail(422, 'Só chamadas entre duas pessoas');
    if (q('SELECT 1 FROM calls c JOIN conversation_members m ON m.conversation_id=c.conversation_id WHERE m.user_id IN (?,?) AND '.LIVE, [$me,$other])->fetch()) fail(409, 'Ocupado');
    q('INSERT INTO calls(conversation_id,caller_id,type) VALUES(?,?,?)', [$conv,$me,($body['type'] ?? '') === 'video' ? 'video' : 'voice']); $id = (int)$pdo->lastInsertId();
    q('INSERT INTO call_signals(call_id,offer) VALUES(?,?)', [$id,in('sdp',60000)]);
    q("INSERT INTO notifications(user_id,type,data) VALUES(?,'call',?)", [$other,json_encode(['call_id'=>$id])]); json_out(['id'=>$id], 201); break;
  case 'calls.incoming':
    json_out(q('SELECT c.id,c.type,s.offer,p.name FROM calls c JOIN call_signals s ON s.call_id=c.id JOIN conversation_members m ON m.conversation_id=c.conversation_id AND m.user_id=? JOIN user_profiles p ON p.user_id=c.caller_id WHERE c.caller_id<>? AND c.started_at IS NULL AND '.LIVE.' LIMIT 1', [$me,$me])->fetchAll()); break;
  case 'calls.state':
    $c = call_of((int)($_GET['id'] ?? 0), $me); q('UPDATE call_signals SET seen_at=NOW() WHERE call_id=?', [$c['id']]); json_out(['answer'=>$c['answer'], 'ended'=>$c['ended_at'] !== null]); break;
  case 'calls.answer':
    $post(); $c = call_of($num('id'), $me); if ((int)$c['caller_id'] === $me || $c['ended_at'] || $c['started_at']) fail(409, 'Chamada indisponível');
    q('UPDATE call_signals SET answer=? WHERE call_id=?', [in('sdp',60000),$c['id']]); q('UPDATE calls SET started_at=NOW() WHERE id=?', [$c['id']]); json_out(['ok'=>true]); break;
  case 'calls.end':
    $post(); $c = call_of($num('id'), $me); q('UPDATE calls SET ended_at=NOW() WHERE id=? AND ended_at IS NULL', [$c['id']]); json_out(['ok'=>true]); break;
  case 'calls':
    json_out(q('SELECT c.id,c.type,c.caller_id,c.created_at,TIMESTAMPDIFF(SECOND,c.started_at,c.ended_at) seconds FROM calls c JOIN conversation_members m ON m.conversation_id=c.conversation_id AND m.user_id=? ORDER BY c.id DESC LIMIT 50', [$me])->fetchAll()); break;
  case 'messages.flagged':
    json_out(q('SELECT m.id,IF(m.view_once,NULL,m.ciphertext) content FROM message_flags f JOIN messages m ON m.id=f.message_id JOIN conversation_members c ON c.conversation_id=m.conversation_id AND c.user_id=f.user_id WHERE f.user_id=? AND f.flag=? AND m.deleted_at IS NULL AND (m.expires_at IS NULL OR m.expires_at>NOW())', [$me,($_GET['flag'] ?? '') === 'pinned' ? 'pinned' : 'saved'])->fetchAll()); break;
  default: require __DIR__.'/groupcall.php';
}
