<?php
require __DIR__.'/common.php';
$root = preg_replace('#(/public)?/api\.php$#', '', $base);
foreach (['me','conversations','groups','contacts','status','channels','notifications','devices','calls','account.export','search&q=ab','keys.get&user_id=1'] as $r) { [$c] = call($r); expect("sem sessão: $r recusado", $c === 401, $c); }
foreach (['admin.stats','admin.users','admin.audit','admin.admins','admin.monitor','admin.otp'] as $r) { [$c] = call($r); expect("sem token de administrador: $r recusado", $c === 401, $c); }
[$c] = call('admin.stats', null, '', ['X-Admin-Token: inventado']); expect('token de administrador falso recusado', $c === 401, $c);
[$c, $o] = call('login', ['login'=>"x' OR '1'='1@a.com",'password'=>'qualquer']); expect('injecção SQL no login não passa', in_array($c, [401, 422], true), [$c, $o]);
[$c] = call('login', ['login'=>"' OR 1=1 --",'password'=>'x']); expect('injecção SQL no telefone não passa', in_array($c, [401, 422], true), $c);
[$c] = call('otp.request', ['phone'=>'123']); expect('OTP: número inválido recusado', $c === 422, $c);
[$c] = call('otp.request', ['phone'=>'+258123456789']); expect('OTP: número de Moçambique inválido recusado', $c === 422, $c);
[$c] = call('otp.verify', ['phone'=>'+258841234567','code'=>'000000']); expect('OTP: verificação sem pedido recusada', $c === 422, $c);
[$c] = call('admin.otp.code', ['id'=>1]); expect('OTP: código não acessível sem administrador', $c === 401, $c);
$pn = fn() => '+25884'.random_int(1000000, 9999999);
// A: fluxo completo (pedido, aprovação, código errado, código certo, reutilização)
$p = $pn(); [$c1, $o1] = call('otp.request', ['phone'=>$p,'client'=>'web']); [$c2] = call('otp.request', ['phone'=>$p]);
expect('OTP: pedido aceite e sem código na resposta', $c1 === 200 && !isset($o1['code']), $o1); expect('OTP: segundo pedido imediato recusado', $c2 === 429, $c2);
[$c] = call('otp.verify', ['phone'=>$p,'code'=>'123456']); expect('OTP: sem aprovação do administrador não valida', $c === 422, $c);
otp_force($p, '123456');
[$c] = call('otp.verify', ['phone'=>$p,'code'=>'000000']); expect('OTP: código errado recusado', $c === 422, $c);
[$c, $o] = call('otp.verify', ['phone'=>$p,'code'=>'123456','device'=>'teste']); expect('OTP: código certo cria a conta e a sessão', $c === 200 && !empty($o['token']) && ($o['new'] ?? false) === true, $o);
[$c, $me] = call('me', null, $o['token'] ?? ''); expect('OTP: conta nova com número verificado e sem nome', $c === 200 && (int)($me['phone_verified'] ?? 0) === 1 && ($me['name'] ?? 'x') === '', $me);
[$c] = call('otp.verify', ['phone'=>$p,'code'=>'123456']); expect('OTP: código só serve uma vez', $c === 422, $c);
$row = db_()->query("SELECT code_enc FROM otp_verifications WHERE phone='$p' ORDER BY id DESC LIMIT 1")->fetchColumn(); expect('OTP: código cifrado apagado depois de usado', $row === null);
// conta existente: nova entrada recupera a mesma conta
sleep(1); db_()->exec("UPDATE otp_verifications SET created_at = created_at - INTERVAL 2 MINUTE WHERE phone='$p'");
call('otp.request', ['phone'=>$p]); otp_force($p, '654321'); [$c, $o2] = call('otp.verify', ['phone'=>$p,'code'=>'654321']);
expect('OTP: número existente entra na mesma conta', $c === 200 && ($o2['new'] ?? true) === false && ($o2['id'] ?? 0) === ($o['id'] ?? -1), $o2);
// B: força bruta
$p = $pn(); call('otp.request', ['phone'=>$p]); otp_force($p, '123456'); $codes = [];
for ($i = 0; $i < 5; $i++) $codes[] = call('otp.verify', ['phone'=>$p,'code'=>'00000'.$i])[0];
[$c] = call('otp.verify', ['phone'=>$p,'code'=>'123456']);
expect('OTP: 5 erros bloqueiam o código, mesmo com o certo', $codes[4] === 429 && $c === 429, [$codes, $c]);
// C: expirado; D: rejeitado
$p = $pn(); call('otp.request', ['phone'=>$p]); otp_force($p, '123456'); db_()->exec("UPDATE otp_verifications SET expires_at = NOW() - INTERVAL 1 MINUTE WHERE phone='$p'");
[$c] = call('otp.verify', ['phone'=>$p,'code'=>'123456']); expect('OTP: código expirado recusado', $c === 422, $c);
$p = $pn(); call('otp.request', ['phone'=>$p]); otp_force($p, '123456', 'rejected'); [$c] = call('otp.verify', ['phone'=>$p,'code'=>'123456']); expect('OTP: pedido rejeitado recusado', $c === 403, $c);
// E: cookie HttpOnly, SameSite e protecção CSRF
$p = $pn(); call('otp.request', ['phone'=>$p]); otp_force($p, '123456');
[$c, $h, $b] = raw('otp.verify', ['phone'=>$p,'code'=>'123456','web'=>true]);
preg_match('/Set-Cookie:\s*mz_session=([a-f0-9]+)[^\r\n]*/i', $h, $ms); preg_match('/Set-Cookie:\s*mz_csrf=([a-f0-9]+)/i', $h, $mc);
expect('Sessão Web: cookie HttpOnly e SameSite=Strict', $c === 200 && !empty($ms) && stripos($ms[0], 'httponly') !== false && stripos($ms[0], 'samesite=strict') !== false, $h);
expect('Sessão Web: o token não vai no corpo da resposta', stripos($b, 'token') === false, $b);
$cookie = 'mz_session='.($ms[1] ?? '').'; mz_csrf='.($mc[1] ?? '');
[$c] = raw('profile.update', ['name'=>'Web','about'=>''], $cookie); expect('CSRF: pedido com cookie e sem cabeçalho recusado', $c === 403, $c);
[$c] = raw('profile.update', ['name'=>'Web','about'=>''], $cookie, ['X-CSRF-Token: '.($mc[1] ?? '')]); expect('CSRF: pedido com cabeçalho certo aceite', $c === 200, $c);
[$c] = raw('profile.update', ['name'=>'Web','about'=>''], $cookie, ['X-CSRF-Token: '.($mc[1] ?? ''), 'Origin: http://site-malicioso.example']); expect('CSRF: origem estranha recusada', $c === 403, $c);
[$ta, $ia] = user(); [$tb, $ib] = user(); [$tc] = user();
$conv = call('conversations.open', ['user_id'=>$ib], $ta)[1]['conversation_id'] ?? 0;
[$c] = call("messages&conversation_id=$conv", null, $tc); expect('terceiro não lê a conversa', $c === 403, $c);
[$c] = call('messages.send', ['conversation_id'=>$conv,'client_uuid'=>bin2hex(random_bytes(16)),'content'=>'x'], $tc); expect('terceiro não envia na conversa', $c === 403, $c);
[$c] = call('messages.send', ['conversation_id'=>$conv,'client_uuid'=>bin2hex(random_bytes(16)),'content'=>str_repeat('a', 20001)], $ta); expect('mensagem demasiado grande recusada', $c === 422, $c);
[$c] = call('messages.send', ['conversation_id'=>$conv,'client_uuid'=>bin2hex(random_bytes(16)),'content'=>'a','enc'=>1], $ta); expect('mensagem cifrada aceite em conversa privada', $c === 201, $c);
$m = call('messages.send', ['conversation_id'=>$conv,'client_uuid'=>bin2hex(random_bytes(16)),'content'=>'para apagar'], $ta)[1]['id'] ?? 0;
[$c] = call('messages.delete', ['id'=>$m], $tb); expect('só o autor apaga a mensagem', $c === 403, $c);
[$c] = call('keys.publish', ['public_key'=>base64_encode('curta')], $ta); expect('chave pública inválida recusada', $c === 422, $c);
// ficheiro disfarçado
$tmp = tempnam(sys_get_temp_dir(), 'mz'); file_put_contents($tmp, '<?php echo "x";');
$h = curl_init("$base?r=files.send"); curl_setopt_array($h, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_HTTPHEADER=>["X-Auth-Token: $ta"],
  CURLOPT_POSTFIELDS=>['conversation_id'=>$conv,'client_uuid'=>bin2hex(random_bytes(16)),'file'=>new CURLFile($tmp, 'image/png', 'x.php')]]);
