<?php
echo "Debug: Starting index.php<br>";
echo "GET parameters: ";
print_r($_GET);
echo "<br>";
echo "Session user_id: ";
echo isset($_SESSION['user_id']) ? $_SESSION['user_id'] : 'Not set';
echo "<br>";

require_once 'config.php';

echo "After config.php load<br>";
echo "Session user_id after config: ";
echo isset($_SESSION['user_id']) ? $_SESSION['user_id'] : 'Not set';
echo "<br>";

// Check if user is trying to access dashboard
if (isset($_GET['page']) && $_GET['page'] === 'dashboard') {
    echo "Accessing dashboard page<br>";
    // Check if user is logged in
    if (!isset($_SESSION['user_id'])) {
        echo "User not logged in, redirecting to login.php<br>";
        header('Location: login.php');
        exit;
    }
    echo "User is logged in, showing dashboard<br>";
} else {
    echo "Showing landing page<br>";
    // Test if landing.php exists and can be included
    if (file_exists('landing.php')) {
        echo "landing.php exists, including it...<br>";
        include 'landing.php';
    } else {
        echo "landing.php does not exist<br>";
    }
}
?>
