@echo off
setlocal enabledelayedexpansion

cd /d "%~dp0"

REM Prioritize Laravel Herd PHP 8.4 and Composer over older global PHP (e.g. XAMPP)
if exist "%USERPROFILE%\.config\herd\bin" (
    set "PATH=%USERPROFILE%\.config\herd\bin;%PATH%"
)

echo === Makan Backend Local Server (Laravel Herd) ===
call php -v
if errorlevel 1 (
    echo [ERROR] PHP not found. Please ensure Laravel Herd is installed.
    pause
    exit /b 1
)

if not exist ".env" (
    echo [INFO] Creating .env from .env.example...
    copy /y ".env.example" ".env" >nul
    call php artisan key:generate --no-interaction
)

if not exist "vendor\spatie\laravel-medialibrary" (
    echo [INFO] Installing missing Composer dependencies...
    call composer install --no-interaction
    if errorlevel 1 (
        echo [ERROR] composer install failed.
        pause
        exit /b 1
    )
)

if not exist "database\database.sqlite" (
    echo [INFO] Creating database\database.sqlite...
    type nul > "database\database.sqlite"
)

echo [INFO] Running migrations...
call php artisan migrate --force --no-interaction
if errorlevel 1 (
    echo [ERROR] Migration failed.
    pause
    exit /b 1
)

if not exist "public\storage" (
    echo [INFO] Linking storage...
    call php artisan storage:link --no-interaction >nul 2>&1
)

echo.
echo [READY] Starting API server at http://localhost:8000
echo         Frontend API URL: http://localhost:8000/api/v1
echo.
call php -d upload_max_filesize=20M -d post_max_size=25M artisan serve --host=127.0.0.1 --port=8000
