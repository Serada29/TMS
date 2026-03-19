<?php
require_once '../includes/db_connect.php';

if ($conn->query("DESCRIBE employees")) {
    echo "Table exists";
} else {
    echo "Table missing: " . $conn->error;
}
$conn->close();
?>