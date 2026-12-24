<?php
// Notificações push (Firebase) e TURN: contas gratuitas, ver README secção 17
switch ($r) {
  case 'profile.photo':
    $post(); require_once __DIR__.'/upload.php';
    q('UPDATE user_profiles SET photo_path=? WHERE user_id=?', [store_upload(['image/jpeg','image/png','image/webp']),$me]); json_out(['ok'=>true]); break;
  case 'photo':
    $p = q("SELECT p.photo_path FROM user_profiles p JOIN users u ON u.id=p.user_id WHERE p.user_id=? AND u.status='active'", [(int)($_GET['user_id'] ?? 0)])->fetchColumn() ?: fail(404, 'Sem foto');
    $file = "$root/storage/uploads/".basename($p);
    header('Content-Type: '.(new finfo(FILEINFO_MIME_TYPE))->file($file)); header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, max-age=300'); readfile($file); break;
  case 'push.register':
    $post(); $dev = (int) q('SELECT device_id FROM user_sessions WHERE token_hash=?', [$hash])->fetchColumn();
    q('DELETE FROM push_subscriptions WHERE endpoint=?', [in('token',4096)]);
    q('INSERT INTO push_subscriptions(user_id,device_id,endpoint) VALUES(?,?,?)', [$me,$dev,in('token',4096)]); json_out(['ok'=>true]); break;
  case 'rtc.config':
    $t = $config['turn'] ?? null;
    json_out(['iceServers'=>array_values(array_filter([['urls'=>'stun:stun.l.google.com:19302'], $t ? ['urls'=>$t['urls'],'username'=>$t['username'],'credential'=>$t['credential']] : null]))]); break;
  default: require __DIR__.'/uploads.php';
}
