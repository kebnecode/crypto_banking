#!/bin/bash
echo "Starting Crypto Banking Development Server..."

# Check if PHP is available
if ! command -v php &> /dev/null; then
    echo "ERROR: PHP is not installed"
    exit 1
fi

# Start PHP built-in server
echo "Server will be available at: http://localhost:8080"
echo "Press Ctrl+C to stop the server"
echo ""
php -S localhost:8080 -t public
