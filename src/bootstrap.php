<?php
declare(strict_types=1);
$root = dirname(__DIR__);
$config = require $root.(is_file("$root/config/config.php") ? '/config/config.php' : '/config/config.example.php');
foreach (['host'=>'MOZ_DB_HOST','port'=>'MOZ_DB_PORT','name'=>'MOZ_DB_NAME','user'=>'MOZ_DB_USER','pass'=>'MOZ_DB_PASS'] as $k => $e)
  if (($v = getenv($e)) !== false) $config['db'][$k] = $k === 'port' ? (int)$v : $v;
if (($v = getenv('MOZ_SMTP_USER')) !== false) $config['smtp'] = ['host'=>getenv('MOZ_SMTP_HOST') ?: 'smtp.gmail.com','port'=>465,'user'=>$v,'pass'=>getenv('MOZ_SMTP_PASS') ?: ''];
if (getenv('MOZ_LIVEKIT_URL')) $config['livekit'] = ['url'=>getenv('MOZ_LIVEKIT_URL'),'key'=>getenv('MOZ_LIVEKIT_KEY'),'secret'=>getenv('MOZ_LIVEKIT_SECRET')];
foreach (['otp_secret'=>'MOZ_OTP_SECRET','sms_app_hash'=>'MOZ_SMS_HASH','public_host'=>'MOZ_PUBLIC_HOST'] as $k => $e) if (getenv($e)) $config[$k] = getenv($e);
if (getenv('MOZ_TURN_URLS')) $config['turn'] = ['urls'=>getenv('MOZ_TURN_URLS'),'username'=>getenv('MOZ_TURN_USER'),'credential'=>getenv('MOZ_TURN_PASS')];
if (getenv('MOZ_FCM_PROJECT')) $config['fcm'] = ['project_id'=>getenv('MOZ_FCM_PROJECT'),'service_account'=>getenv('MOZ_FCM_FILE') ?: 'config/firebase.json'];
date_default_timezone_set('Africa/Maputo');
ini_set('display_errors', $config['debug'] ? '1' : '0');

function log_event(string $level, string $msg, array $ctx = []): void {
  $line = json_encode(['t'=>date('c'),'level'=>$level,'msg'=>$msg]+$ctx, JSON_UNESCAPED_UNICODE);
  @file_put_contents(dirname(__DIR__).'/storage/logs/app-'.date('Y-m-d').'.log', $line.PHP_EOL, FILE_APPEND|LOCK_EX);
}
function db(array $c, bool $withName = true): PDO {
  $dsn = "mysql:host={$c['host']};port={$c['port']};charset=utf8mb4".($withName ? ";dbname={$c['name']}" : '');
  return new PDO($dsn, $c['user'], $c['pass'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
}
function json_out(array $data, int $code = 200): void {
  while (ob_get_level() > 0) ob_end_clean();
  http_response_code($code);
  header('Content-Type: application/json; charset=utf-8');
  header('X-Content-Type-Options: nosniff');
  header('Cache-Control: no-store');
  echo json_encode($data, JSON_UNESCAPED_UNICODE);
}
// Responde já ao cliente e deixa o script continuar (por exemplo, para enviar e-mails sem fazer o utilizador esperar)
function respond_early(array $data, int $code = 200): void {
  ignore_user_abort(true); $json = json_encode($data, JSON_UNESCAPED_UNICODE);
  while (ob_get_level() > 0) ob_end_clean();
  http_response_code($code); header('Content-Type: application/json; charset=utf-8'); header('X-Content-Type-Options: nosniff'); header('Cache-Control: no-store');
  header('Content-Length: '.strlen($json)); header('Connection: close');
  echo $json;
  if (function_exists('fastcgi_finish_request')) fastcgi_finish_request(); else flush();
}
