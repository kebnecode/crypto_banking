<?php
// Crypto Banking Setup Script
// This script helps users set up the application properly

echo "=== Crypto Banking Setup Wizard ===\n\n";

// Check PHP version
echo "Checking PHP Requirements...\n";
$phpVersion = PHP_VERSION;
$requiredVersion = '8.0.0';

if (version_compare($phpVersion, $requiredVersion, '>=')) {
    echo "✓ PHP Version: $phpVersion (Required: >= $requiredVersion)\n";
} else {
    echo "✗ PHP Version: $phpVersion (Required: >= $requiredVersion)\n";
    echo "Please upgrade PHP to version $requiredVersion or higher\n";
    exit(1);
}

// Check required extensions
echo "\nChecking PHP Extensions...\n";
$requiredExtensions = [
    'pdo' => 'Database access',
    'pdo_mysql' => 'MySQL driver',
    'openssl' => 'Encryption',
    'json' => 'JSON handling',
    'curl' => 'HTTP requests',
    'mbstring' => 'Multi-byte strings',
    'session' => 'Session management'
];

$missingExtensions = [];
foreach ($requiredExtensions as $ext => $description) {
    if (extension_loaded($ext)) {
        echo "✓ $ext - $description\n";
    } else {
        echo "✗ $ext - $description (MISSING)\n";
        $missingExtensions[] = $ext;
    }
}

if (!empty($missingExtensions)) {
    echo "\nPlease install missing PHP extensions:\n";
    foreach ($missingExtensions as $ext) {
        echo "  php -m install $ext\n";
    }
    exit(1);
}

// Check file permissions
echo "\nChecking File Permissions...\n";
$writableDirs = ['sessions', 'logs', 'uploads'];
foreach ($writableDirs as $dir) {
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
        echo "✓ Created directory: $dir\n";
    }
    
    if (is_writable($dir)) {
        echo "✓ $dir is writable\n";
    } else {
        echo "✗ $dir is not writable\n";
    }
}

// Generate secure configuration
echo "\nGenerating Secure Configuration...\n";

// Generate random secrets
$jwtSecret = bin2hex(random_bytes(32));
$encryptionKey = bin2hex(random_bytes(32));
$dbPass = bin2hex(random_bytes(16));

echo "Generated security keys:\n";
echo "JWT_SECRET = $jwtSecret\n";
echo "ENCRYPTION_KEY = $encryptionKey\n";
echo "DB_PASS = $dbPass\n";

// Create .env file template
$envTemplate = "# Crypto Banking Environment Configuration\n";
$envTemplate .= "# Generated on " . date('Y-m-d H:i:s') . "\n\n";
$envTemplate .= "# Database Configuration\n";
$envTemplate .= "DB_HOST=localhost\n";
$envTemplate .= "DB_NAME=crypto_banking\n";
$envTemplate .= "DB_USER=root\n";
$envTemplate .= "DB_PASS=$dbPass\n\n";
$envTemplate .= "# Security Keys\n";
$envTemplate .= "JWT_SECRET=$jwtSecret\n";
$envTemplate .= "ENCRYPTION_KEY=$encryptionKey\n\n";
$envTemplate .= "# Paystack Configuration\n";
$envTemplate .= "PAYSTACK_PUBLIC_KEY=your_paystack_public_key\n";
$envTemplate .= "PAYSTACK_SECRET_KEY=your_paystack_secret_key\n";
$envTemplate .= "PAYSTACK_CALLBACK_URL=" . (isset($_SERVER['HTTPS']) ? 'https' : 'http') . "://$_SERVER[HTTP_HOST]/payment/callback\n\n";
$envTemplate .= "# Blockchain Configuration\n";
$envTemplate .= "INFURA_PROJECT_ID=your_infura_project_id\n";
$envTemplate .= "ETHEREUM_NETWORK=goerli\n\n";
$envTemplate .= "# Email Configuration\n";
$envTemplate .= "SMTP_HOST=smtp.gmail.com\n";
$envTemplate .= "SMTP_PORT=587\n";
$envTemplate .= "SMTP_USERNAME=your-email@gmail.com\n";
$envTemplate .= "SMTP_PASSWORD=your-app-password\n";

