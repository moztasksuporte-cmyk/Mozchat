@echo off
rem Faça sempre a cópia antes de atualizar
call scripts\backup.bat
C:\xampp\php\php.exe database\install.php
echo Base de dados atualizada. Limpe a cache do navegador (Ctrl+F5).
