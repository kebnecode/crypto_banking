-- Crypto Banking Database Schema
-- Complete database structure for crypto internet banking application

CREATE DATABASE IF NOT EXISTS crypto_banking;
USE crypto_banking;

-- Users table
CREATE TABLE users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    username VARCHAR(50) UNIQUE NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    wallet_address VARCHAR(42) UNIQUE,
    phone VARCHAR(20),
    full_name VARCHAR(100),
    date_of_birth DATE,
    address TEXT,
    kyc_status ENUM('pending', 'verified', 'rejected') DEFAULT 'pending',
    kyc_documents JSON,
    two_factor_enabled BOOLEAN DEFAULT FALSE,
    two_factor_secret VARCHAR(32),
    account_status ENUM('active', 'suspended', 'closed') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    last_login TIMESTAMP NULL
);

-- Accounts table
CREATE TABLE accounts (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    account_number VARCHAR(20) UNIQUE NOT NULL,
    account_type ENUM('checking', 'savings', 'investment', 'crypto') NOT NULL,
    currency VARCHAR(10) NOT NULL DEFAULT 'USD',
    balance DECIMAL(20, 8) DEFAULT 0.00000000,
    frozen_balance DECIMAL(20, 8) DEFAULT 0.00000000,
    interest_rate DECIMAL(5, 4) DEFAULT 0.0000,
    status ENUM('active', 'frozen', 'closed') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Cryptocurrencies table
CREATE TABLE cryptocurrencies (
    id INT PRIMARY KEY AUTO_INCREMENT,
    symbol VARCHAR(10) UNIQUE NOT NULL,
    name VARCHAR(50) NOT NULL,
    current_price DECIMAL(20, 8) DEFAULT 0.00000000,
    market_cap DECIMAL(20, 2) DEFAULT 0.00,
    circulating_supply DECIMAL(20, 8) DEFAULT 0.00000000,
    is_active BOOLEAN DEFAULT TRUE,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- User crypto wallets
CREATE TABLE crypto_wallets (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    crypto_id INT NOT NULL,
    wallet_address VARCHAR(42) NOT NULL,
    private_key_encrypted TEXT,
    balance DECIMAL(20, 8) DEFAULT 0.00000000,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (crypto_id) REFERENCES cryptocurrencies(id),
    UNIQUE KEY unique_user_crypto (user_id, crypto_id)
);

-- Transactions table
CREATE TABLE transactions (
    id INT PRIMARY KEY AUTO_INCREMENT,
    from_account_id INT,
    to_account_id INT,
    from_wallet_id INT,
    to_wallet_id INT,
    transaction_type ENUM('deposit', 'withdrawal', 'transfer', 'crypto_buy', 'crypto_sell', 'payment', 'loan_payment', 'interest') NOT NULL,
    amount DECIMAL(20, 8) NOT NULL,
    currency VARCHAR(10) NOT NULL,
    fee DECIMAL(10, 8) DEFAULT 0.00000000,
    description TEXT,
    reference_number VARCHAR(50) UNIQUE,
    status ENUM('pending', 'completed', 'failed', 'cancelled') DEFAULT 'pending',
    blockchain_tx_hash VARCHAR(66),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    completed_at TIMESTAMP NULL,
    FOREIGN KEY (from_account_id) REFERENCES accounts(id),
    FOREIGN KEY (to_account_id) REFERENCES accounts(id),
    FOREIGN KEY (from_wallet_id) REFERENCES crypto_wallets(id),
    FOREIGN KEY (to_wallet_id) REFERENCES crypto_wallets(id)
);

-- Cards table (Debit/Credit Cards)
CREATE TABLE cards (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    account_id INT NOT NULL,
    card_number_encrypted TEXT NOT NULL,
    card_type ENUM('debit', 'credit') NOT NULL,
    card_brand ENUM('visa', 'mastercard', 'amex') NOT NULL,
    expiry_date DATE NOT NULL,
    cvv_encrypted TEXT NOT NULL,
    cardholder_name VARCHAR(100) NOT NULL,
    is_active BOOLEAN DEFAULT TRUE,
    daily_limit DECIMAL(10, 2) DEFAULT 1000.00,
    monthly_limit DECIMAL(20, 2) DEFAULT 10000.00,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    expires_at DATE NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (account_id) REFERENCES accounts(id) ON DELETE CASCADE
);

-- Loans table
CREATE TABLE loans (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    account_id INT NOT NULL,
    loan_type ENUM('personal', 'business', 'mortgage', 'auto', 'crypto_collateralized') NOT NULL,
    principal_amount DECIMAL(20, 2) NOT NULL,
    interest_rate DECIMAL(5, 4) NOT NULL,
    term_months INT NOT NULL,
    monthly_payment DECIMAL(20, 2) NOT NULL,
    remaining_balance DECIMAL(20, 2) NOT NULL,
    collateral_type VARCHAR(50),
    collateral_value DECIMAL(20, 2),
    status ENUM('pending', 'approved', 'active', 'paid_off', 'defaulted') DEFAULT 'pending',
    application_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    approved_date TIMESTAMP NULL,
    due_date DATE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (account_id) REFERENCES accounts(id) ON DELETE CASCADE
);

-- Loan payments table
CREATE TABLE loan_payments (
    id INT PRIMARY KEY AUTO_INCREMENT,
    loan_id INT NOT NULL,
    payment_amount DECIMAL(20, 2) NOT NULL,
    principal_portion DECIMAL(20, 2) NOT NULL,
    interest_portion DECIMAL(20, 2) NOT NULL,
    payment_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (loan_id) REFERENCES loans(id) ON DELETE CASCADE
);

-- Investments table
CREATE TABLE investments (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    account_id INT NOT NULL,
    investment_type ENUM('stocks', 'bonds', 'mutual_funds', 'etf', 'crypto_staking', 'defi') NOT NULL,
    asset_symbol VARCHAR(20) NOT NULL,
    asset_name VARCHAR(100) NOT NULL,
    quantity DECIMAL(20, 8) NOT NULL,
    purchase_price DECIMAL(20, 8) NOT NULL,
    current_price DECIMAL(20, 8) DEFAULT 0.00000000,
    purchase_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_updated TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (account_id) REFERENCES accounts(id) ON DELETE CASCADE
);

-- Bills and payments table
CREATE TABLE bills (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    biller_name VARCHAR(100) NOT NULL,
    bill_type ENUM('utility', 'credit_card', 'loan', 'subscription', 'insurance', 'tax') NOT NULL,
    amount DECIMAL(20, 2) NOT NULL,
    due_date DATE NOT NULL,
    status ENUM('pending', 'paid', 'overdue', 'cancelled') DEFAULT 'pending',
    auto_pay_enabled BOOLEAN DEFAULT FALSE,
    account_id INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (account_id) REFERENCES accounts(id) ON DELETE SET NULL
);

-- Beneficiaries table
CREATE TABLE beneficiaries (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    beneficiary_name VARCHAR(100) NOT NULL,
    account_number VARCHAR(20) NOT NULL,
    bank_name VARCHAR(100),
    bank_code VARCHAR(10),
    relationship VARCHAR(50),
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Notifications table
CREATE TABLE notifications (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    title VARCHAR(200) NOT NULL,
    message TEXT NOT NULL,
    notification_type ENUM('transaction', 'security', 'marketing', 'system', 'loan', 'investment') NOT NULL,
    is_read BOOLEAN DEFAULT FALSE,
    priority ENUM('low', 'medium', 'high', 'urgent') DEFAULT 'medium',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Security logs table
CREATE TABLE security_logs (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT,
    action VARCHAR(100) NOT NULL,
    ip_address VARCHAR(45),
    user_agent TEXT,
    success BOOLEAN NOT NULL,
    details JSON,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);

-- Settings table
CREATE TABLE user_settings (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    setting_key VARCHAR(100) NOT NULL,
    setting_value TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY unique_user_setting (user_id, setting_key)
);

-- Exchange rates table
CREATE TABLE exchange_rates (
    id INT PRIMARY KEY AUTO_INCREMENT,
    from_currency VARCHAR(10) NOT NULL,
    to_currency VARCHAR(10) NOT NULL,
    rate DECIMAL(20, 8) NOT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_rate (from_currency, to_currency)
);

-- Staking pool table
CREATE TABLE staking_pools (
    id INT PRIMARY KEY AUTO_INCREMENT,
    crypto_id INT NOT NULL,
    pool_name VARCHAR(100) NOT NULL,
    apy DECIMAL(8, 4) NOT NULL,
    minimum_stake DECIMAL(20, 8) NOT NULL,
    lockup_period_days INT NOT NULL,
    total_staked DECIMAL(20, 8) DEFAULT 0.00000000,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (crypto_id) REFERENCES cryptocurrencies(id)
);

-- User staking positions
CREATE TABLE user_staking_positions (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    pool_id INT NOT NULL,
    amount_staked DECIMAL(20, 8) NOT NULL,
    rewards_earned DECIMAL(20, 8) DEFAULT 0.00000000,
    start_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    end_date TIMESTAMP NULL,
    status ENUM('active', 'completed', 'withdrawn') DEFAULT 'active',
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (pool_id) REFERENCES staking_pools(id)
);

-- Insert default cryptocurrencies
INSERT INTO cryptocurrencies (symbol, name, current_price) VALUES
('BTC', 'Bitcoin', 45000.00),
('ETH', 'Ethereum', 3000.00),
('USDT', 'Tether', 1.00),
('BNB', 'Binance Coin', 400.00),
('SOL', 'Solana', 120.00),
('ADA', 'Cardano', 0.50),
('XRP', 'Ripple', 0.60),
('DOT', 'Polkadot', 25.00),
('DOGE', 'Dogecoin', 0.08),
('AVAX', 'Avalanche', 35.00);

-- Insert default exchange rates
INSERT INTO exchange_rates (from_currency, to_currency, rate) VALUES
('USD', 'EUR', 0.85),
('USD', 'GBP', 0.73),
('USD', 'JPY', 110.50),
('EUR', 'USD', 1.18),
('GBP', 'USD', 1.37),
('JPY', 'USD', 0.0091);

-- Create indexes for better performance
CREATE INDEX idx_users_email ON users(email);
CREATE INDEX idx_users_wallet ON users(wallet_address);
CREATE INDEX idx_transactions_user ON transactions(from_account_id);
CREATE INDEX idx_transactions_date ON transactions(created_at);
CREATE INDEX idx_crypto_wallets_user ON crypto_wallets(user_id);
CREATE INDEX idx_notifications_user ON notifications(user_id);
CREATE INDEX idx_security_logs_user ON security_logs(user_id);