if (file_put_contents('.env', $envTemplate)) {
    echo "✓ Created .env configuration file\n";
} else {
    echo "✗ Failed to create .env file\n";
}

// Create database setup script
echo "\nCreating Database Setup Script...\n";
$dbSetupScript = "-- Crypto Banking Database Setup\n";
$dbSetupScript .= "-- Run this script in your MySQL client\n\n";
$dbSetupScript .= "CREATE DATABASE IF NOT EXISTS crypto_banking;\n";
$dbSetupScript .= "USE crypto_banking;\n\n";
$dbSetupScript .= "-- Import the main schema from database.sql\n";

if (file_put_contents('database-setup.sql', $dbSetupScript)) {
    echo "✓ Created database-setup.sql\n";
} else {
    echo "✗ Failed to create database setup script\n";
}

// Create Apache .htaccess
echo "\nCreating .htaccess for Apache...\n";
$htaccessContent = "# Crypto Banking .htaccess\n";
$htaccessContent .= "RewriteEngine On\n";
$htaccessContent .= "RewriteCond %{REQUEST_FILENAME} !-f\n";
$htaccessContent .= "RewriteCond %{REQUEST_FILENAME} !-d\n";
$htaccessContent .= "RewriteRule ^(.*)$ index.php [QSA,L]\n\n";
$htaccessContent .= "# Security Headers\n";
$htaccessContent .= "<IfModule mod_headers.c>\n";
$htaccessContent .= "    Header always set X-Frame-Options DENY\n";
$htaccessContent .= "    Header always set X-Content-Type-Options nosniff\n";
$htaccessContent .= "    Header always set X-XSS-Protection \"1; mode=block\"\n";
$htaccessContent .= "    Header always set Referrer-Policy \"strict-origin-when-cross-origin\"\n";
$htaccessContent .= "    Header always set Content-Security-Policy \"default-src 'self' 'unsafe-inline' 'unsafe-eval'; script-src 'self' 'unsafe-inline' 'unsafe-eval';\"\n";
$htaccessContent .= "</IfModule>\n\n";
$htaccessContent .= "# PHP Settings\n";
$htaccessContent .= "<IfModule mod_php.c>\n";
$htaccessContent .= "    php_flag display_errors Off\n";
$htaccessContent .= "    php_flag log_errors On\n";
$htaccessContent .= "    php_value max_execution_time 300\n";
$htaccessContent .= "    php_value memory_limit 256M\n";
$htaccessContent .= "    php_value upload_max_filesize 10M\n";
$htaccessContent .= "    php_value post_max_size 10M\n";
$htaccessContent .= "</IfModule>";

if (file_put_contents('.htaccess', $htaccessContent)) {
    echo "✓ Created .htaccess file\n";
} else {
    echo "✗ Failed to create .htaccess file\n";
}

// Create nginx configuration
echo "\nCreating nginx configuration...\n";
$nginxConfig = "# Crypto Banking nginx Configuration\n";
$nginxConfig .= "# Add this to your nginx site configuration\n\n";
$nginxConfig .= "server {\n";
$nginxConfig .= "    listen 80;\n";
$nginxConfig .= "    server_name your-domain.com;\n";
$nginxConfig .= "    root " . __DIR__ . ";\n";
$nginxConfig .= "    index index.php index.html;\n\n";
$nginxConfig .= "    location / {\n";
$nginxConfig .= "        try_files $uri $uri/ /index.php?$query_string;\n";
$nginxConfig .= "    }\n\n";
$nginxConfig .= "    location ~ \\.php$ {\n";
$nginxConfig .= "        fastcgi_pass unix:/var/run/php/php8.1-fpm.sock;\n";
$nginxConfig .= "        fastcgi_index index.php;\n";
$nginxConfig .= "        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;\n";
$nginxConfig .= "        include fastcgi_params;\n";
$nginxConfig .= "    }\n\n";
$nginxConfig .= "    # Security Headers\n";
$nginxConfig .= "    add_header X-Frame-Options DENY;\n";
$nginxConfig .= "    add_header X-Content-Type-Options nosniff;\n";
$nginxConfig .= "    add_header X-XSS-Protection \"1; mode=block\";\n";
$nginxConfig .= "    add_header Referrer-Policy \"strict-origin-when-cross-origin\";\n";
$nginxConfig .= "}\n";

