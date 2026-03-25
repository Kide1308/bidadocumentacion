<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200);
    exit();
}

// perfil.php - Página de perfil del usuario COMPLETA con integración Stripe
session_start();

// Verificar que el usuario esté logueado
if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php?redirect=perfil.php');
    exit();
}

require_once '../config/database.php';
require_once '../config/stripe_config.php'; // Usar el archivo de configuración

$database = new Database();
$conn = $database->getConnection();

$success = '';
$error = '';

// Obtener datos actuales del usuario
try {
    $stmt = $conn->prepare("SELECT * FROM clientes WHERE id = ?");
    $stmt->execute([$_SESSION['usuario_id']]);
    $usuario = $stmt->fetch();
    
    if (!$usuario) {
        session_destroy();
        header('Location: login.php');
        exit();
    }
} catch (Exception $e) {
    $error = 'Error al cargar perfil: ' . $e->getMessage();
    $usuario = [];
}

// Obtener direcciones del usuario
$direcciones = [];
try {
    $stmt = $conn->prepare("SELECT * FROM direcciones_envio WHERE id_cliente = ? AND activo = 1 ORDER BY es_principal DESC, created_at DESC");
    $stmt->execute([$_SESSION['usuario_id']]);
    $direcciones = $stmt->fetchAll();
} catch (Exception $e) {
    error_log("Error obteniendo direcciones: " . $e->getMessage());
}

// Procesar formularios solo para información personal, direcciones y contraseña
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'update_profile') {
        $nombre = trim($_POST['nombre'] ?? '');
        $telefono = trim($_POST['telefono'] ?? '');
        $direccion = trim($_POST['direccion'] ?? '');
        
        if (empty($nombre)) {
            $error = 'El nombre es requerido';
        } else {
            try {
                $stmt = $conn->prepare("UPDATE clientes SET nombre = ?, telefono = ?, direccion = ? WHERE id = ?");
                $stmt->execute([$nombre, $telefono, $direccion, $_SESSION['usuario_id']]);
                
                $_SESSION['usuario_nombre'] = $nombre;
                $success = 'Perfil actualizado correctamente';
                
                $usuario['nombre'] = $nombre;
                $usuario['telefono'] = $telefono;
                $usuario['direccion'] = $direccion;
                
            } catch (Exception $e) {
                $error = 'Error al actualizar perfil: ' . $e->getMessage();
            }
        }
    }
    
    elseif ($action === 'change_password') {
        $current_password = $_POST['current_password'] ?? '';
        $new_password = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        
        if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
            $error = 'Todos los campos de contraseña son requeridos';
        } elseif (strlen($new_password) < 6) {
            $error = 'La nueva contraseña debe tener al menos 6 caracteres';
        } elseif ($new_password !== $confirm_password) {
            $error = 'La nueva contraseña y su confirmación no coinciden';
        } elseif (!password_verify($current_password, $usuario['password'])) {
            $error = 'La contraseña actual es incorrecta';
        } else {
            try {
                $new_password_hash = password_hash($new_password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("UPDATE clientes SET password = ? WHERE id = ?");
                $stmt->execute([$new_password_hash, $_SESSION['usuario_id']]);
                
                $success = 'Contraseña actualizada correctamente';
                
            } catch (Exception $e) {
                $error = 'Error al cambiar contraseña: ' . $e->getMessage();
            }
        }
    }
    
    elseif ($action === 'add_address') {
        $nombre_direccion = trim($_POST['nombre_direccion'] ?? '');
        $nombre_destinatario = trim($_POST['nombre_destinatario'] ?? '');
        $telefono_contacto = trim($_POST['telefono_contacto'] ?? '');
        $calle_numero = trim($_POST['calle_numero'] ?? '');
        $colonia = trim($_POST['colonia'] ?? '');
        $ciudad = trim($_POST['ciudad'] ?? '');
        $estado = trim($_POST['estado'] ?? '');
        $codigo_postal = trim($_POST['codigo_postal'] ?? '');
        $referencias = trim($_POST['referencias'] ?? '');
        $es_principal = isset($_POST['es_principal_dir']) ? 1 : 0;
        
        if (empty($nombre_direccion) || empty($nombre_destinatario) || empty($calle_numero) || empty($ciudad) || empty($estado)) {
            $error = 'Los campos marcados son requeridos';
        } else {
            try {
                if ($es_principal) {
                    $stmt = $conn->prepare("UPDATE direcciones_envio SET es_principal = 0 WHERE id_cliente = ?");
                    $stmt->execute([$_SESSION['usuario_id']]);
                }
                
                $stmt = $conn->prepare("
                    INSERT INTO direcciones_envio (id_cliente, nombre_direccion, nombre_destinatario, telefono_contacto, calle_numero, colonia, ciudad, estado, codigo_postal, referencias, es_principal) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$_SESSION['usuario_id'], $nombre_direccion, $nombre_destinatario, $telefono_contacto, $calle_numero, $colonia, $ciudad, $estado, $codigo_postal, $referencias, $es_principal]);
                
                $success = 'Dirección agregada correctamente';
                
                $stmt = $conn->prepare("SELECT * FROM direcciones_envio WHERE id_cliente = ? AND activo = 1 ORDER BY es_principal DESC, created_at DESC");
                $stmt->execute([$_SESSION['usuario_id']]);
                $direcciones = $stmt->fetchAll();
                
            } catch (Exception $e) {
                $error = 'Error al agregar dirección: ' . $e->getMessage();
            }
        }
    }
    
    elseif ($action === 'delete_address' && isset($_POST['id_direccion'])) {
        try {
            $stmt = $conn->prepare("UPDATE direcciones_envio SET activo = 0 WHERE id = ? AND id_cliente = ?");
            $stmt->execute([$_POST['id_direccion'], $_SESSION['usuario_id']]);
            $success = 'Dirección eliminada';
            
            $stmt = $conn->prepare("SELECT * FROM direcciones_envio WHERE id_cliente = ? AND activo = 1 ORDER BY es_principal DESC, created_at DESC");
            $stmt->execute([$_SESSION['usuario_id']]);
            $direcciones = $stmt->fetchAll();
        } catch (Exception $e) {
            $error = 'Error al eliminar dirección';
        }
    }
}

// Obtener estadísticas del usuario
$stats = [
    'pedidos_total' => 0,
    'pedidos_pendientes' => 0,
    'total_gastado' => 0,
    'items_carrito' => 0
];

