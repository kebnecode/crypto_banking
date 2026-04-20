<?php
require_once 'config.php';

// Handle registration form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = sanitizeInput($_POST['username'] ?? '');
    $email = sanitizeInput($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    $fullName = sanitizeInput($_POST['full_name'] ?? '');
    $phone = sanitizeInput($_POST['phone'] ?? '');
    $walletAddress = sanitizeInput($_POST['wallet_address'] ?? '');
    $terms = isset($_POST['terms']);
    
    $errors = [];
    
    // Validation
    if (empty($username)) {
        $errors[] = "Username is required";
    } elseif (strlen($username) < 3) {
        $errors[] = "Username must be at least 3 characters";
    } elseif (!preg_match('/^[a-zA-Z0-9_]+$/', $username)) {
        $errors[] = "Username can only contain letters, numbers, and underscores";
    }
    
    if (empty($email)) {
        $errors[] = "Email is required";
    } elseif (!validateEmail($email)) {
        $errors[] = "Invalid email format";
    }
    
    if (empty($password)) {
        $errors[] = "Password is required";
    } elseif (strlen($password) < 8) {
        $errors[] = "Password must be at least 8 characters";
    } elseif (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&])[A-Za-z\d@$!%*?&]/', $password)) {
        $errors[] = "Password must contain uppercase, lowercase, number, and special character";
    }
    
    if ($password !== $confirmPassword) {
        $errors[] = "Passwords do not match";
    }
    
    if (empty($fullName)) {
        $errors[] = "Full name is required";
    }
    
    if (!empty($walletAddress) && !validateWalletAddress($walletAddress)) {
        $errors[] = "Invalid wallet address format";
    }
    
    if (!$terms) {
        $errors[] = "You must agree to the terms and conditions";
    }
    
    // Check if username or email already exists
    if (empty($errors)) {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
        $stmt->execute([$username, $email]);
        if ($stmt->fetch()) {
            $errors[] = "Username or email already exists";
        }
    }
    
    // If no errors, create user
    if (empty($errors)) {
        try {
            $pdo->beginTransaction();
            
            // Hash password
            $passwordHash = password_hash($password, PASSWORD_ARGON2ID);
            
            // Insert user
            $stmt = $pdo->prepare("
                INSERT INTO users (username, email, password_hash, full_name, phone, wallet_address)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$username, $email, $passwordHash, $fullName, $phone, $walletAddress]);
            
            $userId = $pdo->lastInsertId();
            
            // Create default checking account
            $accountNumber = 'CRY' . str_pad($userId, 8, '0', STR_PAD_LEFT);
            $stmt = $pdo->prepare("
                INSERT INTO accounts (user_id, account_number, account_type, currency, balance)
                VALUES (?, ?, 'checking', 'USD', 0.00)
            ");
            $stmt->execute([$userId, $accountNumber]);
            
            // Create default crypto wallets
            $stmt = $pdo->prepare("SELECT id FROM cryptocurrencies WHERE symbol IN ('BTC', 'ETH')");
            $stmt->execute();
            $cryptos = $stmt->fetchAll();
            
            foreach ($cryptos as $crypto) {
                $stmt = $pdo->prepare("
                    INSERT INTO crypto_wallets (user_id, crypto_id, wallet_address)
                    VALUES (?, ?, ?)
                ");
                $stmt->execute([$userId, $crypto['id'], $walletAddress ?: '0x0000000000000000000000000000000000000000']);
            }
            
            // Log registration
            logSecurity($userId, 'registration', true, ['username' => $username, 'email' => $email]);
            
            // Send welcome email
            $welcomeEmail = "
                <h2>Welcome to " . APP_NAME . "!</h2>
                <p>Thank you for registering with us. Your account has been created successfully.</p>
                <p><strong>Account Details:</strong></p>
                <ul>
                    <li>Username: $username</li>
                    <li>Account Number: $accountNumber</li>
                </ul>
                <p>Please keep your credentials secure and do not share them with anyone.</p>
                <p>Best regards,<br>" . APP_NAME . " Team</p>
            ";
            
            sendEmail($email, 'Welcome to ' . APP_NAME, $welcomeEmail);
            
            $pdo->commit();
            
            // Auto-login user
            $_SESSION['user_id'] = $userId;
            $_SESSION['username'] = $username;
            $_SESSION['wallet_address'] = $walletAddress;
            
            header('Location: index.php');
            exit;
            
        } catch (Exception $e) {
            $pdo->rollback();
            $errors[] = "Registration failed. Please try again.";
            logSecurity(null, 'registration', false, ['error' => $e->getMessage()]);
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - <?php echo APP_NAME; ?></title>
    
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
            padding: 20px 0;
        }
        
        .register-container {
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            max-width: 800px;
            width: 100%;
            animation: slideInUp 0.6s ease-out;
        }
        
        .register-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 40px;
            border-radius: 20px 20px 0 0;
            text-align: center;
        }
        
        .register-body {
            padding: 40px;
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
        
        .btn-register {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            border-radius: 10px;
            padding: 12px 30px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .btn-register:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(102, 126, 234, 0.4);
        }
        
        .password-strength {
            height: 5px;
            border-radius: 3px;
            margin-top: 5px;
            transition: all 0.3s ease;
        }
        
        .strength-weak { background: #dc3545; width: 33%; }
        .strength-medium { background: #ffc107; width: 66%; }
        .strength-strong { background: #28a745; width: 100%; }
        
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
        
        .requirements {
            font-size: 0.85rem;
            color: #6c757d;
        }
        
        .requirements .valid {
            color: #28a745;
        }
        
        .requirements .invalid {
            color: #dc3545;
        }
        
        .wallet-connect {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 20px;
            margin-top: 15px;
            border: 2px dashed #dee2e6;
        }
    </style>
</head>
<body>
    <div class="register-container">
        <div class="register-header">
            <i class="fas fa-university fa-3x mb-3"></i>
            <h2>Create Your Account</h2>
            <p class="lead">Join the future of crypto banking</p>
        </div>
        
        <div class="register-body">
            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger" role="alert">
                    <h5><i class="fas fa-exclamation-triangle me-2"></i>Registration Errors</h5>
                    <?php foreach ($errors as $error): ?>
                        <div><?php echo htmlspecialchars($error); ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            
            <form method="POST" id="registerForm">
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="username" class="form-label">Username *</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-user"></i></span>
                            <input type="text" class="form-control" id="username" name="username" 
                                   value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>" required>
                        </div>
                        <small class="requirements">Letters, numbers, and underscores only</small>
                    </div>
                    
                    <div class="col-md-6 mb-3">
                        <label for="email" class="form-label">Email Address *</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-envelope"></i></span>
                            <input type="email" class="form-control" id="email" name="email" 
                                   value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" required>
                        </div>
                    </div>
                </div>
                
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="password" class="form-label">Password *</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-lock"></i></span>
                            <input type="password" class="form-control" id="password" name="password" required>
                            <button class="btn btn-outline-secondary" type="button" id="togglePassword">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                        <div class="password-strength" id="passwordStrength"></div>
                        <div class="requirements mt-2" id="passwordRequirements">
                            <div id="req-length"><i class="fas fa-times"></i> At least 8 characters</div>
                            <div id="req-uppercase"><i class="fas fa-times"></i> One uppercase letter</div>
                            <div id="req-lowercase"><i class="fas fa-times"></i> One lowercase letter</div>
                            <div id="req-number"><i class="fas fa-times"></i> One number</div>
                            <div id="req-special"><i class="fas fa-times"></i> One special character</div>
                        </div>
                    </div>
                    
                    <div class="col-md-6 mb-3">
                        <label for="confirm_password" class="form-label">Confirm Password *</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-lock"></i></span>
                            <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
                        </div>
                        <div id="passwordMatch" class="requirements mt-1"></div>
                    </div>
                </div>
                
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="full_name" class="form-label">Full Name *</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-id-card"></i></span>
                            <input type="text" class="form-control" id="full_name" name="full_name" 
                                   value="<?php echo htmlspecialchars($_POST['full_name'] ?? ''); ?>" required>
                        </div>
                    </div>
                    
                    <div class="col-md-6 mb-3">
                        <label for="phone" class="form-label">Phone Number</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-phone"></i></span>
                            <input type="tel" class="form-control" id="phone" name="phone" 
                                   value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>">
                        </div>
                    </div>
                </div>
                
                <div class="mb-3">
                    <label for="wallet_address" class="form-label">Ethereum Wallet Address (Optional)</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fab fa-ethereum"></i></span>
                        <input type="text" class="form-control" id="wallet_address" name="wallet_address" 
                               value="<?php echo htmlspecialchars($_POST['wallet_address'] ?? ''); ?>" 
                               placeholder="0x..." maxlength="42">
                        <button class="btn btn-outline-secondary" type="button" id="connectWallet">
                            <i class="fab fa-ethereum"></i> Connect
                        </button>
                    </div>
                    <small class="requirements">Connect your MetaMask wallet for crypto features</small>
                </div>
                
                <div class="mb-4">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="terms" name="terms" required>
                        <label class="form-check-label" for="terms">
                            I agree to the <a href="terms.php" target="_blank">Terms and Conditions</a> and 
                            <a href="privacy.php" target="_blank">Privacy Policy</a>
                        </label>
                    </div>
                </div>
                
                <div class="d-grid">
                    <button type="submit" class="btn btn-primary btn-register btn-lg">
                        <i class="fas fa-user-plus me-2"></i>Create Account
                    </button>
                </div>
            </form>
            
            <hr class="my-4">
            
            <div class="text-center">
                <p class="mb-0">
                    Already have an account? 
                    <a href="login.php" class="text-decoration-none fw-bold">Sign In</a>
                </p>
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
        
        // Password strength checker
        const passwordInput = document.getElementById('password');
        const passwordStrength = document.getElementById('passwordStrength');
        const requirements = {
            length: document.getElementById('req-length'),
            uppercase: document.getElementById('req-uppercase'),
            lowercase: document.getElementById('req-lowercase'),
            number: document.getElementById('req-number'),
            special: document.getElementById('req-special')
        };
        
        passwordInput.addEventListener('input', function() {
            const password = this.value;
            let strength = 0;
            
            // Check requirements
            if (password.length >= 8) {
                requirements.length.innerHTML = '<i class="fas fa-check"></i> At least 8 characters';
                requirements.length.classList.add('valid');
                requirements.length.classList.remove('invalid');
                strength++;
            } else {
                requirements.length.innerHTML = '<i class="fas fa-times"></i> At least 8 characters';
                requirements.length.classList.add('invalid');
                requirements.length.classList.remove('valid');
            }
            
            if (/[A-Z]/.test(password)) {
                requirements.uppercase.innerHTML = '<i class="fas fa-check"></i> One uppercase letter';
                requirements.uppercase.classList.add('valid');
                requirements.uppercase.classList.remove('invalid');
                strength++;
            } else {
                requirements.uppercase.innerHTML = '<i class="fas fa-times"></i> One uppercase letter';
                requirements.uppercase.classList.add('invalid');
                requirements.uppercase.classList.remove('valid');
            }
            
            if (/[a-z]/.test(password)) {
                requirements.lowercase.innerHTML = '<i class="fas fa-check"></i> One lowercase letter';
                requirements.lowercase.classList.add('valid');
                requirements.lowercase.classList.remove('invalid');
                strength++;
            } else {
                requirements.lowercase.innerHTML = '<i class="fas fa-times"></i> One lowercase letter';
                requirements.lowercase.classList.add('invalid');
                requirements.lowercase.classList.remove('valid');
            }
            
            if (/\d/.test(password)) {
                requirements.number.innerHTML = '<i class="fas fa-check"></i> One number';
                requirements.number.classList.add('valid');
                requirements.number.classList.remove('invalid');
                strength++;
            } else {
                requirements.number.innerHTML = '<i class="fas fa-times"></i> One number';
                requirements.number.classList.add('invalid');
                requirements.number.classList.remove('valid');
            }
            
            if (/[@$!%*?&]/.test(password)) {
                requirements.special.innerHTML = '<i class="fas fa-check"></i> One special character';
                requirements.special.classList.add('valid');
                requirements.special.classList.remove('invalid');
                strength++;
            } else {
                requirements.special.innerHTML = '<i class="fas fa-times"></i> One special character';
                requirements.special.classList.add('invalid');
                requirements.special.classList.remove('valid');
            }
            
            // Update strength indicator
            passwordStrength.className = 'password-strength';
            if (password.length > 0) {
                if (strength <= 2) {
                    passwordStrength.classList.add('strength-weak');
                } else if (strength <= 4) {
                    passwordStrength.classList.add('strength-medium');
                } else {
                    passwordStrength.classList.add('strength-strong');
                }
            }
        });
        
        // Password match checker
        const confirmPasswordInput = document.getElementById('confirm_password');
        const passwordMatch = document.getElementById('passwordMatch');
        
        function checkPasswordMatch() {
            const password = passwordInput.value;
            const confirmPassword = confirmPasswordInput.value;
            
            if (confirmPassword.length > 0) {
                if (password === confirmPassword) {
                    passwordMatch.innerHTML = '<i class="fas fa-check"></i> Passwords match';
                    passwordMatch.className = 'requirements mt-1 valid';
                } else {
                    passwordMatch.innerHTML = '<i class="fas fa-times"></i> Passwords do not match';
                    passwordMatch.className = 'requirements mt-1 invalid';
                }
            } else {
                passwordMatch.innerHTML = '';
            }
        }
        
        confirmPasswordInput.addEventListener('input', checkPasswordMatch);
        passwordInput.addEventListener('input', checkPasswordMatch);
        
        // Wallet connection
        document.getElementById('connectWallet').addEventListener('click', async function() {
            if (typeof window.ethereum !== 'undefined') {
                try {
                    const accounts = await window.ethereum.request({ 
                        method: 'eth_requestAccounts' 
                    });
                    
                    if (accounts.length > 0) {
                        document.getElementById('wallet_address').value = accounts[0];
                    }
                } catch (error) {
                    console.error('Wallet connection failed:', error);
                }
            } else {
                alert('MetaMask not detected. Please install MetaMask.');
            }
        });
        
        // Form submission animation
        document.getElementById('registerForm').addEventListener('submit', function() {
            const submitBtn = this.querySelector('button[type="submit"]');
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Creating Account...';
            submitBtn.disabled = true;
        });
    </script>
</body>
</html>
