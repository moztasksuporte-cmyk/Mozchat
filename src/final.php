<?php
function see_status(int $id, int $me): void {
  if (!q('SELECT 1 FROM statuses s WHERE s.id=? AND s.expires_at>NOW() AND (s.user_id=? OR EXISTS(SELECT 1 FROM contacts c WHERE c.user_id=s.user_id AND c.contact_id=?))', [$id,$me,$me])->fetch()
    || blocked($me, (int) q('SELECT user_id FROM statuses WHERE id=?', [$id])->fetchColumn())) fail(404, 'Estado não encontrado');
}
switch ($r) {
  case 'groups.members':
    $g = (int)($_GET['group_id'] ?? 0); if (role($g,$me) === '') fail(403, 'Sem acesso');
    json_out(q('SELECT m.user_id,p.name,r.name role FROM group_members m JOIN group_roles r ON r.id=m.role_id JOIN user_profiles p ON p.user_id=m.user_id WHERE m.group_id=?', [$g])->fetchAll()); break;
  case 'contacts.remove':
    $post(); q('DELETE FROM contacts WHERE user_id=? AND contact_id=?', [$me,$num('user_id')]); json_out(['ok'=>true]); break;
  case 'conversations.flags':
    $post(); $c = $num('conversation_id'); member($c,$me); $h = max(0, min(8760, (int)($body['mute_hours'] ?? 0)));
    q('UPDATE conversation_members SET archived=?, favorite=?, muted_until=IF(?>0, DATE_ADD(NOW(), INTERVAL ? HOUR), NULL) WHERE conversation_id=? AND user_id=?', [empty($body['archived'])?0:1, empty($body['favorite'])?0:1, $h,$h,$c,$me]); json_out(['ok'=>true]); break;
  case 'messages.open':
    $post(); $m = msg($num('id'),$me); if ((int)$m['sender_id'] === $me) fail(403, 'Só o destinatário');
    $row = q('SELECT ciphertext,type FROM messages WHERE id=? AND view_once=1', [$m['id']])->fetch() ?: fail(404, 'Não é de visualização única'); $text = $row['ciphertext'];
    if (!q('INSERT IGNORE INTO view_once_opens VALUES(?,?)', [$m['id'],$me])->rowCount()) fail(410, 'Já foi visualizada');
    json_out(['content'=>$text,'type'=>$row['type']]); break;
  case 'status.view':
    $post(); $id = $num('id'); see_status($id,$me);
    q('INSERT INTO status_views(status_id,user_id,reaction) VALUES(?,?,?) ON DUPLICATE KEY UPDATE reaction=COALESCE(VALUES(reaction),reaction)', [$id,$me, mb_substr((string)($body['reaction'] ?? ''),0,16) ?: null]); json_out(['ok'=>true]); break;
  case 'status.views':
    json_out(q('SELECT v.user_id,v.reaction,v.created_at FROM status_views v JOIN statuses s ON s.id=v.status_id WHERE s.id=? AND s.user_id=?', [(int)($_GET['id'] ?? 0),$me])->fetchAll()); break;
  case 'groups.role':
    $post(); $g = $num('group_id'); $u = $num('user_id'); group_of($g);
    if (role($g,$me) !== 'admin' || role($g,$u) === '') fail(403, 'Sem permissão');
    $admin = !empty($body['admin']);
    if (!$admin && role($g,$u) === 'admin' && q('SELECT COUNT(*) FROM group_members WHERE group_id=? AND role_id=?', [$g,role_id('admin')])->fetchColumn() < 2) fail(409, 'O grupo precisa de um administrador');
    q('UPDATE group_members SET role_id=? WHERE group_id=? AND user_id=?', [role_id($admin?'admin':'member'),$g,$u]); group_log($g,$me,'funcao'); json_out(['ok'=>true]); break;
  case 'groups.photo':
    $post(); $g = (int)($_POST['group_id'] ?? 0); if (role($g,$me) !== 'admin') fail(403, 'Só administradores');
    require_once __DIR__.'/upload.php';
    q('UPDATE `groups` SET photo_path=? WHERE id=?', [store_upload(['image/jpeg','image/png','image/webp']),$g]); group_log($g,$me,'foto'); json_out(['ok'=>true]); break;
  case 'groups.photo.get':
    $g = (int)($_GET['group_id'] ?? 0); if (role($g,$me) === '') fail(403, 'Sem acesso');
    $p = q('SELECT photo_path FROM `groups` WHERE id=?', [$g])->fetchColumn() ?: fail(404, 'Sem foto'); $file = "$root/storage/uploads/".basename($p);
    header('Content-Type: '.(new finfo(FILEINFO_MIME_TYPE))->file($file)); header('X-Content-Type-Options: nosniff'); readfile($file); break;
  case 'groups.history':
    $g = (int)($_GET['group_id'] ?? 0); if (role($g,$me) === '') fail(403, 'Sem acesso');
    json_out(q('SELECT user_id,action,created_at FROM group_history WHERE group_id=? ORDER BY id DESC LIMIT 100', [$g])->fetchAll()); break;
  case 'channels.react':
    $post(); $p = $num('post_id');
    if (!q('SELECT 1 FROM channel_posts p JOIN channels c ON c.id=p.channel_id WHERE p.id=? AND (c.is_public=1 OR EXISTS(SELECT 1 FROM channel_members m WHERE m.channel_id=c.id AND m.user_id=?))', [$p,$me])->fetch()) fail(404, 'Publicação não encontrada');
    q('REPLACE INTO channel_reactions VALUES(?,?,?)', [$p,$me,in('emoji',16)]); json_out(['ok'=>true]); break;
  case 'channels.report':
    $post(); q('INSERT IGNORE INTO reports(reporter_id,channel_id,reason) SELECT ?,id,? FROM channels WHERE id=?', [$me,in('reason',500),$num('id')]); json_out(['ok'=>true]); break;
  case 'channels.followers':
    $id = (int)($_GET['id'] ?? 0); if (my_role('channel_members','channel_id',$id,$me) !== 'admin') fail(403, 'Só administradores');
    json_out(q('SELECT user_id,role FROM channel_members WHERE channel_id=?', [$id])->fetchAll()); break;
  default: require __DIR__.'/calls.php';
}
