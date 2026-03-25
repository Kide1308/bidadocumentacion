<?php
ob_start(); // Enable output buffering to prevent header errors
// backend/admin/includes/admin-header.php - Header para el panel administrativo de BIDA
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Verificar sesión
if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit();
}

// Configuración de la página
$page_title = $page_title ?? 'Admin Panel';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $page_title ?> - BIDA Admin</title>
    
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;700&family=Lato:wght@300;400;700&display=swap" rel="stylesheet">
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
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
            --sidebar-width: 260px;
            --border-radius: 12px;
            --card-shadow: 0 10px 30px rgba(0, 0, 0, 0.05);
            --transition: all 0.3s ease;
        }

        body {
            font-family: 'Lato', sans-serif;
            background-color: #f8f9fa;
            color: var(--bida-text);
            overflow-x: hidden;
        }

        h1, h2, h3, h4, .brand-logo {
            font-family: 'Playfair Display', serif;
        }

        /* Sidebar */
        .admin-sidebar {
            width: var(--sidebar-width);
            height: 100vh;
            position: fixed;
            top: 0;
            left: 0;
            background: var(--bida-green-dark);
            color: white;
            z-index: 1000;
            transition: var(--transition);
            overflow-y: auto;
        }

        .sidebar-header {
            padding: 30px 20px;
            text-align: center;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        }

        .brand-logo {
            font-size: 2rem;
            letter-spacing: 3px;
            color: var(--bida-gold);
            text-decoration: none;
            display: block;
        }

        .sidebar-nav {
            padding: 20px 0;
        }

        .nav-item {
            padding: 5px 15px;
        }

        .nav-link {
            color: rgba(255, 255, 255, 0.7);
            padding: 12px 20px;
            border-radius: var(--border-radius);
            display: flex;
            align-items: center;
            gap: 12px;
            text-decoration: none;
            transition: var(--transition);
            font-weight: 500;
        }

        .nav-link:hover, .nav-link.active {
            background: rgba(255, 255, 255, 0.1);
            color: white;
            transform: translateX(5px);
        }

        .nav-link.active {
            background: var(--bida-gold);
            color: white;
        }

        .nav-link i {
            width: 20px;
            text-align: center;
        }

        /* Main Content */
        .admin-main {
            margin-left: var(--sidebar-width);
            padding: 40px;
            min-height: 100vh;
        }

        .top-bar {
            background: white;
            padding: 20px 40px;
            margin: -40px -40px 40px -40px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.02);
            position: sticky;
            top: 0;
            z-index: 900;
        }

        .user-menu {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .user-info {
            text-align: right;
        }

        .user-name {
            display: block;
            font-weight: 700;
            font-size: 0.9rem;
        }

        .user-role {
            font-size: 0.75rem;
            color: var(--bida-text-light);
            text-transform: uppercase;
        }

        .user-avatar {
            width: 45px;
            height: 45px;
            background: var(--bida-ivory);
            border: 2px solid var(--bida-gold);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--bida-green);
            font-weight: 700;
        }

        /* Dashboard Cards */
        .stat-card {
            background: white;
            border-radius: 20px;
            padding: 30px;
            box-shadow: var(--card-shadow);
            border: none;
            transition: var(--transition);
            height: 100%;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 40px rgba(0, 0, 0, 0.08);
        }

        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            margin-bottom: 20px;
        }

        .icon-green { background: rgba(45, 90, 39, 0.1); color: var(--bida-green); }
        .icon-gold { background: rgba(197, 160, 89, 0.1); color: var(--bida-gold); }
        .icon-blue { background: rgba(52, 152, 219, 0.1); color: #3498db; }
        .icon-red { background: rgba(231, 76, 60, 0.1); color: #e74c3c; }

        .stat-value {
            font-size: 1.8rem;
            font-weight: 700;
            margin-bottom: 5px;
            font-family: 'Playfair Display', serif;
        }

        .stat-label {
            color: var(--bida-text-light);
            font-size: 0.85rem;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        /* Generic Admin Utilities */
        .card-header {
            background: transparent;
            border-bottom: 1px solid #f0f0f0;
            padding: 20px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .card-title {
            margin: 0;
            font-size: 1.2rem;
            color: var(--bida-green);
        }

        .btn-bida {
            background: var(--bida-green);
            color: white;
            border: none;
            border-radius: 8px;
            padding: 10px 20px;
            font-weight: 600;
            transition: var(--transition);
        }

        .btn-bida:hover {
            background: var(--bida-green-dark);
            color: white;
            transform: translateY(-2px);
        }

        .table th {
            text-transform: uppercase;
            font-size: 0.75rem;
            letter-spacing: 1px;
            color: var(--bida-text-light);
            font-weight: 700;
            padding: 15px 20px;
        }

        .table td {
            padding: 15px 20px;
            vertical-align: middle;
            font-size: 0.9rem;
        }

        .badge-status {
            padding: 6px 12px;
            border-radius: 50px;
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
        }

        @media (max-width: 992px) {
            .admin-sidebar {
                transform: translateX(-100%);
            }
            .admin-sidebar.show {
                transform: translateX(0);
            }
            .admin-main {
                margin-left: 0;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="admin-sidebar" id="sidebar">
        <div class="sidebar-header">
            <a href="dashboard.php" class="brand-logo">BIDA</a>
        </div>
        
        <nav class="sidebar-nav">
            <div class="nav-item">
                <a href="dashboard.php" class="nav-link <?= $current_page === 'dashboard' ? 'active' : '' ?>">
                    <i class="fas fa-tachometer-alt"></i> Dashboard
                </a>
            </div>
            <div class="nav-item">
                <a href="productos.php" class="nav-link <?= $current_page === 'productos' ? 'active' : '' ?>">
                    <i class="fas fa-box"></i> Productos
                </a>
            </div>
            <div class="nav-item">
                <a href="categorias.php" class="nav-link <?= $current_page === 'categorias' ? 'active' : '' ?>">
                    <i class="fas fa-tags"></i> Categorías
                </a>
            </div>
            <div class="nav-item">
                <a href="pedidos.php" class="nav-link <?= $current_page === 'pedidos' ? 'active' : '' ?>">
                    <i class="fas fa-shopping-bag"></i> Pedidos
                </a>
            </div>
            <div class="nav-item">
                <a href="clientes.php" class="nav-link <?= $current_page === 'clientes' ? 'active' : '' ?>">
                    <i class="fas fa-users"></i> Clientes
                </a>
            </div>
            <div class="nav-item">
                <a href="administradores.php" class="nav-link <?= $current_page === 'administradores' ? 'active' : '' ?>">
                    <i class="fas fa-user-shield"></i> Administradores
                </a>
            </div>
            <hr style="background: rgba(255,255,255,0.1); margin: 20px 15px;">
            <div class="nav-item">
                <a href="../../index.html" target="_blank" class="nav-link">
                    <i class="fas fa-external-link-alt"></i> Ver Tienda
                </a>
            </div>
            <div class="nav-item">
                <a href="logout.php" class="nav-link">
                    <i class="fas fa-sign-out-alt"></i> Cerrar Sesión
                </a>
            </div>
        </nav>
    </div>

    <!-- Main Content -->
    <div class="admin-main">
        <!-- Top Bar -->
        <div class="top-bar">
            <div class="top-bar-left">
                <button class="btn d-lg-none" onclick="toggleSidebar()">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            <div class="user-menu">
                <div class="user-info">
                    <span class="user-name"><?= htmlspecialchars($_SESSION['admin_nombre']) ?></span>
                    <span class="user-role"><?= htmlspecialchars($_SESSION['admin_rol'] ?? 'Administrador') ?></span>
                </div>
                <div class="user-avatar">
                    <?= strtoupper(substr($_SESSION['admin_nombre'], 0, 1)) ?>
                </div>
            </div>
        </div>
