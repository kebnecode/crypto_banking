<?php
require_once 'config.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

// Get user data
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch();

// Get user accounts
$stmt = $pdo->prepare("SELECT * FROM accounts WHERE user_id = ? AND status = 'active'");
$stmt->execute([$_SESSION['user_id']]);
$accounts = $stmt->fetchAll();

// Get total balance
$totalBalance = 0;
foreach ($accounts as $account) {
    if ($account['currency'] === 'USD') {
        $totalBalance += $account['balance'];
    }
}

// Get recent transactions
$stmt = $pdo->prepare("
    SELECT t.*, a.account_number, a.currency 
    FROM transactions t 
    LEFT JOIN accounts a ON (t.from_account_id = a.id OR t.to_account_id = a.id)
    WHERE (t.from_account_id IN (SELECT id FROM accounts WHERE user_id = ?) OR 
           t.to_account_id IN (SELECT id FROM accounts WHERE user_id = ?))
    ORDER BY t.created_at DESC 
    LIMIT 10
");
$stmt->execute([$_SESSION['user_id'], $_SESSION['user_id']]);
$transactions = $stmt->fetchAll();

// Get crypto wallets
$stmt = $pdo->prepare("
    SELECT cw.*, c.symbol, c.name, c.current_price 
    FROM crypto_wallets cw 
    JOIN cryptocurrencies c ON cw.crypto_id = c.id 
    WHERE cw.user_id = ?
");
$stmt->execute([$_SESSION['user_id']]);
$cryptoWallets = $stmt->fetchAll();

// Get notifications
$stmt = $pdo->prepare("
    SELECT * FROM notifications 
    WHERE user_id = ? AND is_read = FALSE 
    ORDER BY created_at DESC 
    LIMIT 5
");
$stmt->execute([$_SESSION['user_id']]);
$notifications = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo APP_NAME; ?> - Dashboard</title>
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <!-- Custom CSS -->
    <link href="assets/css/style.css" rel="stylesheet">
    
    <style>
        .dashboard-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 20px;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }
        
        .dashboard-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
        }
        
        .balance-display {
            font-size: 2.5rem;
            font-weight: bold;
            margin: 10px 0;
        }
        
        .crypto-card {
            background: white;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 15px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            transition: transform 0.2s ease;
        }
        
        .crypto-card:hover {
            transform: scale(1.02);
        }
        
        .notification-badge {
            position: absolute;
            top: -5px;
            right: -5px;
            background: #ff4444;
            color: white;
            border-radius: 50%;
            width: 20px;
            height: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            font-weight: bold;
        }
        
        .transaction-item {
            padding: 10px;
            border-bottom: 1px solid #eee;
            transition: background-color 0.2s ease;
        }
        
        .transaction-item:hover {
            background-color: #f8f9fa;
        }
        
        .quick-action-btn {
            border-radius: 10px;
            padding: 15px;
            text-align: center;
            transition: all 0.3s ease;
            border: none;
            background: linear-gradient(45deg, #3498db, #2980b9);
            color: white;
            margin-bottom: 10px;
        }
        
        .quick-action-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
            color: white;
        }
        
        .sidebar {
            background: linear-gradient(180deg, #2c3e50 0%, #34495e 100%);
            min-height: 100vh;
            color: white;
        }
        
        .sidebar .nav-link {
            color: #ecf0f1;
            padding: 12px 20px;
            margin: 5px 0;
            border-radius: 5px;
            transition: all 0.3s ease;
        }
        
        .sidebar .nav-link:hover, .sidebar .nav-link.active {
            background: rgba(255,255,255,0.1);
            color: white;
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
        
        .animate-slide-up {
            animation: slideInUp 0.5s ease-out;
        }
        
        .chart-container {
            position: relative;
            height: 300px;
            margin: 20px 0;
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <nav class="col-md-2 sidebar p-0">
                <div class="p-3">
                    <h4><i class="fas fa-university"></i> <?php echo APP_NAME; ?></h4>
                </div>
                <ul class="nav flex-column p-3">
                    <li class="nav-item">
                        <a class="nav-link active" href="index.php">
                            <i class="fas fa-tachometer-alt"></i> Dashboard
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="accounts.php">
                            <i class="fas fa-wallet"></i> Accounts
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="transactions.php">
                            <i class="fas fa-exchange-alt"></i> Transactions
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="crypto.php">
                            <i class="fab fa-bitcoin"></i> Crypto
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="cards.php">
                            <i class="fas fa-credit-card"></i> Cards
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="loans.php">
                            <i class="fas fa-hand-holding-usd"></i> Loans
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="investments.php">
                            <i class="fas fa-chart-line"></i> Investments
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="bills.php">
                            <i class="fas fa-file-invoice-dollar"></i> Bills
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="beneficiaries.php">
                            <i class="fas fa-users"></i> Beneficiaries
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="settings.php">
                            <i class="fas fa-cog"></i> Settings
                        </a>
                    </li>
                </ul>
            </nav>

            <!-- Main Content -->
            <main class="col-md-10 ms-sm-auto px-4">
                <!-- Header -->
                <div class="d-flex justify-content-between align-items-center py-3 border-bottom">
                    <h2>Welcome, <?php echo htmlspecialchars($user['full_name'] ?? $user['username']); ?>!</h2>
                    <div class="d-flex align-items-center">
                        <div class="position-relative me-3">
                            <a href="notifications.php" class="btn btn-outline-secondary">
                                <i class="fas fa-bell"></i>
                                <?php if (count($notifications) > 0): ?>
                                    <span class="notification-badge"><?php echo count($notifications); ?></span>
                                <?php endif; ?>
                            </a>
                        </div>
                        <div class="dropdown">
                            <button class="btn btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                <i class="fas fa-user-circle"></i> <?php echo htmlspecialchars($user['username']); ?>
                            </button>
                            <ul class="dropdown-menu">
                                <li><a class="dropdown-item" href="profile.php"><i class="fas fa-user"></i> Profile</a></li>
                                <li><a class="dropdown-item" href="security.php"><i class="fas fa-shield-alt"></i> Security</a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item" href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
                            </ul>
                        </div>
                    </div>
                </div>

                <!-- Dashboard Content -->
                <div class="row animate-slide-up">
                    <!-- Balance Card -->
                    <div class="col-md-6">
                        <div class="dashboard-card">
                            <h5><i class="fas fa-dollar-sign"></i> Total Balance</h5>
                            <div class="balance-display">$<?php echo number_format($totalBalance, 2); ?></div>
                            <small><?php echo count($accounts); ?> Active Accounts</small>
                        </div>
                    </div>

                    <!-- Quick Actions -->
                    <div class="col-md-6">
                        <h5 class="mb-3">Quick Actions</h5>
                        <div class="row">
                            <div class="col-6">
                                <a href="transfer.php" class="btn quick-action-btn w-100">
                                    <i class="fas fa-paper-plane"></i><br>
                                    Transfer
                                </a>
                            </div>
                            <div class="col-6">
                                <a href="crypto-buy.php" class="btn quick-action-btn w-100">
                                    <i class="fab fa-bitcoin"></i><br>
                                    Buy Crypto
                                </a>
                            </div>
                            <div class="col-6">
                                <a href="pay-bills.php" class="btn quick-action-btn w-100">
                                    <i class="fas fa-file-invoice"></i><br>
                                    Pay Bills
                                </a>
                            </div>
                            <div class="col-6">
                                <a href="loan-application.php" class="btn quick-action-btn w-100">
                                    <i class="fas fa-hand-holding-usd"></i><br>
                                    Apply Loan
                                </a>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Charts and Recent Activity -->
                <div class="row mt-4">
                    <!-- Balance Chart -->
                    <div class="col-md-8">
                        <div class="card">
                            <div class="card-header">
                                <h5><i class="fas fa-chart-area"></i> Balance Overview</h5>
                            </div>
                            <div class="card-body">
                                <div class="chart-container">
                                    <canvas id="balanceChart"></canvas>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Crypto Portfolio -->
                    <div class="col-md-4">
                        <div class="card">
                            <div class="card-header">
                                <h5><i class="fab fa-bitcoin"></i> Crypto Portfolio</h5>
                            </div>
                            <div class="card-body">
                                <?php if (empty($cryptoWallets)): ?>
                                    <p class="text-muted">No crypto assets yet</p>
                                    <a href="crypto.php" class="btn btn-primary btn-sm">Start Trading</a>
                                <?php else: ?>
                                    <?php foreach ($cryptoWallets as $wallet): ?>
                                        <div class="crypto-card">
                                            <div class="d-flex justify-content-between align-items-center">
                                                <div>
                                                    <strong><?php echo $wallet['symbol']; ?></strong>
                                                    <br>
                                                    <small><?php echo $wallet['name']; ?></small>
                                                </div>
                                                <div class="text-end">
                                                    <strong><?php echo formatCrypto($wallet['balance']); ?></strong>
                                                    <br>
                                                    <small class="text-muted">$<?php echo number_format($wallet['balance'] * $wallet['current_price'], 2); ?></small>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Recent Transactions -->
                <div class="row mt-4">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <h5><i class="fas fa-history"></i> Recent Transactions</h5>
                                <a href="transactions.php" class="btn btn-sm btn-outline-primary">View All</a>
                            </div>
                            <div class="card-body">
                                <?php if (empty($transactions)): ?>
                                    <p class="text-muted">No transactions yet</p>
                                <?php else: ?>
                                    <?php foreach ($transactions as $transaction): ?>
                                        <div class="transaction-item">
                                            <div class="d-flex justify-content-between align-items-center">
                                                <div>
                                                    <div class="d-flex align-items-center">
                                                        <div class="me-3">
                                                            <?php
                                                            $icon = 'fa-exchange-alt';
                                                            $color = 'text-primary';
                                                            switch($transaction['transaction_type']) {
                                                                case 'deposit':
                                                                    $icon = 'fa-arrow-down';
                                                                    $color = 'text-success';
                                                                    break;
                                                                case 'withdrawal':
                                                                    $icon = 'fa-arrow-up';
                                                                    $color = 'text-danger';
                                                                    break;
                                                                case 'crypto_buy':
                                                                    $icon = 'fa-bitcoin';
                                                                    $color = 'text-warning';
                                                                    break;
                                                                case 'crypto_sell':
                                                                    $icon = 'fa-bitcoin';
                                                                    $color = 'text-info';
                                                                    break;
                                                            }
                                                            ?>
                                                            <i class="fas <?php echo $icon; ?> <?php echo $color; ?>"></i>
                                                        </div>
                                                        <div>
                                                            <strong><?php echo ucfirst(str_replace('_', ' ', $transaction['transaction_type'])); ?></strong>
                                                            <br>
                                                            <small class="text-muted"><?php echo date('M j, Y H:i', strtotime($transaction['created_at'])); ?></small>
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="text-end">
                                                    <strong><?php echo $transaction['currency']; ?><?php echo number_format($transaction['amount'], 2); ?></strong>
                                                    <br>
                                                    <small class="badge bg-<?php echo $transaction['status'] === 'completed' ? 'success' : 'warning'; ?>">
                                                        <?php echo ucfirst($transaction['status']); ?>
                                                    </small>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- Chart.js -->
    <script>
        // Balance Chart
        const ctx = document.getElementById('balanceChart').getContext('2d');
        const balanceChart = new Chart(ctx, {
            type: 'line',
            data: {
                labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun'],
                datasets: [{
                    label: 'Account Balance',
                    data: [<?php echo $totalBalance * 0.8; ?>, <?php echo $totalBalance * 0.85; ?>, <?php echo $totalBalance * 0.9; ?>, <?php echo $totalBalance * 0.95; ?>, <?php echo $totalBalance * 0.98; ?>, <?php echo $totalBalance; ?>],
                    borderColor: 'rgb(75, 192, 192)',
                    backgroundColor: 'rgba(75, 192, 192, 0.2)',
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
                        beginAtZero: true,
                        ticks: {
                            callback: function(value) {
                                return '$' + value.toLocaleString();
                            }
                        }
                    }
                }
            }
        });

        // Auto-refresh notifications
        setInterval(() => {
            fetch('api/notifications.php')
                .then(response => response.json())
                .then(data => {
                    const badge = document.querySelector('.notification-badge');
                    if (badge && data.unread > 0) {
                        badge.textContent = data.unread;
                    }
                });
        }, 30000);
    </script>
</body>
</html>
