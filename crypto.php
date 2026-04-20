<?php
require_once 'config.php';
requireLogin();

// Get user crypto wallets
$stmt = $pdo->prepare("
    SELECT cw.*, c.symbol, c.name, c.current_price, c.market_cap, c.circulating_supply 
    FROM crypto_wallets cw 
    JOIN cryptocurrencies c ON cw.crypto_id = c.id 
    WHERE cw.user_id = ?
");
$stmt->execute([$_SESSION['user_id']]);
$cryptoWallets = $stmt->fetchAll();

// Get all cryptocurrencies for trading
$stmt = $pdo->prepare("SELECT * FROM cryptocurrencies WHERE is_active = TRUE ORDER BY market_cap DESC");
$stmt->execute();
$cryptocurrencies = $stmt->fetchAll();

// Get staking pools
$stmt = $pdo->prepare("
    SELECT sp.*, c.symbol, c.name 
    FROM staking_pools sp 
    JOIN cryptocurrencies c ON sp.crypto_id = c.id 
    WHERE sp.is_active = TRUE
");
$stmt->execute([]);
$stakingPools = $stmt->fetchAll();

// Get user staking positions
$stmt = $pdo->prepare("
    SELECT usp.*, sp.pool_name, sp.apy, c.symbol, c.name 
    FROM user_staking_positions usp 
    JOIN staking_pools sp ON usp.pool_id = sp.id 
    JOIN cryptocurrencies c ON sp.crypto_id = c.id 
    WHERE usp.user_id = ?
");
$stmt->execute([$_SESSION['user_id']]);
$stakingPositions = $stmt->fetchAll();

// Calculate portfolio value
$totalPortfolioValue = 0;
foreach ($cryptoWallets as $wallet) {
    $totalPortfolioValue += $wallet['balance'] * $wallet['current_price'];
}

// Handle crypto operations
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = sanitizeInput($_POST['action'] ?? '');
    $errors = [];
    
    if ($action === 'buy') {
        $cryptoId = (int)($_POST['crypto_id'] ?? 0);
        $amount = (float)($_POST['amount'] ?? 0);
        $paymentMethod = sanitizeInput($_POST['payment_method'] ?? '');
        
        if ($amount <= 0) {
            $errors[] = "Amount must be greater than 0";
        }
        
        // Get crypto details
        $stmt = $pdo->prepare("SELECT * FROM cryptocurrencies WHERE id = ?");
        $stmt->execute([$cryptoId]);
        $crypto = $stmt->fetch();
        
        if (!$crypto) {
            $errors[] = "Cryptocurrency not found";
        } else {
            $totalCost = $amount * $crypto['current_price'];
            
            // Get user USD account
            $stmt = $pdo->prepare("SELECT * FROM accounts WHERE user_id = ? AND currency = 'USD' AND status = 'active'");
            $stmt->execute([$_SESSION['user_id']]);
            $usdAccount = $stmt->fetch();
            
            if (!$usdAccount || $usdAccount['balance'] < $totalCost) {
                $errors[] = "Insufficient USD balance";
            } else {
                try {
                    $pdo->beginTransaction();
                    
                    // Debit USD account
                    $stmt = $pdo->prepare("
                        UPDATE accounts 
                        SET balance = balance - ? 
                        WHERE id = ?
                    ");
                    $stmt->execute([$totalCost, $usdAccount['id']]);
                    
                    // Credit crypto wallet
                    $stmt = $pdo->prepare("
                        INSERT INTO crypto_wallets (user_id, crypto_id, wallet_address, balance)
                        VALUES (?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE balance = balance + ?
                    ");
                    $stmt->execute([
                        $_SESSION['user_id'],
                        $cryptoId,
                        $_SESSION['wallet_address'] ?: '0x0000000000000000000000000000000000000000',
                        $amount,
                        $amount
                    ]);
                    
                    // Record transaction
                    $reference = generateReference();
                    $stmt = $pdo->prepare("
                        INSERT INTO transactions (
                            from_account_id, transaction_type, amount, currency, 
                            description, reference_number, status
                        ) VALUES (?, 'crypto_buy', ?, ?, ?, ?, 'completed')
                    ");
                    $stmt->execute([
                        $usdAccount['id'],
                        $amount,
                        $crypto['symbol'],
                        "Bought {$amount} {$crypto['symbol']}",
                        $reference
                    ]);
                    
                    $pdo->commit();
                    $_SESSION['success'] = "Successfully bought {$amount} {$crypto['symbol']}";
                    header('Location: crypto.php');
                    exit;
                    
                } catch (Exception $e) {
                    $pdo->rollback();
                    $errors[] = "Transaction failed. Please try again.";
                }
            }
        }
    } elseif ($action === 'sell') {
        $cryptoId = (int)($_POST['crypto_id'] ?? 0);
        $amount = (float)($_POST['amount'] ?? 0);
        
        if ($amount <= 0) {
            $errors[] = "Amount must be greater than 0";
        }
        
        // Get crypto wallet
        $stmt = $pdo->prepare("
            SELECT cw.*, c.symbol, c.current_price 
            FROM crypto_wallets cw 
            JOIN cryptocurrencies c ON cw.crypto_id = c.id 
            WHERE cw.user_id = ? AND cw.crypto_id = ?
        ");
        $stmt->execute([$_SESSION['user_id'], $cryptoId]);
        $cryptoWallet = $stmt->fetch();
        
        if (!$cryptoWallet || $cryptoWallet['balance'] < $amount) {
            $errors[] = "Insufficient crypto balance";
        } else {
            $totalValue = $amount * $cryptoWallet['current_price'];
            
            try {
                $pdo->beginTransaction();
                
                // Debit crypto wallet
                $stmt = $pdo->prepare("
                    UPDATE crypto_wallets 
                    SET balance = balance - ? 
                    WHERE id = ?
                ");
                $stmt->execute([$amount, $cryptoWallet['id']]);
                
                // Credit USD account
                $stmt = $pdo->prepare("
                    UPDATE accounts 
                    SET balance = balance + ? 
                    WHERE user_id = ? AND currency = 'USD'
                ");
                $stmt->execute([$totalValue, $_SESSION['user_id']]);
                
                // Record transaction
                $reference = generateReference();
                $stmt = $pdo->prepare("
                    INSERT INTO transactions (
                        from_wallet_id, transaction_type, amount, currency, 
                        description, reference_number, status
                    ) VALUES (?, 'crypto_sell', ?, ?, ?, ?, 'completed')
                ");
                $stmt->execute([
                    $cryptoWallet['id'],
                    $amount,
                    $cryptoWallet['symbol'],
                    "Sold {$amount} {$cryptoWallet['symbol']}",
                    $reference
                ]);
                
                $pdo->commit();
                $_SESSION['success'] = "Successfully sold {$amount} {$cryptoWallet['symbol']}";
                header('Location: crypto.php');
                exit;
                
            } catch (Exception $e) {
                $pdo->rollback();
                $errors[] = "Transaction failed. Please try again.";
            }
        }
    } elseif ($action === 'stake') {
        $poolId = (int)($_POST['pool_id'] ?? 0);
        $amount = (float)($_POST['amount'] ?? 0);
        
        if ($amount <= 0) {
            $errors[] = "Amount must be greater than 0";
        }
        
        // Get staking pool
        $stmt = $pdo->prepare("
            SELECT sp.*, c.symbol 
            FROM staking_pools sp 
            JOIN cryptocurrencies c ON sp.crypto_id = c.id 
            WHERE sp.id = ?
        ");
        $stmt->execute([$poolId]);
        $pool = $stmt->fetch();
        
        if (!$pool) {
            $errors[] = "Staking pool not found";
        } elseif ($amount < $pool['minimum_stake']) {
            $errors[] = "Minimum stake amount is {$pool['minimum_stake']} {$pool['symbol']}";
        } else {
            // Get user crypto wallet
            $stmt = $pdo->prepare("
                SELECT * FROM crypto_wallets 
                WHERE user_id = ? AND crypto_id = ?
            ");
            $stmt->execute([$_SESSION['user_id'], $pool['crypto_id']]);
            $wallet = $stmt->fetch();
            
            if (!$wallet || $wallet['balance'] < $amount) {
                $errors[] = "Insufficient {$pool['symbol']} balance";
            } else {
                try {
                    $pdo->beginTransaction();
                    
                    // Debit crypto wallet
                    $stmt = $pdo->prepare("
                        UPDATE crypto_wallets 
                        SET balance = balance - ? 
                        WHERE id = ?
                    ");
                    $stmt->execute([$amount, $wallet['id']]);
                    
                    // Create staking position
                    $stmt = $pdo->prepare("
                        INSERT INTO user_staking_positions (user_id, pool_id, amount_staked, start_date, status)
                        VALUES (?, ?, ?, NOW(), 'active')
                    ");
                    $stmt->execute([$_SESSION['user_id'], $poolId, $amount]);
                    
                    // Update pool total staked
                    $stmt = $pdo->prepare("
                        UPDATE staking_pools 
                        SET total_staked = total_staked + ? 
                        WHERE id = ?
                    ");
                    $stmt->execute([$amount, $poolId]);
                    
                    $pdo->commit();
                    $_SESSION['success'] = "Successfully staked {$amount} {$pool['symbol']}";
                    header('Location: crypto.php');
                    exit;
                    
                } catch (Exception $e) {
                    $pdo->rollback();
                    $errors[] = "Staking failed. Please try again.";
                }
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Crypto Trading - <?php echo APP_NAME; ?></title>
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <!-- Custom CSS -->
    <link href="assets/css/style.css" rel="stylesheet">
    
    <style>
        .crypto-card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            transition: all 0.3s ease;
            border: 2px solid transparent;
        }
        
        .crypto-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 30px rgba(0,0,0,0.15);
            border-color: #667eea;
        }
        
        .crypto-logo {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            color: white;
            font-size: 18px;
        }
        
        .price-change-positive {
            color: #28a745;
        }
        
        .price-change-negative {
            color: #dc3545;
        }
        
        .portfolio-value {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 15px;
            padding: 30px;
            margin-bottom: 30px;
        }
        
        .portfolio-value h2 {
            font-size: 2.5rem;
            font-weight: bold;
        }
        
        .tab-content {
            animation: fadeIn 0.5s ease-in-out;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .staking-card {
            background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
            color: white;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 15px;
        }
        
        .apy-badge {
            background: rgba(255,255,255,0.2);
            padding: 5px 10px;
            border-radius: 20px;
            font-weight: bold;
        }
        
        .chart-container {
            position: relative;
            height: 400px;
            margin: 20px 0;
        }
        
        .trade-form {
            background: #f8f9fa;
            border-radius: 15px;
            padding: 25px;
        }
        
        .quick-trade-btn {
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 10px;
            border: none;
            transition: all 0.3s ease;
        }
        
        .quick-trade-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
        }
    </style>
</head>
<body>
    <?php include 'includes/navbar.php'; ?>
    
    <div class="container mt-4">
        <!-- Portfolio Overview -->
        <div class="portfolio-value animate-slide-up">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h4>Total Crypto Portfolio Value</h4>
                    <h2>$<?php echo number_format($totalPortfolioValue, 2); ?></h2>
                    <p class="mb-0">
                        <i class="fas fa-chart-line"></i> 
                        <span class="price-change-positive">+12.5% (24h)</span>
                    </p>
                </div>
                <div class="col-md-4 text-end">
                    <button class="btn btn-light btn-lg" onclick="showQuickTrade()">
                        <i class="fas fa-exchange-alt"></i> Quick Trade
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
                <h5><i class="fas fa-exclamation-triangle me-2"></i>Transaction Errors</h5>
                <?php foreach ($errors as $error): ?>
                    <div><?php echo htmlspecialchars($error); ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        
        <!-- Navigation Tabs -->
        <ul class="nav nav-tabs mb-4" id="cryptoTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active" id="portfolio-tab" data-bs-toggle="tab" data-bs-target="#portfolio" type="button">
                    <i class="fas fa-wallet"></i> Portfolio
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="trade-tab" data-bs-toggle="tab" data-bs-target="#trade" type="button">
                    <i class="fas fa-exchange-alt"></i> Trade
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="staking-tab" data-bs-toggle="tab" data-bs-target="#staking" type="button">
                    <i class="fas fa-coins"></i> Staking
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="market-tab" data-bs-toggle="tab" data-bs-target="#market" type="button">
                    <i class="fas fa-chart-line"></i> Market
                </button>
            </li>
        </ul>
        
        <div class="tab-content" id="cryptoTabContent">
            <!-- Portfolio Tab -->
            <div class="tab-pane fade show active" id="portfolio" role="tabpanel">
                <div class="row">
                    <div class="col-md-8">
                        <h5 class="mb-4">Your Crypto Assets</h5>
                        <?php if (empty($cryptoWallets)): ?>
                            <div class="text-center py-5">
                                <i class="fas fa-bitcoin fa-4x text-muted mb-3"></i>
                                <h5>No crypto assets yet</h5>
                                <p class="text-muted">Start trading to build your crypto portfolio</p>
                                <button class="btn btn-primary" onclick="switchTab('trade')">Start Trading</button>
                            </div>
                        <?php else: ?>
                            <?php foreach ($cryptoWallets as $wallet): ?>
                                <div class="crypto-card">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div class="d-flex align-items-center">
                                            <div class="crypto-logo me-3" style="background: <?php echo getCryptoColor($wallet['symbol']); ?>">
                                                <?php echo strtoupper(substr($wallet['symbol'], 0, 2)); ?>
                                            </div>
                                            <div>
                                                <h6 class="mb-1"><?php echo $wallet['name']; ?></h6>
                                                <small class="text-muted"><?php echo $wallet['symbol']; ?></small>
                                            </div>
                                        </div>
                                        <div class="text-end">
                                            <h5 class="mb-1"><?php echo formatCrypto($wallet['balance']); ?></h5>
                                            <small class="text-muted">$<?php echo number_format($wallet['balance'] * $wallet['current_price'], 2); ?></small>
                                            <br>
                                            <small class="price-change-positive">+5.2%</small>
                                        </div>
                                    </div>
                                    <div class="mt-3">
                                        <button class="btn btn-sm btn-outline-primary me-2" onclick="showBuyModal(<?php echo $wallet['crypto_id']; ?>)">
                                            <i class="fas fa-plus"></i> Buy
                                        </button>
                                        <button class="btn btn-sm btn-outline-danger me-2" onclick="showSellModal(<?php echo $wallet['crypto_id']; ?>)">
                                            <i class="fas fa-minus"></i> Sell
                                        </button>
                                        <button class="btn btn-sm btn-outline-success" onclick="showSendModal(<?php echo $wallet['crypto_id']; ?>)">
                                            <i class="fas fa-paper-plane"></i> Send
                                        </button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    
                    <div class="col-md-4">
                        <div class="card">
                            <div class="card-header">
                                <h6><i class="fas fa-chart-pie"></i> Portfolio Distribution</h6>
                            </div>
                            <div class="card-body">
                                <canvas id="portfolioChart"></canvas>
                            </div>
                        </div>
                        
                        <div class="card mt-3">
                            <div class="card-header">
                                <h6><i class="fas fa-history"></i> Recent Activity</h6>
                            </div>
                            <div class="card-body">
                                <?php
                                $stmt = $pdo->prepare("
                                    SELECT * FROM transactions 
                                    WHERE (from_account_id IN (SELECT id FROM accounts WHERE user_id = ?) OR 
                                           to_account_id IN (SELECT id FROM accounts WHERE user_id = ?)) AND
                                          (transaction_type = 'crypto_buy' OR transaction_type = 'crypto_sell')
                                    ORDER BY created_at DESC LIMIT 5
                                ");
                                $stmt->execute([$_SESSION['user_id'], $_SESSION['user_id']]);
                                $recentCryptoTransactions = $stmt->fetchAll();
                                ?>
                                <?php if (empty($recentCryptoTransactions)): ?>
                                    <p class="text-muted small">No recent crypto activity</p>
                                <?php else: ?>
                                    <?php foreach ($recentCryptoTransactions as $tx): ?>
                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                            <div>
                                                <small class="text-muted"><?php echo date('M j, H:i', strtotime($tx['created_at'])); ?></small>
                                                <br>
                                                <strong><?php echo ucfirst(str_replace('_', ' ', $tx['transaction_type'])); ?></strong>
                                            </div>
                                            <div class="text-end">
                                                <small class="<?php echo $tx['transaction_type'] === 'crypto_buy' ? 'text-success' : 'text-danger'; ?>">
                                                    <?php echo $tx['transaction_type'] === 'crypto_buy' ? '+' : '-'; ?><?php echo $tx['amount']; ?> <?php echo $tx['currency']; ?>
                                                </small>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Trade Tab -->
            <div class="tab-pane fade" id="trade" role="tabpanel">
                <div class="row">
                    <div class="col-md-6">
                        <div class="trade-form">
                            <h5><i class="fas fa-plus-circle"></i> Buy Crypto</h5>
                            <form method="POST" id="buyForm">
                                <input type="hidden" name="action" value="buy">
                                <div class="mb-3">
                                    <label class="form-label">Select Cryptocurrency</label>
                                    <select class="form-select" name="crypto_id" required>
                                        <option value="">Choose cryptocurrency</option>
                                        <?php foreach ($cryptocurrencies as $crypto): ?>
                                            <option value="<?php echo $crypto['id']; ?>">
                                                <?php echo $crypto['symbol']; ?> - <?php echo $crypto['name']; ?> ($<?php echo $crypto['current_price']; ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Amount to Buy</label>
                                    <input type="number" class="form-control" name="amount" step="0.00000001" min="0.00000001" required>
                                    <small class="text-muted">Estimated cost: $<span id="buyEstimate">0.00</span></small>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Payment Method</label>
                                    <select class="form-select" name="payment_method" required>
                                        <option value="account">Bank Account</option>
                                        <option value="card">Debit/Credit Card</option>
                                        <option value="paystack">Paystack</option>
                                    </select>
                                </div>
                                <button type="submit" class="btn btn-success w-100">
                                    <i class="fas fa-shopping-cart"></i> Buy Now
                                </button>
                            </form>
                        </div>
                    </div>
                    
                    <div class="col-md-6">
                        <div class="trade-form">
                            <h5><i class="fas fa-minus-circle"></i> Sell Crypto</h5>
                            <form method="POST" id="sellForm">
                                <input type="hidden" name="action" value="sell">
                                <div class="mb-3">
                                    <label class="form-label">Select Cryptocurrency</label>
                                    <select class="form-select" name="crypto_id" required>
                                        <option value="">Choose cryptocurrency</option>
                                        <?php foreach ($cryptoWallets as $wallet): ?>
                                            <option value="<?php echo $wallet['crypto_id']; ?>">
                                                <?php echo $wallet['symbol']; ?> - Balance: <?php echo formatCrypto($wallet['balance']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Amount to Sell</label>
                                    <input type="number" class="form-control" name="amount" step="0.00000001" min="0.00000001" required>
                                    <small class="text-muted">Estimated value: $<span id="sellEstimate">0.00</span></small>
                                </div>
                                <button type="submit" class="btn btn-danger w-100">
                                    <i class="fas fa-hand-holding-usd"></i> Sell Now
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
                
                <!-- Market Overview -->
                <div class="row mt-4">
                    <div class="col-12">
                        <h5 class="mb-3">Market Overview</h5>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Name</th>
                                        <th>Price</th>
                                        <th>24h Change</th>
                                        <th>Market Cap</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach (array_slice($cryptocurrencies, 0, 10) as $crypto): ?>
                                        <tr>
                                            <td>
                                                <div class="d-flex align-items-center">
                                                    <div class="crypto-logo me-2" style="background: <?php echo getCryptoColor($crypto['symbol']); ?>">
                                                        <?php echo strtoupper(substr($crypto['symbol'], 0, 2)); ?>
                                                    </div>
                                                    <div>
                                                        <strong><?php echo $crypto['name']; ?></strong>
                                                        <br>
                                                        <small class="text-muted"><?php echo $crypto['symbol']; ?></small>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>$<?php echo number_format($crypto['current_price'], 2); ?></td>
                                            <td class="price-change-positive">+<?php echo rand(1, 15); ?>.%</td>
                                            <td>$<?php echo number_format($crypto['market_cap'], 0); ?></td>
                                            <td>
                                                <button class="btn btn-sm btn-outline-primary" onclick="quickBuy(<?php echo $crypto['id']; ?>)">
                                                    Buy
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Staking Tab -->
            <div class="tab-pane fade" id="staking" role="tabpanel">
                <div class="row">
                    <div class="col-md-6">
                        <h5 class="mb-4">Available Staking Pools</h5>
                        <?php if (empty($stakingPools)): ?>
                            <p class="text-muted">No staking pools available</p>
                        <?php else: ?>
                            <?php foreach ($stakingPools as $pool): ?>
                                <div class="staking-card">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div>
                                            <h6><?php echo $pool['pool_name']; ?></h6>
                                            <p class="mb-2"><?php echo $pool['symbol']; ?> Staking Pool</p>
                                            <div class="apy-badge">
                                                <i class="fas fa-percentage"></i> <?php echo $pool['apy']; ?>% APY
                                            </div>
                                        </div>
                                        <div class="text-end">
                                            <small>Min Stake: <?php echo formatCrypto($pool['minimum_stake']); ?></small>
                                            <br>
                                            <small>Lock Period: <?php echo $pool['lockup_period_days']; ?> days</small>
                                            <br>
                                            <small>Total Staked: <?php echo formatCrypto($pool['total_staked']); ?></small>
                                        </div>
                                    </div>
                                    <form method="POST" class="mt-3">
                                        <input type="hidden" name="action" value="stake">
                                        <input type="hidden" name="pool_id" value="<?php echo $pool['id']; ?>">
                                        <div class="input-group">
                                            <input type="number" class="form-control" name="amount" 
                                                   placeholder="Amount to stake" step="0.00000001" min="<?php echo $pool['minimum_stake']; ?>" required>
                                            <button class="btn btn-light" type="submit">Stake</button>
                                        </div>
                                    </form>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    
                    <div class="col-md-6">
                        <h5 class="mb-4">Your Staking Positions</h5>
                        <?php if (empty($stakingPositions)): ?>
                            <div class="text-center py-5">
                                <i class="fas fa-coins fa-4x text-muted mb-3"></i>
                                <h5>No active staking positions</h5>
                                <p class="text-muted">Stake your crypto to earn rewards</p>
                            </div>
                        <?php else: ?>
                            <?php foreach ($stakingPositions as $position): ?>
                                <div class="card mb-3">
                                    <div class="card-body">
                                        <div class="d-flex justify-content-between align-items-start">
                                            <div>
                                                <h6><?php echo $position['symbol']; ?> Staking</h6>
                                                <p class="mb-2"><?php echo $position['pool_name']; ?></p>
                                                <small class="text-muted">
                                                    Started: <?php echo date('M j, Y', strtotime($position['start_date'])); ?>
                                                </small>
                                            </div>
                                            <div class="text-end">
                                                <strong><?php echo formatCrypto($position['amount_staked']); ?></strong>
                                                <br>
                                                <small class="text-success">APY: <?php echo $position['apy']; ?>%</small>
                                                <br>
                                                <small>Rewards: <?php echo formatCrypto($position['rewards_earned']); ?></small>
                                            </div>
                                        </div>
                                        <?php if ($position['status'] === 'active'): ?>
                                            <div class="mt-3">
                                                <button class="btn btn-sm btn-outline-success" disabled>
                                                    <i class="fas fa-clock"></i> Staking Active
                                                </button>
                                                <small class="text-muted ms-2">
                                                    Ends in <?php echo $position['lockup_period_days']; ?> days
                                                </small>
                                            </div>
                                        <?php else: ?>
                                            <div class="mt-3">
                                                <button class="btn btn-sm btn-success">
                                                    <i class="fas fa-check-circle"></i> Claim Rewards
                                                </button>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <!-- Market Tab -->
            <div class="tab-pane fade" id="market" role="tabpanel">
                <div class="row">
                    <div class="col-12">
                        <h5 class="mb-4">Market Trends</h5>
                        <div class="chart-container">
                            <canvas id="marketChart"></canvas>
                        </div>
                    </div>
                </div>
                
                <div class="row mt-4">
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header">
                                <h6><i class="fas fa-fire"></i> Trending Coins</h6>
                            </div>
                            <div class="card-body">
                                <?php foreach (array_slice($cryptocurrencies, 0, 5) as $crypto): ?>
                                    <div class="d-flex justify-content-between align-items-center mb-3">
                                        <div class="d-flex align-items-center">
                                            <div class="crypto-logo me-2" style="background: <?php echo getCryptoColor($crypto['symbol']); ?>">
                                                <?php echo strtoupper(substr($crypto['symbol'], 0, 2)); ?>
                                            </div>
                                            <div>
                                                <strong><?php echo $crypto['symbol']; ?></strong>
                                                <br>
                                                <small class="text-muted"><?php echo $crypto['name']; ?></small>
                                            </div>
                                        </div>
                                        <div class="text-end">
                                            <strong>$<?php echo number_format($crypto['current_price'], 2); ?></strong>
                                            <br>
                                            <small class="price-change-positive">+<?php echo rand(1, 20); ?>.%</small>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header">
                                <h6><i class="fas fa-newspaper"></i> Crypto News</h6>
                            </div>
                            <div class="card-body">
                                <div class="news-item mb-3">
                                    <h6>Bitcoin Reaches New High</h6>
                                    <small class="text-muted">2 hours ago</small>
                                    <p class="small text-muted">Bitcoin surges past $50,000 as institutional adoption continues...</p>
                                </div>
                                <div class="news-item mb-3">
                                    <h6>Ethereum 2.0 Update</h6>
                                    <small class="text-muted">5 hours ago</small>
                                    <p class="small text-muted">Latest network upgrade brings improved scalability...</p>
                                </div>
                                <div class="news-item">
                                    <h6>DeFi Market Growth</h6>
                                    <small class="text-muted">1 day ago</small>
                                    <p class="small text-muted">Total Value Locked in DeFi protocols exceeds $100 billion...</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        // Portfolio Chart
        const portfolioCtx = document.getElementById('portfolioChart').getContext('2d');
        const portfolioChart = new Chart(portfolioCtx, {
            type: 'doughnut',
            data: {
                labels: <?php echo json_encode(array_map(function($w) { return $w['symbol']; }, $cryptoWallets)); ?>,
                datasets: [{
                    data: <?php echo json_encode(array_map(function($w) { return $w['balance'] * $w['current_price']; }, $cryptoWallets)); ?>,
                    backgroundColor: [
                        '#FF6384', '#36A2EB', '#FFCE56', '#4BC0C0', '#9966FF', '#FF9F40'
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
        
        // Market Chart
        const marketCtx = document.getElementById('marketChart').getContext('2d');
        const marketChart = new Chart(marketCtx, {
            type: 'line',
            data: {
                labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun'],
                datasets: [{
                    label: 'BTC',
                    data: [30000, 35000, 32000, 40000, 45000, 48000],
                    borderColor: '#f7931a',
                    backgroundColor: 'rgba(247, 147, 26, 0.1)',
                    tension: 0.1
                }, {
                    label: 'ETH',
                    data: [2000, 2200, 2100, 2500, 2800, 3000],
                    borderColor: '#627eea',
                    backgroundColor: 'rgba(98, 126, 234, 0.1)',
                    tension: 0.1
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'top'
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
        
        // Update buy/sell estimates
        document.querySelector('select[name="crypto_id"]').addEventListener('change', updateBuyEstimate);
        document.querySelector('input[name="amount"]').addEventListener('input', updateBuyEstimate);
        
        function updateBuyEstimate() {
            const cryptoSelect = document.querySelector('select[name="crypto_id"]');
            const amountInput = document.querySelector('input[name="amount"]');
            const estimateSpan = document.getElementById('buyEstimate');
            
            if (cryptoSelect.value && amountInput.value) {
                const selectedOption = cryptoSelect.options[cryptoSelect.selectedIndex];
                const priceText = selectedOption.text.match(/\$[\d,]+\.?\d*/);
                if (priceText) {
                    const price = parseFloat(priceText[0].replace('$', '').replace(',', ''));
                    const estimate = price * parseFloat(amountInput.value);
                    estimateSpan.textContent = estimate.toFixed(2);
                }
            }
        }
        
        function switchTab(tabName) {
            document.getElementById(tabName + '-tab').click();
        }
        
        function quickBuy(cryptoId) {
            switchTab('trade');
            document.querySelector('select[name="crypto_id"]').value = cryptoId;
        }
    </script>
    
    <?php
    function getCryptoColor($symbol) {
        $colors = [
            'BTC' => '#f7931a',
            'ETH' => '#627eea',
            'USDT' => '#26a17b',
            'BNB' => '#f3ba2f',
            'SOL' => '#00d4aa',
            'ADA' => '#0033ad',
            'XRP' => '#23292f',
            'DOT' => '#e6007a',
            'DOGE' => '#c2a633',
            'AVAX' => '#e84142'
        ];
        return $colors[$symbol] ?? '#667eea';
    }
    ?>
</body>
</html>
