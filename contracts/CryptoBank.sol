// SPDX-License-Identifier: MIT
pragma solidity ^0.8.19;

import "@openzeppelin/contracts/token/ERC20/IERC20.sol";
import "@openzeppelin/contracts/access/Ownable.sol";
import "@openzeppelin/contracts/security/ReentrancyGuard.sol";
import "@openzeppelin/contracts/security/Pausable.sol";
import "@openzeppelin/contracts/utils/math/SafeMath.sol";

/**
 * @title CryptoBank
 * @dev A comprehensive crypto banking smart contract
 * @author CryptoBank Team
 */
contract CryptoBank is Ownable, ReentrancyGuard, Pausable {
    using SafeMath for uint256;
    
    // Events
    event Deposit(address indexed user, address indexed token, uint256 amount, uint256 timestamp);
    event Withdrawal(address indexed user, address indexed token, uint256 amount, uint256 timestamp);
    event Transfer(address indexed from, address indexed to, address indexed token, uint256 amount, uint256 timestamp);
    event LoanCreated(address indexed borrower, uint256 loanId, uint256 amount, uint256 interestRate, uint256 duration);
    event LoanRepaid(address indexed borrower, uint256 loanId, uint256 amount);
    event StakingStarted(address indexed user, uint256 amount, uint256 duration, uint256 apy);
    event StakingEnded(address indexed user, uint256 principal, uint256 rewards);
    event AccountCreated(address indexed user, string accountType, uint256 timestamp);
    event Transaction(address indexed from, address indexed to, uint256 amount, string transactionType, uint256 timestamp);
    
    // Structs
    struct Account {
        address owner;
        string accountType;
        uint256 balance;
        uint256 frozenBalance;
        bool isActive;
        uint256 createdAt;
        uint256 lastUpdated;
    }
    
    struct Loan {
        address borrower;
        uint256 principal;
        uint256 interestRate;
        uint256 duration;
        uint256 startTime;
        uint256 endTime;
        uint256 amountRepaid;
        bool isActive;
        address collateralToken;
        uint256 collateralAmount;
    }
    
    struct StakingPosition {
        address user;
        uint256 amount;
        uint256 startTime;
        uint256 duration;
        uint256 apy;
        bool isActive;
        uint256 rewardsEarned;
    }
    
    struct TransactionRecord {
        address from;
        address to;
        uint256 amount;
        address token;
        string transactionType;
        uint256 timestamp;
        string description;
    }
    
    // State variables
    mapping(address => Account) public accounts;
    mapping(address => mapping(address => uint256)) public tokenBalances;
    mapping(uint256 => Loan) public loans;
    mapping(address => uint256[]) public userLoans;
    mapping(uint256 => StakingPosition) public stakingPositions;
    mapping(address => uint256[]) public userStakingPositions;
    mapping(address => bool) public supportedTokens;
    mapping(address => string) public tokenSymbols;
    
    uint256 public nextLoanId = 1;
    uint256 public nextStakingId = 1;
    uint256 public nextTransactionId = 1;
    uint256 public totalDeposits;
    uint256 public totalLoans;
    uint256 public totalStaked;
    
    // Constants
    uint256 public constant MAX_LOAN_AMOUNT = 1000 ether;
    uint256 public constant MIN_STAKE_AMOUNT = 0.1 ether;
    uint256 public constant DEFAULT_APY = 500; // 5% in basis points
    uint256 public constant LOAN_FEE = 100; // 1% in basis points
    
    // Modifiers
    modifier onlyActiveAccount() {
        require(accounts[msg.sender].isActive, "Account is not active");
        _;
    }
    
    modifier validAddress(address addr) {
        require(addr != address(0), "Invalid address");
        _;
    }
    
    modifier sufficientBalance(address token, uint256 amount) {
        require(tokenBalances[msg.sender][token] >= amount, "Insufficient balance");
        _;
    }
    
    // Constructor
    constructor() {
        // Create owner account
        accounts[msg.sender] = Account({
            owner: msg.sender,
            accountType: "admin",
            balance: 0,
            frozenBalance: 0,
            isActive: true,
            createdAt: block.timestamp,
            lastUpdated: block.timestamp
        });
    }
    
    // Account Management Functions
    
    /**
     * @dev Create a new account
     */
    function createAccount(string memory _accountType) external {
        require(accounts[msg.sender].owner == address(0), "Account already exists");
        
        accounts[msg.sender] = Account({
            owner: msg.sender,
            accountType: _accountType,
            balance: 0,
            frozenBalance: 0,
            isActive: true,
            createdAt: block.timestamp,
            lastUpdated: block.timestamp
        });
        
        emit AccountCreated(msg.sender, _accountType, block.timestamp);
    }
    
    /**
     * @dev Update account status
     */
    function updateAccountStatus(address _user, bool _isActive) external onlyOwner {
        require(accounts[_user].owner != address(0), "Account does not exist");
        accounts[_user].isActive = _isActive;
        accounts[_user].lastUpdated = block.timestamp;
    }
    
    // Token Management Functions
    
    /**
     * @dev Add supported token
     */
    function addSupportedToken(address _token, string memory _symbol) external onlyOwner {
        supportedTokens[_token] = true;
        tokenSymbols[_token] = _symbol;
    }
    
    /**
     * @dev Remove supported token
     */
    function removeSupportedToken(address _token) external onlyOwner {
        supportedTokens[_token] = false;
    }
    
    // Deposit and Withdrawal Functions
    
    /**
     * @dev Deposit ETH
     */
    function depositETH() external payable nonReentrant whenNotPaused onlyActiveAccount {
        require(msg.value > 0, "Amount must be greater than 0");
        
        accounts[msg.sender].balance = accounts[msg.sender].balance.add(msg.value);
        totalDeposits = totalDeposits.add(msg.value);
        accounts[msg.sender].lastUpdated = block.timestamp;
        
        emit Deposit(msg.sender, address(0), msg.value, block.timestamp);
        emit Transaction(msg.sender, address(this), msg.value, "deposit", block.timestamp, "ETH deposit");
    }
    
    /**
     * @dev Deposit ERC20 tokens
     */
    function depositToken(address _token, uint256 _amount) external nonReentrant whenNotPaused onlyActiveAccount {
        require(supportedTokens[_token], "Token not supported");
        require(_amount > 0, "Amount must be greater than 0");
        
        IERC20 token = IERC20(_token);
        require(token.transferFrom(msg.sender, address(this), _amount), "Transfer failed");
        
        tokenBalances[msg.sender][_token] = tokenBalances[msg.sender][_token].add(_amount);
        totalDeposits = totalDeposits.add(_amount);
        accounts[msg.sender].lastUpdated = block.timestamp;
        
        emit Deposit(msg.sender, _token, _amount, block.timestamp);
        emit Transaction(msg.sender, address(this), _amount, "token_deposit", block.timestamp, tokenSymbols[_token]);
    }
    
    /**
     * @dev Withdraw ETH
     */
    function withdrawETH(uint256 _amount) external nonReentrant whenNotPaused onlyActiveAccount {
        require(_amount > 0, "Amount must be greater than 0");
        require(accounts[msg.sender].balance >= _amount, "Insufficient ETH balance");
        
        accounts[msg.sender].balance = accounts[msg.sender].balance.sub(_amount);
        totalDeposits = totalDeposits.sub(_amount);
        accounts[msg.sender].lastUpdated = block.timestamp;
        
        payable(msg.sender).transfer(_amount);
        
        emit Withdrawal(msg.sender, address(0), _amount, block.timestamp);
        emit Transaction(address(this), msg.sender, _amount, "withdrawal", block.timestamp, "ETH withdrawal");
    }
    
    /**
     * @dev Withdraw ERC20 tokens
     */
    function withdrawToken(address _token, uint256 _amount) external nonReentrant whenNotPaused onlyActiveAccount {
        require(supportedTokens[_token], "Token not supported");
        require(_amount > 0, "Amount must be greater than 0");
        require(tokenBalances[msg.sender][_token] >= _amount, "Insufficient token balance");
        
        tokenBalances[msg.sender][_token] = tokenBalances[msg.sender][_token].sub(_amount);
        totalDeposits = totalDeposits.sub(_amount);
        accounts[msg.sender].lastUpdated = block.timestamp;
        
        IERC20 token = IERC20(_token);
        require(token.transfer(msg.sender, _amount), "Transfer failed");
        
        emit Withdrawal(msg.sender, _token, _amount, block.timestamp);
        emit Transaction(address(this), msg.sender, _amount, "token_withdrawal", block.timestamp, tokenSymbols[_token]);
    }
    
    // Transfer Functions
    
    /**
     * @dev Transfer ETH to another user
     */
    function transferETH(address _to, uint256 _amount) external nonReentrant whenNotPaused onlyActiveAccount validAddress(_to) {
        require(_amount > 0, "Amount must be greater than 0");
        require(accounts[msg.sender].balance >= _amount, "Insufficient ETH balance");
        require(accounts[_to].isActive, "Recipient account not active");
        
        accounts[msg.sender].balance = accounts[msg.sender].balance.sub(_amount);
        accounts[_to].balance = accounts[_to].balance.add(_amount);
        accounts[msg.sender].lastUpdated = block.timestamp;
        accounts[_to].lastUpdated = block.timestamp;
        
        emit Transfer(msg.sender, _to, address(0), _amount, block.timestamp);
        emit Transaction(msg.sender, _to, _amount, "transfer", block.timestamp, "ETH transfer");
    }
    
    /**
     * @dev Transfer ERC20 tokens to another user
     */
    function transferToken(address _token, address _to, uint256 _amount) external nonReentrant whenNotPaused onlyActiveAccount validAddress(_to) {
        require(supportedTokens[_token], "Token not supported");
        require(_amount > 0, "Amount must be greater than 0");
        require(tokenBalances[msg.sender][_token] >= _amount, "Insufficient token balance");
        require(accounts[_to].isActive, "Recipient account not active");
        
        tokenBalances[msg.sender][_token] = tokenBalances[msg.sender][_token].sub(_amount);
        tokenBalances[_to][_token] = tokenBalances[_to][_token].add(_amount);
        accounts[msg.sender].lastUpdated = block.timestamp;
        accounts[_to].lastUpdated = block.timestamp;
        
        emit Transfer(msg.sender, _to, _token, _amount, block.timestamp);
        emit Transaction(msg.sender, _to, _amount, "token_transfer", block.timestamp, tokenSymbols[_token]);
    }
    
    // Loan Functions
    
    /**
     * @dev Create a loan
     */
    function createLoan(uint256 _amount, uint256 _interestRate, uint256 _duration) external nonReentrant whenNotPaused onlyActiveAccount {
        require(_amount > 0 && _amount <= MAX_LOAN_AMOUNT, "Invalid loan amount");
        require(_interestRate > 0 && _interestRate <= 2000, "Invalid interest rate"); // Max 20%
        require(_duration > 0, "Invalid duration");
        
        uint256 loanId = nextLoanId++;
        uint256 fee = _amount.mul(LOAN_FEE).div(10000);
        uint256 totalAmount = _amount.add(fee);
        
        require(address(this).balance >= totalAmount, "Insufficient liquidity");
        
        loans[loanId] = Loan({
            borrower: msg.sender,
            principal: _amount,
            interestRate: _interestRate,
            duration: _duration,
            startTime: block.timestamp,
            endTime: block.timestamp.add(_duration),
            amountRepaid: 0,
            isActive: true,
            collateralToken: address(0),
            collateralAmount: 0
        });
        
        userLoans[msg.sender].push(loanId);
        totalLoans = totalLoans.add(_amount);
        
        // Transfer loan amount to borrower
        accounts[msg.sender].balance = accounts[msg.sender].balance.add(_amount);
        
        emit LoanCreated(msg.sender, loanId, _amount, _interestRate, _duration);
        emit Transaction(address(this), msg.sender, _amount, "loan_disbursement", block.timestamp, "Loan disbursement");
    }
    
    /**
     * @dev Repay a loan
     */
    function repayLoan(uint256 _loanId, uint256 _amount) external nonReentrant whenNotPaused onlyActiveAccount {
        require(loans[_loanId].isActive, "Loan not active");
        require(loans[_loanId].borrower == msg.sender, "Not loan borrower");
        require(_amount > 0, "Amount must be greater than 0");
        
        Loan storage loan = loans[_loanId];
        uint256 interest = calculateInterest(_loanId);
        uint256 totalOwed = loan.principal.add(interest);
        uint256 remaining = totalOwed.sub(loan.amountRepaid);
        
        require(_amount <= remaining, "Amount exceeds remaining balance");
        require(accounts[msg.sender].balance >= _amount, "Insufficient balance");
        
        accounts[msg.sender].balance = accounts[msg.sender].balance.sub(_amount);
        loan.amountRepaid = loan.amountRepaid.add(_amount);
        
        if (loan.amountRepaid >= totalOwed) {
            loan.isActive = false;
            totalLoans = totalLoans.sub(loan.principal);
        }
        
        emit LoanRepaid(msg.sender, _loanId, _amount);
        emit Transaction(msg.sender, address(this), _amount, "loan_repayment", block.timestamp, "Loan repayment");
    }
    
    /**
     * @dev Calculate loan interest
     */
    function calculateInterest(uint256 _loanId) public view returns (uint256) {
        Loan memory loan = loans[_loanId];
        if (!loan.isActive) return 0;
        
        uint256 timeElapsed = block.timestamp > loan.endTime ? loan.endTime.sub(loan.startTime) : block.timestamp.sub(loan.startTime);
        uint256 interest = loan.principal.mul(loan.interestRate).mul(timeElapsed).div(10000).div(365 days);
        
        return interest;
    }
    
    // Staking Functions
    
    /**
     * @dev Start staking
     */
    function startStaking(uint256 _amount, uint256 _duration, uint256 _apy) external nonReentrant whenNotPaused onlyActiveAccount {
        require(_amount >= MIN_STAKE_AMOUNT, "Amount below minimum stake");
        require(_duration > 0, "Invalid duration");
        require(_apy > 0 && _apy <= 2000, "Invalid APY"); // Max 20%
        require(accounts[msg.sender].balance >= _amount, "Insufficient balance");
        
        uint256 stakingId = nextStakingId++;
        
        stakingPositions[stakingId] = StakingPosition({
            user: msg.sender,
            amount: _amount,
            startTime: block.timestamp,
            duration: _duration,
            apy: _apy,
            isActive: true,
            rewardsEarned: 0
        });
        
        userStakingPositions[msg.sender].push(stakingId);
        totalStaked = totalStaked.add(_amount);
        
        // Freeze staked amount
        accounts[msg.sender].frozenBalance = accounts[msg.sender].frozenBalance.add(_amount);
        accounts[msg.sender].balance = accounts[msg.sender].balance.sub(_amount);
        
        emit StakingStarted(msg.sender, _amount, _duration, _apy);
        emit Transaction(msg.sender, address(this), _amount, "staking_start", block.timestamp, "Staking started");
    }
    
    /**
     * @dev End staking and claim rewards
     */
    function endStaking(uint256 _stakingId) external nonReentrant whenNotPaused onlyActiveAccount {
        StakingPosition storage position = stakingPositions[_stakingId];
        require(position.isActive, "Staking position not active");
        require(position.user == msg.sender, "Not staking owner");
        require(block.timestamp >= position.startTime.add(position.duration), "Staking period not completed");
        
        uint256 rewards = calculateStakingRewards(_stakingId);
        uint256 totalAmount = position.amount.add(rewards);
        
        position.isActive = false;
        position.rewardsEarned = rewards;
        totalStaked = totalStaked.sub(position.amount);
        
        // Unfreeze and return staked amount plus rewards
        accounts[msg.sender].frozenBalance = accounts[msg.sender].frozenBalance.sub(position.amount);
        accounts[msg.sender].balance = accounts[msg.sender].balance.add(totalAmount);
        
        emit StakingEnded(msg.sender, position.amount, rewards);
        emit Transaction(address(this), msg.sender, totalAmount, "staking_end", block.timestamp, "Staking ended with rewards");
    }
    
    /**
     * @dev Calculate staking rewards
     */
    function calculateStakingRewards(uint256 _stakingId) public view returns (uint256) {
        StakingPosition memory position = stakingPositions[_stakingId];
        if (!position.isActive) return position.rewardsEarned;
        
        uint256 stakingPeriod = block.timestamp > position.startTime.add(position.duration) ? 
                               position.duration : 
                               block.timestamp.sub(position.startTime);
        
        uint256 rewards = position.amount.mul(position.apy).mul(stakingPeriod).div(10000).div(365 days);
        
        return rewards;
    }
    
    // Utility Functions
    
    /**
     * @dev Get account balance
     */
    function getAccountBalance(address _user) external view returns (uint256) {
        return accounts[_user].balance;
    }
    
    /**
     * @dev Get token balance
     */
    function getTokenBalance(address _user, address _token) external view returns (uint256) {
        return tokenBalances[_user][_token];
    }
    
    /**
     * @dev Get user loans
     */
    function getUserLoans(address _user) external view returns (uint256[] memory) {
        return userLoans[_user];
    }
    
    /**
     * @dev Get user staking positions
     */
    function getUserStakingPositions(address _user) external view returns (uint256[] memory) {
        return userStakingPositions[_user];
    }
    
    /**
     * @dev Emergency pause
     */
    function emergencyPause() external onlyOwner {
        _pause();
    }
    
    /**
     * @dev Emergency unpause
     */
    function emergencyUnpause() external onlyOwner {
        _unpause();
    }
    
    /**
     * @dev Emergency withdraw
     */
    function emergencyWithdraw(address _token, uint256 _amount) external onlyOwner {
        if (_token == address(0)) {
            payable(owner()).transfer(_amount);
        } else {
            IERC20(_token).transfer(owner(), _amount);
        }
    }
    
    // Fallback function to receive ETH
    receive() external payable {
        depositETH();
    }
}
