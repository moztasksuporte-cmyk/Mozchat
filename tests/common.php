<?php
// Auxiliares dos testes HTTP. Requer Apache e MySQL ligados e 'require_email_verification' => false no config.php
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__).'/src/bootstrap.php';
require_once dirname(__DIR__).'/src/helpers.php';
$base = $argv[1] ?? 'http://localhost/mozchat/public/api.php';
$GLOBALS['fails'] = 0; $GLOBALS['passes'] = 0;
(function () use ($config) { $p = db($config['db']); $p->exec("DELETE FROM security_events WHERE type IN ('register','login_fail','admin_fail','otp_request','otp_verify')"); })();
function call(string $r, ?array $data = null, string $token = '', array $extra = []): array {
  global $base; $c = curl_init("$base?r=$r");
  curl_setopt_array($c, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_HTTPHEADER=>array_merge(['Content-Type: application/json', "X-Auth-Token: $token"], $extra)]);
  if ($data !== null) curl_setopt($c, CURLOPT_POSTFIELDS, json_encode($data));
  $out = json_decode((string)curl_exec($c), true) ?? []; return [curl_getinfo($c, CURLINFO_HTTP_CODE), $out];
}
function expect(string $name, bool $ok, $detail = ''): void {
  $GLOBALS[$ok ? 'passes' : 'fails']++; echo ($ok ? "OK    " : "FALHA ").$name.($ok ? '' : ' '.json_encode($detail))."\n";
}
function db_(): PDO { global $config; static $p = null; return $p ??= db($config['db']); }
function otp_test_key(): string {
  global $config;
  $root = dirname(__DIR__); // não usar o $root global: seguranca.php usa-o para o endereço
  return hash('sha256', !empty($config['otp_secret']) ? (string)$config['otp_secret'] : trim((string) file_get_contents("$root/storage/otp.key")), true);
}
// Simula a decisão do administrador e fixa um código conhecido (nos testes não há SMS nem painel)
function otp_force(string $phone, string $code, string $decision = 'approved'): void {
  db_()->prepare("UPDATE otp_verifications SET code_hash=?, decision=? WHERE phone=? AND used_at IS NULL AND superseded=0")->execute([otp_hash(otp_test_key(), $phone, $code), $decision, $phone]);
}
function user(): array {
  $phone = '+25884'.random_int(1000000, 9999999);
  call('otp.request', ['phone'=>$phone,'client'=>'web']); otp_force($phone, '123456');
  [$c, $r] = call('otp.verify', ['phone'=>$phone,'code'=>'123456','device'=>'teste']);
  $t = $r['token'] ?? ''; if ($t) call('profile.update', ['name'=>'Teste','about'=>''], $t);
  return [$t, $r['id'] ?? 0, $c];
}
function raw(string $r, array $data, string $cookie = '', array $headers = []): array {
  global $base; $c = curl_init("$base?r=$r");
  curl_setopt_array($c, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_HEADER=>true, CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>json_encode($data), CURLOPT_COOKIE=>$cookie, CURLOPT_HTTPHEADER=>array_merge(['Content-Type: application/json'], $headers)]);
  $out = (string) curl_exec($c); $n = curl_getinfo($c, CURLINFO_HEADER_SIZE); return [curl_getinfo($c, CURLINFO_HTTP_CODE), substr($out, 0, $n), substr($out, $n)];
}
register_shutdown_function(function () { echo "\nTotal: {$GLOBALS['passes']} OK, {$GLOBALS['fails']} falhas\n"; if ($GLOBALS['fails']) exit(1); });
