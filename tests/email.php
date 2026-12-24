<?php
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__).'/src/bootstrap.php'; require $root.'/src/mail.php';
try { send_mail($argv[1] ?? $config['smtp']['user'], 'Teste MozChat', 'O envio de e-mail funciona.'); echo "OK    e-mail enviado\n"; }
catch (Throwable $e) { echo 'FALHA '.$e->getMessage()."\n"; exit(1); }
