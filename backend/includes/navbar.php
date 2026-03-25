<?php
// includes/navbar.php - Con menú desplegable jerárquico de categorías y subcategorías
if (!isset($conn) || !$conn) {
    require_once(__DIR__ . '/navbar_init.php');
}

$cache_file = __DIR__ . '/../cache/categorias_navbar.json';
$cache_time = 300; // 5 minutos

function obtenerCategoriasNavbarSafe($conexion_db, $cache_file, $cache_time) {
    if (!$conexion_db) {
        error_log("Error: Conexión a base de datos no disponible en navbar.php");
        return [];
    }
    
    if (file_exists($cache_file) && (time() - filemtime($cache_file)) < $cache_time) {
        $cached_data = json_decode(file_get_contents($cache_file), true);
        if ($cached_data && is_array($cached_data)) {
            return $cached_data;
        }
    }
    
    try {
        $sql_navbar = "
            SELECT 
                c.id, 
                c.nombre, 
                c.icono, 
                c.color_categoria, 
                c.temporada_asociada,
                c.mostrar_en_catalogo,
                COALESCE(
                    (SELECT COUNT(DISTINCT p.id) 
                     FROM productos p 
                     INNER JOIN producto_categorias pc ON p.id = pc.producto_id
                     WHERE pc.categoria_id = c.id AND p.activo = 1), 
                    0
                ) as total_productos,
                (SELECT GROUP_CONCAT(
                    CONCAT(s.id, ':', s.nombre, ':', s.icono, ':', s.color_subcategoria) 
                    SEPARATOR '||'
                )
                 FROM subcategorias s
                 INNER JOIN categoria_subcategoria cs ON s.id = cs.subcategoria_id
                 WHERE cs.categoria_id = c.id AND s.activo = 1
                 ORDER BY s.orden_display, s.nombre
                ) as subcategorias
            FROM categorias c
            WHERE c.activo = 1 AND c.mostrar_en_catalogo = 1
            ORDER BY c.orden_menu, c.nombre ASC
        ";
        
        $stmt_navbar = $conexion_db->prepare($sql_navbar);
        if (!$stmt_navbar) {
            throw new Exception("Error preparando consulta: " . implode(', ', $conexion_db->errorInfo()));
        }
        
        $stmt_navbar->execute();
        $categorias_navbar = $stmt_navbar->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($categorias_navbar as &$categoria_navbar) {
            $categoria_navbar['total_productos'] = intval($categoria_navbar['total_productos'] ?? 0);
            $categoria_navbar['color_categoria'] = $categoria_navbar['color_categoria'] ?? '#007bff';
            $categoria_navbar['icono'] = $categoria_navbar['icono'] ?? 'fas fa-box';
            $categoria_navbar['temporada_asociada'] = $categoria_navbar['temporada_asociada'] ?? 'siempre';
            
            // Procesar subcategorías
            $categoria_navbar['subcategorias_array'] = [];
            if (!empty($categoria_navbar['subcategorias'])) {
                $subcats_raw = explode('||', $categoria_navbar['subcategorias']);
                foreach ($subcats_raw as $subcat_raw) {
                    $parts = explode(':', $subcat_raw);
                    if (count($parts) >= 4) {
                        $categoria_navbar['subcategorias_array'][] = [
                            'id' => $parts[0],
                            'nombre' => $parts[1],
                            'icono' => $parts[2],
                            'color' => $parts[3]
                        ];
                    }
                }
            }
        }
        unset($categoria_navbar);
        
        $cache_dir = dirname($cache_file);
        if (!is_dir($cache_dir)) {
            if (!mkdir($cache_dir, 0755, true)) {
                error_log("No se pudo crear directorio de cache: $cache_dir");
            }
        }
        
        if (is_writable(dirname($cache_file)) || (file_exists($cache_file) && is_writable($cache_file))) {
            file_put_contents($cache_file, json_encode($categorias_navbar, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        }
        
        return $categorias_navbar;
        
    } catch (Exception $e) {
        error_log("Error al obtener categorías en navbar: " . $e->getMessage());
        return [];
    }
}

$categorias_nav = [];
if (isset($conn) && $conn) {
    $categorias_nav = obtenerCategoriasNavbarSafe($conn, $cache_file, $cache_time);
} else {
    error_log("Warning: No hay conexión disponible para obtener categorías en navbar.php");
}

$current_page = basename($_SERVER['PHP_SELF'], '.php');
$is_admin_area = strpos($_SERVER['REQUEST_URI'], '/admin/') !== false;
?>

<!-- Navegación -->
<nav class="navbar navbar-expand-lg navbar-light sticky-top" style="background: linear-gradient(135deg, var(--bg-secondary) 0%, #fff 100%); box-shadow: var(--card-shadow);">
    <div class="container">
        <a class="navbar-brand" href="<?= $is_admin_area ? '../' : '' ?>index.php">
            <img src="<?= $is_admin_area ? '../' : '' ?>assets/images/logo.png" alt="Bida" style="height: 45px; width: auto; margin-right: 8px; border-radius: var(--border-radius-sm); transition: var(--transition-fast);">
            <span class="navbar-brand-text">Bida</span>
        </a>
        
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav me-auto">
                <li class="nav-item">
                    <a class="nav-link <?= $current_page === 'index' ? 'active fw-bold' : '' ?>" 
                       href="<?= $is_admin_area ? '../' : '' ?>index.php" 
                       style="color: <?= $current_page === 'index' ? 'var(--accent-mint)' : 'var(--text-soft)' ?>;">
                        Inicio
                    </a>
                </li>
                
                <?php if (count($categorias_nav) > 0): ?>
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" style="color: var(--text-soft);">
                        Categorías
                        <span class="badge bg-primary rounded-pill ms-1" style="font-size: 0.7em;">
                            <?= count($categorias_nav) ?>
                        </span>
                    </a>
                    <ul class="dropdown-menu dropdown-categorias" style="border-radius: var(--border-radius); box-shadow: var(--card-shadow); border: 1px solid var(--border-soft); max-height: 500px; overflow-y: auto; min-width: 280px;">
                        <li>
                            <a class="dropdown-item" href="<?= $is_admin_area ? '../' : '' ?>productos.php" style="color: var(--text-soft); font-weight: 600;">
                                <i class="fas fa-box"></i> Todos los Productos
                                <span class="badge bg-secondary ms-2">Ver Todo</span>
                            </a>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        
                        <?php foreach ($categorias_nav as $categoria_nav_item): ?>
                            <?php if (!empty($categoria_nav_item['subcategorias_array'])): ?>
                                <!-- Categoría CON subcategorías -->
                                <li>
                                    <a class="dropdown-item categoria-con-subs d-flex align-items-center" 
                                       href="<?= $is_admin_area ? '../' : '' ?>productos.php?categoria=<?= $categoria_nav_item['id'] ?>"
                                       data-categoria-id="<?= $categoria_nav_item['id'] ?>"
                                       data-categoria-nombre="<?= htmlspecialchars($categoria_nav_item['nombre']) ?>"
                                       data-categoria-color="<?= $categoria_nav_item['color_categoria'] ?>"
                                       style="color: var(--text-soft); transition: var(--transition-normal);">
                                        
                                        <span class="d-inline-block me-2" 
                                              style="width: 12px; height: 12px; background: <?= $categoria_nav_item['color_categoria'] ?? '#007bff' ?>; border-radius: 50%; opacity: 0.8;"></span>
                                        
                                        <i class="<?= $categoria_nav_item['icono'] ?? 'fas fa-box' ?> me-2" 
                                           style="color: <?= $categoria_nav_item['color_categoria'] ?? '#007bff' ?>; width: 16px;"></i>
                                        
                                        <?= htmlspecialchars($categoria_nav_item['nombre']) ?>
                                        
                                        <?php 
                                        $total_productos_nav = isset($categoria_nav_item['total_productos']) ? (int)$categoria_nav_item['total_productos'] : 0;
                                        if ($total_productos_nav > 0): ?>
                                            <span class="badge rounded-pill ms-auto me-2" 
                                                  style="background: <?= $categoria_nav_item['color_categoria'] ?? '#007bff' ?>20; color: <?= $categoria_nav_item['color_categoria'] ?? '#007bff' ?>; font-size: 0.7em;">
                                                <?= $total_productos_nav ?>
                                            </span>
                                        <?php endif; ?>
                                        
                                        <i class="fas fa-chevron-right ms-auto" style="font-size: 0.8em; opacity: 0.5;"></i>
                                    </a>
                                    
                                    <!-- Datos de subcategorías en atributo data -->
                                    <div class="subcategorias-data d-none" data-parent-categoria="<?= $categoria_nav_item['id'] ?>">
                                        <?php foreach ($categoria_nav_item['subcategorias_array'] as $subcat): ?>
                                            <div class="subcat-item" 
                                                 data-id="<?= $subcat['id'] ?>"
                                                 data-nombre="<?= htmlspecialchars($subcat['nombre']) ?>"
                                                 data-icono="<?= $subcat['icono'] ?>"
                                                 data-color="<?= $subcat['color'] ?>"
                                                 data-url="<?= $is_admin_area ? '../' : '' ?>productos.php?categoria=<?= $categoria_nav_item['id'] ?>&subcategoria=<?= $subcat['id'] ?>">
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </li>
                            <?php else: ?>
                                <!-- Categoría SIN subcategorías: link directo -->
                                <li>
                                    <a class="dropdown-item position-relative" 
                                       href="<?= $is_admin_area ? '../' : '' ?>productos.php?categoria=<?= $categoria_nav_item['id'] ?>" 
                                       style="color: var(--text-soft); transition: var(--transition-normal);">
                                        
                                        <span class="d-inline-block me-2" 
                                              style="width: 12px; height: 12px; background: <?= $categoria_nav_item['color_categoria'] ?? '#007bff' ?>; border-radius: 50%; opacity: 0.8;"></span>
                                        
                                        <i class="<?= $categoria_nav_item['icono'] ?? 'fas fa-box' ?> me-2" 
                                           style="color: <?= $categoria_nav_item['color_categoria'] ?? '#007bff' ?>; width: 16px;"></i>
                                        
                                        <?= htmlspecialchars($categoria_nav_item['nombre']) ?>
                                        
                                        <?php 
                                        $total_productos_nav = isset($categoria_nav_item['total_productos']) ? (int)$categoria_nav_item['total_productos'] : 0;
                                        if ($total_productos_nav > 0): ?>
                                            <span class="badge rounded-pill float-end mt-1" 
                                                  style="background: <?= $categoria_nav_item['color_categoria'] ?? '#007bff' ?>20; color: <?= $categoria_nav_item['color_categoria'] ?? '#007bff' ?>; font-size: 0.7em;">
                                                <?= $total_productos_nav ?>
                                            </span>
                                        <?php endif; ?>
                                    </a>
                                </li>
                            <?php endif; ?>
                        <?php endforeach; ?>
                        
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a class="dropdown-item text-center" href="<?= $is_admin_area ? '../' : '' ?>productos.php" 
                               style="color: var(--accent-mint); font-weight: 600;">
                                <i class="fas fa-arrow-right me-1"></i> Ver Todas las Categorías
                            </a>
                        </li>
                    </ul>
                </li>
                <?php endif; ?>
                
                <li class="nav-item">
                    <a class="nav-link <?= $current_page === 'productos' ? 'active fw-bold' : '' ?>" 
                       href="<?= $is_admin_area ? '../' : '' ?>productos.php" 
                       style="color: <?= $current_page === 'productos' ? 'var(--accent-mint)' : 'var(--text-soft)' ?>;">
                        <i class="fas fa-cube me-1"></i> Productos
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $current_page === 'combos' ? 'active fw-bold' : '' ?>" 
                       href="<?= $is_admin_area ? '../' : '' ?>combos.php" 
                       style="color: <?= $current_page === 'combos' ? 'var(--accent-mint)' : 'var(--text-soft)' ?>;">
                        <i class="fas fa-layer-group me-1"></i> Combos
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $current_page === 'mayoreos' ? 'active fw-bold' : '' ?>" 
                       href="<?= $is_admin_area ? '../' : '' ?>mayoreos.php" 
                       style="color: <?= $current_page === 'mayoreos' ? 'var(--accent-mint)' : 'var(--text-soft)' ?>;">
                        <i class="fas fa-boxes me-1"></i> Mayoreos
                    </a>
                </li>
                <li class="nav-item">
    <a class="nav-link <?= $current_page === 'contacto' ? 'active fw-bold' : '' ?>" 
       href="<?= $is_admin_area ? '../' : '' ?>contacto.php" 
       style="color: <?= $current_page === 'contacto' ? 'var(--accent-mint)' : 'var(--text-soft)' ?>;">
        <i class="fas fa-envelope me-1"></i> Contacto
    </a>
</li>
            </ul>
            
            <ul class="navbar-nav">
                <?php if ($is_admin_area): ?>
                    <li class="nav-item">
                        <span class="nav-link text-warning">
                            <i class="fas fa-crown me-1"></i> Modo Admin
                        </span>
                    </li>
                <?php endif; ?>
                
                <li class="nav-item position-relative me-3">
                    <a class="nav-link btn btn-custom btn-primary-gradient px-3 py-2" 
                       href="<?= $is_admin_area ? '../' : '' ?>carrito.php" 
                       style="border-radius: var(--border-radius-pill);">
                        <i class="fas fa-shopping-cart"></i> Carrito
                    </a>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger d-none" 
                          id="cart-count"
                          style="transform: translate(-50%, -50%) !important;">
                        0
                    </span>
                </li>
                
                <?php if (isset($_SESSION['usuario_id'])): ?>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle btn btn-outline-primary px-3 py-2" href="#" role="button" data-bs-toggle="dropdown" style="border-radius: var(--border-radius-pill);">
                            <i class="fas fa-user"></i> <?= htmlspecialchars($_SESSION['usuario_nombre'] ?? 'Usuario') ?>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end" style="border-radius: var(--border-radius); box-shadow: var(--card-shadow);">
                            <li><a class="dropdown-item" href="<?= $is_admin_area ? '../' : '' ?>perfil.php">Mi Perfil</a></li>
                            <li><a class="dropdown-item" href="<?= $is_admin_area ? '../' : '' ?>mis_pedidos.php">Mis Pedidos</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="#" onclick="cerrarSesion()">Cerrar Sesión</a></li>
                        </ul>
                    </li>
                <?php else: ?>
                    <li class="nav-item">
                        <a class="nav-link btn btn-outline-primary me-2 px-3 py-2" 
                           href="<?= $is_admin_area ? '../' : '' ?>login.php" 
                           style="border-radius: var(--border-radius-pill);">Iniciar Sesión</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link btn btn-primary-gradient px-3 py-2" 
                           href="<?= $is_admin_area ? '../' : '' ?>registro.php" 
                           style="border-radius: var(--border-radius-pill);">Registrarse</a>
                    </li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>

<!-- Modal para mostrar subcategorías -->
<div class="modal fade" id="subcategoriasModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius: var(--border-radius); border: none; box-shadow: var(--card-shadow);">
            <div class="modal-header" style="border-bottom: 2px solid var(--border-soft);">
                <h5 class="modal-title" id="subcategoriasModalLabel">
                    <i class="fas fa-tags me-2" id="subcategoriasModalIcon"></i>
                    <span id="subcategoriasModalTitulo">Subcategorías</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3" id="subcategoriasModalBody" style="max-height: 60vh; overflow-y: auto;">
                <!-- Las subcategorías se cargarán aquí dinámicamente -->
            </div>
        </div>
    </div>
</div>

<style>
.dropdown-menu .dropdown-item {
    padding: 12px 20px;
    border-radius: var(--border-radius-sm);
    margin: 2px 5px;
    transition: var(--transition-normal);
}

.dropdown-menu .dropdown-item:hover {
    background: linear-gradient(45deg, var(--bg-secondary), #f8f9ff);
    transform: translateX(3px);
}

.categoria-con-subs:hover {
    background: linear-gradient(45deg, var(--bg-secondary), #f8f9ff) !important;
}

.navbar-brand-text {
    background: var(--primary-gradient);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
    font-weight: 700;
}

#cart-count {
    min-width: 22px !important;
    height: 22px !important;
    padding: 0 7px !important;
    font-size: 0.75rem !important;
    line-height: 22px !important;
    font-weight: bold !important;
    z-index: 1000 !important;
    border: 2px solid white !important;
    box-shadow: 0 2px 5px rgba(0,0,0,0.3) !important;
}

.navbar-nav .nav-item {
    overflow: visible !important;
}

.navbar-nav {
    overflow: visible !important;
}

.navbar {
    overflow: visible !important;
}

@keyframes pulse {
    0% { transform: translate(-50%, -50%) scale(1); }
    50% { transform: translate(-50%, -50%) scale(1.2); }
    100% { transform: translate(-50%, -50%) scale(1); }
}

.badge-animate {
    animation: pulse 0.5s ease;
}

/* Estilos del modal de subcategorías */
.subcategoria-item {
    padding: 14px 18px;
    margin: 8px 0;
    border-radius: var(--border-radius);
    border: 2px solid transparent;
    transition: all 0.3s ease;
    cursor: pointer;
    display: flex;
    align-items: center;
    background: var(--bg-secondary);
}

.subcategoria-item:hover {
    transform: translateX(8px) scale(1.02);
    border-color: var(--accent-mint);
    box-shadow: 0 4px 12px rgba(0,0,0,0.1);
}

.subcategoria-item i {
    font-size: 1.3em;
    margin-right: 12px;
    width: 30px;
    text-align: center;
}

.subcategoria-item .nombre {
    font-weight: 500;
    font-size: 1.05em;
}

.ver-toda-categoria {
    background: linear-gradient(135deg, var(--accent-mint), var(--accent-yellow));
    color: white;
    font-weight: 600;
    text-align: center;
    padding: 14px;
    border-radius: var(--border-radius);
    margin-top: 12px;
    transition: all 0.3s ease;
    cursor: pointer;
}

.ver-toda-categoria:hover {
    transform: scale(1.03);
    box-shadow: 0 6px 20px rgba(0,0,0,0.15);
}
</style>

<script>
async function actualizarContadorCarrito() {
    try {
        const response = await fetch('<?= $is_admin_area ? '../' : '' ?>api/carrito.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: 'action=contar'
        });
        
        const data = await response.json();
        
        if (data.success) {
            const contador = data.data || 0;
            const badge = document.getElementById('cart-count');
            
            if (badge) {
                badge.textContent = contador;
                
                if (contador > 0) {
                    badge.classList.remove('d-none');
                    badge.classList.add('badge-animate');
                    setTimeout(() => badge.classList.remove('badge-animate'), 500);
                } else {
                    badge.classList.add('d-none');
                }
            }
        }
    } catch (error) {
        console.error('Error al actualizar contador del carrito:', error);
    }
}

window.agregarAlCarritoGlobal = async function(idProducto, cantidad = 1, tipo = 'producto', extras = {}) {
    try {
        const formData = new FormData();
        formData.append('action', 'agregar');
        formData.append('cantidad', cantidad);
        
        if (tipo === 'producto') {
            formData.append('tipo_item', 'producto');
            formData.append('id_producto', idProducto);
            if (extras.es_mayoreo) {
                formData.append('es_mayoreo', '1');
            }
        } else if (tipo === 'variante') {
            formData.append('tipo_item', 'variante');
            formData.append('id_producto', idProducto);
            formData.append('variante_id', extras.variante_id);
            if (extras.es_mayoreo) {
                formData.append('es_mayoreo', '1');
            }
        } else if (tipo === 'combo') {
            formData.append('tipo_item', 'combo');
            formData.append('id_combo', idProducto);
        }
        
        const response = await fetch('<?= $is_admin_area ? '../' : '' ?>api/carrito.php', {
            method: 'POST',
            body: formData
        });
        
        const data = await response.json();
        
        if (data.success) {
            actualizarContadorCarrito();
            
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    icon: 'success',
                    title: '¡Agregado!',
                    text: data.message || 'Producto agregado al carrito',
                    timer: 2000,
                    showConfirmButton: false,
                    position: 'top-end',
                    toast: true
                });
            } else {
                alert(data.message || 'Producto agregado al carrito');
            }
            
            return true;
        } else {
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    icon: 'error',
                    title: 'Error',
                    text: data.message || 'Error al agregar al carrito'
                });
            } else {
                alert(data.message || 'Error al agregar al carrito');
            }
            return false;
        }
    } catch (error) {
        console.error('Error:', error);
        alert('Error al procesar solicitud');
        return false;
    }
}

