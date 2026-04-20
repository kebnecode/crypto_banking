<?php
require_once 'config.php';

// Handle login form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = sanitizeInput($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $walletAddress = sanitizeInput($_POST['wallet_address'] ?? '');
    $remember = isset($_POST['remember']);
    
    $errors = [];
    
    if (empty($username)) {
        $errors[] = "Username or email is required";
    }
    
    if (empty($password)) {
        $errors[] = "Password is required";
    }
    
    if (empty($errors)) {
        // Find user by username or email
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? OR email = ?");
        $stmt->execute([$username, $username]);
        $user = $stmt->fetch();
        
        if ($user && password_verify($password, $user['password_hash'])) {
            // Check if account is active
            if ($user['account_status'] !== 'active') {
                $errors[] = "Account is " . $user['account_status'] . ". Please contact support.";
            } else {
                // Log successful login
                logSecurity($user['id'], 'login', true, ['username' => $username]);
                
                // Set session
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['wallet_address'] = $user['wallet_address'];
                
                // Update last login
                $stmt = $pdo->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
                $stmt->execute([$user['id']]);
                
                // Handle remember me
                if ($remember) {
                    $token = bin2hex(random_bytes(32));
                    $expires = date('Y-m-d H:i:s', strtotime('+30 days'));
                    
                    $stmt = $pdo->prepare("
                        INSERT INTO remember_tokens (user_id, token, expires_at) 
                        VALUES (?, ?, ?)
                        ON DUPLICATE KEY UPDATE token = VALUES(token), expires_at = VALUES(expires_at)
                    ");
                    $stmt->execute([$user['id'], $token, $expires]);
                    
                    setcookie('remember_token', $token, time() + (30 * 24 * 60 * 60), '/', '', false, true);
                }
                
                // Redirect to dashboard
                header('Location: index.php');
                exit;
            }
        } else {
            $errors[] = "Invalid username or password";
            logSecurity(null, 'login', false, ['username' => $username]);
        }
    }
}

