<?php header("Content-Security-Policy: default-src 'self'"); header('X-Frame-Options: DENY'); header('Cache-Control: no-store'); ?>
<!doctype html><html lang="pt"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>MozChat · Administração</title>
<link rel="stylesheet" href="../assets/app.css"><link rel="stylesheet" href="admin.css"></head><body>
<section id="login" class="gate"><h2>Administração</h2><input id="em" type="email" placeholder="E-mail" aria-label="E-mail"><input id="pw" type="password" placeholder="Palavra-passe" aria-label="Palavra-passe"><button id="go">Entrar</button></section>
<main id="panel" hidden><nav id="tabs"></nav><div id="box"></div></main><script src="admin.js"></script></body></html>
