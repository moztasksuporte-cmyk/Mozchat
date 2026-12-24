<?php
// Envio por partes, retomável: upload.init, upload.status, upload.chunk, upload.finish
require_once __DIR__.'/upload.php';
const MAX_BIG = 50 * 1024 * 1024, MAX_CHUNK = 1024 * 1024;
function mine(string $id, int $me): array {
  return q('SELECT * FROM uploads WHERE id=? AND user_id=? AND finished_at IS NULL', [$id,$me])->fetch() ?: fail(404, 'Envio não encontrado');
}
function part(string $id): string { global $root; return "$root/storage/uploads/tmp-".preg_replace('/[^a-f0-9]/', '', $id); }
switch ($r) {
  case 'upload.init':
    $post(); $conv = $num('conversation_id'); member($conv,$me); can_send($conv,$me);
    $size = (int) in('size', 15); $uuid = in('client_uuid', 36); if ($size < 1 || $size > MAX_BIG || strlen($uuid) < 16) fail(422, 'Envio inválido (máximo 50 MB)');
    foreach (q('SELECT id FROM uploads WHERE finished_at IS NULL AND created_at < NOW() - INTERVAL 2 DAY')->fetchAll() as $old) { @unlink(part($old['id'])); q('DELETE FROM uploads WHERE id=?', [$old['id']]); }
    $row = q('SELECT id,received FROM uploads WHERE user_id=? AND client_uuid=? AND finished_at IS NULL', [$me,$uuid])->fetch();
    if (!$row) { $id = bin2hex(random_bytes(16)); q('INSERT INTO uploads(id,user_id,conversation_id,client_uuid,size) VALUES(?,?,?,?,?)', [$id,$me,$conv,$uuid,$size]); touch(part($id)); $row = ['id'=>$id,'received'=>0]; }
    json_out(['id'=>$row['id'],'received'=>(int)$row['received']]); break;
  case 'upload.status':
    $u = mine((string)($_GET['id'] ?? ''), $me); json_out(['received'=>(int)$u['received'],'size'=>(int)$u['size']]); break;
  case 'upload.chunk':
    $post(); $u = mine((string)($_GET['id'] ?? ''), $me);
    if ((int)($_GET['offset'] ?? -1) !== (int)$u['received']) { json_out(['error'=>'Posição incorrecta','received'=>(int)$u['received']], 409); break; }
    $data = (string) file_get_contents('php://input', false, null, 0, MAX_CHUNK + 1);
    if ($data === '' || strlen($data) > MAX_CHUNK || $u['received'] + strlen($data) > $u['size']) fail(422, 'Parte inválida');
    file_put_contents(part($u['id']), $data, FILE_APPEND | LOCK_EX);
    q('UPDATE uploads SET received=received+? WHERE id=?', [strlen($data),$u['id']]); json_out(['received'=>(int)$u['received'] + strlen($data)]); break;
  case 'upload.finish':
    $post(); $u = mine($body['id'] ?? '', $me); $tmp = part($u['id']);
    if ((int)$u['received'] !== (int)$u['size'] || filesize($tmp) !== (int)$u['size']) fail(409, 'Envio incompleto');
    if (!in_array((new finfo(FILEINFO_MIME_TYPE))->file($tmp), MIMES, true)) { @unlink($tmp); q('DELETE FROM uploads WHERE id=?', [$u['id']]); fail(415, 'Tipo não permitido'); }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp); $name = bin2hex(random_bytes(20)); rename($tmp, "$root/storage/uploads/$name");
    $pdo->beginTransaction();
    q("INSERT INTO messages(conversation_id,sender_id,client_uuid,type) VALUES(?,?,?,'file')", [$u['conversation_id'],$me,$u['client_uuid']]); $mid = (int)$pdo->lastInsertId();
    q('INSERT INTO message_attachments(message_id,path,mime,size) VALUES(?,?,?,?)', [$mid,$name,$mime,$u['size']]); $aid = (int)$pdo->lastInsertId();
    q('UPDATE uploads SET finished_at=NOW() WHERE id=?', [$u['id']]); $pdo->commit();
    json_out(['id'=>$mid,'attachment_id'=>$aid], 201); break;
  default: require __DIR__.'/safety.php';
}
