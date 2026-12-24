<?php
switch ($r) {
  case 'privacy':
    json_out(q('SELECT read_receipts FROM user_privacy WHERE user_id=?', [$me])->fetch()); break;
  case 'privacy.update':
    $post(); q('UPDATE user_privacy SET read_receipts=? WHERE user_id=?', [empty($body['read_receipts'])?0:1,$me]); json_out(['ok'=>true]); break;
  case 'password.change':
    $post(); $new = (string)($body['new'] ?? '');
    if (strlen($new) < 8) fail(422, 'A nova palavra-passe precisa de 8 caracteres');
    if (!password_verify((string)($body['old'] ?? ''), q('SELECT password_hash FROM users WHERE id=?', [$me])->fetchColumn())) fail(403, 'Palavra-passe actual incorrecta');
    q('UPDATE users SET password_hash=? WHERE id=?', [password_hash($new, PASSWORD_ARGON2ID),$me]);
    q('DELETE FROM user_sessions WHERE user_id=? AND token_hash<>?', [$me,$hash]); json_out(['ok'=>true]); break;
  case 'email.set': case 'phone.change':
    $post(); reauth($me);
    if ($r === 'email.set') {
      $email = email_in(); if (q('SELECT 1 FROM users WHERE email=? AND id<>?', [$email,$me])->fetch()) fail(409, 'E-mail indisponível');
      send_code($me, 'verify', $email);
    } else {
      try { q('UPDATE users SET phone=?, phone_verified_at=NULL WHERE id=?', [phone(in('phone',25)),$me]); }
      catch (PDOException $e) { if ($e->getCode() === '23000') fail(409, 'Número já registado'); throw $e; }
    }
    json_out(['ok'=>true]); break;
  case 'email.resend':
    $post(); $e = q("SELECT email FROM email_codes WHERE user_id=? AND purpose='verify'", [$me])->fetchColumn() ?: fail(404, 'Sem e-mail por verificar');
    send_code($me, 'verify', $e); json_out(['ok'=>true]); break;
  case 'email.verify':
    $post(); $email = check_code($me, 'verify', in('code',6));
    q('UPDATE users SET email=?, email_verified_at=NOW() WHERE id=?', [$email,$me]); json_out(['ok'=>true]); break;
  default: require __DIR__.'/media.php';
}
