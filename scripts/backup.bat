@echo off
rem Cópia de segurança (XAMPP): base de dados, ficheiros enviados e configuração
set D=backup-%date:~-4%%date:~3,2%%date:~0,2%
mkdir %D%
C:\xampp\mysql\bin\mysqldump.exe -u root --result-file=%D%\mozchat.sql mozchat
xcopy /E /I /Q storage\uploads %D%\uploads
copy config\config.php %D%\config.php
echo Cópia criada em %D%. Guarde-a noutro disco ou na nuvem.
