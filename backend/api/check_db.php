<?php
require_once __DIR__ . '/../config/database.php';
$database = new Database();
$conn = $database->getConnection();
$stmt = $conn->query("DESCRIBE productos");
$columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
echo json_encode($columns);
