<?php
require_once '../includes/db_connect.php';

// Add Fixed Deduction Columns to Employees Table
$sql = "ALTER TABLE `employees` 
        ADD COLUMN `sss_amount` decimal(10,2) DEFAULT 0.00 AFTER `rate`,
        ADD COLUMN `philhealth_amount` decimal(10,2) DEFAULT 0.00 AFTER `sss_amount`,
        ADD COLUMN `pagibig_amount` decimal(10,2) DEFAULT 0.00 AFTER `philhealth_amount`,
        ADD COLUMN `medicard_amount` decimal(10,2) DEFAULT 0.00 AFTER `pagibig_amount`;";

if ($conn->query($sql) === TRUE) {
    echo "Columns added successfully to 'employees' table\n";
} else {
    echo "Error adding columns: " . $conn->error . "\n";
}

$conn->close();
?>