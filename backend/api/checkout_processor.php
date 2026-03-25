<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200);
    exit();
}

session_start();
require_once '../config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Método no permitido']);
    exit();
}

$database = new Database();
$conn = $database->getConnection();

if (!$conn) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error de conexión con la base de datos']);
    exit();
}

$action = $_POST['action'] ?? '';

if ($action === 'procesar_pedido') {
    try {
        $cliente_id = $_SESSION['usuario_id'] ?? null;
        
        // Obtener carrito
        $stmt = $conn->prepare("
            SELECT cc.*, p.nombre, p.precio as precio_base
            FROM carrito_compras cc
            JOIN productos p ON cc.id_producto = p.id
            WHERE (cc.id_cliente = ? OR (cc.id_cliente IS NULL AND cc.session_id = ?))
        ");
        $stmt->execute([$cliente_id, session_id()]);
        $carrito_items = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        if (empty($carrito_items)) {
            throw new Exception('El carrito está vacío');
        }
        
        $conn->beginTransaction();
        
        // Calcular total
        $total = 0;
        foreach ($carrito_items as $item) {
            $total += $item['precio_unitario'] * $item['cantidad'];
        }
        $costo_envio = floatval($_POST['costo_envio'] ?? ($total >= 500 ? 0 : 80));
        $total_final = $total + $costo_envio;
        
        // Generar número de pedido manual (PHP)
        $stmt = $conn->query("SELECT MAX(id) as max_id FROM pedidos");
        $max_id = $stmt->fetch()['max_id'] ?? 0;
        $numero_pedido = 'BIDA-' . str_pad($max_id + 1, 6, '0', STR_PAD_LEFT);
        
        // Crear pedido
        $stmt = $conn->prepare("
            INSERT INTO pedidos (
                id_cliente, email_contacto, numero_pedido, total, costo_envio, metodo_pago, estado, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, 'confirmado', NOW())
        ");
        $stmt->execute([
            $cliente_id,
            trim($_POST['email'] ?? ''),
            $numero_pedido,
            $total_final,
            $costo_envio,
            $_POST['metodo_pago_usado'] ?? 'transferencia'
        ]);
        
        $pedido_id = $conn->lastInsertId();
        
        // Insertar detalles
        $stmt_detalle = $conn->prepare("
            INSERT INTO pedido_detalles (
                id_pedido, id_producto, cantidad, precio_unitario, subtotal
            ) VALUES (?, ?, ?, ?, ?)
        ");
        
        foreach ($carrito_items as $item) {
            $subtotal = $item['precio_unitario'] * $item['cantidad'];
            $stmt_detalle->execute([
                $pedido_id,
                $item['id_producto'],
                $item['cantidad'],
                $item['precio_unitario'],
                $subtotal
            ]);
            
            // Descontar stock
            $stmt_stock = $conn->prepare("UPDATE productos SET cantidad_etiquetas = cantidad_etiquetas - ? WHERE id = ?");
            $stmt_stock->execute([$item['cantidad'], $item['id_producto']]);
        }
        
        // Limpiar carrito
        $stmt = $conn->prepare("DELETE FROM carrito_compras WHERE (id_cliente = ? OR (id_cliente IS NULL AND session_id = ?))");
        $stmt->execute([$cliente_id, session_id()]);
        
        $conn->commit();
        
        echo json_encode([
            'success' => true,
            'message' => 'Pedido creado exitosamente',
            'data' => [
                'pedido_id' => $pedido_id,
                'numero_pedido' => $numero_pedido,
                'total' => $total_final
            ]
        ]);
        
    } catch (Exception $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        echo json_encode([
            'success' => false,
            'message' => $e->getMessage()
        ]);
    }
    exit();
}