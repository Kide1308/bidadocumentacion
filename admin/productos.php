<?php
ob_start();
// backend/admin/productos.php - Gestión de productos para BIDA
$current_page = 'productos';
$page_title = 'Gestión de Productos';
require_once 'includes/admin-header.php';
require_once '../backend/config/database.php';

$database = new Database();
$conn = $database->getConnection();

$action = $_GET['action'] ?? 'list';
$success = $_GET['success'] ?? '';
$error = $_GET['error'] ?? '';

// --- ACCIONES ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action_post = $_POST['action'] ?? '';
    if ($action_post === 'delete') {
        $id = intval($_POST['id']);
        try {
            $stmt = $conn->prepare("UPDATE productos SET activo = 0 WHERE id = ?");
            if ($stmt->execute([$id])) {
                header("Location: productos.php?success=Producto eliminado correctamente");
                exit();
            }
        } catch (Exception $e) {
            $error = "Error al eliminar: " . $e->getMessage();
        }
    }

    if ($action_post === 'bulk_delete') {
        $ids = $_POST['product_ids'] ?? [];
        if (!empty($ids)) {
            try {
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                $stmt = $conn->prepare("UPDATE productos SET activo = 0 WHERE id IN ($placeholders)");
                $stmt->execute(array_map('intval', $ids));
                header("Location: productos.php?success=" . count($ids) . " productos eliminados correctamente");
                exit();
            } catch (Exception $e) {
                $error = "Error al eliminar productos: " . $e->getMessage();
            }
        } else {
            $error = "No se seleccionaron productos para eliminar.";
        }
    }
    
    if ($action_post === 'save') {
        $id = isset($_POST['id']) ? intval($_POST['id']) : null;
        $nombre = trim($_POST['nombre'] ?? '');
        $clave = trim($_POST['clave'] ?? '');
        $precio = floatval($_POST['precio'] ?? 0);
        $stock = intval($_POST['stock'] ?? 0);
        $descripcion = trim($_POST['descripcion'] ?? '');
        $destacado = isset($_POST['es_destacado']) ? 1 : 0;
        
        $peso_gramos = intval($_POST['peso_gramos'] ?? 500);
        $largo_cm = intval($_POST['largo_cm'] ?? 20);
        $ancho_cm = intval($_POST['ancho_cm'] ?? 15);
        $alto_cm = intval($_POST['alto_cm'] ?? 10);
        $clave_sat = trim($_POST['clave_sat'] ?? '01010101');
        
        try {
            if ($id) {
                // UPDATE
                $stmt = $conn->prepare("UPDATE productos SET nombre = ?, clave_producto = ?, precio = ?, cantidad_etiquetas = ?, descripcion = ?, es_destacado = ?, peso_gramos = ?, largo_cm = ?, ancho_cm = ?, alto_cm = ?, clave_sat = ? WHERE id = ?");
                $stmt->execute([$nombre, $clave, $precio, $stock, $descripcion, $destacado, $peso_gramos, $largo_cm, $ancho_cm, $alto_cm, $clave_sat, $id]);
                $success_msg = "Producto actualizado correctamente";
            } else {
                // INSERT
                $stmt = $conn->prepare("INSERT INTO productos (nombre, clave_producto, precio, cantidad_etiquetas, descripcion, es_destacado, peso_gramos, largo_cm, ancho_cm, alto_cm, clave_sat, activo) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)");
                $stmt->execute([$nombre, $clave, $precio, $stock, $descripcion, $destacado, $peso_gramos, $largo_cm, $ancho_cm, $alto_cm, $clave_sat]);
                $id = $conn->lastInsertId();
                $success_msg = "Producto creado correctamente";
            }
            
            // Gestionar categorías
            if (isset($_POST['categorias'])) {
                $conn->prepare("DELETE FROM producto_categorias WHERE producto_id = ?")->execute([$id]);
                $stmt_cat = $conn->prepare("INSERT INTO producto_categorias (producto_id, categoria_id) VALUES (?, ?)");
                foreach ($_POST['categorias'] as $cat_id) {
                    $stmt_cat->execute([$id, $cat_id]);
                }
            }

            // Gestionar Imagen
            if (isset($_FILES['imagen']) && $_FILES['imagen']['error'] === UPLOAD_ERR_OK) {
                $upload_dir = '../backend/assets/images/products/';
                if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
                
                $file_tmp = $_FILES['imagen']['tmp_name'];
                $file_name = $_FILES['imagen']['name'];
                $ext = pathinfo($file_name, PATHINFO_EXTENSION);
                $new_name = 'prod_' . $id . '_' . time() . '.' . $ext;
                
                if (move_uploaded_file($file_tmp, $upload_dir . $new_name)) {
                    // Quitar principal anterior
                    $stmt_upd = $conn->prepare("UPDATE producto_imagenes SET es_principal = 0 WHERE producto_id = ?");
                    $stmt_upd->execute([$id]);
                    
                    // Nueva imagen
                    $stmt_img = $conn->prepare("INSERT INTO producto_imagenes (producto_id, nombre_archivo, es_principal, activo) VALUES (?, ?, 1, 1)");
                    $stmt_img->execute([$id, $new_name]);
                }
            }
            
            header("Location: productos.php?success=" . urlencode($success_msg));
            exit();
        } catch (Exception $e) {
            $error = "Error al guardar: " . $e->getMessage();
        }
    }
}

