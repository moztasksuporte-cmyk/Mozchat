<?php
function msg(int $id, int $me): array {
  return q('SELECT m.id,m.sender_id,m.conversation_id FROM messages m JOIN conversation_members c ON c.conversation_id=m.conversation_id AND c.user_id=? WHERE m.id=? AND m.deleted_at IS NULL AND m.created_at>=c.created_at AND (m.expires_at IS NULL OR m.expires_at>NOW())', [$me,$id])->fetch() ?: fail(404, 'Mensagem não encontrada');
}
function my_role(string $table, string $col, int $id, int $me): string {
  return (string) q("SELECT role FROM $table WHERE $col=? AND user_id=?", [$id,$me])->fetchColumn();
}
$num = fn(string $k) => (int) in($k, 20);

switch ($r) {
  case 'profile.update':
    $post(); q('UPDATE user_profiles SET name=?, about=? WHERE user_id=?', [in('name',80), mb_substr((string)($body['about'] ?? ''),0,160), $me]); json_out(['ok'=>true]); break;
  case 'block': case 'unblock':
    $post(); $u = $num('user_id');
    if ($r === 'block') q('INSERT IGNORE INTO blocked_users(user_id,blocked_id) SELECT ?,id FROM users WHERE id=? AND id<>?', [$me,$u,$me]);
    else q('DELETE FROM blocked_users WHERE user_id=? AND blocked_id=?', [$me,$u]);
    json_out(['ok'=>true]); break;
  case 'messages.edit': case 'messages.delete': case 'messages.react':
    $post(); $m = msg($num('id'), $me);
    if ($r === 'messages.react') { can_send((int)$m['conversation_id'], $me); q('REPLACE INTO message_reactions(message_id,user_id,emoji) VALUES(?,?,?)', [$m['id'],$me,in('emoji',16)]); }
    elseif ((int)$m['sender_id'] !== $me) fail(403, 'Só o autor');
    elseif ($r === 'messages.edit') q("UPDATE messages SET ciphertext=?, edited_at=NOW() WHERE id=? AND type='text'", [in('content',20000),$m['id']]);
    else q('UPDATE messages SET ciphertext=NULL, deleted_at=NOW() WHERE id=?', [$m['id']]);
    json_out(['ok'=>true]); break;
  case 'sync':
    $since = date('Y-m-d H:i:s', (int)($_GET['since'] ?? 0) ?: time()-86400);
    json_out(q('SELECT m.id,m.conversation_id,IF(m.deleted_at IS NULL AND m.view_once=0,m.ciphertext,NULL) content,m.edited_at,m.deleted_at FROM messages m JOIN conversation_members c ON c.conversation_id=m.conversation_id AND c.user_id=? WHERE m.created_at>=c.created_at AND (m.expires_at IS NULL OR m.expires_at>NOW()) AND (m.edited_at>=? OR m.deleted_at>=? OR EXISTS(SELECT 1 FROM message_reactions x WHERE x.message_id=m.id AND x.created_at>=?)) LIMIT 500', [$me,$since,$since,$since])->fetchAll()); break;
  case 'search':
    $t = trim((string)($_GET['q'] ?? '')); if (mb_strlen($t) < 2) fail(422, 'Pesquisa curta');
    $like = '%'.addcslashes($t, '%_\\').'%';
    json_out(q("SELECT m.id,m.conversation_id,m.ciphertext content FROM messages m JOIN conversation_members c ON c.conversation_id=m.conversation_id AND c.user_id=? WHERE m.created_at>=c.created_at AND (m.expires_at IS NULL OR m.expires_at>NOW()) AND m.deleted_at IS NULL AND m.view_once=0 AND m.type='text' AND CONVERT(m.ciphertext USING utf8mb4) COLLATE utf8mb4_unicode_ci LIKE ? ORDER BY m.id DESC LIMIT 50", [$me,$like])->fetchAll()); break;
  case 'devices':
    json_out(q('SELECT d.id,d.name,d.platform,d.created_at FROM user_devices d JOIN user_sessions s ON s.device_id=d.id WHERE d.user_id=? AND s.expires_at>NOW()', [$me])->fetchAll()); break;
  case 'devices.remove':
    $post(); q('DELETE FROM user_devices WHERE id=? AND user_id=?', [$num('id'),$me]); json_out(['ok'=>true]); break;
  case 'notifications':
    json_out(q('SELECT id,type,data,read_at,created_at FROM notifications WHERE user_id=? ORDER BY id DESC LIMIT 50', [$me])->fetchAll()); break;
  case 'notifications.read':
    $post(); q('UPDATE notifications SET read_at=NOW() WHERE user_id=? AND read_at IS NULL', [$me]); json_out(['ok'=>true]); break;
  case 'channels.create':
    $post(); q('INSERT INTO channels(owner_id,name,is_public) VALUES(?,?,?)', [$me,in('name',100),empty($body['private'])?1:0]); $id = (int)$pdo->lastInsertId();
    q("INSERT INTO channel_members(channel_id,user_id,role) VALUES(?,?,'admin')", [$id,$me]); json_out(['id'=>$id], 201); break;
  case 'channels':
    json_out(q('SELECT c.id,c.name,m.role FROM channels c LEFT JOIN channel_members m ON m.channel_id=c.id AND m.user_id=? WHERE c.is_public=1 OR m.user_id IS NOT NULL LIMIT 100', [$me])->fetchAll()); break;
  case 'channels.follow':
    $post(); q('INSERT IGNORE INTO channel_members(channel_id,user_id) SELECT id,? FROM channels WHERE id=? AND is_public=1', [$me,$num('id')]); json_out(['ok'=>true]); break;
  case 'channels.unfollow':
    $post(); q("DELETE FROM channel_members WHERE channel_id=? AND user_id=? AND role<>'admin'", [$num('id'),$me]); json_out(['ok'=>true]); break;
  case 'channels.post':
    $post(); $id = $num('id'); if (my_role('channel_members','channel_id',$id,$me) !== 'admin') fail(403, 'Só administradores');
    q('INSERT INTO channel_posts(channel_id,author_id,body) VALUES(?,?,?)', [$id,$me,in('text',5000)]);
    q("INSERT INTO notifications(user_id,type,data) SELECT user_id,'channel',? FROM channel_members WHERE channel_id=? AND user_id<>?", [json_encode(['channel_id'=>$id]),$id,$me]);
    json_out(['ok'=>true], 201); break;
  case 'channels.posts':
    $id = (int)($_GET['id'] ?? 0);
    if (!q('SELECT 1 FROM channels c WHERE c.id=? AND (c.is_public=1 OR EXISTS(SELECT 1 FROM channel_members m WHERE m.channel_id=c.id AND m.user_id=?))', [$id,$me])->fetch()) fail(404, 'Canal não encontrado');
    json_out(q('SELECT id,body,path IS NOT NULL has_file,created_at FROM channel_posts WHERE channel_id=? ORDER BY id DESC LIMIT 100', [$id])->fetchAll()); break;
  case 'communities.create':
    $post(); q('INSERT INTO communities(owner_id,name) VALUES(?,?)', [$me,in('name',100)]); $id = (int)$pdo->lastInsertId();
    q("INSERT INTO community_members(community_id,user_id,role) VALUES(?,?,'admin')", [$id,$me]); json_out(['id'=>$id], 201); break;
  case 'communities':
    json_out(q('SELECT c.id,c.name,m.role FROM communities c JOIN community_members m ON m.community_id=c.id WHERE m.user_id=?', [$me])->fetchAll()); break;
  case 'communities.add_member': case 'communities.add_group':
    $post(); $id = $num('id'); if (my_role('community_members','community_id',$id,$me) !== 'admin') fail(403, 'Só administradores');
    if ($r === 'communities.add_member') {
      $u = $num('user_id'); if (blocked($me,$u)) fail(403, 'Não permitido');
      q("INSERT IGNORE INTO community_members(community_id,user_id) SELECT ?,id FROM users WHERE id=? AND status='active'", [$id,$u]);
    } else {
      $g = $num('group_id'); if (role($g,$me) !== 'admin') fail(403, 'Não é administrador do grupo');
      q('INSERT IGNORE INTO community_groups(community_id,group_id) VALUES(?,?)', [$id,$g]);
    }
    json_out(['ok'=>true]); break;
  case 'account.export':
    json_out(['perfil'=>q('SELECT u.phone,u.username,u.email,p.name,p.about FROM users u JOIN user_profiles p ON p.user_id=u.id WHERE u.id=?', [$me])->fetch(),
      'contactos'=>q('SELECT contact_id FROM contacts WHERE user_id=?', [$me])->fetchAll(),
      'mensagens_enviadas'=>q('SELECT conversation_id,ciphertext content,created_at FROM messages WHERE sender_id=? AND deleted_at IS NULL AND view_once=0', [$me])->fetchAll()]); break;
  case 'account.delete':
    $post(); reauth($me);
    $pdo->beginTransaction();
    q("UPDATE users SET status='deleted', phone=CONCAT('del',id), username=CONCAT('del#',id), email=NULL WHERE id=?", [$me]);
    q("UPDATE user_profiles SET name='Conta eliminada', about=NULL, photo_path=NULL WHERE user_id=?", [$me]);
    foreach (['user_sessions','contacts','statuses'] as $t) q("DELETE FROM $t WHERE user_id=?", [$me]);
    $pdo->commit(); json_out(['ok'=>true]); break;
  default: require __DIR__.'/more.php';
}
