<?php
// Verificação manual de números por código OTP. NÃO envia SMS: o administrador consulta, aprova e partilha o código.
// Código de 6 dígitos, validade de 10 minutos, uso único, 5 tentativas. Guardado só como hash e, para o administrador, cifrado.
function otp_key(): string {
  global $config, $root;
  if (!empty($config['otp_secret'])) return hash('sha256', (string)$config['otp_secret'], true);
  $f = "$root/storage/otp.key";
  if (!is_file($f)) { file_put_contents($f, bin2hex(random_bytes(32))); @chmod($f, 0600); }
  return hash('sha256', trim((string) file_get_contents($f)), true);
}
function vlog(?int $vid, string $phone, string $action, ?int $admin = null): void {
  q('INSERT INTO verification_logs(verification_id,phone,action,admin_id,ip) VALUES(?,?,?,?,?)', [$vid, $phone, $action, $admin, $_SERVER['REMOTE_ADDR'] ?? null]);
}
function otp_cleanup(): void {
  q("UPDATE otp_verifications SET code_enc=NULL WHERE code_enc IS NOT NULL AND (expires_at<NOW() OR used_at IS NOT NULL OR superseded=1 OR decision='rejected')");
  q('DELETE FROM otp_verifications WHERE created_at < NOW() - INTERVAL 30 DAY');
  q('DELETE FROM verification_logs WHERE created_at < NOW() - INTERVAL 365 DAY');
  q('DELETE FROM user_sessions WHERE expires_at < NOW()');
}
function otp_issue(string $tel, string $client, string $decision, ?int $admin): array {
  global $pdo; $key = otp_key(); $code = otp_new_code();
  q('UPDATE otp_verifications SET superseded=1 WHERE phone=? AND used_at IS NULL', [$tel]);
  $uid = q('SELECT id FROM users WHERE phone=?', [$tel])->fetchColumn() ?: null;
  q('INSERT INTO otp_verifications(user_id,phone,code_hash,code_enc,client,decision,decided_by,ip,expires_at) VALUES(?,?,?,?,?,?,?,?,DATE_ADD(NOW(), INTERVAL 10 MINUTE))',
    [$uid, $tel, otp_hash($key, $tel, $code), otp_seal($key, $code), $client, $decision, $decision === 'approved' ? $admin : null, $_SERVER['REMOTE_ADDR'] ?? null]);
  $id = (int)$pdo->lastInsertId();
  if ($decision === 'approved') q('UPDATE otp_verifications SET decided_at=NOW() WHERE id=?', [$id]);
  return [$id, $code];
}
function otp_consume(string $tel, string $code): int {
  $c = q('SELECT id,code_hash,attempts,decision,(expires_at>NOW()) valid FROM otp_verifications WHERE phone=? AND used_at IS NULL AND superseded=0 ORDER BY id DESC LIMIT 1', [$tel])->fetch();
  if (!$c || !$c['valid']) fail(422, 'Código expirado. Peça um novo');
  if ($c['decision'] === 'rejected') fail(403, 'Este pedido foi recusado. Contacte o suporte');
  if ($c['decision'] !== 'approved') fail(422, 'O código ainda não foi enviado. Aguarde');
  if ((int)$c['attempts'] >= 5) fail(429, 'Demasiadas tentativas. Peça um novo código');
  q('UPDATE otp_verifications SET attempts=attempts+1 WHERE id=?', [$c['id']]);
  if (!hash_equals($c['code_hash'], otp_hash(otp_key(), $tel, $code))) {
    vlog((int)$c['id'], $tel, 'failed'); $left = 4 - (int)$c['attempts'];
    if ($left <= 0) { vlog((int)$c['id'], $tel, 'blocked'); fail(429, 'Demasiadas tentativas. Peça um novo código'); }
    fail(422, "Código incorrecto. Tentativas restantes: $left");
  }
  if (!q('UPDATE otp_verifications SET used_at=NOW(), code_enc=NULL WHERE id=? AND used_at IS NULL', [$c['id']])->rowCount()) fail(409, 'Código já utilizado');
  return (int)$c['id'];
}
// Acções sensíveis: palavra-passe (contas antigas) ou um código novo aprovado (contas criadas por código, sem palavra-passe)
function reauth(int $uid): void {
  global $body; $u = q('SELECT password_hash,password_set,phone FROM users WHERE id=?', [$uid])->fetch();
  if ((int)$u['password_set'] === 1) { if (!password_verify((string)($body['password'] ?? ''), $u['password_hash'])) fail(403, 'Palavra-passe incorrecta'); return; }
  otp_consume($u['phone'], (string)($body['code'] ?? ''));
}
function otp_notify_admins(string $tel): void {
  try {
    foreach (q("SELECT DISTINCT a.email FROM admins a JOIN admin_permissions p ON p.role_id=a.role_id WHERE p.permission='otp.view' LIMIT 5")->fetchAll(PDO::FETCH_COLUMN) as $to) {
      try { send_mail($to, 'MozChat: novo pedido de verificação', "Novo pedido de verificação de conta.\nNúmero: $tel\nData: ".date('d/m/Y H:i')."\nValidade: 10 minutos\n\nAbra o painel de administração, em Verificação de contas, para aprovar e partilhar o código."); }
      catch (Throwable $e) { log_event('error', 'mail', ['detail'=>$e->getMessage()]); }
    }
  } catch (Throwable $e) { log_event('error', 'otp_notify', ['detail'=>$e->getMessage()]); }
}

