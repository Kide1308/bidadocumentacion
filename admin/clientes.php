<?php
// backend/admin/clientes.php - Gestión de clientes para BIDA
$current_page = 'clientes';
$page_title = 'Gestión de Clientes';
require_once 'includes/admin-header.php';
require_once '../backend/config/database.php';

$database = new Database();
$conn = $database->getConnection();

$success = $_GET['success'] ?? '';
$error = $_GET['error'] ?? '';

// --- LISTADO ---
$clientes = [];
try {
    $stmt = $conn->query("
        SELECT c.*, COUNT(p.id) as total_pedidos, COALESCE(SUM(p.total), 0) as total_gastado
        FROM clientes c
        LEFT JOIN pedidos p ON c.id = p.id_cliente AND p.activo = 1 AND p.estado != 'cancelado'
        WHERE c.activo = 1
        GROUP BY c.id
        ORDER BY c.created_at DESC
    ");
    $clientes = $stmt->fetchAll();
} catch (Exception $e) {
    $error = "Error al cargar clientes: " . $e->getMessage();
}
?>

<div class="container-fluid">
    <div class="row align-items-center mb-5">
        <div class="col">
            <h2 class="mb-1">Directorio de Clientes</h2>
            <p class="text-muted mb-0">Listado de usuarios registrados y su historial de compras.</p>
        </div>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-danger mb-4">
            <i class="fas fa-exclamation-circle me-2"></i> <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <!-- Clientes Table -->
    <div class="card stat-card p-0 overflow-hidden">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Nombre</th>
                        <th>Email</th>
                        <th>Teléfono</th>
                        <th>Registro</th>
                        <th>Pedidos</th>
                        <th class="text-end">Total Gastado</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($clientes)): ?>
                        <tr>
                            <td colspan="6" class="text-center py-5 text-muted">No hay clientes registrados.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($clientes as $c): ?>
                            <tr>
                                <td>
                                    <span class="fw-bold d-block"><?= htmlspecialchars($c['nombre']) ?></span>
                                    <span class="text-muted small">Rol: <?= htmlspecialchars($c['rol'] ?? 'Usuario') ?></span>
                                </td>
                                <td><?= htmlspecialchars($c['email']) ?></td>
                                <td><?= htmlspecialchars($c['telefono'] ?: 'N/A') ?></td>
                                <td><?= date('d/m/Y', strtotime($c['created_at'])) ?></td>
                                <td>
                                    <span class="badge bg-light text-dark border"><?= $c['total_pedidos'] ?> pedidos</span>
                                </td>
                                <td class="text-end fw-bold text-success">
                                    $<?= number_format($c['total_gastado'], 2) ?>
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
