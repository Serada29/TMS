<?php
require_once 'dist-modern/includes/db_connect.php';

echo "<h2>Gatepass Structure</h2>";
$result = $conn->query("DESCRIBE gatepass");
while ($row = $result->fetch_assoc()) {
    print_r($row);
    echo "<br>";
}

echo "<h2>Containers Structure</h2>";
$result = $conn->query("DESCRIBE containers");
while ($row = $result->fetch_assoc()) {
    print_r($row);
    echo "<br>";
}

echo "<h2>Gatepass Data (Limit 5)</h2>";
$result = $conn->query("SELECT * FROM gatepass LIMIT 5");
while ($row = $result->fetch_assoc()) {
    print_r($row);
    echo "<br>";
}

echo "<h2>Containers Data (Limit 5)</h2>";
$result = $conn->query("SELECT * FROM containers LIMIT 5");
while ($row = $result->fetch_assoc()) {
    print_r($row);
    echo "<br>";
}
?>