if ($r === 'otp.request') {
  $post(); $tel = phone(in('phone', 25)); $client = in_array($body['client'] ?? '', ['android','web'], true) ? $body['client'] : 'web'; $ip = $_SERVER['REMOTE_ADDR'] ?? '';
  otp_cleanup();
  if (q("SELECT COUNT(*) FROM security_events WHERE type='otp_request' AND ip=? AND created_at>NOW() - INTERVAL 1 HOUR", [$ip])->fetchColumn() >= 15) fail(429, 'Demasiados pedidos deste aparelho. Tente mais tarde');
  if (q('SELECT COUNT(*) FROM otp_verifications WHERE phone=? AND attempts>=5 AND created_at>NOW() - INTERVAL 30 MINUTE', [$tel])->fetchColumn() >= 2) fail(429, 'Número bloqueado temporariamente. Tente dentro de 30 minutos');
  $last = q('SELECT TIMESTAMPDIFF(SECOND, created_at, NOW()) FROM otp_verifications WHERE phone=? ORDER BY id DESC LIMIT 1', [$tel])->fetchColumn();
  if ($last !== false && (int)$last < 60) { json_out(['error'=>'Aguarde antes de pedir outro código','resend_in'=>60 - (int)$last], 429); exit; }
  if (q('SELECT COUNT(*) FROM otp_verifications WHERE phone=? AND created_at>NOW() - INTERVAL 1 HOUR', [$tel])->fetchColumn() >= 4) fail(429, 'Limite de códigos atingido. Tente dentro de 1 hora');
  q("INSERT INTO security_events(type,ip) VALUES('otp_request',?)", [$ip]);
  [$vid] = otp_issue($tel, $client, 'pending', null); vlog($vid, $tel, 'requested');
  respond_early(['ok'=>true,'phone'=>$tel,'expires_in'=>600,'resend_in'=>60,'retriever'=>$client === 'android' && !empty($config['sms_app_hash'])]);
  set_time_limit(60); otp_notify_admins($tel); exit;
}
if ($r === 'otp.verify') {
  $post(); $tel = phone(in('phone', 25)); $code = in('code', 6); $ip = $_SERVER['REMOTE_ADDR'] ?? '';
  if (!preg_match('/^\d{6}$/', $code)) fail(422, 'O código tem 6 dígitos');
  if (q("SELECT COUNT(*) FROM security_events WHERE type='otp_verify' AND ip=? AND created_at>NOW() - INTERVAL 1 HOUR", [$ip])->fetchColumn() >= 40) fail(429, 'Demasiadas tentativas. Tente mais tarde');
  q("INSERT INTO security_events(type,ip) VALUES('otp_verify',?)", [$ip]);
  $vid = otp_consume($tel, $code);
  $u = q('SELECT id,status FROM users WHERE phone=?', [$tel])->fetch(); $new = false;
  if ($u && $u['status'] !== 'active') fail(403, 'Conta indisponível');
  if ($u) { $uid = (int)$u['id']; q('UPDATE users SET phone_verified_at=COALESCE(phone_verified_at,NOW()) WHERE id=?', [$uid]); }
  else {
    if (q("SELECT v FROM system_settings WHERE k='registrations_open'")->fetchColumn() === '0') fail(403, 'Registos temporariamente fechados');
    $pdo->beginTransaction();
    try {
      q('INSERT INTO users(phone,username,password_hash,password_set,phone_verified_at) VALUES(?,?,?,0,NOW())', [$tel, 'u'.bin2hex(random_bytes(5)), password_hash(bin2hex(random_bytes(24)), PASSWORD_ARGON2ID)]);
      $uid = (int)$pdo->lastInsertId(); $new = true;
      q("INSERT INTO user_profiles(user_id,name) VALUES(?,'')", [$uid]); q('INSERT INTO user_settings(user_id) VALUES(?)', [$uid]); q('INSERT INTO user_privacy(user_id) VALUES(?)', [$uid]);
      $pdo->commit();
    } catch (PDOException $e) {
      $pdo->rollBack(); if ($e->getCode() !== '23000') throw $e;   // número já existe (pedido em simultâneo): usa a conta existente
      $uid = (int) q('SELECT id FROM users WHERE phone=?', [$tel])->fetchColumn(); $new = false;
    }
  }
  q('UPDATE otp_verifications SET user_id=? WHERE id=?', [$uid, $vid]); vlog($vid, $tel, $new ? 'registered' : 'verified');
  session_reply($uid, ['new'=>$new]); exit;
}
