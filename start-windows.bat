@echo off
echo Starting Crypto Banking Development Server...

REM Check if PHP is available
php --version >nul 2>&1
if %errorlevel% neq 0 (
    echo ERROR: PHP is not installed or not in PATH
    pause
    exit /b 1
)

REM Start PHP built-in server
echo Server will be available at: http://localhost:8080
echo Press Ctrl+C to stop the server
echo.
php -S localhost:8080 -t public
