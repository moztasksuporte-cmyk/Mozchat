<?php
// Funções puras, usadas pela API e pelos testes unitários
class ApiError extends Exception {}
function fail(int $code, string $msg): never { throw new ApiError($msg, $code); }
function phone(string $p): string {
  $p = preg_replace('/[\s\-()]/', '', $p);
  if (preg_match('/^8[2-7]\d{7}$/', $p)) $p = "+258$p";
  if (!preg_match('/^\+[1-9]\d{7,14}$/', $p)) fail(422, 'Número de telefone inválido');
  if (str_starts_with($p, '+258') && !preg_match('/^\+2588[2-7]\d{7}$/', $p)) fail(422, 'Número de Moçambique inválido (9 dígitos, começa por 82 a 87)');
  return $p;
}

function http_post(string $url, string|array $body, array $headers = []): array {
  $c = curl_init($url);
  curl_setopt_array($c, [CURLOPT_POST=>true, CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>8, CURLOPT_HTTPHEADER=>$headers,
    CURLOPT_POSTFIELDS=>is_array($body) ? http_build_query($body) : $body]);
  $out = (string) curl_exec($c); $code = (int) curl_getinfo($c, CURLINFO_HTTP_CODE); curl_close($c);
  return [$code, $out];
}

// ---- Códigos OTP (funções puras, testadas em tests/unit.php)
function otp_new_code(): string { return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT); }
function otp_hash(string $key, string $phone, string $code): string { return hash_hmac('sha256', "$phone:$code", $key); }
function otp_seal(string $key, string $code): string {
  $iv = random_bytes(12); $ct = openssl_encrypt($code, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag); return base64_encode($iv.$tag.$ct);
}
function otp_open(string $key, string $blob): ?string {
  $raw = base64_decode($blob, true); if ($raw === false || strlen($raw) < 29) return null;
  $r = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16)); return $r === false ? null : $r;
}
// Android com hash configurado: formato do SMS Retriever. Web com domínio: formato do Web OTP. Senão, texto simples.
function otp_message(string $code, string $client, array $cfg): string {
  $text = "MozChat: o teu código é $code. Válido 10 min. Não o partilhes.";
  if ($client === 'android' && preg_match('/^[A-Za-z0-9+\/]{11}$/', (string)($cfg['sms_app_hash'] ?? ''))) return "<#> $text\n".$cfg['sms_app_hash'];
  if ($client === 'web' && !empty($cfg['public_host'])) return "$text\n\n@{$cfg['public_host']} #$code";
  return $text;
}
