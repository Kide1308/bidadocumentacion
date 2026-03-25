<?php
ob_start();
session_start();

// Si ya está logueado como admin, redirigir al dashboard
if (isset($_SESSION['admin_id'])) {
    header('Location: dashboard.php');
    exit();
}

require_once '../backend/config/app.php';
require_once '../backend/config/database.php';
require_once '../backend/vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$database = new Database();
$conn = $database->getConnection();

$error = '';
$success = '';
$step = isset($_SESSION['reset_step']) ? $_SESSION['reset_step'] : 1;
$email = isset($_SESSION['reset_email']) ? $_SESSION['reset_email'] : '';

// --- FUNCIONES DE EMAIL ---
function sendAdminPasswordResetEmail($email, $codigo, $nombre = '') {
    try {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = SMTP_HOST;
        $mail->SMTPAuth = true;
        $mail->Username = SMTP_USERNAME;
        $mail->Password = SMTP_PASSWORD;
        $mail->SMTPSecure = SMTP_ENCRYPTION;
        $mail->Port = SMTP_PORT;
        $mail->CharSet = 'UTF-8';
        
        $mail->setFrom(SMTP_FROM_EMAIL, SMTP_FROM_NAME);
        $mail->addAddress($email);
        
        $mail->isHTML(true);
        $mail->Subject = '🔐 Recuperar tu contraseña de Admin - Bida';
        
        $nombre_saludo = !empty($nombre) ? $nombre : 'Administrador';
        
        $body = "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <style>
                body { font-family: Arial, sans-serif; margin: 0; padding: 20px; background-color: #f4f4f4; }
                .container { background: white; padding: 30px; border-radius: 15px; max-width: 600px; margin: 0 auto; box-shadow: 0 4px 15px rgba(0,0,0,0.1); }
                .header { text-align: center; margin-bottom: 30px; }
                .logo { color: #2d5a27; font-size: 24px; font-weight: bold; margin-bottom: 10px; }
                .code { background: #2d5a27; color: white; padding: 20px; border-radius: 10px; font-size: 32px; font-weight: bold; text-align: center; margin: 30px 0; letter-spacing: 4px; }
                .footer { text-align: center; margin-top: 30px; color: #666; font-size: 14px; border-top: 1px solid #eee; padding-top: 20px; }
                .warning { background: #fff3cd; border: 1px solid #ffeaa7; border-radius: 8px; padding: 15px; margin: 20px 0; color: #856404; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <div class='logo'>BIDA ADMIN</div>
                    <h1 style='color: #333; margin: 0;'>Recuperar Contraseña</h1>
                    <p style='color: #666; margin: 10px 0 0 0;'>Código de seguridad del panel</p>
                </div>
                <p>Hola <strong>{$nombre_saludo}</strong>,</p>
                <p>Alguien ha solicitado restablecer la contraseña de tu cuenta administrativa en Bida.</p>
                <p>Tu código de recuperación es:</p>
                <div class='code'>{$codigo}</div>
                <div class='warning'>Este código expirará en 15 minutos. Si no fuiste tú, ignora este correo.</div>
                <div class='footer'>© " . date('Y') . " BIDA. Este es un correo automatizado, por favor no respondas.</div>
            </div>
        </body>
        </html>";
        
        $mail->Body = $body;
        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("Error enviando email de reset admin: " . $e->getMessage());
        return false;
    }
}

// --- PROCESAR POST ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    // PASO 1: Enviar Código
    if ($action === 'send_code') {
        $email_post = trim($_POST['email'] ?? '');
        if (empty($email_post)) {
            $error = "Ingresa tu correo electrónico registrado.";
        } else {
            try {
                $stmt = $conn->prepare("SELECT id, nombre, email, activo FROM administradores WHERE email = ?");
                $stmt->execute([$email_post]);
                $admin = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if (!$admin || !$admin['activo']) {
                    // Mensaje genérico por seguridad
                    $success = "Si el correo está registrado como administrador activo, recibirás un código en breve.";
                } else {
                    // Evitar spam: consultar si generó un código hace menos de 2 minutos
                    $stmt_check = $conn->prepare("SELECT created_at FROM administradores WHERE email = ? AND reset_expiry > DATE_SUB(NOW(), INTERVAL 13 MINUTE) AND reset_code IS NOT NULL");
                    $stmt_check->execute([$email_post]);
                    if ($stmt_check->fetch()) {
                        $error = "Ya se envió un código recientemente. Revisa tu bandeja de entrada o spam. Espera unos minutos para solicitar otro.";
                    } else {
                        $codigo = str_pad(rand(0, 999999), 6, '0', STR_PAD_LEFT);
                        $expires = date('Y-m-d H:i:s', strtotime('+15 minutes'));
                        
                        $stmt_upd = $conn->prepare("UPDATE administradores SET reset_code = ?, reset_expiry = ? WHERE email = ?");
                        $stmt_upd->execute([$codigo, $expires, $email_post]);
                        
                        if (sendAdminPasswordResetEmail($admin['email'], $codigo, $admin['nombre'])) {
                            $_SESSION['reset_step'] = 2;
                            $_SESSION['reset_email'] = $admin['email'];
                            $step = 2;
                            $success = "Ingresa el código de 6 dígitos enviado a tu correo.";
                        } else {
                            $error = "Error interno al enviar el correo. Por favor, contacta a soporte.";
                        }
                    }
                }
            } catch (Exception $e) {
                $error = "Error en el servidor: " . $e->getMessage();
            }
        }
    }
    
    // PASO 2: Verificar Código
    if ($action === 'verify_code') {
        $codigo_post = trim($_POST['code'] ?? '');
        if (empty($codigo_post) || strlen($codigo_post) !== 6) {
            $error = "Ingresa el código numérico de 6 dígitos.";
        } elseif (empty($_SESSION['reset_email'])) {
            $_SESSION['reset_step'] = 1;
            $step = 1;
            $error = "La sesión expiró. Vuelve a solicitar el código.";
        } else {
            try {
                $stmt = $conn->prepare("SELECT id FROM administradores WHERE email = ? AND reset_code = ? AND reset_expiry > NOW() AND activo = 1");
                $stmt->execute([$_SESSION['reset_email'], $codigo_post]);
                
                if ($stmt->fetch()) {
                    // Código válido
                    $_SESSION['reset_step'] = 3;
                    $_SESSION['verified_code'] = $codigo_post;
                    $step = 3;
                    $success = "Código válido. Ahora ingresa tu nueva contraseña.";
                } else {
                    $error = "El código es incorrecto o ha expirado. Si ya pasó tiempo, solicita uno nuevo.";
                }
            } catch (Exception $e) {
                $error = "Error al verificar: " . $e->getMessage();
            }
        }
    }
    
    // PASO 3: Guardar Contraseña
    if ($action === 'reset_password') {
        $password = $_POST['password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';
        
        if (empty($password) || empty($confirm)) {
            $error = "Completa ambos campos de contraseña.";
        } elseif (strlen($password) < 6) {
            $error = "La contraseña debe tener al menos 6 caracteres.";
        } elseif ($password !== $confirm) {
            $error = "Las contraseñas no coinciden.";
        } elseif (empty($_SESSION['reset_email']) || empty($_SESSION['verified_code'])) {
            $_SESSION['reset_step'] = 1;
            $step = 1;
            $error = "La sesión expiró. Inicia nuevamente el proceso.";
        } else {
            try {
                // Verificar código nuevamente just in case
                $stmt = $conn->prepare("SELECT id, password FROM administradores WHERE email = ? AND reset_code = ? AND reset_expiry > NOW() AND activo = 1");
                $stmt->execute([$_SESSION['reset_email'], $_SESSION['verified_code']]);
                $admin = $stmt->fetch();
                
                if (!$admin) {
                    $error = "El código de seguridad expiró mientras escribías la contraseña. Solicita uno nuevo.";
                    $_SESSION['reset_step'] = 1;
                    $step = 1;
                } elseif (password_verify($password, $admin['password'])) {
                    $error = "La nueva contraseña no puede ser la misma que la anterior.";
                } else {
                    $hashed = password_hash($password, PASSWORD_DEFAULT);
                    $stmt_upd = $conn->prepare("UPDATE administradores SET password = ?, reset_code = NULL, reset_expiry = NULL WHERE id = ?");
                    $stmt_upd->execute([$hashed, $admin['id']]);
                    
                    // Limpiar sesión de reseteo
                    unset($_SESSION['reset_step']);
                    unset($_SESSION['reset_email']);
                    unset($_SESSION['verified_code']);
                    
                    // Redirigir al login con success
                    header('Location: login.php?reset=success');
                    exit();
                }
            } catch (Exception $e) {
                $error = "Error al guardar contraseña: " . $e->getMessage();
            }
        }
    }
    
    // Ceder (Cancelar proceso)
    if ($action === 'cancel') {
        unset($_SESSION['reset_step']);
        unset($_SESSION['reset_email']);
        unset($_SESSION['verified_code']);
        header('Location: login.php');
        exit();
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Recuperar Contraseña - BIDA Admin</title>
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;700&family=Lato:wght@300;400;700&display=swap" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    
    <style>
        :root {
            --bida-green: #2d5a27;
            --bida-green-dark: #1e3d1a;
            --bida-gold: #c5a059;
            --bida-ivory: #fdfbf7;
            --bida-text: #333333;
            --bida-text-light: #666666;
            --border-radius: 12px;
            --transition: all 0.3s ease;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: 'Lato', sans-serif;
            background-color: var(--bida-ivory);
            background-image: radial-gradient(var(--bida-green) 0.5px, transparent 0.5px);
            background-size: 30px 30px;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .login-card {
            background: white;
            width: 100%;
            max-width: 450px;
            padding: 50px 40px;
            border-radius: 20px;
            box-shadow: 0 15px 35px rgba(45, 90, 39, 0.1);
            border: 1px solid rgba(45, 90, 39, 0.05);
            text-align: center;
        }

        .login-logo {
            font-family: 'Playfair Display', serif;
            font-size: 2.2rem;
            color: var(--bida-green);
            margin-bottom: 5px;
            letter-spacing: 2px;
        }

        .login-subtitle {
            color: var(--bida-text-light);
            margin-bottom: 35px;
            font-weight: 300;
            font-size: 1rem;
        }

        .form-group { margin-bottom: 25px; text-align: left; }
        .form-label { display: block; margin-bottom: 8px; color: var(--bida-text); font-weight: 600; font-size: 0.9rem; }
        .input-wrapper { position: relative; }
        .input-wrapper i { position: absolute; left: 15px; top: 50%; transform: translateY(-50%); color: var(--bida-gold); }
        .form-control {
            width: 100%; padding: 12px 15px 12px 45px; border: 1px solid #e0e0e0;
            border-radius: var(--border-radius); font-family: 'Lato', sans-serif; font-size: 1rem; transition: var(--transition);
        }
        .form-control:focus { outline: none; border-color: var(--bida-green); box-shadow: 0 0 0 3px rgba(45, 90, 39, 0.1); }
        
        .code-input-wrapper { text-align: center; margin: 30px 0; }
        .code-input {
            width: 100%; max-width: 250px; font-size: 2rem; letter-spacing: 10px; padding: 15px;
            text-align: center; border: 2px solid var(--bida-green); border-radius: 12px;
            font-weight: bold; color: var(--bida-green-dark); outline: none;
        }

        .btn-login {
            width: 100%; padding: 14px; background: var(--bida-green); color: white;
            border: none; border-radius: var(--border-radius); font-weight: 700; font-size: 1rem;
            cursor: pointer; transition: var(--transition); margin-top: 10px; box-shadow: 0 5px 15px rgba(45, 90, 39, 0.2);
        }
        .btn-login:hover { background: var(--bida-green-dark); transform: translateY(-2px); }
        .btn-cancel {
            width: 100%; padding: 12px; background: none; color: var(--bida-text-light);
            border: 1px solid #ccc; border-radius: var(--border-radius); font-weight: 600;
            cursor: pointer; transition: var(--transition); margin-top: 15px;
        }
        .btn-cancel:hover { background: #f8f9fa; color: #333; }

        .alert { padding: 15px; border-radius: var(--border-radius); margin-bottom: 25px; font-size: 0.9rem; text-align: left; }
        .alert-danger { background: #fff5f5; color: #c53030; border: 1px solid #feb2b2; }
        .alert-success { background: #f0fdf4; color: #166534; border: 1px solid #bbf7d0; }

        .back-to-site { display: inline-block; color: var(--bida-text-light); text-decoration: none; font-size: 0.85rem; margin-top: 30px; }
        .back-to-site:hover { color: var(--bida-green); }
    </style>
</head>
<body>
    <div class="login-card">
        <div class="login-logo"><i class="fas fa-shield-alt me-2"></i> BIDA</div>
        
        <?php if ($step == 1): ?>
            <!-- PASO 1: Ingresar Email -->
            <div class="login-subtitle">Recuperación de Acceso</div>
            
            <?php if ($error): ?> <div class="alert alert-danger"><i class="fas fa-exclamation-circle me-2"></i> <?= htmlspecialchars($error) ?></div> <?php endif; ?>
            <?php if ($success): ?> <div class="alert alert-success"><i class="fas fa-check-circle me-2"></i> <?= htmlspecialchars($success) ?></div> <?php endif; ?>
            
            <p class="text-start mb-4" style="color:#666; font-size:0.95rem;">Ingresa tu correo asociado al panel administrador. Te enviaremos un código de seguridad para verificar tu identidad.</p>
            
            <form method="POST" action="recuperar.php">
                <input type="hidden" name="action" value="send_code">
                <div class="form-group">
                    <label class="form-label">Correo Electrónico Administrador</label>
                    <div class="input-wrapper">
                        <i class="fas fa-envelope"></i>
                        <input type="email" name="email" class="form-control" required placeholder="admin@bida.mx" value="<?= htmlspecialchars($email) ?>">
                    </div>
                </div>
                <button type="submit" class="btn-login">Enviar Código <i class="fas fa-paper-plane ms-2"></i></button>
            </form>
            <a href="login.php" class="back-to-site"><i class="fas fa-arrow-left me-1"></i> Volver al Login</a>
            
        <?php elseif ($step == 2): ?>
            <!-- PASO 2: Ingresar Código -->
            <div class="login-subtitle">Verifica tu Correo</div>
            
            <?php if ($error): ?> <div class="alert alert-danger"><i class="fas fa-exclamation-circle me-2"></i> <?= htmlspecialchars($error) ?></div> <?php endif; ?>
            <?php if ($success): ?> <div class="alert alert-success"><i class="fas fa-check-circle me-2"></i> <?= htmlspecialchars($success) ?></div> <?php endif; ?>
            
            <p style="color:#666; font-size:0.95rem;">Hemos enviado un código a <strong><?= htmlspecialchars($email) ?></strong></p>
            
            <form method="POST" action="recuperar.php">
                <input type="hidden" name="action" value="verify_code">
                <div class="code-input-wrapper">
                    <input type="text" name="code" class="code-input" maxlength="6" pattern="[0-9]*" placeholder="000000" autocomplete="off" required>
                </div>
                <button type="submit" class="btn-login">Validar Código <i class="fas fa-check ms-2"></i></button>
            </form>
            
            <form method="POST" action="recuperar.php">
                <input type="hidden" name="action" value="cancel">
                <button type="submit" class="btn-cancel">Cancelar</button>
            </form>

        <?php elseif ($step == 3): ?>
            <!-- PASO 3: Nueva Contraseña -->
            <div class="login-subtitle">Crea tu Nueva Contraseña</div>
            
            <?php if ($error): ?> <div class="alert alert-danger"><i class="fas fa-exclamation-circle me-2"></i> <?= htmlspecialchars($error) ?></div> <?php endif; ?>
            <?php if ($success): ?> <div class="alert alert-success"><i class="fas fa-check-circle me-2"></i> <?= htmlspecialchars($success) ?></div> <?php endif; ?>
            
            <form method="POST" action="recuperar.php">
                <input type="hidden" name="action" value="reset_password">
                
                <div class="form-group">
                    <label class="form-label">Nueva Contraseña</label>
                    <div class="input-wrapper">
                        <i class="fas fa-lock"></i>
                        <input type="password" name="password" class="form-control" required minlength="6" autocomplete="new-password" placeholder="Mínimo 6 caracteres">
                    </div>
                </div>
                
                <div class="form-group">
                    <label class="form-label">Confirmar Contraseña</label>
                    <div class="input-wrapper">
                        <i class="fas fa-lock"></i>
                        <input type="password" name="confirm_password" class="form-control" required minlength="6" autocomplete="new-password">
                    </div>
                </div>
                
                <button type="submit" class="btn-login">Actualizar Contraseña <i class="fas fa-save ms-2"></i></button>
            </form>
            <form method="POST" action="recuperar.php">
                <input type="hidden" name="action" value="cancel">
                <button type="submit" class="btn-cancel">Cancelar</button>
            </form>
        <?php endif; ?>
    </div>
</body>
</html>