// Check for remember me token
if (!isset($_SESSION['user_id']) && isset($_COOKIE['remember_token'])) {
    $token = $_COOKIE['remember_token'];
    $stmt = $pdo->prepare("
        SELECT u.* FROM users u 
        JOIN remember_tokens rt ON u.id = rt.user_id 
        WHERE rt.token = ? AND rt.expires_at > NOW()
    ");
    $stmt->execute([$token]);
    $user = $stmt->fetch();
    
    if ($user) {
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['wallet_address'] = $user['wallet_address'];
        
        // Update last login
        $stmt = $pdo->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
        $stmt->execute([$user['id']]);
        
        header('Location: index.php');
        exit;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - <?php echo APP_NAME; ?></title>
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link href="assets/css/style.css" rel="stylesheet">
    
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .login-container {
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            overflow: hidden;
            max-width: 900px;
            width: 100%;
            animation: slideInUp 0.6s ease-out;
        }
        
        .login-left {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 60px 40px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }
        
        .login-right {
            padding: 60px 40px;
        }
        
        .form-control, .form-select {
            border-radius: 10px;
            border: 2px solid #e0e0e0;
            padding: 12px 15px;
            transition: all 0.3s ease;
        }
        
        .form-control:focus, .form-select:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 0.2rem rgba(102, 126, 234, 0.25);
        }
        
        .btn-login {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            border-radius: 10px;
            padding: 12px 30px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(102, 126, 234, 0.4);
        }
        
        .btn-wallet {
            background: #f8f9fa;
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            padding: 12px 30px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .btn-wallet:hover {
            background: #e9ecef;
            border-color: #667eea;
        }
        
        .feature-icon {
            font-size: 2rem;
            margin-bottom: 15px;
        }
        
        .alert {
            border-radius: 10px;
            animation: slideInDown 0.3s ease-out;
        }
        
        @keyframes slideInUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        @keyframes slideInDown {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .wallet-connect {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 20px;
            margin-top: 20px;
            border: 2px dashed #dee2e6;
        }
        
        .wallet-status {
            display: none;
            padding: 10px;
            border-radius: 8px;
            margin-top: 10px;
        }
        
        .wallet-status.connected {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .wallet-status.error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="row g-0">
            <!-- Left Panel -->
            <div class="col-md-6 login-left">
                <div class="text-center mb-4">
                    <i class="fas fa-university fa-3x mb-3"></i>
                    <h2><?php echo APP_NAME; ?></h2>
                    <p class="lead">Next-Generation Crypto Banking</p>
                </div>
                
                <div class="mt-4">
                    <div class="d-flex align-items-center mb-3">
                        <i class="fas fa-shield-alt feature-icon me-3"></i>
                        <div>
                            <h5 class="mb-0">Bank-Grade Security</h5>
                            <small>Multi-layer protection for your assets</small>
                        </div>
                    </div>
                    
                    <div class="d-flex align-items-center mb-3">
                        <i class="fab fa-bitcoin feature-icon me-3"></i>
                        <div>
                            <h5 class="mb-0">Crypto Integration</h5>
                            <small>Seamless blockchain transactions</small>
                        </div>
                    </div>
                    
                    <div class="d-flex align-items-center mb-3">
                        <i class="fas fa-chart-line feature-icon me-3"></i>
                        <div>
                            <h5 class="mb-0">Smart Investments</h5>
                            <small>AI-powered portfolio management</small>
                        </div>
                    </div>
                    
                    <div class="d-flex align-items-center">
                        <i class="fas fa-mobile-alt feature-icon me-3"></i>
                        <div>
                            <h5 class="mb-0">Mobile First</h5>
                            <small>Bank anywhere, anytime</small>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Right Panel -->
            <div class="col-md-6 login-right">
                <h3 class="mb-4">Welcome Back</h3>
                
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger" role="alert">
                        <?php foreach ($errors as $error): ?>
                            <div><?php echo htmlspecialchars($error); ?></div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                
                <form method="POST" id="loginForm">
                    <div class="mb-3">
                        <label for="username" class="form-label">Username or Email</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-user"></i></span>
                            <input type="text" class="form-control" id="username" name="username" 
                                   value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>" required>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label for="password" class="form-label">Password</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-lock"></i></span>
                            <input type="password" class="form-control" id="password" name="password" required>
                            <button class="btn btn-outline-secondary" type="button" id="togglePassword">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="remember" name="remember">
                            <label class="form-check-label" for="remember">
                                Remember me for 30 days
                            </label>
                        </div>
                    </div>
                    
                    <div class="d-grid gap-2 mb-3">
                        <button type="submit" class="btn btn-primary btn-login">
                            <i class="fas fa-sign-in-alt me-2"></i>Sign In
                        </button>
                    </div>
                    
                    <div class="text-center mb-3">
                        <small>OR</small>
                    </div>
                    
                    <div class="wallet-connect">
                        <h6><i class="fab fa-ethereum me-2"></i>Connect Wallet</h6>
                        <input type="text" class="form-control mb-2" id="walletAddress" name="wallet_address" 
                               placeholder="0x..." maxlength="42">
                        <button type="button" class="btn btn-wallet w-100" id="connectWallet">
                            <i class="fab fa-ethereum me-2"></i>Connect MetaMask
                        </button>
                        <div class="wallet-status" id="walletStatus"></div>
                    </div>
                </form>
                
                <hr class="my-4">
                
                <div class="text-center">
                    <p class="mb-2">
                        <a href="forgot-password.php" class="text-decoration-none">Forgot Password?</a>
                    </p>
                    <p class="mb-0">
                        Don't have an account? 
                        <a href="register.php" class="text-decoration-none fw-bold">Sign Up</a>
                    </p>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- Web3.js for wallet connection -->
    <script src="https://cdn.jsdelivr.net/npm/web3@1.7.4/dist/web3.min.js"></script>
    
    <script>
        // Toggle password visibility
        document.getElementById('togglePassword').addEventListener('click', function() {
            const passwordInput = document.getElementById('password');
            const icon = this.querySelector('i');
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                passwordInput.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        });
        
        // Wallet connection
        let web3;
        let connectedAccount = null;
        
        document.getElementById('connectWallet').addEventListener('click', async function() {
            const statusDiv = document.getElementById('walletStatus');
            
            if (typeof window.ethereum !== 'undefined') {
                try {
                    // Request account access
                    const accounts = await window.ethereum.request({ 
                        method: 'eth_requestAccounts' 
                    });
                    
                    if (accounts.length > 0) {
                        connectedAccount = accounts[0];
                        document.getElementById('walletAddress').value = connectedAccount;
                        
                        statusDiv.className = 'wallet-status connected';
                        statusDiv.innerHTML = '<i class="fas fa-check-circle me-2"></i>Wallet connected: ' + connectedAccount;
                        statusDiv.style.display = 'block';
                        
                        // Initialize Web3
                        web3 = new Web3(window.ethereum);
                        
                        // Get network
                        const network = await web3.eth.net.getId();
                        console.log('Connected to network:', network);
                    }
                } catch (error) {
                    statusDiv.className = 'wallet-status error';
                    statusDiv.innerHTML = '<i class="fas fa-exclamation-circle me-2"></i>Connection failed: ' + error.message;
                    statusDiv.style.display = 'block';
                }
            } else {
                statusDiv.className = 'wallet-status error';
                statusDiv.innerHTML = '<i class="fas fa-exclamation-circle me-2"></i>MetaMask not detected. Please install MetaMask.';
                statusDiv.style.display = 'block';
            }
        });
        
        // Auto-validate wallet address
        document.getElementById('walletAddress').addEventListener('input', function() {
            const address = this.value;
            const statusDiv = document.getElementById('walletStatus');
            
            if (address.length === 42 && address.startsWith('0x')) {
                // Basic validation
                statusDiv.className = 'wallet-status connected';
                statusDiv.innerHTML = '<i class="fas fa-check-circle me-2"></i>Valid wallet address format';
                statusDiv.style.display = 'block';
            } else if (address.length > 0) {
                statusDiv.className = 'wallet-status error';
                statusDiv.innerHTML = '<i class="fas fa-exclamation-circle me-2"></i>Invalid wallet address format';
                statusDiv.style.display = 'block';
            } else {
                statusDiv.style.display = 'none';
            }
        });
        
        // Form submission animation
        document.getElementById('loginForm').addEventListener('submit', function() {
            const submitBtn = this.querySelector('button[type="submit"]');
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Signing in...';
            submitBtn.disabled = true;
        });
    </script>
</body>
</html>
