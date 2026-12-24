<?php
// Chaves públicas (cifra), cópia de chaves e denúncias de utilizadores
switch ($r) {
  case 'keys.publish':
    $post(); $k = base64_decode(in('public_key', 200), true); if ($k === false || strlen($k) !== 65 || $k[0] !== "\x04") fail(422, 'Chave inválida');
    if (!q('INSERT IGNORE INTO encryption_identities(user_id,public_key) VALUES(?,?)', [$me,$k])->rowCount()) fail(409, 'Já existe uma chave');
    json_out(['ok'=>true], 201); break;
  case 'keys.get':
    $k = q('SELECT e.public_key FROM encryption_identities e JOIN users u ON u.id=e.user_id WHERE e.user_id=? AND u.status="active"', [(int)($_GET['user_id'] ?? 0)])->fetchColumn();
    json_out(['public_key'=>$k === false ? null : base64_encode($k)]); break;
  case 'keys.reset':
    $post(); reauth($me);
    q('DELETE FROM encryption_identities WHERE user_id=?', [$me]); q('DELETE FROM key_backups WHERE user_id=?', [$me]); json_out(['ok'=>true]); break;
  case 'keys.backup.put':
    $post(); q('REPLACE INTO key_backups(user_id,`blob`) VALUES(?,?)', [$me,in('blob',8000)]); json_out(['ok'=>true]); break;
  case 'keys.backup.get':
    json_out(['blob'=>q('SELECT `blob` FROM key_backups WHERE user_id=?', [$me])->fetchColumn() ?: null]); break;
  case 'users.report':
    $post(); $t = $num('user_id'); if ($t === $me) fail(422, 'Inválido');
    q('INSERT IGNORE INTO user_reports(reporter_id,target_id,reason) SELECT ?,id,? FROM users WHERE id=?', [$me,in('reason',500),$t]); json_out(['ok'=>true]); break;
  default: fail(404, 'Rota não encontrada');
}
