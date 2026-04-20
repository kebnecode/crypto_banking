<?php
require_once 'config.php';
requireLogin();

// Paystack payment processing
class PaystackPayment {
    private $secretKey;
    private $publicKey;
    private $baseUrl;
    
    public function __construct() {
        $this->secretKey = PAYSTACK_SECRET_KEY;
        $this->publicKey = PAYSTACK_PUBLIC_KEY;
        $this->baseUrl = 'https://api.paystack.co';
    }
    
    public function initializeTransaction($email, $amount, $reference, $callback, $metadata = []) {
        $url = $this->baseUrl . '/transaction/initialize';
        
        $data = [
            'email' => $email,
            'amount' => $amount * 100, // Convert to kobo/cents
            'reference' => $reference,
            'callback_url' => $callback,
            'metadata' => $metadata
        ];
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $this->secretKey,
            'Content-Type: application/json'
        ]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($httpCode === 200) {
            return json_decode($response, true);
        }
        
        return false;
    }
    
    public function verifyTransaction($reference) {
        $url = $this->baseUrl . '/transaction/verify/' . $reference;
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $this->secretKey,
            'Content-Type: application/json'
        ]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($httpCode === 200) {
            return json_decode($response, true);
        }
        
        return false;
    }
    
    public function createTransferRecipient($name, $account_number, $bank_code) {
        $url = $this->baseUrl . '/transferrecipient';
        
        $data = [
            'type' => 'nuban',
            'name' => $name,
            'account_number' => $account_number,
            'bank_code' => $bank_code,
            'currency' => 'NGN'
        ];
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $this->secretKey,
            'Content-Type: application/json'
        ]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($httpCode === 201) {
            return json_decode($response, true);
        }
        
        return false;
    }
    
    public function initiateTransfer($recipient_code, $amount, $reason) {
        $url = $this->baseUrl . '/transfer';
        
        $data = [
            'source' => 'balance',
            'amount' => $amount * 100, // Convert to kobo
            'recipient' => $recipient_code,
            'reason' => $reason
        ];
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $this->secretKey,
            'Content-Type: application/json'
        ]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($httpCode === 200) {
            return json_decode($response, true);
        }
        
        return false;
    }
    
    public function getBanks() {
        $url = $this->baseUrl . '/bank';
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $this->secretKey
        ]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($httpCode === 200) {
            return json_decode($response, true);
        }
        
        return false;
    }
    
    public function resolveAccountNumber($account_number, $bank_code) {
        $url = $this->baseUrl . '/bank/resolve';
        $data = [
            'account_number' => $account_number,
            'bank_code' => $bank_code
        ];
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $this->secretKey,
            'Content-Type: application/json'
        ]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($httpCode === 200) {
            return json_decode($response, true);
        }
        
        return false;
    }
}

// Handle payment requests
$action = sanitizeInput($_GET['action'] ?? '');

