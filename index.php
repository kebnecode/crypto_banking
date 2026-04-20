<?php
require_once 'config.php';

// Check if user is trying to access dashboard
if (isset($_GET['page']) && $_GET['page'] === 'dashboard') {
    // Check if user is logged in
    if (!isset($_SESSION['user_id'])) {
        header('Location: login.php');
        exit;
    }
    
    // Show dashboard (original index.php content)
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
        WHERE (t.from_account_id IN (SELECT id FROM accounts WHERE user_id = ?) 
               OR t.to_account_id IN (SELECT id FROM accounts WHERE user_id = ?))
        ORDER BY t.created_at DESC 
        LIMIT 10
    ");
    $stmt->execute([$_SESSION['user_id'], $_SESSION['user_id']]);
    $transactions = $stmt->fetchAll();

    // Get crypto wallets
    $stmt = $pdo->prepare("
        SELECT cw.*, c.symbol, c.name 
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
    
    // Include dashboard template
    include 'templates/dashboard.php';
    
} else {
    // Show landing page
    include 'landing.php';
}
?>
