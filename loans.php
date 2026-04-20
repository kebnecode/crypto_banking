<?php
require_once 'config.php';
requireLogin();

// Get user loans
$stmt = $pdo->prepare("
    SELECT l.*, a.account_number, a.currency 
    FROM loans l 
    JOIN accounts a ON l.account_id = a.id 
    WHERE l.user_id = ? 
    ORDER BY l.application_date DESC
");
$stmt->execute([$_SESSION['user_id']]);
$loans = $stmt->fetchAll();

// Get loan offers
$loanOffers = [
    ['type' => 'personal', 'min_amount' => 1000, 'max_amount' => 50000, 'interest_rate' => 8.5, 'term_months' => 12],
    ['type' => 'business', 'min_amount' => 5000, 'max_amount' => 100000, 'interest_rate' => 7.5, 'term_months' => 24],
    ['type' => 'mortgage', 'min_amount' => 50000, 'max_amount' => 500000, 'interest_rate' => 4.5, 'term_months' => 360],
    ['type' => 'auto', 'min_amount' => 5000, 'max_amount' => 75000, 'interest_rate' => 6.5, 'term_months' => 60],
    ['type' => 'crypto_collateralized', 'min_amount' => 1000, 'max_amount' => 25000, 'interest_rate' => 12.0, 'term_months' => 6]
];

// Handle loan application
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'apply') {
    $loanType = sanitizeInput($_POST['loan_type'] ?? '');
    $amount = (float)($_POST['amount'] ?? 0);
    $termMonths = (int)($_POST['term_months'] ?? 0);
    $purpose = sanitizeInput($_POST['purpose'] ?? '');
    $collateralType = sanitizeInput($_POST['collateral_type'] ?? '');
    $collateralValue = (float)($_POST['collateral_value'] ?? 0);
    
    $errors = [];
    
    if ($amount <= 0) {
        $errors[] = "Loan amount must be greater than 0";
    }
    
    // Validate loan type and amount
    $validLoan = null;
    foreach ($loanOffers as $offer) {
        if ($offer['type'] === $loanType) {
            $validLoan = $offer;
            break;
        }
    }
    
    if (!$validLoan) {
        $errors[] = "Invalid loan type";
    } elseif ($amount < $validLoan['min_amount'] || $amount > $validLoan['max_amount']) {
        $errors[] = "Loan amount must be between $" . number_format($validLoan['min_amount']) . " and $" . number_format($validLoan['max_amount']);
    }
    
    // Get user account
    $stmt = $pdo->prepare("SELECT * FROM accounts WHERE user_id = ? AND currency = 'USD' AND status = 'active'");
    $stmt->execute([$_SESSION['user_id']]);
    $account = $stmt->fetch();
    
    if (!$account) {
        $errors[] = "No active USD account found";
    }
    
    if (empty($errors)) {
        try {
            $pdo->beginTransaction();
            
            // Calculate monthly payment
            $monthlyInterestRate = $validLoan['interest_rate'] / 100 / 12;
            $monthlyPayment = $amount * ($monthlyInterestRate * pow(1 + $monthlyInterestRate, $termMonths)) / (pow(1 + $monthlyInterestRate, $termMonths) - 1);
            
            // Create loan application
            $stmt = $pdo->prepare("
                INSERT INTO loans (
                    user_id, account_id, loan_type, principal_amount, interest_rate, 
                    term_months, monthly_payment, remaining_balance, collateral_type, 
                    collateral_value, status, application_date, due_date
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', NOW(), DATE_ADD(NOW(), INTERVAL ? MONTH))
            ");
            $stmt->execute([
                $_SESSION['user_id'],
                $account['id'],
                $loanType,
                $amount,
                $validLoan['interest_rate'],
                $termMonths,
                $monthlyPayment,
                $amount,
                $collateralType,
                $collateralValue,
                $termMonths
            ]);
            
            $loanId = $pdo->lastInsertId();
            
            // Create notification
            $stmt = $pdo->prepare("
                INSERT INTO notifications (user_id, title, message, notification_type, priority)
                VALUES (?, 'Loan Application Submitted', ?, 'loan', 'medium')
            ");
            $stmt->execute([
                $_SESSION['user_id'],
                "Your loan application for $" . number_format($amount) . " has been submitted and is under review."
            ]);
            
            $pdo->commit();
            
            $_SESSION['success'] = "Loan application submitted successfully. Reference: L" . str_pad($loanId, 6, '0', STR_PAD_LEFT);
            header('Location: loans.php');
            exit;
            
        } catch (Exception $e) {
            $pdo->rollback();
            $errors[] = "Loan application failed. Please try again.";
        }
    }
}

// Handle loan payment
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'pay') {
    $loanId = (int)($_POST['loan_id'] ?? 0);
    $amount = (float)($_POST['payment_amount'] ?? 0);
    
    $errors = [];
    
    if ($amount <= 0) {
        $errors[] = "Payment amount must be greater than 0";
    }
    
    // Get loan details
    $stmt = $pdo->prepare("SELECT * FROM loans WHERE id = ? AND user_id = ?");
    $stmt->execute([$loanId, $_SESSION['user_id']]);
    $loan = $stmt->fetch();
    
    if (!$loan) {
        $errors[] = "Loan not found";
    } elseif ($loan['status'] !== 'active') {
        $errors[] = "Loan is not active";
    } elseif ($amount > $loan['remaining_balance']) {
        $errors[] = "Payment amount exceeds remaining balance";
    }
    
    // Get user account
    $stmt = $pdo->prepare("SELECT * FROM accounts WHERE user_id = ? AND currency = 'USD' AND status = 'active'");
    $stmt->execute([$_SESSION['user_id']]);
    $account = $stmt->fetch();
    
    if (!$account || $account['balance'] < $amount) {
        $errors[] = "Insufficient account balance";
    }
    
    if (empty($errors)) {
        try {
            $pdo->beginTransaction();
            
            // Calculate interest and principal portions
            $monthlyInterestRate = $loan['interest_rate'] / 100 / 12;
            $interestPayment = $loan['remaining_balance'] * $monthlyInterestRate;
            $principalPayment = min($amount - $interestPayment, $loan['remaining_balance']);
            $totalInterest = $interestPayment;
            
            // Update account balance
            $stmt = $pdo->prepare("UPDATE accounts SET balance = balance - ? WHERE id = ?");
            $stmt->execute([$amount, $account['id']]);
            
            // Update loan
            $newRemainingBalance = $loan['remaining_balance'] - $principalPayment;
            $loanStatus = $newRemainingBalance <= 0 ? 'paid_off' : 'active';
            
            $stmt = $pdo->prepare("
                UPDATE loans 
                SET remaining_balance = ?, status = ? 
                WHERE id = ?
            ");
            $stmt->execute([$newRemainingBalance, $loanStatus, $loanId]);
            
            // Record payment
            $stmt = $pdo->prepare("
                INSERT INTO loan_payments (loan_id, payment_amount, principal_portion, interest_portion, payment_date)
                VALUES (?, ?, ?, ?, NOW())
            ");
            $stmt->execute([$loanId, $amount, $principalPayment, $totalInterest]);
            
            // Record transaction
            $reference = generateReference();
            $stmt = $pdo->prepare("
                INSERT INTO transactions (
                    from_account_id, transaction_type, amount, currency, 
                    description, reference_number, status
                ) VALUES (?, 'loan_payment', ?, ?, 'Loan payment', ?, 'completed')
            ");
            $stmt->execute([$account['id'], $amount, 'USD', $reference]);
            
            $pdo->commit();
            
            $_SESSION['success'] = "Loan payment of $" . number_format($amount, 2) . " processed successfully.";
            header('Location: loans.php');
            exit;
            
        } catch (Exception $e) {
            $pdo->rollback();
            $errors[] = "Payment processing failed. Please try again.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Loans - <?php echo APP_NAME; ?></title>
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <!-- Custom CSS -->
    <link href="assets/css/style.css" rel="stylesheet">
    
    <style>
        .loan-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            transition: all 0.3s ease;
            border-left: 4px solid var(--primary-color);
        }
        
        .loan-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 30px rgba(0,0,0,0.15);
        }
        
        .loan-offer {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 15px;
            transition: all 0.3s ease;
        }
        
        .loan-offer:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 30px rgba(102, 126, 234, 0.3);
        }
        
        .loan-status-pending { border-left-color: #ffc107; }
        .loan-status-active { border-left-color: #28a745; }
        .loan-status-paid-off { border-left-color: #17a2b8; }
        .loan-status-defaulted { border-left-color: #dc3545; }
        
        .progress-loan {
            height: 8px;
            border-radius: 4px;
            background: #e0e0e0;
            overflow: hidden;
        }
        
        .progress-loan .progress-bar {
            background: linear-gradient(90deg, #28a745, #20c997);
            transition: width 0.6s ease;
        }
        
        .loan-calculator {
            background: #f8f9fa;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 20px;
        }
        
        .interest-rate-badge {
            background: rgba(40, 167, 69, 0.1);
            color: #28a745;
            padding: 5px 10px;
            border-radius: 20px;
            font-weight: bold;
            font-size: 0.9rem;
        }
        
        .monthly-payment-display {
            font-size: 1.8rem;
            font-weight: bold;
            color: var(--primary-color);
        }
    </style>
</head>
<body>
    <?php include 'includes/navbar.php'; ?>
    
    <div class="container mt-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="fas fa-hand-holding-usd"></i> Loans & Credit</h2>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#loanApplicationModal">
                <i class="fas fa-plus"></i> Apply for Loan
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
                <h5><i class="fas fa-exclamation-triangle me-2"></i>Loan Errors</h5>
                <?php foreach ($errors as $error): ?>
                    <div><?php echo htmlspecialchars($error); ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        
        <!-- Loan Calculator -->
        <div class="loan-calculator">
            <h5><i class="fas fa-calculator"></i> Loan Calculator</h5>
            <div class="row">
                <div class="col-md-3">
                    <label class="form-label">Loan Amount</label>
                    <div class="input-group">
                        <span class="input-group-text">$</span>
                        <input type="number" class="form-control" id="calcAmount" placeholder="10000" value="10000">
                    </div>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Interest Rate (%)</label>
                    <input type="number" class="form-control" id="calcRate" placeholder="8.5" value="8.5" step="0.1">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Term (Months)</label>
                    <input type="number" class="form-control" id="calcTerm" placeholder="12" value="12">
                </div>
                <div class="col-md-3">
                    <label class="form-label">&nbsp;</label>
                    <button class="btn btn-primary w-100" onclick="calculateLoan()">Calculate</button>
                </div>
            </div>
            <div class="mt-3">
                <div class="row">
                    <div class="col-md-4">
                        <small class="text-muted">Monthly Payment</small>
                        <div class="monthly-payment-display" id="monthlyPayment">$0.00</div>
                    </div>
                    <div class="col-md-4">
                        <small class="text-muted">Total Interest</small>
                        <div class="h5" id="totalInterest">$0.00</div>
                    </div>
                    <div class="col-md-4">
                        <small class="text-muted">Total Payment</small>
                        <div class="h5" id="totalPayment">$0.00</div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Available Loan Offers -->
        <div class="row mb-4">
            <div class="col-12">
                <h5><i class="fas fa-gift"></i> Available Loan Offers</h5>
            </div>
            <?php foreach ($loanOffers as $offer): ?>
                <div class="col-md-6 col-lg-4">
                    <div class="loan-offer">
                        <div class="d-flex justify-content-between align-items-start mb-3">
                            <div>
                                <h6 class="mb-1"><?php echo ucfirst(str_replace('_', ' ', $offer['type'])); ?> Loan</h6>
                                <small>Up to <?php echo $offer['term_months']; ?> months</small>
                            </div>
                            <div class="interest-rate-badge">
                                <?php echo $offer['interest_rate']; ?>% APR
                            </div>
                        </div>
                        <div class="mb-3">
                            <small class="text-white-50">Loan Amount</small>
                            <div class="h5">$<?php echo number_format($offer['min_amount']); ?> - $<?php echo number_format($offer['max_amount']); ?></div>
                        </div>
                        <button class="btn btn-light btn-sm" onclick="applyForLoan('<?php echo $offer['type']; ?>', <?php echo $offer['interest_rate']; ?>, <?php echo $offer['term_months']; ?>)">
                            Apply Now
                        </button>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        
        <!-- Your Loans -->
        <div class="row">
            <div class="col-12">
                <h5><i class="fas fa-history"></i> Your Loans</h5>
            </div>
            <?php if (empty($loans)): ?>
                <div class="col-12">
                    <div class="text-center py-5">
                        <i class="fas fa-hand-holding-usd fa-4x text-muted mb-3"></i>
                        <h5>No active loans</h5>
                        <p class="text-muted">Apply for a loan to get started</p>
                        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#loanApplicationModal">
                            Apply for Loan
                        </button>
                    </div>
                </div>
            <?php else: ?>
                <?php foreach ($loans as $loan): ?>
                    <div class="col-md-6">
                        <div class="loan-card loan-status-<?php echo $loan['status']; ?>">
                            <div class="d-flex justify-content-between align-items-start mb-3">
                                <div>
                                    <h6 class="mb-1"><?php echo ucfirst(str_replace('_', ' ', $loan['loan_type'])); ?> Loan</h6>
                                    <small class="text-muted">Account: <?php echo $loan['account_number']; ?></small>
                                </div>
                                <div>
                                    <span class="badge bg-<?php echo getLoanStatusColor($loan['status']); ?>">
                                        <?php echo ucfirst(str_replace('_', ' ', $loan['status'])); ?>
                                    </span>
                                </div>
                            </div>
                            
                            <div class="row mb-3">
                                <div class="col-6">
                                    <small class="text-muted">Principal Amount</small>
                                    <div class="h6">$<?php echo number_format($loan['principal_amount'], 2); ?></div>
                                </div>
                                <div class="col-6">
                                    <small class="text-muted">Remaining Balance</small>
                                    <div class="h6">$<?php echo number_format($loan['remaining_balance'], 2); ?></div>
                                </div>
                            </div>
                            
                            <div class="row mb-3">
                                <div class="col-6">
                                    <small class="text-muted">Interest Rate</small>
                                    <div class="h6"><?php echo $loan['interest_rate']; ?>% APR</div>
                                </div>
                                <div class="col-6">
                                    <small class="text-muted">Monthly Payment</small>
                                    <div class="h6">$<?php echo number_format($loan['monthly_payment'], 2); ?></div>
                                </div>
                            </div>
                            
                            <?php if ($loan['status'] === 'active'): ?>
                                <div class="mb-3">
                                    <small class="text-muted">Progress</small>
                                    <div class="progress-loan">
                                        <?php 
                                        $progress = (($loan['principal_amount'] - $loan['remaining_balance']) / $loan['principal_amount']) * 100;
                                        ?>
                                        <div class="progress-bar" style="width: <?php echo $progress; ?>%"></div>
                                    </div>
                                    <small><?php echo round($progress, 1); ?>% paid</small>
                                </div>
                                
                                <div class="d-grid">
                                    <button class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#loanPaymentModal" 
                                            onclick="setLoanPayment(<?php echo $loan['id']; ?>, <?php echo $loan['remaining_balance']; ?>, <?php echo $loan['monthly_payment']; ?>)">
                                        <i class="fas fa-credit-card"></i> Make Payment
                                    </button>
                                </div>
                            <?php endif; ?>
                            
                            <div class="mt-2">
                                <small class="text-muted">
                                    Applied: <?php echo date('M j, Y', strtotime($loan['application_date'])); ?>
                                    <?php if ($loan['due_date']): ?>
                                        | Due: <?php echo date('M j, Y', strtotime($loan['due_date'])); ?>
                                    <?php endif; ?>
                                </small>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Loan Application Modal -->
    <div class="modal fade" id="loanApplicationModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-file-contract"></i> Loan Application</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <input type="hidden" name="action" value="apply">
                    <div class="modal-body">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Loan Type</label>
                                <select class="form-select" name="loan_type" id="loanType" required>
                                    <option value="">Select loan type</option>
                                    <?php foreach ($loanOffers as $offer): ?>
                                        <option value="<?php echo $offer['type']; ?>">
                                            <?php echo ucfirst(str_replace('_', ' ', $offer['type'])); ?> - Up to <?php echo $offer['interest_rate']; ?>% APR
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Loan Amount ($)</label>
                                <input type="number" class="form-control" name="amount" id="loanAmount" required>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Term (Months)</label>
                                <input type="number" class="form-control" name="term_months" id="loanTerm" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Purpose</label>
                                <input type="text" class="form-control" name="purpose" placeholder="e.g., Home renovation, Business expansion" required>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Collateral Type (Optional)</label>
                                <select class="form-select" name="collateral_type">
                                    <option value="">No collateral</option>
                                    <option value="real_estate">Real Estate</option>
                                    <option value="vehicle">Vehicle</option>
                                    <option value="crypto">Cryptocurrency</option>
                                    <option value="savings">Savings Account</option>
                                    <option value="other">Other</option>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Collateral Value ($)</label>
                                <input type="number" class="form-control" name="collateral_value" placeholder="0.00">
                            </div>
                        </div>
                        
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle me-2"></i>
                            <strong>Important:</strong> Loan applications are subject to credit approval. 
                            Interest rates and terms may vary based on your credit profile and loan amount.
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
    
    <!-- Loan Payment Modal -->
    <div class="modal fade" id="loanPaymentModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-credit-card"></i> Make Loan Payment</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <input type="hidden" name="action" value="pay">
                    <input type="hidden" name="loan_id" id="paymentLoanId">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Payment Amount ($)</label>
                            <input type="number" class="form-control" name="payment_amount" id="paymentAmount" required>
                            <small class="text-muted">Remaining balance: $<span id="remainingBalance">0.00</span></small>
                        </div>
                        
                        <div class="mb-3">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="payOffLoan" onchange="togglePayoffAmount()">
                                <label class="form-check-label" for="payOffLoan">
                                    Pay off loan completely
                                </label>
                            </div>
                        </div>
                        
                        <div class="alert alert-warning">
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            Payments will be processed immediately and funds will be deducted from your USD account.
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-success">
                            <i class="fas fa-credit-card"></i> Process Payment
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        let currentLoanData = {};
        
        function calculateLoan() {
            const principal = parseFloat(document.getElementById('calcAmount').value) || 0;
            const annualRate = parseFloat(document.getElementById('calcRate').value) || 0;
            const months = parseInt(document.getElementById('calcTerm').value) || 1;
            
            const monthlyRate = annualRate / 100 / 12;
            const monthlyPayment = principal * (monthlyRate * Math.pow(1 + monthlyRate, months)) / (Math.pow(1 + monthlyRate, months) - 1);
            const totalPayment = monthlyPayment * months;
            const totalInterest = totalPayment - principal;
            
            document.getElementById('monthlyPayment').textContent = '$' + monthlyPayment.toFixed(2);
            document.getElementById('totalInterest').textContent = '$' + totalInterest.toFixed(2);
            document.getElementById('totalPayment').textContent = '$' + totalPayment.toFixed(2);
        }
        
        function applyForLoan(type, rate, term) {
            document.getElementById('loanType').value = type;
            document.getElementById('loanTerm').value = term;
            
            // Set min/max amounts based on loan type
            const offers = <?php echo json_encode($loanOffers); ?>;
            const offer = offers.find(o => o.type === type);
            if (offer) {
                document.getElementById('loanAmount').min = offer.min_amount;
                document.getElementById('loanAmount').max = offer.max_amount;
                document.getElementById('loanAmount').placeholder = `$${offer.min_amount} - $${offer.max_amount}`;
            }
            
            const modal = new bootstrap.Modal(document.getElementById('loanApplicationModal'));
            modal.show();
        }
        
        function setLoanPayment(loanId, remainingBalance, monthlyPayment) {
            currentLoanData = { loanId, remainingBalance, monthlyPayment };
            document.getElementById('paymentLoanId').value = loanId;
            document.getElementById('remainingBalance').textContent = remainingBalance.toFixed(2);
            document.getElementById('paymentAmount').value = monthlyPayment.toFixed(2);
            document.getElementById('paymentAmount').max = remainingBalance;
        }
        
        function togglePayoffAmount() {
            const payoffCheckbox = document.getElementById('payOffLoan');
            const amountInput = document.getElementById('paymentAmount');
            
            if (payoffCheckbox.checked) {
                amountInput.value = currentLoanData.remainingBalance.toFixed(2);
                amountInput.readOnly = true;
            } else {
                amountInput.value = currentLoanData.monthlyPayment.toFixed(2);
                amountInput.readOnly = false;
            }
        }
        
        // Auto-calculate on page load
        calculateLoan();
        
        // Auto-calculate when inputs change
        document.getElementById('calcAmount').addEventListener('input', calculateLoan);
        document.getElementById('calcRate').addEventListener('input', calculateLoan);
        document.getElementById('calcTerm').addEventListener('input', calculateLoan);
    </script>
    
    <?php
    function getLoanStatusColor($status) {
        $colors = [
            'pending' => 'warning',
            'active' => 'success',
            'paid_off' => 'info',
            'defaulted' => 'danger'
        ];
        return $colors[$status] ?? 'secondary';
    }
    ?>
</body>
</html>
