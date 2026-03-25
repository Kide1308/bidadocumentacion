<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200);
    exit();
}

// api/auth.php - CORREGIDO PARA EVITAR ERRORES DE JSON
// API para manejar autenticación (login, logout, registro CON VERIFICACIÓN)

session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/verification.php';

// IMPORTANTE: Limpiar cualquier salida previa
ob_clean();

// Headers específicos para JSON
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, must-revalidate');
header('Expires: Mon, 26 Jul 1997 05:00:00 GMT');

$database = new Database();
$conn = $database->getConnection();

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$response = ['success' => false, 'message' => '', 'data' => null];

try {
    switch ($action) {
        case 'login':
            $email = trim($_POST['email'] ?? '');
            $password = $_POST['password'] ?? '';
            $remember = isset($_POST['remember']);
            
            if (empty($email) || empty($password)) {
                throw new Exception('Email y contraseña son requeridos');
            }
            
            // Buscar usuario EN TABLA CLIENTES (solo usuarios verificados)
            $stmt = $conn->prepare("SELECT id, nombre, email, password, telefono, activo, email_verified FROM clientes WHERE email = ?");
            $stmt->execute([$email]);
            $usuario = $stmt->fetch();
            
            if (!$usuario) {
                // Verificar si está en pending_registrations
                $stmt = $conn->prepare("SELECT email FROM pending_registrations WHERE email = ? AND expires_at > NOW()");
                $stmt->execute([$email]);
                $pendiente = $stmt->fetch();
                
                if ($pendiente) {
                    throw new Exception('Tu cuenta está pendiente de verificación. Revisa tu email.');
                } else {
                    throw new Exception('Usuario no encontrado');
                }
            }
            
            if (!password_verify($password, $usuario['password'])) {
                throw new Exception('Contraseña incorrecta');
            }
            
            if (!$usuario['activo']) {
                throw new Exception('Cuenta desactivada. Contacta al administrador');
            }
            
            // VERIFICAR QUE EL EMAIL ESTÉ VERIFICADO
            if (!$usuario['email_verified']) {
                throw new Exception('Debes verificar tu email antes de iniciar sesión. Revisa tu bandeja de entrada.');
            }
            
            // Login exitoso - usuario completamente verificado
            $_SESSION['usuario_id'] = $usuario['id'];
            $_SESSION['usuario_nombre'] = $usuario['nombre'];
            $_SESSION['usuario_email'] = $usuario['email'];
            $_SESSION['usuario_telefono'] = $usuario['telefono'];
            
            // Migrar carrito de sesión a BD si existe
            if (isset($_SESSION['carrito']) && !empty($_SESSION['carrito'])) {
                foreach ($_SESSION['carrito'] as $item) {
                    try {
                        if ($item['tipo'] === 'producto' || isset($item['id_producto'])) {
                            $id_producto = $item['id_producto'] ?? $item['id'];
                            $cantidad = $item['cantidad'];
                            
                            // Verificar si ya existe en carrito BD
                            $stmt_check = $conn->prepare("SELECT cantidad FROM carrito_compras WHERE id_cliente = ? AND id_producto = ?");
                            $stmt_check->execute([$usuario['id'], $id_producto]);
                            $existe = $stmt_check->fetch();
                            
                            if ($existe) {
                                $stmt = $conn->prepare("UPDATE carrito_compras SET cantidad = cantidad + ? WHERE id_cliente = ? AND id_producto = ?");
                                $stmt->execute([$cantidad, $usuario['id'], $id_producto]);
                            } else {
                                $stmt = $conn->prepare("INSERT INTO carrito_compras (id_cliente, id_producto, cantidad) VALUES (?, ?, ?)");
                                $stmt->execute([$usuario['id'], $id_producto, $cantidad]);
                            }
                        }
                    } catch (Exception $e) {
                        error_log("Error migrando item del carrito: " . $e->getMessage());
                    }
                }
                unset($_SESSION['carrito']);
            }
            
            // Cookie de recordar (opcional)
            if ($remember) {
                $token = bin2hex(random_bytes(32));
                setcookie('remember_token', $token, time() + (86400 * 30), '/');
            }
            
            $response['success'] = true;
            $response['message'] = 'Login exitoso';
            $response['data'] = [
                'usuario' => [
                    'id' => $usuario['id'],
                    'nombre' => $usuario['nombre'],
                    'email' => $usuario['email']
                ]
            ];
            break;
            
        case 'logout':
            try {
                // VERIFICACIÓN SIMPLIFICADA Y ROBUSTA
                $had_session = isset($_SESSION['usuario_id']);
                $user_id = $_SESSION['usuario_id'] ?? null;
                $user_name = $_SESSION['usuario_nombre'] ?? '';
                
                // LIMPIAR SESIÓN DE FORMA SEGURA
                if (session_status() === PHP_SESSION_ACTIVE) {
                    // Limpiar variables
                    $_SESSION = array();
                    
                    // Limpiar cookie de sesión
                    if (isset($_COOKIE[session_name()])) {
                        $params = session_get_cookie_params();
                        setcookie(session_name(), '', time() - 42000,
                            $params["path"], $params["domain"],
                            $params["secure"], $params["httponly"]
                        );
                    }
                    
                    // Destruir sesión
                    session_destroy();
                    
                    // Limpiar cookies adicionales
                    if (isset($_COOKIE['remember_token'])) {
                        setcookie('remember_token', '', time() - 3600, '/');
                    }
                }
                
                // RESPUESTA SIMPLE Y DIRECTA
                $response['success'] = true;
                $response['message'] = 'Sesión cerrada correctamente';
                $response['data'] = [
                    'logged_out' => true,
                    'redirect_url' => 'index.php'
                ];
                
                // Log para debugging
                error_log("LOGOUT exitoso para usuario: " . ($user_name ?: 'desconocido'));
                
            } catch (Exception $logout_error) {
                // INCLUSO CON ERROR, FORZAR LOGOUT
                session_unset();
                session_destroy();
                
                error_log("LOGOUT con error: " . $logout_error->getMessage());
                
                $response['success'] = true; // FORZAR SUCCESS PARA LOGOUT
                $response['message'] = 'Sesión cerrada';
                $response['data'] = [
                    'logged_out' => true,
                    'redirect_url' => 'index.php'
                ];
            }
            break;
            
        case 'register':
            // NUEVO FLUJO: REGISTRAR EN PENDING, NO EN CLIENTES
            $nombre = trim($_POST['nombre'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $password = $_POST['password'] ?? '';
            $confirm_password = $_POST['confirm_password'] ?? '';
            $telefono = trim($_POST['telefono'] ?? '');
            $direccion = trim($_POST['direccion'] ?? '');
            
            // Validaciones
            if (empty($nombre) || empty($email) || empty($password)) {
                throw new Exception('Nombre, email y contraseña son requeridos');
            }
            
            if (strlen($password) < 6) {
                throw new Exception('La contraseña debe tener al menos 6 caracteres');
            }
            
            if ($password !== $confirm_password) {
                throw new Exception('Las contraseñas no coinciden');
            }
            
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new Exception('Email no válido');
            }
            
            // VERIFICAR QUE NO EXISTA EN CLIENTES (usuarios ya verificados)
            $stmt = $conn->prepare("SELECT id FROM clientes WHERE email = ?");
            $stmt->execute([$email]);
            if ($stmt->fetch()) {
                throw new Exception('Este email ya está registrado y verificado');
            }
            
            // VERIFICAR SI YA ESTÁ EN PENDING (eliminar registros expirados primero)
            $stmt = $conn->prepare("DELETE FROM pending_registrations WHERE email = ? AND expires_at <= NOW()");
            $stmt->execute([$email]);
            
            $stmt = $conn->prepare("SELECT id, attempts FROM pending_registrations WHERE email = ?");
            $stmt->execute([$email]);
            $existing_pending = $stmt->fetch();
            
            if ($existing_pending && $existing_pending['attempts'] >= 3) {
                throw new Exception('Demasiados intentos de registro. Espera 24 horas o contacta soporte.');
            }
            
            // GENERAR TOKEN ÚNICO DE VERIFICACIÓN
            $verification_token = bin2hex(random_bytes(32)); // 64 caracteres
            $expires_at = date('Y-m-d H:i:s', strtotime('+24 hours')); // 24 horas para verificar
            $password_hash = password_hash($password, PASSWORD_DEFAULT);
            
            $ip_address = $_SERVER['REMOTE_ADDR'] ?? '';
            $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
            
            // GUARDAR EN PENDING_REGISTRATIONS (NO EN CLIENTES)
            if ($existing_pending) {
                // Actualizar registro existente
                $stmt = $conn->prepare("
                    UPDATE pending_registrations 
                    SET nombre = ?, password_hash = ?, telefono = ?, direccion = ?, 
                        verification_token = ?, expires_at = ?, attempts = attempts + 1,
                        ip_address = ?, user_agent = ?
                    WHERE email = ?
                ");
                $stmt->execute([
                    $nombre, $password_hash, $telefono, $direccion, 
                    $verification_token, $expires_at, $ip_address, $user_agent, $email
                ]);
            } else {
                // Crear nuevo registro
                $stmt = $conn->prepare("
                    INSERT INTO pending_registrations 
                    (nombre, email, password_hash, telefono, direccion, verification_token, expires_at, ip_address, user_agent) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $nombre, $email, $password_hash, $telefono, $direccion, 
                    $verification_token, $expires_at, $ip_address, $user_agent
                ]);
            }
            
            // ENVIAR EMAIL DE VERIFICACIÓN
            $verification_service = new VerificationService($conn);
            $email_sent = $verification_service->sendRegistrationVerificationEmail($email, $nombre, $verification_token);
            
            if (!$email_sent) {
                throw new Exception('Error enviando email de verificación. Intenta nuevamente.');
            }
            
            // RESPUESTA: NO HAY AUTO-LOGIN
            $response['success'] = true;
            $response['message'] = 'Código de verificación enviado a tu email. Tienes 24 horas para verificar.';
            $response['data'] = [
                'require_verification' => true,
                'email_masked' => maskEmail($email),
                'expires_hours' => 24,
                'redirect_to' => 'verify_registration.php'
            ];
            break;
            
        case 'verify_registration':
            // VERIFICAR CÓDIGO Y CREAR CUENTA REAL
            $token = trim($_POST['token'] ?? '');
            
            if (empty($token)) {
                throw new Exception('Token de verificación requerido');
            }
            
            // Buscar registro pendiente válido
            $stmt = $conn->prepare("
                SELECT * FROM pending_registrations 
                WHERE verification_token = ? AND expires_at > NOW()
            ");
            $stmt->execute([$token]);
            $pending_user = $stmt->fetch();
            
            if (!$pending_user) {
                throw new Exception('Token de verificación inválido o expirado');
            }
            
            // CREAR CUENTA REAL EN CLIENTES
            $stmt = $conn->prepare("
                INSERT INTO clientes (nombre, email, password, telefono, direccion, email_verified, activo) 
                VALUES (?, ?, ?, ?, ?, 1, 1)
            ");
            $stmt->execute([
                $pending_user['nombre'], 
                $pending_user['email'], 
                $pending_user['password_hash'], 
                $pending_user['telefono'], 
                $pending_user['direccion']
            ]);
            
            $nuevo_id = $conn->lastInsertId();
            
            // ELIMINAR DE PENDING_REGISTRATIONS
            $stmt = $conn->prepare("DELETE FROM pending_registrations WHERE id = ?");
            $stmt->execute([$pending_user['id']]);
            
            // AUTO-LOGIN DESPUÉS DE VERIFICACIÓN EXITOSA
            $_SESSION['usuario_id'] = $nuevo_id;
            $_SESSION['usuario_nombre'] = $pending_user['nombre'];
            $_SESSION['usuario_email'] = $pending_user['email'];
            $_SESSION['usuario_telefono'] = $pending_user['telefono'];
            
            $response['success'] = true;
            $response['message'] = '¡Cuenta verificada y creada exitosamente!';
            $response['data'] = [
                'usuario' => [
                    'id' => $nuevo_id,
                    'nombre' => $pending_user['nombre'],
                    'email' => $pending_user['email']
                ],
                'auto_login' => true
            ];
            break;
            
        case 'resend_verification':
            // REENVIAR CÓDIGO DE VERIFICACIÓN
            $email = trim($_POST['email'] ?? '');
            
            if (empty($email)) {
                throw new Exception('Email requerido');
            }
            
            // Buscar en pending_registrations
            $stmt = $conn->prepare("
                SELECT * FROM pending_registrations 
                WHERE email = ? AND expires_at > NOW() AND attempts < max_attempts
            ");
            $stmt->execute([$email]);
            $pending_user = $stmt->fetch();
            
            if (!$pending_user) {
                throw new Exception('No hay registro pendiente para este email o se alcanzó el límite de intentos');
            }
            
            // Generar nuevo token
            $new_token = bin2hex(random_bytes(32));
            $new_expires = date('Y-m-d H:i:s', strtotime('+24 hours'));
            
            // Actualizar registro
            $stmt = $conn->prepare("
                UPDATE pending_registrations 
                SET verification_token = ?, expires_at = ?, attempts = attempts + 1 
                WHERE email = ?
            ");
            $stmt->execute([$new_token, $new_expires, $email]);
            
            // Reenviar email
            $verification_service = new VerificationService($conn);
            $email_sent = $verification_service->sendRegistrationVerificationEmail(
                $pending_user['email'], 
                $pending_user['nombre'], 
                $new_token
            );
            
            if (!$email_sent) {
                throw new Exception('Error reenviando email. Intenta más tarde.');
            }
            
            $response['success'] = true;
            $response['message'] = 'Código de verificación reenviado correctamente';
            break;
            
        case 'check_session':
            // Verificar si hay sesión activa
            if (isset($_SESSION['usuario_id'])) {
                $response['success'] = true;
                $response['data'] = [
                    'logueado' => true,
                    'usuario' => [
                        'id' => $_SESSION['usuario_id'],
                        'nombre' => $_SESSION['usuario_nombre'],
                        'email' => $_SESSION['usuario_email']
                    ]
                ];
            } else {
                $response['success'] = true;
                $response['data'] = ['logueado' => false];
            }
            break;
            
        case 'update_profile':
            if (!isset($_SESSION['usuario_id'])) {
                throw new Exception('Debes estar logueado');
            }
            
            $nombre = trim($_POST['nombre'] ?? '');
            $telefono = trim($_POST['telefono'] ?? '');
            $direccion = trim($_POST['direccion'] ?? '');
            
            if (empty($nombre)) {
                throw new Exception('El nombre es requerido');
            }
            
            $stmt = $conn->prepare("UPDATE clientes SET nombre = ?, telefono = ?, direccion = ? WHERE id = ?");
            $stmt->execute([$nombre, $telefono, $direccion, $_SESSION['usuario_id']]);
            
            $_SESSION['usuario_nombre'] = $nombre;
            $_SESSION['usuario_telefono'] = $telefono;
            
            $response['success'] = true;
            $response['message'] = 'Perfil actualizado correctamente';
            break;
            
        default:
            throw new Exception('Acción no válida');
    }
    
} catch (Exception $e) {
    $response['message'] = $e->getMessage();
    error_log("Error en auth API: " . $e->getMessage());
} catch (Error $e) {
    $response['message'] = 'Error interno del servidor';
    error_log("Error fatal en auth API: " . $e->getMessage());
}

// ASEGURAR QUE SOLO SE ENVÍE JSON
ob_clean();
echo json_encode($response, JSON_UNESCAPED_UNICODE);
exit();
?>