if ($action === 'fund') {
    $amount = (float)($_POST['amount'] ?? 0);
    $paymentType = sanitizeInput($_POST['payment_type'] ?? 'card');
    
    if ($amount <= 0) {
        $errors[] = "Amount must be greater than 0";
    } else {
        // Get user email
        $stmt = $pdo->prepare("SELECT email FROM users WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $user = $stmt->fetch();
        
        $reference = generateReference();
        $callback = APP_URL . '/paystack.php?action=callback';
        
        $paystack = new PaystackPayment();
        $response = $paystack->initializeTransaction(
            $user['email'],
            $amount,
            $reference,
            $callback,
            [
                'user_id' => $_SESSION['user_id'],
                'payment_type' => $paymentType,
                'custom_fields' => [
                    [
                        'display_name' => "User ID",
                        'variable_name' => "user_id",
                        'value' => $_SESSION['user_id']
                    ]
                ]
            ]
        );
        
        if ($response && $response['status']) {
            // Save payment attempt
            $stmt = $pdo->prepare("
                INSERT INTO payment_attempts (user_id, reference, amount, payment_type, status, created_at)
                VALUES (?, ?, ?, ?, 'pending', NOW())
            ");
            $stmt->execute([$_SESSION['user_id'], $reference, $amount, $paymentType]);
            
            // Redirect to Paystack payment page
            header('Location: ' . $response['data']['authorization_url']);
            exit;
        } else {
            $errors[] = "Payment initialization failed. Please try again.";
        }
    }
}

// Handle payment callback
if ($action === 'callback') {
    $reference = sanitizeInput($_GET['reference'] ?? '');
    
    if ($reference) {
        $paystack = new PaystackPayment();
        $response = $paystack->verifyTransaction($reference);
        
        if ($response && $response['status'] && $response['data']['status'] === 'success') {
            $amount = $response['data']['amount'] / 100; // Convert from kobo
            $metadata = $response['data']['metadata'];
            
            try {
                $pdo->beginTransaction();
                
                // Update payment attempt
                $stmt = $pdo->prepare("
                    UPDATE payment_attempts 
                    SET status = 'completed', completed_at = NOW()
                    WHERE reference = ?
                ");
                $stmt->execute([$reference]);
                
                // Get user account
                $stmt = $pdo->prepare("SELECT * FROM accounts WHERE user_id = ? AND currency = 'USD' AND status = 'active'");
                $stmt->execute([$_SESSION['user_id']]);
                $account = $stmt->fetch();
                
                if ($account) {
                    // Credit account
                    $stmt = $pdo->prepare("
                        UPDATE accounts 
                        SET balance = balance + ? 
                        WHERE id = ?
                    ");
                    $stmt->execute([$amount, $account['id']]);
                } else {
                    // Create account if doesn't exist
                    $accountNumber = 'CRY' . str_pad($_SESSION['user_id'], 8, '0', STR_PAD_LEFT);
                    $stmt = $pdo->prepare("
                        INSERT INTO accounts (user_id, account_number, account_type, currency, balance)
                        VALUES (?, ?, 'checking', 'USD', ?)
                    ");
                    $stmt->execute([$_SESSION['user_id'], $accountNumber, $amount]);
                }
                
                // Record transaction
                $stmt = $pdo->prepare("
                    INSERT INTO transactions (
                        transaction_type, amount, currency, description, reference_number, status
                    ) VALUES ('deposit', ?, ?, 'Paystack funding', ?, 'completed')
                ");
                $stmt->execute([$amount, 'USD', $reference]);
                
                $pdo->commit();
                
                $_SESSION['success'] = "Payment successful! $" . number_format($amount, 2) . " has been added to your account.";
                header('Location: index.php');
                exit;
                
            } catch (Exception $e) {
                $pdo->rollback();
                $_SESSION['error'] = "Payment verification failed. Please contact support.";
                header('Location: index.php');
                exit;
            }
        } else {
            $_SESSION['error'] = "Payment verification failed. Please contact support.";
            header('Location: index.php');
            exit;
        }
    }
}

// Handle withdrawal to bank account
if ($action === 'withdraw') {
    $amount = (float)($_POST['amount'] ?? 0);
    $bankCode = sanitizeInput($_POST['bank_code'] ?? '');
    $accountNumber = sanitizeInput($_POST['account_number'] ?? '');
    $accountName = sanitizeInput($_POST['account_name'] ?? '');
    
    if ($amount <= 0) {
        $errors[] = "Amount must be greater than 0";
    }
    
    // Get user account
    $stmt = $pdo->prepare("SELECT * FROM accounts WHERE user_id = ? AND currency = 'USD' AND status = 'active'");
    $stmt->execute([$_SESSION['user_id']]);
    $account = $stmt->fetch();
    
    if (!$account || $account['balance'] < $amount) {
        $errors[] = "Insufficient balance";
    }
    
    if (empty($errors)) {
        $paystack = new PaystackPayment();
        
        // Create transfer recipient
        $recipientResponse = $paystack->createTransferRecipient($accountName, $accountNumber, $bankCode);
        
        if ($recipientResponse && $recipientResponse['status']) {
            $recipientCode = $recipientResponse['data']['recipient_code'];
            
            // Initiate transfer
            $transferResponse = $paystack->initiateTransfer(
                $recipientCode,
                $amount,
                "Withdrawal from " . APP_NAME
            );
            
            if ($transferResponse && $transferResponse['status']) {
                try {
                    $pdo->beginTransaction();
                    
                    // Debit account
                    $stmt = $pdo->prepare("
                        UPDATE accounts 
                        SET balance = balance - ? 
                        WHERE id = ?
                    ");
                    $stmt->execute([$amount, $account['id']]);
                    
                    // Record transaction
                    $reference = generateReference();
                    $stmt = $pdo->prepare("
                        INSERT INTO transactions (
                            from_account_id, transaction_type, amount, currency, 
                            description, reference_number, status
                        ) VALUES (?, 'withdrawal', ?, ?, 'Bank withdrawal', ?, 'completed')
                    ");
                    $stmt->execute([$account['id'], $amount, 'USD', $reference]);
                    
                    $pdo->commit();
                    
                    $_SESSION['success'] = "Withdrawal of $" . number_format($amount, 2) . " initiated successfully.";
                    header('Location: index.php');
                    exit;
                    
                } catch (Exception $e) {
                    $pdo->rollback();
                    $errors[] = "Withdrawal processing failed. Please try again.";
                }
            } else {
                $errors[] = "Transfer initiation failed. Please try again.";
            }
        } else {
            $errors[] = "Failed to create transfer recipient. Please check your bank details.";
        }
    }
}

// Create payment_attempts table if not exists
$pdo->exec("
    CREATE TABLE IF NOT EXISTS payment_attempts (
        id INT PRIMARY KEY AUTO_INCREMENT,
        user_id INT NOT NULL,
        reference VARCHAR(50) UNIQUE NOT NULL,
        amount DECIMAL(20, 2) NOT NULL,
        payment_type VARCHAR(50) NOT NULL,
        status ENUM('pending', 'completed', 'failed') DEFAULT 'pending',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        completed_at TIMESTAMP NULL,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )
");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment - <?php echo APP_NAME; ?></title>
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link href="assets/css/style.css" rel="stylesheet">
    
    <style>
        .payment-container {
            max-width: 600px;
            margin: 0 auto;
        }
        
        .payment-card {
            border: 2px solid #e0e0e0;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 15px;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .payment-card:hover {
            border-color: #667eea;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        
        .payment-card.selected {
            border-color: #667eea;
            background: linear-gradient(135deg, rgba(102, 126, 234, 0.1), rgba(118, 75, 162, 0.1));
        }
        
        .paystack-button {
            background: linear-gradient(135deg, #00d4aa 0%, #00a85a 100%);
            border: none;
            border-radius: 10px;
            padding: 12px 30px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .paystack-button:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(0, 212, 170, 0.4);
        }
        
        .amount-display {
            font-size: 2rem;
            font-weight: bold;
            color: #00d4aa;
        }
        
        .bank-form {
            background: #f8f9fa;
            border-radius: 15px;
            padding: 25px;
        }
    </style>
</head>
<body>
    <?php include 'includes/navbar.php'; ?>
    
    <div class="container mt-4">
        <div class="payment-container">
            <div class="text-center mb-4">
                <h2><i class="fas fa-credit-card"></i> Payment Center</h2>
                <p class="text-muted">Fund your account or withdraw to your bank</p>
            </div>
            
            <?php if (isset($_SESSION['success'])): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fas fa-check-circle me-2"></i>
                    <?php echo htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if (isset($_SESSION['error'])): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    <?php echo htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger" role="alert">
                    <h5><i class="fas fa-exclamation-triangle me-2"></i>Payment Errors</h5>
                    <?php foreach ($errors as $error): ?>
                        <div><?php echo htmlspecialchars($error); ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            
            <!-- Payment Type Selection -->
            <div class="row mb-4">
                <div class="col-md-6">
                    <div class="payment-card text-center" onclick="selectPaymentType('fund', this)">
                        <i class="fas fa-plus-circle fa-3x mb-3 text-success"></i>
                        <h5>Fund Account</h5>
                        <p class="text-muted">Add money to your account</p>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="payment-card text-center" onclick="selectPaymentType('withdraw', this)">
                        <i class="fas fa-minus-circle fa-3x mb-3 text-danger"></i>
                        <h5>Withdraw</h5>
                        <p class="text-muted">Send money to your bank</p>
                    </div>
                </div>
            </div>
            
            <!-- Fund Account Form -->
            <div id="fundForm" style="display: none;">
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-plus-circle"></i> Fund Account</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <input type="hidden" name="action" value="fund">
                            <div class="mb-3">
                                <label class="form-label">Amount (USD)</label>
                                <div class="input-group">
                                    <span class="input-group-text">$</span>
                                    <input type="number" class="form-control" name="amount" 
                                           step="0.01" min="1.00" required>
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">Payment Method</label>
                                <select class="form-select" name="payment_type" required>
                                    <option value="card">Debit/Credit Card</option>
                                    <option value="bank">Bank Transfer</option>
                                    <option value="ussd">USSD</option>
                                    <option value="qr">QR Code</option>
                                </select>
                            </div>
                            
                            <div class="mb-3">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="saveCard" name="save_card">
                                    <label class="form-check-label" for="saveCard">
                                        Save card for future payments
                                    </label>
                                </div>
                            </div>
                            
                            <div class="d-grid">
                                <button type="submit" class="btn btn-success paystack-button">
                                    <i class="fas fa-lock me-2"></i>Pay with Paystack
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            
            <!-- Withdraw Form -->
            <div id="withdrawForm" style="display: none;">
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-minus-circle"></i> Withdraw to Bank</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <input type="hidden" name="action" value="withdraw">
                            <div class="mb-3">
                                <label class="form-label">Amount (USD)</label>
                                <div class="input-group">
                                    <span class="input-group-text">$</span>
                                    <input type="number" class="form-control" name="amount" 
                                           step="0.01" min="1.00" required>
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">Select Bank</label>
                                <select class="form-select" name="bank_code" id="bankSelect" required>
                                    <option value="">Choose your bank</option>
                                </select>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">Account Number</label>
                                <input type="text" class="form-control" name="account_number" 
                                       placeholder="Enter account number" maxlength="10" required>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">Account Name</label>
                                <input type="text" class="form-control" name="account_name" 
                                       placeholder="Account name will be verified" readonly>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">Transaction PIN</label>
                                <input type="password" class="form-control" name="pin" 
                                       placeholder="Enter your transaction PIN" required>
                            </div>
                            
                            <div class="d-grid">
                                <button type="submit" class="btn btn-danger">
                                    <i class="fas fa-paper-plane me-2"></i>Withdraw Funds
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            
            <!-- Recent Transactions -->
            <div class="card mt-4">
                <div class="card-header">
                    <h6><i class="fas fa-history"></i> Recent Payment History</h6>
                </div>
                <div class="card-body">
                    <?php
                    $stmt = $pdo->prepare("
                        SELECT * FROM payment_attempts 
                        WHERE user_id = ? 
                        ORDER BY created_at DESC 
                        LIMIT 5
                    ");
                    $stmt->execute([$_SESSION['user_id']]);
                    $recentPayments = $stmt->fetchAll();
                    ?>
                    <?php if (empty($recentPayments)): ?>
                        <p class="text-muted">No payment history</p>
                    <?php else: ?>
                        <?php foreach ($recentPayments as $payment): ?>
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <div>
                                    <strong><?php echo ucfirst($payment['payment_type']); ?></strong>
                                    <br>
                                    <small class="text-muted"><?php echo date('M j, Y H:i', strtotime($payment['created_at'])); ?></small>
                                </div>
                                <div class="text-end">
                                    <strong>$<?php echo number_format($payment['amount'], 2); ?></strong>
                                    <br>
                                    <small class="badge bg-<?php echo $payment['status'] === 'completed' ? 'success' : ($payment['status'] === 'pending' ? 'warning' : 'danger'); ?>">
                                        <?php echo ucfirst($payment['status']); ?>
                                    </small>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        let selectedPaymentType = null;
        
        function selectPaymentType(type, element) {
            // Remove previous selection
            document.querySelectorAll('.payment-card').forEach(card => {
                card.classList.remove('selected');
            });
            
            // Add selection
            element.classList.add('selected');
            selectedPaymentType = type;
            
            // Hide all forms
            document.getElementById('fundForm').style.display = 'none';
            document.getElementById('withdrawForm').style.display = 'none';
            
            // Show relevant form
            if (type === 'fund') {
                document.getElementById('fundForm').style.display = 'block';
                loadBanks();
            } else if (type === 'withdraw') {
                document.getElementById('withdrawForm').style.display = 'block';
                loadBanks();
            }
        }
        
        function loadBanks() {
            // This would typically make an AJAX call to load banks from Paystack
            // For demo purposes, we'll use some common Nigerian banks
            const banks = [
                { code: '044', name: 'Access Bank' },
                { code: '014', name: 'Afribank' },
                { code: '023', name: 'Citibank' },
                { code: '050', name: 'Ecobank' },
                { code: '011', name: 'First Bank' },
                { code: '058', name: 'Guaranty Trust Bank' },
                { code: '030', name: 'Heritage Bank' },
                { code: '070', name: 'Fidelity Bank' },
                { code: '082', name: 'Keystone Bank' },
                { code: '076', name: 'Polaris Bank' },
                { code: '032', name: 'Union Bank' },
                { code: '033', name: 'United Bank for Africa' },
                { code: '215', name: 'Unity Bank' },
                { code: '035', name: 'Wema Bank' },
                { code: '057', name: 'Zenith Bank' },
                { code: '221', name: 'Stanbic IBTC Bank' },
                { code: '301', name: 'Jaiz Bank' },
                { code: '601', name: 'Providus Bank' },
                { code: '103', name: 'Suntrust Bank' },
                { code: '099', name: 'Online Payments' }
            ];
            
            const bankSelect = document.getElementById('bankSelect');
            if (bankSelect) {
                bankSelect.innerHTML = '<option value="">Choose your bank</option>';
                banks.forEach(bank => {
                    const option = document.createElement('option');
                    option.value = bank.code;
                    option.textContent = bank.name;
                    bankSelect.appendChild(option);
                });
            }
        }
        
        // Account number validation
        document.querySelector('input[name="account_number"]')?.addEventListener('input', function() {
            const accountNumber = this.value;
            const bankCode = document.querySelector('select[name="bank_code"]').value;
            const accountNameInput = document.querySelector('input[name="account_name"]');
            
            if (accountNumber.length === 10 && bankCode) {
                // In a real implementation, this would call Paystack's resolve account API
                // For demo purposes, we'll simulate account name resolution
                setTimeout(() => {
                    accountNameInput.value = 'Demo Account Name';
                }, 1000);
            } else {
                accountNameInput.value = '';
            }
        });
        
        // Form validation
        document.querySelectorAll('form').forEach(form => {
            form.addEventListener('submit', function(e) {
                if (!selectedPaymentType) {
                    e.preventDefault();
                    alert('Please select a payment type');
                    return;
                }
                
                const submitBtn = this.querySelector('button[type="submit"]');
                submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Processing...';
                submitBtn.disabled = true;
            });
        });
    </script>
</body>
</html>