if (file_put_contents('nginx.conf', $nginxConfig)) {
    echo "✓ Created nginx.conf\n";
} else {
    echo "✗ Failed to create nginx.conf\n";
}

// Create startup script
echo "\nCreating startup scripts...\n";

// Windows startup script
$windowsScript = "@echo off\n";
$windowsScript .= "echo Starting Crypto Banking Development Server...\n\n";
$windowsScript .= "REM Check if PHP is available\n";
$windowsScript .= "php --version >nul 2>&1\n";
$windowsScript .= "if %errorlevel% neq 0 (\n";
$windowsScript .= "    echo ERROR: PHP is not installed or not in PATH\n";
$windowsScript .= "    pause\n";
$windowsScript .= "    exit /b 1\n";
$windowsScript .= ")\n\n";
$windowsScript .= "REM Start PHP built-in server\n";
$windowsScript .= "echo Server will be available at: http://localhost:8080\n";
$windowsScript .= "echo Press Ctrl+C to stop the server\n";
$windowsScript .= "echo.\n";
$windowsScript .= "php -S localhost:8080 -t public\n";

if (file_put_contents('start-windows.bat', $windowsScript)) {
    echo "✓ Created start-windows.bat\n";
}

// Linux/Mac startup script
$unixScript = "#!/bin/bash\n";
$unixScript .= "echo \"Starting Crypto Banking Development Server...\"\n\n";
$unixScript .= "# Check if PHP is available\n";
$unixScript .= "if ! command -v php &> /dev/null; then\n";
$unixScript .= "    echo \"ERROR: PHP is not installed\"\n";
$unixScript .= "    exit 1\n";
$unixScript .= "fi\n\n";
$unixScript .= "# Start PHP built-in server\n";
$unixScript .= "echo \"Server will be available at: http://localhost:8080\"\n";
$unixScript .= "echo \"Press Ctrl+C to stop the server\"\n";
$unixScript .= "echo \"\"\n";
$unixScript .= "php -S localhost:8080 -t public\n";

if (file_put_contents('start-unix.sh', $unixScript)) {
    chmod('start-unix.sh', 0755);
    echo "✓ Created start-unix.sh\n";
}

// Final instructions
echo "\n=== Setup Complete! ===\n\n";
echo "Next Steps:\n";
echo "1. Configure your database and update .env file\n";
echo "2. Import the database schema: mysql -u root -p crypto_banking < database.sql\n";
echo "3. Update Paystack and blockchain configuration in .env\n";
echo "4. Start the development server:\n";
echo "   - Windows: run start-windows.bat\n";
echo "   - Linux/Mac: ./start-unix.sh\n";
echo "   - Or manually: php -S localhost:8080 -t public\n";
echo "5. Open your browser and navigate to: http://localhost:8080\n\n";
echo "Default Login Credentials:\n";
echo "Username: admin\n";
echo "Password: admin123\n\n";
echo "Security Notes:\n";
echo "- Change default passwords immediately\n";
echo "- Use HTTPS in production\n";
echo "- Keep your API keys secure\n";
echo "- Regularly update dependencies\n\n";
echo "=== Ready to Launch! ===\n";
?>
