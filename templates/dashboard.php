<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - <?php echo APP_NAME; ?></title>
    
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
            padding: 25px;
            margin-bottom: 20px;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }
        
        .dashboard-card::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
            animation: rotate 30s linear infinite;
        }
        
        .dashboard-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 40px rgba(102, 126, 234, 0.3);
        }
        
        .balance-display {
            font-size: 2.5rem;
            font-weight: bold;
            margin: 15px 0;
        }
        
        .crypto-card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 15px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            transition: all 0.3s ease;
        }
        
        .crypto-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 30px rgba(0,0,0,0.15);
        }
        
        .chart-container {
            position: relative;
            height: 300px;
            margin: 20px 0;
        }
        
        @keyframes rotate {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }
    </style>
</head>
<body>
    <?php include 'includes/navbar.php'; ?>
    
    <div class="container mt-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="fas fa-tachometer-alt"></i> Dashboard</h2>
            <div>
                <span class="badge bg-success me-2">
                    <i class="fas fa-circle"></i> Online
                </span>
                <span class="text-muted">Welcome back, <?php echo htmlspecialchars($user['username']); ?>!</span>
            </div>
        </div>
        
        <!-- Balance Overview -->
        <div class="row mb-4">
            <div class="col-md-4">
                <div class="dashboard-card">
                    <h5><i class="fas fa-wallet"></i> Total Balance</h5>
                    <div class="balance-display">$<?php echo number_format($totalBalance, 2); ?></div>
                    <small>Available funds</small>
                </div>
            </div>
            <div class="col-md-4">
                <div class="dashboard-card">
                    <h5><i class="fas fa-chart-line"></i> Portfolio Value</h5>
                    <div class="balance-display">$<?php echo number_format($totalBalance * 1.15, 2); ?></div>
                    <small>+15% this month</small>
                </div>
            </div>
            <div class="col-md-4">
                <div class="dashboard-card">
                    <h5><i class="fas fa-piggy-bank"></i> Savings</h5>
                    <div class="balance-display">$<?php echo number_format($totalBalance * 0.3, 2); ?></div>
                    <small>30% of total</small>
                </div>
            </div>
        </div>
        
        <!-- Quick Actions -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-bolt"></i> Quick Actions</h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-2 col-sm-4 col-6 mb-3">
                                <a href="transfer.php" class="btn btn-outline-primary w-100 h-100 d-flex flex-column align-items-center justify-content-center">
                                    <i class="fas fa-paper-plane fa-2x mb-2"></i>
                                    <span>Transfer</span>
                                </a>
                            </div>
                            <div class="col-md-2 col-sm-4 col-6 mb-3">
                                <a href="crypto.php" class="btn btn-outline-success w-100 h-100 d-flex flex-column align-items-center justify-content-center">
                                    <i class="fab fa-bitcoin fa-2x mb-2"></i>
                                    <span>Crypto</span>
                                </a>
                            </div>
                            <div class="col-md-2 col-sm-4 col-6 mb-3">
                                <a href="loans.php" class="btn btn-outline-warning w-100 h-100 d-flex flex-column align-items-center justify-content-center">
                                    <i class="fas fa-hand-holding-usd fa-2x mb-2"></i>
                                    <span>Loans</span>
                                </a>
                            </div>
                            <div class="col-md-2 col-sm-4 col-6 mb-3">
                                <a href="investments.php" class="btn btn-outline-info w-100 h-100 d-flex flex-column align-items-center justify-content-center">
                                    <i class="fas fa-chart-line fa-2x mb-2"></i>
                                    <span>Invest</span>
                                </a>
                            </div>
                            <div class="col-md-2 col-sm-4 col-6 mb-3">
                                <a href="cards.php" class="btn btn-outline-secondary w-100 h-100 d-flex flex-column align-items-center justify-content-center">
                                    <i class="fas fa-credit-card fa-2x mb-2"></i>
                                    <span>Cards</span>
                                </a>
                            </div>
                            <div class="col-md-2 col-sm-4 col-6 mb-3">
                                <a href="paystack.php" class="btn btn-outline-danger w-100 h-100 d-flex flex-column align-items-center justify-content-center">
                                    <i class="fas fa-plus-circle fa-2x mb-2"></i>
                                    <span>Add Funds</span>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="row">
            <!-- Recent Transactions -->
            <div class="col-md-8">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5><i class="fas fa-history"></i> Recent Transactions</h5>
                        <a href="transactions.php" class="btn btn-sm btn-outline-primary">View All</a>
                    </div>
                    <div class="card-body">
                        <?php if (empty($transactions)): ?>
                            <div class="text-center py-4">
                                <i class="fas fa-exchange-alt fa-3x text-muted mb-3"></i>
                                <h5>No transactions yet</h5>
                                <p class="text-muted">Your transaction history will appear here</p>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Date</th>
                                            <th>Type</th>
                                            <th>Description</th>
                                            <th>Amount</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($transactions as $transaction): ?>
                                            <tr>
                                                <td><?php echo date('M j, Y', strtotime($transaction['created_at'])); ?></td>
                                                <td>
                                                    <span class="badge bg-<?php echo getTransactionTypeColor($transaction['transaction_type']); ?>">
                                                        <?php echo ucfirst(str_replace('_', ' ', $transaction['transaction_type'])); ?>
                                                    </span>
                                                </td>
                                                <td><?php echo htmlspecialchars($transaction['description']); ?></td>
                                                <td class="<?php echo getTransactionAmountClass($transaction['transaction_type']); ?>">
                                                    <?php echo getTransactionPrefix($transaction['transaction_type']); ?>
                                                    <?php echo $transaction['currency']; ?><?php echo number_format($transaction['amount'], 2); ?>
                                                </td>
                                                <td>
                                                    <span class="badge bg-<?php echo $transaction['status'] === 'completed' ? 'success' : 'warning'; ?>">
                                                        <?php echo ucfirst($transaction['status']); ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <!-- Crypto Wallets & Notifications -->
            <div class="col-md-4">
                <!-- Crypto Wallets -->
                <div class="card mb-3">
                    <div class="card-header">
                        <h5><i class="fab fa-bitcoin"></i> Crypto Wallets</h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($cryptoWallets)): ?>
                            <div class="text-center py-3">
                                <i class="fab fa-bitcoin fa-2x text-muted mb-2"></i>
                                <p class="text-muted mb-0">No crypto wallets yet</p>
                                <a href="crypto.php" class="btn btn-sm btn-primary mt-2">Get Started</a>
                            </div>
                        <?php else: ?>
                            <?php foreach ($cryptoWallets as $wallet): ?>
                                <div class="crypto-card">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div>
                                            <strong><?php echo $wallet['symbol']; ?></strong>
                                            <br>
                                            <small class="text-muted"><?php echo $wallet['name']; ?></small>
                                        </div>
                                        <div class="text-end">
                                            <strong><?php echo number_format($wallet['balance'], 6); ?></strong>
                                            <br>
                                            <small class="text-muted">$<?php echo number_format($wallet['balance'] * $wallet['current_price'], 2); ?></small>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Notifications -->
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-bell"></i> Notifications</h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($notifications)): ?>
                            <div class="text-center py-3">
                                <i class="fas fa-bell-slash fa-2x text-muted mb-2"></i>
                                <p class="text-muted mb-0">No new notifications</p>
                            </div>
                        <?php else: ?>
                            <?php foreach ($notifications as $notification): ?>
                                <div class="alert alert-<?php echo getNotificationColor($notification['notification_type']); ?> alert-sm mb-2">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div>
                                            <strong><?php echo htmlspecialchars($notification['title']); ?></strong>
                                            <br>
                                            <small><?php echo htmlspecialchars($notification['message']); ?></small>
                                        </div>
                                        <small class="text-muted">
                                            <?php echo timeAgo($notification['created_at']); ?>
                                        </small>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Charts -->
        <div class="row mt-4">
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-chart-pie"></i> Balance Overview</h5>
                    </div>
                    <div class="card-body">
                        <div class="chart-container">
                            <canvas id="balanceChart"></canvas>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-chart-area"></i> Transaction Trends</h5>
                    </div>
                    <div class="card-body">
                        <div class="chart-container">
                            <canvas id="transactionChart"></canvas>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        // Balance Chart
        const balanceCtx = document.getElementById('balanceChart').getContext('2d');
        new Chart(balanceCtx, {
            type: 'doughnut',
            data: {
                labels: ['Checking', 'Savings', 'Investment', 'Crypto'],
                datasets: [{
                    data: [<?php echo $totalBalance * 0.4; ?>, <?php echo $totalBalance * 0.3; ?>, <?php echo $totalBalance * 0.2; ?>, <?php echo $totalBalance * 0.1; ?>],
                    backgroundColor: [
                        '#667eea',
                        '#764ba2',
                        '#f093fb',
                        '#4facfe'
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
        
        // Transaction Chart
        const transactionCtx = document.getElementById('transactionChart').getContext('2d');
        new Chart(transactionCtx, {
            type: 'line',
            data: {
                labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun'],
                datasets: [{
                    label: 'Transactions',
                    data: [1200, 1900, 1500, 2500, 2200, 3000],
                    borderColor: '#667eea',
                    backgroundColor: 'rgba(102, 126, 234, 0.1)',
                    tension: 0.4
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
    </script>
    
    <?php
    // Helper functions
    function getTransactionTypeColor($type) {
        $colors = [
            'deposit' => 'success',
            'withdrawal' => 'danger',
            'transfer' => 'primary',
            'payment' => 'warning',
            'crypto_buy' => 'info',
            'crypto_sell' => 'secondary'
        ];
        return $colors[$type] ?? 'secondary';
    }
    
    function getTransactionAmountClass($type) {
        return in_array($type, ['deposit', 'crypto_sell']) ? 'text-success' : 'text-danger';
    }
    
    function getTransactionPrefix($type) {
        return in_array($type, ['deposit', 'crypto_sell']) ? '+' : '-';
    }
    
    function getNotificationColor($type) {
        $colors = [
            'transaction' => 'info',
            'security' => 'warning',
            'system' => 'secondary',
            'loan' => 'success'
        ];
        return $colors[$type] ?? 'info';
    }
    
    function timeAgo($datetime) {
        $time = strtotime($datetime);
        $now = time();
        $diff = $now - $time;
        
        if ($diff < 60) {
            return 'Just now';
        } elseif ($diff < 3600) {
            return floor($diff / 60) . ' min ago';
        } elseif ($diff < 86400) {
            return floor($diff / 3600) . ' hours ago';
        } else {
            return floor($diff / 86400) . ' days ago';
        }
    }
    ?>
</body>
</html>
