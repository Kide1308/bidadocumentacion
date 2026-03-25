<?php
// backend/admin/dashboard.php - Dashboard del administrador para BIDA
ob_start(); // Ensure output buffering is on
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$current_page = 'dashboard';
$page_title = 'Dashboard';
require_once 'includes/admin-header.php';
require_once '../backend/config/database.php';

$database = new Database();
$conn = $database->getConnection();

// Lógica de Filtro de Fechas
$rango = $_GET['rango'] ?? 'mes'; // Por defecto muestra el mes actual
$date_filter = "";
$rango_titulo = "Este Mes";

if ($rango === 'hoy') {
    $date_filter = " AND DATE(created_at) = CURDATE() ";
    $rango_titulo = "Hoy";
} elseif ($rango === 'semana') {
    $date_filter = " AND YEARWEEK(created_at, 1) = YEARWEEK(CURDATE(), 1) ";
    $rango_titulo = "Esta Semana";
} elseif ($rango === 'mes') {
    $date_filter = " AND MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE()) ";
    $rango_titulo = "Este Mes";
} elseif ($rango === 'todo') {
    $date_filter = "";
    $rango_titulo = "Histórico Total";
}

// Obtener estadísticas
$stats = [
    'productos' => 0,
    'clientes' => 0,
    'pedidos' => 0,
    'ingresos' => 0,
    'stock_bajo' => 0,
    'pedidos_pendientes' => 0
];

try {
    // Total productos (Absoluto, no se afecta por el filtro de fecha)
    $stmt = $conn->query("SELECT COUNT(*) as total FROM productos WHERE activo = 1");
    $stats['productos'] = $stmt->fetch()['total'];
    
    // Total clientes (Nuevos en el rango)
    $stmt = $conn->query("SELECT COUNT(*) as total FROM clientes WHERE activo = 1 $date_filter");
    $stats['clientes'] = $stmt->fetch()['total'];
    
    // Total pedidos (Solo exitosos en el rango)
    $stmt = $conn->query("SELECT COUNT(*) as total FROM pedidos WHERE activo = 1 AND estado NOT IN ('cancelado', 'devuelto') $date_filter");
    $stats['pedidos'] = $stmt->fetch()['total'];
    
    // Ingresos totales (En el rango)
    $stmt = $conn->query("SELECT COALESCE(SUM(total), 0) as ingresos FROM pedidos WHERE activo = 1 AND estado NOT IN ('cancelado', 'devuelto') $date_filter");
    $stats['ingresos'] = $stmt->fetch()['ingresos'];
    
    // Productos con stock bajo (Absoluto, alerta en tiempo real)
    $stmt = $conn->query("SELECT COUNT(*) as total FROM productos WHERE cantidad_etiquetas < 5 AND activo = 1");
    $stats['stock_bajo'] = $stmt->fetch()['total'];
    
    // Pedidos pendientes (Absoluto, tareas por hacer)
    $stmt = $conn->query("SELECT COUNT(*) as total FROM pedidos WHERE estado IN ('pendiente', 'confirmado', 'procesando') AND activo = 1");
    $stats['pedidos_pendientes'] = $stmt->fetch()['total'];
    
} catch (Exception $e) {
    error_log("Error obteniendo estadísticas: " . $e->getMessage());
}

