<?php
require_once __DIR__.'/helpers.php';
require_once __DIR__.'/notify.php';
function q(string $sql, array $p = []): PDOStatement { global $pdo; $s = $pdo->prepare($sql); $s->execute($p); return $s; }
function in(string $k, int $max = 200): string {
  global $body; $v = $body[$k] ?? '';
  if (!is_scalar($v) || trim((string)$v) === '' || strlen((string)$v) > $max) fail(422, "Campo inválido: $k");
  return trim((string)$v);
}
function new_session(int $uid): string {
  global $pdo, $body;
  q('INSERT INTO user_devices(user_id,name,platform) VALUES(?,?,?)', [$uid, mb_substr((string)($body['device'] ?? 'Navegador'),0,80), 'web']);
  $token = bin2hex(random_bytes(32));
  q('INSERT INTO user_sessions(user_id,device_id,token_hash,expires_at) VALUES(?,?,?,DATE_ADD(NOW(), INTERVAL 30 DAY))',
    [$uid, $pdo->lastInsertId(), hash('sha256', $token)]);
  return $token;
}
function member(int $conv, int $uid): void {
  if (!q('SELECT 1 FROM conversation_members WHERE conversation_id=? AND user_id=?', [$conv,$uid])->fetch()) fail(403, 'Sem acesso');
}
function blocked(int $a, int $b): bool {
  return (bool) q('SELECT 1 FROM blocked_users WHERE (user_id=? AND blocked_id=?) OR (user_id=? AND blocked_id=?)', [$a,$b,$b,$a])->fetch();
}

function can_send(int $conv, int $me): void {
  $o = (int) q("SELECT m.user_id FROM conversation_members m JOIN conversations c ON c.id=m.conversation_id WHERE c.id=? AND c.type='private' AND m.user_id<>?", [$conv,$me])->fetchColumn();
  if ($o && blocked($me, $o)) fail(403, 'Não permitido');
}

function group_log(int $g, int $u, string $a): void { q('INSERT INTO group_history(group_id,user_id,action) VALUES(?,?,?)', [$g,$u,$a]); }

