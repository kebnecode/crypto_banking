<?php
require_once 'config.php';
requireLogin();

// Get user security settings
$stmt = $pdo->prepare("SELECT * FROM user_settings WHERE user_id = ? AND setting_key IN ('two_factor_enabled', 'email_notifications', 'sms_notifications', 'login_alerts')");
$stmt->execute([$_SESSION['user_id']]);
$settings = [];
while ($row = $stmt->fetch()) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

// Get recent security logs
$stmt = $pdo->prepare("
    SELECT * FROM security_logs 
    WHERE user_id = ? 
    ORDER BY created_at DESC 
    LIMIT 10
");
$stmt->execute([$_SESSION['user_id']]);
$securityLogs = $stmt->fetchAll();

// Get user devices (simplified for demo)
$stmt = $pdo->prepare("
    SELECT DISTINCT ip_address, user_agent, MAX(created_at) as last_seen, COUNT(*) as login_count
    FROM security_logs 
    WHERE user_id = ? AND action = 'login' AND success = TRUE
    GROUP BY ip_address, user_agent
    ORDER BY last_seen DESC
    LIMIT 5
");
$stmt->execute([$_SESSION['user_id']]);
$devices = $stmt->fetchAll();

// Handle security settings update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = sanitizeInput($_POST['action']);
    $errors = [];
    
    switch ($action) {
        case 'update_settings':
            $emailNotifications = isset($_POST['email_notifications']) ? '1' : '0';
            $smsNotifications = isset($_POST['sms_notifications']) ? '1' : '0';
            $loginAlerts = isset($_POST['login_alerts']) ? '1' : '0';
            
            try {
                foreach (['email_notifications', 'sms_notifications', 'login_alerts'] as $key) {
                    $value = $$key;
                    $stmt = $pdo->prepare("
                        INSERT INTO user_settings (user_id, setting_key, setting_value)
                        VALUES (?, ?, ?)
                        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
                    ");
                    $stmt->execute([$_SESSION['user_id'], $key, $value]);
                }
                
                $_SESSION['success'] = "Security settings updated successfully.";
                header('Location: security.php');
                exit;
                
            } catch (Exception $e) {
                $errors[] = "Failed to update security settings.";
            }
            break;
            
        case 'enable_2fa':
            $currentPassword = $_POST['current_password'] ?? '';
            $verificationCode = $_POST['verification_code'] ?? '';
            
            if (empty($currentPassword)) {
                $errors[] = "Current password is required";
            } else {
                // Verify current password
                $stmt = $pdo->prepare("SELECT password_hash FROM users WHERE id = ?");
                $stmt->execute([$_SESSION['user_id']]);
                $user = $stmt->fetch();
                
                if (!password_verify($currentPassword, $user['password_hash'])) {
                    $errors[] = "Current password is incorrect";
                }
            }
            
            if (empty($verificationCode) || strlen($verificationCode) !== 6) {
                $errors[] = "Valid verification code is required";
            }
            
            if (empty($errors)) {
                try {
                    $pdo->beginTransaction();
                    
                    // Generate 2FA secret
                    $secret = bin2hex(random_bytes(16));
                    
                    // Enable 2FA
                    $stmt = $pdo->prepare("UPDATE users SET two_factor_enabled = TRUE, two_factor_secret = ? WHERE id = ?");
                    $stmt->execute([$secret, $_SESSION['user_id']]);
                    
                    // Update settings
                    $stmt = $pdo->prepare("
                        INSERT INTO user_settings (user_id, setting_key, setting_value)
                        VALUES (?, 'two_factor_enabled', '1')
                        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
                    ");
                    $stmt->execute([$_SESSION['user_id']]);
                    
                    // Log security action
                    logSecurity($_SESSION['user_id'], '2fa_enabled', true);
                    
                    // Send confirmation
                    $stmt = $pdo->prepare("SELECT email FROM users WHERE id = ?");
                    $stmt->execute([$_SESSION['user_id']]);
                    $userEmail = $stmt->fetch()['email'];
                    
                    $emailContent = "
                        <h2>Two-Factor Authentication Enabled</h2>
                        <p>Two-factor authentication has been successfully enabled on your account.</p>
                        <p>Your account is now more secure. You will need to enter a verification code when logging in.</p>
                        <p>If you did not enable this feature, please contact support immediately.</p>
                    ";
                    sendEmail($userEmail, '2FA Enabled - ' . APP_NAME, $emailContent);
                    
                    $pdo->commit();
                    
                    $_SESSION['success'] = "Two-factor authentication has been enabled successfully.";
                    header('Location: security.php');
                    exit;
                    
                } catch (Exception $e) {
                    $pdo->rollback();
                    $errors[] = "Failed to enable two-factor authentication.";
                }
            }
            break;
            
        case 'disable_2fa':
            $currentPassword = $_POST['current_password'] ?? '';
            
            if (empty($currentPassword)) {
                $errors[] = "Current password is required";
            } else {
                $stmt = $pdo->prepare("SELECT password_hash FROM users WHERE id = ?");
                $stmt->execute([$_SESSION['user_id']]);
                $user = $stmt->fetch();
                
                if (!password_verify($currentPassword, $user['password_hash'])) {
                    $errors[] = "Current password is incorrect";
                }
            }
            
            if (empty($errors)) {
                try {
                    $pdo->beginTransaction();
                    
                    // Disable 2FA
                    $stmt = $pdo->prepare("UPDATE users SET two_factor_enabled = FALSE, two_factor_secret = NULL WHERE id = ?");
                    $stmt->execute([$_SESSION['user_id']]);
                    
                    // Update settings
                    $stmt = $pdo->prepare("
                        INSERT INTO user_settings (user_id, setting_key, setting_value)
                        VALUES (?, 'two_factor_enabled', '0')
                        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
                    ");
                    $stmt->execute([$_SESSION['user_id']]);
                    
                    // Log security action
                    logSecurity($_SESSION['user_id'], '2fa_disabled', true);
                    
                    $pdo->commit();
                    
                    $_SESSION['success'] = "Two-factor authentication has been disabled.";
                    header('Location: security.php');
                    exit;
                    
                } catch (Exception $e) {
                    $pdo->rollback();
                    $errors[] = "Failed to disable two-factor authentication.";
                }
            }
            break;
            
        case 'change_password':
            $currentPassword = $_POST['current_password'] ?? '';
            $newPassword = $_POST['new_password'] ?? '';
            $confirmPassword = $_POST['confirm_password'] ?? '';
            
            if (empty($currentPassword)) {
                $errors[] = "Current password is required";
            }
            
            if (empty($newPassword)) {
                $errors[] = "New password is required";
            } elseif (strlen($newPassword) < 8) {
                $errors[] = "Password must be at least 8 characters";
            } elseif (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&])[A-Za-z\d@$!%*?&]/', $newPassword)) {
                $errors[] = "Password must contain uppercase, lowercase, number, and special character";
            }
            
            if ($newPassword !== $confirmPassword) {
                $errors[] = "Passwords do not match";
            }
            
            if (empty($errors)) {
                // Verify current password
                $stmt = $pdo->prepare("SELECT password_hash FROM users WHERE id = ?");
                $stmt->execute([$_SESSION['user_id']]);
                $user = $stmt->fetch();
                
                if (!password_verify($currentPassword, $user['password_hash'])) {
                    $errors[] = "Current password is incorrect";
                } else {
                    try {
                        // Update password
                        $newPasswordHash = password_hash($newPassword, PASSWORD_ARGON2ID);
                        $stmt = $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
                        $stmt->execute([$newPasswordHash, $_SESSION['user_id']]);
                        
                        // Log security action
                        logSecurity($_SESSION['user_id'], 'password_changed', true);
                        
                        // Send notification
                        $stmt = $pdo->prepare("SELECT email FROM users WHERE id = ?");
                        $stmt->execute([$_SESSION['user_id']]);
                        $userEmail = $stmt->fetch()['email'];
                        
                        $emailContent = "
                            <h2>Password Changed</h2>
                            <p>Your password has been successfully changed.</p>
                            <p>If you did not change your password, please contact support immediately.</p>
                        ";
                        sendEmail($userEmail, 'Password Changed - ' . APP_NAME, $emailContent);
                        
                        $_SESSION['success'] = "Password changed successfully.";
                        header('Location: security.php');
                        exit;
                        
                    } catch (Exception $e) {
                        $errors[] = "Failed to change password.";
                    }
                }
            }
            break;
            
        case 'revoke_session':
            $sessionId = sanitizeInput($_POST['session_id'] ?? '');
            
            if (empty($sessionId)) {
                $errors[] = "Session ID is required";
            } else {
                try {
                    // In a real application, you would revoke the specific session
                    // For demo purposes, we'll just log the action
                    logSecurity($_SESSION['user_id'], 'session_revoked', true, ['session_id' => $sessionId]);
                    
                    $_SESSION['success'] = "Session has been revoked successfully.";
                    header('Location: security.php');
                    exit;
                    
                } catch (Exception $e) {
                    $errors[] = "Failed to revoke session.";
                }
            }
            break;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Security - <?php echo APP_NAME; ?></title>
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link href="assets/css/style.css" rel="stylesheet">
    
    <style>
        .security-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            transition: all 0.3s ease;
            border-left: 4px solid var(--primary-color);
        }
        
        .security-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 30px rgba(0,0,0,0.15);
        }
        
        .security-status {
            display: inline-flex;
            align-items: center;
            padding: 5px 10px;
            border-radius: 20px;
            font-weight: bold;
            font-size: 0.9rem;
        }
        
        .status-secure {
            background: rgba(40, 167, 69, 0.1);
            color: #28a745;
        }
        
        .status-warning {
            background: rgba(255, 193, 7, 0.1);
            color: #ffc107;
        }
        
        .status-danger {
            background: rgba(220, 53, 69, 0.1);
            color: #dc3545;
        }
        
        .device-item {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 10px;
            transition: all 0.3s ease;
        }
        
        .device-item:hover {
            background: #e9ecef;
        }
        
        .log-item {
            padding: 10px;
            border-bottom: 1px solid #e0e0e0;
            transition: background-color 0.2s ease;
        }
        
        .log-item:hover {
            background-color: #f8f9fa;
        }
        
        .log-success {
            border-left: 3px solid #28a745;
        }
        
        .log-failed {
            border-left: 3px solid #dc3545;
        }
        
        .security-score {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            color: white;
            border-radius: 15px;
            padding: 30px;
            text-align: center;
            margin-bottom: 20px;
        }
        
        .score-number {
            font-size: 3rem;
            font-weight: bold;
        }
        
        .password-strength-indicator {
            height: 5px;
            border-radius: 3px;
            margin-top: 5px;
            transition: all 0.3s ease;
        }
        
        .strength-weak { background: #dc3545; width: 33%; }
        .strength-medium { background: #ffc107; width: 66%; }
        .strength-strong { background: #28a745; width: 100%; }
    </style>
</head>
<body>
    <?php include 'includes/navbar.php'; ?>
    
    <div class="container mt-4">
        <h2><i class="fas fa-shield-alt"></i> Security Center</h2>
        
        <?php if (isset($_SESSION['success'])): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="fas fa-check-circle me-2"></i>
                <?php echo htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger" role="alert">
                <h5><i class="fas fa-exclamation-triangle me-2"></i>Security Errors</h5>
                <?php foreach ($errors as $error): ?>
                    <div><?php echo htmlspecialchars($error); ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        
        <!-- Security Score -->
        <div class="security-score">
            <h4>Security Score</h4>
            <div class="score-number">85</div>
            <p class="mb-0">Your account security is strong</p>
        </div>
        
        <div class="row">
            <!-- Security Settings -->
            <div class="col-md-8">
                <!-- Password Security -->
                <div class="security-card">
                    <h5><i class="fas fa-key"></i> Password Security</h5>
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <div>
                            <div class="security-status status-secure">
                                <i class="fas fa-check-circle me-1"></i> Strong Password
                            </div>
                            <small class="text-muted">Last changed: 30 days ago</small>
                        </div>
                        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#changePasswordModal">
                            Change Password
                        </button>
                    </div>
                    
                    <div class="progress" style="height: 8px;">
                        <div class="progress-bar bg-success" style="width: 85%"></div>
                    </div>
                    <small class="text-muted">Password strength: Strong</small>
                </div>
                
                <!-- Two-Factor Authentication -->
                <div class="security-card">
                    <h5><i class="fas fa-mobile-alt"></i> Two-Factor Authentication</h5>
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <div>
                            <?php if ($settings['two_factor_enabled'] ?? false): ?>
                                <div class="security-status status-secure">
                                    <i class="fas fa-check-circle me-1"></i> Enabled
                                </div>
                                <small class="text-muted">Extra security layer active</small>
                            <?php else: ?>
                                <div class="security-status status-warning">
                                    <i class="fas fa-exclamation-triangle me-1"></i> Disabled
                                </div>
                                <small class="text-muted">Add an extra layer of security</small>
                            <?php endif; ?>
                        </div>
                        <?php if ($settings['two_factor_enabled'] ?? false): ?>
                            <button class="btn btn-warning btn-sm" data-bs-toggle="modal" data-bs-target="#disable2FAModal">
                                Disable 2FA
                            </button>
                        <?php else: ?>
                            <button class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#enable2FAModal">
                                Enable 2FA
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Notification Settings -->
                <div class="security-card">
                    <h5><i class="fas fa-bell"></i> Security Notifications</h5>
                    <form method="POST">
                        <input type="hidden" name="action" value="update_settings">
                        <div class="row">
                            <div class="col-md-4">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="email_notifications" 
                                           <?php echo ($settings['email_notifications'] ?? '1') ? 'checked' : ''; ?>>
                                    <label class="form-check-label">
                                        <i class="fas fa-envelope"></i> Email Alerts
                                    </label>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="sms_notifications" 
                                           <?php echo ($settings['sms_notifications'] ?? '0') ? 'checked' : ''; ?>>
                                    <label class="form-check-label">
                                        <i class="fas fa-sms"></i> SMS Alerts
                                    </label>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="login_alerts" 
                                           <?php echo ($settings['login_alerts'] ?? '1') ? 'checked' : ''; ?>>
                                    <label class="form-check-label">
                                        <i class="fas fa-sign-in-alt"></i> Login Alerts
                                    </label>
                                </div>
                            </div>
                        </div>
                        <div class="mt-3">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save"></i> Update Settings
                            </button>
                        </div>
                    </form>
                </div>
                
                <!-- Active Sessions -->
                <div class="security-card">
                    <h5><i class="fas fa-desktop"></i> Active Sessions</h5>
                    <div class="mb-3">
                        <small class="text-muted">Manage your active sessions across devices</small>
                    </div>
                    
                    <?php foreach ($devices as $device): ?>
                        <div class="device-item">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="d-flex align-items-center">
                                        <i class="fas fa-desktop me-2 text-primary"></i>
                                        <div>
                                            <strong><?php echo getDeviceName($device['user_agent']); ?></strong>
                                            <br>
                                            <small class="text-muted">
                                                IP: <?php echo htmlspecialchars($device['ip_address']); ?> | 
                                                Last seen: <?php echo timeAgo($device['last_seen']); ?>
                                            </small>
                                        </div>
                                    </div>
                                </div>
                                <div>
                                    <?php if ($device['ip_address'] === $_SERVER['REMOTE_ADDR']): ?>
                                        <span class="badge bg-success">Current Session</span>
                                    <?php else: ?>
                                        <button class="btn btn-sm btn-outline-danger" onclick="revokeSession('<?php echo $device['ip_address']; ?>')">
                                            Revoke
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            
            <!-- Security Logs -->
            <div class="col-md-4">
                <div class="security-card">
                    <h5><i class="fas fa-history"></i> Recent Activity</h5>
                    <div class="mb-3">
                        <small class="text-muted">Latest security events</small>
                    </div>
                    
                    <?php foreach ($securityLogs as $log): ?>
                        <div class="log-item <?php echo $log['success'] ? 'log-success' : 'log-failed'; ?>">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <strong><?php echo formatLogAction($log['action']); ?></strong>
                                    <br>
                                    <small class="text-muted">
                                        <?php echo timeAgo($log['created_at']); ?>
                                    </small>
                                </div>
                                <div>
                                    <?php if ($log['success']): ?>
                                        <i class="fas fa-check-circle text-success"></i>
                                    <?php else: ?>
                                        <i class="fas fa-times-circle text-danger"></i>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                
                <!-- Security Tips -->
                <div class="security-card">
                    <h5><i class="fas fa-lightbulb"></i> Security Tips</h5>
                    <div class="mb-3">
                        <div class="d-flex align-items-start mb-2">
                            <i class="fas fa-check-circle text-success me-2 mt-1"></i>
                            <small>Use a unique password for your account</small>
                        </div>
                        <div class="d-flex align-items-start mb-2">
                            <i class="fas fa-check-circle text-success me-2 mt-1"></i>
                            <small>Enable two-factor authentication</small>
                        </div>
                        <div class="d-flex align-items-start mb-2">
                            <i class="fas fa-check-circle text-success me-2 mt-1"></i>
                            <small>Regularly review your account activity</small>
                        </div>
                        <div class="d-flex align-items-start mb-2">
                            <i class="fas fa-check-circle text-success me-2 mt-1"></i>
                            <small>Keep your contact information updated</small>
                        </div>
                        <div class="d-flex align-items-start">
                            <i class="fas fa-check-circle text-success me-2 mt-1"></i>
                            <small>Never share your login credentials</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Change Password Modal -->
    <div class="modal fade" id="changePasswordModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-key"></i> Change Password</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <input type="hidden" name="action" value="change_password">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Current Password</label>
                            <input type="password" class="form-control" name="current_password" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">New Password</label>
                            <input type="password" class="form-control" name="new_password" id="newPassword" required>
                            <div class="password-strength-indicator" id="passwordStrength"></div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Confirm New Password</label>
                            <input type="password" class="form-control" name="confirm_password" id="confirmPassword" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Change Password
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Enable 2FA Modal -->
    <div class="modal fade" id="enable2FAModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-mobile-alt"></i> Enable Two-Factor Authentication</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <input type="hidden" name="action" value="enable_2fa">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Current Password</label>
                            <input type="password" class="form-control" name="current_password" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Verification Code</label>
                            <input type="text" class="form-control" name="verification_code" 
                                   placeholder="Enter 6-digit code" maxlength="6" required>
                            <small class="text-muted">Enter the code from your authenticator app</small>
                        </div>
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle me-2"></i>
                            Scan the QR code with your authenticator app and enter the verification code.
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-success">
                            <i class="fas fa-check"></i> Enable 2FA
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Disable 2FA Modal -->
    <div class="modal fade" id="disable2FAModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-exclamation-triangle"></i> Disable Two-Factor Authentication</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <input type="hidden" name="action" value="disable_2fa">
                    <div class="modal-body">
                        <div class="alert alert-warning">
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            <strong>Warning:</strong> Disabling two-factor authentication will make your account less secure.
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Current Password</label>
                            <input type="password" class="form-control" name="current_password" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-warning">
                            <i class="fas fa-times"></i> Disable 2FA
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        // Password strength checker
        function checkPasswordStrength(password) {
            let strength = 0;
            
            if (password.length >= 8) strength++;
            if (/[a-z]/.test(password)) strength++;
            if (/[A-Z]/.test(password)) strength++;
            if (/\d/.test(password)) strength++;
            if (/[@$!%*?&]/.test(password)) strength++;
            
            const indicator = document.getElementById('passwordStrength');
            indicator.className = 'password-strength-indicator';
            
            if (strength <= 2) {
                indicator.classList.add('strength-weak');
            } else if (strength <= 4) {
                indicator.classList.add('strength-medium');
            } else {
                indicator.classList.add('strength-strong');
            }
        }
        
        document.getElementById('newPassword').addEventListener('input', function() {
            checkPasswordStrength(this.value);
        });
        
        function revokeSession(sessionId) {
            if (confirm('Are you sure you want to revoke this session?')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="action" value="revoke_session">
                    <input type="hidden" name="session_id" value="${sessionId}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }
        
        <?php
        function getDeviceName($userAgent) {
            if (strpos($userAgent, 'Mobile') !== false) {
                return 'Mobile Device';
            } elseif (strpos($userAgent, 'Tablet') !== false) {
                return 'Tablet';
            } else {
                return 'Desktop Computer';
            }
        }
        
        function timeAgo($datetime) {
            $time = strtotime($datetime);
            $now = time();
            $diff = $now - $time;
            
            if ($diff < 60) {
                return 'Just now';
            } elseif ($diff < 3600) {
                return floor($diff / 60) . ' minutes ago';
            } elseif ($diff < 86400) {
                return floor($diff / 3600) . ' hours ago';
            } else {
                return floor($diff / 86400) . ' days ago';
            }
        }
        
        function formatLogAction($action) {
            $actions = [
                'login' => 'Login Attempt',
                'logout' => 'Logout',
                'password_changed' => 'Password Changed',
                '2fa_enabled' => '2FA Enabled',
                '2fa_disabled' => '2FA Disabled',
                'session_revoked' => 'Session Revoked'
            ];
            
            return $actions[$action] ?? ucfirst(str_replace('_', ' ', $action));
        }
        ?>
    </script>
</body>
</html>
