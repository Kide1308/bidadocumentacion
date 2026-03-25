<?php
ob_start();
$current_page = 'administradores';
$page_title = 'Gestión de Administradores';
require_once 'includes/admin-header.php';
require_once '../backend/config/database.php';

$database = new Database();
$conn = $database->getConnection();

$action = $_GET['action'] ?? 'list';
$success = $_GET['success'] ?? '';
$error = $_GET['error'] ?? '';

// === ACCIONES POST (Crear, Eliminar) ===
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action_post = $_POST['action'] ?? '';
    
    // Crear Administrador
    if ($action_post === 'create') {
        $nombre = trim($_POST['nombre'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $rol = trim($_POST['rol'] ?? 'admin');
        
        if (empty($nombre) || empty($email) || empty($password)) {
            $error = "Todos los campos obligatorios deben ser llenados.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "El formato de correo no es válido.";
        } elseif (strlen($password) < 6) {
            $error = "La contraseña debe tener al menos 6 caracteres.";
        } else {
            try {
                // Check si existe
                $stmt = $conn->prepare("SELECT id FROM administradores WHERE email = ?");
                $stmt->execute([$email]);
                if ($stmt->fetch()) {
                    $error = "Este correo ya está registrado como administrador.";
                } else {
                    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                    $stmt_ins = $conn->prepare("INSERT INTO administradores (nombre, email, password, rol, activo) VALUES (?, ?, ?, ?, 1)");
                    if ($stmt_ins->execute([$nombre, $email, $hashed_password, $rol])) {
                        header("Location: administradores.php?success=Administrador+creado+correctamente");
                        exit();
                    }
                }
            } catch (Exception $e) {
                $error = "Error al crear: " . $e->getMessage();
            }
        }
    }
    
    // Eliminar Administrador
    if ($action_post === 'delete') {
        $delete_id = intval($_POST['delete_id'] ?? 0);
        
        if ($delete_id === intval($_SESSION['admin_id'])) {
            $error = "No puedes eliminar tu propia cuenta mientras estás logueado.";
        } elseif ($delete_id === 1) {
            $error = "El administrador principal (creador) no puede ser eliminado por seguridad.";
        } elseif ($delete_id > 0) {
            try {
                // Soft delete (o hard delete) -> Usaremos Hard Delete para simplificar como seo_veamos
                $stmt_del = $conn->prepare("DELETE FROM administradores WHERE id = ?");
                if ($stmt_del->execute([$delete_id])) {
                    header("Location: administradores.php?success=Administrador+eliminado+correctamente");
                    exit();
                }
            } catch (Exception $e) {
                $error = "Error al eliminar: " . $e->getMessage();
            }
        }
    }
}

// === LECTURA DE DATOS ===
$admins = [];
if ($action === 'list') {
    try {
        $stmt = $conn->query("SELECT id, nombre, email, rol, activo, ultimo_acceso, created_at FROM administradores ORDER BY nombre ASC");
        $admins = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        $error = "Error al obtener administradores: " . $e->getMessage();
    }
}
?>

<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="mb-1">Equipo Administrativo</h2>
            <p class="text-muted">Gestiona el acceso al panel central de BIDA.</p>
        </div>
        <?php if ($action === 'list'): ?>
        <div>
            <a href="administradores.php?action=add" class="btn btn-bida">
                <i class="fas fa-user-plus me-2"></i> Nuevo Administrador
            </a>
        </div>
        <?php endif; ?>
    </div>

    <?php if ($success): ?>
        <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm" role="alert">
            <i class="fas fa-check-circle me-2"></i> <?= htmlspecialchars($success) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm" role="alert">
            <i class="fas fa-exclamation-circle me-2"></i> <?= htmlspecialchars($error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <?php if ($action === 'list'): ?>
        <!-- TABLA DE ADMINISTRADORES -->
        <div class="card stat-card p-0 overflow-hidden border-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="bg-light">
                        <tr>
                            <th class="ps-4">Usuario</th>
                            <th>Contacto</th>
                            <th>Rol</th>
                            <th>Último Acceso</th>
                            <th class="text-end pe-4">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($admins)): ?>
                            <tr>
                                <td colspan="5" class="text-center py-5 text-muted">No se encontraron administradores.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($admins as $admin): ?>
                            <tr>
                                <td class="ps-4">
                                    <div class="d-flex align-items-center">
                                        <div class="bg-light rounded-circle d-flex align-items-center justify-content-center text-success fw-bold me-3" style="width: 40px; height: 40px;">
                                            <?= strtoupper(substr($admin['nombre'], 0, 1)) ?>
                                        </div>
                                        <div>
                                            <div class="fw-bold"><?= htmlspecialchars($admin['nombre']) ?></div>
                                            <?php if ($admin['id'] == $_SESSION['admin_id']): ?>
                                                <span class="badge bg-success" style="font-size: 0.65rem;">TÚ</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <div class="text-muted small"><i class="fas fa-envelope me-1"></i> <?= htmlspecialchars($admin['email']) ?></div>
                                </td>
                                <td>
                                    <span class="badge bg-secondary text-capitalize"><?= htmlspecialchars($admin['rol']) ?></span>
                                </td>
                                <td>
                                    <?php if ($admin['ultimo_acceso']): ?>
                                        <div class="small fw-semibold"><?= date('d M Y, h:i a', strtotime($admin['ultimo_acceso'])) ?></div>
                                    <?php else: ?>
                                        <span class="text-muted small">Nunca</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end pe-4">
                                    <?php if ($admin['id'] == 1): ?>
                                        <button class="btn btn-sm btn-outline-secondary" disabled title="Propietario Principal (No eliminable)">
                                            <i class="fas fa-crown text-warning"></i>
                                        </button>
                                    <?php elseif ($admin['id'] != $_SESSION['admin_id']): ?>
                                    <form method="POST" action="administradores.php" style="display: inline;" onsubmit="return confirm('¿Estás seguro de que deseas eliminar permanentemente a este administrador? No podrá acceder al sistema.');">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="delete_id" value="<?= $admin['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Eliminar Administrador">
                                            <i class="fas fa-trash-alt"></i>
                                        </button>
                                    </form>
                                    <?php else: ?>
                                        <button class="btn btn-sm btn-outline-secondary" disabled title="No puedes eliminarte a ti mismo">
                                            <i class="fas fa-shield-alt"></i>
                                        </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php elseif ($action === 'add'): ?>
        <!-- FORMULARIO DE CREACIÓN -->
        <div class="row justify-content-center">
            <div class="col-md-8 col-lg-6">
                <div class="card stat-card border-0">
                    <div class="card-body p-4">
                        <h4 class="mb-4 text-success"><i class="fas fa-user-plus me-2"></i>Añadir Nuevo Administrador</h4>
                        <form method="POST" action="administradores.php">
                            <input type="hidden" name="action" value="create">
                            
                            <div class="mb-3">
                                <label class="form-label fw-bold">Nombre Completo <span class="text-danger">*</span></label>
                                <input type="text" name="nombre" class="form-control" required placeholder="Ej. Juan Pérez">
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label fw-bold">Correo Electrónico <span class="text-danger">*</span></label>
                                <input type="email" name="email" class="form-control" required placeholder="admin@bida.mx" autocomplete="new-password">
                            </div>
                            
                            <div class="mb-4">
                                <label class="form-label fw-bold">Rol en el Sistema</label>
                                <select name="rol" class="form-select border-success">
                                    <option value="admin">Administrador General</option>
                                    <option value="editor">Editor (Limitado)</option>
                                </select>
                            </div>
                            
                            <div class="mb-4">
                                <label class="form-label fw-bold">Contraseña Segura <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <input type="password" name="password" id="password" class="form-control" required minlength="6" autocomplete="new-password">
                                    <button class="btn btn-outline-secondary" type="button" onclick="togglePass()">
                                        <i class="fas fa-eye" id="eyeIcon"></i>
                                    </button>
                                </div>
                                <div class="form-text">Mínimo 6 caracteres. Mezcla letras y números para mayor seguridad.</div>
                            </div>
                            
                            <hr class="my-4 text-muted">
                            
                            <div class="d-flex justify-content-between">
                                <a href="administradores.php" class="btn btn-light"><i class="fas fa-arrow-left me-2"></i>Cancelar</a>
                                <button type="submit" class="btn btn-bida"><i class="fas fa-save me-2"></i>Registrar Administrador</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
        
        <script>
        function togglePass() {
            var input = document.getElementById("password");
            var icon = document.getElementById("eyeIcon");
            if (input.type === "password") {
                input.type = "text";
                icon.className = "fas fa-eye-slash";
            } else {
                input.type = "password";
                icon.className = "fas fa-eye";
            }
        }
        </script>
    <?php endif; ?>
</div>

<?php require_once 'includes/admin-footer.php'; ?>
