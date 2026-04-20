<?php
// Database Configuration
define('DB_HOST', 'localhost');
define('DB_NAME', 'crypto_banking');
define('DB_USER', 'root');
define('DB_PASS', '');

// Application Configuration
define('APP_NAME', 'CryptoBank');
define('APP_URL', 'http://localhost/crypto_banking');
define('APP_VERSION', '1.0.0');

// Security Configuration
define('JWT_SECRET', 'your-super-secret-jwt-key-change-this-in-production');
define('ENCRYPTION_KEY', 'your-32-character-encryption-key');
define('HASH_ALGO', 'sha256');

// Paystack Configuration
define('PAYSTACK_PUBLIC_KEY', 'pk_test_your-paystack-public-key');
define('PAYSTACK_SECRET_KEY', 'sk_test_your-paystack-secret-key');
define('PAYSTACK_CALLBACK_URL', APP_URL . '/payment/callback');

// Blockchain Configuration
define('INFURA_PROJECT_ID', 'your-infura-project-id');
define('INFURA_PROJECT_SECRET', 'your-infura-project-secret');
define('ETHEREUM_NETWORK', 'goerli'); // Change to 'mainnet' for production

// Email Configuration
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_USERNAME', 'your-email@gmail.com');
define('SMTP_PASSWORD', 'your-app-password');
define('FROM_EMAIL', 'noreply@cryptobank.com');
define('FROM_NAME', 'CryptoBank');

// Session Configuration
ini_set('session.cookie_httponly', 1);
ini_set('session.cookie_secure', 0); // Set to 1 for HTTPS
ini_set('session.use_strict_mode', 1);

// Error Reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Timezone
date_default_timezone_set('UTC');

// Autoloader
spl_autoload_register(function ($class) {
    $prefix = 'CryptoBank\\';
    $base_dir = __DIR__ . '/src/';
    
    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }
    
    $relative_class = substr($class, $len);
    $file = $base_dir . str_replace('\\', '/', $relative_class) . '.php';
    
    if (file_exists($file)) {
        require $file;
    }
});

// Database Connection
try {
    $pdo = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4", DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

// Helper Functions
function generateReference($length = 16) {
    return strtoupper(substr(md5(uniqid(mt_rand(), true)), 0, $length));
}

function encrypt($data) {
    $key = hash('sha256', ENCRYPTION_KEY, true);
    $iv = openssl_random_pseudo_bytes(16);
    $encrypted = openssl_encrypt($data, 'AES-256-CBC', $key, 0, $iv);
    return base64_encode($iv . $encrypted);
}

function decrypt($data) {
    $key = hash('sha256', ENCRYPTION_KEY, true);
    $data = base64_decode($data);
    $iv = substr($data, 0, 16);
    $encrypted = substr($data, 16);
    return openssl_decrypt($encrypted, 'AES-256-CBC', $key, 0, $iv);
}

function sanitizeInput($input) {
    return htmlspecialchars(strip_tags(trim($input)), ENT_QUOTES, 'UTF-8');
}

function validateEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function validateWalletAddress($address) {
    return preg_match('/^0x[a-fA-F0-9]{40}$/', $address) === 1;
}

function generateJWT($payload) {
    $header = json_encode(['typ' => 'JWT', 'alg' => 'HS256']);
    $payload = json_encode($payload);
    
    $headerEncoded = base64url_encode($header);
    $payloadEncoded = base64url_encode($payload);
    
    $signature = hash_hmac('sha256', $headerEncoded . "." . $payloadEncoded, JWT_SECRET, true);
    $signatureEncoded = base64url_encode($signature);
    
    return $headerEncoded . "." . $payloadEncoded . "." . $signatureEncoded;
}

function verifyJWT($jwt) {
    $parts = explode('.', $jwt);
    if (count($parts) !== 3) return false;
    
    $header = base64_decode($parts[0]);
    $payload = base64_decode($parts[1]);
    $signature = $parts[2];
    
    $headerEncoded = base64url_encode($header);
    $payloadEncoded = base64url_encode($payload);
    
    $expectedSignature = hash_hmac('sha256', $headerEncoded . "." . $payloadEncoded, JWT_SECRET, true);
    $signatureValid = hash_equals(base64_decode($signature), $expectedSignature);
    
    if (!$signatureValid) return false;
    
    return json_decode($payload, true);
}

function base64url_encode($data) {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function logSecurity($userId, $action, $success, $details = null) {
    global $pdo;
    
    $stmt = $pdo->prepare("
        INSERT INTO security_logs (user_id, action, ip_address, user_agent, success, details)
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    
    $stmt->execute([
        $userId,
        $action,
        $_SERVER['REMOTE_ADDR'] ?? null,
        $_SERVER['HTTP_USER_AGENT'] ?? null,
        $success,
        json_encode($details)
    ]);
}

function sendEmail($to, $subject, $message) {
    $headers = [
        'From: ' . FROM_NAME . ' <' . FROM_EMAIL . '>',
        'MIME-Version: 1.0',
        'Content-Type: text/html; charset=UTF-8'
    ];
    
    return mail($to, $subject, $message, implode("\r\n", $headers));
}

function formatMoney($amount, $currency = 'USD') {
    return number_format($amount, 2) . ' ' . $currency;
}

function formatCrypto($amount, $decimals = 8) {
    return number_format($amount, $decimals, '.', '');
}

function isAjaxRequest() {
    return !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && 
           strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
}

function jsonResponse($data, $status = 200) {
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

function requireLogin() {
    if (!isset($_SESSION['user_id'])) {
        if (isAjaxRequest()) {
            jsonResponse(['error' => 'Authentication required'], 401);
        } else {
            header('Location: /login.php');
            exit;
        }
    }
}

function generateOTP() {
    return str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);
}

function verifyOTP($userId, $otp) {
    global $pdo;
    
    $stmt = $pdo->prepare("
        SELECT * FROM otp_codes 
        WHERE user_id = ? AND code = ? AND expires_at > NOW() AND used = FALSE
        ORDER BY created_at DESC LIMIT 1
    ");
    
    $stmt->execute([$userId, $otp]);
    $otpRecord = $stmt->fetch();
    
    if ($otpRecord) {
        $stmt = $pdo->prepare("UPDATE otp_codes SET used = TRUE WHERE id = ?");
        $stmt->execute([$otpRecord['id']]);
        return true;
    }
    
    return false;
}

// Start session with proper path
session_save_path(__DIR__ . '/sessions');
session_start();
?>
