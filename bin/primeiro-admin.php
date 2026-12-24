<?php
// Cria o primeiro administrador com uma palavra-passe aleatória, mostrada uma única vez.
// Uso: php bin/primeiro-admin.php [email]   (por omissão: admin@mozchat.local)
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__).'/src/bootstrap.php';
$email = strtolower(trim($argv[1] ?? 'admin@mozchat.local'));
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) exit("Indique um e-mail válido.\n");
$pdo = db($config['db']);
if ($pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn() > 0) exit("Já existe um administrador. Nada foi alterado.\n");
$role = $pdo->query("SELECT id FROM admin_roles WHERE name='superadmin'")->fetchColumn() ?: exit("Execute database/install.php primeiro.\n");
$pass = bin2hex(random_bytes(10));
$pdo->prepare('INSERT INTO admins(email,password_hash,role_id) VALUES(?,?,?)')->execute([$email, password_hash($pass, PASSWORD_ARGON2ID), $role]);
echo "\n=== PRIMEIRO ADMINISTRADOR (guarde agora) ===\nE-mail:        $email\nPalavra-passe: $pass\nPainel:        /admin/ (no XAMPP: http://localhost/mozchat/public/admin/)\n";
