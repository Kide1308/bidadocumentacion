<?php
// backend/api/reset_password.php
require_once '../config/database.php';
$database = new Database();
$conn = $database->getConnection();

$email = 'admin@bida.com';
$new_plain_password = 'admin123';
$new_hash = password_hash($new_plain_password, PASSWORD_DEFAULT);

try {
    $stmt = $conn->prepare("UPDATE administradores SET password = ? WHERE email = ?");
    $stmt->execute([$new_hash, $email]);
    
    echo "<h1>Password Reset</h1>";
    echo "<p>Password for <b>$email</b> has been reset to <b>$new_plain_password</b>.</p>";
    echo "<p>New Hash: $new_hash</p>";
    echo "<p><a href='../../admin/'>Go to Login</a></p>";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
