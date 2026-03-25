<?php
// backend/admin/pedido_detalle.php - Detalle de pedido para BIDA
$current_page = 'pedidos';
$page_title = 'Detalle de Pedido';
require_once 'includes/admin-header.php';
require_once '../backend/config/database.php';

$database = new Database();
$conn = $database->getConnection();

$id = intval($_GET['id'] ?? 0);
if (!$id) {
    header("Location: pedidos.php");
    exit();
}

// Obtener información del pedido y cliente
$pedido = null;
try {
    $stmt = $conn->prepare("
        SELECT 
            p.*, 
            COALESCE(c.nombre, (SELECT nombre_destinatario FROM direcciones_envio WHERE id = p.id_direccion_envio)) as cliente_nombre, 
            COALESCE(c.email, p.email_contacto) as cliente_email, 
            COALESCE(c.telefono, (SELECT telefono_contacto FROM direcciones_envio WHERE id = p.id_direccion_envio)) as cliente_telefono
        FROM pedidos p
        LEFT JOIN clientes c ON p.id_cliente = c.id
        WHERE p.id = ? AND p.activo = 1
    ");
    $stmt->execute([$id]);
    $pedido = $stmt->fetch();
} catch (Exception $e) {
    error_log("Error cargando pedido: " . $e->getMessage());
}

if (!$pedido) {
    echo '<div class="alert alert-danger m-4">Pedido no encontrado.</div>';
    require_once 'includes/admin-footer.php';
    exit();
}

// Obtener items del pedido
$items = [];
try {
    $stmt = $conn->prepare("
        SELECT pd.*, p.nombre as producto_nombre, p.clave_producto
        FROM pedido_detalles pd
        LEFT JOIN productos p ON pd.id_producto = p.id
        WHERE pd.id_pedido = ?
    ");
    $stmt->execute([$id]);
    $items = $stmt->fetchAll();
} catch (Exception $e) {
    error_log("Error cargando items: " . $e->getMessage());
}

// Obtener dirección de envío
$direccion = null;
try {
    $stmt = $conn->prepare("SELECT * FROM direcciones_envio WHERE id = ?");
    $stmt->execute([$pedido['id_direccion_envio']]);
    $direccion = $stmt->fetch();
} catch (Exception $e) {
    error_log("Error cargando dirección: " . $e->getMessage());
}
?>

<div class="container-fluid">
    <div class="row align-items-center mb-5">
        <div class="col-auto">
            <a href="pedidos.php" class="btn btn-outline-secondary btn-sm rounded-circle">
                <i class="fas fa-arrow-left"></i>
            </a>
        </div>
        <div class="col">
            <h2 class="mb-1">Pedido <?= htmlspecialchars($pedido['numero_pedido']) ?></h2>
            <p class="text-muted mb-0">Realizado el <?= date('d/m/Y H:i', strtotime($pedido['created_at'])) ?></p>
        </div>
        <div class="col-auto">
             <button class="btn btn-outline-secondary" onclick="window.print()">
                <i class="fas fa-print me-2"></i> Imprimir Recibo
            </button>
        </div>
    </div>

    <div class="row g-4">
        <!-- Detalle de Productos -->
        <div class="col-lg-8">
            <div class="card stat-card p-0 overflow-hidden mb-4">
                <div class="card-header border-0 bg-transparent py-3 px-4">
                    <h5 class="card-title m-0">Productos en este pedido</h5>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Producto</th>
                                <th>Precio Unit.</th>
                                <th>Cant.</th>
                                <th class="text-end">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($items as $item): ?>
                                <tr>
                                    <td>
                                        <span class="d-block fw-bold"><?= htmlspecialchars($item['producto_nombre'] ?? 'Producto no encontrado') ?></span>
                                        <span class="text-muted small">SKU: <?= htmlspecialchars($item['clave_producto'] ?? 'N/A') ?></span>
                                        <?php if (!empty($item['descripcion_producto'])): ?>
                                            <span class="text-muted small d-block"><?= htmlspecialchars($item['descripcion_producto']) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>$<?= number_format($item['precio_unitario'], 2) ?></td>
                                    <td><?= $item['cantidad'] ?></td>
                                    <td class="text-end fw-bold">$<?= number_format($item['subtotal'], 2) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot class="bg-light">
                            <tr>
                                <td colspan="3" class="text-end text-muted small">Subtotal:</td>
                                <td class="text-end">$<?= number_format($pedido['total'] - $pedido['costo_envio'], 2) ?></td>
                            </tr>
                            <tr>
                                <td colspan="3" class="text-end text-muted small">Envío (<?= ucfirst($pedido['metodo_envio']) ?>):</td>
                                <td class="text-end">$<?= number_format($pedido['costo_envio'], 2) ?></td>
                            </tr>
                            <tr class="fs-5">
                                <td colspan="3" class="text-end fw-bold">TOTAL:</td>
                                <td class="text-end fw-bold text-success">$<?= number_format($pedido['total'], 2) ?></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>

            <!-- Información del Cliente -->
            <div class="card stat-card mb-4">
                <h5 class="card-title mb-3">Información del Cliente</h5>
                <div class="row">
                    <div class="col-md-6">
                        <p class="mb-1 text-muted small">Nombre</p>
                        <p class="fw-bold"><?= htmlspecialchars($pedido['cliente_nombre'] ?? 'N/D') ?></p>
                        <p class="mb-1 text-muted small">Email</p>
                        <p class="fw-bold"><?= htmlspecialchars($pedido['cliente_email'] ?? 'N/D') ?></p>
                    </div>
                    <div class="col-md-6">
                        <p class="mb-1 text-muted small">Teléfono</p>
                        <p class="fw-bold"><?= htmlspecialchars($pedido['cliente_telefono'] ?? 'N/D') ?></p>
                        <p class="mb-1 text-muted small">Método de Pago</p>
                        <p class="fw-bold"><span class="text-uppercase"><?= htmlspecialchars($pedido['metodo_pago']) ?></span></p>
                        
                        <?php if(!empty($pedido['numero_seguimiento'])): ?>
                            <p class="mb-1 text-muted small mt-3"><i class="fas fa-truck text-bida"></i> Rastreo (<?= htmlspecialchars($pedido['paqueteria'] ?? 'Envío') ?>)</p>
                            <p class="fw-bold fs-5 text-bida mb-0"><?= htmlspecialchars($pedido['numero_seguimiento']) ?></p>
                            <?php if(!empty($pedido['skydropx_tracking_url'])): ?>
                                <a href="<?= htmlspecialchars($pedido['skydropx_tracking_url']) ?>" target="_blank" class="btn btn-sm btn-outline-bida mt-2">Ver en mapa <i class="fas fa-external-link-alt ms-1"></i></a>
                            <?php endif; ?>
                            <?php if(!empty($pedido['skydropx_label_url'])): ?>
                                <a href="<?= htmlspecialchars($pedido['skydropx_label_url']) ?>" target="_blank" class="btn btn-sm btn-outline-secondary mt-2"><i class="fas fa-file-pdf ms-1"></i> Etiqueta</a>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Sidebar Detalles -->
        <div class="col-lg-4">
            <!-- Estado del Pedido -->
            <div class="card stat-card mb-4">
                <h5 class="card-title mb-3">Estado del Pedido</h5>
                <form action="pedidos.php" method="POST">
                    <input type="hidden" name="action" value="update_status">
                    <input type="hidden" name="id" value="<?= $pedido['id'] ?>">
                    <div class="mb-3">
                        <?php
                        $status_colors = [
                            'pendiente' => '#f1c40f',
                            'confirmado' => '#f39c12',
                            'enviado' => '#3498db',
                            'entregado' => '#27ae60',
                            'cancelado' => '#e74c3c'
                        ];
                        $current_color = $status_colors[$pedido['estado']] ?? '#95a5a6';
                        ?>
                        <label class="form-label d-flex justify-content-between">
                            <span>Estado Actual</span>
                            <span class="badge" style="background-color: <?= $current_color ?>"><?= strtoupper($pedido['estado']) ?></span>
                        </label>
                        <select name="estado" class="form-select border-2">
                            <option value="pendiente" <?= $pedido['estado'] === 'pendiente' ? 'selected' : '' ?>>Pendiente</option>
                            <option value="confirmado" <?= $pedido['estado'] === 'confirmado' ? 'selected' : '' ?>>Confirmado</option>
                            <option value="enviado" <?= $pedido['estado'] === 'enviado' ? 'selected' : '' ?>>Enviado</option>
                            <option value="entregado" <?= $pedido['estado'] === 'entregado' ? 'selected' : '' ?>>Entregado</option>
                            <option value="cancelado" <?= $pedido['estado'] === 'cancelado' ? 'selected' : '' ?>>Cancelado</option>
                        </select>
                        
                        <label class="form-label small mt-3">Añadir/Cambiar Número de Guía (Opcional)</label>
                        <input type="text" name="numero_seguimiento" class="form-control" placeholder="Ej. FEDEX-12345" value="<?= htmlspecialchars($pedido['numero_seguimiento'] ?? '') ?>">
                        <small class="text-muted d-block mt-1">El cliente recibirá un email con este rastreo.</small>
                    </div>
                    <button type="submit" class="btn btn-bida w-100 shadow-sm">Actualizar Estado</button>
                </form>
            </div>

            <!-- Dirección de Envío -->
            <div class="card stat-card">
                <h5 class="card-title mb-3">Dirección de Envío</h5>
                <?php if ($direccion): ?>
                    <p class="mb-1 fw-bold"><?= htmlspecialchars($direccion['nombre_destinatario']) ?></p>
                    <p class="mb-0 text-muted small">
                        <?= htmlspecialchars($direccion['calle_numero']) ?>, <?= htmlspecialchars($direccion['colonia']) ?><br>
                        <?= htmlspecialchars($direccion['ciudad']) ?>, <?= htmlspecialchars($direccion['estado_mex']) ?><br>
                        CP: <?= htmlspecialchars($direccion['codigo_postal']) ?><br>
                        México
                    </p>
                    <?php if ($direccion['referencias']): ?>
                        <div class="mt-3 p-2 bg-light rounded small">
                            <strong>Ref:</strong> <?= htmlspecialchars($direccion['referencias']) ?>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <p class="text-muted italic">No se registró dirección de envío.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require_once 'includes/admin-footer.php'; ?>
