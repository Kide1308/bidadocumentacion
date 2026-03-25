<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200);
    exit();
}

require_once '../config/database.php';
$database = new Database();
$conn = $database->getConnection();

if (!$conn) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Error de conexión con la base de datos. Verifica que el servidor MySQL esté activo.'
    ]);
    exit();
}

$id = $_GET['id'] ?? '';
$categoria_filtro = $_GET['categoria'] ?? '';
$busqueda = trim($_GET['buscar'] ?? '');
$orden = $_GET['orden'] ?? 'nombre';
$precio_min = floatval($_GET['precio_min'] ?? 0);
$precio_max = floatval($_GET['precio_max'] ?? 0);
$destacado = intval($_GET['destacado'] ?? 0);

if ($id) {
    $sql = "
        SELECT 
            p.*,
            GROUP_CONCAT(DISTINCT c.nombre SEPARATOR ', ') as categoria_nombre, 
            pi.nombre_archivo as imagen_principal
        FROM productos p
        LEFT JOIN producto_categorias pc ON p.id = pc.producto_id
        LEFT JOIN categorias c ON pc.categoria_id = c.id
        LEFT JOIN producto_imagenes pi ON p.id = pi.producto_id AND pi.es_principal = 1 AND pi.activo = 1
        WHERE p.id = ? AND p.activo = 1
        GROUP BY p.id
    ";
    $stmt = $conn->prepare($sql);
    $stmt->execute([$id]);
    $producto = $stmt->fetch(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true,
        'producto' => $producto
    ]);
    exit();
}

$where_conditions = ['p.activo = 1'];
$params = [];

if ($categoria_filtro) {
    $where_conditions[] = 'EXISTS (SELECT 1 FROM producto_categorias pc WHERE pc.producto_id = p.id AND pc.categoria_id = ?)';
    $params[] = $categoria_filtro;
}
if ($busqueda) {
    $where_conditions[] = '(p.nombre LIKE ? OR p.descripcion LIKE ? OR p.clave_producto LIKE ?)';
    $buscar_param = '%' . $busqueda . '%';
    $params[] = $buscar_param;
    $params[] = $buscar_param;
    $params[] = $buscar_param;
}
if ($precio_min > 0) {
    $where_conditions[] = 'p.precio >= ?';
    $params[] = $precio_min;
}
if ($precio_max > 0) {
    $where_conditions[] = 'p.precio <= ?';
    $params[] = $precio_max;
}
if ($destacado > 0) {
    $where_conditions[] = 'p.es_destacado = 1';
}

$order_sql = 'ORDER BY p.nombre ASC';
switch ($orden) {
    case 'precio_asc': $order_sql = 'ORDER BY p.precio ASC'; break;
    case 'precio_desc': $order_sql = 'ORDER BY p.precio DESC'; break;
    case 'stock_desc': $order_sql = 'ORDER BY p.cantidad_etiquetas DESC'; break;
    case 'destacados': $order_sql = 'ORDER BY p.es_destacado DESC, p.precio ASC'; break;
}

// ── PAGINATION ──
$limit = intval($_GET['limit'] ?? 12);
$page = intval($_GET['page'] ?? 1);
if ($page < 1) $page = 1;
$offset = ($page - 1) * $limit;

$where_sql = implode(' AND ', $where_conditions);

// Get total count for pagination
$count_sql = "SELECT COUNT(DISTINCT p.id) FROM productos p WHERE $where_sql";
$stmt = $conn->prepare($count_sql);
$stmt->execute($params);
$total_count = $stmt->fetchColumn();
$total_pages = ceil($total_count / $limit);

$sql = "
    SELECT 
        p.id, p.clave_producto, p.nombre, p.descripcion, p.precio, 
        p.cantidad_etiquetas, p.es_destacado,
        GROUP_CONCAT(DISTINCT c.nombre SEPARATOR ', ') as categoria_nombre, 
        pi.nombre_archivo as imagen_principal
    FROM productos p
    LEFT JOIN producto_categorias pc ON p.id = pc.producto_id
    LEFT JOIN categorias c ON pc.categoria_id = c.id
    LEFT JOIN producto_imagenes pi ON p.id = pi.producto_id AND pi.es_principal = 1 AND pi.activo = 1
    WHERE $where_sql
    GROUP BY p.id, pi.nombre_archivo
    $order_sql
    LIMIT $limit OFFSET $offset
";

try {
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $productos = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $productos = [];
}

try {
    $stmt = $conn->query("SELECT * FROM categorias WHERE activo = 1 ORDER BY nombre");
    $categorias = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $categorias = [];
}

echo json_encode([
    'success' => true,
    'productos' => $productos,
    'categorias' => $categorias,
    'pagination' => [
        'total_items' => intval($total_count),
        'total_pages' => $total_pages,
        'current_page' => $page,
        'limit' => $limit
    ]
]);

