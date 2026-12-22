@echo off
rem Starts the team login and the client links on this PC. Close this window to stop.
cd /d "%~dp0"
set "PHP_INI_SCAN_DIR=%~dp0dev\php"
if not exist storage\sites\live mkdir storage\sites\live
php artisan migrate --force || (pause & exit /b 1)
echo.
echo Team login:   http://localhost:8000
echo Client links: http://127.0.0.1:8001/project-name
echo.
start "" http://localhost:8000
start /b php -S 127.0.0.1:8001 -t storage\sites\live dev\projects-server.php >nul 2>&1
php artisan serve --host=localhost --port=8000 --no-reload
