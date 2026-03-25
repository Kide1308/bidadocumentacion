<?php
// backend/admin/pedidos.php - Gestión de pedidos para BIDA
$current_page = 'pedidos';
$page_title = 'Gestión de Pedidos';
require_once 'includes/admin-header.php';
require_once '../backend/config/database.php';
require_once '../backend/config/notifications.php';

$database = new Database();
$conn = $database->getConnection();

$success = $_GET['success'] ?? '';
$error = $_GET['error'] ?? '';
$filter = $_GET['filter'] ?? 'todos';

// --- ACCIONES ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'update_status') {
        $id = intval($_POST['id']);
        $nuevo_estado = $_POST['estado'] ?? '';
        $numero_seguimiento = trim($_POST['numero_seguimiento'] ?? '');
        
        try {
            // Obtener estado anterior
            $stmt_ant = $conn->prepare("SELECT estado, numero_seguimiento FROM pedidos WHERE id = ?");
            $stmt_ant->execute([$id]);
            $pedido_ant = $stmt_ant->fetch();
            $estado_anterior = $pedido_ant['estado'];
            
            // Construir query de actualización
            $query = "UPDATE pedidos SET estado = ?";
            $params = [$nuevo_estado];
            
            if ($numero_seguimiento !== '') {
                $query .= ", numero_seguimiento = ?";
                $params[] = $numero_seguimiento;
            }
            
            $query .= " WHERE id = ?";
            $params[] = $id;
            
            $stmt = $conn->prepare($query);
            
            if ($stmt->execute($params)) {
                // Registrar en historial si cambió el estado
                if ($estado_anterior !== $nuevo_estado) {
                    $comentario = "Actualizado manualmente desde panel.";
                    if ($numero_seguimiento) $comentario .= " Tracking: $numero_seguimiento";
                    
                    $histStmt = $conn->prepare("
                        INSERT INTO pedido_estados_historial (id_pedido, estado_anterior, estado_nuevo, comentarios, usuario_cambio) 
                        VALUES (?, ?, ?, ?, 'Administrador')
                    ");
                    $histStmt->execute([$id, $estado_anterior, $nuevo_estado, $comentario]);
                    
                    // Disparar Notificación de Correo
                    try {
                        $notification_service = new OrderNotificationService($conn);
                        $notification_service->sendOrderStatusUpdate($id, $estado_anterior, $nuevo_estado, $numero_seguimiento);
                        
                        // Si se agregó un nuevo de rastreo, disparar envío
                        if ($numero_seguimiento && $numero_seguimiento !== $pedido_ant['numero_seguimiento']) {
                             $notification_service->sendShippingNotification($id, $numero_seguimiento);
                        }
                    } catch (Exception $e) {
                        error_log("Error enviando correo de cambio de status (manual): " . $e->getMessage());
                    }
                }
                
                header("Location: pedidos.php?success=Estado del pedido actualizado y cliente notificado.");
                exit();
            }
        } catch (Exception $e) {
            $error = "Error al actualizar estado: " . $e->getMessage();
        }
    }
}

