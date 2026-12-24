@echo off
rem Instalação no XAMPP: execute na pasta do projeto
if not exist config\config.php copy config\config.example.php config\config.php
C:\xampp\php\php.exe database\install.php
echo.
C:\xampp\php\php.exe bin\primeiro-admin.php
pause
