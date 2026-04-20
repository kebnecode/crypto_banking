<?php
require_once 'config.php';
requireLogin();

// Get user investments
$stmt = $pdo->prepare("
    SELECT i.*, a.account_number, a.currency 
    FROM investments i 
    JOIN accounts a ON i.account_id = a.id 
    WHERE i.user_id = ? 
    ORDER BY i.purchase_date DESC
");
$stmt->execute([$_SESSION['user_id']]);
$investments = $stmt->fetchAll();

// Calculate total investment value
$totalInvestmentValue = 0;
$totalInvestmentCost = 0;
foreach ($investments as $investment) {
    $totalInvestmentValue += $investment['quantity'] * $investment['current_price'];
    $totalInvestmentCost += $investment['quantity'] * $investment['purchase_price'];
}
$totalProfit = $totalInvestmentValue - $totalInvestmentCost;
$totalProfitPercentage = $totalInvestmentCost > 0 ? ($totalProfit / $totalInvestmentCost) * 100 : 0;

// Available investment options
$investmentOptions = [
    ['symbol' => 'AAPL', 'name' => 'Apple Inc.', 'type' => 'stocks', 'price' => 175.50, 'change' => 2.3],
    ['symbol' => 'GOOGL', 'name' => 'Alphabet Inc.', 'type' => 'stocks', 'price' => 142.80, 'change' => -0.8],
    ['symbol' => 'MSFT', 'name' => 'Microsoft Corp.', 'type' => 'stocks', 'price' => 380.20, 'change' => 1.5],
    ['symbol' => 'AMZN', 'name' => 'Amazon.com Inc.', 'type' => 'stocks', 'price' => 145.30, 'change' => 3.1],
    ['symbol' => 'TSLA', 'name' => 'Tesla Inc.', 'type' => 'stocks', 'price' => 250.75, 'change' => -2.2],
    ['symbol' => 'BTC', 'name' => 'Bitcoin', 'type' => 'crypto_staking', 'price' => 45000, 'change' => 5.2],
    ['symbol' => 'ETH', 'name' => 'Ethereum', 'type' => 'crypto_staking', 'price' => 3000, 'change' => 3.8],
    ['symbol' => 'SPY', 'name' => 'S&P 500 ETF', 'type' => 'etf', 'price' => 450.25, 'change' => 0.9],
    ['symbol' => 'VOO', 'name' => 'Vanguard S&P 500', 'type' => 'etf', 'price' => 445.80, 'change' => 0.8],
    ['symbol' => 'VTI', 'name' => 'Total Stock Market', 'type' => 'etf', 'price' => 235.40, 'change' => 1.1]
];

// Handle investment purchase
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'buy') {
    $symbol = sanitizeInput($_POST['symbol'] ?? '');
    $quantity = (float)($_POST['quantity'] ?? 0);
    $investmentType = sanitizeInput($_POST['investment_type'] ?? '');
    $price = (float)($_POST['price'] ?? 0);
    
    $errors = [];
    
    if ($quantity <= 0) {
        $errors[] = "Quantity must be greater than 0";
    }
    
    $totalCost = $quantity * $price;
    
    // Get user account
    $stmt = $pdo->prepare("SELECT * FROM accounts WHERE user_id = ? AND currency = 'USD' AND status = 'active'");
    $stmt->execute([$_SESSION['user_id']]);
    $account = $stmt->fetch();
    
    if (!$account || $account['balance'] < $totalCost) {
        $errors[] = "Insufficient USD balance";
    }
    
    if (empty($errors)) {
        try {
            $pdo->beginTransaction();
            
            // Debit account
            $stmt = $pdo->prepare("UPDATE accounts SET balance = balance - ? WHERE id = ?");
            $stmt->execute([$totalCost, $account['id']]);
            
            // Add investment
            $stmt = $pdo->prepare("
                INSERT INTO investments (user_id, account_id, investment_type, asset_symbol, asset_name, quantity, purchase_price, current_price)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $_SESSION['user_id'],
                $account['id'],
                $investmentType,
                $symbol,
                getInvestmentName($symbol, $investmentOptions),
                $quantity,
                $price,
                $price
            ]);
            
            // Record transaction
            $reference = generateReference();
            $stmt = $pdo->prepare("
                INSERT INTO transactions (
                    from_account_id, transaction_type, amount, currency, 
                    description, reference_number, status
                ) VALUES (?, 'investment', ?, ?, 'Investment in $symbol', ?, 'completed')
            ");
            $stmt->execute([$account['id'], $totalCost, 'USD', $reference]);
            
            $pdo->commit();
            
            $_SESSION['success'] = "Successfully invested $" . number_format($totalCost, 2) . " in $symbol";
            header('Location: investments.php');
            exit;
            
        } catch (Exception $e) {
            $pdo->rollback();
            $errors[] = "Investment failed. Please try again.";
        }
    }
}