// --- LISTADO ---
$pedidos = [];
try {
    $where_clause = "WHERE p.activo = 1";
    if ($filter === 'pendientes') {
        $where_clause .= " AND p.estado IN ('pendiente', 'confirmado')";
    } elseif ($filter === 'entregados') {
        $where_clause .= " AND p.estado = 'entregado'";
    } elseif ($filter === 'cancelados') {
        $where_clause .= " AND p.estado = 'cancelado'";
    }

    $stmt = $conn->query("
        SELECT 
            p.*, 
            COALESCE(c.nombre, (SELECT nombre_destinatario FROM direcciones_envio WHERE id = p.id_direccion_envio)) as cliente_nombre, 
            COALESCE(c.email, p.email_contacto) as cliente_email
        FROM pedidos p
        LEFT JOIN clientes c ON p.id_cliente = c.id
        $where_clause
        ORDER BY p.created_at DESC
    ");
    $pedidos = $stmt->fetchAll();
} catch (Exception $e) {
    $error = "Error al cargar pedidos: " . $e->getMessage();
}
?>

<div class="container-fluid">
    <div class="row align-items-center mb-5">
        <div class="col">
            <h2 class="mb-1">Control de Pedidos</h2>
            <p class="text-muted mb-0">Gestiona los envíos, estados y facturación de tus ventas.</p>
        </div>
        <div class="col-auto">
            <div class="btn-group shadow-sm">
                <a href="pedidos.php?filter=todos" class="btn <?= $filter === 'todos' ? 'btn-bida' : 'btn-light' ?>">Todos</a>
                <a href="pedidos.php?filter=pendientes" class="btn <?= $filter === 'pendientes' ? 'btn-bida' : 'btn-light' ?>">Pendientes</a>
                <a href="pedidos.php?filter=entregados" class="btn <?= $filter === 'entregados' ? 'btn-bida' : 'btn-light' ?>">Entregados</a>
            </div>
        </div>
    </div>

    <?php if ($success): ?>
        <div class="alert alert-success alert-dismissible fade show mb-4" role="alert">
            <i class="fas fa-check-circle me-2"></i> <?= htmlspecialchars($success) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show mb-4" role="alert">
            <i class="fas fa-exclamation-circle me-2"></i> <?= htmlspecialchars($error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- Pedidos Table -->
    <div class="card stat-card p-0 overflow-hidden">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Nº Pedido</th>
                        <th>Cliente</th>
                        <th>Fecha</th>
                        <th>Tipo Pago</th>
                        <th>Envío</th>
                        <th>Total</th>
                        <th>Estado</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($pedidos)): ?>
                        <tr>
                            <td colspan="8" class="text-center py-5 text-muted">No se encontraron pedidos con este filtro.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($pedidos as $p): ?>
                            <tr>
                                <td class="fw-bold"><?= htmlspecialchars($p['numero_pedido']) ?></td>
                                <td>
                                    <span class="d-block fw-bold"><?= htmlspecialchars($p['cliente_nombre'] ?? 'Cliente General') ?></span>
                                    <span class="text-muted small"><?= htmlspecialchars($p['cliente_email'] ?? '') ?></span>
                                </td>
                                <td><?= date('d/m/Y H:i', strtotime($p['created_at'])) ?></td>
                                <td>
                                    <span class="text-uppercase small"><?= htmlspecialchars($p['metodo_pago']) ?></span>
                                </td>
                                <td>
                                    <span class="text-uppercase small"><?= htmlspecialchars($p['metodo_envio']) ?></span>
                                </td>
                                <td class="fw-bold text-success">$<?= number_format($p['total'], 2) ?></td>
                                <td>
                                    <?php
                                    $badge_class = 'bg-secondary';
                                    if ($p['estado'] === 'entregado') $badge_class = 'bg-success';
                                    if ($p['estado'] === 'pendiente' || $p['estado'] === 'confirmado') $badge_class = 'bg-warning text-dark';
                                    if ($p['estado'] === 'cancelado' || $p['estado'] === 'reembolsado') $badge_class = 'bg-danger';
                                    if ($p['estado'] === 'enviado') $badge_class = 'bg-primary';
                                    ?>
                                    <span class="badge badge-status <?= $badge_class ?>">
                                        <?= ucfirst($p['estado']) ?>
                                    </span>
                                </td>
                                <td class="text-end">
                                    <div class="d-flex justify-content-end gap-2">
                                        <!-- Botón Editar Estado -->
                                        <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#modalStatus<?= $p['id'] ?>">
                                            <i class="fas fa-sync-alt"></i>
                                        </button>
                                        <!-- Botón Ver Detalles -->
                                        <a href="pedido_detalle.php?id=<?= $p['id'] ?>" class="btn btn-sm btn-bida">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                    </div>

                                    <!-- Modal Cambiar Estado -->
                                    <div class="modal fade" id="modalStatus<?= $p['id'] ?>" tabindex="-1">
                                        <div class="modal-dialog modal-dialog-centered">
                                            <div class="modal-content text-start">
                                                <form action="pedidos.php" method="POST">
                                                    <input type="hidden" name="action" value="update_status">
                                                    <input type="hidden" name="id" value="<?= $p['id'] ?>">
                                                    <div class="modal-header">
                                                        <h5 class="modal-title">Actualizar Pedido <?= $p['numero_pedido'] ?></h5>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                    </div>
                                                    <div class="modal-body">
                                                        <p>Cambiar el estado actual (<?= ucfirst($p['estado']) ?>) a:</p>
                                                        <select name="estado" class="form-select border-2 mb-3" required>
                                                            <option value="pendiente" <?= $p['estado'] === 'pendiente' ? 'selected' : '' ?>>Pendiente</option>
                                                            <option value="confirmado" <?= $p['estado'] === 'confirmado' ? 'selected' : '' ?>>Confirmado</option>
                                                            <option value="enviado" <?= $p['estado'] === 'enviado' ? 'selected' : '' ?>>Enviado</option>
                                                            <option value="entregado" <?= $p['estado'] === 'entregado' ? 'selected' : '' ?>>Entregado</option>
                                                            <option value="cancelado" <?= $p['estado'] === 'cancelado' ? 'selected' : '' ?>>Cancelado</option>
                                                            <option value="reembolsado" <?= $p['estado'] === 'reembolsado' ? 'selected' : '' ?>>Reembolsado</option>
                                                        </select>
                                                        
                                                        <label class="form-label small text-muted">Añadir/Cambiar Número de Guía (Opcional)</label>
                                                        <input type="text" name="numero_seguimiento" class="form-control" placeholder="Ej. 1234567890" value="<?= htmlspecialchars($p['numero_seguimiento'] ?? '') ?>">
                                                        <small class="text-info d-block mt-2"><i class="fas fa-envelope me-1"></i> El cliente recibirá un email con esta actualización automáticamente.</small>
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="button" class="btn btn-link text-muted" data-bs-dismiss="modal">Cerrar</button>
                                                        <button type="submit" class="btn btn-bida shadow-sm">Guardar Cambios</button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once 'includes/admin-footer.php'; ?>