function cerrarSesion() {
    if (confirm('¿Estás seguro de que quieres cerrar sesión?')) {
        window.location.href = '<?= $is_admin_area ? '../' : '' ?>logout.php';
    }
}

function mostrarContacto() {
    if (typeof Swal !== 'undefined') {
        Swal.fire({
            title: 'Contáctanos',
            html: `
                <div class="text-start">
                    <p><i class="fas fa-envelope"></i> Email: contacto@shinemarket.com</p>
                    <p><i class="fas fa-phone"></i> Teléfono: 555-1234567</p>
                    <p><i class="fas fa-map-marker-alt"></i> Dirección: Calle Principal #123</p>
                </div>
            `,
            icon: 'info'
        });
    } else {
        alert('Contáctanos:\nEmail: contacto@shinemarket.com\nTeléfono: 555-1234567');
    }
}

// Función para mostrar subcategorías en modal
function mostrarSubcategoriasModal(categoriaId, categoriaNombre, categoriaColor) {
    const subcatsData = document.querySelector(`.subcategorias-data[data-parent-categoria="${categoriaId}"]`);
    
    if (!subcatsData) return;
    
    const subcats = subcatsData.querySelectorAll('.subcat-item');
    
    // Actualizar título del modal
    document.getElementById('subcategoriasModalTitulo').textContent = categoriaNombre;
    document.getElementById('subcategoriasModalIcon').style.color = categoriaColor;
    
    // Construir contenido del modal
    let html = '';
    
    subcats.forEach(subcat => {
        const id = subcat.dataset.id;
        const nombre = subcat.dataset.nombre;
        const icono = subcat.dataset.icono;
        const color = subcat.dataset.color;
        const url = subcat.dataset.url;
        
        html += `
            <div class="subcategoria-item" onclick="window.location.href='${url}'">
                <i class="${icono}" style="color: ${color};"></i>
                <span class="nombre">${nombre}</span>
            </div>
        `;
    });
    
    // Agregar botón para ver toda la categoría
    html += `
        <div class="ver-toda-categoria" onclick="window.location.href='<?= $is_admin_area ? '../' : '' ?>productos.php?categoria=${categoriaId}'">
            <i class="fas fa-th me-2"></i> Ver toda la categoría
        </div>
    `;
    
    document.getElementById('subcategoriasModalBody').innerHTML = html;
    
    // Mostrar modal
    const modal = new bootstrap.Modal(document.getElementById('subcategoriasModal'));
    modal.show();
}

document.addEventListener('DOMContentLoaded', function() {
    actualizarContadorCarrito();
    setInterval(actualizarContadorCarrito, 30000);
    
    // Manejar clicks en categorías con subcategorías
    document.querySelectorAll('.categoria-con-subs').forEach(element => {
        element.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            
            const categoriaId = this.dataset.categoriaId;
            const categoriaNombre = this.dataset.categoriaNombre;
            const categoriaColor = this.dataset.categoriaColor;
            
            // Cerrar el dropdown
            const dropdown = bootstrap.Dropdown.getInstance(this.closest('.dropdown').querySelector('[data-bs-toggle="dropdown"]'));
            if (dropdown) {
                dropdown.hide();
            }
            
            // Mostrar modal con subcategorías
            mostrarSubcategoriasModal(categoriaId, categoriaNombre, categoriaColor);
        });
    });
});

document.addEventListener('carritoActualizado', actualizarContadorCarrito);
</script>