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

$order_id = intval($_GET['order_id'] ?? $_POST['order_id'] ?? 0);

if (!$order_id) {
    echo json_encode(['success' => false, 'message' => 'ID del pedido requerido']);
    exit;
}

try {
    $stmt = $conn->prepare("SELECT id, numero_pedido, total, estado, created_at, costo_envio FROM pedidos WHERE id = ? AND id_cliente = ?");
    $stmt->execute([$order_id, $_SESSION['usuario_id']]);
    $pedido = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$pedido) {
        throw new Exception('Pedido no encontrado');
    }

    $stmt = $conn->prepare("
        SELECT pd.*, p.nombre, pi.nombre_archivo as imagen
        FROM pedido_detalles pd
        JOIN productos p ON pd.id_producto = p.id
        LEFT JOIN producto_imagenes pi ON p.id = pi.producto_id AND pi.es_principal = 1 AND pi.activo = 1
        WHERE pd.id_pedido = ?
    ");
    $stmt->execute([$order_id]);
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'data' => [
            'pedido_info' => $pedido,
            'items' => $items
        ]
    ]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}