<?php
require_once 'config.php';
requireLogin();

// Get user accounts
$stmt = $pdo->prepare("SELECT * FROM accounts WHERE user_id = ? AND status = 'active'");
$stmt->execute([$_SESSION['user_id']]);
$accounts = $stmt->fetchAll();

// Get beneficiaries
$stmt = $pdo->prepare("SELECT * FROM beneficiaries WHERE user_id = ? AND is_active = TRUE");
$stmt->execute([$_SESSION['user_id']]);
$beneficiaries = $stmt->fetchAll();

// Handle transfer form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fromAccountId = (int)($_POST['from_account'] ?? 0);
    $transferType = sanitizeInput($_POST['transfer_type'] ?? '');
    $amount = (float)($_POST['amount'] ?? 0);
    $description = sanitizeInput($_POST['description'] ?? '');
    $pin = $_POST['pin'] ?? '';
    
    $errors = [];
    
    // Validate amount
    if ($amount <= 0) {
        $errors[] = "Amount must be greater than 0";
    }
    
    // Get from account details
    $fromAccount = null;
    foreach ($accounts as $account) {
        if ($account['id'] === $fromAccountId) {
            $fromAccount = $account;
            break;
        }
    }
    
    if (!$fromAccount) {
        $errors[] = "Invalid source account";
    } elseif ($amount > $fromAccount['balance']) {
        $errors[] = "Insufficient balance";
    }
    
    // Validate PIN (you should implement a proper PIN system)
    if (empty($pin)) {
        $errors[] = "Transaction PIN is required";
    }
    
    if (empty($errors)) {
        try {
            $pdo->beginTransaction();
            
            $referenceNumber = generateReference();
            $fee = 0.50; // Transfer fee
            
            if ($transferType === 'internal') {
                // Internal transfer to another user
                $toAccountNumber = sanitizeInput($_POST['to_account_number'] ?? '');
                $toAccountName = sanitizeInput($_POST['to_account_name'] ?? '');
                
                // Get recipient account
                $stmt = $pdo->prepare("SELECT * FROM accounts WHERE account_number = ? AND status = 'active'");
                $stmt->execute([$toAccountNumber]);
                $toAccount = $stmt->fetch();
                
                if (!$toAccount) {
                    $errors[] = "Recipient account not found";
                } elseif ($toAccount['id'] === $fromAccount['id']) {
                    $errors[] = "Cannot transfer to the same account";
                }
                
                if (empty($errors)) {
                    // Debit sender
                    $stmt = $pdo->prepare("
                        UPDATE accounts 
                        SET balance = balance - ? - ? 
                        WHERE id = ?
                    ");
                    $stmt->execute([$amount, $fee, $fromAccountId]);
                    
                    // Credit recipient
                    $stmt = $pdo->prepare("
                        UPDATE accounts 
                        SET balance = balance + ? 
                        WHERE id = ?
                    ");
                    $stmt->execute([$amount, $toAccount['id']]);
                    
                    // Record transaction
                    $stmt = $pdo->prepare("
                        INSERT INTO transactions (
                            from_account_id, to_account_id, transaction_type, 
                            amount, currency, fee, description, reference_number, status
                        ) VALUES (?, ?, 'transfer', ?, ?, ?, ?, ?, 'completed')
                    ");
                    $stmt->execute([
                        $fromAccountId,
                        $toAccount['id'],
                        $amount,
                        $fromAccount['currency'],
                        $fee,
                        $description ?: "Transfer to " . $toAccountName,
                        $referenceNumber
                    ]);
                    
                    // Send notification to recipient
                    $stmt = $pdo->prepare("
                        INSERT INTO notifications (user_id, title, message, notification_type, priority)
                        VALUES (?, 'Money Received', ?, 'transaction', 'medium')
                    ");
                    $stmt->execute([
                        $toAccount['user_id'],
                        "You received " . formatMoney($amount, $fromAccount['currency']) . " from " . $_SESSION['username']
                    ]);
                }
                
            } elseif ($transferType === 'beneficiary') {
                // Transfer to beneficiary
                $beneficiaryId = (int)($_POST['beneficiary_id'] ?? 0);
                
                $stmt = $pdo->prepare("SELECT * FROM beneficiaries WHERE id = ? AND user_id = ?");
                $stmt->execute([$beneficiaryId, $_SESSION['user_id']]);
                $beneficiary = $stmt->fetch();
                
                if (!$beneficiary) {
                    $errors[] = "Beneficiary not found";
                } else {
                    // Debit account
                    $stmt = $pdo->prepare("
                        UPDATE accounts 
                        SET balance = balance - ? - ? 
                        WHERE id = ?
                    ");
                    $stmt->execute([$amount, $fee, $fromAccountId]);
                    
                    // Record transaction (external transfer)
                    $stmt = $pdo->prepare("
                        INSERT INTO transactions (
                            from_account_id, transaction_type, amount, currency, 
                            fee, description, reference_number, status
                        ) VALUES (?, 'transfer', ?, ?, ?, ?, ?, 'completed')
                    ");
                    $stmt->execute([
                        $fromAccountId,
                        $amount,
                        $fromAccount['currency'],
                        $fee,
                        $description ?: "Transfer to " . $beneficiary['beneficiary_name'],
                        $referenceNumber
                    ]);
                }
                
            } elseif ($transferType === 'crypto') {
                // Crypto transfer
                $cryptoId = (int)($_POST['crypto_id'] ?? 0);
                $toAddress = sanitizeInput($_POST['to_address'] ?? '');
                
                if (!validateWalletAddress($toAddress)) {
                    $errors[] = "Invalid wallet address";
                } else {
                    // Get crypto wallet
                    $stmt = $pdo->prepare("
                        SELECT cw.*, c.symbol FROM crypto_wallets cw 
                        JOIN cryptocurrencies c ON cw.crypto_id = c.id 
                        WHERE cw.user_id = ? AND cw.crypto_id = ?
                    ");
                    $stmt->execute([$_SESSION['user_id'], $cryptoId]);
                    $cryptoWallet = $stmt->fetch();
                    
                    if (!$cryptoWallet || $amount > $cryptoWallet['balance']) {
                        $errors[] = "Insufficient crypto balance";
                    } else {
                        // Update crypto balance
                        $stmt = $pdo->prepare("
                            UPDATE crypto_wallets 
                            SET balance = balance - ? 
                            WHERE id = ?
                        ");
                        $stmt->execute([$amount, $cryptoWallet['id']]);
                        
                        // Record transaction
                        $stmt = $pdo->prepare("
                            INSERT INTO transactions (
                                from_wallet_id, transaction_type, amount, currency, 
                                description, reference_number, status
                            ) VALUES (?, 'crypto_sell', ?, ?, ?, ?, 'pending')
                        ");
                        $stmt->execute([
                            $cryptoWallet['id'],
                            $amount,
                            $cryptoWallet['symbol'],
                            "Crypto transfer to " . substr($toAddress, 0, 10) . "...",
                            $referenceNumber
                        ]);
                        
                        // TODO: Process blockchain transaction
                        // This would involve Web3.js integration
                    }
                }
            }
            
            if (empty($errors)) {
                $pdo->commit();
                
                // Log transaction
                logSecurity($_SESSION['user_id'], 'transfer', true, [
                    'amount' => $amount,
                    'currency' => $fromAccount['currency'],
                    'reference' => $referenceNumber
                ]);
                
                $_SESSION['success'] = "Transfer completed successfully. Reference: " . $referenceNumber;
                header('Location: transfer.php');
                exit;
            } else {
                $pdo->rollback();
            }
            
        } catch (Exception $e) {
            $pdo->rollback();
            $errors[] = "Transfer failed. Please try again.";
            logSecurity($_SESSION['user_id'], 'transfer', false, ['error' => $e->getMessage()]);
        }
    }
}

// Get cryptocurrencies
$stmt = $pdo->prepare("SELECT * FROM cryptocurrencies WHERE is_active = TRUE");
$stmt->execute();
$cryptocurrencies = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Transfer - <?php echo APP_NAME; ?></title>
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link href="assets/css/style.css" rel="stylesheet">
    
    <style>
        .transfer-container {
            max-width: 800px;
            margin: 0 auto;
        }
        
        .account-card {
            border: 2px solid #e0e0e0;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 15px;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .account-card:hover {
            border-color: #667eea;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        
        .account-card.selected {
            border-color: #667eea;
            background: linear-gradient(135deg, rgba(102, 126, 234, 0.1), rgba(118, 75, 162, 0.1));
        }
        
        .transfer-type-btn {
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 10px;
            border: 2px solid #e0e0e0;
            background: white;
            transition: all 0.3s ease;
        }
        
        .transfer-type-btn:hover {
            border-color: #667eea;
            background: rgba(102, 126, 234, 0.05);
        }
        
        .transfer-type-btn.active {
            border-color: #667eea;
            background: linear-gradient(135deg, rgba(102, 126, 234, 0.1), rgba(118, 75, 162, 0.1));
        }
        
        .amount-display {
            font-size: 2rem;
            font-weight: bold;
            color: #667eea;
        }
        
        .fee-display {
            color: #dc3545;
            font-size: 0.9rem;
        }
        
        .beneficiary-card {
            border: 1px solid #e0e0e0;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 10px;
            cursor: pointer;
            transition: all 0.2s ease;
        }
        
        .beneficiary-card:hover {
            background: #f8f9fa;
            border-color: #667eea;
        }
        
        .beneficiary-card.selected {
            background: linear-gradient(135deg, rgba(102, 126, 234, 0.1), rgba(118, 75, 162, 0.1));
            border-color: #667eea;
        }
        
        @keyframes slideInUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .animate-slide-up {
            animation: slideInUp 0.5s ease-out;
        }
    </style>
</head>
<body>
    <?php include 'includes/navbar.php'; ?>
    
    <div class="container mt-4">
        <div class="transfer-container animate-slide-up">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h2><i class="fas fa-paper-plane"></i> Make Transfer</h2>
                <a href="index.php" class="btn btn-outline-secondary">
                    <i class="fas fa-arrow-left"></i> Back to Dashboard
                </a>
            </div>
            
            <?php if (isset($_SESSION['success'])): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fas fa-check-circle me-2"></i>
                    <?php echo htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger" role="alert">
                    <h5><i class="fas fa-exclamation-triangle me-2"></i>Transfer Errors</h5>
                    <?php foreach ($errors as $error): ?>
                        <div><?php echo htmlspecialchars($error); ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            
            <form method="POST" id="transferForm">
                <!-- Select Source Account -->
                <div class="mb-4">
                    <h5><i class="fas fa-wallet"></i> Select Source Account</h5>
                    <div class="row">
                        <?php foreach ($accounts as $account): ?>
                            <div class="col-md-6">
                                <div class="account-card" onclick="selectAccount(<?php echo $account['id']; ?>, this)">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div>
                                            <h6 class="mb-1"><?php echo ucfirst($account['account_type']); ?></h6>
                                            <small class="text-muted"><?php echo $account['account_number']; ?></small>
                                        </div>
                                        <div class="text-end">
                                            <strong><?php echo $account['currency']; ?><?php echo number_format($account['balance'], 2); ?></strong>
                                            <br>
                                            <small class="text-muted">Available</small>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <input type="hidden" name="from_account" id="fromAccount" required>
                </div>
                
                <!-- Transfer Type -->
                <div class="mb-4">
                    <h5><i class="fas fa-exchange-alt"></i> Transfer Type</h5>
                    <div class="row">
                        <div class="col-md-4">
                            <div class="transfer-type-btn text-center" onclick="selectTransferType('internal', this)">
                                <i class="fas fa-user-friends fa-2x mb-2 text-primary"></i>
                                <h6>Internal Transfer</h6>
                                <small>Transfer to another user</small>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="transfer-type-btn text-center" onclick="selectTransferType('beneficiary', this)">
                                <i class="fas fa-users fa-2x mb-2 text-success"></i>
                                <h6>Beneficiary</h6>
                                <small>Transfer to saved beneficiary</small>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="transfer-type-btn text-center" onclick="selectTransferType('crypto', this)">
                                <i class="fab fa-bitcoin fa-2x mb-2 text-warning"></i>
                                <h6>Crypto Transfer</h6>
                                <small>Transfer cryptocurrency</small>
                            </div>
                        </div>
                    </div>
                    <input type="hidden" name="transfer_type" id="transferType" required>
                </div>
                
                <!-- Transfer Details (Dynamic) -->
                <div id="transferDetails" style="display: none;">
                    <!-- Internal Transfer -->
                    <div id="internalTransfer" style="display: none;">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Recipient Account Number</label>
                                <input type="text" class="form-control" name="to_account_number" 
                                       placeholder="Enter account number" maxlength="20">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Recipient Name</label>
                                <input type="text" class="form-control" name="to_account_name" 
                                       placeholder="Enter recipient name">
                            </div>
                        </div>
                    </div>
                    
                    <!-- Beneficiary Transfer -->
                    <div id="beneficiaryTransfer" style="display: none;">
                        <div class="mb-3">
                            <label class="form-label">Select Beneficiary</label>
                            <div class="beneficiary-list">
                                <?php foreach ($beneficiaries as $beneficiary): ?>
                                    <div class="beneficiary-card" onclick="selectBeneficiary(<?php echo $beneficiary['id']; ?>, this)">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <div>
                                                <strong><?php echo htmlspecialchars($beneficiary['beneficiary_name']); ?></strong>
                                                <br>
                                                <small class="text-muted"><?php echo htmlspecialchars($beneficiary['account_number']); ?></small>
                                            </div>
                                            <div>
                                                <small class="text-muted"><?php echo htmlspecialchars($beneficiary['bank_name']); ?></small>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <input type="hidden" name="beneficiary_id" id="beneficiaryId">
                        </div>
                    </div>
                    
                    <!-- Crypto Transfer -->
                    <div id="cryptoTransfer" style="display: none;">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Cryptocurrency</label>
                                <select class="form-select" name="crypto_id" id="cryptoSelect">
                                    <option value="">Select cryptocurrency</option>
                                    <?php foreach ($cryptocurrencies as $crypto): ?>
                                        <option value="<?php echo $crypto['id']; ?>"><?php echo $crypto['symbol']; ?> - <?php echo $crypto['name']; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Wallet Address</label>
                                <input type="text" class="form-control" name="to_address" 
                                       placeholder="0x..." maxlength="42">
                            </div>
                        </div>
                    </div>
                    
                    <!-- Amount and Description -->
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Amount</label>
                            <div class="input-group">
                                <span class="input-group-text" id="currencySymbol">$</span>
                                <input type="number" class="form-control" name="amount" 
                                       step="0.01" min="0.01" required>
                            </div>
                            <div class="mt-2">
                                <span class="fee-display">Transfer fee: $0.50</span>
                            </div>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Transaction PIN</label>
                            <input type="password" class="form-control" name="pin" 
                                   placeholder="Enter your PIN" required>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Description (Optional)</label>
                        <textarea class="form-control" name="description" rows="3" 
                                  placeholder="Add a note for this transfer"></textarea>
                    </div>
                    
                    <!-- Summary -->
                    <div class="card bg-light mb-3">
                        <div class="card-body">
                            <h6>Transfer Summary</h6>
                            <div class="d-flex justify-content-between">
                                <span>Amount:</span>
                                <span class="amount-display" id="summaryAmount">$0.00</span>
                            </div>
                            <div class="d-flex justify-content-between">
                                <span>Fee:</span>
                                <span class="fee-display">$0.50</span>
                            </div>
                            <hr>
                            <div class="d-flex justify-content-between">
                                <strong>Total:</strong>
                                <strong class="text-primary" id="summaryTotal">$0.50</strong>
                            </div>
                        </div>
                    </div>
                    
                    <div class="d-grid">
                        <button type="submit" class="btn btn-primary btn-lg">
                            <i class="fas fa-paper-plane me-2"></i>Complete Transfer
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        let selectedAccount = null;
        let selectedTransferType = null;
        let selectedBeneficiary = null;
        
        function selectAccount(accountId, element) {
            // Remove previous selection
            document.querySelectorAll('.account-card').forEach(card => {
                card.classList.remove('selected');
            });
            
            // Add selection
            element.classList.add('selected');
            selectedAccount = accountId;
            document.getElementById('fromAccount').value = accountId;
        }
        
        function selectTransferType(type, element) {
            // Remove previous selection
            document.querySelectorAll('.transfer-type-btn').forEach(btn => {
                btn.classList.remove('active');
            });
            
            // Add selection
            element.classList.add('active');
            selectedTransferType = type;
            document.getElementById('transferType').value = type;
            
            // Show transfer details
            document.getElementById('transferDetails').style.display = 'block';
            
            // Hide all transfer forms
            document.getElementById('internalTransfer').style.display = 'none';
            document.getElementById('beneficiaryTransfer').style.display = 'none';
            document.getElementById('cryptoTransfer').style.display = 'none';
            
            // Show relevant form
            if (type === 'internal') {
                document.getElementById('internalTransfer').style.display = 'block';
            } else if (type === 'beneficiary') {
                document.getElementById('beneficiaryTransfer').style.display = 'block';
            } else if (type === 'crypto') {
                document.getElementById('cryptoTransfer').style.display = 'block';
                document.getElementById('currencySymbol').textContent = '₿';
            } else {
                document.getElementById('currencySymbol').textContent = '$';
            }
        }
        
        function selectBeneficiary(beneficiaryId, element) {
            // Remove previous selection
            document.querySelectorAll('.beneficiary-card').forEach(card => {
                card.classList.remove('selected');
            });
            
            // Add selection
            element.classList.add('selected');
            selectedBeneficiary = beneficiaryId;
            document.getElementById('beneficiaryId').value = beneficiaryId;
        }
        
        // Update summary when amount changes
        document.querySelector('input[name="amount"]').addEventListener('input', function() {
            const amount = parseFloat(this.value) || 0;
            const fee = 0.50;
            const total = amount + fee;
            
            document.getElementById('summaryAmount').textContent = '$' + amount.toFixed(2);
            document.getElementById('summaryTotal').textContent = '$' + total.toFixed(2);
        });
        
        // Form validation
        document.getElementById('transferForm').addEventListener('submit', function(e) {
            if (!selectedAccount) {
                e.preventDefault();
                alert('Please select a source account');
                return;
            }
            
            if (!selectedTransferType) {
                e.preventDefault();
                alert('Please select a transfer type');
                return;
            }
            
            if (selectedTransferType === 'beneficiary' && !selectedBeneficiary) {
                e.preventDefault();
                alert('Please select a beneficiary');
                return;
            }
        });
    </script>
</body>
</html>
