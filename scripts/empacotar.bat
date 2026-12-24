@echo off
rem Build Web: cria mozchat-web.zip pronto a enviar para um servidor (sem Android, testes nem segredos)
powershell -NoProfile -Command "Compress-Archive -Force -DestinationPath mozchat-web.zip -Path public,src,database,bin,config\config.example.php,storage,.htaccess,README.md"
echo Criado mozchat-web.zip
