<?php
require_once '../config.php';

// Admin authentication check
if (!isset($_SESSION['user_id']) || $_SESSION['user_id'] !== 1) {
    header('Location: ../login.php');
    exit;
}

// Get dashboard statistics
$totalUsers = $pdo->query("SELECT COUNT(*) as count FROM users")->fetch()['count'];
$totalAccounts = $pdo->query("SELECT COUNT(*) as count FROM accounts")->fetch()['count'];
$totalTransactions = $pdo->query("SELECT COUNT(*) as count FROM transactions")->fetch()['count'];
$totalLoans = $pdo->query("SELECT COUNT(*) as count FROM loans")->fetch()['count'];

// Get total balances
$totalDeposits = $pdo->query("SELECT SUM(balance) as total FROM accounts WHERE status = 'active'")->fetch()['total'] ?? 0;
$totalLoanAmount = $pdo->query("SELECT SUM(principal_amount) as total FROM loans WHERE status = 'active'")->fetch()['total'] ?? 0;

// Get recent transactions
$recentTransactions = $pdo->query("
    SELECT t.*, u.username, a.account_number 
    FROM transactions t 
    LEFT JOIN accounts a ON (t.from_account_id = a.id OR t.to_account_id = a.id)
    LEFT JOIN users u ON a.user_id = u.id
    ORDER BY t.created_at DESC 
    LIMIT 10
")->fetchAll();

// Get user registrations by month
$userRegistrations = $pdo->query("
    SELECT DATE_FORMAT(created_at, '%Y-%m') as month, COUNT(*) as count 
    FROM users 
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
    GROUP BY DATE_FORMAT(created_at, '%Y-%m')
    ORDER BY month
")->fetchAll();

// Get transaction volume by month
$transactionVolume = $pdo->query("
    SELECT DATE_FORMAT(created_at, '%Y-%m') as month, SUM(amount) as volume, COUNT(*) as count
    FROM transactions 
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
    GROUP BY DATE_FORMAT(created_at, '%Y-%m')
    ORDER BY month
")->fetchAll();

// Get top users by balance
$topUsers = $pdo->query("
    SELECT u.username, SUM(a.balance) as total_balance 
    FROM users u 
    JOIN accounts a ON u.id = a.user_id 
    WHERE a.status = 'active'
    GROUP BY u.id, u.username 
    ORDER BY total_balance DESC 
    LIMIT 10
")->fetchAll();

// Get security alerts
$securityAlerts = $pdo->query("
    SELECT * FROM security_logs 
    WHERE success = FALSE AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
    ORDER BY created_at DESC 
    LIMIT 10
")->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - <?php echo APP_NAME; ?></title>
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <!-- Custom CSS -->
    <link href="../assets/css/style.css" rel="stylesheet">
    
    <style>
        .admin-sidebar {
            background: linear-gradient(180deg, #2c3e50 0%, #34495e 100%);
            min-height: 100vh;
            color: white;
        }
        
        .admin-sidebar .nav-link {
            color: #ecf0f1;
            padding: 12px 20px;
            margin: 5px 0;
            border-radius: 5px;
            transition: all 0.3s ease;
        }
        
        .admin-sidebar .nav-link:hover, .admin-sidebar .nav-link.active {
            background: rgba(255,255,255,0.1);
            color: white;
        }
        
        .stat-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            transition: all 0.3s ease;
            border-left: 4px solid var(--primary-color);
        }
        
        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 30px rgba(0,0,0,0.15);
        }
        
        .stat-number {
            font-size: 2.5rem;
            font-weight: bold;
            color: var(--primary-color);
        }
        
        .alert-item {
            padding: 10px;
            border-left: 4px solid #dc3545;
            background: #f8d7da;
            margin-bottom: 10px;
            border-radius: 5px;
        }
        
        .chart-container {
            position: relative;
            height: 300px;
            margin: 20px 0;
        }
        
        .user-table {
            background: white;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
        }
        
        .user-table thead {
            background: var(--gradient-primary);
            color: white;
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Admin Sidebar -->
            <nav class="col-md-2 admin-sidebar p-0">
                <div class="p-3">
                    <h4><i class="fas fa-cogs"></i> Admin Panel</h4>
                </div>
                <ul class="nav flex-column p-3">
                    <li class="nav-item">
                        <a class="nav-link active" href="dashboard.php">
                            <i class="fas fa-tachometer-alt"></i> Dashboard
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="users.php">
                            <i class="fas fa-users"></i> Users
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="transactions.php">
                            <i class="fas fa-exchange-alt"></i> Transactions
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="loans.php">
                            <i class="fas fa-hand-holding-usd"></i> Loans
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="crypto.php">
                            <i class="fab fa-bitcoin"></i> Crypto
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="security.php">
                            <i class="fas fa-shield-alt"></i> Security
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="reports.php">
                            <i class="fas fa-chart-bar"></i> Reports
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="settings.php">
                            <i class="fas fa-cog"></i> Settings
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="../index.php">
                            <i class="fas fa-arrow-left"></i> Back to App
                        </a>
                    </li>
                </ul>
            </nav>
            
            <!-- Main Content -->
            <main class="col-md-10 ms-sm-auto px-4">
                <div class="d-flex justify-content-between align-items-center py-3 border-bottom">
                    <h2>Admin Dashboard</h2>
                    <div class="d-flex align-items-center">
                        <span class="badge bg-success me-2">
                            <i class="fas fa-circle"></i> System Online
                        </span>
                        <div class="dropdown">
                            <button class="btn btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                <i class="fas fa-user-cog"></i> Admin
                            </button>
                            <ul class="dropdown-menu">
                                <li><a class="dropdown-item" href="#"><i class="fas fa-user"></i> Profile</a></li>
                                <li><a class="dropdown-item" href="#"><i class="fas fa-cog"></i> Settings</a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item" href="../logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
                            </ul>
                        </div>
                    </div>
                </div>
                
                <!-- Statistics Cards -->
                <div class="row mt-4">
                    <div class="col-md-3">
                        <div class="stat-card">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <h6>Total Users</h6>
                                    <div class="stat-number"><?php echo number_format($totalUsers); ?></div>
                                    <small class="text-success">
                                        <i class="fas fa-arrow-up"></i> +12% this month
                                    </small>
                                </div>
                                <div class="text-primary">
                                    <i class="fas fa-users fa-2x"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-md-3">
                        <div class="stat-card">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <h6>Total Accounts</h6>
                                    <div class="stat-number"><?php echo number_format($totalAccounts); ?></div>
                                    <small class="text-success">
                                        <i class="fas fa-arrow-up"></i> +8% this month
                                    </small>
                                </div>
                                <div class="text-success">
                                    <i class="fas fa-wallet fa-2x"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-md-3">
                        <div class="stat-card">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <h6>Total Deposits</h6>
                                    <div class="stat-number">$<?php echo number_format($totalDeposits, 2); ?></div>
                                    <small class="text-success">
                                        <i class="fas fa-arrow-up"></i> +15% this month
                                    </small>
                                </div>
                                <div class="text-warning">
                                    <i class="fas fa-dollar-sign fa-2x"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-md-3">
                        <div class="stat-card">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <h6>Active Loans</h6>
                                    <div class="stat-number"><?php echo number_format($totalLoans); ?></div>
                                    <small class="text-danger">
                                        <i class="fas fa-arrow-down"></i> -3% this month
                                    </small>
                                </div>
                                <div class="text-info">
                                    <i class="fas fa-hand-holding-usd fa-2x"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Charts Row -->
                <div class="row mt-4">
                    <div class="col-md-8">
                        <div class="card">
                            <div class="card-header">
                                <h6><i class="fas fa-chart-line"></i> User Registrations</h6>
                            </div>
                            <div class="card-body">
                                <div class="chart-container">
                                    <canvas id="userChart"></canvas>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-md-4">
                        <div class="card">
                            <div class="card-header">
                                <h6><i class="fas fa-exclamation-triangle"></i> Security Alerts</h6>
                            </div>
                            <div class="card-body">
                                <?php if (empty($securityAlerts)): ?>
                                    <p class="text-muted">No recent security alerts</p>
                                <?php else: ?>
                                    <?php foreach ($securityAlerts as $alert): ?>
                                        <div class="alert-item">
                                            <div class="d-flex justify-content-between align-items-start">
                                                <div>
                                                    <strong><?php echo htmlspecialchars($alert['action']); ?></strong>
                                                    <br>
                                                    <small><?php echo htmlspecialchars($alert['ip_address']); ?></small>
                                                </div>
                                                <small class="text-muted">
                                                    <?php echo date('H:i', strtotime($alert['created_at'])); ?>
                                                </small>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Transaction Volume Chart -->
                <div class="row mt-4">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header">
                                <h6><i class="fas fa-chart-bar"></i> Transaction Volume</h6>
                            </div>
                            <div class="card-body">
                                <div class="chart-container">
                                    <canvas id="transactionChart"></canvas>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Recent Transactions and Top Users -->
                <div class="row mt-4">
                    <div class="col-md-8">
                        <div class="card">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <h6><i class="fas fa-history"></i> Recent Transactions</h6>
                                <a href="transactions.php" class="btn btn-sm btn-outline-primary">View All</a>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>ID</th>
                                                <th>User</th>
                                                <th>Type</th>
                                                <th>Amount</th>
                                                <th>Status</th>
                                                <th>Time</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($recentTransactions as $transaction): ?>
                                                <tr>
                                                    <td>#<?php echo $transaction['id']; ?></td>
                                                    <td><?php echo htmlspecialchars($transaction['username'] ?? 'N/A'); ?></td>
                                                    <td><?php echo ucfirst(str_replace('_', ' ', $transaction['transaction_type'])); ?></td>
                                                    <td><?php echo $transaction['currency']; ?><?php echo number_format($transaction['amount'], 2); ?></td>
                                                    <td>
                                                        <span class="badge bg-<?php echo $transaction['status'] === 'completed' ? 'success' : 'warning'; ?>">
                                                            <?php echo ucfirst($transaction['status']); ?>
                                                        </span>
                                                    </td>
                                                    <td><?php echo date('M j, H:i', strtotime($transaction['created_at'])); ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-md-4">
                        <div class="card">
                            <div class="card-header">
                                <h6><i class="fas fa-trophy"></i> Top Users by Balance</h6>
                            </div>
                            <div class="card-body">
                                <?php foreach ($topUsers as $index => $user): ?>
                                    <div class="d-flex justify-content-between align-items-center mb-3">
                                        <div class="d-flex align-items-center">
                                            <div class="bg-primary text-white rounded-circle d-flex align-items-center justify-content-center me-2" 
                                                 style="width: 30px; height: 30px; font-size: 12px;">
                                                <?php echo $index + 1; ?>
                                            </div>
                                            <div>
                                                <strong><?php echo htmlspecialchars($user['username']); ?></strong>
                                                <br>
                                                <small class="text-muted">Balance</small>
                                            </div>
                                        </div>
                                        <div class="text-end">
                                            <strong>$<?php echo number_format($user['total_balance'], 2); ?></strong>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>
    
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        // User Registrations Chart
        const userCtx = document.getElementById('userChart').getContext('2d');
        new Chart(userCtx, {
            type: 'line',
            data: {
                labels: <?php echo json_encode(array_column($userRegistrations, 'month')); ?>,
                datasets: [{
                    label: 'New Users',
                    data: <?php echo json_encode(array_column($userRegistrations, 'count')); ?>,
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
                        beginAtZero: true
                    }
                }
            }
        });
        
        // Transaction Volume Chart
        const transactionCtx = document.getElementById('transactionChart').getContext('2d');
        new Chart(transactionCtx, {
            type: 'bar',
            data: {
                labels: <?php echo json_encode(array_column($transactionVolume, 'month')); ?>,
                datasets: [{
                    label: 'Transaction Volume',
                    data: <?php echo json_encode(array_column($transactionVolume, 'volume')); ?>,
                    backgroundColor: 'rgba(40, 167, 69, 0.8)',
                    borderColor: 'rgb(40, 167, 69)',
                    borderWidth: 1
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
        
        // Auto-refresh dashboard data
        setInterval(() => {
            // In a real application, you would fetch updated data via AJAX
            console.log('Refreshing dashboard data...');
        }, 30000);
    </script>
</body>
</html>
