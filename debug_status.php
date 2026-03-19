<?php
require_once 'dist-modern/includes/db_connect.php';

echo "<h2>Distinct Container Statuses</h2>";
$result = $conn->query("SELECT DISTINCT status FROM containers");
while ($row = $result->fetch_assoc()) {
    print_r($row);
    echo "<br>";
}
?>