try {
    $stmt = $conn->prepare("SELECT COALESCE(SUM(cantidad), 0) as total FROM carrito_compras WHERE id_cliente = ?");
    $stmt->execute([$_SESSION['usuario_id']]);
    $result = $stmt->fetch();
    $stats['items_carrito'] = $result['total'];
} catch (Exception $e) {
    error_log("Error obteniendo estadísticas: " . $e->getMessage());
}

// Obtener configuración de Stripe
$stripe_config = getStripeConfig();
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mi Perfil - Bida</title>
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <!-- Stripe JavaScript SDK -->
    <script src="https://js.stripe.com/v3/"></script>
    
    <style>
        .profile-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 60px 0 40px 0;
        }
        
        .profile-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            padding: 30px;
            margin-bottom: 30px;
            transition: all 0.3s ease;
        }
        
        .profile-card:hover {
            box-shadow: 0 8px 25px rgba(0,0,0,0.15);
        }
        
        .avatar {
            width: 120px;
            height: 120px;
            background: linear-gradient(45deg, #667eea, #764ba2);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 3rem;
            color: white;
            margin: 0 auto 20px auto;
        }
        
        .payment-card, .address-card {
            border: 2px solid #e9ecef;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 15px;
            position: relative;
            transition: all 0.3s ease;
        }
        
        .payment-card:hover, .address-card:hover {
            border-color: #667eea;
            box-shadow: 0 4px 15px rgba(102, 126, 234, 0.1);
        }
        
        .payment-card.principal, .address-card.principal {
            border-color: #28a745;
            background: linear-gradient(135deg, #f8fff9 0%, #e8f5e8 100%);
        }
        
        .principal-badge {
            position: absolute;
            top: 10px;
            right: 10px;
            background: #28a745;
            color: white;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 0.75rem;
            font-weight: bold;
        }
        
        .card-brand {
            font-weight: bold;
            color: #667eea;
        }
        
        .btn-update {
            background: linear-gradient(45deg, #667eea, #764ba2);
            border: none;
            border-radius: 10px;
            padding: 12px 25px;
            font-weight: bold;
            transition: all 0.3s ease;
            color: white;
        }
        
        .btn-update:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
            color: white;
        }
        
        .section-title {
            color: #333;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid #f0f0f0;
        }
        
        .modal-content {
            border-radius: 15px;
        }
        
        .form-control {
            border-radius: 10px;
            border: 2px solid #e9ecef;
            padding: 12px 15px;
            transition: all 0.3s ease;
        }
        
        .form-control:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 0.2rem rgba(102, 126, 234, 0.25);
        }
        
        .stat-card {
            background: linear-gradient(45deg, #f8f9fa, #e9ecef);
            border-radius: 10px;
            padding: 20px;
            text-align: center;
            height: 100%;
            border: none;
            transition: all 0.3s ease;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        
        .stat-number {
            font-size: 2rem;
            font-weight: bold;
            color: #667eea;
        }
        
        .password-toggle {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            border: none;
            background: none;
            color: #6c757d;
            cursor: pointer;
        }
        
        .breadcrumb {
            background: none;
            margin-bottom: 0;
        }
        
        .nav-tabs .nav-link {
            border-radius: 10px 10px 0 0;
            border: none;
            color: #667eea;
            font-weight: bold;
        }
        
        .nav-tabs .nav-link.active {
            background: #667eea;
            color: white;
        }
        
        /* Estilos adicionales para la integración con Stripe */
        .stripe-mode-badge {
            background: #17a2b8;
            color: white;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 0.7rem;
            font-weight: bold;
            margin-left: 10px;
        }

        .stripe-mode-badge.production {
            background: #28a745;
        }

        .stripe-mode-badge.sandbox {
            background: #ffc107;
            color: #212529;
        }

        .stripe-element {
            background: white;
            padding: 15px;
            border-radius: 8px;
            border: 2px solid #dee2e6;
            margin-bottom: 15px;
            transition: all 0.3s ease;
        }

        .stripe-element:hover,
        .stripe-element:focus-within {
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }

        .stripe-element.StripeElement--invalid {
            border-color: #dc3545;
        }

        .stripe-element.StripeElement--complete {
            border-color: #28a745;
        }

        .stripe-error {
            color: #dc3545;
            font-size: 0.875rem;
            margin-top: 5px;
        }

        .stripe-success {
            color: #28a745;
            font-size: 0.875rem;
            margin-top: 5px;
        }

        .payment-method-icons {
            display: flex;
            gap: 10px;
            align-items: center;
            margin-top: 15px;
        }
        
        @media (max-width: 768px) {
            .profile-header {
                padding: 40px 0 20px 0;
            }
            
            .profile-card {
                padding: 20px;
                margin-bottom: 20px;
            }
            
            .avatar {
                width: 80px;
                height: 80px;
                font-size: 2rem;
            }
        }
    </style>
</head>
<body>
    <!-- Navegación -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark sticky-top">
        <div class="container">
            <a class="navbar-brand" href="index.php">
                <i class="fas fa-crown me-2"></i> Bida
            </a>
            
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav me-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="index.php">Inicio</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="productos.php">Productos</a>
                    </li>
                </ul>
                
                <ul class="navbar-nav">
                    <li class="nav-item">
                        <a class="nav-link" href="carrito.php">
                            <i class="fas fa-shopping-cart"></i> Carrito
                            <span class="badge bg-danger d-none" id="cart-count">0</span>
                        </a>
                    </li>
                    
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">
                            <i class="fas fa-user"></i> <?= htmlspecialchars($_SESSION['usuario_nombre']) ?>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item active" href="perfil.php">Mi Perfil</a></li>
                            <li><a class="dropdown-item" href="mis_pedidos.php">Mis Pedidos</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="#" onclick="cerrarSesion()">Cerrar Sesión</a></li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Header del perfil -->
    <section class="profile-header">
        <div class="container">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="index.php" class="text-light">Inicio</a></li>
                    <li class="breadcrumb-item active text-light">Mi Perfil</li>
                </ol>
            </nav>
            
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h1 class="display-5 mb-3">
                        <i class="fas fa-user-circle me-3"></i> Mi Perfil
                    </h1>
                    <p class="lead">Gestiona tu información personal, métodos de pago y direcciones</p>
                </div>
                <div class="col-md-4 text-md-end">
                    <div class="avatar">
                        <?= strtoupper(substr($usuario['nombre'] ?? 'U', 0, 1)) ?>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Contenido del perfil -->
    <section class="py-5">
        <div class="container">
            <!-- Alertas -->
            <?php if ($success): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fas fa-check-circle"></i> <?= htmlspecialchars($success) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($error) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <div class="row">
                <!-- Panel izquierdo - Información del usuario -->
                <div class="col-lg-4">
                    <!-- Información básica -->
                    <div class="profile-card">
                        <div class="text-center mb-4">
                            <div class="avatar" style="margin: 0 auto 20px auto;">
                                <?= strtoupper(substr($usuario['nombre'] ?? 'U', 0, 1)) ?>
                            </div>
                            <h4><?= htmlspecialchars($usuario['nombre'] ?? '') ?></h4>
                            <p class="text-muted"><?= htmlspecialchars($usuario['email'] ?? '') ?></p>
                            <small class="text-muted">
                                Miembro desde: <?= date('d/m/Y', strtotime($usuario['created_at'] ?? 'now')) ?>
                            </small>
                        </div>
                        
                        <div class="info-item">
                            <strong><i class="fas fa-phone me-2"></i> Teléfono:</strong><br>
                            <span class="text-muted">
                                <?= $usuario['telefono'] ? htmlspecialchars($usuario['telefono']) : 'No especificado' ?>
                            </span>
                        </div>
                        
                        <div class="info-item">
                            <strong><i class="fas fa-shield-alt me-2"></i> Estado:</strong><br>
                            <span class="badge bg-success">Cuenta Activa</span>
                        </div>
                    </div>

                    <!-- Estadísticas -->
                    <div class="profile-card">
                        <h5 class="section-title">
                            <i class="fas fa-chart-bar"></i> Mis Estadísticas
                        </h5>
                        
                        <div class="row g-3">
                            <div class="col-6">
                                <div class="stat-card">
                                    <div class="stat-number"><?= $stats['pedidos_total'] ?></div>
                                    <small class="text-muted">Pedidos Total</small>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="stat-card">
                                    <div class="stat-number"><?= $stats['items_carrito'] ?></div>
                                    <small class="text-muted">En Carrito</small>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="stat-card">
                                    <div class="stat-number">$<?= number_format($stats['total_gastado'], 0) ?></div>
                                    <small class="text-muted">Total Gastado</small>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="stat-card">
                                    <div class="stat-number" id="payment-methods-count">0</div>
                                    <small class="text-muted">Métodos Pago</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Panel derecho - Pestañas de gestión -->
                <div class="col-lg-8">
                    <!-- Pestañas de navegación -->
                    <ul class="nav nav-tabs mb-4" id="profileTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active" id="personal-tab" data-bs-toggle="tab" data-bs-target="#personal" type="button" role="tab">
                                <i class="fas fa-user"></i> Información Personal
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="payment-tab" data-bs-toggle="tab" data-bs-target="#payment" type="button" role="tab">
                                <i class="fas fa-credit-card"></i> Métodos de Pago
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="addresses-tab" data-bs-toggle="tab" data-bs-target="#addresses" type="button" role="tab">
                                <i class="fas fa-map-marker-alt"></i> Direcciones
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="security-tab" data-bs-toggle="tab" data-bs-target="#security" type="button" role="tab">
                                <i class="fas fa-shield-alt"></i> Seguridad
                            </button>
                        </li>
                    </ul>

                    <!-- Contenido de las pestañas -->
                    <div class="tab-content" id="profileTabContent">
                        <!-- Información Personal -->
                        <div class="tab-pane fade show active" id="personal" role="tabpanel">
                            <div class="profile-card">
                                <h5 class="section-title">
                                    <i class="fas fa-edit"></i> Editar Información Personal
                                </h5>
                                
                                <form method="POST" action="" id="profileForm">
                                    <input type="hidden" name="action" value="update_profile">
                                    
                                    <div class="row">
                                        <div class="col-12 mb-3">
                                            <label for="nombre" class="form-label">
                                                <i class="fas fa-user"></i> Nombre Completo *
                                            </label>
                                            <input type="text" class="form-control" id="nombre" name="nombre" 
                                                   value="<?= htmlspecialchars($usuario['nombre'] ?? '') ?>" 
                                                   required maxlength="100">
                                        </div>
                                        
                                        <div class="col-md-6 mb-3">
                                            <label for="email_display" class="form-label">
                                                <i class="fas fa-envelope"></i> Correo Electrónico
                                            </label>
                                            <input type="email" class="form-control" id="email_display" 
                                                   value="<?= htmlspecialchars($usuario['email'] ?? '') ?>" 
                                                   readonly disabled>
                                            <small class="text-muted">
                                                Para cambiar tu email, contacta al administrador
                                            </small>
                                        </div>
                                        
                                        <div class="col-md-6 mb-3">
                                            <label for="telefono" class="form-label">
                                                <i class="fas fa-phone"></i> Teléfono
                                            </label>
                                            <input type="tel" class="form-control" id="telefono" name="telefono" 
                                                   value="<?= htmlspecialchars($usuario['telefono'] ?? '') ?>" 
                                                   maxlength="20" placeholder="555-0123">
                                        </div>
                                        
                                        <div class="col-12 mb-4">
                                            <label for="direccion" class="form-label">
                                                <i class="fas fa-map-marker-alt"></i> Dirección General
                                            </label>
                                            <textarea class="form-control" id="direccion" name="direccion" 
                                                      rows="3" maxlength="200" 
                                                      placeholder="Tu dirección general..."><?= htmlspecialchars($usuario['direccion'] ?? '') ?></textarea>
                                            <small class="text-muted">Nota: También puedes gestionar direcciones específicas en la pestaña "Direcciones"</small>
                                        </div>
                                    </div>
                                    
                                    <button type="submit" class="btn btn-update">
                                        <i class="fas fa-save"></i> Actualizar Información
                                    </button>
                                </form>
                            </div>
                        </div>

                        <!-- Métodos de Pago con Stripe -->
                        <div class="tab-pane fade" id="payment" role="tabpanel">
                            <div class="profile-card">
                                <div class="d-flex justify-content-between align-items-center mb-4">
                                    <h5 class="section-title mb-0">
                                        <i class="fas fa-credit-card"></i> Mis Métodos de Pago
                                        <span class="stripe-mode-badge <?= STRIPE_MODE === 'PRODUCCIÓN' ? 'production' : 'sandbox' ?>">
                                            <?= STRIPE_MODE ?>
                                        </span>
                                    </h5>
                                    <button class="btn btn-update" onclick="addNewPaymentMethod()">
                                        <i class="fas fa-plus"></i> Agregar Tarjeta
                                    </button>
                                </div>
                                
                                <!-- Lista de métodos de pago -->
                                <div id="payment-methods-list">
                                    <div class="text-center py-5" id="loading-payment-methods">
                                        <i class="fas fa-spinner fa-spin fa-2x text-muted"></i>
                                        <p class="text-muted mt-2">Cargando métodos de pago...</p>
                                    </div>
                                </div>
                                
                                <!-- Información de seguridad -->
                                <div class="alert alert-info mt-4">
                                    <i class="fas fa-shield-alt"></i>
                                    <strong>Seguridad garantizada:</strong> Tus datos de tarjeta están protegidos por Stripe, 
                                    líder mundial en seguridad de pagos. Nosotros nunca almacenamos información sensible de tarjetas.
                                </div>
                            </div>
                        </div>
                <!-- Direcciones -->
                        <div class="tab-pane fade" id="addresses" role="tabpanel">
                            <div class="profile-card">
                                <div class="d-flex justify-content-between align-items-center mb-4">
                                    <h5 class="section-title mb-0">
                                        <i class="fas fa-map-marker-alt"></i> Mis Direcciones de Envío
                                    </h5>
                                    <button class="btn btn-update" data-bs-toggle="modal" data-bs-target="#addAddressModal">
                                        <i class="fas fa-plus"></i> Agregar Dirección
                                    </button>
                                </div>
                                
                                <?php if (count($direcciones) > 0): ?>
                                    <?php foreach ($direcciones as $direccion): ?>
                                        <div class="address-card <?= $direccion['es_principal'] ? 'principal' : '' ?>">
                                            <?php if ($direccion['es_principal']): ?>
                                                <div class="principal-badge">
                                                    <i class="fas fa-star"></i> Principal
                                                </div>
                                            <?php endif; ?>
                                            
                                            <div class="row align-items-center">
                                                <div class="col-md-8">
                                                    <div class="d-flex align-items-center mb-2">
                                                        <i class="fas fa-home fa-2x me-3 text-success"></i>
                                                        <div>
                                                            <h6 class="mb-0"><?= htmlspecialchars($direccion['nombre_direccion']) ?></h6>
                                                            <small class="text-muted"><?= htmlspecialchars($direccion['nombre_destinatario']) ?></small>
                                                        </div>
                                                    </div>
                                                    <p class="mb-1">
                                                        <?= htmlspecialchars($direccion['calle_numero']) ?><br>
                                                        <?php if ($direccion['colonia']): ?>
                                                            <?= htmlspecialchars($direccion['colonia']) ?>, 
                                                        <?php endif; ?>
                                                        <?= htmlspecialchars($direccion['ciudad']) ?>, <?= htmlspecialchars($direccion['estado']) ?>
                                                        <?php if ($direccion['codigo_postal']): ?>
                                                            - CP <?= htmlspecialchars($direccion['codigo_postal']) ?>
                                                        <?php endif; ?>
                                                    </p>
                                                    <?php if ($direccion['telefono_contacto']): ?>
                                                        <small class="text-muted">
                                                            <i class="fas fa-phone"></i> <?= htmlspecialchars($direccion['telefono_contacto']) ?>
                                                        </small>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="col-md-4 text-end">
                                                    <form method="POST" style="display: inline;">
                                                        <input type="hidden" name="action" value="delete_address">
                                                        <input type="hidden" name="id_direccion" value="<?= $direccion['id'] ?>">
                                                        <button type="submit" class="btn btn-outline-danger btn-sm" 
                                                                onclick="return confirm('¿Eliminar esta dirección?')">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="text-center py-5">
                                        <i class="fas fa-map-marker-alt fa-3x text-muted mb-3"></i>
                                        <h5>No tienes direcciones registradas</h5>
                                        <p class="text-muted">Agrega direcciones para facilitar tus envíos</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Seguridad -->
                        <div class="tab-pane fade" id="security" role="tabpanel">
                            <div class="profile-card">
                                <h5 class="section-title">
                                    <i class="fas fa-lock"></i> Cambiar Contraseña
                                </h5>
                                
                                <form method="POST" action="" id="passwordForm">
                                    <input type="hidden" name="action" value="change_password">
                                    
                                    <div class="row">
                                        <div class="col-12 mb-3">
                                            <label for="current_password" class="form-label">
                                                <i class="fas fa-key"></i> Contraseña Actual *
                                            </label>
                                            <div class="position-relative">
                                                <input type="password" class="form-control" id="current_password" 
                                                       name="current_password" required>
                                                <button type="button" class="password-toggle" onclick="togglePassword('current_password')">
                                                    <i class="fas fa-eye" id="current_password-icon"></i>
                                                </button>
                                            </div>
                                        </div>
                                        
                                        <div class="col-md-6 mb-3">
                                            <label for="new_password" class="form-label">
                                                <i class="fas fa-lock"></i> Nueva Contraseña *
                                            </label>
                                            <div class="position-relative">
                                                <input type="password" class="form-control" id="new_password" 
                                                       name="new_password" required minlength="6">
                                                <button type="button" class="password-toggle" onclick="togglePassword('new_password')">
                                                    <i class="fas fa-eye" id="new_password-icon"></i>
                                                </button>
                                            </div>
                                            <small class="text-muted">Mínimo 6 caracteres</small>
                                        </div>
                                        
                                        <div class="col-md-6 mb-4">
                                            <label for="confirm_password" class="form-label">
                                                <i class="fas fa-lock"></i> Confirmar Nueva Contraseña *
                                            </label>
                                            <div class="position-relative">
                                                <input type="password" class="form-control" id="confirm_password" 
                                                       name="confirm_password" required minlength="6">
                                                <button type="button" class="password-toggle" onclick="togglePassword('confirm_password')">
                                                    <i class="fas fa-eye" id="confirm_password-icon"></i>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <button type="submit" class="btn btn-warning">
                                        <i class="fas fa-shield-alt"></i> Cambiar Contraseña
                                    </button>
                                </form>
                            </div>

                            <!-- Acciones de cuenta -->
                            <div class="profile-card">
                                <h5 class="section-title">
                                    <i class="fas fa-cog"></i> Acciones de Cuenta
                                </h5>
                                
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <a href="carrito.php" class="btn btn-outline-primary w-100">
                                            <i class="fas fa-shopping-cart"></i> Ver Mi Carrito
                                        </a>
                                    </div>
                                    <div class="col-md-6">
                                        <a href="mis_pedidos.php" class="btn btn-outline-info w-100">
                                            <i class="fas fa-history"></i> Historial de Pedidos
                                        </a>
                                    </div>
                                    <div class="col-md-6">
                                        <a href="productos.php" class="btn btn-outline-success w-100">
                                            <i class="fas fa-shopping-bag"></i> Continuar Comprando
                                        </a>
                                    </div>
                                    <div class="col-md-6">
                                        <button onclick="cerrarSesion()" class="btn btn-outline-danger w-100">
                                            <i class="fas fa-sign-out-alt"></i> Cerrar Sesión
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Modal para agregar método de pago con Stripe -->
    <div class="modal fade" id="addStripePaymentModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-credit-card"></i> Agregar Método de Pago
                        <span class="stripe-mode-badge <?= STRIPE_MODE === 'PRODUCCIÓN' ? 'production' : 'sandbox' ?>">
                            Procesado por Stripe
                        </span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="stripe-payment-form">
                        <div class="row">
                            <div class="col-md-8">
                                <label for="card-element-profile" class="form-label">
                                    <i class="fas fa-credit-card"></i> Información de la Tarjeta
                                </label>
                                <div id="card-element-profile" class="stripe-element">
                                    <!-- Stripe Elements insertará aquí los campos -->
                                </div>
                                <div id="card-errors-profile" class="stripe-error" role="alert"></div>
                                <div id="card-success-profile" class="stripe-success" style="display: none;"></div>
                            </div>
                            <div class="col-md-4">
                                <h6>Métodos aceptados:</h6>
                                <div class="payment-method-icons">
                                    <i class="fab fa-cc-visa fa-2x text-primary" title="Visa"></i>
                                    <i class="fab fa-cc-mastercard fa-2x text-warning" title="Mastercard"></i>
                                    <i class="fab fa-cc-amex fa-2x text-info" title="American Express"></i>
                                </div>
                                
                                <?php if (STRIPE_MODE !== 'PRODUCCIÓN'): ?>
                                    <div class="mt-3">
                                        <small class="text-info">
                                            <i class="fas fa-info-circle"></i>
                                            <strong>Modo de prueba:</strong><br>
                                            Visa: 4242 4242 4242 4242<br>
                                            CVV: cualquier 3 dígitos<br>
                                            Fecha: cualquier fecha futura
                                        </small>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <hr>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="card-alias" class="form-label">
                                    <i class="fas fa-tag"></i> Nombre/Alias para la tarjeta
                                </label>
                                <input type="text" class="form-control" id="card-alias" 
                                       placeholder="Ej: Mi tarjeta principal" maxlength="50">
                                <small class="text-muted">Opcional: Te ayuda a identificar la tarjeta</small>
                            </div>
                            <div class="col-md-6 mb-3 d-flex align-items-end">
                                <div class="form-check">
                                    <input type="checkbox" class="form-check-input" id="set-as-primary">
                                    <label class="form-check-label" for="set-as-primary">
                                        <strong>Establecer como método principal</strong>
                                    </label>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-update" id="save-payment-method" disabled>
                        <i class="fas fa-spinner fa-spin d-none"></i>
                        <span class="btn-text">Guardar Método de Pago</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal para agregar dirección -->
    <div class="modal fade" id="addAddressModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-map-marker-alt"></i> Agregar Dirección
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" id="addressForm">
                    <input type="hidden" name="action" value="add_address">
                    <div class="modal-body">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="nombre_direccion" class="form-label">Nombre de la Dirección *</label>
                                <input type="text" class="form-control" name="nombre_direccion" 
                                       placeholder="Ej: Casa, Oficina" required>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label for="nombre_destinatario" class="form-label">Nombre del Destinatario *</label>
                                <input type="text" class="form-control" name="nombre_destinatario" 
                                       placeholder="Quien recibirá el paquete" required>
                            </div>
                            
                            <div class="col-12 mb-3">
                                <label for="calle_numero" class="form-label">Calle y Número *</label>
                                <input type="text" class="form-control" name="calle_numero" 
                                       placeholder="Ej: Av. Insurgentes Sur 123" required>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label for="colonia" class="form-label">Colonia</label>
                                <input type="text" class="form-control" name="colonia" 
                                       placeholder="Ej: Roma Norte">
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label for="codigo_postal" class="form-label">Código Postal</label>
                                <input type="text" class="form-control" name="codigo_postal" 
                                       placeholder="Ej: 06700" maxlength="5">
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label for="ciudad" class="form-label">Ciudad *</label>
                                <input type="text" class="form-control" name="ciudad" 
                                       placeholder="Ej: Ciudad de México" required>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label for="estado" class="form-label">Estado *</label>
                                <select class="form-select" name="estado" required>
                                    <option value="">Seleccionar estado</option>
                                    <option value="CDMX">Ciudad de México</option>
                                    <option value="México">Estado de México</option>
                                    <option value="Jalisco">Jalisco</option>
                                    <option value="Nuevo León">Nuevo León</option>
                                    <option value="Puebla">Puebla</option>
                                    <option value="Guanajuato">Guanajuato</option>
                                    <option value="Veracruz">Veracruz</option>
                                    <option value="Michoacán">Michoacán</option>
                                    <option value="Oaxaca">Oaxaca</option>
                                    <option value="Chiapas">Chiapas</option>
                                    <option value="Guerrero">Guerrero</option>
                                    <option value="Tamaulipas">Tamaulipas</option>
                                    <option value="Baja California">Baja California</option>
                                    <option value="Sinaloa">Sinaloa</option>
                                    <option value="Coahuila">Coahuila</option>
                                    <option value="Hidalgo">Hidalgo</option>
                                    <option value="Sonora">Sonora</option>
                                    <option value="San Luis Potosí">San Luis Potosí</option>
                                    <option value="Tabasco">Tabasco</option>
                                    <option value="Yucatán">Yucatán</option>
                                    <option value="Querétaro">Querétaro</option>
                                    <option value="Morelos">Morelos</option>
                                    <option value="Durango">Durango</option>
                                    <option value="Zacatecas">Zacatecas</option>
                                    <option value="Quintana Roo">Quintana Roo</option>
                                    <option value="Tlaxcala">Tlaxcala</option>
                                    <option value="Aguascalientes">Aguascalientes</option>
                                    <option value="Nayarit">Nayarit</option>
                                    <option value="Campeche">Campeche</option>
                                    <option value="Baja California Sur">Baja California Sur</option>
                                    <option value="Colima">Colima</option>
                                </select>
                            </div>
                            
                            <div class="col-12 mb-3">
                                <label for="telefono_contacto" class="form-label">Teléfono de Contacto</label>
                                <input type="tel" class="form-control" name="telefono_contacto" 
                                       placeholder="Para coordinación de entrega">
                            </div>
                            
                            <div class="col-12 mb-3">
                                <label for="referencias" class="form-label">Referencias</label>
                                <textarea class="form-control" name="referencias" rows="3"
                                         placeholder="Ej: Casa azul, entre calles X y Y, edificio 3 piso 2"></textarea>
                            </div>
                            
                            <div class="col-12">
                                <div class="form-check">
                                    <input type="checkbox" class="form-check-input" name="es_principal_dir" id="es_principal_dir">
                                    <label class="form-check-label" for="es_principal_dir">
                                        Establecer como dirección principal
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-update">
                            <i class="fas fa-save"></i> Guardar Dirección
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <footer class="bg-dark text-light py-4">
        <div class="container text-center">
            <p class="mb-0">
                <a href="index.php" class="text-light text-decoration-none">
                    <i class="fas fa-crown me-2"></i> Bida
                </a>
                - "Descubre lo nuevo, siente la diferencia"
            </p>
        </div>
    </footer>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- Carrito JS -->
    <script src="assets/js/carrito.js"></script>
    
    <script>
        // ===== VARIABLES GLOBALES PARA STRIPE PAYMENT METHODS =====
        let stripeProfile = null;
        let elementsProfile = null;
        let cardElementProfile = null;
        let currentSetupIntent = null;
        let paymentMethodsLoaded = false;

        // ===== INICIALIZACIÓN =====
        document.addEventListener('DOMContentLoaded', function() {
            // Cuando se hace clic en la pestaña de métodos de pago
            const paymentTab = document.getElementById('payment-tab');
            if (paymentTab) {
                paymentTab.addEventListener('click', function() {
                    if (!paymentMethodsLoaded) {
                        initializeStripeProfile();
                        loadPaymentMethods();
                        paymentMethodsLoaded = true;
                    }
                });
            }
        });

        // ===== INICIALIZAR STRIPE PARA EL PERFIL =====
        async function initializeStripeProfile() {
            try {
                // Obtener clave pública de Stripe
                const response = await fetch('api/stripe_payment_methods.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: 'action=validate_setup'
                });
                
                const data = await response.json();
                
                if (data.success) {
                    // Inicializar Stripe
                    stripeProfile = Stripe('<?= $stripe_config['public_key'] ?>');
                    elementsProfile = stripeProfile.elements({
                        locale: 'es'
                    });
                    
                    console.log('Stripe inicializado para perfil en modo:', data.data.environment);
                } else {
                    throw new Error(data.message);
                }
            } catch (error) {
                console.error('Error inicializando Stripe:', error);
                showPaymentError('Error de configuración: ' + error.message);
            }
        }

        // ===== CARGAR MÉTODOS DE PAGO =====
        async function loadPaymentMethods() {
            try {
                const response = await fetch('api/stripe_payment_methods.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: 'action=get_payment_methods'
                });
                
                const data = await response.json();
                
                if (data.success) {
                    displayPaymentMethods(data.data);
                    updatePaymentMethodsCount(data.data.length);
                } else {
                    throw new Error(data.message);
                }
            } catch (error) {
                console.error('Error cargando métodos de pago:', error);
                document.getElementById('payment-methods-list').innerHTML = `
                    <div class="alert alert-danger">
                        <i class="fas fa-exclamation-triangle"></i>
                        Error cargando métodos de pago: ${error.message}
                    </div>
                `;
            }
        }

        // ===== MOSTRAR MÉTODOS DE PAGO =====
        function displayPaymentMethods(methods) {
            const container = document.getElementById('payment-methods-list');
            
            if (!methods || methods.length === 0) {
                container.innerHTML = `
                    <div class="text-center py-5">
                        <i class="fas fa-credit-card fa-3x text-muted mb-3"></i>
                        <h5>No tienes métodos de pago registrados</h5>
                        <p class="text-muted">Agrega una tarjeta para realizar compras más rápido</p>
                        <button class="btn btn-update" onclick="addNewPaymentMethod()">
                            <i class="fas fa-plus"></i> Agregar Primera Tarjeta
                        </button>
                    </div>
                `;
                return;
            }
            
            let html = '';
            methods.forEach(method => {
                const isStripe = method.verified_with_stripe == 1;
                const cardBrand = method.stripe_card_brand || method.nombre_tarjeta;
                const last4 = method.ultimos_4_digitos;
                const expMonth = method.card_exp_month || method.mes_expiracion;
                const expYear = method.card_exp_year || method.ano_expiracion;
                const isPrimary = method.es_principal == 1;
                
                html += `
                    <div class="payment-card ${isPrimary ? 'principal' : ''}" data-method-id="${method.id}">
                        ${isPrimary ? '<div class="principal-badge"><i class="fas fa-star"></i> Principal</div>' : ''}
                        
                        <div class="row align-items-center">
                            <div class="col-md-8">
                                <div class="d-flex align-items-center mb-2">
                                    ${isStripe ? 
                                        '<i class="fab fa-stripe fa-2x me-3" style="color: #635bff;" title="Procesado por Stripe"></i>' :
                                        '<i class="fas fa-credit-card fa-2x me-3 text-primary"></i>'
                                    }
                                    <div>
                                        <h6 class="mb-0 card-brand">
                                            ${cardBrand.charAt(0).toUpperCase() + cardBrand.slice(1)} •••• ${last4}
                                            ${isStripe ? '<span class="badge bg-success ms-2">Verificada</span>' : '<span class="badge bg-warning ms-2">Local</span>'}
                                        </h6>
                                        <small class="text-muted">
                                            ${method.nombre_titular || 'Sin nombre registrado'}
                                        </small>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-6">
                                        <small class="text-muted">
                                            <strong>Expira:</strong> ${String(expMonth).padStart(2, '0')}/${expYear}
                                        </small>
                                    </div>
                                    <div class="col-6">
                                        <small class="text-muted">
                                            <strong>Agregada:</strong> ${new Date(method.created_at).toLocaleDateString('es-MX')}
                                        </small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4 text-end">
                                <div class="btn-group" role="group">
                                    ${!isPrimary ? `
                                        <button type="button" class="btn btn-outline-primary btn-sm" 
                                                onclick="setPrimaryMethod(${method.id})" title="Establecer como principal">
                                            <i class="fas fa-star"></i>
                                        </button>
                                    ` : ''}
                                    <button type="button" class="btn btn-outline-danger btn-sm" 
                                            onclick="deletePaymentMethod(${method.id})" title="Eliminar">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                `;
            });
            
            container.innerHTML = html;
        }

        // ===== AGREGAR NUEVO MÉTODO DE PAGO =====
        async function addNewPaymentMethod() {
            try {
                if (!stripeProfile) {
                    await initializeStripeProfile();
                }
                
                // Crear Setup Intent
                const response = await fetch('api/stripe_payment_methods.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: 'action=create_setup_intent'
                });
                
                const data = await response.json();
                
                if (data.success) {
                    currentSetupIntent = data.data;
                    
                    // Mostrar modal
                    const modal = new bootstrap.Modal(document.getElementById('addStripePaymentModal'));
                    modal.show();
                    
                    // Configurar Stripe Elements cuando el modal se abra completamente
                    document.getElementById('addStripePaymentModal').addEventListener('shown.bs.modal', function() {
                        setupStripeElements();
                    }, { once: true });
                    
                } else {
                    throw new Error(data.message);
                }
            } catch (error) {
                console.error('Error creando Setup Intent:', error);
                showPaymentError('Error al inicializar el formulario: ' + error.message);
            }
        }

        // ===== CONFIGURAR ELEMENTOS DE STRIPE =====
        function setupStripeElements() {
            if (cardElementProfile) {
                cardElementProfile.unmount();
            }
            
            // Crear elemento de tarjeta
            cardElementProfile = elementsProfile.create('card', {
                style: {
                    base: {
                        fontSize: '16px',
                        color: '#424770',
                        '::placeholder': {
                            color: '#aab7c4',
                        },
                        fontFamily: 'system-ui, -apple-system, sans-serif',
                    },
                    invalid: {
                        color: '#dc3545',
                        iconColor: '#dc3545'
                    },
                    complete: {
                        color: '#28a745',
                        iconColor: '#28a745'
                    }
                },
                hidePostalCode: false
            });
            
            // Montar elemento
            cardElementProfile.mount('#card-element-profile');
            
            // Manejar cambios en tiempo real
            cardElementProfile.on('change', function(event) {
                const displayError = document.getElementById('card-errors-profile');
                const displaySuccess = document.getElementById('card-success-profile');
                const saveButton = document.getElementById('save-payment-method');
                
                if (event.error) {
                    displayError.textContent = event.error.message;
                    displaySuccess.style.display = 'none';
                    saveButton.disabled = true;
                } else {
                    displayError.textContent = '';
                    if (event.complete) {
                        displaySuccess.textContent = '✓ Información de tarjeta válida';
                        displaySuccess.style.display = 'block';
                        saveButton.disabled = false;
                    } else {
                        displaySuccess.style.display = 'none';
                        saveButton.disabled = true;
                    }
                }
            });
            
            // Configurar botón de guardar
            document.getElementById('save-payment-method').onclick = savePaymentMethod;
        }

        // ===== GUARDAR MÉTODO DE PAGO =====
        async function savePaymentMethod() {
            const saveButton = document.getElementById('save-payment-method');
            const originalText = saveButton.querySelector('.btn-text').textContent;
            const spinner = saveButton.querySelector('.fa-spinner');
            
            try {
                // Mostrar loading
                saveButton.disabled = true;
                spinner.classList.remove('d-none');
                saveButton.querySelector('.btn-text').textContent = 'Procesando...';
                
                // Confirmar Setup Intent con Stripe
                const {error, setupIntent} = await stripeProfile.confirmCardSetup(
                    currentSetupIntent.client_secret,
                    {
                        payment_method: {
                            card: cardElementProfile,
                            billing_details: {
                                name: document.getElementById('card-alias').value || 'Usuario Bida'
                            }
                        }
                    }
                );
                
                if (error) {
                    throw new Error(error.message);
                }
                
                if (setupIntent.status === 'succeeded') {
                    // Confirmar en nuestro sistema
                    const formData = new FormData();
                    formData.append('action', 'confirm_setup_intent');
                    formData.append('setup_intent_id', setupIntent.id);
                    formData.append('alias', document.getElementById('card-alias').value);
                    if (document.getElementById('set-as-primary').checked) {
                        formData.append('is_primary', '1');
                    }
                    
                    const response = await fetch('api/stripe_payment_methods.php', {
                        method: 'POST',
                        body: formData
                    });
                    
                    const data = await response.json();
                    
                    if (data.success) {
                        // Cerrar modal
                        bootstrap.Modal.getInstance(document.getElementById('addStripePaymentModal')).hide();
                        
                        // Recargar métodos de pago
                        loadPaymentMethods();
                        
                        // Mostrar mensaje de éxito
                        showPaymentSuccess('Método de pago agregado exitosamente');
                        
                        // Limpiar formulario
                        document.getElementById('stripe-payment-form').reset();
                        
                    } else {
                        throw new Error(data.message);
                    }
                } else {
                    throw new Error('El método de pago no pudo ser validado');
                }
                
            } catch (error) {
                console.error('Error guardando método de pago:', error);
                showPaymentError('Error al guardar: ' + error.message);
            } finally {
                // Restaurar botón
                saveButton.disabled = false;
                spinner.classList.add('d-none');
                saveButton.querySelector('.btn-text').textContent = originalText;
            }
        }

        // ===== ESTABLECER COMO PRINCIPAL =====
        async function setPrimaryMethod(methodId) {
            try {
                const formData = new FormData();
                formData.append('action', 'set_primary');
                formData.append('method_id', methodId);
                
                const response = await fetch('api/stripe_payment_methods.php', {
                    method: 'POST',
                    body: formData
                });
                
                const data = await response.json();
                
                if (data.success) {
                    loadPaymentMethods();
                    showPaymentSuccess('Método principal actualizado');
                } else {
                    throw new Error(data.message);
                }
            } catch (error) {
                console.error('Error estableciendo método principal:', error);
                showPaymentError('Error: ' + error.message);
            }
        }

        // ===== ELIMINAR MÉTODO DE PAGO =====
        async function deletePaymentMethod(methodId) {
            if (!confirm('¿Estás seguro de que quieres eliminar este método de pago?')) {
                return;
            }
            
            try {
                const formData = new FormData();
                formData.append('action', 'delete_payment_method');
                formData.append('method_id', methodId);
                
                const response = await fetch('api/stripe_payment_methods.php', {
                    method: 'POST',
                    body: formData
                });
                
                const data = await response.json();
                
                if (data.success) {
                    loadPaymentMethods();
                    showPaymentSuccess('Método de pago eliminado');
                } else {
                    throw new Error(data.message);
                }
            } catch (error) {
                console.error('Error eliminando método de pago:', error);
                showPaymentError('Error: ' + error.message);
            }
        }

        // ===== FUNCIONES DE MENSAJES =====
        function showPaymentSuccess(message) {
            const alertDiv = document.createElement('div');
            alertDiv.className = 'alert alert-success alert-dismissible fade show';
            alertDiv.innerHTML = `
                <i class="fas fa-check-circle"></i> ${message}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            `;
            
            const container = document.querySelector('#payment .profile-card');
            container.insertBefore(alertDiv, container.firstChild);
            
            // Auto-remover después de 5 segundos
            setTimeout(() => {
                if (alertDiv.parentNode) {
                    alertDiv.remove();
                }
            }, 5000);
        }

        function showPaymentError(message) {
            const alertDiv = document.createElement('div');
            alertDiv.className = 'alert alert-danger alert-dismissible fade show';
            alertDiv.innerHTML = `
                <i class="fas fa-exclamation-triangle"></i> ${message}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            `;
            
            const container = document.querySelector('#payment .profile-card');
            container.insertBefore(alertDiv, container.firstChild);
            
            // Auto-remover después de 8 segundos
            setTimeout(() => {
                if (alertDiv.parentNode) {
                    alertDiv.remove();
                }
            }, 8000);
        }

        // ===== ACTUALIZAR CONTADOR =====
        function updatePaymentMethodsCount(count) {
            const counter = document.getElementById('payment-methods-count');
            if (counter) {
                counter.textContent = count;
            }
        }

        // ===== LIMPIAR AL CERRAR MODAL =====
        document.getElementById('addStripePaymentModal').addEventListener('hidden.bs.modal', function() {
            if (cardElementProfile) {
                cardElementProfile.unmount();
                cardElementProfile = null;
            }
            document.getElementById('stripe-payment-form').reset();
            document.getElementById('card-errors-profile').textContent = '';
            document.getElementById('card-success-profile').style.display = 'none';
            document.getElementById('save-payment-method').disabled = true;
        });
        
        // ===== FUNCIONES ORIGINALES DEL PERFIL =====
        
        // Función para mostrar/ocultar contraseña
        function togglePassword(fieldId) {
            const passwordInput = document.getElementById(fieldId);
            const passwordIcon = document.getElementById(fieldId + '-icon');
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                passwordIcon.classList.remove('fa-eye');
                passwordIcon.classList.add('fa-eye-slash');
            } else {
                passwordInput.type = 'password';
                passwordIcon.classList.remove('fa-eye-slash');
                passwordIcon.classList.add('fa-eye');
            }
        }
        
        // Función para cerrar sesión
        async function cerrarSesion() {
            if (!confirm('¿Estás seguro de que quieres cerrar sesión?')) {
                return;
            }
            
            try {
                const formData = new FormData();
                formData.append('action', 'logout');
                
                const response = await fetch('api/auth.php', {
                    method: 'POST',
                    body: formData
                });
                
                if (!response.ok) {
                    throw new Error(`Error HTTP: ${response.status}`);
                }
                
                const contentType = response.headers.get('content-type');
                if (!contentType || !contentType.includes('application/json')) {
                    throw new Error('El servidor no devolvió JSON válido');
                }
                
                const data = await response.json();
                
                if (data.success) {
                    alert('Sesión cerrada correctamente');
                    window.location.href = 'index.php';
                } else {
                    alert('Error al cerrar sesión: ' + data.message);
                }
                
            } catch (error) {
                console.error('Error completo:', error);
                
                if (error.name === 'TypeError' && error.message.includes('Failed to fetch')) {
                    alert('Error de conexión. Verifica tu internet.');
                } else if (error.message.includes('JSON')) {
                    alert('Error del servidor. Intenta nuevamente.');
                } else {
                    alert('Error al cerrar sesión: ' + error.message);
                }
            }
        }
        
        // Validación del formulario de perfil
        document.getElementById('profileForm').addEventListener('submit', function(e) {
            const nombre = document.getElementById('nombre').value.trim();
            
            if (!nombre) {
                e.preventDefault();
                alert('El nombre es requerido');
                return;
            }
            
            // Mostrar loading
            const submitBtn = this.querySelector('button[type="submit"]');
            const originalText = submitBtn.innerHTML;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Actualizando...';
            submitBtn.disabled = true;
            
            setTimeout(() => {
                if (submitBtn.disabled) {
                    submitBtn.innerHTML = originalText;
                    submitBtn.disabled = false;
                }
            }, 5000);
        });
        
        // Validación del formulario de contraseña
        document.getElementById('passwordForm').addEventListener('submit', function(e) {
            const currentPassword = document.getElementById('current_password').value;
            const newPassword = document.getElementById('new_password').value;
            const confirmPassword = document.getElementById('confirm_password').value;
            
            if (!currentPassword || !newPassword || !confirmPassword) {
                e.preventDefault();
                alert('Todos los campos de contraseña son requeridos');
                return;
            }
            
            if (newPassword.length < 6) {
                e.preventDefault();
                alert('La nueva contraseña debe tener al menos 6 caracteres');
                return;
            }
            
            if (newPassword !== confirmPassword) {
                e.preventDefault();
                alert('La nueva contraseña y su confirmación no coinciden');
                return;
            }
        });
        
        // Validación de contraseñas coincidentes en tiempo real
        document.getElementById('confirm_password').addEventListener('input', function() {
            const newPassword = document.getElementById('new_password').value;
            const confirmPassword = this.value;
            
            if (confirmPassword.length > 0) {
                if (newPassword === confirmPassword) {
                    this.classList.remove('is-invalid');
                    this.classList.add('is-valid');
                } else {
                    this.classList.remove('is-valid');
                    this.classList.add('is-invalid');
                }
            } else {
                this.classList.remove('is-valid', 'is-invalid');
            }
        });
        
        // Formatear teléfono
        document.getElementById('telefono').addEventListener('input', function(e) {
            let value = e.target.value.replace(/\D/g, '');
            if (value.length >= 10) {
                value = value.substring(0, 10);
                value = value.replace(/(\d{3})(\d{3})(\d{4})/, '$1-$2-$3');
            }
            e.target.value = value;
        });
        
        // Inicialización
        document.addEventListener('DOMContentLoaded', function() {
            // Actualizar contador del carrito
            if (typeof actualizarContadorCarrito === 'function') {
                actualizarContadorCarrito();
            }
            
            // Animación de entrada
            const cards = document.querySelectorAll('.profile-card');
            cards.forEach((card, index) => {
                card.style.opacity = '0';
                card.style.transform = 'translateY(30px)';
                setTimeout(() => {
                    card.style.transition = 'all 0.6s ease';
                    card.style.opacity = '1';
                    card.style.transform = 'translateY(0)';
                }, index * 100);
            });
            
            // Auto-ocultar alertas después de 5 segundos
            setTimeout(() => {
                const alerts = document.querySelectorAll('.alert');
                alerts.forEach(alert => {
                    if (alert.classList.contains('show')) {
                        alert.classList.remove('show');
                        setTimeout(() => alert.remove(), 150);
                    }
                });
            }, 5000);
        });
    </script>
</body>
</html>