<?php
// Cookies de sessão (HttpOnly, SameSite=Strict, Secure em HTTPS) e protecção CSRF por duplo envio
function is_https(): bool { return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'); }
function put_cookie(string $name, string $value, int $ttl, bool $httpOnly): void {
  setcookie($name, $value, ['expires'=>$ttl > 0 ? time() + $ttl : 1, 'path'=>'/', 'secure'=>is_https(), 'httponly'=>$httpOnly, 'samesite'=>'Strict']);
}
function set_session_cookies(string $token): void { put_cookie('mz_session', $token, 30 * 86400, true); put_cookie('mz_csrf', bin2hex(random_bytes(16)), 30 * 86400, false); }
function clear_session_cookies(): void { put_cookie('mz_session', '', 0, true); put_cookie('mz_csrf', '', 0, false); }
function check_csrf(string $cookie): void {
  if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') return;
  $c = (string)($_COOKIE[$cookie] ?? ''); $h = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
  if ($c === '' || !hash_equals($c, $h)) fail(403, 'Pedido não autorizado');
  $o = $_SERVER['HTTP_ORIGIN'] ?? '';
  if ($o !== '' && parse_url($o, PHP_URL_HOST) !== parse_url('//'.($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST)) fail(403, 'Origem não permitida');
}
// Navegador (pedido com "web": true): sessão em cookie, o token nunca chega ao JavaScript. Android: token na resposta.
function session_reply(int $uid, array $extra = [], int $code = 200): void {
  global $body; $token = new_session($uid);
  if (!empty($body['web'])) { set_session_cookies($token); json_out(['id'=>$uid,'cookie'=>true] + $extra, $code); }
  else json_out(['id'=>$uid,'token'=>$token] + $extra, $code);
}
