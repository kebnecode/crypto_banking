const { ethers } = require("hardhat");

async function main() {
  console.log("Deploying CryptoBank contracts...");
  
  // Get the deployer account
  const [deployer] = await ethers.getSigners();
  console.log("Deploying contracts with the account:", deployer.address);
  console.log("Account balance:", (await deployer.getBalance()).toString());
  
  // Deploy CryptoBank contract
  const CryptoBank = await ethers.getContractFactory("CryptoBank");
  const cryptoBank = await CryptoBank.deploy();
  
  await cryptoBank.deployed();
  
  console.log("CryptoBank deployed to:", cryptoBank.address);
  console.log("Transaction hash:", cryptoBank.deployTransaction.hash);
  
  // Add supported tokens (example with common token addresses)
  console.log("Adding supported tokens...");
  
  // Mainnet addresses (replace with appropriate network addresses)
  const tokens = {
    WETH: "0xC02aaA39b223FE8D0A0e5C4F27eAD9083C756Cc2",
    USDC: "0xA0b86a33E6441b8e8C7C7b0b8e8e8e8e8e8e8e8e",
    USDT: "0xdAC17F958D2ee523a2206206994597C13D831ec7",
    DAI: "0x6B175474E89094C44Da98b954EedeAC495271d0F",
    WBTC: "0x2260FAC5E5542a773Aa44fBCfeDf7C193bc2C599",
    LINK: "0x514910771AF9Ca656af840dff83E8264EcF986CA",
    UNI: "0x1f9840a85d5aF5bf1D1762F925BDADdC4201F984"
  };
  
  // Note: For local testing, you might want to deploy mock ERC20 tokens first
  
  // Save deployment info
  const deploymentInfo = {
    network: hre.network.name,
    CryptoBank: cryptoBank.address,
    deployer: deployer.address,
    deploymentTime: new Date().toISOString(),
    transactionHash: cryptoBank.deployTransaction.hash
  };
  
  // Write deployment info to file
  const fs = require("fs");
  const deploymentDir = "../deployments";
  if (!fs.existsSync(deploymentDir)) {
    fs.mkdirSync(deploymentDir, { recursive: true });
  }
  
  fs.writeFileSync(
    `${deploymentDir}/${hre.network.name}.json`,
    JSON.stringify(deploymentInfo, null, 2)
  );
  
  console.log("Deployment completed successfully!");
  console.log("Deployment info saved to:", `${deploymentDir}/${hre.network.name}.json`);
  
  // Verify contract on Etherscan (if not local network)
  if (hre.network.name !== "hardhat" && hre.network.name !== "localhost") {
    console.log("Waiting for block confirmations...");
    await cryptoBank.deployTransaction.wait(5);
    
    console.log("Verifying contract on Etherscan...");
    try {
      await hre.run("verify:verify", {
        address: cryptoBank.address,
        constructorArguments: []
      });
      console.log("Contract verified successfully!");
    } catch (error) {
      console.log("Contract verification failed:", error.message);
    }
  }
}

main()
  .then(() => process.exit(0))
  .catch((error) => {
    console.error(error);
    process.exit(1);
  });
