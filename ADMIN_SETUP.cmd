@echo off
setlocal
cd /d "%~dp0"
rem Use an absolute path; WindowsPowerShell may be missing from PATH.
set "ABNEXUS_POWERSHELL=%SystemRoot%\System32\WindowsPowerShell\v1.0\powershell.exe"
rem A 32-bit launcher on 64-bit Windows can reach native PowerShell here.
if exist "%SystemRoot%\Sysnative\WindowsPowerShell\v1.0\powershell.exe" set "ABNEXUS_POWERSHELL=%SystemRoot%\Sysnative\WindowsPowerShell\v1.0\powershell.exe"
if exist "%ABNEXUS_POWERSHELL%" goto run_admin_setup
rem Also support the standard PowerShell 7 installation location.
set "ABNEXUS_POWERSHELL=%ProgramFiles%\PowerShell\7\pwsh.exe"
if exist "%ABNEXUS_POWERSHELL%" goto run_admin_setup
echo PowerShell was not found in its standard Windows installation folders.
echo See the administrator setup troubleshooting section in docs\ADMIN_GUIDE.md.
pause
exit /b 1

:run_admin_setup
"%ABNEXUS_POWERSHELL%" -NoProfile -ExecutionPolicy Bypass -File "%~dp0tools\create-admin.ps1"
set "ABNEXUS_ADMIN_EXIT=%ERRORLEVEL%"
if not "%ABNEXUS_ADMIN_EXIT%"=="0" echo Administrator setup did not finish. Read the error above.
pause
exit /b %ABNEXUS_ADMIN_EXIT%
