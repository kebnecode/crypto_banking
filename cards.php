<?php
require_once 'config.php';
requireLogin();

// Get user cards
$stmt = $pdo->prepare("
    SELECT c.*, a.account_number, a.currency 
    FROM cards c 
    JOIN accounts a ON c.account_id = a.id 
    WHERE c.user_id = ? 
    ORDER BY c.created_at DESC
");
$stmt->execute([$_SESSION['user_id']]);
$cards = $stmt->fetchAll();

// Get user accounts for card creation
$stmt = $pdo->prepare("SELECT * FROM accounts WHERE user_id = ? AND status = 'active'");
$stmt->execute([$_SESSION['user_id']]);
$accounts = $stmt->fetchAll();

// Handle card application
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'apply') {
    $accountId = (int)($_POST['account_id'] ?? 0);
    $cardType = sanitizeInput($_POST['card_type'] ?? '');
    $cardBrand = sanitizeInput($_POST['card_brand'] ?? '');
    $cardholderName = sanitizeInput($_POST['cardholder_name'] ?? '');
    $dailyLimit = (float)($_POST['daily_limit'] ?? 1000);
    $monthlyLimit = (float)($_POST['monthly_limit'] ?? 10000);
    
    $errors = [];
    
    if (empty($cardType) || !in_array($cardType, ['debit', 'credit'])) {
        $errors[] = "Invalid card type";
    }
    
    if (empty($cardBrand) || !in_array($cardBrand, ['visa', 'mastercard', 'amex'])) {
        $errors[] = "Invalid card brand";
    }
    
    if (empty($cardholderName)) {
        $errors[] = "Cardholder name is required";
    }
    
    // Validate account ownership
    $validAccount = false;
    foreach ($accounts as $account) {
        if ($account['id'] === $accountId) {
            $validAccount = true;
            break;
        }
    }
    
    if (!$validAccount) {
        $errors[] = "Invalid account selected";
    }
    
    if (empty($errors)) {
        try {
            $pdo->beginTransaction();
            
            // Generate card number (simplified for demo)
            $cardNumber = generateCardNumber($cardBrand);
            $cvv = str_pad(random_int(0, 999), 3, '0', STR_PAD_LEFT);
            $expiryDate = date('Y-m-d', strtotime('+3 years'));
            
            // Encrypt sensitive data
            $encryptedCardNumber = encrypt($cardNumber);
            $encryptedCvv = encrypt($cvv);
            
            // Create card
            $stmt = $pdo->prepare("
                INSERT INTO cards (
                    user_id, account_id, card_number_encrypted, card_type, card_brand, 
                    expiry_date, cvv_encrypted, cardholder_name, daily_limit, monthly_limit, created_at, expires_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?)
            ");
            $stmt->execute([
                $_SESSION['user_id'],
                $accountId,
                $encryptedCardNumber,
                $cardType,
                $cardBrand,
                $expiryDate,
                $encryptedCvv,
                $cardholderName,
                $dailyLimit,
                $monthlyLimit,
                $expiryDate
            ]);
            
            $cardId = $pdo->lastInsertId();
            
            // Create notification
            $stmt = $pdo->prepare("
                INSERT INTO notifications (user_id, title, message, notification_type, priority)
                VALUES (?, 'Card Application Approved', ?, 'security', 'medium')
            ");
            $stmt->execute([
                $_SESSION['user_id'],
                "Your new {$cardBrand} {$cardType} card has been approved and will be delivered within 5-7 business days."
            ]);
            
            $pdo->commit();
            
            $_SESSION['success'] = "Card application submitted successfully. Your new card will arrive soon.";
            header('Location: cards.php');
            exit;
            
        } catch (Exception $e) {
            $pdo->rollback();
            $errors[] = "Card application failed. Please try again.";
        }
    }
}

// Handle card actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'manage') {
    $cardId = (int)($_POST['card_id'] ?? 0);
    $action = sanitizeInput($_POST['card_action'] ?? '');
    
    // Validate card ownership
    $stmt = $pdo->prepare("SELECT * FROM cards WHERE id = ? AND user_id = ?");
    $stmt->execute([$cardId, $_SESSION['user_id']]);
    $card = $stmt->fetch();
    
    if (!$card) {
        $errors[] = "Card not found";
    } else {
        try {
            switch ($action) {
                case 'freeze':
                    $stmt = $pdo->prepare("UPDATE cards SET is_active = FALSE WHERE id = ?");
                    $stmt->execute([$cardId]);
                    $_SESSION['success'] = "Card has been frozen successfully.";
                    break;
                    
                case 'unfreeze':
                    $stmt = $pdo->prepare("UPDATE cards SET is_active = TRUE WHERE id = ?");
                    $stmt->execute([$cardId]);
                    $_SESSION['success'] = "Card has been unfrozen successfully.";
                    break;
                    
                case 'update_limits':
                    $dailyLimit = (float)($_POST['new_daily_limit'] ?? 1000);
                    $monthlyLimit = (float)($_POST['new_monthly_limit'] ?? 10000);
                    
                    $stmt = $pdo->prepare("
                        UPDATE cards 
                        SET daily_limit = ?, monthly_limit = ? 
                        WHERE id = ?
                    ");
                    $stmt->execute([$dailyLimit, $monthlyLimit, $cardId]);
                    $_SESSION['success'] = "Card limits updated successfully.";
                    break;
                    
                case 'cancel':
                    $stmt = $pdo->prepare("UPDATE cards SET is_active = FALSE WHERE id = ?");
                    $stmt->execute([$cardId]);
                    $_SESSION['success'] = "Card has been cancelled successfully.";
                    break;
            }
            
            header('Location: cards.php');
            exit;
            
        } catch (Exception $e) {
            $errors[] = "Card action failed. Please try again.";
        }
    }
}

function generateCardNumber($brand) {
    $prefixes = [
        'visa' => '4',
        'mastercard' => '5',
        'amex' => '3'
    ];
    
    $prefix = $prefixes[$brand] ?? '4';
    $number = $prefix;
    
    for ($i = 0; $i < 15; $i++) {
        $number .= random_int(0, 9);
    }
    
    return $number;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cards - <?php echo APP_NAME; ?></title>
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link href="assets/css/style.css" rel="stylesheet">
    
    <style>
        .card-display {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border-radius: 15px;
            padding: 25px;
            color: white;
            margin-bottom: 20px;
            position: relative;
            overflow: hidden;
            min-height: 200px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
            transition: transform 0.3s ease;
        }
        
        .card-display:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 40px rgba(0,0,0,0.3);
        }
        
        .card-display::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
            animation: rotate 30s linear infinite;
        }
        
        .card-number {
            font-size: 1.2rem;
            letter-spacing: 2px;
            margin: 15px 0;
            font-family: 'Courier New', monospace;
        }
        
        .card-chip {
            width: 40px;
            height: 30px;
            background: linear-gradient(135deg, #ffd700, #ffed4e);
            border-radius: 5px;
            display: inline-block;
            margin-bottom: 15px;
        }
        
        .card-brand {
            position: absolute;
            top: 20px;
            right: 20px;
            font-size: 1.5rem;
            font-weight: bold;
        }
        
        .card-actions {
            background: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
        }
        
        .limit-display {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 15px;
        }
        
        .limit-progress {
            height: 8px;
            border-radius: 4px;
            background: #e0e0e0;
            overflow: hidden;
            margin-top: 10px;
        }
        
        .limit-progress .progress-bar {
            background: linear-gradient(90deg, #28a745, #20c997);
            transition: width 0.6s ease;
        }
        
        .card-offer {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            color: white;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 15px;
            transition: all 0.3s ease;
        }
        
        .card-offer:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 30px rgba(40, 167, 69, 0.3);
        }
        
        .status-badge {
            padding: 5px 10px;
            border-radius: 20px;
            font-weight: bold;
            font-size: 0.8rem;
        }
        
        .status-active {
            background: rgba(40, 167, 69, 0.1);
            color: #28a745;
        }
        
        .status-inactive {
            background: rgba(220, 53, 69, 0.1);
            color: #dc3545;
        }
    </style>
</head>
<body>
    <?php include 'includes/navbar.php'; ?>
    
    <div class="container mt-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="fas fa-credit-card"></i> Cards & Payment</h2>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#cardApplicationModal">
                <i class="fas fa-plus"></i> Apply for Card
            </button>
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
                <h5><i class="fas fa-exclamation-triangle me-2"></i>Card Errors</h5>
                <?php foreach ($errors as $error): ?>
                    <div><?php echo htmlspecialchars($error); ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        
        <!-- Card Offers -->
        <div class="row mb-4">
            <div class="col-12">
                <h5><i class="fas fa-gift"></i> Special Card Offers</h5>
            </div>
            <div class="col-md-4">
                <div class="card-offer">
                    <h6><i class="fas fa-percentage"></i> Cashback Rewards</h6>
                    <p class="mb-2">Get 5% cashback on all purchases for the first 3 months</p>
                    <button class="btn btn-light btn-sm" onclick="applyForCard('debit', 'visa')">Apply Now</button>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card-offer">
                    <h6><i class="fas fa-plane"></i> Travel Benefits</h6>
                    <p class="mb-2">Earn 2x miles on travel and dining purchases</p>
                    <button class="btn btn-light btn-sm" onclick="applyForCard('credit', 'mastercard')">Apply Now</button>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card-offer">
                    <h6><i class="fas fa-shield-alt"></i> Premium Security</h6>
                    <p class="mb-2">Advanced fraud protection and zero liability</p>
                    <button class="btn btn-light btn-sm" onclick="applyForCard('credit', 'amex')">Apply Now</button>
                </div>
            </div>
        </div>
        
        <!-- Your Cards -->
        <div class="row">
            <div class="col-12">
                <h5><i class="fas fa-wallet"></i> Your Cards</h5>
            </div>
            <?php if (empty($cards)): ?>
                <div class="col-12">
                    <div class="text-center py-5">
                        <i class="fas fa-credit-card fa-4x text-muted mb-3"></i>
                        <h5>No cards yet</h5>
                        <p class="text-muted">Apply for a card to start making payments</p>
                        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#cardApplicationModal">
                            Apply for Card
                        </button>
                    </div>
                </div>
            <?php else: ?>
                <?php foreach ($cards as $card): ?>
                    <div class="col-md-6">
                        <div class="card-display">
                            <div class="card-brand">
                                <?php echo strtoupper($card['card_brand']); ?>
                            </div>
                            <div class="card-chip"></div>
                            <div class="card-number">
                                **** **** **** <?php echo substr(decrypt($card['card_number_encrypted']), -4); ?>
                            </div>
                            <div class="d-flex justify-content-between">
                                <div>
                                    <small class="text-white-50">Cardholder</small>
                                    <div><?php echo htmlspecialchars($card['cardholder_name']); ?></div>
                                </div>
                                <div class="text-end">
                                    <small class="text-white-50">Expires</small>
                                    <div><?php echo date('m/y', strtotime($card['expiry_date'])); ?></div>
                                </div>
                            </div>
                            <div class="mt-3">
                                <span class="status-badge <?php echo $card['is_active'] ? 'status-active' : 'status-inactive'; ?>">
                                    <?php echo $card['is_active'] ? 'Active' : 'Inactive'; ?>
                                </span>
                                <span class="badge bg-light text-dark ms-2">
                                    <?php echo ucfirst($card['card_type']); ?>
                                </span>
                            </div>
                        </div>
                        
                        <div class="card-actions">
                            <h6><i class="fas fa-cog"></i> Card Management</h6>
                            
                            <div class="limit-display">
                                <div class="d-flex justify-content-between">
                                    <span>Daily Limit</span>
                                    <span>$<?php echo number_format($card['daily_limit'], 2); ?></span>
                                </div>
                                <div class="limit-progress">
                                    <div class="progress-bar" style="width: 30%"></div>
                                </div>
                            </div>
                            
                            <div class="limit-display">
                                <div class="d-flex justify-content-between">
                                    <span>Monthly Limit</span>
                                    <span>$<?php echo number_format($card['monthly_limit'], 2); ?></span>
                                </div>
                                <div class="limit-progress">
                                    <div class="progress-bar" style="width: 65%"></div>
                                </div>
                            </div>
                            
                            <div class="d-grid gap-2">
                                <div class="btn-group" role="group">
                                    <button class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" 
                                            data-bs-target="#cardLimitsModal" onclick="setCardForLimits(<?php echo $card['id']; ?>, <?php echo $card['daily_limit']; ?>, <?php echo $card['monthly_limit']; ?>)">
                                        <i class="fas fa-sliders-h"></i> Limits
                                    </button>
                                    <?php if ($card['is_active']): ?>
                                        <button class="btn btn-outline-warning btn-sm" onclick="manageCard(<?php echo $card['id']; ?>, 'freeze')">
                                            <i class="fas fa-snowflake"></i> Freeze
                                        </button>
                                    <?php else: ?>
                                        <button class="btn btn-outline-success btn-sm" onclick="manageCard(<?php echo $card['id']; ?>, 'unfreeze')">
                                            <i class="fas fa-sun"></i> Unfreeze
                                        </button>
                                    <?php endif; ?>
                                    <button class="btn btn-outline-danger btn-sm" onclick="manageCard(<?php echo $card['id']; ?>, 'cancel')">
                                        <i class="fas fa-times"></i> Cancel
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        
        <!-- Card Statistics -->
        <div class="row mt-4">
            <div class="col-md-3">
                <div class="card text-center">
                    <div class="card-body">
                        <i class="fas fa-credit-card fa-2x text-primary mb-2"></i>
                        <h5><?php echo count($cards); ?></h5>
                        <small class="text-muted">Total Cards</small>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card text-center">
                    <div class="card-body">
                        <i class="fas fa-check-circle fa-2x text-success mb-2"></i>
                        <h5><?php echo count(array_filter($cards, fn($c) => $c['is_active'])); ?></h5>
                        <small class="text-muted">Active Cards</small>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card text-center">
                    <div class="card-body">
                        <i class="fas fa-shopping-cart fa-2x text-info mb-2"></i>
                        <h5>$2,456</h5>
                        <small class="text-muted">This Month</small>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card text-center">
                    <div class="card-body">
                        <i class="fas fa-percentage fa-2x text-warning mb-2"></i>
                        <h5>5.2%</h5>
                        <small class="text-muted">Cashback Rate</small>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Card Application Modal -->
    <div class="modal fade" id="cardApplicationModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-credit-card"></i> Apply for New Card</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <input type="hidden" name="action" value="apply">
                    <div class="modal-body">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Card Type</label>
                                <select class="form-select" name="card_type" required>
                                    <option value="">Select card type</option>
                                    <option value="debit">Debit Card</option>
                                    <option value="credit">Credit Card</option>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Card Brand</label>
                                <select class="form-select" name="card_brand" required>
                                    <option value="">Select brand</option>
                                    <option value="visa">Visa</option>
                                    <option value="mastercard">Mastercard</option>
                                    <option value="amex">American Express</option>
                                </select>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Cardholder Name</label>
                            <input type="text" class="form-control" name="cardholder_name" required>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Link to Account</label>
                            <select class="form-select" name="account_id" required>
                                <option value="">Select account</option>
                                <?php foreach ($accounts as $account): ?>
                                    <option value="<?php echo $account['id']; ?>">
                                        <?php echo ucfirst($account['account_type']); ?> - <?php echo $account['account_number']; ?> (<?php echo $account['currency']; ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Daily Limit ($)</label>
                                <input type="number" class="form-control" name="daily_limit" value="1000" min="100" step="100" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Monthly Limit ($)</label>
                                <input type="number" class="form-control" name="monthly_limit" value="10000" min="1000" step="1000" required>
                            </div>
                        </div>
                        
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle me-2"></i>
                            <strong>Important:</strong> Card applications are subject to approval. 
                            Your card will be delivered within 5-7 business days after approval.
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-paper-plane"></i> Submit Application
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Card Limits Modal -->
    <div class="modal fade" id="cardLimitsModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-sliders-h"></i> Update Card Limits</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <input type="hidden" name="action" value="manage">
                    <input type="hidden" name="card_action" value="update_limits">
                    <input type="hidden" name="card_id" id="limitsCardId">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Daily Limit ($)</label>
                            <input type="number" class="form-control" name="new_daily_limit" id="newDailyLimit" min="100" step="100" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Monthly Limit ($)</label>
                            <input type="number" class="form-control" name="new_monthly_limit" id="newMonthlyLimit" min="1000" step="1000" required>
                        </div>
                        
                        <div class="alert alert-warning">
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            Changes to card limits will take effect immediately.
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Update Limits
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        function applyForCard(cardType, cardBrand) {
            document.getElementById('cardApplicationModal').querySelector('select[name="card_type"]').value = cardType;
            document.getElementById('cardApplicationModal').querySelector('select[name="card_brand"]').value = cardBrand;
            
            const modal = new bootstrap.Modal(document.getElementById('cardApplicationModal'));
            modal.show();
        }
        
        function manageCard(cardId, action) {
            if (action === 'cancel') {
                if (!confirm('Are you sure you want to cancel this card? This action cannot be undone.')) {
                    return;
                }
            }
            
            const form = document.createElement('form');
            form.method = 'POST';
            form.innerHTML = `
                <input type="hidden" name="action" value="manage">
                <input type="hidden" name="card_id" value="${cardId}">
                <input type="hidden" name="card_action" value="${action}">
            `;
            document.body.appendChild(form);
            form.submit();
        }
        
        function setCardForLimits(cardId, dailyLimit, monthlyLimit) {
            document.getElementById('limitsCardId').value = cardId;
            document.getElementById('newDailyLimit').value = dailyLimit;
            document.getElementById('newMonthlyLimit').value = monthlyLimit;
        }
    </script>
</body>
</html>
