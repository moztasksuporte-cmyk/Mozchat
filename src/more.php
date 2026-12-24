<?php
switch ($r) {
  case 'groups.update':
    $post(); $g = $num('group_id'); group_of($g); if (role($g,$me) !== 'admin') fail(403, 'Só administradores');
    q('UPDATE `groups` SET name=?, description=?, approval_required=? WHERE id=?', [in('name',100), mb_substr((string)($body['description'] ?? ''),0,500), empty($body['approval'])?0:1, $g]); group_log($g,$me,'editar');
    json_out(['ok'=>true]); break;
  case 'groups.invite':
    $post(); $g = $num('group_id'); group_of($g); if (role($g,$me) !== 'admin') fail(403, 'Só administradores');
    $t = bin2hex(random_bytes(20)); q('INSERT INTO group_invites(group_id,token,expires_at) VALUES(?,?,DATE_ADD(NOW(), INTERVAL 7 DAY))', [$g,$t]);
    json_out(['token'=>$t], 201); break;
  case 'groups.join':
    $post(); $i = q('SELECT g.id,g.conversation_id,g.approval_required FROM group_invites i JOIN `groups` g ON g.id=i.group_id WHERE i.token=? AND i.expires_at>NOW()', [in('token',43)])->fetch() ?: fail(404, 'Convite inválido');
    if (role((int)$i['id'],$me) !== '') { json_out(['estado'=>'membro']); break; }
    if ($i['approval_required']) { q('INSERT IGNORE INTO group_join_requests VALUES(?,?)', [$i['id'],$me]); json_out(['estado'=>'pendente']); break; }
    q('INSERT INTO group_members(group_id,user_id,role_id) VALUES(?,?,?)', [$i['id'],$me,role_id('member')]);
    q('INSERT IGNORE INTO conversation_members(conversation_id,user_id) VALUES(?,?)', [$i['conversation_id'],$me]); json_out(['estado'=>'membro']); break;
  case 'groups.requests':
    $g = (int)($_GET['group_id'] ?? 0); if (role($g,$me) !== 'admin') fail(403, 'Só administradores');
    json_out(q('SELECT user_id FROM group_join_requests WHERE group_id=?', [$g])->fetchAll()); break;
  case 'groups.approve':
    $post(); $g = $num('group_id'); $u = $num('user_id'); if (role($g,$me) !== 'admin') fail(403, 'Só administradores');
    if (!q('SELECT 1 FROM group_join_requests WHERE group_id=? AND user_id=?', [$g,$u])->fetch()) fail(404, 'Pedido não encontrado');
    if (!empty($body['accept'])) add_member($g, group_of($g), $u, 'member', $me);
    q('DELETE FROM group_join_requests WHERE group_id=? AND user_id=?', [$g,$u]); json_out(['ok'=>true]); break;
  case 'messages.flag':
    $post(); $m = msg($num('id'),$me); $flag = in('flag',10); if (!in_array($flag, ['saved','pinned'], true)) fail(422, 'Marca inválida');
    if (empty($body['remove'])) q('INSERT IGNORE INTO message_flags VALUES(?,?,?)', [$m['id'],$me,$flag]);
    else q('DELETE FROM message_flags WHERE message_id=? AND user_id=? AND flag=?', [$m['id'],$me,$flag]);
    json_out(['ok'=>true]); break;
  case 'messages.forward':
    $post(); $m = msg($num('id'),$me); $conv = $num('conversation_id'); member($conv,$me); can_send($conv,$me);
    q("INSERT INTO messages(conversation_id,sender_id,client_uuid,type,ciphertext) SELECT ?,?,?,'text',ciphertext FROM messages WHERE id=? AND type='text' AND view_once=0", [$conv,$me,in('client_uuid',36),$m['id']]);
    json_out(['ok'=>true], 201); break;
  case 'communities.announce':
    $post(); $id = $num('id'); if (my_role('community_members','community_id',$id,$me) !== 'admin') fail(403, 'Só administradores');
    q('INSERT INTO community_posts(community_id,body) VALUES(?,?)', [$id,in('text',5000)]); json_out(['ok'=>true], 201); break;
  case 'communities.announcements':
    $id = (int)($_GET['id'] ?? 0); if (my_role('community_members','community_id',$id,$me) === '') fail(403, 'Sem acesso');
    json_out(q('SELECT id,body,created_at FROM community_posts WHERE community_id=? ORDER BY id DESC LIMIT 100', [$id])->fetchAll()); break;
  default: require __DIR__.'/web.php';
}
