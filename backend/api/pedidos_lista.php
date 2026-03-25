<?php
session_start();
require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

if (!isset($_SESSION['usuario_id'])) {
    echo json_encode(['success' => false, 'message' => 'Usuario no autenticado']);
    exit;
}

$database = new Database();
$conn = $database->getConnection();

if (!$conn) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error de conexión con la base de datos']);
    exit();
}

$action = $_GET['action'] ?? $_POST['action'] ?? 'obtener_pedidos';

try {
    if ($action === 'obtener_pedidos') {
        $stmt = $conn->prepare("SELECT id, numero_pedido, total, estado, created_at FROM pedidos WHERE id_cliente = ? ORDER BY created_at DESC");
        $stmt->execute([$_SESSION['usuario_id']]);
        $pedidos = $stmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode(['success' => true, 'data' => ['pedidos' => $pedidos]]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Acción no válida']);
    }
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}