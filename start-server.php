<?php
// Simple server starter for Crypto Banking
echo "Starting Crypto Banking Development Server...\n";
echo "Server will be available at: http://localhost:8080\n";
echo "Default Login: admin / admin123\n";
echo "Press Ctrl+C to stop the server\n";
echo "========================================\n";

// Start PHP built-in server
$host = 'localhost';
$port = 8080;
$docroot = __DIR__;

$command = "php -S {$host}:{$port} -t {$docroot}";
echo "Executing: {$command}\n";

// Execute the server
passthru($command);
?>
