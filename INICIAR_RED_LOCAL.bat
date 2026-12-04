@echo off
setlocal
cd /d "%~dp0"
set "PHP_EXE="
if exist C:\php\php.exe set "PHP_EXE=C:\php\php.exe"
if not defined PHP_EXE if exist C:\xampp\php\php.exe set "PHP_EXE=C:\xampp\php\php.exe"
if not defined PHP_EXE for /f "delims=" %%P in ('where php 2^>nul') do if not defined PHP_EXE set "PHP_EXE=%%P"
if not defined PHP_EXE (
  echo Se requiere PHP 8.1 o superior con PDO SQLite.
  pause
  exit /b 1
)
set "SQLITE_OPTION="
"%PHP_EXE%" -r "exit(in_array('sqlite',PDO::getAvailableDrivers(),true)?0:1);" >nul 2>nul
if errorlevel 1 (
  for %%P in ("%PHP_EXE%") do set "PHP_SQLITE=%%~dpPext\php_pdo_sqlite.dll"
  call set "SQLITE_OPTION=-d extension=%%PHP_SQLITE%%"
)
"%PHP_EXE%" %SQLITE_OPTION% -r "exit(in_array('sqlite',PDO::getAvailableDrivers(),true)?0:1);" >nul 2>nul
if errorlevel 1 (
  echo No se pudo cargar PDO SQLite. Revise la extension de PHP.
  pause
  exit /b 1
)
set "ALMACEN_OPTIONS="
for /f "delims=" %%O in ('call "%PHP_EXE%" Config\runtime_almacen.php') do set "ALMACEN_OPTIONS=%%O"
set "RED_IP=%~1"
if not defined RED_IP for /f "delims=" %%I in ('call "%PHP_EXE%" -r "echo gethostbyname(gethostname());"') do set "RED_IP=%%I"
echo Aplicacion de pruebas disponible en esta red.
echo Direccion: http://%RED_IP%:8097/View/login.php
echo Para cerrar el servidor: Ctrl+C.
start "" http://%RED_IP%:8097/View/login.php
"%PHP_EXE%" %SQLITE_OPTION% %ALMACEN_OPTIONS% -S %RED_IP%:8097 -t . router-red-local.php
