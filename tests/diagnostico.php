<?php
// Diagnóstico: C:\xampp\php\php.exe tests\diagnostico.php   (mostra o que falta ou está mal configurado)
if (PHP_SAPI !== 'cli') exit;
$root = dirname(__DIR__); $bad = 0;
function ok(string $m, bool $c, string $dica = ''): void { global $bad; echo ($c ? 'OK     ' : 'PROBLEMA ').$m.($c || !$dica ? '' : "  ->  $dica")."\n"; if (!$c) $bad++; }
ok('PHP 8.1 ou superior (tem '.PHP_VERSION.')', version_compare(PHP_VERSION, '8.1.0', '>='), 'actualize o XAMPP/PHP');
foreach (['pdo_mysql','openssl','curl','mbstring','fileinfo'] as $e) ok("extensão $e", extension_loaded($e), "active extension=$e no php.ini");
ok('Argon2id disponível', defined('PASSWORD_ARGON2ID'), 'o PHP precisa de suporte a Argon2');
ok('storage/logs com escrita', is_writable("$root/storage/logs")); ok('storage/uploads com escrita', is_writable("$root/storage/uploads")); ok('storage com escrita (chave dos códigos)', is_writable("$root/storage"));
ok('config/config.php existe', is_file("$root/config/config.php") || getenv('MOZ_DB_HOST') !== false, 'copie config.example.php para config.php');
try {
  require "$root/src/bootstrap.php"; $p = db($config['db']); ok('ligação à base de dados', true);
  foreach (['users','otp_verifications','verification_logs','admins','user_sessions'] as $t) ok("tabela $t", (bool) $p->query("SHOW TABLES LIKE '$t'")->fetch(), 'execute database\\install.php');
  ok('coluna users.password_set', (bool) $p->query("SHOW COLUMNS FROM users LIKE 'password_set'")->fetch(), 'execute database\\install.php');
} catch (Throwable $e) { ok('ligação à base de dados', false, $e->getMessage()); }
echo "\n".($bad ? "$bad problema(s) encontrado(s)." : 'Tudo em ordem.')."\nLogs: storage/logs/app-AAAA-MM-DD.log\n"; exit($bad ? 1 : 0);
