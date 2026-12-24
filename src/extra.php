<?php
function role_id(string $n): int {
  q('INSERT IGNORE INTO group_roles(name) VALUES(?)', [$n]);
  return (int) q('SELECT id FROM group_roles WHERE name=?', [$n])->fetchColumn();
}
function role(int $g, int $u): string {
  return (string) q('SELECT r.name FROM group_members m JOIN group_roles r ON r.id=m.role_id WHERE m.group_id=? AND m.user_id=?', [$g,$u])->fetchColumn();
}
function add_member(int $g, int $conv, int $uid, string $role, int $me): void {
  if (!q("SELECT 1 FROM users WHERE id=? AND status='active'", [$uid])->fetch() || blocked($me, $uid)) fail(422, "Não é possível adicionar o utilizador $uid");
  q('INSERT IGNORE INTO group_members(group_id,user_id,role_id) VALUES(?,?,?)', [$g,$uid,role_id($role)]);
  q('INSERT IGNORE INTO conversation_members(conversation_id,user_id) VALUES(?,?)', [$conv,$uid]);
}
function group_of(int $g): int {
  return (int) q('SELECT conversation_id FROM `groups` WHERE id=?', [$g])->fetchColumn() ?: fail(404, 'Grupo não encontrado');
}

switch ($r) {
  case 'groups.create':
    $post(); $name = in('name', 100); $members = array_slice(array_unique(array_map('intval', (array)($body['members'] ?? []))), 0, 255);
    $pdo->beginTransaction();
    q("INSERT INTO conversations(type) VALUES('group')"); $conv = (int)$pdo->lastInsertId();
    q('INSERT INTO `groups`(conversation_id,name) VALUES(?,?)', [$conv,$name]); $g = (int)$pdo->lastInsertId();
    add_member($g, $conv, $me, 'admin', $me);
    foreach ($members as $u) if ($u !== $me) add_member($g, $conv, $u, 'member', $me);
    $pdo->commit(); json_out(['group_id'=>$g,'conversation_id'=>$conv], 201); break;
  case 'groups':
    json_out(q("SELECT g.id,g.name,g.conversation_id,(SELECT IF(x.view_once,'🔒 Visualização única',IF(x.type='file','📎 Ficheiro',IF(x.type='e2e','🔒 Mensagem cifrada',x.ciphertext))) FROM messages x WHERE x.conversation_id=g.conversation_id AND x.deleted_at IS NULL ORDER BY x.id DESC LIMIT 1) last_text FROM `groups` g JOIN group_members m ON m.group_id=g.id WHERE m.user_id=?", [$me])->fetchAll()); break;
  case 'groups.add':
    $post(); $g = (int) in('group_id', 20); $conv = group_of($g);
    if (role($g, $me) !== 'admin') fail(403, 'Só administradores');
    add_member($g, $conv, (int) in('user_id', 20), 'member', $me); group_log($g,$me,'adicionar'); json_out(['ok'=>true]); break;
  case 'groups.remove':
    $post(); $g = (int) in('group_id', 20); $u = (int) in('user_id', 20); $conv = group_of($g); $mine = role($g, $me);
    if ($mine === '' || ($u !== $me && $mine !== 'admin')) fail(403, 'Sem permissão');
    if ($u === $me && $mine === 'admin') {
      $admins = q('SELECT COUNT(*) FROM group_members WHERE group_id=? AND role_id=?', [$g,role_id('admin')])->fetchColumn();
      $all = q('SELECT COUNT(*) FROM group_members WHERE group_id=?', [$g])->fetchColumn();
      if ($admins == 1 && $all > 1) fail(409, 'Remova os outros membros antes de sair: é o único administrador');
    }
    q('DELETE FROM group_members WHERE group_id=? AND user_id=?', [$g,$u]);
    q('DELETE FROM conversation_members WHERE conversation_id=? AND user_id=?', [$conv,$u]); group_log($g,$me,'remover'); json_out(['ok'=>true]); break;
  case 'files.send':
    $post(); $conv = (int)($_POST['conversation_id'] ?? 0); member($conv, $me); can_send($conv, $me);
    $f = $_FILES['file'] ?? null; $uuid = (string)($_POST['client_uuid'] ?? '');
    if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > 10*1024*1024 || strlen($uuid) < 16 || strlen($uuid) > 36) fail(422, 'Ficheiro inválido (máximo 10 MB)');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    require_once __DIR__.'/upload.php'; if (!in_array($mime, MIMES, true)) fail(415, 'Tipo não permitido');
    $file = bin2hex(random_bytes(20));
    $pdo->beginTransaction();
    try { q("INSERT INTO messages(conversation_id,sender_id,client_uuid,type) VALUES(?,?,?,'file')", [$conv,$me,$uuid]); }
    catch (PDOException $e) { if ($e->getCode() === '23000') fail(409, 'Envio repetido'); throw $e; }
    $mid = (int)$pdo->lastInsertId();
    q('INSERT INTO message_attachments(message_id,path,mime,size) VALUES(?,?,?,?)', [$mid,$file,$mime,$f['size']]); $aid = (int)$pdo->lastInsertId();
    if (!move_uploaded_file($f['tmp_name'], "$root/storage/uploads/$file")) fail(500, 'Não foi possível guardar');
    $pdo->commit(); json_out(['id'=>$mid,'attachment_id'=>$aid], 201); break;
  case 'files.get':
    $a = q('SELECT a.path,a.mime FROM message_attachments a JOIN messages m ON m.id=a.message_id JOIN conversation_members c ON c.conversation_id=m.conversation_id AND c.user_id=? WHERE a.id=? AND m.deleted_at IS NULL AND m.created_at>=c.created_at AND (m.expires_at IS NULL OR m.expires_at>NOW())', [$me,(int)($_GET['id'] ?? 0)])->fetch();
    if (!$a) fail(404, 'Ficheiro não encontrado');
    header('Content-Type: '.$a['mime']); header('Content-Disposition: attachment'); header('X-Content-Type-Options: nosniff');
    readfile("$root/storage/uploads/".basename($a['path'])); break;
  case 'status.post':
    $post(); q("INSERT INTO statuses(user_id,type,body,expires_at) VALUES(?,'text',?,DATE_ADD(NOW(), INTERVAL 24 HOUR))", [$me,in('text', 1000)]);
    json_out(['id'=>(int)$pdo->lastInsertId()], 201); break;
  case 'status':
    json_out(q('SELECT s.id,s.user_id,s.body,s.created_at FROM statuses s WHERE s.expires_at>NOW() AND (s.user_id=? OR (EXISTS(SELECT 1 FROM contacts c WHERE c.user_id=s.user_id AND c.contact_id=?) AND NOT EXISTS(SELECT 1 FROM blocked_users b WHERE (b.user_id=s.user_id AND b.blocked_id=?) OR (b.user_id=? AND b.blocked_id=s.user_id)))) ORDER BY s.id DESC', [$me,$me,$me,$me])->fetchAll()); break;
  case 'status.delete':
    $post(); q('DELETE FROM statuses WHERE id=? AND user_id=?', [(int) in('id', 20),$me]); json_out(['ok'=>true]); break;
  default: require __DIR__.'/social.php';
}
