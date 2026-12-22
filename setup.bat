@echo off
rem Run once. Makes the local test database and the first admin.
cd /d "%~dp0"
set "PHP_INI_SCAN_DIR=%~dp0dev\php"
php artisan migrate --force || goto :failed
php artisan team:admin || goto :failed
echo.
echo Ready. Now open start.bat
pause
exit /b 0
:failed
echo.
echo Setup did not finish. Read the message above.
pause
exit /b 1
