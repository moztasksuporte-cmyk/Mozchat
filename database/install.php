<?php
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__).'/src/bootstrap.php';
$c = $config['db'];
$pdo = db($c, false);
$pdo->exec("CREATE DATABASE IF NOT EXISTS `{$c['name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo->exec("USE `{$c['name']}`");
$files = array_merge([__DIR__.'/schema.sql'], glob(__DIR__.'/00*.sql')); sort($files);
foreach ($files as $f) foreach (explode(';', file_get_contents($f)) as $sql) if (trim($sql) !== '') $pdo->exec($sql);
echo "Base de dados instalada.\n";