// Pedidos recientes (siempre muestra los 5 más recientes sin importar el rango)
$pedidos_recientes = [];
try {
    $stmt = $conn->query("
        SELECT 
            p.numero_pedido, 
            p.total, 
            p.estado, 
            p.created_at, 
            COALESCE(c.nombre, (SELECT nombre_destinatario FROM direcciones_envio WHERE id = p.id_direccion_envio)) as cliente_nombre
        FROM pedidos p
        LEFT JOIN clientes c ON p.id_cliente = c.id
        WHERE p.activo = 1
        ORDER BY p.created_at DESC
        LIMIT 5
    ");
    $pedidos_recientes = $stmt->fetchAll();
} catch (Exception $e) {
    error_log("Error obteniendo pedidos recientes: " . $e->getMessage());
}
?>

<div class="container-fluid">
    <div class="row align-items-end mb-5">
        <div class="col">
            <h2 class="mb-1">Resumen de Actividad <span class="badge bg-light text-dark fs-6 ms-2 border"><?= $rango_titulo ?></span></h2>
            <p class="text-muted mb-0">Bienvenido de nuevo, <?= htmlspecialchars($_SESSION['admin_nombre'] ?? 'Admin') ?>.</p>
        </div>
        <div class="col-auto">
            <div class="btn-group">
                <a href="dashboard.php?rango=hoy" class="btn <?= $rango === 'hoy' ? 'btn-bida' : 'btn-outline-secondary' ?> btn-sm">Hoy</a>
                <a href="dashboard.php?rango=semana" class="btn <?= $rango === 'semana' ? 'btn-bida' : 'btn-outline-secondary' ?> btn-sm">Semana</a>
                <a href="dashboard.php?rango=mes" class="btn <?= $rango === 'mes' ? 'btn-bida' : 'btn-outline-secondary' ?> btn-sm">Mes</a>
                <a href="dashboard.php?rango=todo" class="btn <?= $rango === 'todo' ? 'btn-bida' : 'btn-outline-secondary' ?> btn-sm">Todo</a>
            </div>
        </div>
    </div>

    <!-- Stats Grid -->
    <div class="row g-4 mb-5">
        <div class="col-xl-3 col-md-6">
            <div class="stat-card">
                <div class="stat-icon icon-green">
                    <i class="fas fa-shopping-bag"></i>
                </div>
                <div class="stat-value">$<?= number_format($stats['ingresos'], 2) ?></div>
                <div class="stat-label">Ingresos Totales</div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6">
            <div class="stat-card">
                <div class="stat-icon icon-gold">
                    <i class="fas fa-box"></i>
                </div>
                <div class="stat-value"><?= number_format($stats['pedidos']) ?></div>
                <div class="stat-label">Pedidos Completados</div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6">
            <div class="stat-card">
                <div class="stat-icon icon-blue">
                    <i class="fas fa-users"></i>
                </div>
                <div class="stat-value"><?= number_format($stats['clientes']) ?></div>
                <div class="stat-label">Clientes Registrados</div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6">
            <div class="stat-card">
                <div class="stat-icon icon-red">
                    <i class="fas fa-exclamation-triangle"></i>
                </div>
                <div class="stat-value"><?= number_format($stats['stock_bajo']) ?></div>
                <div class="stat-label">Artículos Stock Bajo</div>
            </div>
        </div>
    </div>

    <!-- Tables Row -->
    <div class="row g-4">
        <div class="col-lg-8">
            <div class="card stat-card p-0 overflow-hidden">
                <div class="card-header">
                    <h5 class="card-title">Pedidos Recientes</h5>
                    <a href="pedidos.php" class="btn btn-sm btn-outline-secondary">Ver todos</a>
                </div>
                <div class="table-responsive">
                    <table class="table mb-0">
                        <thead>
                            <tr>
                                <th>Nº Pedido</th>
                                <th>Cliente</th>
                                <th>Fecha</th>
                                <th>Total</th>
                                <th>Estado</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($pedidos_recientes)): ?>
                                <tr>
                                    <td colspan="5" class="text-center py-4 text-muted">No hay pedidos recientes.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($pedidos_recientes as $pedido): ?>
                                    <tr>
                                        <td class="fw-bold"><?= htmlspecialchars($pedido['numero_pedido']) ?></td>
                                        <td><?= htmlspecialchars($pedido['cliente_nombre'] ?? 'Cliente General') ?></td>
                                        <td><?= date('d/m/Y', strtotime($pedido['created_at'])) ?></td>
                                        <td class="fw-bold">$<?= number_format($pedido['total'], 2) ?></td>
                                        <td>
                                            <?php
                                            $badge_class = 'bg-secondary';
                                            if ($pedido['estado'] === 'entregado') $badge_class = 'bg-success';
                                            if ($pedido['estado'] === 'pendiente') $badge_class = 'bg-warning text-dark';
                                            if ($pedido['estado'] === 'cancelado') $badge_class = 'bg-danger';
                                            ?>
                                            <span class="badge badge-status <?= $badge_class ?>">
                                                <?= ucfirst($pedido['estado']) ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card stat-card">
                <h5 class="card-title mb-4">Acciones Rápidas</h5>
                <div class="d-grid gap-3">
                    <a href="productos.php?action=add" class="btn btn-bida">
                        <i class="fas fa-plus me-2"></i> Nuevo Producto
                    </a>
                    <a href="categorias.php" class="btn btn-outline-secondary border-2">
                        <i class="fas fa-tags me-2"></i> Gestionar Categorías
                    </a>
                    <a href="pedidos.php?filter=pendientes" class="btn btn-outline-secondary border-2">
                        <i class="fas fa-clock me-2"></i> Pedidos Pendientes
                        <?php if ($stats['pedidos_pendientes'] > 0): ?>
                            <span class="badge bg-danger ms-2"><?= $stats['pedidos_pendientes'] ?></span>
                        <?php endif; ?>
                    </a>
                </div>
                
                <hr class="my-4">
                
                <h6 class="text-muted text-uppercase small fw-bold mb-3">Información del Sistema</h6>
                <div class="d-flex justify-content-between mb-2">
                    <span class="text-muted small">Versión:</span>
                    <span class="small fw-bold">1.0.0 (Bida)</span>
                </div>
                <div class="d-flex justify-content-between">
                    <span class="text-muted small">Última actualización:</span>
                    <span class="small fw-bold"><?= date('d/m/Y') ?></span>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once 'includes/admin-footer.php'; ?>
