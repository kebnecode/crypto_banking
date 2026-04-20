<?php
require_once '../config.php';
?>
<nav class="navbar navbar-expand-lg navbar-dark">
    <div class="container-fluid">
        <a class="navbar-brand" href="../index.php">
            <i class="fas fa-university me-2"></i><?php echo APP_NAME; ?>
        </a>
        
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav me-auto">
                <li class="nav-item">
                    <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) === 'index.php' ? 'active' : ''; ?>" href="../index.php">
                        <i class="fas fa-tachometer-alt"></i> Dashboard
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) === 'accounts.php' ? 'active' : ''; ?>" href="../accounts.php">
                        <i class="fas fa-wallet"></i> Accounts
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) === 'transactions.php' ? 'active' : ''; ?>" href="../transactions.php">
                        <i class="fas fa-exchange-alt"></i> Transactions
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) === 'crypto.php' ? 'active' : ''; ?>" href="../crypto.php">
                        <i class="fab fa-bitcoin"></i> Crypto
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) === 'cards.php' ? 'active' : ''; ?>" href="../cards.php">
                        <i class="fas fa-credit-card"></i> Cards
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) === 'loans.php' ? 'active' : ''; ?>" href="../loans.php">
                        <i class="fas fa-hand-holding-usd"></i> Loans
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) === 'investments.php' ? 'active' : ''; ?>" href="../investments.php">
                        <i class="fas fa-chart-line"></i> Investments
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) === 'bills.php' ? 'active' : ''; ?>" href="../bills.php">
                        <i class="fas fa-file-invoice-dollar"></i> Bills
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) === 'paystack.php' ? 'active' : ''; ?>" href="../paystack.php">
                        <i class="fas fa-credit-card"></i> Payment
                    </a>
                </li>
            </ul>
            
            <ul class="navbar-nav">
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">
                        <i class="fas fa-plus-circle"></i> Quick Actions
                    </a>
                    <ul class="dropdown-menu">
                        <li><a class="dropdown-item" href="../transfer.php">
                            <i class="fas fa-paper-plane"></i> Transfer Money
                        </a></li>
                        <li><a class="dropdown-item" href="../crypto.php">
                            <i class="fab fa-bitcoin"></i> Buy Crypto
                        </a></li>
                        <li><a class="dropdown-item" href="../pay-bills.php">
                            <i class="fas fa-file-invoice"></i> Pay Bills
                        </a></li>
                        <li><a class="dropdown-item" href="../loan-application.php">
                            <i class="fas fa-hand-holding-usd"></i> Apply Loan
                        </a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item" href="../add-beneficiary.php">
                            <i class="fas fa-user-plus"></i> Add Beneficiary
                        </a></li>
                    </ul>
                </li>
                
                <li class="nav-item position-relative">
                    <a class="nav-link" href="../notifications.php">
                        <i class="fas fa-bell"></i>
                        <?php
                        $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND is_read = FALSE");
                        $stmt->execute([$_SESSION['user_id']]);
                        $notificationCount = $stmt->fetch()['count'];
                        if ($notificationCount > 0):
                        ?>
                            <span class="notification-badge"><?php echo $notificationCount; ?></span>
                        <?php endif; ?>
                    </a>
                </li>
                
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">
                        <i class="fas fa-user-circle"></i> <?php echo htmlspecialchars($_SESSION['username']); ?>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><h6 class="dropdown-header">Account</h6></li>
                        <li><a class="dropdown-item" href="../profile.php">
                            <i class="fas fa-user"></i> Profile
                        </a></li>
                        <li><a class="dropdown-item" href="../security.php">
                            <i class="fas fa-shield-alt"></i> Security
                        </a></li>
                        <li><a class="dropdown-item" href="../settings.php">
                            <i class="fas fa-cog"></i> Settings
                        </a></li>
                        <li><a class="dropdown-item" href="../kyc.php">
                            <i class="fas fa-id-card"></i> KYC Verification
                        </a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><h6 class="dropdown-header">Support</h6></li>
                        <li><a class="dropdown-item" href="../help.php">
                            <i class="fas fa-question-circle"></i> Help Center
                        </a></li>
                        <li><a class="dropdown-item" href="../contact.php">
                            <i class="fas fa-envelope"></i> Contact Us
                        </a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item text-danger" href="../logout.php">
                            <i class="fas fa-sign-out-alt"></i> Logout
                        </a></li>
                    </ul>
                </li>
            </ul>
        </div>
    </div>
</nav>
