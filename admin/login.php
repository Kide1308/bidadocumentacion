<?php
ob_start();
session_start();

// Si ya está logueado como admin, redirigir al dashboard
if (isset($_SESSION['admin_id'])) {
    header('Location: dashboard.php');
    exit();
}

require_once '../backend/config/database.php';

$database = new Database();
$conn = $database->getConnection();

$error = '';
$success = '';

if (isset($_GET['reset']) && $_GET['reset'] === 'success') {
    $success = "Contraseña actualizada exitosamente. Ya puedes iniciar sesión.";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    
    if (empty($email) || empty($password)) {
        $error = 'Email y contraseña son requeridos';
    } else {
        try {
            // Buscar administrador por email
            // Nota: Se asume que la tabla se llama 'administradores' como en Shinemarket
            $stmt = $conn->prepare("SELECT id, nombre, email, password, rol, activo FROM administradores WHERE email = ?");
            $stmt->execute([$email]);
            $admin = $stmt->fetch();
            
            if ($admin && password_verify($password, $admin['password'])) {
                if (!$admin['activo']) {
                    $error = 'Cuenta de administrador desactivada';
                } else {
                    // Login exitoso
                    session_regenerate_id(true); // Prevenir Session Fixation
                    
                    $_SESSION['admin_id'] = $admin['id'];
                    $_SESSION['admin_nombre'] = $admin['nombre'];
                    $_SESSION['admin_email'] = $admin['email'];
                    $_SESSION['admin_rol'] = $admin['rol'];
                    
                    // Actualizar último acceso (opcional, no falla el login si falta la columna)
                    try {
                        $updateStmt = $conn->prepare("UPDATE administradores SET ultimo_acceso = NOW() WHERE id = ?");
                        $updateStmt->execute([$admin['id']]);
                    } catch (Exception $e) {
                        // Ignorar si la columna no existe aún
                    }
                    
                    session_write_close();
                    header('Location: dashboard.php');
                    echo "<script>window.location.href='dashboard.php';</script>";
                    exit();
                }
            } else {
                $error = 'Credenciales incorrectas';
            }
        } catch (Exception $e) {
            error_log("Error en login admin: " . $e->getMessage());
            $error = 'Error interno. Intenta más tarde.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login - BIDA</title>
    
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

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Lato', sans-serif;
            background-color: var(--bida-ivory);
            background-image: radial-gradient(var(--bida-green) 0.5px, transparent 0.5px);
            background-size: 30px 30px;
            background-opacity: 0.05;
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
            font-size: 2.5rem;
            color: var(--bida-green);
            margin-bottom: 10px;
            letter-spacing: 2px;
        }

        .login-subtitle {
            color: var(--bida-text-light);
            margin-bottom: 40px;
            font-weight: 300;
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .form-group {
            margin-bottom: 25px;
            text-align: left;
        }

        .form-label {
            display: block;
            margin-bottom: 8px;
            color: var(--bida-text);
            font-weight: 600;
            font-size: 0.9rem;
        }

        .input-wrapper {
            position: relative;
        }

        .input-wrapper i {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--bida-gold);
        }

        .form-control {
            width: 100%;
            padding: 12px 15px 12px 45px;
            border: 1px solid #e0e0e0;
            border-radius: var(--border-radius);
            font-family: 'Lato', sans-serif;
            font-size: 1rem;
            transition: var(--transition);
        }

        .form-control:focus {
            outline: none;
            border-color: var(--bida-green);
            box-shadow: 0 0 0 3px rgba(45, 90, 39, 0.1);
        }

        .btn-login {
            width: 100%;
            padding: 14px;
            background: var(--bida-green);
            color: white;
            border: none;
            border-radius: var(--border-radius);
            font-family: 'Lato', sans-serif;
            font-weight: 700;
            font-size: 1rem;
            cursor: pointer;
            transition: var(--transition);
            margin-top: 10px;
            box-shadow: 0 5px 15px rgba(45, 90, 39, 0.2);
        }

        .btn-login:hover {
            background: var(--bida-green-dark);
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(45, 90, 39, 0.3);
        }

        .alert {
            padding: 15px;
            border-radius: var(--border-radius);
            margin-bottom: 30px;
            font-size: 0.9rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .alert-danger {
            background: #fff5f5;
            color: #c53030;
            border: 1px solid #feb2b2;
        }

        .back-to-site {
            margin-top: 30px;
            display: inline-block;
            color: var(--bida-text-light);
            text-decoration: none;
            font-size: 0.85rem;
            transition: var(--transition);
        }

        .back-to-site:hover {
            color: var(--bida-green);
        }

        @media (max-width: 480px) {
            .login-card {
                padding: 40px 25px;
            }
        }
    </style>
</head>
<body>
    <div class="login-card">
        <div class="login-logo">BIDA</div>
        <div class="login-subtitle">Panel Administrativo</div>

        <?php if ($error): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i>
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert alert-success" style="background: #f0fdf4; color: #166534; border: 1px solid #bbf7d0;">
                <i class="fas fa-check-circle me-2"></i>
                <?= htmlspecialchars($success) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="">
            <div class="form-group">
                <label class="form-label" for="email">Correo Electrónico</label>
                <div class="input-wrapper">
                    <i class="fas fa-envelope"></i>
                    <input type="email" id="email" name="email" class="form-control" placeholder="admin@bida.com" required>
                </div>
            </div>

            <div class="form-group mb-2">
                <label class="form-label" for="password">Contraseña</label>
                <div class="input-wrapper">
                    <i class="fas fa-lock"></i>
                    <input type="password" id="password" name="password" class="form-control" placeholder="••••••••" required>
                </div>
            </div>
            
            <div class="text-end mb-4">
                <a href="recuperar.php" style="font-size: 0.85rem; color: var(--bida-green); text-decoration: none;">¿Olvidaste tu contraseña?</a>
            </div>

            <button type="submit" class="btn-login">
                Iniciar Sesión <i class="fas fa-sign-in-alt ms-2"></i>
            </button>
        </form>

        <a href="../index.html" class="back-to-site">
            <i class="fas fa-arrow-left me-1"></i> Volver al sitio web
        </a>
    </div>
</body>
</html>
