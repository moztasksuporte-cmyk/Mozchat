<?php
require_once __DIR__.'/mail.php';
function send_code(int $uid, string $purpose, string $email): void {
  $recent = q("SELECT COUNT(*) FROM security_events WHERE user_id=? AND type='email_code' AND created_at>NOW() - INTERVAL 15 MINUTE", [$uid])->fetchColumn();
  if ($recent >= 3) return;
  q("INSERT INTO security_events(user_id,type) VALUES(?,'email_code')", [$uid]);
  $code = (string) random_int(100000, 999999);
  q('REPLACE INTO email_codes(user_id,purpose,email,code_hash,expires_at) VALUES(?,?,?,?,DATE_ADD(NOW(), INTERVAL 15 MINUTE))', [$uid,$purpose,$email,hash('sha256',$code)]);
  send_mail($email, 'MozChat: o seu código', "O seu código é $code. Expira em 15 minutos. Se não o pediu, ignore esta mensagem.");
}
function check_code(int $uid, string $purpose, string $code): string {
  $st = q('UPDATE email_codes SET attempts=attempts+1 WHERE user_id=? AND purpose=? AND attempts<5 AND expires_at>NOW()', [$uid,$purpose]);
  $row = $st->rowCount() ? q('SELECT email,code_hash FROM email_codes WHERE user_id=? AND purpose=?', [$uid,$purpose])->fetch() : null;
  if (!$row || !hash_equals($row['code_hash'], hash('sha256',$code))) fail(422, 'Código inválido ou expirado');
  q('DELETE FROM email_codes WHERE user_id=? AND purpose=?', [$uid,$purpose]);
  return $row['email'];
}
function email_in(): string {
  $e = strtolower(in('email', 190)); return filter_var($e, FILTER_VALIDATE_EMAIL) ? $e : fail(422, 'E-mail inválido');
}
if ($r === 'recover.request' || $r === 'recover.reset') {
  $post(); $email = email_in();
  $uid = (int) q("SELECT id FROM users WHERE email=? AND email_verified_at IS NOT NULL AND status='active'", [$email])->fetchColumn();
  if ($r === 'recover.request') {
    try { if ($uid) send_code($uid, 'reset', $email); } catch (RuntimeException $e) { log_event('error', 'mail', ['detail'=>$e->getMessage()]); }
    json_out(['ok'=>true]); exit;
  }
  $new = (string)($body['password'] ?? ''); if (strlen($new) < 8) fail(422, 'A palavra-passe precisa de 8 caracteres');
  if (!$uid) fail(422, 'Código inválido ou expirado');
  check_code($uid, 'reset', in('code', 6));
  q('UPDATE users SET password_hash=? WHERE id=?', [password_hash($new, PASSWORD_ARGON2ID),$uid]);
  q('DELETE FROM user_sessions WHERE user_id=?', [$uid]); json_out(['ok'=>true]); exit;
}