// --- DATOS PARA FORMULARIO ---
$edit_product = null;
$img = null;
$src = '../backend/assets/images/placeholder.jpg';

if ($action === 'edit' && isset($_GET['id'])) {
    $stmt = $conn->prepare("SELECT * FROM productos WHERE id = ?");
    $stmt->execute([intval($_GET['id'])]);
    $edit_product = $stmt->fetch();
    
    if ($edit_product) {
        // Obtener sus categorías
        $stmt_cat = $conn->prepare("SELECT categoria_id FROM producto_categorias WHERE producto_id = ?");
        $stmt_cat->execute([$edit_product['id']]);
        $edit_product['categorias'] = $stmt_cat->fetchAll(PDO::FETCH_COLUMN);

        // Obtener imagen para preview
        $img_stmt = $conn->prepare("SELECT nombre_archivo FROM producto_imagenes WHERE producto_id = ? AND es_principal = 1 AND activo = 1 LIMIT 1");
        $img_stmt->execute([$edit_product['id']]);
        $img = $img_stmt->fetch();
        if ($img) {
            $src = '../backend/assets/images/products/' . $img['nombre_archivo'];
        }
    }
}

$todas_categorias = [];
try {
    $todas_categorias = $conn->query("SELECT * FROM categorias WHERE activo = 1 ORDER BY nombre ASC")->fetchAll();
} catch (Exception $e) {}

