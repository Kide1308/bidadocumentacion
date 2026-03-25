<?php
// backend/admin/categorias.php - Gestión de categorías para BIDA
$current_page = 'categorias';
$page_title = 'Categorías';
require_once 'includes/admin-header.php';
require_once '../backend/config/database.php';

$database = new Database();
$conn = $database->getConnection();

$success = $_GET['success'] ?? '';
$error = $_GET['error'] ?? '';

// --- ACCIONES ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'add') {
        $nombre = trim($_POST['nombre'] ?? '');
        $descripcion = trim($_POST['descripcion'] ?? '');
        $slug = strtolower(str_replace(' ', '-', $nombre));
        
        if (empty($nombre)) {
            $error = "El nombre es obligatorio";
        } else {
            try {
                $stmt = $conn->prepare("INSERT INTO categorias (nombre, descripcion, slug, activo) VALUES (?, ?, ?, 1)");
                if ($stmt->execute([$nombre, $descripcion, $slug])) {
                    header("Location: categorias.php?success=Categoría añadida correctamente");
                    exit();
                }
            } catch (Exception $e) {
                $error = "Error al añadir: " . $e->getMessage();
            }
        }
    }
    
    if ($action === 'delete') {
        $id = intval($_POST['id']);
        try {
            // Verificar si hay productos en esta categoría? (Opcional, silenciar por ahora)
            // En una implementación real, se debería advertir o mover productos.
            $stmt = $conn->prepare("UPDATE categorias SET activo = 0 WHERE id = ?");
            if ($stmt->execute([$id])) {
                header("Location: categorias.php?success=Categoría eliminada correctamente");
                exit();
            }
        } catch (Exception $e) {
            $error = "Error al eliminar: " . $e->getMessage();
        }
    }
}

// --- LISTADO ---
$categorias = [];
try {
    $stmt = $conn->query("SELECT * FROM categorias WHERE activo = 1 ORDER BY nombre ASC");
    $categorias = $stmt->fetchAll();
} catch (Exception $e) {
    $error = "Error al cargar categorías: " . $e->getMessage();
}
?>

<div class="container-fluid">
    <div class="row align-items-center mb-5">
        <div class="col">
            <h2 class="mb-1">Categorías de Productos</h2>
            <p class="text-muted mb-0">Organiza tus productos por tipos para facilitar la navegación.</p>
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

    <div class="row g-4">
        <!-- Formulario nueva categoría -->
        <div class="col-lg-4">
            <div class="card stat-card">
                <h5 class="card-title mb-4">Nueva Categoría</h5>
                <form action="categorias.php" method="POST">
                    <input type="hidden" name="action" value="add">
                    <div class="mb-3">
                        <label class="form-label">Nombre</label>
                        <input type="text" name="nombre" class="form-control" placeholder="Ej: Jabones Orgánicos" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Descripción</label>
                        <textarea name="descripcion" class="form-control" rows="3" placeholder="Opcional..."></textarea>
                    </div>
                    <button type="submit" class="btn btn-bida w-100">
                        <i class="fas fa-plus me-2"></i> Añadir Categoría
                    </button>
                </form>
            </div>
        </div>

        <!-- Tabla de categorías -->
        <div class="col-lg-8">
            <div class="card stat-card p-0 overflow-hidden">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Nombre</th>
                                <th>Descripción</th>
                                <th>Slug</th>
                                <th class="text-end">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($categorias)): ?>
                                <tr>
                                    <td colspan="4" class="text-center py-5 text-muted">No hay categorías registradas.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($categorias as $cat): ?>
                                    <tr>
                                        <td class="fw-bold"><?= htmlspecialchars($cat['nombre']) ?></td>
                                        <td class="text-muted small"><?= htmlspecialchars($cat['descripcion'] ?: 'Sin descripción') ?></td>
                                        <td><code class="small"><?= htmlspecialchars($cat['slug']) ?></code></td>
                                        <td class="text-end">
                                            <form action="categorias.php" method="POST" class="d-inline" onsubmit="return confirm('¿Eliminar esta categoría?');">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?= $cat['id'] ?>">
                                                <button type="submit" class="btn btn-link text-danger p-0" title="Eliminar">
                                                    <i class="fas fa-trash-alt"></i>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once 'includes/admin-footer.php'; ?>
