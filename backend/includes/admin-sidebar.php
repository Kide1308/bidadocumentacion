<?php
// includes/admin-sidebar.php - Sidebar consistente para TODAS las páginas del admin
// Incluir este archivo en cada página con: <?php include 'includes/admin-sidebar.php'; ?>

// Detectar la página actual para marcar el menú activo
$current_page = basename($_SERVER['PHP_SELF']);

// Función helper para marcar como activo
function isActive($page) {
    global $current_page;
    return $current_page === $page ? 'active' : '';
}
?>

<!-- Sidebar Administrativo -->
<div class="admin-sidebar">
    <!-- Branding -->
    <div class="admin-brand">
        <img src="../assets/images/logo.png" alt="Bida">
        <h4>Admin Panel</h4>
        <small>Bida</small>
    </div>
    
    <!-- Navegación Principal -->
    <nav class="nav flex-column">
        <!-- Dashboard -->
        <a class="nav-link <?= isActive('dashboard.php') ?>" href="dashboard.php">
            <i class="fas fa-tachometer-alt me-2"></i> Dashboard
        </a>
        
        <!-- Gestión de Productos (Sección) -->
        <div class="nav-section-divider">
            <small>GESTIÓN DE PRODUCTOS</small>
        </div>
        
        <a class="nav-link <?= isActive('productos.php') ?>" href="productos.php">
            <i class="fas fa-box me-2"></i> Productos
        </a>
        
        <a class="nav-link <?= isActive('importar_productos.php') ?>" href="importar_productos.php">
            <i class="fas fa-file-import me-2"></i> Importar CSV
        </a>
        
        <a class="nav-link <?= isActive('combos.php') ?>" href="combos.php">
            <i class="fas fa-layer-group me-2"></i> Combos/Kits
        </a>
        
        <a class="nav-link <?= isActive('categorias.php') ?>" href="categorias.php">
            <i class="fas fa-tags me-2"></i> Categorías
        </a>
        
        <a class="nav-link <?= isActive('atributos.php') ?>" href="atributos.php">
            <i class="fas fa-sliders-h me-2"></i> Atributos
        </a>
        
        <!-- Ventas y Clientes (Sección) -->
        <div class="nav-section-divider">
            <small>VENTAS Y CLIENTES</small>
        </div>
        
        <a class="nav-link <?= isActive('pedidos.php') ?>" href="pedidos.php">
            <i class="fas fa-shopping-cart me-2"></i> Pedidos
            <?php
            // Opcional: Mostrar badge con pedidos pendientes
            if (isset($conn)) {
                try {
                    $stmt = $conn->query("SELECT COUNT(*) as total FROM pedidos WHERE estado IN ('pendiente', 'confirmado') AND activo = 1");
                    $pendientes = $stmt->fetch()['total'];
                    if ($pendientes > 0) {
                        echo '<span class="badge-notif">' . $pendientes . '</span>';
                    }
                } catch (Exception $e) {}
            }
            ?>
        </a>
        
        <a class="nav-link <?= isActive('clientes.php') ?>" href="clientes.php">
            <i class="fas fa-users me-2"></i> Clientes
        </a>
        
        <!-- Análisis y Configuración (Sección) -->
        <div class="nav-section-divider">
            <small>ANÁLISIS Y CONFIG</small>
        </div>
        
        <a class="nav-link <?= isActive('reportes.php') ?>" href="reportes.php">
            <i class="fas fa-chart-bar me-2"></i> Reportes
        </a>
        
        <a class="nav-link <?= isActive('temas.php') ?>" href="temas.php">
            <i class="fas fa-palette me-2"></i> Temas y Diseños
        </a>
        
        <?php if (file_exists('configuracion.php')): ?>
        <a class="nav-link <?= isActive('configuracion.php') ?>" href="configuracion.php">
            <i class="fas fa-cog me-2"></i> Configuración
        </a>
        <?php endif; ?>
        
        <!-- Divisor antes de acciones -->
        <hr class="sidebar-divider">
        
        <!-- Acciones Rápidas -->
        <a class="nav-link" href="../index.php" target="_blank">
            <i class="fas fa-external-link-alt me-2"></i> Ver Tienda
        </a>
        
        <a class="nav-link nav-link-logout" href="logout.php">
            <i class="fas fa-sign-out-alt me-2"></i> Cerrar Sesión
        </a>
    </nav>
</div>

