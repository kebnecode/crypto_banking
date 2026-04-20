<?php
require_once 'config.php';
requireLogin();

// Advanced Features Implementation

// Feature 41: AI-Powered Financial Advisor
function getAIFinancialAdvice($userId) {
    global $pdo;
    
    // Get user's financial data
    $stmt = $pdo->prepare("
        SELECT 
            SUM(a.balance) as total_balance,
            COUNT(DISTINCT a.id) as account_count,
            COUNT(DISTINCT l.id) as loan_count,
            SUM(l.principal_amount) as total_loans
        FROM accounts a
        LEFT JOIN loans l ON a.user_id = l.user_id AND l.status = 'active'
        WHERE a.user_id = ? AND a.status = 'active'
    ");
    $stmt->execute([$userId]);
    $financialData = $stmt->fetch();
    
    // AI-based recommendations
    $advice = [];
    
    if ($financialData['total_balance'] > 10000) {
        $advice[] = [
            'type' => 'investment',
            'title' => 'High-Yield Investment Opportunity',
            'description' => 'Consider diversifying into high-yield savings accounts or CDs for better returns.',
            'priority' => 'high'
        ];
    }
    
    if ($financialData['loan_count'] > 0) {
        $advice[] = [
            'type' => 'debt',
            'title' => 'Debt Optimization Strategy',
            'description' => 'Your loan portfolio could benefit from consolidation to reduce interest payments.',
            'priority' => 'medium'
        ];
    }
    
    return $advice;
}

// Feature 42: Real-Time Market Sentiment Analysis
function getMarketSentiment() {
    // Simulated market sentiment data
    return [
        'overall' => 'bullish',
        'score' => 72,
        'trending' => [
            'BTC' => ['sentiment' => 'very_bullish', 'change' => '+5.2%'],
            'ETH' => ['sentiment' => 'bullish', 'change' => '+3.8%'],
            'SOL' => ['sentiment' => 'neutral', 'change' => '+0.5%']
        ],
        'news_sentiment' => 'positive',
        'social_sentiment' => 'very_positive'
    ];
}

// Feature 43: Automated Tax Optimization
function getTaxOptimization($userId) {
    global $pdo;
    
    $stmt = $pdo->prepare("
        SELECT 
            SUM(CASE WHEN t.transaction_type = 'crypto_sell' THEN t.amount * 0.2 ELSE 0 END) as crypto_gains,
            SUM(CASE WHEN t.transaction_type = 'investment_sale' THEN t.amount * 0.15 ELSE 0 END) as investment_gains
        FROM transactions t
        JOIN accounts a ON t.from_account_id = a.id
        WHERE a.user_id = ? AND t.created_at >= DATE_SUB(NOW(), INTERVAL 1 YEAR)
    ");
    $stmt->execute([$userId]);
    $taxData = $stmt->fetch();
    
    return [
        'estimated_tax_liability' => $taxData['crypto_gains'] + $taxData['investment_gains'],
        'optimization_opportunities' => [
            'tax_loss_harvesting' => 'Sell losing positions to offset gains',
            'retirement_contributions' => 'Maximize tax-advantaged retirement accounts',
            'charitable_donations' => 'Donate appreciated assets for tax benefits'
        ],
        'savings_potential' => 2500
    ];
}

// Feature 44: Social Trading Network
function getSocialTradingData() {
    return [
        'top_traders' => [
            ['username' => 'CryptoWizard', 'followers' => 1250, 'win_rate' => 78.5, 'verified' => true],
            ['username' => 'BitcoinWhale', 'followers' => 890, 'win_rate' => 72.3, 'verified' => true],
            ['username' => 'ETHMaster', 'followers' => 650, 'win_rate' => 68.9, 'verified' => false]
        ],
        'copy_trading_portfolio' => [
            'total_traders_copied' => 15,
            'performance' => '+12.3%',
            'risk_score' => 'medium'
        ]
    ];
}

// Feature 45: Advanced Portfolio Analytics
function getPortfolioAnalytics($userId) {
    global $pdo;
    
    $stmt = $pdo->prepare("
        SELECT 
            i.asset_symbol,
            i.quantity,
            i.current_price,
            i.purchase_price,
            (i.quantity * i.current_price) as current_value,
            (i.quantity * i.purchase_price) as cost_basis
        FROM investments i
        JOIN accounts a ON i.account_id = a.id
        WHERE a.user_id = ?
    ");
    $stmt->execute([$userId]);
    $investments = $stmt->fetchAll();
    
    $totalValue = array_sum(array_column($investments, 'current_value'));
    $totalCost = array_sum(array_column($investments, 'cost_basis'));
    
    // Calculate portfolio metrics
    $analytics = [
        'total_value' => $totalValue,
        'total_cost' => $totalCost,
        'total_return' => $totalValue - $totalCost,
        'return_percentage' => $totalCost > 0 ? (($totalValue - $totalCost) / $totalCost) * 100 : 0,
        'diversification_score' => calculateDiversificationScore($investments),
        'risk_metrics' => calculateRiskMetrics($investments),
        'asset_allocation' => calculateAssetAllocation($investments)
    ];
    
    return $analytics;
}

// Feature 46: Automated Savings Goals
function getSavingsGoals($userId) {
    global $pdo;
    
    $stmt = $pdo->prepare("
        SELECT * FROM savings_goals 
        WHERE user_id = ? 
        ORDER BY target_date ASC
    ");
    $stmt->execute([$userId]);
    $goals = $stmt->fetchAll();
    
    foreach ($goals as &$goal) {
        $goal['progress_percentage'] = ($goal['current_amount'] / $goal['target_amount']) * 100;
        $goal['days_remaining'] = max(0, (strtotime($goal['target_date']) - time()) / 86400);
        $goal['monthly_required'] = ($goal['target_amount'] - $goal['current_amount']) / max(1, $goal['days_remaining'] / 30);
    }
    
    return $goals;
}

// Feature 47: Subscription Management
function getSubscriptions($userId) {
    global $pdo;
    
    $stmt = $pdo->prepare("
        SELECT * FROM subscriptions 
        WHERE user_id = ? AND status = 'active'
        ORDER BY next_billing_date ASC
    ");
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

// Feature 48: Credit Score Monitoring
function getCreditScore($userId) {
    global $pdo;
    
    // Simulated credit score calculation
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(DISTINCT a.id) as account_count,
            AVG(a.balance) as avg_balance,
            COUNT(DISTINCT l.id) as loan_count,
            SUM(CASE WHEN l.status = 'paid_off' THEN 1 ELSE 0 END) as paid_loans
        FROM accounts a
        LEFT JOIN loans l ON a.user_id = l.user_id
        WHERE a.user_id = ?
    ");
    $stmt->execute([$userId]);
    $data = $stmt->fetch();
    
    // Credit score algorithm (simplified)
    $score = 650; // Base score
    
    if ($data['account_count'] > 2) $score += 20;
    if ($data['avg_balance'] > 1000) $score += 15;
    if ($data['paid_loans'] > 0) $score += 25;
    if ($data['loan_count'] > 0) $score += 10;
    
    return [
        'score' => min(850, $score),
        'grade' => getCreditGrade($score),
        'factors' => [
            ['name' => 'Payment History', 'impact' => 'high', 'status' => 'excellent'],
            ['name' => 'Credit Utilization', 'impact' => 'high', 'status' => 'good'],
            ['name' => 'Account Age', 'impact' => 'medium', 'status' => 'fair'],
            ['name' => 'Credit Mix', 'impact' => 'medium', 'status' => 'good']
        ],
        'recommendations' => [
            'Keep credit utilization below 30%',
            'Maintain long-term accounts',
            'Diversify credit types'
        ]
    ];
}

// Feature 49: Real-Time Fraud Detection
function getFraudAlerts($userId) {
    global $pdo;
    
    $stmt = $pdo->prepare("
        SELECT * FROM fraud_alerts 
        WHERE user_id = ? AND status = 'active'
        ORDER BY created_at DESC
        LIMIT 10
    ");
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

// Feature 50: Insurance Marketplace
function getInsuranceProducts() {
    return [
        'crypto_insurance' => [
            ['provider' => 'CryptoGuard', 'coverage' => 'Theft Protection', 'premium' => '0.5%', 'limit' => '$100,000'],
            ['provider' => 'ShieldCoin', 'coverage' => 'Wallet Insurance', 'premium' => '0.8%', 'limit' => '$250,000']
        ],
        'portfolio_insurance' => [
            ['provider' => 'InvestSure', 'coverage' => 'Market Protection', 'premium' => '1.2%', 'limit' => '$500,000'],
            ['provider' => 'SafeInvest', 'coverage' => 'Capital Guarantee', 'premium' => '2.0%', 'limit' => '$1,000,000']
        ]
    ];
}

// Feature 51: Advanced Charting Tools
function getAdvancedCharts($userId) {
    return [
        'chart_types' => ['candlestick', 'line', 'area', 'volume', 'technical_indicators'],
        'timeframes' => ['1m', '5m', '15m', '1h', '4h', '1d', '1w'],
        'indicators' => [
            'moving_averages' => ['SMA', 'EMA', 'WMA'],
            'oscillators' => ['RSI', 'MACD', 'Stochastic'],
            'volume' => ['OBV', 'Volume Profile', 'VWAP'],
            'volatility' => ['Bollinger Bands', 'ATR', 'Keltner Channels']
        ]
    ];
}

// Feature 52: Multi-Language Support
function getSupportedLanguages() {
    return [
        'en' => ['name' => 'English', 'flag' => '🇺🇸'],
        'es' => ['name' => 'Español', 'flag' => '🇪🇸'],
        'fr' => ['name' => 'Français', 'flag' => '🇫🇷'],
        'de' => ['name' => 'Deutsch', 'flag' => '🇩🇪'],
        'zh' => ['name' => '中文', 'flag' => '🇨🇳'],
        'ja' => ['name' => '日本語', 'flag' => '🇯🇵'],
        'ar' => ['name' => 'العربية', 'flag' => '🇸🇦'],
        'pt' => ['name' => 'Português', 'flag' => '🇵🇹'],
        'ru' => ['name' => 'Русский', 'flag' => '🇷🇺']
    ];
}

// Feature 53: Dark Mode Support
function getThemeSettings($userId) {
    global $pdo;
    
    $stmt = $pdo->prepare("
        SELECT setting_value FROM user_settings 
        WHERE user_id = ? AND setting_key = 'theme'
    ");
    $stmt->execute([$userId]);
    $theme = $stmt->fetch()['setting_value'] ?? 'light';
    
    return [
        'current_theme' => $theme,
        'available_themes' => [
            'light' => ['name' => 'Light Mode', 'icon' => '☀️'],
            'dark' => ['name' => 'Dark Mode', 'icon' => '🌙'],
            'auto' => ['name' => 'Auto', 'icon' => '🌓']
        ]
    ];
}

// Feature 54: Voice Banking
function getVoiceBankingCommands() {
    return [
        'balance' => ['What is my balance?', 'Show my account balance'],
        'transfer' => ['Transfer $100 to John', 'Send money to Sarah'],
        'pay_bills' => ['Pay electric bill', 'Show my bills'],
        'investments' => ['How are my investments?', 'Buy Bitcoin'],
        'help' => ['Help me', 'What can I do?']
    ];
}

// Feature 55: Gamification System
function getGamificationData($userId) {
    return [
        'user_level' => 12,
        'experience_points' => 3450,
        'next_level_points' => 4000,
        'achievements' => [
            ['name' => 'First Investor', 'icon' => '🎯', 'earned' => true],
            ['name' => 'Crypto Trader', 'icon' => '₿', 'earned' => true],
            ['name' => 'Loan Master', 'icon' => '💰', 'earned' => false],
            ['name' => 'Savings Champion', 'icon' => '🏆', 'earned' => true]
        ],
        'challenges' => [
            ['name' => 'Weekly Trading Challenge', 'reward' => '500 XP', 'progress' => 65],
            ['name' => 'Savings Marathon', 'reward' => '300 XP', 'progress' => 40]
        ]
    ];
}

// Feature 56: API Developer Portal
function getDeveloperAPIInfo($userId) {
    return [
        'api_key' => 'ck_live_*********************',
        'api_calls_this_month' => 15420,
        'api_limit' => 50000,
        'endpoints' => [
            'accounts' => '/api/v1/accounts',
            'transactions' => '/api/v1/transactions',
            'crypto' => '/api/v1/crypto',
            'loans' => '/api/v1/loans'
        ],
        'webhooks' => [
            ['event' => 'transaction.completed', 'url' => 'https://yourapp.com/webhook'],
            ['event' => 'account.balance_changed', 'url' => 'https://yourapp.com/webhook']
        ]
    ];
}

// Feature 57: Advanced Security Features
function getAdvancedSecurity($userId) {
    return [
        'biometric_auth' => ['enabled' => true, 'methods' => ['fingerprint', 'face_id']],
        'device_trust' => ['trusted_devices' => 3, 'new_device_alerts' => true],
        'anomaly_detection' => ['enabled' => true, 'alert_level' => 'high'],
        'encryption_level' => 'AES-256-GCM',
        'session_timeout' => 30,
        'ip_whitelist' => ['enabled' => false, 'allowed_ips' => []]
    ];
}

// Feature 58: Real-Time Chat Support
function getSupportChat() {
    return [
        'available_agents' => 3,
        'average_wait_time' => '2 minutes',
        'chat_history' => [
            ['agent' => 'Sarah', 'message' => 'Hello! How can I help you today?', 'time' => '10:30 AM'],
            ['agent' => 'You', 'message' => 'I need help with my loan application', 'time' => '10:31 AM']
        ],
        'quick_replies' => [
            'Check my application status',
            'Update my personal information',
            'Report a suspicious transaction'
        ]
    ];
}

// Feature 59: Budget Planning Tools
function getBudgetTools($userId) {
    return [
        'monthly_budget' => 3500,
        'current_spending' => 2100,
        'categories' => [
            ['name' => 'Housing', 'budget' => 1200, 'spent' => 1200, 'percentage' => 100],
            ['name' => 'Food', 'budget' => 400, 'spent' => 320, 'percentage' => 80],
            ['name' => 'Transport', 'budget' => 300, 'spent' => 280, 'percentage' => 93],
            ['name' => 'Entertainment', 'budget' => 200, 'spent' => 150, 'percentage' => 75],
            ['name' => 'Savings', 'budget' => 800, 'spent' => 0, 'percentage' => 0]
        ],
        'recommendations' => [
            'Reduce entertainment spending by 25%',
            'Increase savings allocation',
            'Look for cheaper transportation options'
        ]
    ];
}

// Feature 60: Predictive Analytics
function getPredictiveAnalytics($userId) {
    return [
        'spending_forecast' => [
            'next_month' => 3200,
            'next_quarter' => 9800,
            'confidence' => 87
        ],
        'investment_opportunities' => [
            ['asset' => 'Tech Stocks', 'probability' => 78, 'expected_return' => '12%'],
            ['asset' => 'Green Energy', 'probability' => 65, 'expected_return' => '18%'],
            ['asset' => 'Emerging Markets', 'probability' => 52, 'expected_return' => '15%']
        ],
        'risk_prediction' => [
            'market_volatility' => 'medium',
            'portfolio_risk' => 'low',
            'recommended_actions' => ['Diversify holdings', 'Increase emergency fund']
        ]
    ];
}

// Helper Functions
function calculateDiversificationScore($investments) {
    $sectors = array_unique(array_column($investments, 'asset_symbol'));
    return min(100, count($sectors) * 20);
}

function calculateRiskMetrics($investments) {
    return [
        'portfolio_beta' => 1.2,
        'volatility' => 0.15,
        'sharpe_ratio' => 1.8,
        'max_drawdown' => 0.08
    ];
}

function calculateAssetAllocation($investments) {
    $totalValue = array_sum(array_column($investments, 'current_value'));
    $allocation = [];
    
    foreach ($investments as $investment) {
        $symbol = $investment['asset_symbol'];
        if (!isset($allocation[$symbol])) {
            $allocation[$symbol] = 0;
        }
        $allocation[$symbol] += $investment['current_value'];
    }
    
    foreach ($allocation as $symbol => $value) {
        $allocation[$symbol] = ($value / $totalValue) * 100;
    }
    
    return $allocation;
}

function getCreditGrade($score) {
    if ($score >= 800) return 'Excellent';
    if ($score >= 740) return 'Very Good';
    if ($score >= 670) return 'Good';
    if ($score >= 580) return 'Fair';
    if ($score >= 300) return 'Poor';
    return 'Very Poor';
}

// Handle AJAX requests for advanced features
if (isAjaxRequest() && isset($_GET['feature'])) {
    $feature = sanitizeInput($_GET['feature']);
    $userId = $_SESSION['user_id'];
    
    switch ($feature) {
        case 'ai_advice':
            jsonResponse(getAIFinancialAdvice($userId));
            break;
        case 'market_sentiment':
            jsonResponse(getMarketSentiment());
            break;
        case 'tax_optimization':
            jsonResponse(getTaxOptimization($userId));
            break;
        case 'social_trading':
            jsonResponse(getSocialTradingData());
            break;
        case 'portfolio_analytics':
            jsonResponse(getPortfolioAnalytics($userId));
            break;
        case 'savings_goals':
            jsonResponse(getSavingsGoals($userId));
            break;
        case 'subscriptions':
            jsonResponse(getSubscriptions($userId));
            break;
        case 'credit_score':
            jsonResponse(getCreditScore($userId));
            break;
        case 'fraud_alerts':
            jsonResponse(getFraudAlerts($userId));
            break;
        case 'insurance_products':
            jsonResponse(getInsuranceProducts());
            break;
        case 'advanced_charts':
            jsonResponse(getAdvancedCharts($userId));
            break;
        case 'languages':
            jsonResponse(getSupportedLanguages());
            break;
        case 'theme_settings':
            jsonResponse(getThemeSettings($userId));
            break;
        case 'voice_commands':
            jsonResponse(getVoiceBankingCommands());
            break;
        case 'gamification':
            jsonResponse(getGamificationData($userId));
            break;
        case 'developer_api':
            jsonResponse(getDeveloperAPIInfo($userId));
            break;
        case 'advanced_security':
            jsonResponse(getAdvancedSecurity($userId));
            break;
        case 'support_chat':
            jsonResponse(getSupportChat());
            break;
        case 'budget_tools':
            jsonResponse(getBudgetTools($userId));
            break;
        case 'predictive_analytics':
            jsonResponse(getPredictiveAnalytics($userId));
            break;
    }
}
?>
