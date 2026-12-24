<?php
require_once __DIR__.'/upload.php';
switch ($r) {
  case 'status.file':
    $post(); $path = store_upload(array_slice(MIMES, 0, 8));
    q("INSERT INTO statuses(user_id,type,path,expires_at) VALUES(?,'file',?,DATE_ADD(NOW(), INTERVAL 24 HOUR))", [$me,$path]); json_out(['id'=>(int)$pdo->lastInsertId()], 201); break;
  case 'channels.file':
    $post(); $id = (int)($_POST['id'] ?? 0); if (my_role('channel_members','channel_id',$id,$me) !== 'admin') fail(403, 'Só administradores');
    q('INSERT INTO channel_posts(channel_id,author_id,path) VALUES(?,?,?)', [$id,$me,store_upload(MIMES)]); json_out(['id'=>(int)$pdo->lastInsertId()], 201); break;
  case 'media':
    $id = (int)($_GET['id'] ?? 0);
    $path = ($_GET['kind'] ?? '') === 'status'
      ? q('SELECT s.path FROM statuses s WHERE s.id=? AND s.expires_at>NOW() AND (s.user_id=? OR (EXISTS(SELECT 1 FROM contacts c WHERE c.user_id=s.user_id AND c.contact_id=?) AND NOT EXISTS(SELECT 1 FROM blocked_users b WHERE (b.user_id=s.user_id AND b.blocked_id=?) OR (b.user_id=? AND b.blocked_id=s.user_id))))', [$id,$me,$me,$me,$me])->fetchColumn()
      : q('SELECT p.path FROM channel_posts p JOIN channels c ON c.id=p.channel_id WHERE p.id=? AND (c.is_public=1 OR EXISTS(SELECT 1 FROM channel_members m WHERE m.channel_id=c.id AND m.user_id=?))', [$id,$me])->fetchColumn();
    if (!$path) fail(404, 'Ficheiro não encontrado');
    $file = "$root/storage/uploads/".basename($path);
    header('Content-Type: '.(new finfo(FILEINFO_MIME_TYPE))->file($file)); header('Content-Disposition: attachment'); header('X-Content-Type-Options: nosniff'); readfile($file); break;
  default: require __DIR__.'/final.php';
}
