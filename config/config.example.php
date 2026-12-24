<?php
// Copie para config.php e ajuste
return [
  'db' => ['host'=>'127.0.0.1','port'=>3306,'name'=>'mozchat','user'=>'root','pass'=>''],
  'debug' => false,
  // Gmail: use uma palavra-passe de aplicação
  'require_email_verification' => true,  // sem e-mail verificado não se entra (ponha false só para correr tests/teste.php)
  // Verificação manual por código (README secção 27). O MozChat NÃO envia SMS.
  // 'legacy_register' => false,   // true só para correr os testes
  // 'otp_secret' => 'texto-longo-e-secreto',   // se omitido, cria storage/otp.key
  // 'sms_app_hash' => 'AbCdEfGhIjK',   // hash da app Android (SMS Retriever)
  // 'public_host' => 'chat.exemplo.com',   // domínio (Web OTP)
  // Opcionais (README secção 17): 'fcm'=>['project_id'=>'','service_account'=>'config/firebase.json'],
  // 'turn'=>['urls'=>'turn:SERVIDOR:3478','username'=>'','credential'=>'']
  'smtp' => ['host'=>'smtp.gmail.com','port'=>465,'user'=>'','pass'=>''],
];
