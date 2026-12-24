<?php
// Avisa os clientes quando há mensagens novas, editadas ou apagadas
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__).'/src/bootstrap.php';
$server = stream_socket_server('tcp://'.(getenv('MOZ_WS_BIND') ?: '127.0.0.1').':8090', $no, $err) ?: exit("Erro: $err\n");
$pdo = db($config['db']);
$auth = $pdo->prepare('SELECT user_id FROM user_sessions WHERE token_hash=? AND expires_at>NOW()');
$state = $pdo->prepare("SELECT CONCAT_WS('|',MAX(m.id),MAX(m.edited_at),MAX(m.deleted_at),(SELECT MAX(x.created_at) FROM message_reactions x JOIN messages n ON n.id=x.message_id JOIN conversation_members d ON d.conversation_id=n.conversation_id WHERE d.user_id=?)) FROM messages m JOIN conversation_members c ON c.conversation_id=m.conversation_id WHERE c.user_id=?");
$clients = []; $tick = 0; echo "WebSocket em ws://127.0.0.1:8090\n";
while (true) {
  $read = [$server, ...array_column($clients, 's')]; $w = $e = null;
  if (stream_select($read, $w, $e, 1) === false) break;
  foreach ($read as $s) {
    if ($s === $server) { if ($n = stream_socket_accept($server, 0)) $clients[(int)$n] = ['s'=>$n,'buf'=>'','hs'=>false,'hash'=>null,'last'=>null]; continue; }
    $k = (int)$s; $data = fread($s, 4096);
    if ($data === '' || $data === false || strlen($clients[$k]['buf'].$data) > 8192) { fclose($s); unset($clients[$k]); continue; }
    $c = &$clients[$k]; $c['buf'] .= $data;
    if (!$c['hs']) {
      if (str_contains($c['buf'], "\r\n\r\n") && preg_match('/Sec-WebSocket-Key:\s*(\S+)/i', $c['buf'], $m)) {
        if (preg_match('/^Origin:\s*(\S+)/mi', $c['buf'], $o) && preg_match('/^Host:\s*([^\s:]+)/mi', $c['buf'], $hh) && parse_url($o[1], PHP_URL_HOST) !== $hh[1]) { fclose($s); unset($c, $clients[$k]); continue; }
        if (preg_match('/^Cookie:\s*(.+)$/mi', $c['buf'], $ck) && preg_match('/(?:^|;\s*)mz_session=([a-f0-9]{64})/', $ck[1], $tk)) $c['hash'] = hash('sha256', $tk[1]);
        fwrite($s, "HTTP/1.1 101 Switching Protocols\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Accept: ".base64_encode(sha1($m[1].'258EAFA5-E914-47DA-95CA-C5AB0DC85B11', true))."\r\n\r\n");
        $c['hs'] = true; $c['buf'] = '';
      }
    } elseif (strlen($c['buf']) >= 6) {
      $b = $c['buf']; $len = ord($b[1]) & 127;
      if (ord($b[0]) !== 0x81 || $len > 125) { fclose($s); unset($c, $clients[$k]); continue; }
      if (strlen($b) >= 6 + $len) {
        $token = ''; for ($i = 0; $i < $len; $i++) $token .= $b[6+$i] ^ $b[2 + $i%4];
        $c['hash'] = hash('sha256', $token); $c['buf'] = '';
      }
    }
    unset($c);
  }
  if (time() === $tick) continue;
  $tick = time();
  foreach ($clients as $k => $c) {
    if (!$c['hash']) continue;
    $auth->execute([$c['hash']]); $uid = $auth->fetchColumn(); $auth->closeCursor();
    if (!$uid) { fclose($c['s']); unset($clients[$k]); continue; }
    $state->execute([$uid,$uid]); $now = (string)$state->fetchColumn(); $state->closeCursor();
    if ($now !== $c['last']) { $clients[$k]['last'] = $now; fwrite($c['s'], "\x81\x03new"); }
  }
}
