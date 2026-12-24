<?php
require __DIR__.'/common.php';
function check(string $name, bool $ok, $res): void { expect($name, $ok, $res); if (!$ok) exit(1); }
$make = function () { [$t, $id, $code] = user(); return [$code === 200 ? 201 : $code, ['id'=>$id,'token'=>$t]]; };
$a = $make(); check('registo A', $a[0] === 201, $a);
$b = $make(); check('registo B', $b[0] === 201, $b);
[$ta, $tb] = [$a[1]['token'], $b[1]['token']];
$c = call('conversations.open', ['user_id'=>$b[1]['id']], $ta); check('conversa', $c[0] === 200, $c);
$id = $c[1]['conversation_id'];
$s = call('messages.send', ['conversation_id'=>$id,'client_uuid'=>bin2hex(random_bytes(16)),'content'=>'Olá'], $ta); check('enviar', $s[0] === 201, $s);
$m = call("messages&conversation_id=$id", null, $tb); check('receber', ($m[1][0]['content'] ?? '') === 'Olá', $m);
$x = $make(); $y = call("messages&conversation_id=$id", null, $x[1]['token']); check('intruso bloqueado', $y[0] === 403, $y);
call('logout', [], $ta); $z = call('me', null, $ta); check('logout', $z[0] === 401, $z);
$g = call('groups.create', ['name'=>'Grupo teste','members'=>[$a[1]['id']]], $tb); check('criar grupo', $g[0] === 201, $g);
$gc = $g[1]['conversation_id'];
$s = call('messages.send', ['conversation_id'=>$gc,'client_uuid'=>bin2hex(random_bytes(16)),'content'=>'Olá grupo'], $tb); check('mensagem no grupo', $s[0] === 201, $s);
$y = call("messages&conversation_id=$gc", null, $x[1]['token']); check('grupo privado', $y[0] === 403, $y);
$tmp = tempnam(sys_get_temp_dir(), 'mz'); file_put_contents($tmp, "ficheiro de teste\n");
$c = curl_init("$base?r=files.send");
curl_setopt_array($c, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_HTTPHEADER=>["X-Auth-Token: $tb"],
  CURLOPT_POSTFIELDS=>['conversation_id'=>$gc,'client_uuid'=>bin2hex(random_bytes(16)),'file'=>new CURLFile($tmp, 'text/plain', 'teste.txt')]]);
$out = json_decode((string)curl_exec($c), true) ?? []; check('enviar ficheiro', isset($out['attachment_id']), $out); unlink($tmp);
$p = call('status.post', ['text'=>'Disponível'], $tb); check('publicar estado', $p[0] === 201, $p);
$l = call('status', null, $tb); check('listar estados', count($l[1]) === 1, $l);
$e = call('messages.edit', ['id'=>$s[1]['id'],'content'=>'Editada'], $tb); check('editar', $e[0] === 200, $e);
$f = call('search&q=Editada', null, $tb); check('pesquisar', count($f[1]) >= 1, $f);
$ch = call('channels.create', ['name'=>'Canal teste'], $tb); check('canal', $ch[0] === 201, $ch);
$ch2 = call('channels.post', ['id'=>$ch[1]['id'],'text'=>'Novidade'], $tb); check('publicar no canal', $ch2[0] === 201, $ch2);
$co = call('communities.create', ['name'=>'Comunidade'], $tb); check('comunidade', $co[0] === 201, $co);
$iv = call('groups.invite', ['group_id'=>$g[1]['group_id']], $tb); check('convite', $iv[0] === 201, $iv);
$j = call('groups.join', ['token'=>$iv[1]['token']], $x[1]['token']); check('entrar por convite', ($j[1]['estado'] ?? '') === 'membro', $j);
$fl = call('messages.flag', ['id'=>$s[1]['id'],'flag'=>'saved'], $tb); check('guardar mensagem', $fl[0] === 200, $fl);
$an = call('communities.announce', ['id'=>$co[1]['id'],'text'=>'Aviso'], $tb); check('aviso', $an[0] === 201, $an);
$h = call('groups.history&group_id='.$g[1]['group_id'], null, $tb); check('histórico do grupo', $h[0] === 200, $h);
$vo = call('messages.send', ['conversation_id'=>$gc,'client_uuid'=>bin2hex(random_bytes(16)),'content'=>'segredo','view_once'=>true], $tb); check('visualização única', $vo[0] === 201, $vo);
$o1 = call('messages.open', ['id'=>$vo[1]['id']], $x[1]['token']); check('abrir', ($o1[1]['content'] ?? '') === 'segredo', $o1);
$o2 = call('messages.open', ['id'=>$vo[1]['id']], $x[1]['token']); check('só uma vez', $o2[0] === 410, $o2);
