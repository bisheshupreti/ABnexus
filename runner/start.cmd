@echo off
cd /d "%~dp0"
if not exist .env (
  echo Run C:\xampp\php\php.exe ..\tools\setup.php first.
  pause
  exit /b 1
)
docker compose --profile build build
if errorlevel 1 goto failed
docker compose up -d controller
if errorlevel 1 goto failed
echo ABnexus code runner started. Run the health check in README.md.
pause
exit /b 0
:failed
echo Start Docker Desktop with Linux containers, then try again.
pause
exit /b 1
