<?php
// Notificações push (Firebase), usadas por api.php
function fcm_token(array $f): string {
  $cache = dirname(__DIR__).'/storage/fcm_token.json';
  $saved = is_file($cache) ? json_decode((string)file_get_contents($cache), true) : null;
  if ($saved && $saved['exp'] > time() + 60) return $saved['token'];
  $sa = json_decode((string) file_get_contents(dirname(__DIR__).'/'.$f['service_account']), true);
  $b = fn(string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
  $data = $b('{"alg":"RS256","typ":"JWT"}').'.'.$b(json_encode(['iss'=>$sa['client_email'],'scope'=>'https://www.googleapis.com/auth/firebase.messaging','aud'=>$sa['token_uri'],'iat'=>time(),'exp'=>time()+3600]));
  openssl_sign($data, $sig, $sa['private_key'], 'sha256');
  [, $res] = http_post($sa['token_uri'], ['grant_type'=>'urn:ietf:params:oauth:grant-type:jwt-bearer','assertion'=>"$data.".$b($sig)]);
  $t = json_decode($res, true); if (empty($t['access_token'])) throw new RuntimeException('FCM: sem token');
  file_put_contents($cache, json_encode(['token'=>$t['access_token'],'exp'=>time()+(int)$t['expires_in']]));
  return $t['access_token'];
}
function push_conversation(int $conv, int $sender): void {
  global $config; $f = $config['fcm'] ?? []; if (empty($f['project_id'])) return;
  try {
    $rows = q('SELECT p.id,p.endpoint FROM push_subscriptions p JOIN conversation_members m ON m.user_id=p.user_id WHERE m.conversation_id=? AND m.user_id<>? AND (m.muted_until IS NULL OR m.muted_until<NOW()) LIMIT 50', [$conv,$sender])->fetchAll();
    if (!$rows) return; $auth = ['Authorization: Bearer '.fcm_token($f), 'Content-Type: application/json'];
    foreach ($rows as $row) {
      [$code] = http_post("https://fcm.googleapis.com/v1/projects/{$f['project_id']}/messages:send",
        json_encode(['message'=>['token'=>$row['endpoint'],'notification'=>['title'=>'MozChat','body'=>'Nova mensagem'],'data'=>['conversation_id'=>(string)$conv]]]), $auth);
      if ($code === 404) q('DELETE FROM push_subscriptions WHERE id=?', [$row['id']]);
    }
  } catch (Throwable $e) { log_event('error', 'push', ['detail'=>$e->getMessage()]); }
}
