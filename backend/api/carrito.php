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

$database = new Database();
$pdo = $database->getConnection();

if (!$pdo) {
    die(json_encode(['success' => false, 'message' => 'Error de conexión']));
}

$method = $_SERVER['REQUEST_METHOD'];
$action = $_REQUEST['action'] ?? '';

switch($method) {
    case 'GET':
        handleGet($action);
        break;
    case 'POST':
        handlePost($action, $_POST ?: json_decode(file_get_contents('php://input'), true));
        break;
    default:
        echo json_encode(['success' => false, 'message' => 'Método no permitido']);
}

function handleGet($action) {
    switch($action) {
        case 'cart':
            getCart();
            break;
        case 'count':
            getCartCount();
            break;
        default:
            echo json_encode(['success' => false, 'message' => 'Acción no válida']);
    }
}

function handlePost($action, $data) {
    switch($action) {
        case 'agregar':
        case 'add':
            agregarAlCarrito($data);
            break;
        case 'update':
            updateCartItem($data);
            break;
        case 'remove':
            removeFromCart($data);
            break;
        case 'clear':
            clearCart();
            break;
        default:
            echo json_encode(['success' => false, 'message' => 'Acción no válida']);
    }
}

function getCart() {
    global $pdo;
    $cliente_id = $_SESSION['usuario_id'] ?? null;
    $session_id = session_id();

    try {
        $stmt = $pdo->prepare("
            SELECT c.*, p.nombre, p.precio as precio_base, pi.nombre_archivo as imagen
            FROM carrito_compras c
            JOIN productos p ON c.id_producto = p.id
            LEFT JOIN producto_imagenes pi ON p.id = pi.producto_id AND pi.es_principal = 1 AND pi.activo = 1
            WHERE (c.id_cliente = ? OR (c.id_cliente IS NULL AND c.session_id = ?)) 
        ");
        $stmt->execute([$cliente_id, $session_id]);
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $total_monto = 0;
        $total_items = 0;
        foreach ($items as &$item) {
            $item['precio_unitario'] = floatval($item['precio_unitario']);
            $item['subtotal'] = $item['precio_unitario'] * $item['cantidad'];
            $total_monto += $item['subtotal'];
            $total_items += $item['cantidad'];
        }

        echo json_encode([
            'success' => true,
            'cart' => [
                'items' => $items,
                'total_monto' => $total_monto,
                'total_items' => $total_items
            ]
        ]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

function agregarAlCarrito($data) {
    global $pdo;
    $cliente_id = $_SESSION['usuario_id'] ?? null;
    $id_producto = intval($data['id_producto'] ?? $data['id'] ?? 0);
    $cantidad = intval($data['cantidad'] ?? 1);

    if (!$id_producto) {
        echo json_encode(['success' => false, 'message' => 'ID de producto no válido']);
        return;
    }

    try {
        // Obtener precio base
        $stmt = $pdo->prepare("SELECT precio, nombre FROM productos WHERE id = ? AND activo = 1");
        $stmt->execute([$id_producto]);
        $producto = $stmt->fetch();

        if (!$producto) {
            echo json_encode(['success' => false, 'message' => 'Producto no encontrado']);
            return;
        }

        $precio = floatval($producto['precio']);

        // Verificar si ya existe
        $stmt = $pdo->prepare("SELECT id, cantidad FROM carrito_compras WHERE id_producto = ? AND (id_cliente = ? OR (id_cliente IS NULL AND session_id = ?))");
        $stmt->execute([$id_producto, $cliente_id, session_id()]);
        $existing = $stmt->fetch();

        if ($existing) {
            $stmt = $pdo->prepare("UPDATE carrito_compras SET cantidad = cantidad + ? WHERE id = ?");
            $stmt->execute([$cantidad, $existing['id']]);
        } else {
            $stmt = $pdo->prepare("INSERT INTO carrito_compras (id_cliente, session_id, id_producto, cantidad, precio_unitario, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
            $stmt->execute([$cliente_id, session_id(), $id_producto, $cantidad, $precio]);
        }

        echo json_encode(['success' => true, 'message' => 'Producto agregado']);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

function updateCartItem($data) {
    global $pdo;
    $id = intval($data['item_id'] ?? $data['id'] ?? 0);
    $cantidad = intval($data['cantidad'] ?? 1);

    if (!$id || $cantidad < 1) {
        echo json_encode(['success' => false, 'message' => 'Datos inválidos']);
        return;
    }

    try {
        $stmt = $pdo->prepare("UPDATE carrito_compras SET cantidad = ? WHERE id = ?");
        $stmt->execute([$cantidad, $id]);
        echo json_encode(['success' => true, 'message' => 'Carrito actualizado']);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

function removeFromCart($data) {
    global $pdo;
    $id = intval($data['item_id'] ?? $data['id'] ?? 0);

    if (!$id) {
        echo json_encode(['success' => false, 'message' => 'ID inválido']);
        return;
    }

    try {
        $stmt = $pdo->prepare("DELETE FROM carrito_compras WHERE id = ?");
        $stmt->execute([$id]);
        echo json_encode(['success' => true, 'message' => 'Producto eliminado']);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

function clearCart() {
    global $pdo;
    $cliente_id = $_SESSION['usuario_id'] ?? null;
    try {
        $stmt = $pdo->prepare("DELETE FROM carrito_compras WHERE (id_cliente = ? OR (id_cliente IS NULL AND session_id = ?))");
        $stmt->execute([$cliente_id, session_id()]);
        echo json_encode(['success' => true, 'message' => 'Carrito vaciado']);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}