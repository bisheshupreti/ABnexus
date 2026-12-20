@echo off
setlocal
cd /d "%~dp0"
rem Finds PHP, then installs or upgrades the ABnexus database and lessons.
rem Set ABNEXUS_PHP to a full php.exe path to override the search.
set "PHP_EXE=%ABNEXUS_PHP%"
if defined PHP_EXE if exist "%PHP_EXE%" goto found
set "PHP_EXE=C:\xampp\php\php.exe"
if exist "%PHP_EXE%" goto found
for %%P in (php.exe) do set "PHP_EXE=%%~$PATH:P"
if defined PHP_EXE if exist "%PHP_EXE%" goto found
echo PHP was not found. Install XAMPP, or set ABNEXUS_PHP to the full path of php.exe.
pause
exit /b 1

:found
echo Using %PHP_EXE%
"%PHP_EXE%" tools\setup.php
if errorlevel 1 goto failed
echo.
"%PHP_EXE%" tools\check.php
echo.
echo Setup finished. Next: ADMIN_SETUP.cmd, then runner\start.cmd for Python/C execution.
pause
exit /b 0

:failed
echo.
echo Setup did not finish. Start MySQL in XAMPP and check backend\config\local.php, then run this file again.
pause
exit /b 1
