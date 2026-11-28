@echo off
setlocal enabledelayedexpansion

rem Run the PHPUnit suite:  tests\run-tests.bat [phpunit args]
rem Finds a PHP binary automatically; override with PHP_BIN.

set "PHP=%PHP_BIN%"

if not defined PHP (
  for /f "usebackq delims=" %%p in (`powershell -NoProfile -Command "$ErrorActionPreference='SilentlyContinue'; Get-ChildItem (Join-Path $env:APPDATA 'Local\lightning-services') -Directory -Filter 'php-8*' | Sort-Object Name -Descending | ForEach-Object { $exe = Join-Path $_.FullName 'bin\win64\php.exe'; if (Test-Path $exe) { $exe; break } }"`) do set "PHP=%%p"
)

if not defined PHP (
  for /f "delims=" %%p in ('where php 2^>nul') do if not defined PHP set "PHP=%%p"
)

if not defined PHP (
  echo [tests] Could not find php.exe. Set PHP_BIN to the binary you want to use.
  exit /b 1
)

for %%i in ("%PHP%") do set "PHP_DIR=%%~dpi"
set "EXT_DIR=%PHP_DIR%ext"

rem Only pass -d extension when the module is not already enabled by php.ini.
set "EXT_FLAGS="
"%PHP%" -r "exit(extension_loaded('mbstring')?0:1)" >nul 2>&1
if errorlevel 1 set "EXT_FLAGS=%EXT_FLAGS% -d extension=mbstring"
"%PHP%" -r "exit(extension_loaded('mysqli')?0:1)" >nul 2>&1
if errorlevel 1 set "EXT_FLAGS=%EXT_FLAGS% -d extension=mysqli"

if not exist "%~dp0bin\phpunit.phar" (
  echo [tests] phpunit.phar is missing. Download it once:
  echo         curl -L -o "%~dp0bin\phpunit.phar" https://phar.phpunit.de/phpunit-9.phar
  exit /b 1
)

echo [tests] PHP: %PHP%
"%PHP%" -d extension_dir="%EXT_DIR%" %EXT_FLAGS% -d memory_limit=1G "%~dp0bin\phpunit.phar" -c "%~dp0..\phpunit.xml.dist" %*
exit /b %ERRORLEVEL%