// --- LISTADO ---
if ($action === 'list') {
    $productos = [];
    try {
        $stmt = $conn->query("
            SELECT p.*, GROUP_CONCAT(c.nombre SEPARATOR ', ') as categorias_nombres
            FROM productos p
            LEFT JOIN producto_categorias pc ON p.id = pc.producto_id
            LEFT JOIN categorias c ON pc.categoria_id = c.id
            WHERE p.activo = 1
            GROUP BY p.id
            ORDER BY p.created_at DESC
        ");
        $productos = $stmt->fetchAll();
    } catch (Exception $e) {
        $error = "Error al cargar productos: " . $e->getMessage();
    }
}
?>

<div class="container-fluid">
    <div class="row align-items-center mb-5">
        <div class="col">
            <h2 class="mb-1">Inventario de Productos</h2>
            <p class="text-muted mb-0">Gestiona el catálogo, stock y precios de tu tienda.</p>
        </div>
        <div class="col-auto">
            <button type="button" class="btn btn-outline-danger me-2" id="btnBulkDelete" disabled onclick="bulkDelete()">
                <i class="fas fa-trash-alt me-2"></i> Borrar seleccionados <span class="count"></span>
            </button>
            <button type="button" class="btn btn-outline-secondary me-2 border-2" data-bs-toggle="modal" data-bs-target="#modalImportar">
                <i class="fas fa-file-upload me-2"></i> Importar CSV
            </button>
            <a href="productos.php?action=add" class="btn btn-bida">
                <i class="fas fa-plus me-2"></i> Añadir Producto
            </a>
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

    <!-- Vista Listado -->
    <?php if ($action === 'list'): ?>
        <div class="card stat-card p-0 overflow-hidden">
            <div class="table-responsive">
                <form action="productos.php" method="POST" id="formBulk">
                    <input type="hidden" name="action" value="bulk_delete">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th style="width: 40px;"><input type="checkbox" id="checkAll" class="form-check-input"></th>
                                <th style="width: 80px;">Imagen</th>
                                <th>Clave / SKU</th>
                                <th>Nombre</th>
                                <th>Categoría</th>
                                <th>Precio</th>
                                <th>Stock</th>
                                <th>Destacado</th>
                                <th class="text-end">Acciones</th>
                            </tr>
                        </thead>
                    <tbody>
                        <?php if (empty($productos)): ?>
                            <tr>
                                <td colspan="8" class="text-center py-5 text-muted">No hay productos registrados.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($productos as $p): ?>
                                    <tr>
                                        <td><input type="checkbox" name="product_ids[]" value="<?= $p['id'] ?>" class="form-check-input product-check"></td>
                                        <td>
                                            <?php 
                                            // Buscar imagen principal
                                            $img_stmt = $conn->prepare("SELECT nombre_archivo FROM producto_imagenes WHERE producto_id = ? AND es_principal = 1 AND activo = 1 LIMIT 1");
                                            $img_stmt->execute([$p['id']]);
                                            $img = $img_stmt->fetch();
                                            $src = $img ? '../backend/assets/images/products/' . $img['nombre_archivo'] : '../backend/assets/images/placeholder.jpg';
                                            ?>
                                        <img src="<?= $src ?>" alt="<?= htmlspecialchars($p['nombre']) ?>" class="rounded" style="width: 50px; height: 50px; object-fit: cover; border: 1px solid #eee;">
                                    </td>
                                    <td class="text-muted small fw-bold"><?= htmlspecialchars($p['clave_producto']) ?></td>
                                    <td>
                                        <span class="fw-bold d-block text-truncate" style="max-width: 250px;"><?= htmlspecialchars($p['nombre']) ?></span>
                                    </td>
                                    <td><?= htmlspecialchars($p['categorias_nombres'] ?? 'Sin categoría') ?></td>
                                    <td class="fw-bold">$<?= number_format($p['precio'], 2) ?></td>
                                    <td>
                                        <span class="<?= $p['cantidad_etiquetas'] < 5 ? 'text-danger fw-bold' : '' ?>">
                                            <?= $p['cantidad_etiquetas'] ?>
                                        </span>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($p['es_destacado']): ?>
                                            <i class="fas fa-star text-warning"></i>
                                        <?php else: ?>
                                            <i class="far fa-star text-muted"></i>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <div class="dropdown">
                                            <button class="btn btn-link text-muted p-0" type="button" data-bs-toggle="dropdown">
                                                <i class="fas fa-ellipsis-v"></i>
                                            </button>
                                            <ul class="dropdown-menu dropdown-menu-end shadow border-0">
                                                <li><a class="dropdown-content dropdown-item py-2" href="productos.php?action=edit&id=<?= $p['id'] ?>"><i class="fas fa-edit me-2"></i> Editar</a></li>
                                                <li><hr class="dropdown-divider"></li>
                                                <li>
                                                    <button type="button" class="dropdown-item text-danger py-2" onclick="deleteProduct(<?= $p['id'] ?>)">
                                                        <i class="fas fa-trash-alt me-2"></i> Eliminar
                                                    </button>
                                                </li>
                                            </ul>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
                </form>
            </div>
        </div>
        
        <!-- Formulario oculto para eliminar un solo producto sin romper el form masivo -->
        <form id="deleteForm" action="productos.php" method="POST" style="display: none;">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" id="deleteId" value="">
        </form>

        <script>
        function deleteProduct(id) {
            if (confirm('¿Estás seguro de eliminar este producto?')) {
                document.getElementById('deleteId').value = id;
                document.getElementById('deleteForm').submit();
            }
        }

        document.getElementById('checkAll').addEventListener('change', function() {
            document.querySelectorAll('.product-check').forEach(el => el.checked = this.checked);
            toggleBulkBtn();
        });
        document.querySelectorAll('.product-check').forEach(el => {
            el.addEventListener('change', toggleBulkBtn);
        });
        function toggleBulkBtn() {
            const count = document.querySelectorAll('.product-check:checked').length;
            const btn = document.getElementById('btnBulkDelete');
            btn.disabled = count === 0;
            btn.querySelector('.count').textContent = count > 0 ? `(${count})` : '';
        }
        function bulkDelete() {
            if (confirm('¿Estás seguro de eliminar los productos seleccionados?')) {
                document.getElementById('formBulk').submit();
            }
        }
        </script>

    <!-- Vista Formulario (Añadir / Editar) -->
    <?php elseif ($action === 'add' || $action === 'edit'): ?>
        <?php if ($action === 'edit' && !$edit_product): ?>
             <div class="alert alert-warning">Producto no encontrado.</div>
        <?php else: ?>
            <div class="card stat-card">
                <div class="card-header border-0 bg-transparent mb-4">
                    <h5 class="card-title"><?= $action === 'edit' ? 'Editar Producto' : 'Nuevo Producto' ?></h5>
                </div>
                <form action="productos.php" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="save">
                    <?php if ($edit_product): ?>
                        <input type="hidden" name="id" value="<?= $edit_product['id'] ?>">
                    <?php endif; ?>

                    <div class="row g-4">
                        <div class="col-md-8">
                            <div class="mb-3">
                                <label class="form-label">Nombre del Producto</label>
                                <input type="text" name="nombre" class="form-control" value="<?= htmlspecialchars($edit_product['nombre'] ?? '') ?>" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Descripción</label>
                                <textarea name="descripcion" class="form-control" rows="10"><?= htmlspecialchars($edit_product['descripcion'] ?? '') ?></textarea>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="mb-3">
                                <label class="form-label">Clave Interna / SKU</label>
                                <input type="text" name="clave" class="form-control" value="<?= htmlspecialchars($edit_product['clave_producto'] ?? '') ?>">
                            </div>
                            <div class="mb-3">
                                <label class="form-label text-success fw-bold"><i class="fas fa-file-invoice dollar-sign me-1"></i> Clave SAT (Facturación)</label>
                                <input type="text" name="clave_sat" class="form-control border-success" placeholder="Ej. 01010101" value="<?= htmlspecialchars($edit_product['clave_sat'] ?? '01010101') ?>" required>
                                <small class="text-muted" style="font-size:0.75rem;">Requerida para factura. El "01010101" es legal si es desconocido.</small>
                            </div>
                            <div class="row mb-3">
                                <div class="col-6">
                                    <label class="form-label">Precio ($)</label>
                                    <input type="number" step="0.01" name="precio" class="form-control" value="<?= $edit_product['precio'] ?? '0.00' ?>" required>
                                </div>
                                <div class="col-6">
                                    <label class="form-label">Stock Inicial</label>
                                    <input type="number" name="stock" class="form-control" value="<?= $edit_product['cantidad_etiquetas'] ?? '0' ?>" required>
                                </div>
                            </div>
                            
                            <hr class="my-4">
                            <h6 class="fw-bold mb-3 text-primary"><i class="fas fa-box-open me-2"></i> Medios de Envío (Skydropx)</h6>
                            <div class="mb-3">
                                <label class="form-label">Peso Bruto Empacado (gramos)</label>
                                <div class="input-group">
                                    <input type="number" name="peso_gramos" class="form-control border-primary" value="<?= $edit_product['peso_gramos'] ?? '500' ?>" required>
                                    <span class="input-group-text">g</span>
                                </div>
                                <small class="text-muted" style="font-size:0.75rem;">Medio kilo = 500. Dos kilos = 2000.</small>
                            </div>
                            <div class="row mb-4">
                                <label class="form-label small text-muted mb-1 d-block">Dimensiones Geométricas</label>
                                <div class="col-4">
                                    <label class="form-label" style="font-size:0.7rem; margin-bottom: 2px;">Largo (cm)</label>
                                    <input type="number" name="largo_cm" class="form-control form-control-sm border-primary" value="<?= $edit_product['largo_cm'] ?? '20' ?>" required>
                                </div>
                                <div class="col-4">
                                    <label class="form-label" style="font-size:0.7rem; margin-bottom: 2px;">Ancho (cm)</label>
                                    <input type="number" name="ancho_cm" class="form-control form-control-sm border-primary" value="<?= $edit_product['ancho_cm'] ?? '15' ?>" required>
                                </div>
                                <div class="col-4">
                                    <label class="form-label" style="font-size:0.7rem; margin-bottom: 2px;">Alto (cm)</label>
                                    <input type="number" name="alto_cm" class="form-control form-control-sm border-primary" value="<?= $edit_product['alto_cm'] ?? '10' ?>" required>
                                </div>
                            </div>
                            <hr class="my-4">

                            <div class="mb-4">
                                <label class="form-label">Categorías</label>
                                <div class="bg-light p-3 rounded" style="max-height: 200px; overflow-y: auto;">
                                    <?php foreach ($todas_categorias as $cat): ?>
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="categorias[]" value="<?= $cat['id'] ?>" id="cat<?= $cat['id'] ?>" 
                                                <?= (isset($edit_product['categorias']) && in_array($cat['id'], $edit_product['categorias'])) ? 'checked' : '' ?>>
                                            <label class="form-check-label" for="cat<?= $cat['id'] ?>">
                                                <?= htmlspecialchars($cat['nombre']) ?>
                                            </label>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <div class="form-check form-switch mb-4">
                                <input class="form-check-input" type="checkbox" name="es_destacado" id="es_destacado" <?= ($edit_product['es_destacado'] ?? 0) ? 'checked' : '' ?>>
                                <label class="form-check-label" for="es_destacado">Marcar como Destacado</label>
                            </div>

                            <div class="mb-4">
                                <label class="form-label">Imagen del Producto</label>
                                <input type="file" name="imagen" class="form-control mb-2" accept="image/*">
                                <small class="text-muted">Formatos aceptados: JPG, PNG, WEBP.</small>
                                
                                <?php if (isset($src) && $img): ?>
                                    <div class="mt-3">
                                        <p class="small text-muted mb-2">Imagen actual:</p>
                                        <img src="<?= $src ?>" class="img-thumbnail" style="max-height: 150px;">
                                    </div>
                                <?php endif; ?>
                            </div>
                            
                            <div class="d-grid gap-2">
                                <button type="submit" class="btn btn-bida">Guardar Producto</button>
                                <a href="productos.php" class="btn btn-link text-muted">Cancelar</a>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<!-- Modal Importar CSV -->
<div class="modal fade" id="modalImportar" tabindex="-1" aria-labelledby="modalImportarLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form action="importar_csv.php" method="POST" enctype="multipart/form-data">
                <div class="modal-header border-0 pb-0">
                    <h5 class="modal-title fw-bold text-success" id="modalImportarLabel">
                        <i class="fas fa-file-excel me-2"></i> Importar Masivamente
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body pt-3">
                    <p class="text-muted small mb-4">Sube un archivo Excel (.CSV) para crear múltiples productos a la vez. Opcionalmente, puedes subir un archivo comprimido .ZIP con las imágenes para vincularlas automáticamente.</p>
                    
                    <div class="mb-4">
                        <a href="descargar_plantilla.php" class="btn btn-sm btn-outline-primary w-100">
                            <i class="fas fa-download me-2"></i> Descargar Plantilla .CSV Oficial
                        </a>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label fw-bold">1. Archivo CSV (Obligatorio) <span class="text-danger">*</span></label>
                        <input type="file" name="archivo_csv" class="form-control bg-light" accept=".csv" required>
                        <small class="text-muted d-block mt-1">Con los datos: Nombre, Clave, Precio, Stock, Categoria, etc.</small>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold">2. Archivo ZIP con Fotos (Opcional)</label>
                        <input type="file" name="archivo_zip" class="form-control bg-light" accept=".zip">
                        <small class="text-muted d-block mt-1">Si en tu CSV escribiste "foto1.jpg", debes comprimir esa foto en este archivo ZIP para que el sistema las una.</small>
                    </div>
                </div>
                <div class="modal-footer border-0 p-3 bg-light rounded-bottom">
                    <button type="button" class="btn btn-link text-muted text-decoration-none" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-bida px-4 shadow-sm">
                        <i class="fas fa-cloud-upload-alt me-2"></i> Procesar Importación
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once 'includes/admin-footer.php'; ?>
