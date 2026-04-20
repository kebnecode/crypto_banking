<?php
// Simple test to check landing page
echo "Testing landing page directly...<br>";

// Test if landing.php exists
if (file_exists('landing.php')) {
    echo "✓ landing.php exists<br>";
} else {
    echo "✗ landing.php missing<br>";
}

// Try to include landing.php
echo "Including landing.php...<br>";
include 'landing.php';

echo "Test completed.";
?>