try {
  $r = $_GET['r'] ?? '';
  $pdo = db($config['db']);
  if ($r === 'health') {
    $n = (int) q('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()')->fetchColumn();
    $nova = (bool) q("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='otp_verifications'")->fetch();
    json_out(['status'=>$n >= 39 && $nova ? 'ok' : 'incompleto', 'tabelas'=>$n, 'migracao_009'=>$nova]); exit;
  }
  $body = [];
  if ($_SERVER['REQUEST_METHOD'] === 'POST' && !in_array($r, ['files.send','status.file','channels.file','groups.photo','profile.photo','upload.chunk'], true)) {
    if (!str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) fail(415, 'Envie JSON');
    $body = json_decode(file_get_contents('php://input', false, null, 0, 100000), true);
    if (!is_array($body)) fail(400, 'JSON inválido');
  }
  $post = fn() => $_SERVER['REQUEST_METHOD'] === 'POST' || fail(405, 'Use POST');

  require __DIR__.'/session.php';
  require __DIR__.'/email.php';
  require __DIR__.'/otp.php';
  if (str_starts_with($r, 'admin.')) { require __DIR__.'/admin.php'; exit; }
  if ($r === 'register') {
    $post(); if (empty($config['legacy_register'])) fail(403, 'Crie a conta com o seu número de telefone (código por SMS)'); $pass = (string)($body['password'] ?? '');
    if (q("SELECT v FROM system_settings WHERE k='registrations_open'")->fetchColumn() === '0') fail(403, 'Registos temporariamente fechados');
    $ipr = $_SERVER['REMOTE_ADDR'] ?? '';
    if (q("SELECT COUNT(*) FROM security_events WHERE type='register' AND ip=? AND created_at>NOW() - INTERVAL 1 HOUR", [$ipr])->fetchColumn() >= 5) fail(429, 'Demasiados registos deste endereço. Tente mais tarde');
    q("INSERT INTO security_events(type,ip) VALUES('register',?)", [$ipr]);
    if (strlen($pass) < 8) fail(422, 'A palavra-passe precisa de 8 caracteres');
    $tel = phone(in('phone', 25)); $email = email_in();
    if (q('SELECT 1 FROM users WHERE email=?', [$email])->fetch()) fail(409, 'E-mail já registado');
    $user = 'u'.bin2hex(random_bytes(5));
    $pdo->beginTransaction();
    try { q('INSERT INTO users(phone,username,password_hash) VALUES(?,?,?)', [$tel,$user,password_hash($pass, PASSWORD_ARGON2ID)]); }
    catch (PDOException $e) { if ($e->getCode() === '23000') fail(409, 'Telefone já registado'); throw $e; }
    $uid = (int)$pdo->lastInsertId();
    q("INSERT INTO user_profiles(user_id,name) VALUES(?,'')", [$uid]);
    q('INSERT INTO user_settings(user_id) VALUES(?)', [$uid]);
    q('INSERT INTO user_privacy(user_id) VALUES(?)', [$uid]);
    $token = new_session($uid); $pdo->commit();
    try { send_code($uid, 'verify', $email); } catch (Throwable $e) { log_event('error', 'mail', ['detail'=>$e->getMessage()]); }
    json_out(['id'=>$uid,'token'=>$token], 201); exit;
  }
  if ($r === 'login') {
    $post(); $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $fails = q("SELECT COUNT(*) FROM security_events WHERE type='login_fail' AND ip=? AND created_at > NOW() - INTERVAL 15 MINUTE", [$ip])->fetchColumn();
    if ($fails >= 10) fail(429, 'Muitas tentativas. Aguarde 15 minutos');
    $who = strtolower(trim((string)($body['login'] ?? $body['phone'] ?? '')));
    if (str_contains($who, '@')) $u = q("SELECT id,password_hash FROM users WHERE status='active' AND (email=? OR id=(SELECT user_id FROM email_codes WHERE email=? AND purpose='verify' LIMIT 1))", [$who,$who])->fetch();
    else $u = q("SELECT id,password_hash FROM users WHERE phone=? AND status='active'", [phone($who)])->fetch();
    if (!$u || !password_verify((string)($body['password'] ?? ''), $u['password_hash'])) {
      q("INSERT INTO security_events(type,ip) VALUES('login_fail',?)", [$ip]); fail(401, 'Dados incorrectos');
    }
    session_reply((int)$u['id']); exit;
  }

  $tok = $_SERVER['HTTP_X_AUTH_TOKEN'] ?? '';
  if ($tok === '' && !empty($_COOKIE['mz_session'])) { $tok = (string)$_COOKIE['mz_session']; check_csrf('mz_csrf'); }
  $hash = hash('sha256', $tok);
  $me = (int) q("SELECT s.user_id FROM user_sessions s JOIN users u ON u.id=s.user_id WHERE s.token_hash=? AND s.expires_at>NOW() AND u.status='active'", [$hash])->fetchColumn();
  if (!$me) fail(401, 'Sessão inválida');
  if (($config['require_email_verification'] ?? true) && !in_array($r, ['me','logout','email.set','email.verify','email.resend'], true)
      && !q('SELECT COALESCE(email_verified_at, phone_verified_at) FROM users WHERE id=?', [$me])->fetchColumn()) fail(403, 'Verifique o seu número primeiro');

  switch ($r) {
    case 'logout': $post(); q('DELETE FROM user_sessions WHERE token_hash=?', [$hash]); clear_session_cookies(); json_out(['ok'=>true]); break;
    case 'me': json_out(q('SELECT u.id,u.username,u.phone,(u.email_verified_at IS NOT NULL) email_verified,(u.phone_verified_at IS NOT NULL) phone_verified,p.name,p.about,(p.photo_path IS NOT NULL) has_photo FROM users u JOIN user_profiles p ON p.user_id=u.id WHERE u.id=?', [$me])->fetch()); break;
    case 'users.find':
      $t = strtolower(trim((string)($_GET['q'] ?? '')));
      json_out(q("SELECT u.id,u.username,p.name FROM users u JOIN user_profiles p ON p.user_id=u.id WHERE (u.username=? OR u.phone=?) AND u.status='active'", [$t,$t])->fetchAll()); break;
    case 'contacts':
      json_out(q('SELECT u.id,u.username,p.name FROM contacts c JOIN users u ON u.id=c.contact_id JOIN user_profiles p ON p.user_id=u.id WHERE c.user_id=?', [$me])->fetchAll()); break;
    case 'contacts.add': case 'conversations.open':
      $post(); $other = (int) in('user_id', 20);
      if ($other === $me || !q("SELECT 1 FROM users WHERE id=? AND status='active'", [$other])->fetch()) fail(404, 'Utilizador não encontrado');
      if (blocked($me, $other)) fail(403, 'Não permitido');
      if ($r === 'contacts.add') { q('INSERT IGNORE INTO contacts(user_id,contact_id) VALUES(?,?)', [$me,$other]); json_out(['ok'=>true]); break; }
      $id = q("SELECT c.id FROM conversations c JOIN conversation_members a ON a.conversation_id=c.id AND a.user_id=? JOIN conversation_members b ON b.conversation_id=c.id AND b.user_id=? WHERE c.type='private'", [$me,$other])->fetchColumn();
      if (!$id) {
        $pdo->beginTransaction(); q("INSERT INTO conversations(type) VALUES('private')"); $id = $pdo->lastInsertId();
        q('INSERT INTO conversation_members(conversation_id,user_id) VALUES(?,?),(?,?)', [$id,$me,$id,$other]); $pdo->commit();
      }
      json_out(['conversation_id'=>(int)$id]); break;
    case 'conversations':
      json_out(q("SELECT m.conversation_id,u.id user_id,p.name,m.archived,m.favorite,m.muted_until,(SELECT IF(x.view_once,'🔒 Visualização única',IF(x.type='file','📎 Ficheiro',IF(x.type='e2e','🔒 Mensagem cifrada',x.ciphertext))) FROM messages x WHERE x.conversation_id=m.conversation_id AND x.deleted_at IS NULL ORDER BY x.id DESC LIMIT 1) last_text FROM conversation_members m JOIN conversation_members o ON o.conversation_id=m.conversation_id AND o.user_id<>m.user_id JOIN users u ON u.id=o.user_id JOIN user_profiles p ON p.user_id=u.id WHERE m.user_id=?", [$me])->fetchAll()); break;
    case 'messages.send':
      $post(); $conv = (int) in('conversation_id', 20); member($conv, $me);
      can_send($conv, $me);
      if (q('SELECT COUNT(*) FROM messages WHERE sender_id=? AND created_at>NOW() - INTERVAL 1 MINUTE', [$me])->fetchColumn() >= 60) fail(429, 'Está a enviar mensagens depressa demais');
      $uuid = in('client_uuid', 36); $text = in('content', 20000);
      $enc = !empty($body['enc']); if ($enc && !q("SELECT 1 FROM conversations WHERE id=? AND type='private'", [$conv])->fetch()) fail(422, 'Cifra só em conversas privadas');
      $reply = (int)($body['reply_to'] ?? 0) ?: null; $ttl = max(0, min(604800, (int)($body['ttl'] ?? 0)));
      if ($reply && !q('SELECT 1 FROM messages WHERE id=? AND conversation_id=?', [$reply,$conv])->fetch()) fail(422, 'Resposta inválida');
      try { q("INSERT INTO messages(conversation_id,sender_id,client_uuid,type,ciphertext,reply_to,expires_at) VALUES(?,?,?,?,?,?,IF(?>0, DATE_ADD(NOW(), INTERVAL ? SECOND), NULL))", [$conv,$me,$uuid,$enc ? 'e2e' : 'text',$text,$reply,$ttl,$ttl]); $id = $pdo->lastInsertId();
        q("INSERT INTO notifications(user_id,type,data) SELECT user_id,'message',? FROM conversation_members WHERE conversation_id=? AND user_id<>?", [json_encode(['conversation_id'=>$conv]),$conv,$me]); push_conversation($conv,$me); }
      catch (PDOException $e) {
        if ($e->getCode() !== '23000') throw $e;
        $id = q('SELECT id FROM messages WHERE client_uuid=? AND sender_id=? AND conversation_id=?', [$uuid,$me,$conv])->fetchColumn();
        if (!$id) fail(409, 'client_uuid repetido');
      }
      if (!empty($body['view_once'])) q('UPDATE messages SET view_once=1 WHERE id=? AND sender_id=?', [$id,$me]);
      json_out(['id'=>(int)$id], 201); break;
    case 'messages':
      $conv = (int)($_GET['conversation_id'] ?? 0); member($conv, $me); $after = (int)($_GET['after'] ?? 0);
      $rows = q("SELECT m.id,m.sender_id,(SELECT name FROM user_profiles up WHERE up.user_id=m.sender_id) sender_name,m.type,m.reply_to,IF(m.view_once,NULL,m.ciphertext) content,m.view_once,(SELECT GROUP_CONCAT(emoji SEPARATOR ' ') FROM message_reactions mr WHERE mr.message_id=m.id) reactions,m.created_at,a.id attachment_id,a.mime attachment_mime,(SELECT COUNT(delivered_at) FROM message_receipts x WHERE x.message_id=m.id) delivered_count,(SELECT COUNT(read_at) FROM message_receipts y WHERE y.message_id=m.id) read_count FROM messages m JOIN conversation_members c ON c.conversation_id=m.conversation_id AND c.user_id=? LEFT JOIN message_attachments a ON a.message_id=m.id WHERE m.conversation_id=? AND m.id>? AND m.deleted_at IS NULL AND m.created_at>=c.created_at AND (m.expires_at IS NULL OR m.expires_at>NOW()) ORDER BY m.id LIMIT 100", [$me,$conv,$after])->fetchAll();
      foreach ($rows as $m) if ((int)$m['sender_id'] !== $me) q('INSERT IGNORE INTO message_receipts(message_id,user_id,delivered_at) VALUES(?,?,NOW())', [$m['id'],$me]);
      json_out($rows); break;
    case 'messages.read':
      $post(); $conv = (int) in('conversation_id', 20); member($conv, $me);
      if (q('SELECT read_receipts FROM user_privacy WHERE user_id=?', [$me])->fetchColumn())
        q('UPDATE message_receipts r JOIN messages m ON m.id=r.message_id SET r.read_at=NOW() WHERE m.conversation_id=? AND r.user_id=? AND r.read_at IS NULL', [$conv,$me]);
      json_out(['ok'=>true]); break;
    default: require __DIR__.'/extra.php';
  }
} catch (ApiError $e) {
  json_out(['error'=>$e->getMessage()], $e->getCode());
} catch (Throwable $e) {
  log_event('error', 'api', ['detail'=>$e->getMessage()]);
  $c = $e instanceof PDOException ? (string)$e->getCode() : '';
  $msg = in_array($c, ['42S02', '42S22'], true) ? 'A base de dados precisa de ser actualizada: execute database\\install.php'
    : (in_array($c, ['2002', '1045', '1049'], true) ? 'Não foi possível ligar à base de dados. Confirme que o MySQL está ligado e o config.php.' : 'Erro interno');
  json_out(['error'=>$msg], 500);
}