// Handle investment sale
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'sell') {
    $investmentId = (int)($_POST['investment_id'] ?? 0);
    $quantity = (float)($_POST['sell_quantity'] ?? 0);
    
    $errors = [];
    
    if ($quantity <= 0) {
        $errors[] = "Quantity must be greater than 0";
    }
    
    // Get investment details
    $stmt = $pdo->prepare("SELECT * FROM investments WHERE id = ? AND user_id = ?");
    $stmt->execute([$investmentId, $_SESSION['user_id']]);
    $investment = $stmt->fetch();
    
    if (!$investment) {
        $errors[] = "Investment not found";
    } elseif ($quantity > $investment['quantity']) {
        $errors[] = "Insufficient investment quantity";
    } else {
        $saleValue = $quantity * $investment['current_price'];
        
        try {
            $pdo->beginTransaction();
            
            // Credit account
            $stmt = $pdo->prepare("UPDATE accounts SET balance = balance + ? WHERE user_id = ? AND currency = 'USD'");
            $stmt->execute([$saleValue, $_SESSION['user_id']]);
            
            // Update or remove investment
            if ($quantity == $investment['quantity']) {
                // Remove entire investment
                $stmt = $pdo->prepare("DELETE FROM investments WHERE id = ?");
                $stmt->execute([$investmentId]);
            } else {
                // Partial sale
                $newQuantity = $investment['quantity'] - $quantity;
                $stmt = $pdo->prepare("UPDATE investments SET quantity = ? WHERE id = ?");
                $stmt->execute([$newQuantity, $investmentId]);
            }
            
            // Record transaction
            $reference = generateReference();
            $stmt = $pdo->prepare("
                INSERT INTO transactions (
                    transaction_type, amount, currency, 
                    description, reference_number, status
                ) VALUES ('investment_sale', ?, ?, 'Sale of $investment[asset_symbol]', ?, 'completed')
            ");
            $stmt->execute([$saleValue, 'USD', $reference]);
            
            $pdo->commit();
            
            $_SESSION['success'] = "Successfully sold $quantity shares of $investment[asset_symbol] for $" . number_format($saleValue, 2);
            header('Location: investments.php');
            exit;
            
        } catch (Exception $e) {
            $pdo->rollback();
            $errors[] = "Sale failed. Please try again.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Investments - <?php echo APP_NAME; ?></title>
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <!-- Custom CSS -->
    <link href="assets/css/style.css" rel="stylesheet">
    
    <style>
        .investment-card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            transition: all 0.3s ease;
            border-left: 4px solid var(--primary-color);
        }
        
        .investment-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 30px rgba(0,0,0,0.15);
        }
        
        .portfolio-overview {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 15px;
            padding: 30px;
            margin-bottom: 30px;
        }
        
        .portfolio-value {
            font-size: 2.5rem;
            font-weight: bold;
        }
        
        .profit-positive {
            color: #28a745;
        }
        
        .profit-negative {
            color: #dc3545;
        }
        
        .investment-option {
            background: white;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 15px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            transition: all 0.3s ease;
            cursor: pointer;
        }
        
        .investment-option:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(0,0,0,0.15);
            border-left: 4px solid var(--primary-color);
        }
        
        .price-change-positive {
            color: #28a745;
        }
        
        .price-change-negative {
            color: #dc3545;
        }
        
        .chart-container {
            position: relative;
            height: 300px;
            margin: 20px 0;
        }
        
        .performance-badge {
            padding: 5px 10px;
            border-radius: 20px;
            font-weight: bold;
            font-size: 0.9rem;
        }
        
        .performance-good {
            background: rgba(40, 167, 69, 0.1);
            color: #28a745;
        }
        
        .performance-bad {
            background: rgba(220, 53, 69, 0.1);
            color: #dc3545;
        }
    </style>
</head>
<body>
    <?php include 'includes/navbar.php'; ?>
    
    <div class="container mt-4">
        <!-- Portfolio Overview -->
        <div class="portfolio-overview animate-slide-up">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h4>Investment Portfolio Value</h4>
                    <div class="portfolio-value">$<?php echo number_format($totalInvestmentValue, 2); ?></div>
                    <div class="d-flex align-items-center mt-2">
                        <span class="h5 me-3 <?php echo $totalProfit >= 0 ? 'profit-positive' : 'profit-negative'; ?>">
                            <?php echo $totalProfit >= 0 ? '+' : ''; ?>$<?php echo number_format(abs($totalProfit), 2); ?>
                        </span>
                        <span class="performance-badge <?php echo $totalProfit >= 0 ? 'performance-good' : 'performance-bad'; ?>">
                            <?php echo $totalProfit >= 0 ? '+' : ''; ?><?php echo number_format($totalProfitPercentage, 2); ?>%
                        </span>
                    </div>
                </div>
                <div class="col-md-4 text-end">
                    <button class="btn btn-light btn-lg" data-bs-toggle="modal" data-bs-target="#investmentModal">
                        <i class="fas fa-plus-circle"></i> New Investment
                    </button>
                </div>
            </div>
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
                <h5><i class="fas fa-exclamation-triangle me-2"></i>Investment Errors</h5>
                <?php foreach ($errors as $error): ?>
                    <div><?php echo htmlspecialchars($error); ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        
        <!-- Investment Options -->
        <div class="row mb-4">
            <div class="col-12">
                <h5><i class="fas fa-chart-line"></i> Available Investments</h5>
            </div>
            <?php foreach ($investmentOptions as $option): ?>
                <div class="col-md-6 col-lg-4">
                    <div class="investment-option" onclick="buyInvestment('<?php echo $option['symbol']; ?>', '<?php echo $option['name']; ?>', '<?php echo $option['type']; ?>', <?php echo $option['price']; ?>)">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <h6 class="mb-1"><?php echo $option['symbol']; ?></h6>
                                <small class="text-muted"><?php echo $option['name']; ?></small>
                                <br>
                                <small class="badge bg-secondary"><?php echo ucfirst($option['type']); ?></small>
                            </div>
                            <div class="text-end">
                                <strong>$<?php echo number_format($option['price'], 2); ?></strong>
                                <br>
                                <small class="<?php echo $option['change'] >= 0 ? 'price-change-positive' : 'price-change-negative'; ?>">
                                    <?php echo $option['change'] >= 0 ? '+' : ''; ?><?php echo $option['change']; ?>%
                                </small>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        
        <!-- Your Investments -->
        <div class="row">
            <div class="col-md-8">
                <h5><i class="fas fa-briefcase"></i> Your Investments</h5>
                <?php if (empty($investments)): ?>
                    <div class="text-center py-5">
                        <i class="fas fa-chart-line fa-4x text-muted mb-3"></i>
                        <h5>No investments yet</h5>
                        <p class="text-muted">Start investing to build your portfolio</p>
                        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#investmentModal">
                            Start Investing
                        </button>
                    </div>
                <?php else: ?>
                    <?php foreach ($investments as $investment): ?>
                        <div class="investment-card">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <h6 class="mb-1"><?php echo $investment['asset_symbol']; ?></h6>
                                    <p class="mb-1"><?php echo $investment['asset_name']; ?></p>
                                    <small class="badge bg-secondary"><?php echo ucfirst(str_replace('_', ' ', $investment['investment_type'])); ?></small>
                                </div>
                                <div class="text-end">
                                    <strong><?php echo $investment['quantity']; ?></strong>
                                    <br>
                                    <small class="text-muted">shares</small>
                                </div>
                            </div>
                            
                            <div class="row mt-3">
                                <div class="col-md-3">
                                    <small class="text-muted">Purchase Price</small>
                                    <div class="h6">$<?php echo number_format($investment['purchase_price'], 2); ?></div>
                                </div>
                                <div class="col-md-3">
                                    <small class="text-muted">Current Price</small>
                                    <div class="h6">$<?php echo number_format($investment['current_price'], 2); ?></div>
                                </div>
                                <div class="col-md-3">
                                    <small class="text-muted">Total Value</small>
                                    <div class="h6">$<?php echo number_format($investment['quantity'] * $investment['current_price'], 2); ?></div>
                                </div>
                                <div class="col-md-3">
                                    <small class="text-muted">Profit/Loss</small>
                                    <div class="h6 <?php echo ($investment['current_price'] - $investment['purchase_price']) >= 0 ? 'profit-positive' : 'profit-negative'; ?>">
                                        <?php 
                                        $profit = ($investment['current_price'] - $investment['purchase_price']) * $investment['quantity'];
                                        echo ($profit >= 0 ? '+' : '') . '$' . number_format($profit, 2);
                                        ?>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="d-flex justify-content-between align-items-center mt-3">
                                <small class="text-muted">
                                    Purchased: <?php echo date('M j, Y', strtotime($investment['purchase_date'])); ?>
                                </small>
                                <div>
                                    <button class="btn btn-sm btn-outline-primary me-2" onclick="buyMore('<?php echo $investment['asset_symbol']; ?>', <?php echo $investment['current_price']; ?>)">
                                        <i class="fas fa-plus"></i> Buy More
                                    </button>
                                    <button class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#sellModal" 
                                            onclick="prepareSale(<?php echo $investment['id']; ?>, '<?php echo $investment['asset_symbol']; ?>', <?php echo $investment['quantity']; ?>, <?php echo $investment['current_price']; ?>)">
                                        <i class="fas fa-minus"></i> Sell
                                    </button>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            
            <div class="col-md-4">
                <!-- Portfolio Chart -->
                <div class="card">
                    <div class="card-header">
                        <h6><i class="fas fa-chart-pie"></i> Portfolio Distribution</h6>
                    </div>
                    <div class="card-body">
                        <canvas id="portfolioChart"></canvas>
                    </div>
                </div>
                
                <!-- Performance Chart -->
                <div class="card mt-3">
                    <div class="card-header">
                        <h6><i class="fas fa-chart-area"></i> Performance</h6>
                    </div>
                    <div class="card-body">
                        <canvas id="performanceChart"></canvas>
                    </div>
                </div>
                
                <!-- Investment Summary -->
                <div class="card mt-3">
                    <div class="card-header">
                        <h6><i class="fas fa-info-circle"></i> Summary</h6>
                    </div>
                    <div class="card-body">
                        <div class="d-flex justify-content-between mb-2">
                            <span>Total Invested:</span>
                            <strong>$<?php echo number_format($totalInvestmentCost, 2); ?></strong>
                        </div>
                        <div class="d-flex justify-content-between mb-2">
                            <span>Current Value:</span>
                            <strong>$<?php echo number_format($totalInvestmentValue, 2); ?></strong>
                        </div>
                        <div class="d-flex justify-content-between">
                            <span>Total Return:</span>
                            <strong class="<?php echo $totalProfit >= 0 ? 'profit-positive' : 'profit-negative'; ?>">
                                <?php echo $totalProfit >= 0 ? '+' : ''; ?>$<?php echo number_format($totalProfit, 2); ?>
                            </strong>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Investment Modal -->
    <div class="modal fade" id="investmentModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-chart-line"></i> Make Investment</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <input type="hidden" name="action" value="buy">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Investment</label>
                            <input type="text" class="form-control" id="investmentDisplay" readonly>
                            <input type="hidden" name="symbol" id="investmentSymbol">
                            <input type="hidden" name="investment_type" id="investmentType">
                            <input type="hidden" name="price" id="investmentPrice">
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Quantity</label>
                            <input type="number" class="form-control" name="quantity" id="investmentQuantity" 
                                   step="0.01" min="0.01" required>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Total Cost</label>
                            <div class="h4 text-primary" id="totalCost">$0.00</div>
                        </div>
                        
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle me-2"></i>
                            Investments are subject to market risks. Please invest carefully.
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-shopping-cart"></i> Invest Now
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Sell Modal -->
    <div class="modal fade" id="sellModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-hand-holding-usd"></i> Sell Investment</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <input type="hidden" name="action" value="sell">
                    <input type="hidden" name="investment_id" id="sellInvestmentId">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Investment</label>
                            <input type="text" class="form-control" id="sellInvestmentDisplay" readonly>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Available Quantity</label>
                            <input type="text" class="form-control" id="availableQuantity" readonly>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Quantity to Sell</label>
                            <input type="number" class="form-control" name="sell_quantity" id="sellQuantity" 
                                   step="0.01" min="0.01" required>
                            <div class="form-check mt-2">
                                <input class="form-check-input" type="checkbox" id="sellAll" onchange="sellAllShares()">
                                <label class="form-check-label" for="sellAll">
                                    Sell all shares
                                </label>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Estimated Value</label>
                            <div class="h4 text-success" id="sellValue">$0.00</div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger">
                            <i class="fas fa-hand-holding-usd"></i> Sell Now
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        let currentInvestment = {};
        
        function buyInvestment(symbol, name, type, price) {
            currentInvestment = { symbol, name, type, price };
            document.getElementById('investmentSymbol').value = symbol;
            document.getElementById('investmentType').value = type;
            document.getElementById('investmentPrice').value = price;
            document.getElementById('investmentDisplay').value = `${symbol} - ${name} ($${price.toFixed(2)})`;
            document.getElementById('investmentQuantity').value = '';
            updateTotalCost();
            
            const modal = new bootstrap.Modal(document.getElementById('investmentModal'));
            modal.show();
        }
        
        function buyMore(symbol, price) {
            buyInvestment(symbol, symbol, 'stocks', price);
        }
        
        function prepareSale(investmentId, symbol, quantity, price) {
            currentInvestment = { investmentId, symbol, quantity, price };
            document.getElementById('sellInvestmentId').value = investmentId;
            document.getElementById('sellInvestmentDisplay').value = symbol;
            document.getElementById('availableQuantity').value = quantity;
            document.getElementById('sellQuantity').value = '';
            document.getElementById('sellQuantity').max = quantity;
            updateSellValue();
            
            const modal = new bootstrap.Modal(document.getElementById('sellModal'));
            modal.show();
        }
        
        function sellAllShares() {
            const sellAllCheckbox = document.getElementById('sellAll');
            const sellQuantityInput = document.getElementById('sellQuantity');
            
            if (sellAllCheckbox.checked) {
                sellQuantityInput.value = currentInvestment.quantity;
                sellQuantityInput.readOnly = true;
            } else {
                sellQuantityInput.value = '';
                sellQuantityInput.readOnly = false;
            }
            updateSellValue();
        }
        
        function updateTotalCost() {
            const quantity = parseFloat(document.getElementById('investmentQuantity').value) || 0;
            const price = currentInvestment.price || 0;
            const totalCost = quantity * price;
            document.getElementById('totalCost').textContent = '$' + totalCost.toFixed(2);
        }
        
        function updateSellValue() {
            const quantity = parseFloat(document.getElementById('sellQuantity').value) || 0;
            const price = currentInvestment.price || 0;
            const sellValue = quantity * price;
            document.getElementById('sellValue').textContent = '$' + sellValue.toFixed(2);
        }
        
        // Portfolio Chart
        const portfolioCtx = document.getElementById('portfolioChart').getContext('2d');
        const portfolioData = <?php echo json_encode(array_reduce($investments, function($carry, $item) {
            $carry[$item['asset_symbol']] = $item['quantity'] * $item['current_price'];
            return $carry;
        }, [])); ?>;
        
        new Chart(portfolioCtx, {
            type: 'doughnut',
            data: {
                labels: Object.keys(portfolioData),
                datasets: [{
                    data: Object.values(portfolioData),
                    backgroundColor: [
                        '#FF6384', '#36A2EB', '#FFCE56', '#4BC0C0', 
                        '#9966FF', '#FF9F40', '#FF6384', '#C9CBCF'
                    ]
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom'
                    }
                }
            }
        });
        
        // Performance Chart
        const performanceCtx = document.getElementById('performanceChart').getContext('2d');
        new Chart(performanceCtx, {
            type: 'line',
            data: {
                labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun'],
                datasets: [{
                    label: 'Portfolio Value',
                    data: [
                        <?php echo $totalInvestmentValue * 0.8; ?>,
                        <?php echo $totalInvestmentValue * 0.85; ?>,
                        <?php echo $totalInvestmentValue * 0.9; ?>,
                        <?php echo $totalInvestmentValue * 0.95; ?>,
                        <?php echo $totalInvestmentValue * 0.98; ?>,
                        <?php echo $totalInvestmentValue; ?>
                    ],
                    borderColor: 'rgb(102, 126, 234)',
                    backgroundColor: 'rgba(102, 126, 234, 0.1)',
                    tension: 0.1
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: false,
                        ticks: {
                            callback: function(value) {
                                return '$' + value.toLocaleString();
                            }
                        }
                    }
                }
            }
        });
        
        // Event listeners
        document.getElementById('investmentQuantity').addEventListener('input', updateTotalCost);
        document.getElementById('sellQuantity').addEventListener('input', updateSellValue);
    </script>
    
    <?php
    function getInvestmentName($symbol, $options) {
        foreach ($options as $option) {
            if ($option['symbol'] === $symbol) {
                return $option['name'];
            }
        }
        return $symbol;
    }
    ?>
</body>
</html>
