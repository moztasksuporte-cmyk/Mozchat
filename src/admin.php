<?php
// Painel administrativo. Nunca expõe o conteúdo das mensagens.
function audit(int $a, string $action, string $target = ''): void { q('INSERT INTO audit_logs(admin_id,action,target,ip) VALUES(?,?,?,?)', [$a,$action,$target,$_SERVER['REMOTE_ADDR'] ?? '']); }
if ($r === 'admin.login') {
  $post(); $ip = $_SERVER['REMOTE_ADDR'] ?? '';
  if (q("SELECT COUNT(*) FROM security_events WHERE type='admin_fail' AND ip=? AND created_at>NOW() - INTERVAL 15 MINUTE", [$ip])->fetchColumn() >= 5) fail(429, 'Muitas tentativas');
  $a = q('SELECT id,password_hash FROM admins WHERE email=?', [strtolower(in('email',190))])->fetch();
  if (!$a || !password_verify((string)($body['password'] ?? ''), $a['password_hash'])) { q("INSERT INTO security_events(type,ip) VALUES('admin_fail',?)", [$ip]); fail(401, 'Dados incorrectos'); }
  $t = bin2hex(random_bytes(32)); q('INSERT INTO admin_sessions VALUES(?,?,DATE_ADD(NOW(), INTERVAL 8 HOUR))', [hash('sha256',$t),$a['id']]); audit((int)$a['id'], 'login');
  if (!empty($body['web'])) { put_cookie('mz_admin', $t, 8 * 3600, true); put_cookie('mz_acsrf', bin2hex(random_bytes(16)), 8 * 3600, false); json_out(['cookie'=>true]); } else json_out(['token'=>$t]);
  return;
}
$at = $_SERVER['HTTP_X_ADMIN_TOKEN'] ?? '';
if ($at === '' && !empty($_COOKIE['mz_admin'])) { $at = (string)$_COOKIE['mz_admin']; check_csrf('mz_acsrf'); }
$ah = hash('sha256', $at);
$adm = q('SELECT a.id,a.email,a.role_id FROM admin_sessions s JOIN admins a ON a.id=s.admin_id WHERE s.token_hash=? AND s.expires_at>NOW()', [$ah])->fetch() ?: fail(401, 'Sessão de administrador inválida');
$aid = (int)$adm['id'];
$need = function (string $p) use ($adm) { if (!q('SELECT 1 FROM admin_permissions WHERE role_id=? AND permission=?', [$adm['role_id'],$p])->fetch()) fail(403, 'Sem permissão'); };
switch ($r) {
  case 'admin.me':
    json_out(['email'=>$adm['email'],'permissions'=>q('SELECT permission FROM admin_permissions WHERE role_id=?', [$adm['role_id']])->fetchAll(PDO::FETCH_COLUMN)]); break;
  case 'admin.logout': q('DELETE FROM admin_sessions WHERE token_hash=?', [$ah]); put_cookie('mz_admin', '', 0, true); put_cookie('mz_acsrf', '', 0, false); json_out(['ok'=>true]); break;
  case 'admin.stats': $need('stats.view');
    json_out(['Utilizadores'=>q('SELECT COUNT(*) FROM users')->fetchColumn(), 'Novos (7 dias)'=>q('SELECT COUNT(*) FROM users WHERE created_at>NOW() - INTERVAL 7 DAY')->fetchColumn(),
      'Suspensos'=>q("SELECT COUNT(*) FROM users WHERE status='suspended'")->fetchColumn(), 'Mensagens (24 h, só contagem)'=>q('SELECT COUNT(*) FROM messages WHERE created_at>NOW() - INTERVAL 1 DAY')->fetchColumn(),
      'Grupos'=>q('SELECT COUNT(*) FROM `groups`')->fetchColumn(), 'Canais'=>q('SELECT COUNT(*) FROM channels')->fetchColumn(),
      'Denúncias abertas'=>q("SELECT (SELECT COUNT(*) FROM user_reports WHERE status='open')+(SELECT COUNT(*) FROM reports)")->fetchColumn(),
      'Utilizadores com 3+ denúncias'=>q("SELECT COUNT(*) FROM (SELECT target_id FROM user_reports WHERE status='open' GROUP BY target_id HAVING COUNT(*)>=3) x")->fetchColumn()]); break;
  case 'admin.users': $need('users.view'); $t = '%'.addcslashes(trim((string)($_GET['q'] ?? '')), '%_\\').'%';
    json_out(q('SELECT u.id,u.email,u.username,p.name,u.status,u.created_at FROM users u JOIN user_profiles p ON p.user_id=u.id WHERE u.email LIKE ? OR u.username LIKE ? OR p.name LIKE ? ORDER BY u.id DESC LIMIT 100', [$t,$t,$t])->fetchAll()); break;
  case 'admin.user.status': $need('users.suspend'); $post(); $st = in('status',10); if (!in_array($st, ['active','suspended'], true)) fail(422, 'Estado inválido'); $uid = (int) in('id',20);
    q("UPDATE users SET status=? WHERE id=? AND status<>'deleted'", [$st,$uid]); if ($st === 'suspended') q('DELETE FROM user_sessions WHERE user_id=?', [$uid]);
    audit($aid, "user.$st", (string)$uid); json_out(['ok'=>true]); break;
  case 'admin.reports': $need('reports.view');
    json_out(['utilizadores'=>q("SELECT id,reporter_id,target_id,reason,created_at FROM user_reports WHERE status='open' ORDER BY id DESC LIMIT 100")->fetchAll(),
      'canais'=>q('SELECT id,reporter_id,channel_id,reason,created_at FROM reports ORDER BY id DESC LIMIT 100')->fetchAll()]); break;
  case 'admin.report.resolve': $need('reports.view'); $post(); $id = (int) in('id',20);
    if (($body['kind'] ?? '') === 'canal') q('DELETE FROM reports WHERE id=?', [$id]); else q("UPDATE user_reports SET status='done' WHERE id=?", [$id]);
    audit($aid, 'report.resolve', (string)$id); json_out(['ok'=>true]); break;
  case 'admin.admins': $need('admins.manage'); json_out(q('SELECT a.id,a.email,r.name role,a.created_at FROM admins a JOIN admin_roles r ON r.id=a.role_id')->fetchAll()); break;
  case 'admin.admin.create': $need('admins.manage'); $post(); $pw = (string)($body['password'] ?? '');
    if (strlen($pw) < 12) fail(422, 'Palavra-passe: mínimo 12 caracteres'); $email = strtolower(in('email',190)); if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail(422, 'E-mail inválido');
    $role = q('SELECT id FROM admin_roles WHERE name=?', [in('role',20)])->fetchColumn() ?: fail(422, 'Função inválida');
    try { q('INSERT INTO admins(email,password_hash,role_id) VALUES(?,?,?)', [$email,password_hash($pw, PASSWORD_ARGON2ID),$role]); } catch (PDOException $e) { fail(409, 'E-mail já existe'); }
    audit($aid, 'admin.create', $email); json_out(['ok'=>true], 201); break;
  case 'admin.admin.delete': $need('admins.manage'); $post(); $id = (int) in('id',20); if ($id === $aid) fail(422, 'Não pode apagar a própria conta');
    q('DELETE FROM admins WHERE id=?', [$id]); audit($aid, 'admin.delete', (string)$id); json_out(['ok'=>true]); break;
  case 'admin.settings': $need('settings.manage'); json_out(q('SELECT k,v FROM system_settings')->fetchAll(PDO::FETCH_KEY_PAIR)); break;
  case 'admin.settings.set': $need('settings.manage'); $post(); $k = in('k',60); if ($k !== 'registrations_open') fail(422, 'Definição desconhecida');
    q('REPLACE INTO system_settings(k,v) VALUES(?,?)', [$k, in('v',1) === '0' ? '0' : '1']); audit($aid, "settings.$k", (string)$body['v']); json_out(['ok'=>true]); break;
  case 'admin.otp': $need('otp.view');
    json_out(q("SELECT o.id,o.phone,o.created_at,CASE WHEN o.used_at IS NOT NULL THEN 'usado' WHEN o.superseded=1 THEN 'substituído' WHEN o.decision='rejected' THEN 'rejeitado' WHEN o.attempts>=5 THEN 'bloqueado' WHEN o.expires_at<NOW() THEN 'expirado' WHEN o.decision='approved' THEN 'aprovado' ELSE 'pendente' END estado,IF(EXISTS(SELECT 1 FROM users u WHERE u.phone=o.phone),'existente','nova') conta,o.expires_at,GREATEST(0,TIMESTAMPDIFF(SECOND,NOW(),o.expires_at)) segundos_restantes,o.attempts FROM otp_verifications o ORDER BY o.id DESC LIMIT 100")->fetchAll()); break;
  case 'admin.otp.history': $need('otp.view');
    json_out(q('SELECT l.created_at,l.phone,l.action,a.email administrador,l.ip FROM verification_logs l LEFT JOIN admins a ON a.id=l.admin_id ORDER BY l.id DESC LIMIT 200')->fetchAll()); break;
  case 'admin.otp.approve': case 'admin.otp.code': $need('otp.share'); $post(); $id = (int) in('id',20);
    $c = q("SELECT phone,code_enc,client,decision FROM otp_verifications WHERE id=? AND used_at IS NULL AND superseded=0 AND attempts<5 AND expires_at>NOW() AND decision<>'rejected' AND code_enc IS NOT NULL", [$id])->fetch() ?: fail(404, 'Pedido indisponível (usado, expirado, recusado ou substituído)');
    if ($r === 'admin.otp.code' && $c['decision'] !== 'approved') fail(409, 'Aprove o pedido primeiro');
    if ($c['decision'] !== 'approved') { q("UPDATE otp_verifications SET decision='approved', decided_by=?, decided_at=NOW() WHERE id=?", [$aid,$id]); vlog($id, $c['phone'], 'approved', $aid); }
    $code = otp_open(otp_key(), $c['code_enc']) ?? fail(500, 'Não foi possível abrir o código'); vlog($id, $c['phone'], 'code_viewed', $aid); audit($aid, 'otp.view', $c['phone']);
    json_out(['phone'=>$c['phone'],'code'=>$code,'message'=>otp_message($code, $c['client'], $config)]); break;
  case 'admin.otp.reject': $need('otp.share'); $post(); $id = (int) in('id',20);
    $c = q("SELECT phone FROM otp_verifications WHERE id=? AND used_at IS NULL AND superseded=0", [$id])->fetch() ?: fail(404, 'Pedido indisponível');
    q("UPDATE otp_verifications SET decision='rejected', decided_by=?, decided_at=NOW(), code_enc=NULL WHERE id=?", [$aid,$id]); vlog($id, $c['phone'], 'rejected', $aid); audit($aid, 'otp.reject', $c['phone']); json_out(['ok'=>true]); break;
  case 'admin.otp.regenerate': $need('otp.share'); $post(); $id = (int) in('id',20);
    $c = q('SELECT phone,client FROM otp_verifications WHERE id=?', [$id])->fetch() ?: fail(404, 'Pedido não encontrado');
    [$nid, $code] = otp_issue($c['phone'], $c['client'], 'approved', $aid); vlog($nid, $c['phone'], 'regenerated', $aid); audit($aid, 'otp.regenerate', $c['phone']);
    json_out(['id'=>$nid,'phone'=>$c['phone'],'code'=>$code,'message'=>otp_message($code, $c['client'], $config)]); break;
  case 'admin.otp.shared': $need('otp.share'); $post(); $id = (int) in('id',20); $ch = preg_replace('/[^a-z]/', '', (string)($body['channel'] ?? 'x'));
    $ph = q('SELECT phone FROM otp_verifications WHERE id=?', [$id])->fetchColumn(); if ($ph) vlog($id, $ph, 'share_'.$ch, $aid); audit($aid, 'otp.share.'.$ch, (string)$id); json_out(['ok'=>true]); break;
  case 'admin.audit': $need('audit.view'); json_out(q('SELECT l.id,a.email,l.action,l.target,l.ip,l.created_at FROM audit_logs l LEFT JOIN admins a ON a.id=l.admin_id ORDER BY l.id DESC LIMIT 200')->fetchAll()); break;
  case 'admin.monitor': $need('monitor.view'); $size = 0; foreach (array_slice(scandir("$root/storage/uploads") ?: [], 0, 20000) as $f) $size += is_file("$root/storage/uploads/$f") ? filesize("$root/storage/uploads/$f") : 0;
    $log = "$root/storage/logs/app-".date('Y-m-d').'.log';
    json_out(['Versão do PHP'=>PHP_VERSION, 'Base de dados (MB)'=>round((float) q('SELECT SUM(data_length+index_length)/1048576 FROM information_schema.tables WHERE table_schema=DATABASE()')->fetchColumn(), 1),
      'Ficheiros enviados (MB)'=>round($size/1048576, 1), 'Espaço livre em disco (GB)'=>round(disk_free_space($root)/1073741824, 1), 'Erros registados hoje'=>is_file($log) ? count(file($log)) : 0]); break;
  default: fail(404, 'Rota não encontrada');
}
