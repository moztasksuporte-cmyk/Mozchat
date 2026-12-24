<?php
// O servidor embutido do PHP (testes) devolve esta página para qualquer caminho inexistente: responder 404
if (PHP_SAPI === 'cli-server' && !in_array(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), ['/', '/index.php'], true)) { http_response_code(404); exit; }
require dirname(__DIR__).'/src/bootstrap.php';
$host = preg_match('/^[a-z0-9.\-]+(:\d+)?$/i', $_SERVER['HTTP_HOST'] ?? '') ? $_SERVER['HTTP_HOST'] : 'localhost';
$lk = parse_url($config['livekit']['url'] ?? 'ws://127.0.0.1:7880'); $lkh = ($lk['host'] ?? '127.0.0.1').(isset($lk['port']) ? ':'.$lk['port'] : '');
header("Content-Security-Policy: default-src 'self'; script-src 'self' https://cdn.jsdelivr.net; img-src 'self' blob:; media-src 'self' blob:; connect-src 'self' wss://$host ws://localhost:8090 ws://127.0.0.1:8090 ws://127.0.0.1:7880 http://127.0.0.1:7880 wss://$lkh https://$lkh");
header('X-Frame-Options: DENY');
?><!doctype html>
<html lang="pt"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>MozChat</title><link rel="icon" href="assets/logo.svg"><link rel="stylesheet" href="assets/app.css"></head>
<body>
<div id="splash"><img src="assets/logo.svg" alt="" width="96"><b>MozChat</b></div>
<section id="auth" class="gate wa"><img src="assets/logo.svg" alt="MozChat" width="96">
<h1>Introduz o teu número de telefone</h1>
<select id="cc" aria-label="País"></select>
<input id="tel" type="tel" inputmode="tel" autocomplete="tel-national" placeholder="Número de telefone" aria-label="Número de telefone">
<p id="autherr" class="err" role="alert"></p>
<button id="next">Seguinte</button>
<button id="toLegacy" class="link">Entrar com e-mail e palavra-passe</button></section>
<section id="otp" class="gate wa" hidden><img src="assets/logo.svg" alt="" width="64">
<h1>Verifica o teu número</h1><p>O código será enviado por SMS. Aguarde.</p>
<p><b id="otpPhone"></b> <button id="wrong" class="link">Número errado?</button></p>
<div class="cells" role="group" aria-label="Código de 6 dígitos"><input class="cell" inputmode="numeric" autocomplete="one-time-code" aria-label="Dígito 1"><input class="cell" inputmode="numeric" autocomplete="off" aria-label="Dígito 2"><input class="cell" inputmode="numeric" autocomplete="off" aria-label="Dígito 3"><input class="cell" inputmode="numeric" autocomplete="off" aria-label="Dígito 4"><input class="cell" inputmode="numeric" autocomplete="off" aria-label="Dígito 5"><input class="cell" inputmode="numeric" autocomplete="off" aria-label="Dígito 6"></div>
<p id="timer" aria-live="polite"></p><p id="otperr" class="err" role="alert"></p>
<button id="again" disabled>Reenviar código</button></section>
<section id="legacy" class="gate" hidden><img src="assets/logo.svg" alt="MozChat" width="64"><h2>Entrar com e-mail</h2>
<input id="email" type="email" placeholder="E-mail" aria-label="E-mail">
<input id="phone" placeholder="ou telefone (ex.: 84 123 4567)" aria-label="Telefone">
<input id="password" type="password" placeholder="Palavra-passe" aria-label="Palavra-passe">
<button id="login">Entrar</button><button id="register" hidden>Criar conta</button><button id="forgot" class="link">Esqueci a palavra-passe</button><button id="toPhone" class="link">Usar o número de telefone</button></section>
<section id="verify" class="gate" hidden><img src="assets/logo.svg" alt="" width="64"><h2>Verifique o seu e-mail</h2><p>Enviámos um código de 6 dígitos.</p>
<input id="vcode" inputmode="numeric" maxlength="6" placeholder="Código" aria-label="Código"><button id="verifyBtn">Verificar</button><button id="resend">Reenviar código</button><button id="vout">Sair</button></section>
<section id="setup" class="gate" hidden><img src="assets/logo.svg" alt="" width="64"><h2>O seu perfil</h2>
<input id="pname" placeholder="O seu nome" maxlength="80" aria-label="Nome"><label>Foto de perfil (opcional)<input id="pfile" type="file" accept="image/*"></label><button id="setupBtn">Continuar</button></section>
<main id="app" hidden>
<aside><header><b>MozChat</b><button id="logout">Sair</button></header>
<nav id="nav"></nav>
<input id="find" placeholder="Pesquisar ou escrever +258…" aria-label="Procurar"><button id="start">Nova conversa</button><button id="group">Novo grupo com esta pessoa</button>
<button id="join">Entrar com convite</button><ul id="list"></ul></aside>
<div id="chat"><header><button id="back" aria-label="Voltar">←</button><b id="title">Escolha uma conversa</b><button id="voice">Voz</button><button id="video">Vídeo</button><button id="gcall">Chamada de grupo</button><button id="manage">Opções</button></header><ol id="msgs"></ol>
<footer><select id="mode" aria-label="Tipo de mensagem"><option value="">Normal</option><option value="once">Ver uma vez</option><option value="3600">Some em 1 h</option><option value="86400">Some em 24 h</option><option value="604800">Some em 7 dias</option></select><label class="clip" title="Anexar ficheiro">📎<input id="file" type="file" aria-label="Enviar ficheiro"></label><input id="text" placeholder="Mensagem" aria-label="Mensagem" autocomplete="off"><button id="rec" aria-label="Gravar mensagem de voz">🎤</button><button id="send" aria-label="Enviar">Enviar</button></footer></div>
</main><div id="call" hidden><p id="callinfo"></p><video id="remote" autoplay playsinline></video><video id="local" autoplay playsinline muted></video><div><button id="mic">Microfone</button> <button id="cam">Câmara</button> <button id="flip">Trocar câmara</button> <button id="hang">Desligar</button></div></div>
<div id="gbox" hidden><p id="ginfo"></p><div id="tiles"></div><div><button id="gmic">Microfone</button> <button id="gcam">Câmara</button> <button id="gleave">Sair</button></div></div>
<script src="https://cdn.jsdelivr.net/npm/livekit-client@2.9.0/dist/livekit-client.umd.min.js"></script>
<script src="assets/countries.js"></script><script src="assets/app.js"></script><script src="assets/offline.js"></script><script src="assets/views.js"></script><script src="assets/actions.js"></script><script src="assets/calls.js"></script><script src="assets/groupcall.js"></script><script src="assets/prefs.js"></script><script src="assets/media.js"></script><script src="assets/e2e.js"></script><script src="assets/otp.js"></script></body></html>
