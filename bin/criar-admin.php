<?php
// Uso: php bin\criar-admin.php email@exemplo.com [superadmin|moderator|verifier]   (por omissão, superadmin)
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__).'/src/bootstrap.php';
$email = strtolower(trim($argv[1] ?? '')); if (!filter_var($email, FILTER_VALIDATE_EMAIL)) exit("Indique um e-mail válido.\n");
echo "Palavra-passe (mínimo 12 caracteres; ficará visível neste ecrã): "; $pass = trim((string) fgets(STDIN));
if (strlen($pass) < 12) exit("Palavra-passe curta.\n");
$pdo = db($config['db']);
$name = $argv[2] ?? 'superadmin'; if (!in_array($name, ['superadmin','moderator','verifier'], true)) exit("Função inválida.\n");
$st = $pdo->prepare('SELECT id FROM admin_roles WHERE name=?'); $st->execute([$name]); $role = $st->fetchColumn() ?: exit("Execute database\\install.php primeiro.\n");
$pdo->prepare('INSERT INTO admins(email,password_hash,role_id) VALUES(?,?,?)')->execute([$email, password_hash($pass, PASSWORD_ARGON2ID), $role]);
echo "Administrador criado. Entre em /mozchat/public/admin/\n";