curl_exec($h); expect('PHP disfarçado de imagem recusado', curl_getinfo($h, CURLINFO_HTTP_CODE) === 415, curl_getinfo($h, CURLINFO_HTTP_CODE)); unlink($tmp);
[$c] = call('files.get&id=../../config/config.php', null, $ta); expect('travessia de pastas não funciona', $c === 404, $c);
foreach (['config/config.example.php','src/api.php','storage/logs/','database/schema.sql','README.md','.htaccess'] as $path) {
  $h = curl_init("$root/$path"); curl_setopt($h, CURLOPT_RETURNTRANSFER, true); curl_exec($h); $c = curl_getinfo($h, CURLINFO_HTTP_CODE);
  expect("pasta interna não acessível: $path", in_array($c, [403, 404], true), $c);
}
$page = preg_replace('#api\.php$#', '', $base); $h = curl_init($page); curl_setopt_array($h, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_HEADER=>true]); $out = (string) curl_exec($h);
expect('cabeçalho CSP presente', stripos($out, 'content-security-policy') !== false);
expect('aviso de PHP escondido nos erros', stripos($out, 'Fatal error') === false && stripos($out, 'Warning:') === false);
// limite de mensagens: a 61.ª no mesmo minuto é recusada
$codes = []; for ($i = 0; $i < 62; $i++) $codes[] = call('messages.send', ['conversation_id'=>$conv,'client_uuid'=>bin2hex(random_bytes(16)),'content'=>"s$i"], $tb)[0];
expect('limite de mensagens por minuto', in_array(429, $codes, true), array_count_values($codes));
// travão de tentativas de login
$last = 0; for ($i = 0; $i < 12; $i++) $last = call('login', ['login'=>'840000000','password'=>'errada'])[0];
expect('travão de tentativas de login', $last === 429, $last);