<!-- Estilos del Sidebar (Solo se carga una vez) -->
<style>
    /* Variables para colores más suaves */
    :root {
        --coral-soft: #ff8aa5;
        --coral-muted: #e8769c;
        --sidebar-bg-start: #4a5568;
        --sidebar-bg-end: #2d3748;
    }
    
    /* Sidebar Principal */
    .admin-sidebar {
        background: linear-gradient(180deg, var(--sidebar-bg-start) 0%, var(--sidebar-bg-end) 100%);
        min-height: 100vh;
        position: fixed;
        top: 0;
        left: 0;
        width: 260px;
        z-index: 1000;
        box-shadow: 2px 0 10px rgba(0,0,0,0.1);
        overflow-y: auto;
        overflow-x: hidden;
    }
    
    /* Scrollbar personalizado para el sidebar */
    .admin-sidebar::-webkit-scrollbar {
        width: 6px;
    }
    
    .admin-sidebar::-webkit-scrollbar-track {
        background: rgba(0,0,0,0.1);
    }
    
    .admin-sidebar::-webkit-scrollbar-thumb {
        background: rgba(255,255,255,0.2);
        border-radius: 3px;
    }
    
    .admin-sidebar::-webkit-scrollbar-thumb:hover {
        background: rgba(255,255,255,0.3);
    }
    
    /* Contenedor principal ajustado */
    .admin-main {
        margin-left: 260px;
        padding: 25px;
        background: var(--bg-primary);
        min-height: 100vh;
    }
    
    /* Brand/Logo */
    .admin-brand {
        padding: 20px;
        text-align: center;
        border-bottom: 1px solid rgba(255,255,255,0.1);
        position: sticky;
        top: 0;
        background: var(--sidebar-bg-start);
        z-index: 10;
    }
    
    .admin-brand img {
        width: 50px;
        height: 50px;
        border-radius: 8px;
        margin-bottom: 10px;
        transition: transform 0.3s;
    }
    
    .admin-brand img:hover {
        transform: scale(1.1);
    }
    
    .admin-brand h4 {
        color: white;
        margin: 10px 0 5px;
        font-size: 1.3rem;
        font-weight: 700;
    }
    
    .admin-brand small {
        color: rgba(255,255,255,0.7);
        font-size: 0.85rem;
    }
    
    /* Navegación */
    .admin-sidebar nav {
        padding: 15px 0 30px 0;
    }
    
    /* Links de navegación */
    .admin-sidebar .nav-link {
        color: rgba(255,255,255,0.85);
        padding: 12px 20px;
        border-radius: 8px;
        transition: all 0.3s ease;
        margin: 2px 12px;
        font-weight: 500;
        font-size: 0.95rem;
        display: flex;
        align-items: center;
        position: relative;
    }
    
    .admin-sidebar .nav-link:hover {
        background: rgba(255,255,255,0.1);
        color: white;
        transform: translateX(5px);
    }
    
    .admin-sidebar .nav-link.active {
        background: var(--coral-soft);
        color: white;
        font-weight: 600;
        box-shadow: 0 4px 10px rgba(255, 138, 165, 0.3);
    }
    
    .admin-sidebar .nav-link.active::before {
        content: '';
        position: absolute;
        left: -12px;
        top: 50%;
        transform: translateY(-50%);
        width: 4px;
        height: 24px;
        background: white;
        border-radius: 0 2px 2px 0;
    }
    
    /* Divisores de sección */
    .nav-section-divider {
        padding: 12px 20px 8px 20px;
        margin-top: 8px;
    }
    
    .nav-section-divider small {
        color: rgba(255,255,255,0.5);
        font-weight: 600;
        font-size: 0.7rem;
        letter-spacing: 1px;
    }
    
    /* Divisor horizontal */
    .sidebar-divider {
        border-color: rgba(255,255,255,0.1);
        margin: 15px 15px;
    }
    
    /* Badge de notificaciones */
    .badge-notif {
        background: #ff4757;
        color: white;
        padding: 2px 7px;
        border-radius: 12px;
        font-size: 0.7rem;
        font-weight: 700;
        margin-left: auto;
        animation: pulse-notif 2s infinite;
    }
    
    @keyframes pulse-notif {
        0%, 100% { 
            transform: scale(1);
            box-shadow: 0 0 0 0 rgba(255, 71, 87, 0.7);
        }
        50% { 
            transform: scale(1.05);
            box-shadow: 0 0 0 6px rgba(255, 71, 87, 0);
        }
    }
    
    /* Link de logout con estilo especial */
    .nav-link-logout {
        border-top: 1px solid rgba(255,255,255,0.1);
        margin-top: 8px;
        padding-top: 15px !important;
    }
    
    .nav-link-logout:hover {
        background: rgba(255, 71, 87, 0.2) !important;
        color: #ff4757 !important;
    }
    
    /* Responsive */
    @media (max-width: 768px) {
        .admin-sidebar {
            width: 100%;
            height: auto;
            position: relative;
            min-height: auto;
        }
        
        .admin-main {
            margin-left: 0;
            padding: 20px 15px;
        }
        
        .admin-brand {
            position: relative;
        }
        
        .admin-sidebar .nav-link.active::before {
            display: none;
        }
    }
    
    /* Mejora de accesibilidad */
    .admin-sidebar .nav-link:focus {
        outline: 2px solid var(--coral-soft);
        outline-offset: 2px;
    }
</style>

<script>
// Script opcional: Auto-scroll al elemento activo cuando carga la página
document.addEventListener('DOMContentLoaded', function() {
    const activeLink = document.querySelector('.admin-sidebar .nav-link.active');
    if (activeLink) {
        activeLink.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
});
</script>