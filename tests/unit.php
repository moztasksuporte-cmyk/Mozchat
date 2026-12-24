<?php
// Testes unitários das funções puras (não precisam de servidor)
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__).'/src/helpers.php';
$ok = 0; $bad = 0;
function t(string $n, callable $f): void { global $ok, $bad; try { $f(); echo "OK    $n\n"; $ok++; } catch (Throwable $e) { echo "FALHA $n ({$e->getMessage()})\n"; $bad++; } }
function eq($a, $b): void { if ($a !== $b) throw new Exception(var_export($a, true).' != '.var_export($b, true)); }
function rejects(callable $f, int $code): void { try { $f(); } catch (ApiError $e) { eq($e->getCode(), $code); return; } throw new Exception('devia falhar'); }
t('telefone local de Moçambique', fn() => eq(phone('84 123 4567'), '+258841234567'));
t('telefone internacional', fn() => eq(phone('+27 82 123 4567'), '+27821234567'));
t('telefone com símbolos', fn() => eq(phone('(84)-123-4567'), '+258841234567'));
t('telefone de Moçambique com prefixo inválido recusado', fn() => rejects(fn() => phone('+258 12 345 678'), 422));
t('telefone curto recusado', fn() => rejects(fn() => phone('123'), 422));
t('telefone com letras recusado', fn() => rejects(fn() => phone('84abc4567'), 422));
t('injecção SQL recusada', fn() => rejects(fn() => phone("84' OR 1=1 --"), 422));
t('ApiError guarda o código', fn() => eq((new ApiError('x', 418))->getCode(), 418));
t('argon2id disponível', fn() => eq(password_verify('abc', password_hash('abc', PASSWORD_ARGON2ID)), true));
t('hash de token estável', fn() => eq(hash('sha256', 'a'), hash('sha256', 'a')));
t('OTP: código com 6 dígitos', function () { for ($i = 0; $i < 200; $i++) if (!preg_match('/^\d{6}$/', otp_new_code())) throw new Exception('formato'); });
t('OTP: guardar e abrir o código cifrado', fn() => eq(otp_open(hash('sha256', 'k', true), otp_seal(hash('sha256', 'k', true), '123456')), '123456'));
t('OTP: chave errada não abre o código', fn() => eq(otp_open(hash('sha256', 'x', true), otp_seal(hash('sha256', 'k', true), '123456')), null));
t('OTP: texto adulterado não abre', function () { $s = base64_decode(otp_seal(hash('sha256', 'k', true), '123456')); $s[strlen($s)-1] = $s[strlen($s)-1] ^ "\x01"; eq(otp_open(hash('sha256', 'k', true), base64_encode($s)), null); });
t('OTP: hash depende do número e do código', function () { $k = 'k'; eq(otp_hash($k, '+1', '111111') === otp_hash($k, '+2', '111111'), false); eq(otp_hash($k, '+1', '111111') === otp_hash($k, '+1', '111112'), false); });
t('OTP: SMS Retriever termina no hash e cabe em 140 bytes', function () { $m = otp_message('123456', 'android', ['sms_app_hash'=>'AbCdEfGhIjK']); eq(str_starts_with($m, '<#> '), true); eq(str_ends_with($m, "\nAbCdEfGhIjK"), true); eq(strlen($m) <= 140, true); });
t('OTP: Web OTP termina com @domínio #código', fn() => eq(str_ends_with(otp_message('123456', 'web', ['public_host'=>'chat.exemplo.com']), "@chat.exemplo.com #123456"), true));
t('OTP: hash inválido não usa formato Retriever', fn() => eq(str_starts_with(otp_message('123456', 'android', ['sms_app_hash'=>'curto']), '<#>'), false));
echo "\nTotal: $ok OK, $bad falhas\n"; exit($bad ? 1 : 0);
